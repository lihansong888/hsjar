<?php
declare(strict_types=1);
$config = require __DIR__ . '/config.php';
if (!is_dir(__DIR__ . '/data')) mkdir(__DIR__ . '/data', 0750, true);
$db = new PDO('sqlite:' . $config['db'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT NOT NULL)");
$db->exec("CREATE TABLE IF NOT EXISTS devices (id TEXT PRIMARY KEY, code TEXT, authorized INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, last_seen TEXT NOT NULL)");
$db->exec("CREATE TABLE IF NOT EXISTS attempts (kind TEXT NOT NULL, k TEXT NOT NULL, ts INTEGER NOT NULL)");
$db->exec("CREATE INDEX IF NOT EXISTS idx_attempts ON attempts(kind,k,ts)");

function setting(string $key, string $default=''): string {
    global $db;
    $s=$db->prepare('SELECT v FROM settings WHERE k=?'); $s->execute([$key]); $v=$s->fetchColumn();
    return $v===false?$default:(string)$v;
}
function save_setting(string $key,string $value): void {
    global $db; $s=$db->prepare('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v'); $s->execute([$key,$value]);
}
function json_out(array $data,int $status=200): never {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit;
}
/** 原样输出已解析的 JSON（保留 {} 与 []、小数位），用于 TVBox 配置。 */
function json_raw_out(mixed $data,int $status=200): never {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION); exit;
}
/** 请求体最多读取 16KB，防止超大请求。 */
function body_json(): array {
    $raw=file_get_contents('php://input',false,null,0,16384);
    $d=json_decode((string)$raw,true);
    return is_array($d)?$d:[];
}

/** 客户端 IP。默认只信任 REMOTE_ADDR；经可信反向代理/CDN 时设置环境变量 HSJAR_TRUST_PROXY=1。 */
function client_ip(): string {
    if(getenv('HSJAR_TRUST_PROXY')==='1'&&!empty($_SERVER['HTTP_X_FORWARDED_FOR'])){
        $first=trim(explode(',',(string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if(filter_var($first,FILTER_VALIDATE_IP))return $first;
    }
    return (string)($_SERVER['REMOTE_ADDR']??'0.0.0.0');
}

/* ---------- 失败次数限制 ---------- */
function rate_count(string $kind,string $key,int $window): int {
    global $db;
    if(random_int(1,100)===1)$db->prepare('DELETE FROM attempts WHERE ts<?')->execute([time()-86400]);
    $s=$db->prepare('SELECT COUNT(*) FROM attempts WHERE kind=? AND k=? AND ts>?'); $s->execute([$kind,$key,time()-$window]);
    return (int)$s->fetchColumn();
}
function rate_hit(string $kind,string $key): void {
    global $db; $db->prepare('INSERT INTO attempts(kind,k,ts) VALUES(?,?,?)')->execute([$kind,$key,time()]);
}
function rate_clear(string $kind,string $key): void {
    global $db; $db->prepare('DELETE FROM attempts WHERE kind=? AND k=?')->execute([$kind,$key]);
}

/* ---------- 验证码加密存储（密钥来自管理员密码哈希，不在数据库内） ---------- */
function vc_key(): string { global $config; return hash('sha256','hsjar-verify-code|'.(string)($config['admin_password_hash']??''),true); }
function vc_encrypt(string $plain): string {
    if($plain==='')return '';
    $iv=random_bytes(12); $tag='';
    $c=openssl_encrypt($plain,'aes-256-gcm',vc_key(),OPENSSL_RAW_DATA,$iv,$tag);
    return $c===false?'':'enc1:'.base64_encode($iv.$tag.$c);
}
function vc_decrypt(string $s): string {
    if($s==='')return '';
    if(strncmp($s,'enc1:',5)!==0)return $s; // 旧版明文，下面会自动迁移
    $raw=base64_decode(substr($s,5),true);
    if($raw===false||strlen($raw)<28)return '';
    $p=openssl_decrypt(substr($raw,28),'aes-256-gcm',vc_key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
    return $p===false?'':$p;
}
function get_verify_code(): string { return vc_decrypt(setting('verify_code','')); }
function set_verify_code(string $code): void { save_setting('verify_code',vc_encrypt($code)); }
// 旧版明文验证码自动加密
(function(){ global $config; $raw=setting('verify_code',''); if($raw!==''&&strncmp($raw,'enc1:',5)!==0&&!empty($config['admin_password_hash']))set_verify_code($raw); })();

/** 登记并返回设备。新设备受每 IP 每小时数量和总量限制，防止刷库。 */
function touch_device(string $id): array {
    global $db;
    if (!preg_match('/^[a-f0-9-]{16,64}$/i',$id)) json_out(['ok'=>false,'error'=>'invalid_device'],400);
    $now=date('c');
    $q=$db->prepare('SELECT * FROM devices WHERE id=?'); $q->execute([$id]); $row=$q->fetch(PDO::FETCH_ASSOC);
    if($row){
        $db->prepare('UPDATE devices SET last_seen=? WHERE id=?')->execute([$now,$id]);
        $row['last_seen']=$now; return $row;
    }
    $ip=client_ip();
    $perHour=max(1,(int)(getenv('HSJAR_NEWDEV_PER_HOUR')?:120));
    if(rate_count('newdev',$ip,3600)>=$perHour)json_out(['ok'=>false,'error'=>'too_many_requests'],429);
    if((int)$db->query('SELECT COUNT(*) FROM devices')->fetchColumn()>=50000)json_out(['ok'=>false,'error'=>'device_limit'],429);
    rate_hit('newdev',$ip);
    $db->prepare('INSERT INTO devices(id,created_at,last_seen) VALUES(?,?,?)')->execute([$id,$now,$now]);
    $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC) ?: [];
}

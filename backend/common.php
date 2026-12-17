<?php
declare(strict_types=1);
$config = require __DIR__ . '/config.php';
if (!is_dir(__DIR__ . '/data')) mkdir(__DIR__ . '/data', 0750, true);
$db = new PDO('sqlite:' . $config['db'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec("CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT NOT NULL)");
$db->exec("CREATE TABLE IF NOT EXISTS devices (id TEXT PRIMARY KEY, code TEXT, authorized INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, last_seen TEXT NOT NULL)");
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
function body_json(): array { return json_decode(file_get_contents('php://input'),true) ?: []; }
function touch_device(string $id): array {
    global $db;
    if (!preg_match('/^[a-f0-9-]{16,64}$/i',$id)) json_out(['ok'=>false,'error'=>'invalid_device'],400);
    $now=date('c'); $s=$db->prepare('INSERT INTO devices(id,created_at,last_seen) VALUES(?,?,?) ON CONFLICT(id) DO UPDATE SET last_seen=excluded.last_seen'); $s->execute([$id,$now,$now]);
    $q=$db->prepare('SELECT * FROM devices WHERE id=?'); $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC) ?: [];
}

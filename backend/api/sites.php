<?php
declare(strict_types=1);
require dirname(__DIR__).'/common.php';

// This endpoint contains the full TVBox source configuration.
// Per-device link: GET /backend/api/sites.php?deviceId=<id> (TVBox config address),
// or POST {"deviceId": "<id>"}. Only registered and authorized devices get the config.
$method=$_SERVER['REQUEST_METHOD'] ?? '';
if ($method!=='GET' && $method!=='HEAD' && $method!=='POST') {
    header('Allow: GET, HEAD, POST');
    json_out(['ok'=>false,'error'=>'method_not_allowed'],405);
}

$input=$method==='POST'?body_json():[];
$deviceId=(string)($input['deviceId']??$_GET['deviceId']??'');

// ---- Public unified link (no deviceId): the config is returned AES-ECB encrypted (hex),
// the TVBox address is written as  https://host/backend/api/sites.php;pk;<key>
// Browsers only see ciphertext. It is never served in plaintext without a key.
if ($deviceId==='') {
    $key=trim(setting('config_key',''));
    if (!preg_match('/^[A-Za-z0-9]{1,16}$/',$key)) json_out(['ok'=>false,'error'=>'config_key_not_set'],503);
    $config=json_decode(setting('tvbox_config_json',''));
    if(!is_object($config)||!isset($config->sites)||!is_array($config->sites))json_out(['ok'=>false,'error'=>'config_missing'],404);
    if(setting('tvbox_global_enabled','1')!=='1')$config->sites=[];
    $enabled=json_decode(setting('tvbox_site_enabled','{}'),true);if(!is_array($enabled))$enabled=[];
    $order=json_decode(setting('tvbox_site_order','{}'),true);if(!is_array($order))$order=[];
    $sites=[];
    foreach($config->sites as $site){
        if(!is_object($site))continue;
        $k=(string)($site->key??'');
        if($k===''||(($enabled[$k]??true)===false))continue;
        $sites[]=$site;
    }
    usort($sites,function($a,$b)use($order){return ($order[(string)($a->key??'')]??9999)<=>($order[(string)($b->key??'')]??9999);});
    $config->sites=$sites;
    $json=json_encode($config,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);
    $k16=str_pad($key,16,"\0");
    // The app treats data starting with "2423" as a different format; avoid that rare collision.
    for($i=0;$i<8;$i++){
        $hex=strtoupper(bin2hex((string)openssl_encrypt($json,'aes-128-ecb',$k16,OPENSSL_RAW_DATA)));
        if($hex!==''&&strncmp($hex,'2423',4)!==0)break;
        $json.=' ';
    }
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $hex;
    exit;
}
if (!preg_match('/^[a-f0-9-]{16,64}$/i',$deviceId)) {
    json_out(['ok'=>false,'error'=>'device_required'],401);
}

// Limit guessing of device IDs: at most 30 failed lookups per IP per 10 minutes.
$ip=client_ip();
if (rate_count('sites_fail',$ip,600)>=30) json_out(['ok'=>false,'error'=>'too_many_attempts'],429);

// Only devices previously registered by the popup API may request the config.
$q=$db->prepare('SELECT authorized FROM devices WHERE id=?');
$q->execute([$deviceId]);
$device=$q->fetch(PDO::FETCH_ASSOC);
if (!$device) { rate_hit('sites_fail',$ip); json_out(['ok'=>false,'error'=>'device_not_registered'],403); }
if (setting('require_verify','1')==='1' && (int)$device['authorized']!==1) {
    json_out(['ok'=>false,'error'=>'device_not_authorized'],403);
}

// Decode as objects (not assoc arrays) so that {} stays {} and [] stays [].
$config=json_decode(setting('tvbox_config_json',''));
if(!is_object($config)||!isset($config->sites)||!is_array($config->sites))json_out(['ok'=>false,'error'=>'尚未配置 TVBox 接口'],404);
if(setting('tvbox_global_enabled','1')!=='1'){$config->sites=[];json_raw_out($config);}
$enabled=json_decode(setting('tvbox_site_enabled','{}'),true);if(!is_array($enabled))$enabled=[];
$order=json_decode(setting('tvbox_site_order','{}'),true);if(!is_array($order))$order=[];
$permissions=json_decode(setting('tvbox_device_permissions','{}'),true);if(!is_array($permissions))$permissions=[];
$allowed=array_key_exists($deviceId,$permissions)?(array)$permissions[$deviceId]:null;
$sites=[];
foreach($config->sites as $site){
    if(!is_object($site))continue;
    $key=(string)($site->key??'');
    if($key===''||(($enabled[$key]??true)===false))continue;
    if($allowed!==null&&!in_array($key,$allowed,true))continue;
    $sites[]=$site;
}
usort($sites,function($a,$b)use($order){
    $ka=(string)($a->key??'');$kb=(string)($b->key??'');
    return ($order[$ka]??9999)<=>($order[$kb]??9999);
});
$config->sites=$sites;
json_raw_out($config);

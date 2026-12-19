<?php
declare(strict_types=1);
require dirname(__DIR__).'/common.php';

// Public TVBox config address (same for everyone). Output is AES-encrypted hex.
$method=$_SERVER['REQUEST_METHOD'] ?? '';
if ($method!=='GET' && $method!=='HEAD' && $method!=='POST') {
    header('Allow: GET, HEAD, POST');
    json_out(['ok'=>false,'error'=>'method_not_allowed'],405);
}

// Address in the app: https://host/backend/api/sites.php;pk;<key>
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

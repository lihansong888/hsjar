<?php
declare(strict_types=1);
require dirname(__DIR__).'/common.php';

// Public TVBox config address (same for everyone). Output is AES-encrypted hex.
$method=$_SERVER['REQUEST_METHOD'] ?? '';
if ($method!=='GET' && $method!=='HEAD' && $method!=='POST') {
    header('Allow: GET, HEAD, POST');
    json_out(['ok'=>false,'error'=>'method_not_allowed'],405);
}

// Address in the app: https://host/backend/api/sites.php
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
// FongMi/TVBox "embedded key" format: hex("$#key#$") + hex(AES-128-CBC ciphertext) + hex(13-char iv).
// The app reads the key and iv out of the data itself, so the address needs no ";pk;key" suffix.
$key=strtolower($key);
$pad=function(string $v):string{return $v.substr('0000000000000000',strlen($v));};
$chars='abcdefghijklmnopqrstuvwxyz0123456789';$iv='';
for($i=0;$i<13;$i++)$iv.=$chars[random_int(0,35)];
$cipher=(string)openssl_encrypt($json,'aes-128-cbc',$pad($key),OPENSSL_RAW_DATA,$pad($iv));
$hex=strtoupper(bin2hex('$#'.$key.'#$').bin2hex($cipher).bin2hex($iv));
http_response_code(200);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo $hex;
exit;

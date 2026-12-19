<?php
declare(strict_types=1);
require dirname(__DIR__).'/common.php';

// This endpoint contains the full TVBox source configuration.
// Never expose it through a browser GET or an anonymous deviceId query.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    json_out(['ok'=>false,'error'=>'method_not_allowed'],405);
}

$input=body_json();
$deviceId=(string)($input['deviceId']??'');
if (!preg_match('/^[a-f0-9-]{16,64}$/i',$deviceId)) {
    json_out(['ok'=>false,'error'=>'device_required'],401);
}

// Only devices previously registered by the popup API may request the config.
$q=$db->prepare('SELECT authorized FROM devices WHERE id=?');
$q->execute([$deviceId]);
$device=$q->fetch(PDO::FETCH_ASSOC);
if (!$device) json_out(['ok'=>false,'error'=>'device_not_registered'],403);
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

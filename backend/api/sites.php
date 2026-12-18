<?php
declare(strict_types=1);
require dirname(__DIR__).'/common.php';
$input=body_json();
$deviceId=(string)($input['deviceId']??$_GET['deviceId']??'');
$config=json_decode(setting('tvbox_config_json',''),true);
if(!is_array($config)||!isset($config['sites'])||!is_array($config['sites']))json_out(['ok'=>false,'error'=>'尚未配置 TVBox 接口'],404);
if(setting('tvbox_global_enabled','1')!=='1'){$config['sites']=[];json_out(['ok'=>true,'config'=>$config,'sites'=>[]]);}
$enabled=json_decode(setting('tvbox_site_enabled','{}'),true);if(!is_array($enabled))$enabled=[];
$order=json_decode(setting('tvbox_site_order','{}'),true);if(!is_array($order))$order=[];
$permissions=json_decode(setting('tvbox_device_permissions','{}'),true);if(!is_array($permissions))$permissions=[];
$allowed=$deviceId!==''&&array_key_exists($deviceId,$permissions)?(array)$permissions[$deviceId]:null;
$sites=[];
foreach($config['sites'] as $site){if(!is_array($site))continue;$key=(string)($site['key']??'');if($key===''||(($enabled[$key]??true)===false))continue;if($allowed!==null&&!in_array($key,$allowed,true))continue;$sites[]=$site;}
usort($sites,function($a,$b)use($order){$ka=(string)($a['key']??'');$kb=(string)($b['key']??'');return ($order[$ka]??9999)<=>($order[$kb]??9999);});
$config['sites']=$sites;
json_out(['ok'=>true,'config'=>$config,'sites'=>$sites]);

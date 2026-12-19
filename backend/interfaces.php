<?php
declare(strict_types=1);
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'),'httponly'=>true,'samesite'=>'Lax']);
session_start();
if (empty($_SESSION['hsjar_admin'])) { header('Location:index.php'); exit; }
if (empty($_SESSION['hsjar_csrf'])) $_SESSION['hsjar_csrf']=bin2hex(random_bytes(32));
require __DIR__.'/common.php';
function eh($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
$csrf=eh($_SESSION['hsjar_csrf']);
$error='';
$configText=setting('tvbox_config_json','');
$cfg=json_decode($configText,true);
if (!is_array($cfg)) $cfg=[];
$enabled=json_decode(setting('tvbox_site_enabled','{}'),true); if(!is_array($enabled))$enabled=[];
$order=json_decode(setting('tvbox_site_order','{}'),true); if(!is_array($order))$order=[];
$permissions=json_decode(setting('tvbox_device_permissions','{}'),true); if(!is_array($permissions))$permissions=[];
$globalOn=setting('tvbox_global_enabled','1')==='1';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!isset($_POST['csrf'])||!hash_equals($_SESSION['hsjar_csrf'],(string)$_POST['csrf'])){http_response_code(403);exit('请求已过期，请刷新页面重试');}
 $newText=trim((string)($_POST['tvbox_config']??''));
 $newCfg=json_decode($newText,true);
 if($newText!=='' && (!is_array($newCfg)||!isset($newCfg['sites'])||!is_array($newCfg['sites']))){
  $error='配置格式错误：请粘贴包含 sites 数组的完整 JSON 配置。原配置未覆盖。';
 } else {
  if($newText!==''){save_setting('tvbox_config_json',$newText);$configText=$newText;$cfg=$newCfg;}
  $enabledIn=$_POST['site_enabled']??[]; if(!is_array($enabledIn))$enabledIn=[];
  $orderIn=$_POST['site_order']??[]; if(!is_array($orderIn))$orderIn=[];
  foreach(($cfg['sites']??[]) as $site){if(!is_array($site))continue;$key=(string)($site['key']??'');if($key==='')continue;$enabled[$key]=isset($enabledIn[$key]);$order[$key]=max(0,(int)($orderIn[$key]??9999));}
  save_setting('tvbox_site_enabled',json_encode($enabled,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
  save_setting('tvbox_site_order',json_encode($order,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
  save_setting('tvbox_global_enabled',isset($_POST['global_enabled'])?'1':'0');
  $newKey=trim((string)($_POST['config_key']??''));
  if($newKey===''||preg_match('/^[A-Za-z0-9]{1,16}$/',$newKey))save_setting('config_key',$newKey);else $error='加密密钥只能是 1-16 位字母或数字，密钥未修改。';
  $permsIn=$_POST['device_sites']??[];if(!is_array($permsIn))$permsIn=[];
  $devices=$db->query('SELECT id FROM devices')->fetchAll(PDO::FETCH_COLUMN);
  foreach($devices as $deviceId){$list=$permsIn[$deviceId]??[];$permissions[$deviceId]=is_array($list)?array_values(array_unique(array_map('strval',$list))):[];}
  save_setting('tvbox_device_permissions',json_encode($permissions,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
  header('Location:interfaces.php?saved=1');exit;
 }
}
$sites=$cfg['sites']??[];
if(is_array($sites)){usort($sites,function($a,$b)use($order){$ka=(string)($a['key']??'');$kb=(string)($b['key']??'');return ($order[$ka]??9999)<=>($order[$kb]??9999);});}
$devices=$db->query('SELECT id,authorized,last_seen FROM devices ORDER BY last_seen DESC')->fetchAll(PDO::FETCH_ASSOC);
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>HSJAR 接口管理</title><style>
*{box-sizing:border-box}body{font:14px system-ui,"Microsoft YaHei",Arial;background:#f3f5f9;color:#202633;margin:0;padding:16px}.wrap{max-width:1100px;margin:auto}.top{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}.top a{color:#1769d2;text-decoration:none}.card{background:#fff;border:1px solid #e8ebf0;border-radius:13px;padding:18px;margin:14px 0}textarea{width:100%;min-height:230px;padding:12px;border:1px solid #d6dce6;border-radius:8px;font:13px/1.5 monospace}.hint{color:#788292;font-size:12px;margin:7px 0}.btn{padding:10px 18px;border:0;border-radius:8px;background:#1769d2;color:white;cursor:pointer}.toggle{display:flex;align-items:center;gap:8px;margin:12px 0;font-weight:600}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:650px}td,th{text-align:left;padding:9px 8px;border-bottom:1px solid #eee}input[type=number]{width:68px;padding:6px;border:1px solid #ddd;border-radius:6px}.sitecheck{white-space:nowrap}.device{border:1px solid #e7eaf0;border-radius:9px;padding:12px;margin:10px 0}.perms{display:flex;flex-wrap:wrap;gap:8px 16px;margin-top:10px}.perms label{font-size:12px}.back{display:inline-block;margin-right:14px}@media(max-width:650px){body{padding:9px}.card{padding:12px}}
</style></head><body><div class="wrap"><div class="top"><h2>HSJAR · 接口管理</h2><div><a class="back" href="index.php">返回后台</a><a href="index.php?logout=1">退出登录</a></div></div>
<?php if(isset($_GET['saved'])):?><p style="color:#16733b">接口设置已保存。</p><?php endif;?><?php if($error!==''):?><p style="color:#b42318"><?=eh($error)?></p><?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=$csrf?>">
<section class="card"><h3>TVBox 完整配置</h3><textarea name="tvbox_config" placeholder="将完整 TVBox JSON 配置粘贴到这里，必须包含 sites 数组。"><?=eh($configText)?></textarea><div class="hint">保留配置中的 spider、wallpaper、lives、sites、parses、rules、ijk、ads 等字段。首次使用请先粘贴完整配置并保存；JSON 必须是标准格式。</div>
<label class="toggle"><input type="checkbox" name="global_enabled" <?=$globalOn?'checked':''?>> 全局接口启用</label>
</section>
<section class="card"><h3>公开加密接口</h3><label>加密密钥（1-16 位字母或数字，留空则不提供公开接口）<input name="config_key" maxlength="16" pattern="[A-Za-z0-9]{1,16}" value="<?=eh(setting('config_key',''))?>" autocomplete="off"></label>
<?php $ck=setting('config_key','');?><?php if($ck!==''):?><div class="hint" style="margin-top:10px">软件里填写的配置地址（所有人共用）：<br><b><?=eh('https://'.($_SERVER['HTTP_HOST']??'').'/backend/api/sites.php;pk;'.$ck)?></b></div><?php endif;?>
<div class="hint">配置内容经 AES 加密后下发，用浏览器打开地址只能看到乱码；地址里的 <code>;pk;密钥</code> 是软件解密用的，别人拿到完整地址仍然可以解开，请不要公开发布。更换密钥后，旧地址立即失效。</div></section>
<section class="card"><h3>站点独立管理（<?=count($sites)?> 个）</h3><div class="hint">取消勾选即可停用单个站点；排序数字越小越靠前。站点 key 作为唯一标识。</div><div class="tablewrap"><table><tr><th>启用</th><th>站点名称</th><th>Key</th><th>接口地址</th><th>排序</th></tr>
<?php foreach($sites as $site):if(!is_array($site))continue;$key=(string)($site['key']??'');if($key==='')continue;$on=$enabled[$key]??true;?>
<tr><td class="sitecheck"><input type="checkbox" name="site_enabled[<?=eh($key)?>]" value="1" <?=$on?'checked':''?>></td><td><?=eh($site['name']??$key)?></td><td><?=eh($key)?></td><td><?=eh($site['api']??'')?></td><td><input type="number" min="0" name="site_order[<?=eh($key)?>]" value="<?=eh($order[$key]??9999)?>"></td></tr>
<?php endforeach;?><?php if(!$sites):?><tr><td colspan="5">请先粘贴完整配置并保存，站点列表会自动读取 sites 数组。</td></tr><?php endif;?></table></div></section>
<section class="card"><h3>设备站点权限（<?=count($devices)?> 台设备）</h3><div class="hint">每台设备勾选允许使用的站点。新设备默认不限制站点；保存后，未勾选的站点将不会下发给该设备。</div>
<?php foreach($devices as $d):$did=$d['id'];$allow=$permissions[$did]??array_map(fn($s)=>(string)($s['key']??''),$sites);?><div class="device"><strong><?=eh($did)?></strong>　<?=((int)$d['authorized']===1?'已授权':'待授权')?>　<small><?=eh($d['last_seen'])?></small><div class="perms"><?php foreach($sites as $site):if(!is_array($site))continue;$key=(string)($site['key']??'');if($key==='')continue;?><label><input type="checkbox" name="device_sites[<?=eh($did)?>][]" value="<?=eh($key)?>" <?=in_array($key,$allow,true)?'checked':''?>> <?=eh($site['name']??$key)?></label><?php endforeach;?></div></div><?php endforeach;?><?php if(!$devices):?><p>暂无设备记录，设备首次连接后会显示在这里。</p><?php endif;?></section>
<button class="btn" type="submit">保存接口设置</button></form></div></body></html>
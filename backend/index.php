<?php
declare(strict_types=1);
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'),'httponly'=>true,'samesite'=>'Lax']);
session_start();
if (empty($_SESSION['hsjar_csrf'])) $_SESSION['hsjar_csrf'] = bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!isset($_POST['csrf']) || !hash_equals($_SESSION['hsjar_csrf'], (string)$_POST['csrf'])) { http_response_code(403); exit('请求已过期，请刷新页面重试'); }
}
require __DIR__.'/common.php';
$config=require __DIR__.'/config.php';
function h($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
$csrf = h($_SESSION['hsjar_csrf']);
if(isset($_GET['logout'])){session_destroy();header('Location:index.php');exit;}
if(isset($_POST['login'])){
 $loginIp=client_ip();
 if(rate_count('login',$loginIp,900)>=8){$error='尝试次数过多，请 15 分钟后再试';}
 elseif(hash_equals((string)$config['admin_user'],(string)($_POST['user']??''))&&!empty($config['admin_password_hash'])&&password_verify((string)($_POST['pass']??''),(string)$config['admin_password_hash'])){session_regenerate_id(true);$_SESSION['hsjar_csrf']=bin2hex(random_bytes(32));$_SESSION['hsjar_admin']=1;rate_clear('login',$loginIp);header('Location:index.php');exit;}
 else{rate_hit('login',$loginIp);$error='账号或密码错误';}
}
if(empty($_SESSION['hsjar_admin'])): ?><!doctype html><html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>HSJAR 后台登录</title><style>*{box-sizing:border-box}body{font:15px Arial;background:#f3f5f9;display:grid;place-items:center;min-height:100vh;margin:0}.panel{background:white;padding:28px;border-radius:14px;width:min(360px,92vw)}input,button{width:100%;padding:12px;margin:8px 0;border:1px solid #ddd;border-radius:8px}button{background:#1769d2;color:white;border:0}</style><form class="panel" method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><h2>HSJAR 后台</h2><?php if(!empty($error))echo '<p>'.h($error).'</p>';?><input name="user" placeholder="管理员账号" required><input name="pass" type="password" placeholder="管理员密码" required><button name="login">登录</button></form></html><?php exit; endif;
if(isset($_POST['save'])){
 $image=setting('image');
 $publicHost=(string)(getenv('HSJAR_PUBLIC_HOST')?:($_SERVER['HTTP_HOST']??''));
 if(!preg_match('/^[A-Za-z0-9.-]+(:\d+)?$/',$publicHost)){$error='无法确定站点域名，请设置环境变量 HSJAR_PUBLIC_HOST';}
 if(isset($_POST['remove_image']))$image='';
 if(isset($_FILES['image_file'])&&($_FILES['image_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
  $f=$_FILES['image_file'];$info=$f['error']===UPLOAD_ERR_OK?@getimagesize($f['tmp_name']):false;$mime=$info['mime']??'';
  $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
  if($f['error']!==UPLOAD_ERR_OK)$error='图片上传失败';
  elseif($f['size']>5*1024*1024)$error='图片不能超过5MB';
  elseif(!$info||!isset($types[$mime]))$error='请选择有效的JPG、PNG、WEBP或GIF图片';
  else{$dir=dirname(__DIR__).'/hsjar-images';if(!is_dir($dir))@mkdir($dir,0755,true);$name=bin2hex(random_bytes(16)).'.'.$types[$mime];if(is_dir($dir)&&move_uploaded_file($f['tmp_name'],$dir.'/'.$name))$image='https://'.$publicHost.'/hsjar-images/'.$name;else $error='图片保存失败，请检查目录权限';}
 }
 if(empty($error)){
  foreach(['title','content','image_width','button1_text','button1_url','button2_text','button2_url'] as $k)save_setting($k,trim((string)($_POST[$k]??'')));
  set_verify_code(trim((string)($_POST['verify_code']??'')));
  save_setting('image',$image);save_setting('popup_enabled',isset($_POST['popup_enabled'])?'1':'0');save_setting('require_verify',isset($_POST['require_verify'])?'1':'0');save_setting('announcement_version',(string)((int)setting('announcement_version','1')+1));
  header('Location:index.php?saved=1');exit;
 }
}
if(isset($_POST['device_action'],$_POST['device_id'])){$q=$db->prepare('UPDATE devices SET authorized=? WHERE id=?');$q->execute([$_POST['device_action']==='authorize'?1:0,(string)$_POST['device_id']]);header('Location:index.php#devices');exit;}
$devices=$db->query('SELECT id,authorized,created_at,last_seen FROM devices ORDER BY last_seen DESC')->fetchAll(PDO::FETCH_ASSOC);$image=setting('image');
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>HSJAR 后台管理</title><style>
*{box-sizing:border-box}body{font:15px system-ui,"Microsoft YaHei",Arial;background:#f3f5f9;color:#202633;margin:0;padding:16px}.wrap{max-width:960px;margin:auto}.top{display:flex;justify-content:space-between;align-items:center}.top a{color:#1769d2;text-decoration:none}.card{background:#fff;border:1px solid #e8ebf0;border-radius:13px;padding:20px;margin:15px 0}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.field{margin-bottom:14px}.full{grid-column:1/-1}label{display:block;font-weight:600;margin-bottom:6px}input[type=text],input[type=url],input[type=number],textarea{width:100%;padding:11px;border:1px solid #d6dce6;border-radius:8px;font:inherit}textarea{min-height:125px}.hint{font-size:12px;color:#788292;margin-top:5px}.check{display:flex;gap:8px;align-items:center;margin:10px 0}.check input{width:auto}.btn{padding:10px 16px;border:0;border-radius:8px;background:#1769d2;color:white;cursor:pointer}.red{background:#c43b43}.gray{background:#667085}.preview{display:flex;gap:14px;align-items:center;margin:12px 0}.preview img{max-width:190px;max-height:120px;object-fit:contain;border:1px solid #ddd;border-radius:8px}.tablewrap{overflow:auto}table{width:100%;min-width:600px;border-collapse:collapse}td,th{text-align:left;padding:10px 8px;border-bottom:1px solid #eee}td:first-child{overflow-wrap:anywhere;max-width:300px}.inline{display:inline}.status{font-size:12px;padding:4px 8px;border-radius:20px;background:#fff0d5;color:#946200}.yes{background:#e4f7eb;color:#16733b}@media(max-width:650px){.grid{grid-template-columns:1fr}.full{grid-column:auto}.card{padding:15px}}
</style></head><body><div class="wrap"><div class="top"><h2>HSJAR · 后台管理</h2><a href="interfaces.php" style="margin-right:14px">接口管理</a><a href="?logout=1">退出登录</a></div>
<?php if(isset($_GET['saved'])):?><p style="color:#16733b">设置已保存</p><?php endif;?><?php if(!empty($error)):?><p style="color:#b42318"><?=h($error)?></p><?php endif;?>
<form class="card" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=$csrf?>"><h3>公告弹窗</h3><label class="check"><input type="checkbox" name="popup_enabled" <?=setting('popup_enabled','1')==='1'?'checked':''?>> 开启公告弹窗</label><div class="hint" style="margin-bottom:12px">关闭后，公告不再弹出。注意：如果下方开启了验证码，尚未验证的设备仍会弹出验证框，否则它们会被卡住。</div><div class="grid">
<div class="field full"><label>公告标题</label><input type="text" name="title" value="<?=h(setting('title','公告'))?>"></div>
<div class="field full"><label>公告内容</label><textarea name="content"><?=h(setting('content'))?></textarea></div>
<div class="field full"><label>公告图片（仅一张）</label><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif"><div class="hint">选择本地图片上传或替换；支持 JPG、PNG、WEBP、GIF，最大 5MB。不选择则保留当前图片。</div>
<?php if($image!==''):?><div class="preview"><img src="<?=h($image)?>" alt="当前图片"><div>当前图片<label class="check"><input type="checkbox" name="remove_image"> 删除图片</label></div></div><?php else:?><div class="hint">未上传图片时，客户端自动隐藏图片区域。</div><?php endif;?></div>
<div class="field"><label>图片占比（%）</label><input type="number" name="image_width" min="10" max="60" value="<?=h(setting('image_width','28'))?>"><div class="hint">图片区域固定正方形，随弹窗自适应；图片仅展示，不设置点击跳转。</div></div></div>
<h3>底部自定义按钮一</h3><div class="grid"><div class="field"><label>按钮一文字</label><input type="text" name="button1_text" value="<?=h(setting('button1_text',setting('button_text')))?>"></div><div class="field"><label>按钮一链接</label><input type="url" name="button1_url" value="<?=h(setting('button1_url',setting('button_url')))?>" placeholder="https://..."></div></div><h3>底部自定义按钮二</h3><div class="grid"><div class="field"><label>按钮二文字</label><input type="text" name="button2_text" value="<?=h(setting('button2_text'))?>"></div><div class="field"><label>按钮二链接</label><input type="url" name="button2_url" value="<?=h(setting('button2_url'))?>" placeholder="https://..."></div></div>
<h3>验证码设置</h3><label class="check"><input type="checkbox" name="require_verify" <?=setting('require_verify','1')==='1'?'checked':''?>> 开启验证码（关闭后无需验证即可进入）</label><div class="field"><label>验证码</label><input type="text" name="verify_code" value="<?=h(get_verify_code())?>"></div><button class="btn" name="save" value="1">保存全部设置</button></form>
<section class="card" id="devices"><h3>设备授权管理（<?=count($devices)?> 台）</h3><div class="tablewrap"><table><tr><th>设备 ID</th><th>配置链接</th><th>状态</th><th>首次登记</th><th>最近上线</th><th>操作</th></tr><?php foreach($devices as $d):?><tr><td><?=h($d['id'])?></td><td><button type="button" class="btn gray" data-copy="<?=h('https://'.($_SERVER['HTTP_HOST']??'').'/backend/api/sites.php?deviceId='.$d['id'])?>" onclick="navigator.clipboard.writeText(this.dataset.copy).then(()=>{this.textContent='已复制';setTimeout(()=>this.textContent='复制链接',1500)})">复制链接</button></td><td><span class="status <?=$d['authorized']?'yes':''?>"><?=$d['authorized']?'已授权':'待授权'?></span></td><td><?=h($d['created_at'])?></td><td><?=h($d['last_seen'])?></td><td><form class="inline" method="post"><input type="hidden" name="csrf" value="<?=$csrf?>"><input type="hidden" name="device_id" value="<?=h($d['id'])?>"><button class="btn <?=$d['authorized']?'red':'gray'?>" name="device_action" value="<?=$d['authorized']?'revoke':'authorize'?>"><?=$d['authorized']?'撤销授权':'批准授权'?></button></form></td></tr><?php endforeach;?><?php if(!$devices):?><tr><td colspan="6">暂无设备记录</td></tr><?php endif;?></table></div></section></div></body></html>

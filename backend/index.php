<?php
declare(strict_types=1);
session_start();
require __DIR__.'/common.php';
$config = require __DIR__.'/config.php';
function h($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
if(isset($_POST['login'])){
    $hash=$config['admin_password_hash'];
    if($hash!=='' && hash_equals($config['admin_user'],(string)$_POST['user']) && password_verify((string)$_POST['pass'],$hash)){
        $_SESSION['hsjar_admin']=1; header('Location: index.php'); exit;
    }
    $error='账号或密码错误；请先配置 HSJAR_ADMIN_PASSWORD_HASH。';
}
if(isset($_GET['logout'])){session_destroy();header('Location: index.php');exit;}
if(empty($_SESSION['hsjar_admin'])):
?><!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>HSJAR 管理登录</title>
<style>body{font:16px Arial;background:#f3f5f8;display:grid;place-items:center;min-height:90vh}.panel{background:white;padding:28px;border-radius:14px;width:min(340px,85vw)}input,button{box-sizing:border-box;width:100%;padding:12px;margin:8px 0}</style>
<form class="panel" method="post"><h2>HSJAR 后台</h2><?php if(!empty($error))echo '<p>'.h($error).'</p>';?><input name="user" placeholder="管理员账号" required><input name="pass" type="password" placeholder="管理员密码" required><button name="login">登录</button></form>
<?php exit; endif;
if(isset($_POST['save'])){
    $image=setting('image');
    if(isset($_POST['remove_image'])) $image='';
    if(isset($_FILES['image_file']) && ($_FILES['image_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
        $file=$_FILES['image_file'];
        if($file['error']!==UPLOAD_ERR_OK) $error='图片上传失败，请重新选择。';
        elseif($file['size']>5*1024*1024) $error='图片不能超过 5MB。';
        else {
            $finfo=new finfo(FILEINFO_MIME_TYPE); $mime=$finfo->file($file['tmp_name']);
            $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
            if(!isset($types[$mime])) $error='仅支持 JPG、PNG、WEBP、GIF 图片。';
            else {
                $dir=dirname(__DIR__).'/hsjar-images';
                if(!is_dir($dir)) mkdir($dir,0755,true);
                $name=bin2hex(random_bytes(16)).'.'.$types[$mime];
                if(move_uploaded_file($file['tmp_name'],$dir.'/'.$name)) $image='https://'.$_SERVER['HTTP_HOST'].'/hsjar-images/'.$name;
                else $error='图片保存失败，请检查网站目录权限。';
            }
        }
    }
    if(empty($error)){
        foreach(['title','content','button_text','button_url','verify_code'] as $k) save_setting($k,trim((string)($_POST[$k]??'')));
        save_setting('image',$image);
        save_setting('require_verify',isset($_POST['require_verify'])?'1':'0');
        save_setting('announcement_version',(string)((int)setting('announcement_version','1')+1));
        header('Location: index.php?saved=1');exit;
    }
}
if(isset($_POST['revoke'])){$s=$db->prepare('UPDATE devices SET authorized=0 WHERE id=?');$s->execute([(string)$_POST['revoke']]);header('Location: index.php');exit;}
$devices=$db->query('SELECT id,authorized,created_at,last_seen FROM devices ORDER BY last_seen DESC')->fetchAll(PDO::FETCH_ASSOC);
?><!doctype html><html lang="zh-CN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>HSJAR 设备管理</title>
<style>body{font:15px Arial;background:#f3f5f8;margin:0;padding:18px;color:#222}.wrap{max-width:850px;margin:auto}.card{background:#fff;padding:20px;border-radius:12px;margin:14px 0}input,textarea{box-sizing:border-box;width:100%;padding:10px;margin:6px 0 14px;border:1px solid #ccd2da;border-radius:6px}textarea{min-height:110px}button{padding:9px 14px;border:0;border-radius:6px;background:#1769d2;color:white}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:8px;border-bottom:1px solid #eee;word-break:break-all}</style><div class="wrap"><h2>HSJAR · 设备管理</h2><p><a href="?logout=1">退出登录</a></p><?php if(isset($_GET['saved']))echo '<p>保存成功</p>';?>
<form class="card" method="post" enctype="multipart/form-data"><h3>公告与验证设置</h3>
<label>公告标题</label><input name="title" value="<?=h(setting('title','公告'))?>">
<label>公告内容</label><textarea name="content"><?=h(setting('content'))?></textarea>
<label>公告图片（选择本地图片上传，支持 JPG / PNG / WEBP / GIF，最大 5MB）</label><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif"><?php if(setting('image')):?><p><img src="<?=h(setting('image'))?>" style="max-width:180px;max-height:120px;object-fit:contain;border:1px solid #ddd;border-radius:6px"></p><label><input style="width:auto" type="checkbox" name="remove_image"> 删除当前图片</label><?php endif;?>
<label>底部按钮文字</label><input name="button_text" value="<?=h(setting('button_text'))?>">
<label>底部跳转 URL</label><input name="button_url" value="<?=h(setting('button_url'))?>">
<label>统一验证码</label><input name="verify_code" value="<?=h(setting('verify_code'))?>">
<label><input style="width:auto" type="checkbox" name="require_verify" <?=setting('require_verify','1')==='1'?'checked':''?>> 开启验证码验证</label><br><button name="save">保存设置</button></form>
<div class="card"><h3>设备授权（<?=count($devices)?>）</h3><table><tr><th>设备 ID</th><th>状态</th><th>最近上线</th><th>操作</th></tr><?php foreach($devices as $d):?><tr><td><?=h($d['id'])?></td><td><?=$d['authorized']?'已授权':'未授权'?></td><td><?=h($d['last_seen'])?></td><td><form method="post"><button name="revoke" value="<?=h($d['id'])?>">撤销授权</button></form></td></tr><?php endforeach;?></table></div></div></html>

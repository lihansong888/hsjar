<?php
require dirname(__DIR__).'/common.php';
$in=body_json(); $device=touch_device((string)($in['deviceId']??''));
$code=trim((string)($in['code']??''));
if ($code==='' || !hash_equals(setting('verify_code',''),$code)) json_out(['ok'=>false,'error'=>'验证码错误'],403);
$s=$db->prepare('UPDATE devices SET authorized=1 WHERE id=?'); $s->execute([$device['id']]);
json_out(['ok'=>true,'authorized'=>true]);

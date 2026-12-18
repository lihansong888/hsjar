<?php
declare(strict_types=1);
require dirname(__DIR__).'/common.php';
$in=body_json();
$device=touch_device((string)($in['deviceId']??''));
$ip=client_ip();
// 每台设备 10 分钟内最多失败 5 次，每个 IP 最多失败 20 次
if(rate_count('verify_dev',$device['id'],600)>=5||rate_count('verify_ip',$ip,600)>=20)json_out(['ok'=>false,'error'=>'too_many_attempts'],429);
$code=trim((string)($in['code']??''));
$real=get_verify_code();
if($code===''||$real===''||!hash_equals($real,$code)){
    rate_hit('verify_dev',$device['id']); rate_hit('verify_ip',$ip);
    json_out(['ok'=>false,'error'=>'验证码错误'],403);
}
rate_clear('verify_dev',$device['id']);
$s=$db->prepare('UPDATE devices SET authorized=1 WHERE id=?'); $s->execute([$device['id']]);
json_out(['ok'=>true,'authorized'=>true]);

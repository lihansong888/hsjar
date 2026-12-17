<?php
require dirname(__DIR__).'/common.php';
$in=body_json(); $device=touch_device((string)($in['deviceId']??''));
json_out(['ok'=>true,'authorized'=>(int)$device['authorized']===1,'requireVerify'=>setting('require_verify','1')==='1']);

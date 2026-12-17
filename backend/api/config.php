<?php
require dirname(__DIR__).'/common.php';
$in=body_json(); $device=touch_device((string)($in['deviceId']??''));
$require=setting('require_verify','1')==='1';
json_out(['ok'=>true,'title'=>setting('title','公告'),'content'=>setting('content',''),'image'=>setting('image',''),'buttonText'=>setting('button_text',''),'buttonUrl'=>setting('button_url',''),'requireVerify'=>$require,'authorized'=>!$require || (int)$device['authorized']===1,'announcementVersion'=>setting('announcement_version','1')]);

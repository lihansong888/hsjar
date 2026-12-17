# HSJAR 后台

PHP 8.1+，需要 PDO_SQLite。将 backend 目录部署到 HTTPS 网站。

首次部署前，在 PHP 环境变量中设置：
- HSJAR_ADMIN_USER
- HSJAR_ADMIN_PASSWORD_HASH（由 password_hash('你的密码', PASSWORD_DEFAULT) 生成）

管理页面尚待补齐；当前提供设备登记、公告配置读取、验证码验证 API。配置项可直接写入 SQLite settings 表，键名：title、content、image、button_text、button_url、require_verify、verify_code、announcement_version。

API：
- POST api/config.php：{ "deviceId": "UUID" }
- POST api/status.php：{ "deviceId": "UUID" }
- POST api/verify.php：{ "deviceId": "UUID", "code": "验证码" }

请勿在公网使用空密码或 HTTP。

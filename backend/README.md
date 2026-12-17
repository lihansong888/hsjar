# HSJAR 后台

PHP 8.1+，需要 PDO_SQLite。将整个 `backend` 目录部署到 HTTPS 网站，确保 PHP 对 `backend/data` 有写入权限。

## 首次部署

在 PHP 环境变量中设置：
- `HSJAR_ADMIN_USER`：管理员账号
- `HSJAR_ADMIN_PASSWORD_HASH`：管理员密码的 password_hash 哈希值

生成密码哈希：
```bash
php -r "echo password_hash('请替换为自己的强密码', PASSWORD_DEFAULT), PHP_EOL;"
```

把输出的哈希填入环境变量 `HSJAR_ADMIN_PASSWORD_HASH`。不要把明文密码写进仓库。首次打开 `/backend/index.php` 登录后台。

## 后台功能

- 编辑公告标题和正文
- 设置公告图片 HTTPS 地址
- 设置底部跳转按钮文字和 URL
- 设置统一验证码
- 开启/关闭验证码验证
- 查看设备 ID、授权状态和最近上线时间
- 撤销设备授权

设备撤销后，客户端下次启动会重新向服务器检查状态；同一公告版本下，未授权设备仍会显示验证区域。

## API

- POST `api/config.php`：`{ "deviceId": "UUID" }`，登记设备并返回公告和授权状态
- POST `api/status.php`：`{ "deviceId": "UUID" }`，查询设备授权状态
- POST `api/verify.php`：`{ "deviceId": "UUID", "code": "验证码" }`，验证成功后授权设备

验证码不会通过公告配置接口下发。请只使用 HTTPS，不要开放数据库目录。

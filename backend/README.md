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

## 安全设置（重要）

- **保护数据库目录**：`backend/data/.htaccess` 只对 Apache 生效。如果使用 Nginx（含宝塔），必须在站点配置中加入：
  ```nginx
  location ~ ^/backend/data/ { deny all; }
  location ~ ^/backend/(config|common)\.php$ { deny all; }
  ```
  部署后请用浏览器访问 `https://你的域名/backend/data/hsjar.sqlite`，应返回 403/404，而不是下载文件。
- **验证码加密存储**：验证码使用管理员密码哈希派生的密钥加密后存入数据库。更换 `HSJAR_ADMIN_PASSWORD_HASH` 后需在后台重新填写一次验证码。
- **失败次数限制**：设备验证码每 10 分钟最多失败 5 次（同一 IP 20 次）；后台登录每 15 分钟最多失败 8 次；同一 IP 每小时最多登记 120 台新设备（多人共用一个出口 IP 时可用环境变量 `HSJAR_NEWDEV_PER_HOUR` 调大）。
- **反向代理/CDN**：默认只信任 `REMOTE_ADDR`。如果站点放在可信的反向代理或 CDN 之后，设置环境变量 `HSJAR_TRUST_PROXY=1`，否则所有访客会被当成同一个 IP。
- **图片域名**：默认使用请求的 Host 生成图片地址，建议设置环境变量 `HSJAR_PUBLIC_HOST=你的域名`。

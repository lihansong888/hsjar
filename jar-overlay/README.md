# JAR overlay

此目录覆盖上游 `gzlinz2/TVBox-jar` 的同路径源码。GitHub Actions 会检出上游工程、应用覆盖文件、编译 release，再从 dex 中提取 `com.github.catvod.spider` / `com.github.catvod.parser` 生成 `custom_spider.jar`。

## 当前入口与能力

- `Init.init(Context)` 调用 `PopupManager.start(context)`。
- 弹窗支持公告标题/正文、单张 HTTPS 图片、验证码区域、底部自定义跳转按钮。
- 验证成功后移除整个验证区域，公告与跳转按钮保留。
- 设备使用本地 UUID；服务端记录授权状态。撤销后，未授权设备再次启动会重新显示验证。
- API 地址暂时使用占位值 `https://YOUR-DOMAIN.example/backend/api/`，待后台域名确定后再替换。

## 兼容性边界

这不是修改宿主 APK 的启动 Activity，而是通过自定义爬虫 JAR 的初始化入口启动弹窗。因此，宿主必须实际调用 `com.github.catvod.spider.Init.init(Context)`，且传入有效 Context；未加载此 JAR 或不调用该入口的软件，不会被它控制。不能承诺所有 TVBox 分支/空壳软件都在启动瞬间弹窗。

Android 侧使用原生 API，目标底包最低 SDK 为 16（Android 4.1）。实际运行仍需在不同宿主中测试。


最近一次工程修订：加入构建产物大小检查，拒绝空 DEX/JAR；后续构建会对 JAR 内 classes.dex 做实际提取验证。

构建触发记录：2026-12-18。

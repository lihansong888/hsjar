# 合并版 custom_spider.jar

底包为 `fqu2003/tvbox` 的 `yl/6_XBPQ1.jar`（含 XBPQ、XPath、XYQHiker、Alist、Bili、PushAgent 等），
在其 `Init.init()` 开头加入了一行 `PopupManager.start(context)`，并加入本仓库的弹窗代码（`jar-overlay` 中的 `PopupManager`）。

- 底包是第三方编译、混淆过的二进制，无源码，来源和安全性请自行判断。
- 本目录的 JAR 由手工合并，不是 `.github/workflows/build-jar.yml` 的产物；该工作流仍基于 `gzlinz2/TVBox-jar` 构建，不含 XBPQ。
- MD5 见 `custom_spider.jar.md5`。

# DNSMgr Lite

仓库地址：[https://github.com/Marukon/DNSMgr-Lite](https://github.com/Marukon/DNSMgr-Lite)

从 [彩虹聚合 DNS 管理系统](https://github.com/netcccyun/dnsmgr) 派生的个人 DNS 工作台。添加 DNS 厂商账户，导入域名，在同一界面查询、添加、编辑、启停和批量删除解析记录。保留 Cloudflare 普通 DNS 及代理开关、原项目的 22 个 DNS 适配器，以及成员的域名权限、动态口令和操作日志。部分厂商不提供启停、线路、权重或备注；操作按厂商能力显示。

个人版移除了容灾切换、定时切换、证书申请与部署、CF 优选 IP 和域名分类，也移除了计划任务、自动通知、内置更新、MCP、QQ 机器人及 Cloudflare 非 DNS 工具入口。精简界面保留单条增改和批量启停／删除，旧版的跨域批量编辑、记录分组、别名和文件导入入口已移除。解析由原厂商托管；从面板移除一个域名时，厂商侧的区域与记录保持原样。

## 启动

需要 **PHP 8.2+**，启用 `curl`、`pdo_sqlite`（SQLite 3.35+）、`intl`、`mbstring`、`dom`、`simplexml` 和会话支持。无需安装 ThinkPHP、Composer、Node.js、MySQL 或 Docker Compose。前端使用服务端渲染、一个样式表和一个增强本页全选的脚本。

在项目目录中初始化管理员，按提示输入密码（12–72 字节）：

```sh
php bin/dnsmgr.php init admin
php -S 127.0.0.1:8080 -t public public/router.php
```

打开 [http://127.0.0.1:8080](http://127.0.0.1:8080)，登录后进入 **DNS 账户 → 添加 DNS 账户**。保存厂商凭据后，点 **读取域名**，勾选域名并导入。域名列表中的 **解析** 可以查看或修改记录。优先使用只授权所需区域的凭据。

Windows 原生终端直接运行初始化时，PHP 会从标准输入读取密码；如需掩码输入，可在 PowerShell 7 使用 `(Read-Host '管理员密码' -MaskInput) | php bin/dnsmgr.php init admin`。忘记密码时，在服务器上运行 `php bin/dnsmgr.php reset-password admin`；已启用的动态口令继续有效。

### 服务端部署

将站点根目录指向 **`public/`**，以 HTTPS 提供面板。内置 PHP 服务器用于本机预览。在现有 Nginx/PHP-FPM 的站点里加入：

```nginx
location / {
    try_files $uri /index.php?$query_string;
}
```

PHP-FPM 入口设为 `public/index.php`。Apache 可使用随附的 `public/.htaccess`。站点应部署在域名根路径，使用原来的 `/api/…` 对接时须让这些路径路由到 `index.php`。

本地数据默认写入 `storage/dnsmgr.sqlite`，可通过 `DNSMGR_DB` 指定 **public 之外的绝对路径**。初始化和 PHP-FPM 应用同一个数据库路径，并让 PHP 运行账户能写入其目录。SQLite 文件包含厂商凭据；限制其读权限并定期备份。若经过 HTTPS 反向代理，在 PHP 进程中设置 `DNSMGR_BASE_URL=https://dns.example.com`，用于链接生成和安全会话 Cookie。厂商账户选择“使用代理服务器”时，用 `DNSMGR_PROXY` 为 PHP 进程设置代理地址。

厂商 HTTPS 请求校验 TLS 证书。PowerDNS 账户沿用上游的 HTTP 接口配置，建议只在本机或受信任的私网使用。

### 从旧版迁移

如果没有旧库，使用上面的 `init`。从旧版切换时，先备份源库，并在切换前停止旧实例的自动解析修改任务。浏览器和命令行迁移均需额外启用 `pdo_mysql`。

#### 浏览器迁移

1. 在主机面板的文件管理器中，在 **Lite 根目录**创建 `storage/migration.key`（位于 `public/` 外），写入一行临时密钥：32–128 个字母、数字、连字符或下划线。建议用密码管理器随机生成；让 PHP 运行账户能读取此文件、写入 SQLite 所在目录。
2. 用 HTTPS 打开 Lite 首页，或直接访问 `/index.php?r=/migrate`。填入**服务器上旧版项目的绝对目录**和刚才的密钥，点击 **迁移到 SQLite**。PHP 须能读取该目录中的 `.env` 并连到旧库。若 PHP 配置了 `open_basedir`，把旧版目录加入允许范围。
3. 核对各项导入数量，再用原账户登录。成功后迁移入口自动关闭，可从文件管理器移出临时密钥。

网页只向 Lite 当前配置的空 SQLite 写入；不要先执行 `init`。默认路径为 `storage/dnsmgr.sqlite`，也可由站点的 `DNSMGR_DB` 指定。浏览器填写的是服务器目录；旧版仅在另一台电脑上时，请先由站点管理员提供可读的旧版目录和可达的 MySQL 地址。入口默认关闭；本机以 PHP 内置服务器监听回环地址时，可用 HTTP 预览。

#### 命令行迁移

在 Lite 目录内运行：

```sh
php bin/migrate.php "/路径/旧版 dnsmgr"
```

脚本读取旧版根目录 `.env` 的 `[DATABASE]` 配置，自动连接 MySQL/MariaDB、识别表前缀、初始化目标 SQLite，并打印各表导入数量。可直接传入 `.env` 文件路径；在原目录升级且保留了 `.env` 时，也可省略路径。如果旧版在 Docker 中使用容器服务名连接数据库，请在原网络内运行脚本，或给脚本提供一份使用可达地址的旧版 `.env` 配置。

默认输出到 `storage/dnsmgr.sqlite`，也可在命令末尾指定 SQLite 文件路径（设了 `DNSMGR_DB` 时，以它作为默认路径）。脚本只读源库，用事务写入目标，遇错回滚，并拒绝覆盖已有数据。不要先对同一个目标执行 `init`。使用自定义目标时，启动 Lite 前把 `DNSMGR_DB` 指到该文件。

保留 DNS 账户和凭据、域名及其 ID、现有用户密码、域名权限、TOTP、API 密钥、历史日志，以及已配置的 DNS 厂商代理；`DNSMGR_PROXY` 可覆盖导入的代理地址。解析记录继续由厂商托管。迁移会保留含下划线等旧版 DNS 区域名；若域名表有无法识别的区域名，会提示实际读取的数据库、表名和记录 ID，并回滚。未匹配到已导入域名的旧权限会略过并计数。分类、计划任务、证书和通知配置随旧版保留。迁移后用原账户登录，先读回测试域名的记录，再切换访问入口。

单独管理数据库凭据时，可设置 `DNSMGR_LEGACY_DSN`、`DNSMGR_LEGACY_USER` 后运行 `php bin/dnsmgr.php import-mysql [表前缀]`；密码从标准输入读取。

## DNS API

在 **设置 → DNS API** 开启对接。保留 `/api/domain`、`/api/domain/{id}` 和 `/api/record/{data|add|update|delete|status|remark|batch}/{id}`。使用表单 POST，沿用 `uid`、Unix 秒级 `timestamp` 和 `sign = md5(uid + timestamp + API密钥)`（按字符串拼接，时间窗 ±300 秒）。凭据与接口仅通过 HTTPS 使用。批量 API 支持启用、暂停、删除，以及厂商支持时的独立备注修改。

PowerDNS 和 Technitium 使用稳定记录 ID；从旧版切换后，先重新读取解析列表再用新 ID 操作。域名临时登录链接由启用了该域名临时访问的 API 生成，有效期 15 分钟、仅可使用一次，进入后限于对应域名。旧入口生成的临时链接需重新生成。

## 本地检查

运行 `php tests/smoke.php` 可检查适配器加载、解析列表、线路和写入路径，以及迁移和非空数据库保护。采用 Apache-2.0 许可，保留上游项目历史和 [LICENSE](LICENSE)。

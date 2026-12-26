# KnotholeDisk（树洞网盘）

自托管 PHP 云盘系统，支持本地/对象存储、分片上传与秒传、目录与分享管理、回收站、WebDAV、配额与流量计费、卡密、商城订单、付费文件解锁、消息中心与系统 API。

## 运行环境

- PHP 8.1+（启用 `pdo_mysql`、`mbstring`、`curl`、`zip`）
- MySQL 5.7+ / MariaDB 10.3+
- Web 服务器指向项目根目录，并为 `file/`、`private_uploads/`、`storage/` 禁止直接访问
- 开发依赖：Composer 2

## 快速开始

```bash
composer install
cp config.example.php config.php
# 编辑 config.php 填写数据库连接信息
# 浏览器访问 /install/ 完成初始化安装，并创建 install/install.lock
```

命令行升级数据库：

```bash
php install/update.php
```

## 目录结构

```text
bootstrap.php              统一 Web 启动入口（所有页面/动作入口均 require 它）
config/                    版本与更新签名常量（config.php 为用户数据库配置，不入库）
src/                       现代 PHP 领域层（PSR-4: KnotholeDisk\）
  Core/                    App、Bootstrap、Auth/AuthContext、SessionStoreInterface/NativeSessionStore/
                           ArraySessionStore、UnauthenticatedException、BusinessException、SessionToken、
                           Settings、Logger、ErrorHandler、Request、ApiCode 等基础设施
  Http/                    统一 HTTP 层：Request、Response、HttpException、ApplicationContext、Controller、
                           ApplicationServices（组合根）与 Services/{File,User,Admin,Billing}Services 四组懒加载工厂，
                           以及 Web、Actions、Admin、User、Pay、Tour、Install、Api 控制器
  Database/                ConnectionInterface、PDO Connection、DatabaseException、SqlExpression
  File/                    FileRecord、FolderRecord、FolderPathNode、UploadSession、FileShareInfo、FileShareUpdate DTO，
                           文件仓储/策略/密码/生命周期/清理服务、FileSortService 排序持久化，
                           Upload/ 下的上传校验、分片与落库协作服务
  Billing/                 订单/商品/文件付费订单/卡密记录 DTO（ShopProductRecord、ShopOrderRecord、
                           FilePaymentOrderRecord、CardRecord、CardRedemptionRecord）、结果对象
                           （OperationResult、ShopOrderResult、FilePaymentResult、PaymentSelection、PaymentSubject）、
                           枚举与订单/支付/卡密服务
  Message/                 站内消息记录/线程/会话摘要 DTO（MessageRecord、MessageThread、MessageThreadLookup、
                           UserConversationRecord、AdminConversationRecord 等）与状态枚举
  User/OAuth/              OAuth state 服务、profile 客户端与账号绑定器（UserOAuthService 仅负责流程编排）
  User/                    配额（QuotaSummary/QuotaCheckResult）、流量、钱包、商城/用户记录 DTO、
                           请求输入 DTO（Input/、Upload/）、配额周期与预警
  Api/                     声明式 ApiRouter、Auth/ 下 API 令牌与注册服务、ApiInput/UploadedFiles 请求 DTO、
                           ApiServiceFactory、DriveServiceFactory、DriveAccess/DriveFormatter/DriveStorage/DriveFileWriter、
                           系统 API 服务与接口清单
  Storage/                 StorageInterface、StorageFactory 与各存储驱动/客户端适配器
  Security/                CsrfGuard（请求级 CSRF/同源守卫）、验证码、登录限流、OAuth 客户端、HTML 清洗
  Mail/                    邮件发送与邮箱验证码
  Moderation/              图片/内容审核
  WebDav/                  WebDAV 协议入口 WebDavServer 与 Handler/ 下按方法拆分的处理器（PROPFIND/GET/PUT/MKCOL/DELETE/MOVE-COPY）
  Update/                  数据库迁移器、更新客户端、包部署/校验、Markdown 渲染
  Install/                 安装器、Schema 执行器与 CLI 升级命令
  Support/                 View、Navigation、SitePath、Asset、Http、Security、StatusPage 等无状态工具
templates/                 视图模板（layout / pages / admin / user / tour / errors / common）
assets/                    css、js、图片（第三方库置于独立文件或 vendor 命名）
admin/  user/  pay/  tour/  install/
                           薄入口适配器：仅完成启动与一行 `Controller::run()` 委托，业务逻辑全部位于 src/Http
database/migrations/       数据库结构迁移（单一基线 0001_schema_baseline.php，结构以 install/install.sql 为唯一来源）
tests/                     PHPUnit 单元测试与 Support 测试替身
includes/                  仅保留第三方 SDK 与 includes/vendor（不修改其内部代码）
```

## 启动与请求模型

1. 所有入口文件保持同一形态：准备可选的 `$bootOptions`（`session`、`bot_filter`、`install`、`debug`），后台入口额外 `define('IN_ADMIN', true)`，`require bootstrap.php` 后只调用 `\KnotholeDisk\Http\...Controller::run()`，不包含业务分支、SQL 或超全局访问。
2. `Bootstrap::boot()` 分阶段完成：常量定义、PSR-4 与 SDK 自动加载、错误处理与安全头注册、Session 配置、可选机器人过滤、数据库连接与表初始化探测、配置加载与版本检查、请求上下文初始化并捕获 `Http\Request`、登录态识别、IP 黑名单与存储驱动初始化；传入 `install => true` 时只完成启动准备并捕获请求，跳过数据库、配置读取与存储初始化，供安装向导复用。
3. 控制器继承 `Http\Controller`，构造器接收 `Http\ApplicationContext`，`handle(): Http\Response` 返回统一响应对象，由 `Controller::run()` 发送；控制器通过 `$this->ctx->services()->{file,user,admin,billing}()` 获取各领域协作服务（懒加载共享工厂），不在控制器内重复 `new` 领域服务；业务异常 `BusinessException` 由 `ErrorHandler`/控制器转换为可读提示，系统异常仅记录日志并返回通用错误。
4. 领域服务不直接访问 `$_GET`/`$_POST`/`$_COOKIE`/`$_SESSION`/`$_SERVER`/`$_FILES`，也不得回退到 `App::` 全局上下文或直接读取 `SYS_KEY` 等运行时全局常量：数据库、会话、系统密钥和站点 URL 都通过构造器/服务工厂显式注入（`DomainDependencyTest` 扫描 `File/User/Billing/Message/Api/Security/Admin` 域）；仅 `Http\Request`、`NativeSessionStore`、`SessionToken`、`Bootstrap`、`ErrorHandler` 等 HTTP 适配边界允许读取超全局或运行时状态。鉴权守卫抛出 `UnauthenticatedException`，由 `ErrorHandler` 统一转换为 HTTP 401 JSON 或登录重定向。
5. 系统 API 入口（`api.php`）委托 `ApiRouter` 声明式分发，并与 `ApiManifest` 在单元测试中保持 1:1 双向同步；所有 API action 走同一条声明式路由（无 custom 分支），请求参数统一为 `Api\ApiInput`、上传文件为 `Api\UploadedFiles`，服务由 `ApiServiceFactory` 创建；网盘 API 经 `DriveServiceFactory` 与拆分的 `DriveAccess/DriveFormatter/DriveStorage/DriveFileWriter` 调度。Web AJAX 入口（`ajax.php`）委托 `Http\Web\AjaxController` 与动作控制器。

## 视图与前端资源

- 所有模板位于 `templates/`，模板文件返回闭包：`return static function (array $data): void { ... };`，由 `View::render()`/`View::capture()` 调用；`View::htmlPage()` 自动套用 `layout/header.php` 与 `layout/footer.php`，`View::htmlAdmin()` 套用 `admin/layout/header.php` 与 `admin/layout/footer.php`。后台订单管理、付费文件订单、提现审核的标签映射、状态/操作判定与页面数据组装已下沉到 `Admin\Presenter\AdminOrderPresenter` 及只读视图 DTO，模板只保留遍历、转义与结构输出。
- 模板输出统一经过 `View::e()` 转义；禁止在模板及根目录 HTML 中写 `style="..."`、`href="javascript:"`、内联 `<style>`、可执行内联 `<script>`，也禁止内联 `onclick/onchange/onsubmit/onerror` 事件属性——统一改为 `data-*` 属性与外部 JS 事件委托；页面初始化数据使用 `<script type="application/json">`，由外部 JS 读取。
- `assets/js/csrf-setup.js` 统一挂载 `window.KD` 公共工具命名空间（`escapeHtml`、`escapeAttr`、`notifySuccess`、`notifyError`、`postJson`、`getJson`、`createEl`、`clearNode`）并自动附加 `X-CSRF-Token`；页面模块统一挂载在 `window.KD` 下，不再导出 `window` 全局函数；禁止在 JS 字符串中内嵌 `<style>`、拼接内联 `style="..."` 或未转义 HTML、动态 `onclick=`/`href="javascript:`。
- CSS 按页面与语义模块组织：`base/`、`ol-ui/`、`theme/`、`admin/` 等分层模块由布局直接 `<link>` 引入，禁止 `@import` 链与按行数机械切分 `part-XX.css`；每个页面样式只保留单一来源（如 `disk/`、`wallet.css`、`folder.css`）。
- JS 按页面/模块拆分并复用 `KD` 与 `MessageUtils` 公共工具；消息中心（用户端 inbox / 管理端 admin-messages）共享 `assets/js/messages/utils.js` 中的 `createMessagingApp(adapter)`，两端只保留配置适配器；目录选择器共享 `assets/js/folder-selector.js`，禁止重复拷贝同一脚本。
- 网盘列表的拖动排序独立为 `assets/js/disk/sort.js`：每行复选框前显示 2 列 × 3 行拖动点，长按后可通过 Pointer Events 上下调整同类型条目顺序，并提交 `ajax.php?act=sort_items` 持久化；搜索状态下禁用拖动。列表首列使用表格单元格内的 `.drive-select-inner` 包裹拖动点与复选框，加载/空状态使用单元格内的 `.empty-state`，避免破坏表格布局；移动端保留表头全选框与紧凑间距。
- 第三方前端库（`*.min.js`、`ckplayer.css`、`layer-theme.css`、`bootstrap-table.css`）保持原样。

## 数据层与错误处理

- `Database\Connection` 固定 `PDO::ERRMODE_EXCEPTION` 与严格 `sql_mode`：所有 SQL 或事务执行错误均记录日志并抛出 `DatabaseException`，不再静默转为 `false`。
- `Connection::insert()` / `update()` 不做 `'' => NULL` 或魔术字符串函数等隐式转换；需要 SQL 函数表达式时显式传入 `SqlExpression::now()` 等值对象。
- 领域边界使用只读 DTO 与枚举：文件/目录仓储直接返回 `FileRecord`/`FolderRecord`（列表返回 `list<FileRecord>`），`FileRepository`/`FolderRepository` 无裸数组返回；另有 `FolderPathNode`、`FileShareInfo`、`FileShareUpdate`、`UploadSession`、`QuotaSummary`、`QuotaCheckResult`、`CardValidationResult`、`CardRedeemResult`；Billing 使用 `ShopProductRecord`、`ShopOrderRecord`、`FilePaymentOrderRecord`、`CardRecord`、`CardRedemptionRecord`、`OperationResult`、`ShopOrderResult`、`FilePaymentResult`、`PaymentSelection`、`PaymentSubject`；Message 使用 `MessageRecord`、`MessageThread`、`MessageThreadLookup`、`MessageDeleteResult`、`UserConversationRecord`、`AdminConversationRecord`、`MessageAvatar`、`MessageRateResult`；订单清理使用 `OrderCleanupSettings`、`OrderCleanupReport`、`OrderCleanupOverview`、`OrderCleanupLogEntry`；用户/后台/支付域使用 `UserRecord`、`AnnouncementRecord`、`WalletAccountRecord`、`WithdrawalRecord`、`IpBanRecord` 等记录 DTO 及各自的 `Input\` 请求 DTO（含 `Upload\UploadedFile` 上传文件 DTO）；枚举包括 `Core\ApiCode`、`Billing\OrderStatus`、`Billing\PaymentType`、`Billing\CardStatus`、`Billing\ProductStatus`、`File\FileLifecycle`、`File\FileViewType` 等。
- 数组只允许保留在纯技术边界：数据库绑定参数、动态配置快照、会话内部结构、支付网关原始参数映射、视图/JSON 输出数组以及未被建模的底层 SDK 协议；控制器和服务不再向下传递 `$_POST`/`$_FILES` 原始数组。
- 业务失败抛 `Core\BusinessException`，HTTP 语义失败抛 `Http\HttpException`；禁止在领域层抛泛化 `Exception`，禁止把 `DatabaseException` 等系统异常文案直接返回给用户。
- 文件管理只有一条实现路径：`File\FileRepository`、`File\FileAccessPolicy`、`File\FilePasswordService`、`File\FileLifecycleService`、`File\BlobStorageService`、`File\FileDelivery`；Web 页面、API、游客、WebDAV、后台统一复用。
- 文件与文件夹的列表顺序由 `File\FileSortService` 在事务中写入连续 `sort` 值（文件表 `kd_file.sort`、文件夹表 `kd_folder.sort`）；`FilesActionController` 的 `sort_items` 动作只接受当前用户当前目录的完整 ID 集合，校验失败不写库。
- 新增数据库迁移时同步提高 `config/version.php` 中的 `DB_VERSION` 并运行 `php install/update.php`；当前仅保留单一基线 `database/migrations/0001_schema_baseline.php`（以 `install/install.sql` 为唯一结构来源），迁移文件按幂等字段检查执行，版本号用于触发前台升级提示。
- 后台系统设置只有一个入口 `admin/set.php`，通过 `?mode=site|user|security|traffic|storage|email|payment|file|green|api|iptype|announcement|tour|account|recycle_cron|operations|update` 分发到对应控制器；旧的独立入口文件已移除，侧边栏在任意模式下保持父菜单展开和子项选中。
- 回收站清理任务同时执行订单到期提醒与安全清理（`Admin\OrderCleanupService`）：三类配置键为 `order_cleanup_file_days`、`order_cleanup_shop_days`、`order_cleanup_withdraw_days`，`0` 表示永久保留，正整数为自定义保留天数（无预设选项）；`kd_order_cleanup_log` 以 `(category, order_id)` 唯一键保证每笔订单只到期提醒一次。每次 Cron 每类最多处理 200 条；涉及支付、钱包流水、业务事件、文件权益或提现审核账本的记录会保留并记录原因，只清理无财务/权益引用的已取消或拒绝订单。服务公共边界使用不可变 `OrderCleanupSettings` / `OrderCleanupReport` / `OrderCleanupOverview` / `OrderCleanupLogEntry` DTO。
- 用户中心统一入口为 `user/user_center.php?view=dashboard|quota|profile|redeem|security`；`user/index.php`、`user/profile.php`、`user/quota.php`、`user/redeem.php`、`user/security.php` 等历史转发入口已移除，模板与脚本一律指向该统一入口。

## 安全基线

- 所有浏览器写操作在 HTTP 入口统一校验 POST + 同源 Origin/Referer + CSRF Token：由 `Security\CsrfGuard` 组合实现（`verifyRequest()`），控制器通过 `$this->ctx->csrf()` 获取；token 统一使用 `csrf_token` 字段或 `X-CSRF-Token` 头，经 `SessionStoreInterface` 持久化，通过 `Http\Request` 读取，不在服务层/控制器内重复手写校验，也不直接读写超全局；`/api.php` 与支付异步 notify 回调按各自协议处理，不套用浏览器 CSRF。
- 文件访问密码使用 `password_hash()`（bcrypt）存储、`password_verify()` 校验，仅接受通过 `password_hash()` 生成的哈希值，明文与 MD5 存储值一律校验失败；单文件与批量修改走同一纯哈希服务。
- 加密令牌统一使用 `Security::encryptToken()` / `Security::decryptToken()` 的 AES-256-GCM 认证加密（`hash_hkdf` 密钥派生、12 字节随机 IV、16 字节认证标签），覆盖登录态、API 票据、游客文件记录与 OAuth state 等场景。
- 文件名按原始纯文本入库，不在入库前调用 `htmlspecialchars()`，统一在输出层转义；单块上传先校验大小与 MD5 再推送存储。
- 登录态 Cookie 由 `Core\SessionToken` 统一签发/校验：`HttpOnly`、HTTPS 下 `Secure`、后台 `SameSite=Strict`、用户 `SameSite=Lax`，签名使用 HMAC-SHA256 并绑定用户身份与密码摘要；登录成功后刷新 Session ID。
- 退出登录仅接受 `POST`：前后台退出表单均使用 `method="post"` 并携带 `csrf_token` 与隐藏字段 `logout=1`，`LoginController` 清除登录 Cookie 前必须通过 `CsrfGuard::verifyRequest()` 校验；GET 请求即使带 `?logout=1` 也不会产生注销副作用。
- 响应默认附带 `X-Content-Type-Options`、`X-Frame-Options`、`Referrer-Policy`、`Permissions-Policy`；生产环境关闭错误显示并写入日志；调试模式通过 `APP_DEBUG=1` 显式开启。

## 代码规范与质量校验

- 所有自有 PHP 文件必须 `declare(strict_types=1);`。
- 全工程自有源码零注释：PHP 文件（含测试）不得出现 `//`、`#`、`/* */` 与 PHPDoc，CSS 文件不得出现 `/* */` 注释块；模块职责与边界约束通过清晰命名、小函数拆分、PHP 8.1 原生类型与不可变 DTO 自解释，必要的背景与取舍记录在提交说明或项目文档中。
- 不留空白行残留（无“只有空格的行”、无连续 3 行以上空行），文件末尾保留换行，统一使用 LF 换行符。

```bash
composer validate --no-check-publish
vendor/bin/phpunit --colors=never
vendor/bin/phpstan analyse --no-progress --memory-limit=1G
find . -path ./vendor -prune -o -path ./includes -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
```

- `phpstan.neon` 覆盖 `src/`、`admin/`、`user/`、`pay/`、`tour/`、`install/`、`templates/`、`database/`、`tests/` 与根目录自有 PHP，排除第三方 SDK 与用户配置文件。
- `tests/Unit/ProjectStandardsTest.php` 自动守卫严格类型、领域层无超全局状态泄漏、禁止泛化异常、零 PHP/CSS 注释、无内联样式/脚本、PHP 与根目录 HTML 无 `href="javascript:"`、无 JS 动态内联事件/内联 `style="..."` 拼接与 `<style>`、无机械 `part-XX.css`、无空白残留；`ApiHelper` 不再享有 HTTP 超全局特权，`docs/` 不参与代码扫描。
- `tests/Unit/AssetIntegrityTest.php` 自动守卫入口文件仅做薄委托、CSS 无 `@import`/legacy 文件、自有 CSS/JS 无重复内容、页面引用的资源全部存在，并确认已清理的孤儿/空壳脚本（`upload.js`、`inbox/{list,thread,compose}.js`、`admin-messages/{list,thread,compose}.js`）保持移除。
- `tests/Unit/FrontendBackendContractTest.php` 自动扫描 `assets/js/` 中的静态 `ajax.php?act=xxx` 与 `postFileAction('xxx'` 调用，通过反射比对 Web/Admin `AjaxController` 动作常量表，守卫前后端动作名 1:1 契约，并覆盖存储驱动、API 路由、人机验证与后台设置键四类二次开发扩展点及受保护配置键拒绝覆写。
- `tests/Unit/ApiManifestTest.php` 与 `tests/Unit/HttpLayerTest.php` 守卫 API 路由清单与 HTTP 层行为；`ResponseLayerTest.php`、`ErrorHandlingTest.php`、`UserAdminDtoTest.php`、`PaymentDtoTest.php`、`BillingMessageDtoTest.php`、`ApiRefactorTest.php`、`OAuthServiceSplitTest.php`、`UploadServiceSplitTest.php`、`ApiAuthSplitTest.php`、`WebDavHandlerTest.php`、`ApplicationServicesTest.php` 覆盖响应层/安装引导、异常脱敏、DTO、拆分后的领域服务与组合根。
- `tests/Unit/CsrfGuardTest.php`、`SupportHttpTest.php` 与 `ProjectStandardsTest.php` 守卫统一 CSRF Guard、同源校验与架构约束；`HttpLayerTest.php` 守卫前后台退出登录仅接受带有效 CSRF Token 的 POST；`DomainDependencyTest.php` 守卫领域层不依赖 `App::`/全局常量；`AdminOrderPresenterTest.php`、`OrderCleanupServiceTest.php` 覆盖 Presenter 与订单清理 DTO；`BootstrapBotFilterOptionTest.php` 守卫 `bot_filter` 选项命名。`AssetIntegrityTest.php` 额外守卫 JS 共享模块加载顺序、无重复工具函数、无内联事件与安全 HTML 构建。

## 二次开发扩展指南

以下扩展点均无需修改核心源码，可在自定义插件或引导脚本中注册；测试或请求结束时请调用对应的清理方法避免状态串扰：

- 自定义存储驱动：`StorageFactory::registerDriver(string $name, Closure $factory, ?Closure $configValidator = null, bool $isCloud = true, bool $supportsRange = false)`。`$factory` 接收配置数组并返回 `StorageInterface` 实例，`$configValidator` 校验配置完整性；注册后可用 `StorageFactory::create()`、`isConfigValid()`、`isCloud()` 与 `isRangeSupported()` 读取，使用 `unregisterDriver($name)` 或 `resetCustomDrivers()` 撤销。
- 自定义系统 API 动作：`ApiRouter::registerRoute(string $action, array $routeDefinition, ?Closure $handler = null)`。`$routeDefinition` 可提供 `module`、`title`、`public`（是否免鉴权）与 `wrap`（响应包裹键）；传入 `$handler` 时由回调直接处理 `ApiInput` 与当前用户，不传时通过 `service`/`method` 委托领域服务。`registeredActions()` 可查询当前动作表，`resetCustomRoutes()` 清空自定义路由。
- 自定义人机验证提供商：`HumanVerify::registerVerifier(string $provider, Closure $verifier, ?Closure $clientConfigBuilder = null)`。`$verifier` 接收 `(payload, action, clientIp, ?HumanVerify)` 并返回布尔值，`$clientConfigBuilder` 负责补充前端配置；可通过 `hasCustomVerifier()`/`verifyWithProvider()` 调用，使用 `unregisterVerifier()` 或 `resetCustomVerifiers()` 撤销。
- 后台设置扩展键：`SettingsAdminService::registerAllowedKeys(array $keys)` 可在 `saveAll()` 的键白名单中追加自定义配置键；受保护键 `admin_user`、`admin_pwd`、`syskey`、`version`、`recycle_cron_token` 既不能注册，也会在 `saveAll()` 中被 `InvalidArgumentException` 拒绝覆写。

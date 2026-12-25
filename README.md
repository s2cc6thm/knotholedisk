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
src/                       现代 PHP 领域层（PSR-4: RainbowDrive\）
  Core/                    App、Bootstrap、Auth/AuthContext、SessionToken、Settings、Logger、ErrorHandler、
                           JsonResponse、Request、ApiCode 等基础设施
  Database/                ConnectionInterface 与 PDO Connection
  File/                    文件仓储、访问策略、密码服务、生命周期、存储清理、上传与游客服务
  Billing/                 订单、卡密、付费文件、提现、商城辅助与状态/Payment 枚举
  Message/                 站内消息、会话与状态常量
  User/                    配额、流量、钱包、配额周期与预警
  Api/                     系统 API 控制器、认证与接口清单（src/Api/Manifest）
  Storage/                 StorageInterface、StorageFactory 与各存储驱动/客户端适配器
  Security/                CSRF/CSP 辅助、验证码、登录限流、OAuth 客户端、HTML 清洗
  Mail/                    邮件发送与邮箱验证码
  Moderation/              图片/内容审核
  WebDav/                  WebDAV 协议处理与账号服务
  Update/                  数据库迁移器、更新客户端、包部署/校验、Markdown 渲染
  Support/                 View、Navigation、SitePath、Asset、Http、Security、StatusPage 等无状态工具
templates/                 视图模板（layout / pages / admin / user / tour / errors / common）
assets/                    css、js、图片（第三方库置于独立文件或 vendor 命名）
actions/                   ajax.php 的动作控制器（通过 AJAX_ACTION 守卫）
admin/                     后台控制器（后台动作位于 admin/actions/）
user/                      用户中心控制器
pay/                       支付创建与回调控制器
tour/                      游客中心控制器
install/                   安装向导与 CLI 升级脚本
database/migrations/       数据库结构迁移
tests/                     PHPUnit 单元测试与 Support 测试替身
includes/                  仅保留第三方 SDK 与 includes/vendor（不修改其内部代码）
```

## 启动与请求模型

1. 页面/动作入口先准备可选的 `$bootOptions`（`session`、`tx_protect`、`install`、`debug`），后台页面额外 `define('IN_ADMIN', true)`，然后 `require bootstrap.php`。
2. `Bootstrap::boot()` 依次完成：常量定义、PSR-4 与 SDK 自动加载、错误处理注册、Session 安全参数、可选机器人过滤、数据库连接、配置加载、版本检查、站点 URL/客户端 IP 设置、登录态识别、存储驱动初始化。
3. 请求级运行时状态统一通过 `RainbowDrive\Core\App` 获取：`App::db()`、`App::conf()`、`App::stor()`、`App::clientIp()`、`App::siteUrl()`、`App::setting()`；登录态通过 `Auth` / `AuthContext` 获取。
4. 领域服务不使用全局变量或 `App::` 定位依赖：有状态服务一律构造器注入 `ConnectionInterface`、`StorageInterface`、配置数组与用户上下文；只有纯函数/无状态工具保留静态方法。
5. 控制器只做参数校验、调用领域服务、渲染视图，不直接拼接大段 HTML，不内联样式与脚本。

## 视图与前端资源

- 所有模板位于 `templates/`，模板文件返回闭包：`return static function (array $data): void { ... };`，由 `View::render()` 调用；`View::page()` 自动套用 `layout/header.php` 与 `layout/footer.php`，`View::admin()` 套用 `admin/layout/header.php` 与 `admin/layout/footer.php`。
- 模板输出统一经过 `View::e()` 转义；禁止在模板中写 `style="..."`、内联 `<style>` 或可执行内联 `<script>`；页面所需的初始化数据使用 `<script type="application/json">`，由外部 JS 读取。
- 页面 CSS/JS 通过视图数据的 `pageCss`、`pageJs`、`cdnCss`、`cdnJs` 传入，由布局统一输出；CDN 资源统一通过 `Asset::cdn()` 引用，本地资源统一通过 `Asset::url()` 附带版本号。
- CSS 按页面/模块拆分，单个项目文件不超过 350 行；大型入口文件保留为纯 `@import` 聚合器。JS 按功能模块拆分，单个项目文件不超过 300 行，禁止新增全局变量泄漏。
- 第三方前端库（`*.min.js`、`ckplayer.css`、`layer-theme.css`、`bootstrap-table.css`）保持原样。

## 数据层与错误处理

- `Database\Connection` 固定 `PDO::ERRMODE_EXCEPTION` 与严格 `sql_mode`，开发与生产行为一致：SQL 异常被记录到 `storage/logs` 并由调用方统一收到 `false`/失败结果。
- 配置读写集中到 `Settings`，禁止再引入带 `?object $db = null` 兜底的双轨服务。
- 业务状态与错误码使用枚举/常量：`Core\ApiCode`、`Billing\OrderStatus`、`Billing\PaymentType`、`Billing\CardStatus`、`Billing\CardType`、`File\FileLifecycle`、`File\FileViewType`、`Message\MessageState` 等。
- 文件管理只有一条实现路径：`File\FileRepository`、`File\FileAccessPolicy`、`File\FilePasswordService`、`File\FileLifecycleService`、`File\BlobStorageService`、`File\FileDelivery`；Web 页面、API、游客、WebDAV、后台都必须复用这些服务，不得直接在各入口重复实现 SQL 与权限判断。

## 安全基线

- 所有写操作校验 POST + `Http::checkRefererHost()` + CSRF Token（`Security::csrfVerify()`）；前端 `assets/js/csrf-setup.js` 自动为 jQuery/fetch 附加 `X-CSRF-Token`。
- 文件访问密码使用 `password_hash()` 存储、`password_verify()` 校验，并兼容历史密码格式；单文件与批量修改走同一服务。
- 登录态 Cookie 由 `Core\SessionToken` 统一签发/校验：`HttpOnly`、HTTPS 下 `Secure`、后台 `SameSite=Strict`、用户 `SameSite=Lax`，签名使用 HMAC-SHA256 并绑定用户身份与密码摘要；登录成功后刷新 Session ID。
- 密码字段使用 `PASSWORD_DEFAULT` 哈希；验证码/限流状态集中管理。
- 响应默认附带 `X-Content-Type-Options`、`X-Frame-Options`、`Referrer-Policy`、`Permissions-Policy`；生产环境关闭错误显示并写入日志；调试模式通过 `APP_DEBUG=1` 显式开启。
- `includes/` 中仅保留第三方 SDK，禁止修改其内部文件；`database/` 中迁移脚本只通过 `ConnectionInterface` 访问数据库。

## 代码规范

- 所有自有 PHP 文件必须 `declare(strict_types=1);`。
- 源码不写注释（无行注释、块注释、PHPDoc）；通过命名、类型、函数拆分和数据契约表达意图。
- 不留空白行残留（无“只有空格的行”、无连续 3 行以上空行），文件末尾保留换行。
- 单个自有 PHP 文件不超过 320 行，超限必须拆分服务或模板局部；控制器不得拼接长 HTML。
- 不保留仅做转发的空壳入口文件；URL 路由即控制器本身。

## 质量校验

```bash
composer validate --no-check-publish
vendor/bin/phpunit --colors=never
vendor/bin/phpstan analyse --no-progress --memory-limit=1G
find . -path ./vendor -prune -o -path ./includes -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
```

- `phpstan.neon` 覆盖 `src/`、`admin/`、`actions/`、`user/`、`pay/`、`tour/`、`install/`、`templates/`、`database/`、`tests/` 与根目录自有 PHP，排除第三方 SDK 与用户配置文件。
- `tests/Unit/ProjectStandardsTest.php` 自动检查严格类型、无注释、无内联样式/脚本、无硬编码 CDN、无空白行残留与文件行数上限，防止回归。
- CI（`.github/workflows/ci.yml`）执行 Composer 校验、全量 PHP 语法检查、PHPStan 与 PHPUnit。
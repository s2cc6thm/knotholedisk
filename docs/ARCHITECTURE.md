# 架构说明

本文用一页纸说明 KnotholeDisk 的目录职责、一次请求的生命周期、核心数据流，以及新增功能应写在哪里。

## 1. 目录与职责

```text
入口层      index.php / file.php / share.php / folder.php / down.php / view.php / upload.php / api.php / webdav.php / pay/* / admin/* / user/*
启动层      includes/common.php（薄壳） -> src/Core/Bootstrap.php
认证层      src/Core/AuthContext.php（检测 Cookie） + src/Core/Auth.php（静态门面）
领域层      src/File、src/User、src/Billing、src/Message、src/Api、src/Update
兼容层      includes/functions.php、includes/marketplace.php、includes/api_core.php（只剩带 `marketplace_*` 等旧名的薄包装，实际逻辑已迁移到 src/）
旧版库      includes/lib/*（邮件、存储驱动、人机验证、PdoHelper 等），includes/{Qcloud,Obs,OSS,Qiniu,Upyun} 为随包分发的第三方 SDK
视图与资产 assets/css、assets/js；页面内联样式/脚本已收敛为独立文件，并通过 $pageCss / asset_url() 引用
数据库      install/install.sql（新装基础结构） + database/migrations/*.php（版本化迁移）
```

## 2. 一次请求的生命周期

1. 入口文件（例如 `index.php`、`admin/set.php`）在 include `includes/common.php` 之前，可按需声明 `$nosession`、`$nosecu`、`$install` 或 `IN_ADMIN`。
2. `includes/common.php` 只做三件事：定义 `IN_CRONLITE` 防重入、合并旧变量为启动选项、调用 `RainbowDrive\Core\Bootstrap::boot($options)` 并把返回的上下文变量（`$DB`、`$conf`、`$islogin`、`$islogin2`、`$uid`、`$userrow`、`$siteurl`、`$clientip`、`$stor` 等）注入当前作用域。
3. `Bootstrap::boot()` 按固定顺序执行：
   1. 定义 `ROOT` / `SYSTEM_ROOT`，加载 `includes/version.php`（`APP_VERSION` / `VERSION_CODE` / `DB_VERSION`），注册错误与异常处理（`ErrorHandler`）。
   2. 计算 HTTPS，加载更新配置，设置时区与安全 Session 参数（`use_strict_mode`、`httponly`、`secure`、`samesite=Lax`）。
   3. 加载 `txprotect.php`（可跳过）、注册旧自动加载器与 `RainbowDrive\` 的 PSR-4 自动加载。
   4. 加载 `config.php`，连接数据库（`lib\PdoHelper`），检查安装状态并由 `status_page.php` 输出友好的安装/升级提示页。
   5. 加载旧函数库与领域辅助文件，读取配置，定义 `SYS_KEY`，通过 `AuthContext::detect()` 解析管理员与用户 Cookie，得到 `AuthContext` 并写入全局兼容变量。
   6. 若定义了 `IN_ADMIN` 则在此返回（后台页面不需要初始化存储驱动与 IP 黑名单）；否则执行 IP 黑名单检查、加载 Composer 兼容自动加载、初始化 `$stor`、检查 `install.lock`。
4. 页面代码随后只负责：读取输入 -> 调用领域服务 -> 渲染视图或返回 JSON。

### 认证与权限

- 新代码统一使用 `RainbowDrive\Core\Auth`：`Auth::isAdmin()`、`Auth::isUser()`、`Auth::isGuest()`、`Auth::id()`、`Auth::user()`、`Auth::requireAdmin()`、`Auth::requireUser()`。
- 历史变量 `$islogin`（管理员）与 `$islogin2`（普通用户）仍由启动层同步，用于兼容尚未改写的页面；**新代码不要再使用**。
- Cookie 令牌校验使用 `hash_equals`，CSRF 统一通过 `csrf_token()` 生成、`csrf_verify()` / `checkRefererHost()` 校验。

## 3. 文件访问与配额

- `RainbowDrive\File\FileAccessPolicy`
  - `guestOwns()` / `guestOwnsRecent()`：游客文件归属判断（`guest_token` Cookie、旧 `guest_token` 字段、`$_SESSION['fileids']`、签名 Cookie）。
  - `owns()` / `ownsRecent()`：已登录按 `uid`，游客走上述规则。
  - `canClaimGuestFile()`：登录后认领游客文件。
  - `verifyPassword()`：兼容 `password_hash` 与历史明文密码。
- `RainbowDrive\File\FileLifecycleService`
  - `softDelete()`：软删除（`lifecycle_status`、`deleted_at`、`purge_after` 30 天）并回收集配额。
  - `hardDelete()`：硬删除、清理无引用物理对象、回收集配额，并写入业务日志。
- `RainbowDrive\User\QuotaService`
  - 实例方法：`adjustStorageUsed()`、`recalculateStorageUsed()`（按活跃文件重算 `storage_used`）。
  - 静态方法：存储/流量配额计算、配额检查、流量扣减/退回、IP 封禁、异常检测等（旧函数名通过 `includes/functions.php` 的包装保持兼容）。
- 页面、AJAX、开放 API 在鉴权与删除/配额操作上共用上述类；请勿在页面中再复制一套判断。

## 4. 数据库迁移

- 迁移文件位于 `database/migrations/`，命名格式 `NNNN_snake_name.php`，返回一个接收数据库对象（`PdoHelper` 或 `PDO`）的可调用闭包：

```php
<?php
return static function (object $db): void {
    $db->exec("ALTER TABLE pre_file ADD COLUMN example varchar(64) DEFAULT NULL");
};
```

- 执行入口：后台「系统更新」页面，或命令行 `php install/update.php`；迁移记录保存在 `pre_migrations` 表。
- 新装站点在导入 `install/install.sql` 后会执行全部迁移（`install/index.php` 调用 `runPending()`）。
- `0001_legacy_schema_baseline.php` 汇总了历史上散落在 `includes/common.php` 的 `schema_patch` 1~24 步骤，用于老库升级。**不要**再向启动流程添加 DDL；新的结构变更一律新增迁移文件。
- 迁移内的 SQL 需可重复执行（使用 `CREATE TABLE IF NOT EXISTS`、先检查列是否存在再 `ALTER`）。

## 5. 前端资源约定

- CSS 放在 `assets/css/`，JS 放在 `assets/js/`，按页面/模块命名（如 `disk.css`、`admin-set.js`、`inbox.js`），不要添加 `-css`、`-style`、`-new` 之类冗余后缀。
- 页面通过 `$pageCss = ['disk.css'];` 声明额外样式，由 `includes/header.php`（或 `admin/head.php`）统一输出并在 `<head>` 加载。
- 资源 URL 统一用 `asset_url('css/disk.css', $assetPrefix)` 生成，自动附带 `filemtime` 版本号。
- 新代码不要把大段 CSS/JS 内联回 PHP 模板；需要从 PHP 注入的配置写到 `window.XXX = ...` 的独立 `<script>` 块中，主体逻辑放 `assets/js/`。
- 站内信后台与用户端共享纯工具 `assets/js/message-utils.js`；两端各自的交互逻辑在 `assets/js/admin-messages.js` 与 `assets/js/inbox.js`。
- 后台基础样式拆分为 `assets/css/admin/{base,layout-components,tables-modals,responsive-grid,dashboard-modules}.css`，由 `admin/head.php` 按序引入（`assets/css/admin.css` 保留为 `@import` 兼容聚合入口）。
- 全站前台与后台均通过 `<meta name="csrf-token">` + `assets/js/csrf-setup.js` 自动为同源非 GET 请求注入 `X-CSRF-Token` 头，后端 `csrf_verify()` 同时支持表单字段与 `X-CSRF-Token`。
- 主题层叠顺序：`bootstrap.min.css` -> `style.css` -> `ol-ui.css` -> `layer-theme.css` -> `codebase-theme.css` -> 页面样式（`$pageCss`）。深色模式通过 `html.cb-dark` 与 CSS 变量（`--cb-*`）切换，新样式应优先复用这些变量，避免写死颜色或滥用 `!important`。

## 6. 请求与响应辅助

- `RainbowDrive\Core\Request`：`isPost()`、`isAjax()`、`get()`、`post()`、`str()`、`int()`、`csrfToken()`。
- `RainbowDrive\Core\JsonResponse`：`send($payload, $status)`、`success($data, $msg)`、`error($msg, $code, $status, $extra)`。
- `RainbowDrive\Api\CloudApiDrive` 作为门面委托给 `DriveContext`、`DriveFileService`、`DriveFolderService`、`DriveRecycleService` 与 `DriveTransferService`。
- `lib\PdoHelper` 提供 `execAffected()` 与 `rowCount()` 用于乐观锁与原子状态更新校验。
- AJAX 写操作必须同时满足：`checkRefererHost()` + CSRF 校验（`csrf_verify()`）；不得用 GET 修改数据。
- SQL 一律使用参数绑定；动态 `IN` 列表用占位符数组，动态排序字段使用白名单映射。

## 7. 错误处理与日志

- `RainbowDrive\Core\ErrorHandler` 在启动时注册：
  - `APP_DEBUG=1`（或 `$debug = true`）：`E_ALL` 展示错误，PDO 使用异常模式。
  - 生产环境：关闭页面错误展示，把 PHP 错误、未捕获异常、致命错误追加写入 `storage/logs/app-YYYY-MM-DD.log` 与 `php-*.log`。
- `lib\PdoHelper` 在数据库失败时把错误写入上述日志；页面返回给用户的提示不包含 SQL 细节。

## 8. 新增功能应放在哪里

1. **新业务逻辑**：写 `src/<Domain>/XxxService.php`（PSR-4，`strict_types=1`，构造器注入 `$DB` 或所需依赖）。页面只做参数读取、调用与渲染。
2. **新页面/入口**：沿用现有目录约定；入口文件尽量短，复用 `includes/header.php` / `includes/footer.php` / `admin/head.php`。
3. **新 AJAX 动作**：优先写成独立处理器或 Service 方法，使用 `Request` / `JsonResponse`，不要继续扩大 `switch($act)` 巨块。
4. **新表或字段**：新增 `database/migrations/NNNN_xxx.php`，并同步更新 `install/install.sql` 的基线结构（便于新装）。
5. **新静态资源**：放入 `assets/css` / `assets/js`，按第 5 节方式引入。

## 9. 历史遗留与注意事项

- 旧入口 `user/*.php` 中仍保留少量兼容壳文件（如 `user/disk.php` 只 `require _disk.php`），根目录 `disk.php`、`login.php` 等为旧 URL 跳转；不要删除以免旧链接 404。
- `includes/lib/` 与 `includes/{Qcloud,Obs,OSS,Qiniu,Upyun}/` 为随包分发的第三方 SDK / 旧版驱动，尚未迁移到 Composer；不要在业务层直接依赖其内部细节。
- `includes/functions.php`、`includes/marketplace.php`、`includes/api_core.php` 仅用于兼容旧调用名，新增函数请直接放进 `src/`。

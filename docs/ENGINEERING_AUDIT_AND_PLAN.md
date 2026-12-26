# KnotholeDisk（树洞网盘）人类工程师深度代码审查报告与全量技术债清理计划

## 一、工程考古与总体评估

从接手维护与二次开发的人类高级工程师视角审视，当前工程处于**“五层历史代码叠床架屋 + 近期自动化表面封装未收尾”**的典型半重构状态：

1. **第一层（远古底座）**：早期面向过程 PHP 外链网盘（命名空间仍残留 `RainbowDrive\`，底层残留 Discuz! 风格 `Security::authcode` RC4+MD5 加解密、`assets/css/base/reset.css` 中的拼音类名 `.tubiao` / `.elsetext` / `.elseview` 及 Bootstrap 3 全局覆盖）。
2. **第二层（二开换肤一）**：叠入 `ol-ui/`（`.ol-*` 218 处选择器）组件样式体系。
3. **第三层（二开换肤二）**：叠入 Codebase 风格 `theme/`（`.cb-*` 617 处选择器）主题样式体系，导致前台每个页面在 `<head>` 串行加载 **15 个 CSS 文件**，三套 UI 规范互相覆盖，全站自有 CSS 堆砌了 **185 处 `!important`**（仅名为 `reset.css` 的伪重置文件就有 40 处 `!important`）。
4. **第四层（二开业务堆砌）**：陆续追加配额商城、人工审核支付、付费文件解锁、钱包与提现、站内信轮询、流量异常封禁、WebDAV、系统开放 API（`api.php`）。由于缺乏统一领域服务层，Web 端与 API 端各自复制粘贴了一整套业务逻辑，形成严重的**双轨甚至四轨并行实现**。
5. **第五层（近期半成品类封装）**：近期将入口文件抽薄并引入 `src/`、`ApplicationContext`、DTO 与 `CsrfGuard`，但由于缺乏端到端契约测试与人工走查，**在工作区留下了多处直接阻断核心功能的致命回归 Bug 与高危安全漏洞**（如后台登录漏传 CSRF Token 导致 100% 无法登录、前台退出登录因 GET 触发 CSRF 守卫导致 100% 403 白屏、`assets/js/file.js` 4 个动作名与后端不一致导致重命名/设密/分享/隐藏全部报 `No Act`、付费文件可通过“转存”功能 0 元白嫖解锁、后台设置保存无键名白名单可覆盖任意 `pre_config` 系统密钥与管理员密码等）。

---

## 二、量化评分（百分制 & 十分制）

| 评估维度 | 得分（百分制 / 十分制） | 等级 | 人类工程师核心诊断结论 |
| :--- | :---: | :---: | :--- |
| **1. 代码可读性（Readability）** | **64 / 100**（6.4 / 10） | 勉强可读 | 入口薄化、严格类型与 DTO 引入改善了单文件表面整洁度；但五套命名体系混杂（`RainbowDrive\`、`KnotholeDisk`、`window.KD`、`.cb-*`、`.ol-*`、拼音类名），Web `AjaxController` 混合 `camelCase`（`setFilePrice`）与 `snake_case`（`toggle_hide`），多处服务返回无状态裸字符串判断成败，前端 `reset.css` 名不副实，阅读时必须在多套近似实现间反复跳转核对。 |
| **2. 可维护性（Maintainability）** | **52 / 100**（5.2 / 10） | 风险偏高 | **最大的维护灾难在于“表面分层、实质双轨”**：文件上传（`UploadService` vs `CloudApiUpload` vs `PutHandler`）、商城下单与人工审核（`PaymentCheckoutService`/`DelaySubmitService` vs `CloudApiShop`）、付费文件购买（`FilePaymentEntryService` vs `CloudApiFileOrder`）、钱包提现（`UserWalletService` vs `CloudApiWallet`）、回收站恢复/彻底删除（`UserContentService` vs `FileLifecycleService`）全部存在多份拷贝，且行为已发生实质分叉；`src/` 中 **42 个非仓储类直接散落硬编码 SQL**；站内信每 5 秒轮询触发 **600~1500 条 N+1 SQL**；前后端无动作契约测试导致改名即断链。 |
| **3. 二次开发适配性（Extensibility）** | **48 / 100**（4.8 / 10） | 耦合严重 | 核心扩展点全部采用硬编码 `enum + match` 封闭结构：新增一种对象存储驱动（如 S3/MinIO/R2）、支付渠道（如官方微信/支付宝/Stripe）、人机验证器或开放 API 模块，必须同时侵入修改 6~8 个核心类与模板；`StorageInterface::downfile()` 直接 `echo` 耦合标准输出；`QuotaService::evaluateQuota(mixed &$user)` 引用修改裸数组；全局配置 `ApplicationContext::$conf` 只读快照与 `App::setSettingValue()` 运行时脱节。 |
| **4. 正确性与安全性（Correctness & Security）** | **45 / 100**（4.5 / 10） | 存在阻断缺陷 | 后台无法登录、前台无法退出、`file.php` 管理功能半数失效；付费文件转存 0 元绕过、后台设置任意 `pre_config` 注入、个人资料绕过邮箱验证码篡改/清空绑定邮箱、`disk/share.js` 公告预览存储型 DOM XSS、API 分片上传临时文件泄漏与 `complete` 重放刷库、删除用户遗留全量孤儿文件与物理存储块。 |
| **综合工程质量总评** | **53 / 100**（5.3 / 10） | **亟需彻底还债** | 单元测试（233 项）与 PHPStan（Level 5）虽绿，但测试多为针对局部类的静态/替身测试，未能覆盖前后端动作契约、跨层认证闭环与多端业务一致性。必须在本次一次性彻底清偿技术债。 |

---

## 三、规范冲突说明与裁决

在审查中发现项目现有 `README.md`（第 104 行：“提倡清晰的职责注释与精准类型标注”）及历史代码（PHP 289 处文档块/块注释、CSS 81 处注释、JS 2 处注释）与用户全局最高开发规范存在直接冲突：

- **全局最高规范约束**：交付的代码**不写任何注释**（行注释、块注释、行尾注释、函数与类的文档注释、TODO 一律不写），用命名、函数拆分、PHP 8.1 原生类型和 DTO 数据结构表达意图。
- **技术影响评估与裁决**：经核查 `phpstan.neon`（Level 5），项目内绝大多数 PHPDoc（`@param array<string, mixed>`、`@return list<...>`）并非 PHPStan Level 5 必需；唯一因 PHP 语法不支持 `callable` 属性类型而使用 `@var` 的 `Http\Response::$stream`，可通过 PHP 8.1 原生 `?Closure`（配合 `Closure::fromCallable()`）彻底替代。因此**严格执行全局最高规范：全量清除自有 PHP、JS、CSS 中的所有注释与 PHPDoc**，用原生强类型与清晰命名自解释，并同步更新 `README.md` 与 `ProjectStandardsTest` 自动化守卫，杜绝注释回潮。

---

## 四、全量问题清单（一次性完整列出）

### A. 阻断级功能回归 Bug（P0 — 线上功能直接损坏）

1. **后台登录 100% 失败**
   - 位置：`src/Http/Admin/LoginController.php:31,54-60`、`templates/admin/pages/login.php:55`
   - 根因：POST 登录强制校验 `$this->ctx->csrf()->verifyRequest()`，但 GET 渲染 `View::capture('admin/pages/login', ...)` 漏传 `'csrfToken' => $this->ctx->csrf()->token()`，导致表单隐藏域 `csrf_token` 恒为空字符串，所有管理员登录请求永远返回“请求已失效，请刷新页面后重试”。此外第 22 行仍残留已不存在的 `ROOT . 'admin/code.php'` 检测，第 48/51 行存在“登陆”错别字，第 53 行读取不存在的 `$conf['site_name']`（系统配置键实为 `title`）。
2. **前台用户退出登录 100% 返回 HTTP 403 空白页 & 后台退出登录存在 GET CSRF**
   - 位置：`templates/layout/header.php:97,145`、`assets/js/footer.js:48-56`、`src/Http/User/LoginController.php:27-32`、`templates/admin/layout/header.php:78`、`src/Http/Admin/LoginController.php:46-49`
   - 根因：前台导航退出按钮为 `<a href="...user/login.php?logout=1">`，`footer.js` 确认后发起普通 GET 跳转，不携带 POST `csrf_token` 或 `X-CSRF-Token` 头，触发 `User\LoginController` 的 `verifyRequest()` 直接返回 `Response::empty(403)`；而后台 `admin/login.php?logout=1` 则完全未校验 POST/CSRF，任意外部 `<img src="/admin/login.php?logout=1">` 即可强制踢出管理员。两端必须统一改为携带 CSRF Token 的 POST 表单提交退出。
3. **文件详情页（`file.php`）4 项核心管理功能 100% 报 `No Act` 失效 + 2 项参数名错位**
   - 位置：`assets/js/file.js:132,165,277,289,343,365,384` vs `src/Http/Web/AjaxController.php:28-35`、`src/Api/DriveUserActionService.php:124,175,188`
   - 根因：`file.js` 发送 `renameFile`、`setPassword`、`setFileShare`、`toggleHide`（驼峰命名），而 `Web\AjaxController` 只注册了 `rename_file`、`set_password`、`set_file_share`、`toggle_hide`（下划线命名），点击全部返回 `{"code":-4,"msg":"No Act"}`；同时 `file.js` 与 `assets/js/disk/batch.js:130,197`、`assets/js/disk/share.js:211` 发送非标准别名 `share_expiry`、`target_id`、`target_folder`，全靠 `DriveActionDispatcher::FIELD_ALIASES` 临时打补丁兜底，前端契约极度混乱。
4. **加密分享文件与加密直链文件的媒体预览/下载二次拦截死锁**
   - 位置：`src/Http/Web/ShareController.php:76-113`、`src/Http/Web/FileController.php:71,105`、`src/Http/Web/AbstractFileStreamController.php:76-80`、`src/Http/Web/FolderController.php:25,52-66`
   - 根因：`ShareController` 验证密码写入 Session（`share_pwd_{key}`）后立即 302 重定向去掉 URL 中的 `?pwd=`，导致重定向后 `$pwd` 为空、第 110 行 `$pwdParam` 成为死代码恒为空；随后用户点击下载或加载图片/音视频预览时，`AbstractFileStreamController` 完全不读取 Session 解锁状态，再次要求 `$pwd` 参数，导致加密分享页的音视频/图片预览 100% 失败、下载被二次拦截！同理，`FileController` 与 `FolderController` 未将密码解锁状态持久化到 Session，且通过 GET URL 传递明文密码导致浏览器历史、Referer 与访问日志泄密。
5. **本地存储驱动 `LocalStorage::getinfo()` 字段赋值错误**
   - 位置：`src/Storage/Driver/LocalStorage.php:127`
   - 根因：`$result['content-length'] = $type;` 误将 MIME 类型字符串赋给 `content-length`。
6. **流量监控排行中文昵称首字头像 UTF-8 截断乱码**
   - 位置：`src/Admin/TrafficAdminService.php:77`
   - 根因：`strtoupper(substr($name, 0, 1))` 按单字节切割 UTF-8 中文昵称，产生非法单字节乱码，必须改为 `mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8')`。

---

### B. 高危安全与核心业务风控漏洞（P0 — 越权、白嫖、注入与数据损坏）

7. **付费文件“0 元转存白嫖”严重业务漏洞**
   - 位置：`src/Api/DriveTransferService.php:57-110,183-215`
   - 根因：`transfer()` 单文件转存与 `copyFolderChildren()` 文件夹递归转存均**未检查 `FilePaymentPolicy::isRequired()` 及购买权益 `FilePaymentService::hasAccess()`**，且 `copyFolderChildren()` 甚至未过滤 `$file->isBlocked()` 违规屏蔽文件。任何用户拿到付费文件链接或含付费文件的分享目录链接，调用“转存到我的网盘”即可在自己网盘生成一份 `pay_enabled=0` 的免费完整副本，彻底击穿付费文件商业模型。
8. **后台设置接口无键名白名单，可覆写任意 `pre_config` 系统配置（含 `admin_pwd` / `syskey` / `version`）**
   - 位置：`src/Admin/Input/AdminSettingsInput.php:35-56`、`src/Admin/SettingsAdminService.php:86-192`
   - 根因：`AdminSettingsInput::fromRequest()` 将除 `csrf_token` 外的所有 `$_POST` 键值原样收入 `$values`，`saveAll()` 遍历全部写入 `pre_config`。攻击者（或后台 XSS/误提交表单字段）无需知道旧密码即可通过 `act=set` 直接覆盖 `admin_pwd`、`syskey`（伪造任意登录签名与上传票据）、`version`（破坏迁移状态）或灌入脏配置。必须按设置模块建立严格的允许配置键白名单。
9. **后台管理员账号修改逻辑缺陷（未验旧密码先改用户名 + 单边空新密码静默跳过）**
   - 位置：`src/Admin/SettingsAdminService.php:194-217`
   - 根因：`$settings->set('admin_user', $user)` 在校验 `$oldPwd` 之前就已执行落库——即使旧密码填错，管理员账号名也已被篡改（当前登录态立刻失效）；且 `if ($newPwd !== '' && $newPwd2 !== '')` 导致只填“新密码”未填“确认密码”时静默跳过改密却提示“修改成功！请重新登录”。
10. **个人中心修改资料绕过邮箱 OTP 验证直接篡改或清空已绑定邮箱**
    - 位置：`src/User/AccountCenterService.php:48-78`、`templates/user/partials/center-profile-card.php`
    - 根因：系统专门设计了 `sendBindCode`/`bindEmail`/`sendUnbindCode`/`unbindEmail` 验证码绑定解绑流程，但 `updateProfile()` 却直接执行 `UPDATE pre_user SET nickname=:nickname, email=:email`，既允许无验证码任意换绑邮箱，又会在前端表单未提交 `email` 字段时把用户已验证绑定的邮箱静默清空为 `''`。
11. **网盘分享设置弹窗存储型 / DOM 型 XSS 漏洞**
    - 位置：`assets/js/disk/share.js:14,85`
    - 根因：`const noticePreview = data.share_notice || ...` 与 `layero.find('#notice_preview').html(content)` 将数据库返回的原始 `share_notice` 及输入内容未经任何 HTML 清洗直接注入 DOM `innerHTML`，包含 `<img src=x onerror=...>` 时立即执行恶意脚本；同时第 101 行硬编码 `window.location.origin + '/folder.php'` 破坏子目录部署。
12. **付费文件下单入口未过滤已删除/已屏蔽文件 & 易支付配置缺失遗留孤儿订单**
    - 位置：`src/Http/Pay/FilePaymentEntryService.php:33,101-113`
    - 根因：使用 `findByHash()` 而非 `findActiveByHash()` 且未检查 `$file->isBlocked()`，导致用户可为回收站内已删除或已被管理员屏蔽的文件付款；易支付 `epayUrl()` 返回失败时未调用 `cancelPendingOrder()` 取消刚创建的待支付订单。
13. **API 分片上传合并临时文件永久泄漏 & `complete` 接口无状态票据重放刷库漏洞**
    - 位置：`src/Api/CloudApiUpload.php:144-150,166-188`、`src/Api/CloudApiUploadTicket.php`
    - 根因：① 多分片合并后调用 `$this->stor->savefile($hash, $merged, ...)` 成功时（云存储驱动只上传不移动本地文件），未执行 `@unlink($merged)`，每次云端 API 大文件上传都在服务器临时目录永久残留完整大小文件；② `CloudApiUploadTicket` 为纯 HMAC 无状态票据，`complete()` 成功后未标记消费/失效，同一 `ticket` 可无限次重放 `complete` 批量刷出重复文件记录并虚增扣减用户存储配额。
14. **公开分享目录页（`folder.php`）GET 请求写库开启子目录分享 & 泄露隐藏/屏蔽文件**
    - 位置：`src/Http/Web/FolderController.php:70-96`
    - 根因：① 访客未认证 GET 访问分享目录时，循环对所有子目录调用 `ensureFolderShareKey()` 写库生成公开 `share_key`，导致主人从未分享的子目录被自动公开；② `listActiveInFolder()` 未过滤 `hide=1` 隐藏文件（含付费自动隐藏文件）和 `block!=0` 屏蔽文件，直接暴露在公开目录列表中。
15. **Web 文件动作控制器缺失 CSRF 校验 & 公开 `ajax.php` 暴露全套后台卡密管理接口**
    - 位置：`src/Http/Actions/FilesActionController.php:34-63,86-109`、`src/Http/Web/AjaxController.php:37-44`、`src/Http/Actions/CardsActionController.php:33-102`
    - 根因：① `FilesActionController` 直接调用时 `sortItems` 与 `syncGuestIds` 缺少 `$this->ctx->csrf()->verifyRequest()`，且错误文案中英文混杂（`'no hash'`、`'CSRF TOKEN ERROR'`）；② 前台 `ajax.php` 重复挂载了后台专属的 `create_card`/`disable_card`/`enable_card`/`delete_card`/`card_statistics`（与 `admin/ajax.php` 重复），且 `createCard` 入库前对 `remark` 调用 `htmlspecialchars()` 造成数据库二次转义污染、单条循环 100 次 `INSERT` 无事务包裹。
16. **本地存储与下载响应头安全加固缺失**
    - 位置：`src/Storage/Driver/LocalStorage.php:49-56,101-109,134-138`、`src/File/FileDelivery.php:126-158,194`
    - 根因：① `LocalStorage` 内部未对存储键 `$name` 做路径穿越校验（若上层传入含 `../` 键名将直接读写删任意文件）；② `FileDelivery::output()` 的 `Content-Disposition` 直接拼接原始 `$name`（含双引号或控制字符或非 ASCII 字节时破坏响应头，未按 RFC 6266 生成安全 ASCII 回退名）；③ `FileDelivery::filePartMerge()` 在全局 `sys_get_temp_dir()` 仅按 `$hash` 命名临时合并文件，多用户并发上传同文件分片时会互相踩踏删除。
17. **底层 `Database\Connection` 动态标识符未校验与 `buildWhere` 参数静默丢弃陷阱**
    - 位置：`src/Database/Connection.php:68-121,284-308`
    - 根因：① `insert`/`update`/`buildWhere` 对列名与表名直接反引号包裹未校验合法标识符格式；② `buildWhere()` 当传入 `$conditions[0]` 自定义 SQL 片段且同时携带普通键值条件时，`$sql ?? implode(' AND ', $join)` 会静默丢弃 `$join` 条件却把参数继续绑定进 PDO，直接触发 `HY093` 绑定参数数量异常；③ `ConnectionInterface` 缺少 `inTransaction()`、`transaction(callable)` 原子事务封装与 `escapeLike()` 通配符转义工具，导致全项目 **12 处 `LIKE` 查询全部未转义 `%` 和 `_` 通配符**，11 个服务各自手写易错的 `beginTransaction/rollBack` 样板代码。
18. **邮箱验证码发送失败仍落库锁定用户 60 秒并扣减每日额度**
    - 位置：`src/Mail/EmailVerify.php:68-96`
    - 根因：先 `INSERT INTO pre_email_verify` 再发 SMTP 邮件，发送失败未回滚删除该验证码记录，导致 SMTP 故障时用户被误判“发送过于频繁，请60秒后再试”且白白消耗每日 10 次上限；此外在领域服务内直接调用静态 `Http::realIp()` 读取超全局。

---

### C. 严重架构坏味道、双轨重复实现与性能瓶颈（P1 — 维护成本与性能雪崩根源）

19. **站内信每 5 秒轮询触发 600~1500 次 SQL 查询风暴**
    - 位置：`src/Message/MessageThreadRepository.php:17-84,118-193,234-269`、`assets/js/messages/app.js:27`
    - 根因：前端每 5 秒轮询一次会话列表；`userConversations()` 与 `adminConversations()` 每次取出 500 条消息，对每条消息循环调用 `findMessageRoot()` 逐级单条 `SELECT` 向上追溯父消息，再对每个根会话调用 `collectMessageThread()` 逐层单条 `SELECT` 向下 BFS 遍历！500 条消息即可在单次轮询产生上千次数据库往返。必须改为批量加载关联消息并在内存中 O(N) 组装会话树，将单次轮询 SQL 降至 2~3 条以内。
20. **后台用户删除产生全量孤儿数据 & 用户列表 500 次 N+1 查询 & 管理员 IP 污染**
    - 位置：`src/Admin/UserAdminService.php:63-71,74-110,147-156,198-201,251`
    - 根因：① `delete()` 与 `bulkAction('del')` 仅 `DELETE FROM pre_user`，用户的全部文件记录、底层物理存储块、目录、钱包账户流水、WebDAV 账户、API Token、站内信全部变成永久孤儿数据；② `actionUserList()` 每页最多 500 行循环调用 `$traffic->getTrafficQuota($uid)` 产生 500 次 N+1 查询；③ `listData()` 连发 4 条独立 `SELECT count(*)`；④ 后台新增用户 `regip` 误取当前管理员浏览器 `Http::realIp()`。
21. **四大业务域“Web 端 vs API 端”双轨重复实现与行为分叉**
    - **商城订单与人工支付审核**：`PaymentCheckoutService` + `DelaySubmitService` vs `CloudApiShop` + `OrderService`（四处重复校验支付渠道、取消超时订单、拼装管理员审核邮件 HTML）。
    - **付费文件购买与通知分叉**：`FilePaymentEntryService` vs `CloudApiFileOrder` + `FilePaymentService`（`FilePaymentService::creditOrder()` 审核/回调入账会给买家和卖家发站内信及邮件，而 `walletPay()` 钱包直购却遗漏了全部站内信与邮件通知！）。
    - **钱包提现**：`UserWalletService::applyWithdrawal()` vs `CloudApiWallet::walletWithdraw()`（60 行事务冻结、二维码清理与邮件通知完全拷贝两份）。
    - **文件上传与回收站**：`UploadService` vs `CloudApiUpload`（API 端绕过 `UploadPolicy` 用户等级配额策略与 `QuotaAlertService` 空间预警）；`UserContentService::handleRecyclePost()` 绕过 `FileLifecycleService` 手写恢复与物理删除逻辑，与 `DriveRecycleService` 形成双轨。
22. **42 个非仓储类散落硬编码 SQL（甚至控制器直接写 SQL）**
    - 位置：`src/Http/Web/UploadController.php:31`（控制器内直接 `SELECT folder_id FROM pre_folder`）、`OrderService`、`FilePaymentService`、`CloudApiShop`、`CloudApiFileOrder`、`CloudApiWallet`、`TrafficAdminService`、`UserAdminService` 等。
    - 整改：控制器严禁出现任何 SQL；核心表读写下沉到对应 Repository/Service，消除跨层裸表耦合。
23. **`FileRepository::uniqueFileName()` 顺序 100 次 `SELECT` 循环查询**
    - 位置：`src/File/FileRepository.php:339-350`、`src/File/FolderRepository.php`
    - 根因：上传或转存重名文件时最多连发 100 次 `SELECT ... LIMIT 1`，且第 100 次仍冲突时静默返回冲突名。应改为单条 SQL 查询同目录前缀匹配名称集合，内存一次算出可用序号。
24. **启动期重复全表查询 `pre_config` 与运行时配置快照失步**
    - 位置：`src/Core/Bootstrap.php:49-50,193,217`、`src/Http/ApplicationContext.php:26,74`、`src/Http/Services/AdminServices.php:76`
    - 根因：① `Bootstrap::connectAndVerifyDatabase()` 先跑一次 `SELECT * FROM pre_config WHERE 1` 探活，紧接着 `loadSettingsAndVerifyVersion()` 又跑一次 `SELECT * FROM pre_config`；② `ApplicationContext::$conf` 为只读数组拷贝，`SettingsAdminService` 修改配置只回调更新 `App::$conf`，同一请求内 `$ctx->conf` 与 `$ctx->setting()` 仍读旧值；③ `FileServices::publicFiles()` 漏写缓存属性每次重复实例化。
25. **`QuotaService` 重复查库与引用修改裸数组参数**
    - 位置：`src/User/QuotaService.php:57-105,116-185`
    - 根因：`resourceSummary()` 连查两次 `SELECT * FROM pre_user`；`evaluateQuota(mixed &$user)` 通过引用就地篡改弱类型数组；当全局默认配额设为 `0` 时直接忽略用户购买的额外配额语义需清晰化与类型安全化。
26. **API 适配边界污染与不可测试性**
    - 位置：`src/Api/ApiHelper.php:23-27,52`、`tests/Unit/ProjectStandardsTest.php:47,145`
    - 根因：`ApiHelper::applyCors()` 直接调用原生 `header()` 输出响应头，`ApiHelper::readParams()` 直接 `file_get_contents('php://input')` 绕过 `Http\Request`，导致 `src/Api/ApiHelper.php` 被迫加入超全局与直接输出白名单，且无法用内存 `Http\Request` 编写 JSON API 单元测试。
27. **外部 IP 归属地 HTTP 明文阻塞请求与陈旧加密遗留**
    - 位置：`src/Support/Http.php:15-31,144-174`、`src/Support/Security.php:17-64`
    - 根因：`getIpCity()` 使用明文 HTTP、2012 年 Android 4.0 UA 及长达 30 秒超时（外部接口卡顿时直接拖死 PHP-FPM 工作进程）；`Http::checkRefererHost()` 与 `CsrfGuard` 重复解析超全局 Host/Origin；`Security::authcode()` 残留早期 RC4+MD5 算法，需排查引用并清理或隔离。

---

### D. 前端模板、JS 与 CSS 技术债（P1/P2 — 耦合、碎片与违规内联样式）

28. **后台布局模板越权执行重定向、`exit`、读取超全局并全站冗余加载仪表盘 CSS**
    - 位置：`templates/admin/layout/header.php:12-27,46,59-62,160`
    - 根因：视图模板内直接 `header('Location: login.php'); exit;`、直接读取 `$_SERVER['SCRIPT_NAME']` 与 `$_GET['mode']`、写 `href="javascript:void(0);"`、锁死移动端缩放 `user-scalable=no`，且在所有后台页面全局加载仅首页使用的 4 个 `dashboard-*.css`。
29. **静态资源空壳碎片与孤儿脚本残留**
    - 孤儿死代码：`assets/js/upload.js`（162 行，全站无任何引用，调用早已废弃的 `ajax.php?act=upload`，含 `cancleUploadFile` 拼写错误与内联样式）——**直接删除**。
    - 6 个 9 行空壳 JS：`assets/js/inbox/{compose,list,thread}.js` 与 `assets/js/admin-messages/{compose,list,thread}.js`（每个仅 9 行调用 `app.init*()`，且未被控制器 `pageJs` 引用，而 `inbox/core.js` 与 `admin-messages/core.js` 创建实例后若不自启动或分散在空壳文件极易引发初始化断层）——**收敛至 `core.js` 统一初始化并清理冗余空壳**。
    - 微型碎片 CSS：`assets/css/pages/admin-view.css`（仅 5 行 104 字节）、`assets/css/admin-pages/operations.css`（仅 9 行 132 字节）——**合并入对应模块样式表**。
    - 静态 HTML 与 JS 字符串内联违规：`404.html:64`（`href="javascript:history.back()"`）、`src/Core/Bootstrap.php:183`（`href="javascript:location.reload()"`）、`assets/js/admin-index.js:223-227`、`assets/js/admin-set.js:71,77`、`assets/js/disk/batch.js:117-118`、`assets/js/disk/share.js:31` 内联 `style="..."`——**全部改为语义 CSS 类与事件绑定**。
30. **CSS 三层历史框架叠压与 185 处 `!important` 滥用**
    - 位置：`assets/css/base/reset.css`（40 处 `!important` + 死拼音类）、`assets/css/base/utilities.css`（18 处）、`assets/css/base/components.css`（17 处）、`assets/css/theme/dark.css`（16 处）、`assets/css/admin/dashboard-tables.css`（15 处）等。
    - 整改：清理 `reset.css` 中无引用的远古拼音类与过时选择器，通过合理层叠选择器优先级大幅削减 `base/`、`theme/`、`admin/` 中的 `!important` 暴力覆盖，并移除全部 CSS 注释。

---

### E. 二次开发适配性升级设计（P1 — 让后续二开无需改核心调度器）

31. **存储驱动插件化注册机制（`StorageFactory::registerDriver`）**：保留内置驱动枚举的同时，开放自定义驱动工厂与配置校验闭包注册接口，二次开发者接入 S3 / MinIO / R2 / WebDAV 外部存储无需改动 `StorageFactory` 核心分支。
32. **开放 API 声明式扩展注册机制（`ApiRouter::registerRoute`）**：允许二开模块动态注册自定义 API action、服务解析器与参数模式，无需硬改 `ApiRouter::ROUTES` 常量表。
33. **人机验证提供商扩展注册机制（`HumanVerify::registerVerifier`）**：开放自定义验证提供商校验闭包注册接口，方便二开接入企业内部验证码或新平台。
34. **配置模块白名单注册表（`AdminSettingsRegistry` / `SettingsAdminService`）**：集中声明各设置分组允许持久化的配置键与校验器，二开新增设置项只需在一处注册配置键，兼顾安全性与易扩展性。
35. **前后端动作契约自动化守卫测试（`FrontendBackendContractTest`）**：自动扫描 `assets/js/` 中所有 `ajax.php?act=...` 请求并与 `Web\AjaxController` / `Admin\AjaxController` / `UploadService` 注册动作表做 1:1 校验，同时守卫零注释规范、零 `javascript:` 伪协议、零 JS 内联 `style=`，彻底杜绝后续二开出现“改了后端动作名、前端静默报 `No Act`”的历史悲剧。

---

## 五、子智能体均衡任务拆分方案（Pi + Codex 双引擎协同）

为避免单个子智能体上下文过大或任务过重，同时保证共享工作区（含当前未提交重构文件）**同一批次内 100% 零文件重叠冲突**，将全部 35 项优化点精确拆分为 **2 个波次、共 10 个工作量均衡的子任务包（WP-01 ~ WP-10）**，由 **5 个 Codex（GPT-6 Luna）** 与 **5 个 Pi（DeepSeek V4.1 Flash）** 均衡执行；若任一 Codex 实例因额度停止工作，立即将其独立任务包无缝移交 Pi 接管：

| 波次 | 任务包 ID | 执行引擎 | 核心职责范围 | 独占文件规模 |
| :---: | :---: | :---: | :--- | :---: |
| **Wave 1** | **WP-01** | **Codex** (`gpt-6-luna`) | 数据库 `Connection` 安全与事务封装、`Bootstrap` 去重探活、`ApplicationContext` 动态配置同步、前后台登录/POST 退出闭环修复、布局模板去超全局与按需加载 CSS | ~17 个文件 |
| **Wave 1** | **WP-02** | **Pi** (`DeepSeek V4.1 Flash`) | `file.js` / `disk/*.js` 6 处断链契约与 DOM XSS 修复、删除孤儿 `upload.js`、付费文件 0 元转存漏洞封堵、加密分享/直链/目录 Session 解锁与防爆破闭环、`FilesActionController` CSRF 加固 | ~16 个文件 |
| **Wave 1** | **WP-03** | **Codex** (`gpt-6-luna`) | 商城订单、人工审核、付费文件下单与钱包提现的 Web/API 双轨逻辑收敛下沉、修复回收站/屏蔽文件可付款漏洞、补齐钱包直购通知与孤儿订单取消、加密随机数订单号 | ~16 个文件 |
| **Wave 1** | **WP-04** | **Pi** (`DeepSeek V4.1 Flash`) | `FileRepository` 单次查询重名消解与 `LIKE` 转义、`CloudApiUpload` 临时文件泄漏与票据重放漏洞修复、复用 `UploadPolicy`/预警、`LocalStorage` 路径安全与 `getinfo` 修复、`StorageFactory` 二开扩展注册接口、`FileDelivery` RFC 6266 响应头加固 | ~10 个文件 |
| **Wave 1** | **WP-05** | **Codex** (`gpt-6-luna`) | 后台设置键名白名单防注入、`saveAccount` 先验密后改名修复、用户删除级联清理孤儿数据、`UserAdminService` / `TrafficAdminService` N+1 查询与中文头像乱码修复、前后台卡密动作去重与事务化、消除 `admin-*.js` 内联样式 | ~17 个文件 |
| **Wave 1** | **WP-06** | **Pi** (`DeepSeek V4.1 Flash`) | 站内信 5s 轮询 N+1 查询风暴重构为批量内存组装、收敛 6 个消息空壳 JS、`AccountCenterService` 邮箱绕过与清空漏洞修复、`EmailVerify` 发送失败回滚、回收站统一委托 `FileLifecycleService`、`Request` 原生 JSON 体支持与 `ApiHelper` 纯 Response 化 + `ApiRouter` 二开注册接口 | ~23 个文件（含删除 6 个 9 行空壳 JS） |
| **Wave 2** | **WP-07** | **Codex** (`gpt-6-luna`) | CSS 历史技术债清理：`reset.css` 清理死拼音类与暴力 `!important`、削减基础层与主题层 `!important`、合并 `admin-view.css` 与 `operations.css` 微碎片、修复 `404.html` 伪协议、全量清除自有 CSS 注释 | 自有 CSS 目录 + 3 个关联文件 |
| **Wave 2** | **WP-08** | **Pi** (`DeepSeek V4.1 Flash`) | `Support\Http` HTTPS/超时与同源工具收敛、`Support\Security` 遗留加密审查清理、`QuotaService` 去重查询与类型安全接口、`HumanVerify` 二开自定义验证器注册接口及对应测试 | ~9 个文件 |
| **Wave 2** | **WP-09** | **Codex** (`gpt-6-luna`) | 全工程自有 PHP 与 JS 零注释/零 PHPDoc 清扫与 PHP 8.1 原生类型升级（如 `Response::$stream` 升级 `?Closure`），确保 PHPStan Level 5 零注释零报错 | 其余自有 PHP / JS 文件 |
| **Wave 2** | **WP-10** | **Pi** (`DeepSeek V4.1 Flash`) | 架构自动化守门员升级：收紧 `ProjectStandardsTest`（移除 `ApiHelper` 特权白名单、守卫零注释/零 JS 内联样式/零模板 `javascript:`）、升级 `AssetIntegrityTest`、新增 `FrontendBackendContractTest` 前后端动作 1:1 契约测试与安全回归测试、同步更新 `README.md` 二开扩展指南 | ~5 个核心守卫测试与文档文件 |

---

## 六、二阶段深度去债计划（解除一切历史兼容边界 — 彻底原生化改造）

确认当前项目正处于研发阶段、仅存在本地唯一开发环境（`127.0.0.6` / 数据库 `127_0_0_6`）、无需保留对任何外部旧版本站点的升级兼容包袱后，对全工程残留的**最后六类历史遗产与兼容层**进行彻底根除，并同步原子迁移当前唯一本地数据库：

### F. 解除兼容包袱后必须彻底根除的历史遗产清单

36. **根命名空间与产品身份割裂（`RainbowDrive\` → `KnotholeDisk\`）**
    - 现状：`composer.json` 包名为 `knotholedisk/knotholedisk`，前端命名空间为 `window.KD`，产品名为“树洞网盘”，但全量 PHP 源码与测试仍沿用早期底座名称 `RainbowDrive\`（以及 `LoginRateLimiter` 临时目录 `rainbow_login_limits_`）。
    - 彻底方案：全仓统一迁移 PSR-4 根命名空间为 `KnotholeDisk\` 与 `KnotholeDisk\Tests\`，彻底抹除旧底座命名痕迹。
37. **数据表前缀遗留（`pre_*` → `kd_*`）与 15 张废弃实验空表清理**
    - 现状：SQL 与数据表沿用早期 `pre_` 占位前缀；`LegacySchemaSocial.php` 与本地库中残留 **7 张废弃社交/群聊/红包表**（`pre_social_friend`、`pre_social_group`、`pre_social_group_file`、`pre_social_group_member`、`pre_social_message`、`pre_wallet_red_packet`、`pre_wallet_red_packet_claim`）及本地库 **8 张废弃外部存储/流量配额实验空表**（`pre_external_storage_*`、`pre_traffic_quota`，全部 0 行且代码零引用）。
    - 彻底方案：全仓 SQL 与 `Connection::DEFAULT_PREFIX` 统一升级为 `kd_`；本地 `127_0_0_6` 数据库清理 15 张 0 行废弃空表，并将全部在用业务表原子重命名为 `kd_*`，100% 保留本地既有开发测试数据。
38. **碎片化 `install.sql` + 24 段历史补丁式 `0001_legacy_schema_baseline.php` 重写为单一现代基线**
    - 现状：`install/install.sql` 停留在残缺旧结构（`pre_file.size` 为 `int(11)` 存在 4GB 溢出、`pre_file.ip` 为 `varchar(15)` 在严格模式下遇 IPv6 直接报错、默认插入明文 `'123456'` 管理员密码、缺失近半数表和字段），再靠 `0001_legacy_schema_baseline.php` + `LegacySchemaBaseline` / `LegacySchemaMarketplace` / `LegacySchemaSocial` 打 24 道历史补丁；且 `CardRedemptionRepository` 查询了根本不存在的旧表 `pre_card_redeem`，导致已登录用户访问 `/redeem.php` 直接 500 崩溃！
    - 彻底方案：修复 `CardRedemptionRepository` 直接查询卡密表已兑换记录；删除 `LegacySchemaBaseline`、`LegacySchemaMarketplace`、`LegacySchemaSocial` 及旧的 3 个历史补丁迁移文件；重写完整的零注释现代 `install/install.sql` 与单一幂等基线 `database/migrations/0001_schema_baseline.php`（`InstallSchemaRunner` 安装时直接写入 bcrypt 哈希密码），同步升级本地库字段类型。
39. **根除 20 年前 Discuz! 自造流密码 `Security::authcode`（RC4 + MD5）与 MD5 令牌签名**
    - 现状：`SessionToken`、`ApiTokenService`、`CloudApiUploadTicket`、`GuestSession`、`OAuthStateService` 全部依赖 `Security::authcode()`（自造 RC4+MD5），且 `ApiTokenService` 用 `md5()` 计算用户凭证摘要，`CardService` 用 `md5(uniqid(mt_rand()))` 生成卡密。
    - 彻底方案：彻底删除 `Security::authcode()`，替换为基于 PHP 标准 OpenSSL `aes-256-gcm`（AEAD 认证加密 + `hash_hkdf` 密钥派生 + 12 字节随机 IV + 16 字节认证标签）的 `Security::encryptToken()` / `Security::decryptToken()`；`ApiTokenService` 改用 `hash_hmac('sha256', ...)`；`CardService` 改用 `random_bytes(16)`。
40. **根除明文/MD5 密码历史兼容分支与已倒闭 PaaS 存储驱动（SAE / ACE）**
    - 现状：① `FilePasswordService` 仍保留 MD5 与明文密码校验及 `readablePassword()` 明文回显，后台 `templates/admin/pages/view.php` 甚至把 `$2y$10$...` 哈希串直接当“下载密码”渲染在页面上；`AdminLoginService` 仍保留明文管理员密码兜底、`vc_code` 死分支与“登陆”错别字（同时先将本地库 `pre_file` 中唯一 1 条历史明文提取码升级为 `password_hash`）；② `SaeStorage`（新浪 SAE）与 `AceStorage`（阿里 ACE，2016 年已关停）及配套 `tests/phpstan-stubs.php` 纯属远古僵尸驱动。
    - 彻底方案：全面切换为纯 `password_hash` / `password_verify` 单一路径，移除 `readablePassword` 明文回读；彻底删除 `SaeStorage`、`AceStorage`、`tests/phpstan-stubs.php` 及后台相关废弃选项。
41. **清除前端历史别名垫片、旧 Session 兼容键与冗余用户中心空壳入口**
    - 现状：`DriveActionDispatcher::FIELD_ALIASES` 别名转换垫片、`AbstractFileStreamController` 中 `share_pwd_` 旧键兼容、`ConnectionInterface` 因顾虑匿名测试替身而未正式声明 `inTransaction()` / `transaction()`，以及 `user/{index,profile,quota,redeem,security}.php` 5 个仅做薄转发的历史重复入口与空壳控制器。
    - 彻底方案：删除全部过渡垫片，正式在 `ConnectionInterface` 声明事务契约，收敛用户中心至统一入口 `user/user_center.php?view=...`。

---

### G. 二阶段子智能体均衡拆分（Wave 3 + Wave 4，3 个 Codex + 3 个 Pi）

| 波次 | 任务包 ID | 执行引擎 | 核心职责范围 | 独占文件规模 |
| :---: | :---: | :---: | :--- | :---: |
| **Wave 3** | **WP-11**（已完成） | **Codex** (`gpt-6-luna`) | 根除 `Security::authcode` RC4+MD5，实现 AES-256-GCM 认证加密令牌并升级 `SessionToken` / `ApiTokenService` / `CloudApiUploadTicket` / `GuestSession` / `OAuthStateService`；清理 `AdminLoginService` 明文密码与死分支 | ~13 个文件 |
| **Wave 3** | **WP-12**（已完成） | **Pi** (`DeepSeek V4.1 Flash`) | 删除僵尸驱动 `SaeStorage` / `AceStorage` 与 `phpstan-stubs.php`；`FilePasswordService` 纯哈希化并移除明文回显与后台哈希裸露；移除 `DriveActionDispatcher::FIELD_ALIASES` 与 `share_pwd_` 历史兼容垫片 | ~22 个文件 |
| **Wave 3** | **WP-13**（已完成） | **Codex** (`gpt-6-luna`) | 修复 `/redeem.php` 不存在的 `pre_card_redeem` 500 崩溃与卡密 `random_bytes` 升级；删除 `LegacySchema*` 3 个类与旧补丁迁移，重写现代完整 `install.sql` + 单一 `0001_schema_baseline.php`；在 `ConnectionInterface` 正式声明事务接口并同步测试替身 | ~20 个文件 |
| **Wave 3** | **WP-14**（已完成） | **Pi** (`DeepSeek V4.1 Flash`) | 清理 `user/` 下 5 个历史冗余转发入口与空壳控制器（统一收敛至 `user_center.php?view=...`）；收敛 `CloudApiQuota`、`DashboardAdminService`、`OperationsAdminService` 多次散落统计 SQL | ~20 个文件 |
| **Wave 4** | **WP-15**（已完成） | **Codex** (`gpt-6-luna`) | 全局根命名空间 `RainbowDrive\` → `KnotholeDisk\` 与表前缀 `pre_` → `kd_` 迁移（负责 `composer.json`、`bootstrap.php`、全部入口文件与 `src/**`）并刷新 Composer 自动加载 | `composer.json` + 入口 + `src/**` |
| **Wave 4** | **WP-16**（已完成） | **Pi** (`DeepSeek V4.1 Flash`) | 全局根命名空间 `RainbowDrive\` → `KnotholeDisk\` 与表前缀 `pre_` → `kd_` 迁移（负责 `templates/**`、`install/install.sql`、`database/**`、`tests/**`、`README.md`），并原子迁移本地唯一数据库 `127_0_0_6`（删 15 张废弃空表、升级字段类型、加密遗留明文提取码、重命名全部在用表为 `kd_*`） | `templates/**` + `install/` + `database/` + `tests/**` + 本地库迁移 |

---

## 七、二阶段收尾完成状态（WP-11 至 WP-16 已完成）

- 根命名空间已统一为 `KnotholeDisk\`（测试为 `KnotholeDisk\Tests\`），全仓 PHP 与模板不再使用 `RainbowDrive\`；Composer PSR-4 自动加载与入口委托已同步。
- 数据表前缀已统一为 `kd_`：`Connection::DEFAULT_PREFIX` 为 `kd_`，`install/install.sql`、迁移与测试统一使用 `kd_*`；本地库已删除 15 张 0 行废弃实验表并将全部 28 张在用表原子重命名为 `kd_*`。
- 数据库基线仅保留单一 `database/migrations/0001_schema_baseline.php`，以 `install/install.sql` 为唯一结构来源，安装与升级共用同一幂等基线。
- 令牌与敏感载荷统一使用 `Security::encryptToken()` / `Security::decryptToken()` 的 AES-256-GCM 认证加密，已移除 `Security::authcode()` 的 RC4+MD5 实现。
- 文件提取码仅保存 `password_hash()`（bcrypt）哈希，仅通过 `password_verify()` 校验，明文与 MD5 历史值不再兼容；后台不再回显明文或直接展示哈希。
- 用户中心统一入口为 `user/user_center.php?view=dashboard|quota|profile|redeem|security`，`user/{index,profile,quota,redeem,security}.php` 冗余入口已删除。

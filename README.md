# KnotholeDisk（树洞网盘）

KnotholeDisk 是一个自托管的 PHP 网盘系统，零编译、上传即用。支持本地及多家云存储、游客上传与认领、付费文件、钱包提现、配额商城、WebDAV、站内信、卡密兑换以及带签名校验的在线更新。

## 环境要求

- PHP **8.0+**（推荐 8.3），需要 `pdo_mysql`、`curl`、`mbstring`、`json` 扩展
- MySQL 5.6+ / MariaDB 10.2+
- Nginx / Apache / IIS 等任意支持 PHP 的 Web 服务器
- 源码解压即用，不需要构建前端

## 快速安装

1. 将源码上传到站点根目录，确保 `config.php`（自动生成）与 `install/install.lock` 可写、`file/` 与 `private_uploads/` 可写。
2. 浏览器访问 `https://你的域名/install/`，按向导填写数据库信息完成安装。
3. 安装完成后访问 `/admin/` 登录后台（初始账号 `admin`，初始密码以安装向导为准），立即修改管理员密码并完成存储、邮件、支付等配置。
4. 在 `config.php` 中只保存数据库连接信息，不要提交到 Git（已在 `.gitignore` 中忽略）。

### 可选：命令行升级数据库

```bash
php install/update.php
```

也可以在后台「系统更新」页面在线检查版本并执行迁移。

## 目录导航

```text
.
├── admin/                 后台入口、页面与 AJAX 接口
│   └── views/settings/    系统设置各模块视图（site / traffic / security / ...）
├── user/                  用户中心、网盘、消息、分享、WebDAV 页面
├── api.php / doc.php      开放 API 入口与接口文档
├── pay/                   支付回调（易支付、文件付费、人工支付）
├── database/migrations/   版本化数据库迁移脚本
├── src/                   现代 OOP 核心代码（RainbowDrive\ 命名空间，已接入 PSR-4）
│   ├── Core/              Bootstrap / Auth / Settings / Logger / ErrorHandler / Request / JsonResponse
│   ├── File/              FileAccessPolicy / FileLifecycleService / FileFormatter / FileDelivery / GuestSession
│   ├── User/              QuotaService（配额、流量、封禁）
│   ├── Billing/           CardService / OrderService
│   ├── Message/           MessageService（站内信）
│   ├── Api/               CloudApiDrive / CloudApiException
│   ├── Support/           Psr4Autoloader 等基础支持
│   └── Update/            在线更新与迁移器
├── includes/              旧版公共库与兼容层（functions.php / marketplace.php / api_core.php 现仅保留薄包装与加载器）
├── assets/                全站静态资源（css / js / img）
├── install/               安装向导与安装 SQL
├── tests/                 PHPUnit 单元测试
└── docs/                  架构与维护文档
```

完整的请求生命周期、数据流与新功能接入方式见 [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)。参与贡献前请阅读 [CONTRIBUTING.md](CONTRIBUTING.md)。

## 开发与测试

```bash
composer install          # 安装开发依赖（PHPUnit、PHPStan）
composer test             # 运行单元测试
composer analyse          # 运行 PHPStan 静态分析
```

本地开发建议设置环境变量 `APP_DEBUG=1`，此时展示完整错误信息并让 PDO 抛出异常；生产环境默认关闭页面错误展示，异常与慢 SQL 错误写入 `storage/logs/app-YYYY-MM-DD.log`。

## 许可

MIT License，详见 `LICENSE`。

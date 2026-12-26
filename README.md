# KnotholeDisk（树洞网盘）

KnotholeDisk 是一个基于 PHP 8.1+ 的现代化自托管网盘系统，面向个人、团队与内容社区场景，提供多驱动对象存储、分片秒传、配额计费、加密分享、付费解锁与开放 API 等完整能力。

## 核心特性

- **多驱动对象存储**：内置 `local`、阿里云 OSS、腾讯云 COS、华为云 OBS、七牛 Kodo、又拍云 Upyun、Rainyun S3 等存储驱动，可按策略灵活切换。
- **高效上传**：支持分片上传、断点续传与 MD5 秒传去重。
- **个人云盘**：多级文件夹管理、拖拽排序、回收站与批量操作。
- **访客临时空间**：通过 `guest.php` 提供免登录临时文件中转。
- **文件广场**：通过 `square.php` 展示公开分享内容。
- **安全分享**：支持文件与文件夹加密分享、有效期控制与访问策略。
- **配额与计费**：存储空间与流量配额统计、套餐计费与卡密兑换。
- **付费内容与钱包**：付费文件解锁、创作者钱包与提现审核（`pay/`）。
- **消息中心**：站内用户与管理员消息通知。
- **WebDAV**：通过 `webdav.php` 接入标准 WebDAV 客户端。
- **开放 API**：模块化路由与接口清单（`api.php`、`doc.php`），便于第三方集成。

## 目录结构

```text
admin/                后台管理入口
api.php               开放 API 入口
assets/css/           模块化样式（admin/、disk/、app.css、dark.css 等）
assets/js/            模块化脚本（admin/、disk/ 等）
assets/img/           静态图片资源
config/               应用版本与更新校验配置
database/migrations/  幂等数据库结构基线
install/              Web 安装向导与 CLI 结构升级命令（install/update.php）
pay/                  商城下单、付费文件结算、人工审核与支付回调入口
SDK/                  第三方云存储厂商 SDK（OSS、Qcloud、Obs、Qiniu、Upyun）
src/                  PSR-4 应用与领域层（KnotholeDisk\）
  Admin/  Api/  Billing/  Core/  Database/  File/  Http/
  Install/  Mail/  Message/  Moderation/  Security/  Storage/
  Support/  Update/  User/  WebDav/
templates/            PHP 视图模板（layout、pages、user、admin、common、errors、install）
tests/                PHPUnit 单元测试与架构契约测试
user/                 用户中心、个人网盘、分享、回收站、收件箱、商城、钱包与 WebDAV 设置
```

## 入口引导选项

各入口通过轻量 `$bootOptions` 控制引导行为，例如：

```php
<?php

declare(strict_types=1);

$bootOptions = ['session' => true];
require __DIR__ . '/bootstrap.php';
\KnotholeDisk\Http\Web\HomeController::run();
```

常用选项：

- `session`：是否为当前入口启用会话。
- `bot_filter`：是否启用爬虫/机器人过滤，公开请求入口通常保持默认启用，WebDAV 等协议入口可显式设为 `false`。

## 二次开发与扩展

系统在四个关键位置提供扩展注册点：

- `StorageFactory::registerDriver()`：注册自定义存储驱动。
- `ApiRouter::registerRoute()`：注册新的开放 API 路由。
- `HumanVerify::registerVerifier()`：注册自定义人机验证提供方。
- `SettingsAdminService::registerAllowedKeys()`：扩展后台可配置项白名单。

代码遵循严格类型与自文档化规范：`declare(strict_types=1)`、清晰命名、职责分解、零注释源码，意图由类型与结构直接表达。

## 环境要求

- PHP >= 8.1，需启用扩展：`pdo_mysql`、`mbstring`、`curl`、`openssl`、`sodium`、`zip`
- MySQL 5.7+ 或 8.0+
- Web 服务器（Nginx / Apache / IIS，项目已提供对应重写配置）

## 安装步骤

1. 将项目部署至 Web 根目录并配置站点重写规则。
2. 确保运行目录可写，复制 `config.example.php` 为 `config.php` 并填写数据库等信息（也可在安装向导中完成）。
3. 访问站点进入 Web 安装向导，按提示完成环境检查、数据库配置与管理员初始化。
4. 安装完成后可执行 CLI 升级命令同步数据库结构：`php install/update.php`。

## 质量检查

项目内置 PHPStan 静态分析与 PHPUnit 测试套件：

```bash
composer analyse   # PHPStan 静态分析
composer test      # PHPUnit 单元与架构契约测试
composer check     # 依次执行静态分析与测试
```

## 许可证

本项目基于 MIT 许可证开源，详见 [LICENSE](LICENSE)。

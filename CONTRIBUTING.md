# 参与贡献（CONTRIBUTING）

欢迎提交 Issue 与 Pull Request。为了让这个项目长期保持“陌生人也能快速看懂、放心修改”，所有改动请遵守以下约定。

## 五条硬红线

1. **新功能/业务逻辑必须进入 `src/`**（按领域分目录，PSR-4，`declare(strict_types=1);`）。不要在页面里堆大段业务代码，也不要继续往 `includes/functions.php`、`includes/marketplace.php`、`includes/common.php` 塞新函数。
2. **禁止新增字符串拼接 SQL**。所有用户输入必须参数绑定；动态列/排序使用白名单映射；批量 `IN` 用占位符。
3. **禁止新增 `schema_patch` 或启动时执行 DDL**。所有数据库结构变更新增 `database/migrations/NNNN_xxx.php`，并保证幂等；新装基线同步到 `install/install.sql`。
4. **禁止新增内联 CSS / 大段内联 JS（超过 ~20 行）**。样式放 `assets/css/`，脚本放 `assets/js/`，按页面/用途命名，使用 `$pageCss` 与 `asset_url()` 引入。不要使用 `xxx-css.css`、`xxx-new.css` 这类冗余后缀。
5. **所有会修改数据的 AJAX/表单接口必须同时校验 `checkRefererHost()` 与 CSRF**（`csrf_token()` / `csrf_verify()`），禁止使用 GET 执行写操作；新接口优先用 `RainbowDrive\Core\Request` 与 `JsonResponse`。

## 代码风格

- 4 空格缩进、UTF-8、LF 换行（见 `.editorconfig`）。
- 新文件使用 `declare(strict_types=1);` 与命名空间；类名 `PascalCase`，方法 `camelCase`，常量 `UPPER_SNAKE_CASE`。
- 保持函数短小、单一职责；复杂的业务规则写进 Service，并在 `docs/` 补充说明，而不是在代码里写大段注释。
- 兼容旧页面时保留原有全局函数名包装（例如 `marketplace_*`），但实际实现放在 `src/` 中。

## 提交前检查

```bash
composer install
composer test        # PHPUnit 单元测试
composer analyse     # PHPStan
```

同时请对改动过的 PHP 文件执行语法检查：

```bash
php -l path/to/changed.php
```

也可以在本地设置 `APP_DEBUG=1` 启动站点，确认页面、接口与错误页行为正常。

## 测试要求

- 权限判断（`FileAccessPolicy`）、文件生命周期与配额（`FileLifecycleService`、`QuotaService`）、资金/订单/卡密（`CardService`、`OrderService`）等高风险路径必须补充或更新 `tests/Unit/` 下的测试。
- 修复 Bug 时请先补一个能复现问题的测试（能写单元测试时），再修复实现。
- 提交 PR 时请说明：改了什么、为什么改、如何验证；涉及界面改动的请附上桌面与移动端截图。

## 文档

- 目录职责、请求生命周期、迁移写法等以 `docs/ARCHITECTURE.md` 为准；修改架构或新增公共约定时请同步更新该文档与 `README.md`。

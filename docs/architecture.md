# SHOPAGG CMS 系统架构

> **归属仓库**：`shopagg-b2b-website`（v1.x，当前稳定版 `v1.3.6`）
> **适用范围**：后端研发、架构师与 AI 助手；修改核心路由、数据库迁移、主题引擎或插件运行时前阅读。
> **相关文档**：[后台使用指南](admin-guide.md) · [模板开发指南](theme-development.md) · [插件开发指南](plugin-development.md) · [插件规范](plugin-specification.md)

---

## 1. 定位与生态边界

**SHOPAGG CMS** 是面向中国工厂与外贸企业的开源 B2B 官网系统，采用零框架依赖的纯 PHP + SQLite3 实现，既支持通过 `shopagg-host-manager` 托管部署，也支持独立自托管。

| 相关项目 | 角色 | 边界 |
| --- | --- | --- |
| `shopagg-b2b-website` | **SHOPAGG CMS v1.x 核心**（当前 `v1.3.6`） | 生产现役代码、主题、Plugin API 1.0 |
| `shopagg.org` | SHOPAGG CMS 官网（Astro 静态站） | 发布公开使用/开发文档与构建期版本 JSON |
| `shopagg-update-server` | 独立更新服务（`update.shopagg.org`） | Cloudflare Worker 代理 GitHub Releases，与主平台隔离 |
| `Lighthouse-CMS-2.0` | 新一代开源预览版（`2.0.0-alpha.1`） | Astro 7 + Cloudflare Workers/D1/R2/KV，尚在开发预览期，不替代 v1.x 生产托管 |

---

## 2. 技术栈与运行环境

| 层次 | 技术实现 | 说明 |
| --- | --- | --- |
| PHP 运行时 | PHP 8.1+ | 必需扩展：`sqlite3`、`mbstring`、`fileinfo`；不依赖 Composer |
| 数据存储 | SQLite3（WAL 模式） | 单站单库 `storage/site.db`，`PRAGMA foreign_keys = ON`，忙超时 `5000ms` |
| Web 服务器 | Nginx（托管版由 Host Manager 独立 sidecar 管理）或 Apache | 需要 URL 重写指向 `index.php` |
| 前台样式与组件 | Tailwind CSS CDN、Font Awesome、Swiper.js | 无需前端构建管线即可部署主题 |
| 后台交互 | Jodit 富文本编辑器、SortableJS 拖拽排序 | 后台视图位于 `app/views/admin/` |

---

## 3. 核心目录结构

```text
shopagg-b2b-website/
├── index.php                  # 唯一入口：定义 APP_VERSION、PSR-4 自动加载、触发迁移与路由分发
├── shopagg                    # CLI 工具（plugin:make / validate / pack / test / jobs / rollback 等）
├── app/
│   ├── Core/                  # Router、Controller、Database、Migrator、AuthManager、MediaManager
│   ├── Controllers/           # BaseController、SiteController、AdminController
│   ├── Models/                # BaseModel、User、Setting、Product、PostModel、Category、Inquiry、Message、Slider、Menu、Updater 等
│   ├── Helpers/               # Helpers.php（模板全局函数）、SecurityHelper.php
│   ├── Migrations/            # 按时间戳排序的版本化 SQLite 迁移文件
│   ├── Plugins/               # PluginRuntime、PluginManifest、PluginSchema、Contracts、DTO、Exceptions
│   ├── views/admin/           # 后台界面模板与统一布局 layout.php
│   └── routes.php             # 集中路由表
├── themes/                    # 前台主题目录（默认 themes/default/）
├── assets/admin/              # 后台静态资源
├── storage/                   # 禁止 Web 直接访问：site.db、blocks/、plugins/、cache/plugins.php、backups/、logs/
├── uploads/                   # 按 YYYYMM 分目录的上传媒体（含防列目录规则）
└── docs/                      # 仓库内开发与使用文档
```

---

## 4. 请求生命周期与分层

```mermaid
flowchart TD
    Req["HTTP 请求"] --> Entry["index.php\n初始化 / PSR-4 / 全局辅助函数"]
    Entry --> DB["Database::getInstance()\nSQLite3 WAL + Migrator 自动迁移"]
    DB --> PluginBoot["PluginRuntime\n读取 storage/cache/plugins.php + 派发 system.booted"]
    PluginBoot --> Router["Router\n正则路径匹配（支持 :slug 与插件一级路由）"]
    Router --> Ctrl["Controller 层\nSiteController / AdminController / 插件处理器"]
    Ctrl --> Model["Models 层\nBaseModel 参数化查询"]
    Ctrl --> View["视图渲染层\n前台 themes/{theme} / 后台 app/views/admin"]
```

- **正常请求零目录扫描**：插件元数据在启用、停用、升级、回滚时编译写入 `storage/cache/plugins.php`，正常请求直接读取缓存。
- **自动迁移**：首次访问或升级后由 `Migrator::runAllPending()` 顺序执行未落库的迁移并写入 `migrations` 表。

---

## 5. 核心模块与数据模型

### 5.1 核心表概览

| 业务域 | 核心表 | 关键设计 |
| --- | --- | --- |
| 账号与设置 | `users`、`settings`、`migrations`、`update_logs` | `users` 支持 `admin` / `staff` 角色与模块级权限；`settings` 为全站 KV 配置 |
| 产品与商品 | `products`、`product_categories`、`product_prices`、`product_skus` | 支持多级分类、四种价格模式（含区间价/阶梯价）、多规格 SKU 与软删除（`deleted_at`） |
| 内容与媒体 | `posts`、`media_files`、`media_directories`、`media_index_state` | `posts` 以 `post_type`（`post`/`case`/`page`）统一管理内容；文件与目录索引在媒体写操作时增量维护，首次读取自动初始化，外部改动通过后台同步按钮或 `media:reindex` 重建 |
| 询盘与留言 | `inquiries`、`messages` | 记录产品关联、数量、来源 URL、IP、User-Agent 与处理状态流转 |
| 外观与导航 | `sliders`、`slider_items`、`menus`、`menu_items` | 轮播图与多级导航菜单由数据库维护，区块覆盖值保存在 `storage/blocks/{theme}.php` |
| 扩展与商店 | `plugins`、插件任务表、`app_store_theme_installs` | 插件业务表统一强制 `p_{plugin_id}_*` 前缀；主题与插件支持版本更新与授权状态校验 |

商品及价格、菜单及菜单项、轮播图及图片项、批量设置通过 `Core\Transaction` 的保存点保证原子保存，并支持嵌套事务。`product.saved` 在商品事务提交后派发。原有模型方法和控制器 URL 保留；`save_uploaded_image()` 委托媒体服务，并保留 `[success, path/message]` 返回格式和原事件来源。

媒体重建与媒体写操作共用可重入的文件锁，重建中的数据库变更在事务内完成。正常读取只查询索引；同步外部文件时按文件修改时间与大小识别变化，保留已有标题、原始文件名与记录 ID。升级迁移只增加索引字段和表，不移动或删除上传文件。

列表读取使用 `BaseModel::fetchPage()` 与 `Core\Pagination` 统一边界及返回结构：`items`、`total`、`page`、`per_page`、`total_pages`。后台产品、文章、案例、独立页、留言和询单默认每页 20 条，上限 100；空结果和越界页码自动归一。商品选择器保持原有 60 条上限，站内搜索保持 48 条上限。原有 `getList()`、`getAdminList()`、`getAll()` 等全量接口与 CSV 导出不变；分页链接保留筛选和部署子目录，写操作通过可选 `return_to` 返回同一列表。

分类数量使用一次 `GROUP BY` 查询；菜单和轮播图列表通过一次聚合关联获取有效子项数量。计数口径沿用旧方法：分类统计直接归属的所有状态内容，菜单/轮播图只统计 `active` 子项。

`AdminController` 先认证，再按首次调用创建并缓存模型与服务。登录和普通列表不会创建媒体、更新或备份目录；翻译选项仅在翻译设置页准备。核心页面依据渲染内容声明编辑器/拖拽库需求，保留原有脚本执行时机；媒体与商品选择器在首次打开时绑定事件，并防止重复绑定。`AdminPageRenderer::render()` 原有三参数调用继续加载两类库；可选第四参数 `['editor', 'sortable']`（或其子集）允许插件显式声明需求。

文章、案例和独立页使用类型配置驱动的列表、表单及保存流程；产品/文章分类共用分类处理流程，原控制器方法和 URL 保留。类型校验防止跨模块修改记录；`post.saved` 仍只在文章保存后派发，事件字段保持不变。后台模板读取集中于 `AdminPageRenderer::view()`，分类和菜单树通过 `Core\Tree` 一次分组构建，保留原排序、层级和叶节点结构。

`Core\RequestCache` 只缓存当前请求的数据：设置及产品/内容/菜单/轮播图辅助函数按 SQLite 连接隔离，区块默认值、覆盖值和合并值按主题隔离。相关模型写入、区块保存及事务结束会失效缓存，包括回滚路径。插件直接执行 SQL、自行管理事务或在常驻进程中复用运行时，须在对应写入/事务结束调用 `RequestCache::forgetDatabase($db)`，每个新请求调用 `RequestCache::clear()`；此缓存不监控外部连接或文件修改。

后台 `assets/admin/request.js` 提供共享请求、CSRF、错误解析和提交保护；选择器通过取消请求及序号校验丢弃过期结果。上传保留现有接口格式，XHR 进度上传复用同一响应解析器。产品/内容/菜单表单共用保存动作，`save_action=continue` 保存后留在编辑页，`return` 返回列表；未提交该字段时沿用原跳转。`Core\AdminForm` 将 `return_to` 限定为所属列表并保留筛选参数。菜单新建可同时提交完整嵌套项，元数据和子项在同一事务内保存。

### 5.2 认证与权限（`AuthManager`）

- 密码使用 bcrypt（`password_hash` / `password_verify`）。
- 角色分为 `admin`（全权）和 `staff`（按权限模块白名单授权：`products`、`cases`、`blog`、`inbox`、`settings`、`staff` 以及插件声明的 `plugin.{id}.{perm}`）。

### 5.3 主题与区块机制

- 前台视图顺序加载：`themes/{theme}/functions.php` → `header.php` → `{view}.php` → `footer.php`（主题不存在时回退 `default`）。
- 默认主题的产品、文章和案例列表每页 12 条。主题在 `style.css` 元信息中声明 `List Pagination: true` 后接收当前页 `$items` 与 `$pagination`，并负责渲染翻页控件；未声明的旧主题继续获得完整列表。缺失模板回退默认主题时采用默认模板的分页能力。
- 首页默认向旧主题提供 6 个产品和 6 个案例。主题声明 `Home Data: template` 后由模板自行查询展示内容，控制器跳过预加载；默认主题已采用此模式，隐藏的数据区块不查询对应内容，重复调用相同辅助函数共享请求缓存。
- 区块配置采用“主题 `blocks.php` 默认值 + `storage/blocks/{theme}.php` 用户覆盖值”合并模式，通过 `block()` / `block_all()` 读取。详见[模板开发指南](theme-development.md)。

### 5.4 Plugin API 1.0

- 进程内 PHP 插件系统，通过 `plugin.json` Manifest 声明路由、事件、过滤器、插槽、服务契约（`provides_services` / `requires_services`）、分片/周期任务、后台菜单与权限，由 `app/Plugins/PluginManifest.php` 校验。
- 静态资源与插件代码分别存放于固定版本化目录与受保护 `storage/plugins/`，脱离 `uploads/` 目录。详见[插件开发指南](plugin-development.md)与[插件规范](plugin-specification.md)。

---

## 6. 安全架构

| 安全维度 | 实现要求 |
| --- | --- |
| XSS 防护 | 模板输出一律使用 `h()` 转义；URL 使用 `url()` / `asset_url()` |
| SQL 注入防护 | 模型层基于 `BaseModel` 预处理语句与参数绑定 |
| CSRF 防护 | 所有后台写操作与插件写路由校验 `csrf_token()` / `csrf_check()` 或 `csrf` 中间件 |
| 文件上传安全 | `MediaManager` 校验真实 MIME、扩展名与体积上限；`uploads/` 禁止脚本执行与列目录 |
| 目录保护 | `storage/`（含 `site.db` 与插件 PHP 源码）严禁经由 Web 直接访问 |
| 多租户隔离（托管版） | 由 `shopagg-host-manager` 为每站提供独立 Linux UID、PHP-FPM、Nginx、配额与 AppArmor 边界 |

---

## 7. 本地预览与更新

本机快速预览（仅用于开发调试，正式托管站由 Host Manager 部署）：

```bash
php -S 127.0.0.1:8000
```

程序更新通过独立更新服务 `update.shopagg.org`（代理 GitHub Releases）检查与下载，更新前自动执行备份与迁移检查。

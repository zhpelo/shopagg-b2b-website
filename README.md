<div align="center">

<a href="https://shopagg.org/">
  <img src="assets/admin/images/shopagg-icon.webp" width="88" height="88" alt="SHOPAGG CMS Logo">
</a>

# SHOPAGG CMS

**专为外贸工厂与 B2B 企业打造的轻量级开源官网系统**
**— 更轻、更快、更省心的 WordPress 替代方案 —**

纯 PHP 8.1+ · SQLite3 单文件数据库 · 零 Composer 依赖 · 自带主题与插件生态 · MIT 开源

[官网](https://shopagg.org/) · [在线演示](https://demo.shopagg.org/) · [使用文档](https://shopagg.org/usage) · [开发文档](https://shopagg.org/developer) · [官方免运维托管](https://www.shopagg.com/)

[简体中文](README.md) · [English](README.en.md)

[![GitHub Stars](https://img.shields.io/github/stars/zhpelo/shopagg-b2b-website?style=social)](https://github.com/zhpelo/shopagg-b2b-website/stargazers)
[![Latest release](https://img.shields.io/github/v/release/zhpelo/shopagg-b2b-website?display_name=tag&sort=semver)](https://shopagg.org/releases)
[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1+-777BB4?logo=php&logoColor=white)](https://shopagg.org/api/compatibility.json)
[![SQLite3](https://img.shields.io/badge/SQLite3-Zero_DB_Ops-003B57?logo=sqlite&logoColor=white)](https://shopagg.org/developer/data-model)
[![License: MIT](https://img.shields.io/badge/License-MIT-22C55E.svg)](LICENSE)

</div>

---

## 为什么做 SHOPAGG CMS？

在运营外贸独立站托管平台（[shopagg.com](https://www.shopagg.com/)）的 3 年里，我们维护过大量基于 WordPress 的 B2B 企业官网，长期面对同一批痛点：

- **太重太慢**：装上页面构建器、SEO、表单、多语言和缓存插件后，页面膨胀，拖垮 Google 访问速度与自然排名；
- **维护噩梦**：插件版本冲突频发、MySQL 运维繁琐、站点极易成为挂马攻击目标；
- **SaaS 昂贵且封闭**：传统 B2B 建站 SaaS 年费高昂，一旦停费就失去网站与长期沉淀的 SEO 权重。

因此，我们用务实的工程哲学重新打造了 **SHOPAGG CMS**——把产品目录、多语言、询盘线索、SEO、主题外观和插件系统整合在一个**零依赖、纯 PHP + SQLite** 的轻量内核中。**5 分钟即可上线，备份整站只需拷贝数据文件，100% 掌握数据主权。**

> 每周一持续迭代发版（Weekly Release）。欢迎点亮右上角 **Star** 关注项目进展，或在 [Issues](https://github.com/zhpelo/shopagg-b2b-website/issues) 中提出你需要的外贸建站能力。

---

## 方案对比

| 对比维度 | SHOPAGG CMS（开源） | WordPress + 插件堆砌 | 封闭式 B2B SaaS |
|---|---|---|---|
| **核心定位** | 专为外贸 B2B 官网与询盘打造 | 通用博客 / 全能 CMS | 标准化模板租赁 |
| **部署与依赖** | **PHP 8.1+ & SQLite3，零 Composer，无需 MySQL** | PHP + MySQL + 大量第三方插件 | 无法自托管 |
| **服务器开销** | 极低（虚拟主机 / 入门 VPS 流畅运行） | 较高（需额外缓存与性能调优） | 按年订阅（成本较高） |
| **数据主权与迁移** | **100% 自主可控，单文件数据库秒级备份** | 自主可控，但数据库迁移较繁琐 | 平台锁定，停费即丢失 |
| **维护与安全** | **架构精简，后台一键更新并自动备份** | 插件生态复杂，易冲突与被攻击 | 平台维护 |
| **开源协议** | **MIT（个人、企业与建站工作室均可免费商用）** | GPL | 闭源 |

---

## 界面预览

访问 **[demo.shopagg.org](https://demo.shopagg.org/)** 体验前台效果，后台操作流程可查看 [使用文档](https://shopagg.org/usage)。

### 前台

<img alt="SHOPAGG CMS 前台页面" src="https://github.com/user-attachments/assets/2f9f289a-3ccf-48b5-a959-aaa3699cc9ce">

### 后台

| 仪表盘 | 产品与多规格管理 |
|:---:|:---:|
| <img alt="SHOPAGG CMS 仪表盘" src="https://github.com/user-attachments/assets/b6400b0b-f345-4321-9c90-5925c1e6b790"> | <img alt="SHOPAGG CMS 产品管理" src="https://github.com/user-attachments/assets/86918ca6-dd59-4fde-bacf-eef4dc668460"> |

| 媒体库 | 系统与扩展设置 |
|:---:|:---:|
| <img alt="SHOPAGG CMS 媒体库" src="https://github.com/user-attachments/assets/18a252ad-de48-4a3f-8fee-5833cc668460"> | <img alt="SHOPAGG CMS 系统设置" src="https://github.com/user-attachments/assets/21f24c46-7716-47df-bdeb-0cf2228ba5fd"> |

---

## 核心能力

| 领域 | 开箱即用能力 | 进一步了解 |
|---|---|---|
| **B2B 产品体系** | 多级分类、产品图集、4 种 B2B 价格模式、多规格 SKU、软删除 | [产品管理文档](https://shopagg.org/usage/product-management) |
| **询盘与线索** | 联系留言、产品定向询盘、跟进状态管理、CSV 一键导出 | [询盘与日常运营](https://shopagg.org/usage/inquiries) |
| **SEO 与全球化** | SEO 字段、Sitemap、Open Graph、249 种在线翻译语言 | [32 项完整能力清单](https://shopagg.org/capabilities) |
| **内容与外观** | 文章、案例、独立页面、媒体库、主题切换、可视化可配置区块、菜单与轮播 | [内容与外观文档](https://shopagg.org/usage/content-and-appearance) |
| **主题与插件生态** | 内置应用商店、`Plugin API 1.0`（路由/事件/过滤器/服务/任务）、CLI 脚手架 | [扩展与设置文档](https://shopagg.org/usage/settings-and-extensions) |
| **运维与安全** | Staff 员工权限、CSRF/上传校验、安全响应头、GitHub Release 一键更新与自动备份 | [运维与安全文档](https://shopagg.org/developer/operations) |

---

## 快速开始

### 方式一：Docker 一键启动（推荐，1 分钟体验）

```bash
git clone https://github.com/zhpelo/shopagg-b2b-website.git
cd shopagg-b2b-website
docker compose up -d
```

启动后访问：`http://localhost:8080`
后台入口：`http://localhost:8080/admin/login`（默认初始账号：`admin` / `admin123`，首次登录后请立即修改密码）。

> 如需更换端口，可运行 `SHOPAGG_PORT=8088 docker compose up -d`。数据会自动持久化在 Docker Volumes 中。

### 方式二：传统主机 / VPS / 宝塔 / 1Panel 部署

**环境要求**：PHP 8.1+（启用 `sqlite3`、`mbstring`、`fileinfo`、`zip` 扩展），Apache（开启 `mod_rewrite`）或 Nginx。

```bash
git clone https://github.com/zhpelo/shopagg-b2b-website.git
cd shopagg-b2b-website
chmod -R 755 storage uploads
```

将站点根目录指向项目目录并配置伪静态，首次访问网站即可自动创建 SQLite 数据库（`storage/site.db`）并完成迁移。

> 完整的 Apache / Nginx 伪静态规则、升级备份与上线检查清单，请阅读 [安装与入门指南](https://shopagg.org/usage/getting-started)。

---

## 开发者与扩展生态

SHOPAGG CMS 采用纯 PHP MVC 架构与 Manifest 驱动的 **Plugin API 1.0**，欢迎外贸建站工作室与开发者在不修改核心代码的前提下构建主题与插件：

```bash
# 快速生成、校验并打包一个插件
php shopagg plugin:make my-plugin
php shopagg plugin:validate plugin-dev/my-plugin
php shopagg plugin:pack plugin-dev/my-plugin
```

- **系统架构与数据模型**：[开发者文档](https://shopagg.org/developer) · [系统架构](https://shopagg.org/developer/architecture) · [数据模型](https://shopagg.org/developer/data-model)
- **主题与插件开发**：[主题开发指南](https://shopagg.org/developer/themes) · [插件开发指南](https://shopagg.org/developer/plugins) · [安全边界](https://shopagg.org/developer/security)
- **本地验证与回归测试**：包含事务、媒体、HTTP 与 Playwright 浏览器回归测试（`php tests/core/common.php` 等），详见 [开发与运维文档](https://shopagg.org/developer/operations)。
- **AI 与机器可读资源**：[llms.txt](https://shopagg.org/llms.txt) · [llms-full.txt](https://shopagg.org/llms-full.txt) · [能力 JSON](https://shopagg.org/api/capabilities.json) · [OpenAPI](https://shopagg.org/api/openapi.json)

---

## 开源自托管 vs 官方云托管

- **开源自托管（本项目）**：MIT 协议永久免费，适合开发者、外贸技术团队与建站工作室自由部署和商业交付。
- **官方免运维托管（[shopagg.com](https://www.shopagg.com/)）**：如果你不想维护服务器、SSL、全球加速与备份，可直接使用我们稳定运营 3 年的官方云托管平台，一键开站并获取更多行业商业主题与技术支持。

---

## 参与贡献

欢迎提交 Issue、功能建议或 Pull Request：

1. Fork 本仓库并从 `main` 创建特性分支；
2. 保持改动聚焦，提交前运行相关回归测试（`php tests/core/*.php`）；
3. 提交 Pull Request，说明问题背景、行为变化与验证方式。

如果 SHOPAGG CMS 帮到了你或你的外贸客户，欢迎点亮右上角的 **Star** 支持我们持续迭代！

## License

基于 [MIT License](LICENSE) 开源 — 可自由用于个人和商业项目，支持修改与再分发。

---

<div align="center">

了解更多产品信息、阅读完整文档或下载最新发行版，请访问 **[SHOPAGG CMS 官网](https://shopagg.org/)**。

</div>

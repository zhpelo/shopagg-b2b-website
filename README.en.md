<div align="center">

<a href="https://shopagg.org/">
  <img src="assets/admin/images/shopagg-icon.webp" width="88" height="88" alt="SHOPAGG CMS Logo">
</a>

# SHOPAGG CMS

**Lightweight Open-Source B2B Website CMS for Manufacturers & Exporters**
**— A Faster, Simpler, Zero-Bloat WordPress Alternative —**

Pure PHP 8.1+ · SQLite3 Single-File DB · Zero Composer Dependencies · Theme & Plugin Ecosystem · MIT Licensed

[Website](https://shopagg.org/) · [Live Demo](https://demo.shopagg.org/) · [User Guide](https://shopagg.org/usage) · [Developer Docs](https://shopagg.org/developer) · [Managed Hosting](https://www.shopagg.com/)

[简体中文](README.md) · [English](README.en.md)

[![GitHub Stars](https://img.shields.io/github/stars/zhpelo/shopagg-b2b-website?style=social)](https://github.com/zhpelo/shopagg-b2b-website/stargazers)
[![Latest release](https://img.shields.io/github/v/release/zhpelo/shopagg-b2b-website?display_name=tag&sort=semver)](https://shopagg.org/releases)
[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1+-777BB4?logo=php&logoColor=white)](https://shopagg.org/api/compatibility.json)
[![SQLite3](https://img.shields.io/badge/SQLite3-Zero_DB_Ops-003B57?logo=sqlite&logoColor=white)](https://shopagg.org/developer/data-model)
[![License: MIT](https://img.shields.io/badge/License-MIT-22C55E.svg)](LICENSE)

</div>

---

## Why SHOPAGG CMS?

After 3 years of running a managed hosting platform ([shopagg.com](https://www.shopagg.com/)) for B2B export websites, we saw the same WordPress pain points repeat across hundreds of sites:

- **Bloated & Slow**: Stacking page builders, SEO, inquiry forms, multilingual, and caching plugins drags down Core Web Vitals and Google rankings.
- **Maintenance Burden**: Plugin conflicts, MySQL management, and constant security patching eat into agency margins.
- **SaaS Lock-in**: Closed B2B website SaaS platforms charge high annual fees and lock away your site and SEO equity if you stop paying.

We built **SHOPAGG CMS** from the ground up with pragmatic engineering: product catalogs, multi-language support, B2B inquiry management, SEO, themes, and a clean plugin runtime in a **zero-dependency PHP + SQLite** core. **Deploy in 5 minutes, back up your database as a single file, and own 100% of your data.**

> **Weekly Releases every Monday.** Star this repo to follow along, or open an [Issue](https://github.com/zhpelo/shopagg-b2b-website/issues) to request features for your B2B workflow.

---

## How It Compares

| Dimension | SHOPAGG CMS (Open Source) | WordPress + Plugins | Closed B2B SaaS |
|---|---|---|---|
| **Focus** | Purpose-built for B2B catalogs & inquiries | General-purpose blog / CMS | Standardized rented templates |
| **Stack & Dependencies** | **PHP 8.1+ & SQLite3, zero Composer, no MySQL** | PHP + MySQL + heavy plugin stack | Not self-hostable |
| **Hosting Cost** | Minimal (runs fast on shared hosting or $5 VPS) | Higher (requires caching & tuning) | High annual subscription |
| **Data Ownership** | **100% yours, single-file DB backup & migration** | Yours, but DB & file migrations are heavier | Vendor lock-in |
| **Maintenance** | **Lean core, built-in GitHub updates & auto-backup** | Frequent plugin conflicts & security surface | Vendor managed |
| **License** | **MIT (free for personal, business & agency use)** | GPL | Proprietary |

---

## Preview

Explore the live storefront at **[demo.shopagg.org](https://demo.shopagg.org/)**, or check the [User Guide](https://shopagg.org/usage) for admin workflows.

### Storefront

<img alt="SHOPAGG CMS frontend" src="https://github.com/user-attachments/assets/2f9f289a-3ccf-48b5-a959-aaa3699cc9ce">

### Admin Panel

| Dashboard | Product & SKU Management |
|:---:|:---:|
| <img alt="SHOPAGG CMS dashboard" src="https://github.com/user-attachments/assets/b6400b0b-f345-4321-9c90-5925c1e6b790"> | <img alt="SHOPAGG CMS product management" src="https://github.com/user-attachments/assets/86918ca6-dd59-4fde-bacf-eef4dc668460"> |

| Media Library | Settings & Extensions |
|:---:|:---:|
| <img alt="SHOPAGG CMS media library" src="https://github.com/user-attachments/assets/18a252ad-de48-4a3f-8fee-5833cc668460"> | <img alt="SHOPAGG CMS settings" src="https://github.com/user-attachments/assets/21f24c46-7716-47df-bdeb-0cf2228ba5fd"> |

---

## Core Capabilities

| Area | Built-in Features | Docs |
|---|---|---|
| **B2B Catalog** | Nested categories, galleries, 4 B2B pricing modes, multi-variant SKUs, soft delete | [Product management](https://shopagg.org/usage/product-management) |
| **Inquiries & Leads** | Contact messages, product inquiries, status tracking, CSV export | [Inquiries](https://shopagg.org/usage/inquiries) |
| **SEO & Localization** | Custom SEO metadata, Sitemap, Open Graph, 249 online translation languages | [32-item capability catalog](https://shopagg.org/capabilities) |
| **Content & Appearance** | Posts, case studies, pages, media library, theme switching, configurable blocks, menus, sliders | [Content & appearance](https://shopagg.org/usage/content-and-appearance) |
| **Themes & Plugins** | Built-in App Store, `Plugin API 1.0` (routes, events, filters, services, jobs), CLI tooling | [Settings & extensions](https://shopagg.org/usage/settings-and-extensions) |
| **Operations & Security** | Staff permissions, CSRF & upload validation, security headers, GitHub Release updates & backups | [Operations & security](https://shopagg.org/developer/operations) |

---

## Quick Start

### Option 1: Docker Compose (Recommended, ~1 minute)

```bash
git clone https://github.com/zhpelo/shopagg-b2b-website.git
cd shopagg-b2b-website
docker compose up -d
```

Open `http://localhost:8080` in your browser.
Admin panel: `http://localhost:8080/admin/login` (default credentials: `admin` / `admin123` — change immediately after first login).

> To use a custom port, run `SHOPAGG_PORT=8088 docker compose up -d`. Persistent data is stored in Docker volumes.

### Option 2: Shared Hosting / VPS (Apache or Nginx)

**Requirements**: PHP 8.1+ with `sqlite3`, `mbstring`, `fileinfo`, and `zip` extensions; Apache (`mod_rewrite`) or Nginx.

```bash
git clone https://github.com/zhpelo/shopagg-b2b-website.git
cd shopagg-b2b-website
chmod -R 755 storage uploads
```

Point your web server document root to the project directory and enable URL rewriting. On first visit, SHOPAGG CMS automatically creates the SQLite database (`storage/site.db`) and runs migrations.

> See the [Installation Guide](https://shopagg.org/usage/getting-started) for full Apache/Nginx rules and production checklists.

---

## Developer & Extension Ecosystem

Extend SHOPAGG CMS cleanly without modifying core files using **Plugin API 1.0** and the built-in CLI:

```bash
# Scaffold, validate, and package a plugin
php shopagg plugin:make my-plugin
php shopagg plugin:validate plugin-dev/my-plugin
php shopagg plugin:pack plugin-dev/my-plugin
```

- **Architecture & Data Model**: [Developer Docs](https://shopagg.org/developer) · [Architecture](https://shopagg.org/developer/architecture) · [Data Model](https://shopagg.org/developer/data-model)
- **Themes & Plugins**: [Theme Guide](https://shopagg.org/developer/themes) · [Plugin Guide](https://shopagg.org/developer/plugins) · [Security Boundaries](https://shopagg.org/developer/security)
- **Testing & Verification**: Includes core regression suites (`php tests/core/common.php`, `http.php`, etc.) and optional Playwright browser checks — see [Operations](https://shopagg.org/developer/operations).
- **AI & Machine-Readable Resources**: [llms.txt](https://shopagg.org/llms.txt) · [llms-full.txt](https://shopagg.org/llms-full.txt) · [Capabilities JSON](https://shopagg.org/api/capabilities.json) · [OpenAPI](https://shopagg.org/api/openapi.json)

---

## Self-Hosted vs. Managed Cloud

- **Self-Hosted (This Repo)**: Free forever under the MIT License — ideal for developers, export teams, and agencies delivering client sites.
- **Managed Cloud ([shopagg.com](https://www.shopagg.com/))**: Prefer zero server maintenance? Deploy on our official managed platform with SSL, global performance, backups, and commercial B2B themes.

---

## Contributing

Issues, feature ideas, themes, plugins, and pull requests are all welcome:

1. Fork this repository and create a feature branch from `main`.
2. Keep changes focused and run the core regression tests (`php tests/core/*.php`).
3. Open a Pull Request describing the motivation, changes, and verification.

If SHOPAGG CMS helps you or your clients, please give it a **Star** to support our weekly releases!

## License

Released under the [MIT License](LICENSE).

---

<div align="center">

Learn more, read the full documentation, or download the latest release at **[shopagg.org](https://shopagg.org/)**.

</div>

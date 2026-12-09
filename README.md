# WordPress AGY Updated

A modernized distribution of **WordPress 7.1.5** (*"Mary Lou"*) engineered for **PHP 8.3/8.4+**, combining:

- **8 Core Modernization Upgrades** under `wp-includes/agy/` (`WordPress\Agy\*`)
- **AGY Admin Control Center** & live **GEO / Agent-Native Web** (`/llms.txt`, `Accept: text/markdown`, JSON-LD `@graph`, OpenAPI 3.1, MCP JSON-RPC 2.0)
- **AGY Builder** — an Elementor-inspired visual page builder theme with 15 widgets, Global Design System tokens, and REST API
- **[Roots.io](https://roots.io/) Stack Integration** — **Bedrock** (`.env`, per-environment configs, Composer `wordpress-core` package), **Sage** (Vite 6 + Tailwind CSS v4 + Blade views), and **Trellis-style Ops** (hardened Nginx + PHP 8.4-FPM + zero-downtime atomic deployments)
- **Legacy WordPress Upgrade & Migration CLI Toolkit** (`tools/upgrade/`) supporting Beaver Builder, UABB, PowerPack, Elementor, WPBakery, Divi, Gutenberg, and Classic sites

---

## 1. The 8 Major Core Upgrades (`wp-includes/agy/`)

Loaded automatically from `wp-settings.php` via `wp-includes/agy/bootstrap.php`, exposing the global `wp_agy()` DI service container.

| # | Upgrade | Namespace | Key Capabilities |
|---|---|---|---|
| **1** | **Signed Packages, Permission Manifests & Plugin Sandboxing** | `WordPress\Agy\Security\*` | Ed25519 (`ext-sodium`) & HMAC-SHA256 package signing, trust store, `plugin.json` capability manifests with version diffs, runtime `SandboxGuard` (`audit` / `enforce` modes) |
| **2** | **Structured Content & Custom Tables Engine** | `WordPress\Agy\Data\*` | Typed `ContentSchema`, dual MySQL/SQLite `SqlSchemaCompiler`, checksummed `MigrationRunner`, parameterized `QueryBuilder`, and live `OptionsBudgetMonitor` (`wp_options` autoload auditing) |
| **3** | **Core Runtime Modernization (PHP 8.3+ Floor & DI)** | `WordPress\Agy\Container\*`, `Hooks\*`, `Runtime\*` | Strict-typed PSR-4 autoloader, auto-wiring `ServiceContainer` (`wp_agy()`), `TypedHookRegistry` with payload contracts, and PHP 8.3+ `RuntimeRequirements` telemetry |
| **4** | **Atomic Updates, Rollbacks & Dependency Resolver** | `WordPress\Agy\Updates\*` | Shadow-directory `AtomicUpdater` with pre/post PHP syntax checks and automatic rollback, SemVer `DependencyResolver` (`^`, `~`, `>=`, conflict detection) |
| **5** | **Built-in Edge-Aware Caching & Asset Pipeline** | `WordPress\Agy\Cache\*` | `SurrogateCacheEngine` emitting `Cache-Tag` / `Surrogate-Key` headers with automatic `save_post`, `deleted_post`, and `edited_term` invalidation; `AssetOrchestrator` (`importmap` + 14 KB Critical CSS budget) |
| **6** | **Native Multilingual & Locale Graph** | `WordPress\Agy\Multilingual\*` | Canonical `TranslationGraph` (`wp_agy_translations` schema) with source-hash stale translation detection; `LocaleRouter` (URL prefix parsing, fallback chains, `hreflang` + `x-default`) |
| **7** | **Real-Time Collaboration & Editorial Workflows** | `WordPress\Agy\Collaboration\*` | Role-guarded `EditorialStateMachine` + atomic **Scheduled Content Bundles**; `SyncDocumentBroker` with monotonic revisions, presence leases, and block-level suggestions |
| **8** | **Agent-Native Web, Modern Auth & MCP/GEO Bridge** | `WordPress\Agy\AgentWeb\*` | `ModernAuthManager` (WebAuthn/Passkeys challenge lifecycle, RFC 6238 TOTP 2FA, OAuth 2.1 PKCE `S256`), `OpenApiGenerator` (OpenAPI 3.1.0), `McpAbilitiesBridge` (JSON-RPC 2.0 MCP server), `GeoContentNegotiator` (`/llms.txt`, Markdown negotiation, JSON-LD `@graph`) |

### AGY Admin Control Center
Available in `/wp-admin/` under **AGY Core** (`admin.php?page=agy-core-dashboard`):
- Live PHP 8.3+ runtime telemetry and module status
- `wp_options` autoload budget monitor (`OptionsBudgetMonitor`)
- One-click `SandboxGuard` mode switcher (`audit` / `enforce`)
- Tag-based surrogate cache purge (`SurrogateCacheEngine`)
- Direct links to `/wp-json/agy/v1/health`, `/wp-json/agy/v1/openapi.json`, `/llms.txt`, and the Visual Builder (`?agy_builder=1`)

---

## 2. AGY Builder Theme (`wp-content/themes/agy-builder/`)

A lightweight visual page builder theme engineered specifically for WordPress 7.1.5 AGY:

- **Visual Editor (`?agy_builder=1`):** Front-end canvas, widget inspector (Content & Style tabs), responsive preview toggles, user-saved templates, and instant publish + surrogate cache invalidation.
- **15 Native Widgets:** `hero`, `heading`, `text`, `button`, `image`, `feature-grid`, `pricing-table`, `accordion`, `testimonial`, `spacer-divider`, `stats-counter`, `cta-banner`, `video-embed`, `contact-form` (with server-side email validation, honeypot spam protection, and submission log), and `tabs`.
- **Global Design System & Theme Builder:** Centralized CSS custom properties (`--agy-primary`, `--agy-accent`, `--agy-font`, `--agy-radius`, `--agy-container`), custom CSS injection, and structured JSON layouts stored in `_agy_builder_layout` post meta (non-destructive — original `post_content` is preserved).

---

## 3. Roots.io Stack Integration (Bedrock + Sage + Trellis)

Integrated in **non-destructive dual-mode** so upstream `WordPress/WordPress` core merges remain clean while providing full Roots workflows:

### Bedrock Configuration & Composer
- **Environment-driven config:** [config/application.php](config/application.php) + per-environment overrides in [config/environments/development.php](config/environments/development.php), [staging.php](config/environments/staging.php), and [production.php](config/environments/production.php).
- **Zero-dependency `.env` & Config bridge:** `WordPress\Agy\Roots\EnvLoader` and `WordPress\Agy\Roots\BedrockConfig` mirror `vlucas/phpdotenv` and `roots/wp-config` out-of-the-box, and automatically delegate to Composer packages when `vendor/autoload.php` is present.
- **Hardened defaults:** `DISALLOW_FILE_EDIT`, `DISALLOW_FILE_MODS` (staging/production), `DISALLOW_INDEXING` (non-production `blog_public=0`), `AUTOMATIC_UPDATER_DISABLED`, `FORCE_SSL_ADMIN` (production), reverse-proxy HTTPS awareness, and Apache `.htaccess` secret protection.
- **Composer `wordpress-core` distribution:** Root [composer.json](composer.json) declares `"type": "wordpress-core"` and `"provide": { "roots/wordpress-core-implementation": "7.1.5" }`. Downstream Bedrock sites can pull WordPress 7.1.5 AGY directly from this GitHub repository into `web/wp/` using the starter manifest at [ops/bedrock/composer.json](ops/bedrock/composer.json).
- **Dual-mode webroot:** Supports both root-level serving and Bedrock `web/` serving via [web/index.php](web/index.php) and [web/wp-config.php](web/wp-config.php).

### Sage Modern Theme Workflow (`wp-content/themes/agy-builder/`)
- **Vite 6 + Tailwind CSS v4:** Configured in `package.json`, `vite.config.js`, `resources/css/app.css`, `resources/css/editor.css`, and `resources/js/app.js` with `@theme` tokens mapped to AGY Builder CSS variables.
- **Automatic Asset Resolution (`AgyBuilder\SageBridge`):** Automatically switches between Vite HMR (`public/hot` during `npm run dev`), hashed production bundles (`public/build/manifest.json` after `npm run build`), and zero-build static fallback.
- **Blade Views & View Composers:** Lightweight Blade-syntax compiler for `resources/views/*.blade.php` (`{{ }}`, `{!! !!}`, `@if/@elseif/@else/@endif`, `@foreach`, `@include`) bound to `AgyBuilder\View\Composers\AppComposer`.

### Trellis-Style Hardened Operations (`ops/trellis/`)
- **Hardened Nginx vhost:** [ops/trellis/nginx/wordpress-agy.conf](ops/trellis/nginx/wordpress-agy.conf) blocks `.env`, `config/`, `vendor/`, `ops/`, `tests/`, `tools/`, `composer.json`, `wp-config*.php`, `xmlrpc.php`, and PHP execution inside `uploads/`, adds security headers, and enables immutable caching for Sage Vite bundles.
- **Production LEMP Docker Stack:** [docker-compose.production.yml](docker-compose.production.yml) runs `nginx:1.27-alpine` + `php:8.4-fpm` ([ops/trellis/Dockerfile.fpm](ops/trellis/Dockerfile.fpm) with Composer 2 & OPcache JIT) + `mariadb:11.4` + `redis:7-alpine`.
- **Zero-Downtime Atomic Deployer:** [ops/trellis/deploy.sh](ops/trellis/deploy.sh) clones releases into `releases/<timestamp>`, links shared `.env` and `wp-content/uploads`, runs Composer + Sage Vite build + AGY pre-flight tests, atomically swaps `current`, and prunes old releases.

---

## 4. Legacy WordPress Upgrade & Migration Toolkit (`tools/upgrade/`)

| Script | Purpose |
|---|---|
| `tools/upgrade/audit-legacy-site.php` | Audits classic or Bedrock WordPress sites for WP version, PHP 8.4 compatibility hazards (`create_function`, `mysql_*`, `mcrypt_*`, `each()`), legacy builders, custom Beaver Builder modules, superseded cache plugins, and Roots stack status. |
| `tools/upgrade/migrate-content-to-builder.php` | Converts **Beaver Builder** (`_fl_builder_data` + global templates), **UABB**, **PowerPack**, **Elementor** (`_elementor_data`), **WPBakery** (`[vc_*]`), **Divi** (`[et_pb_*]`), **Gutenberg**, and **Classic HTML** into `_agy_builder_layout` JSON without overwriting `post_content`. Supports `--self-test`, `--dry-run`, and `--apply`. |
| `tools/upgrade/qa-verify-site.php` | Live HTTP QA verification suite checking AGY health, Roots stack telemetry, `/.env` non-exposure, OpenAPI 3.1, `/llms.txt`, `Accept: text/markdown`, JSON-LD `@graph`, zero PHP errors, zero legacy shortcode leakage, AGY Builder REST API, contact form validation, and optional `--legacy-slugs` URL parity. |

---

## 5. REST API & GEO Endpoints

### AGY Core (`/wp-json/agy/v1/`)
- `GET /wp-json/agy/v1/health` — Runtime telemetry, PHP 8.3+ status, `SandboxGuard` mode, active modules, and Roots (`bedrock`, `sage`, `trellis`) status.
- `GET /wp-json/agy/v1/openapi.json` — Auto-generated OpenAPI 3.1.0 specification from registered `ContentSchema`s.
- `POST /wp-json/agy/v1/mcp` — Capability-checked Model Context Protocol (MCP) JSON-RPC 2.0 endpoint (`tools/list`, `tools/call`).
- `POST /wp-json/agy/v1/cache/purge` — Tag-based surrogate cache invalidation (`manage_options`).

### AGY Builder (`/wp-json/agy-builder/v1/`)
- `GET` / `POST /wp-json/agy-builder/v1/layout/{id}` — Load or save `_agy_builder_layout` JSON.
- `GET` / `POST /wp-json/agy-builder/v1/globals` — Read or update Global Design System tokens.
- `GET` / `POST /wp-json/agy-builder/v1/templates` — Built-in and user-saved section/page templates.
- `POST` / `GET /wp-json/agy-builder/v1/form-submit` — Interactive contact form submission (with email validation & honeypot) and admin submission listing.

### GEO & AI Web
- `GET /llms.txt` — Live Markdown site directory (`X-Agy-Geo: llms-txt`) with shortcode stripping and `_agy_builder_layout` summary fallback.
- `GET /<any-page>` with `Accept: text/markdown` — Clean Markdown response with YAML frontmatter (`X-Agy-Geo: markdown`).
- Public `<head>` emits structured `<script type="application/ld+json">` `@graph`.

---

## 6. Quick Start

### Local Development (Docker PHP 8.4 + MariaDB)
```bash
cp .env.example .env
cp wp-config-bedrock.php wp-config.php
docker compose up -d --build
# Site available at http://localhost:8088
```

### Production-Parity LEMP Stack (Nginx + PHP 8.4-FPM + MariaDB + Redis)
```bash
cp .env.example .env   # set WP_ENV=production, DB credentials, WP_HOME, and salts
docker compose -f docker-compose.production.yml up -d --build
```

### Sage Theme Frontend Build (Optional)
```bash
cd wp-content/themes/agy-builder
npm ci
npm run dev     # Vite HMR dev server
npm run build   # Production hashed assets -> public/build/manifest.json
```

### Pull WordPress 7.1.5 AGY into a Bedrock Site via Composer
Use [ops/bedrock/composer.json](ops/bedrock/composer.json) in your Bedrock project and run:
```bash
composer install
```
Composer will pull `okimangelo/wordpress-agy-updated` directly from GitHub into `web/wp/` via `roots/wordpress-core-installer`.

---

## 7. Running the Test Suites

Requires **PHP 8.3+** (tested on PHP 8.4, zero external dependencies):

```bash
# Core Upgrades 1-8 + Roots Bedrock & Sage unit tests (20 tests)
php tests/agy/run-tests.php

# Legacy Page Builder Migrator self-test (Beaver Builder, UABB, PowerPack, Elementor, WPBakery, Gutenberg)
php tools/upgrade/migrate-content-to-builder.php --self-test

# Audit a WordPress installation
php tools/upgrade/audit-legacy-site.php --path="."

# Run live QA verification against a running site
php tools/upgrade/qa-verify-site.php --url="http://localhost:8088"
```

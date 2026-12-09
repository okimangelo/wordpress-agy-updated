# WordPress AGY Updated (WordPress 7.1.5 + 8 Major Core Upgrades)

This repository is a custom modernized distribution of **WordPress 7.1.5** (*"Mary Lou"*) implementing all **8 architectural upgrades** from the WordPress.org CMS Modernization Plan under `wp-includes/agy/` (`WordPress\Agy\*`).

## Implemented Major Upgrades

| # | Upgrade | Namespace / Entrypoint | Key Capabilities |
|---|---|---|---|
| **1** | **Signed Packages, Permission Manifests & Plugin Sandboxing** | `WordPress\Agy\Security\*` | Ed25519 (`ext-sodium`) / HMAC-SHA256 package signing, trust store, `plugin.json` capability manifests + version diffs, runtime `SandboxGuard` (`audit` / `enforce`) |
| **2** | **Structured Content & Custom Tables Engine** | `WordPress\Agy\Data\*` | Typed `ContentSchema`, dual MySQL/SQLite `SqlSchemaCompiler`, checksummed `MigrationRunner`, parameterized `QueryBuilder`, `OptionsBudgetMonitor` |
| **3** | **Core Runtime Modernization (PHP 8.3+ Floor & DI)** | `WordPress\Agy\Container\*`, `Hooks\*`, `Runtime\*` | Strict-typed PSR-4 autoloader, auto-wiring `ServiceContainer` (`wp_agy()`), `TypedHookRegistry`, PHP 8.3+ `RuntimeRequirements` telemetry |
| **4** | **Atomic Updates, Rollbacks & Dependency Resolver** | `WordPress\Agy\Updates\*` | Shadow-directory `AtomicUpdater` with pre/post PHP syntax verification & automatic rollback, SemVer `DependencyResolver` (`^`, `~`, `>=`, conflict reporting) |
| **5** | **Built-in Edge-Aware Caching & Asset Pipeline** | `WordPress\Agy\Cache\*` | `SurrogateCacheEngine` emitting `Cache-Tag` / `Surrogate-Key` headers with automatic `save_post` / `edited_term` invalidation, `AssetOrchestrator` (`importmap` + 14 KB Critical CSS budget) |
| **6** | **Native Phase 4 Multilingual & Locale Graph** | `WordPress\Agy\Multilingual\*` | Canonical `TranslationGraph` (`wp_agy_translations` schema) with source-hash stale translation detection, `LocaleRouter` (URL prefix parsing, fallback chains, `hreflang` + `x-default`) |
| **7** | **Server-Aware Real-Time Collaboration & Editorial Workflows** | `WordPress\Agy\Collaboration\*` | Role-guarded `EditorialStateMachine` + atomic **Scheduled Content Bundles**, `SyncDocumentBroker` with monotonic revisions, presence leases, and block-level suggestions ("Track Changes") |
| **8** | **Agent-Native Web, Modern Auth & MCP/GEO Bridge** | `WordPress\Agy\AgentWeb\*` | `ModernAuthManager` (Passkeys/WebAuthn challenge lifecycle, RFC 6238 TOTP 2FA, OAuth 2.1 PKCE `S256`), `OpenApiGenerator` (OpenAPI 3.1.0), `McpAbilitiesBridge` (JSON-RPC 2.0 MCP server), `GeoContentNegotiator` (Markdown, JSON-LD `@graph`, `/llms.txt`) |

## Core Integration

- `wp-settings.php` loads `wp-includes/agy/bootstrap.php`, exposing the global `wp_agy()` service container.
- REST API routes are registered under `/wp-json/agy/v1/`:
  - `GET /wp-json/agy/v1/health` — Runtime telemetry, PHP 8.3+ check, sandbox mode, and active modules.
  - `GET /wp-json/agy/v1/openapi.json` — Auto-generated OpenAPI 3.1.0 spec from registered `ContentSchema`s.
  - `POST /wp-json/agy/v1/mcp` — Capability-checked Model Context Protocol (MCP) JSON-RPC 2.0 endpoint.
  - `POST /wp-json/agy/v1/cache/purge` — Tag-based surrogate cache invalidation (`manage_options`).

## Roots.io Stack Integration (Bedrock + Sage + Trellis)

This repository incorporates the [Roots.io](https://roots.io/) modern WordPress stack in **non-destructive dual-mode** so upstream `WordPress/WordPress` core merges remain clean:

- **Bedrock Configuration & Composer (`config/`, `.env.example`, `composer.json`, `wp-includes/agy/Roots/`)**
  - `wp-config.php` delegates to `config/application.php` and per-environment overrides in `config/environments/{development,staging,production}.php`.
  - Pure-PHP `EnvLoader` + `BedrockConfig` mirror `vlucas/phpdotenv` and `roots/wp-config` with zero runtime dependencies out-of-the-box, and automatically delegate to Composer packages when `composer install` is run.
  - `composer.json` declares `"type": "wordpress-core"` and `"provide": { "roots/wordpress-core-implementation": "7.1.5" }` so any Bedrock site can pull WordPress 7.1.5 AGY directly from `https://github.com/okimangelo/wordpress-agy-updated` via Composer VCS (`roots/wordpress-core-installer` -> `web/wp`). See the ready-to-use Bedrock site manifest at `ops/bedrock/composer.json`.
  - `web/index.php` and `web/wp-config.php` provide a Bedrock-compatible `web/` document-root shim.
  - `GET /wp-json/agy/v1/health` exposes live `roots` stack telemetry.
- **Sage Frontend Workflow (`wp-content/themes/agy-builder/`)**
  - Modern **Vite 6 + Tailwind CSS v4** toolchain (`package.json`, `vite.config.js`, `resources/css/`, `resources/js/`).
  - `inc/SageBridge.php` automatically switches between Vite HMR (`npm run dev`), hashed production bundles (`npm run build` -> `public/build/manifest.json`), and zero-build static fallback.
  - Lightweight Blade template compiler (`resources/views/*.blade.php`) with `app/View/Composers/AppComposer.php`.
- **Trellis-Style Hardened Operations (`ops/trellis/`, `docker-compose.production.yml`)**
  - Hardened Nginx vhost (`ops/trellis/nginx/wordpress-agy.conf`) blocking `.env`, `config/`, `vendor/`, `xmlrpc.php`, and PHP execution in `uploads/`, plus immutable caching for Sage Vite bundles.
  - Production PHP 8.4-FPM + OPcache JIT image (`ops/trellis/Dockerfile.fpm`) with bundled Composer 2 and Redis service.
  - Zero-downtime atomic symlink release deployer (`ops/trellis/deploy.sh`).

## Running the Test Suite

Requires **PHP 8.3+** (zero external dependencies):

```bash
php tests/agy/run-tests.php
```

<?php

declare(strict_types=1);

/**
 * Roots Bedrock-style base configuration for WordPress AGY (Dual-Mode).
 *
 * Works seamlessly with:
 *   1. Root-level WordPress core (preserves upstream WordPress/WordPress git merges)
 *   2. Bedrock web/ entrypoint (web/wp-config.php -> ../config/application.php)
 *   3. Composer packages (roots/wp-config, vlucas/phpdotenv) OR zero-dependency AGY fallback.
 */

$root_dir = dirname(__DIR__);

// Load Composer autoloader when installed; fall back to AGY's zero-dependency Roots classes.
if (is_file($root_dir . '/vendor/autoload.php')) {
    require_once $root_dir . '/vendor/autoload.php';
}
require_once $root_dir . '/wp-includes/agy/Roots/EnvLoader.php';
require_once $root_dir . '/wp-includes/agy/Roots/BedrockConfig.php';

use WordPress\Agy\Roots\BedrockConfig as Config;
use WordPress\Agy\Roots\EnvLoader;

// Load .env and .env.local from project root (Docker/CI environment variables take precedence).
EnvLoader::load($root_dir, ['.env', '.env.local']);

$env = static fn (string $key, mixed $default = null): mixed => EnvLoader::get($key, $default);

/**
 * Environment type: development | staging | production
 */
$wpEnv = (string) ($env('WP_ENV') ?: 'development');
if (!defined('WP_ENV')) {
    define('WP_ENV', $wpEnv);
}
Config::define('WP_ENVIRONMENT_TYPE', $wpEnv);

/**
 * URLs (optional in local Docker; recommended in staging/production via .env)
 */
$wpHome    = $env('WP_HOME');
$wpSiteUrl = $env('WP_SITEURL');
if (is_string($wpHome) && $wpHome !== '') {
    Config::define('WP_HOME', rtrim($wpHome, '/'));
}
if (is_string($wpSiteUrl) && $wpSiteUrl !== '') {
    Config::define('WP_SITEURL', rtrim($wpSiteUrl, '/'));
}

/**
 * Database settings (supports both Bedrock DB_* and Docker WORDPRESS_DB_* env vars)
 */
$dbName     = (string) ($env('DB_NAME') ?: $env('WORDPRESS_DB_NAME', 'wordpress_agy'));
$dbUser     = (string) ($env('DB_USER') ?: $env('WORDPRESS_DB_USER', 'wp_agy'));
$dbPassword = (string) ($env('DB_PASSWORD') ?: $env('WORDPRESS_DB_PASSWORD', 'wp_agy_local_password'));
$dbHost     = (string) ($env('DB_HOST') ?: $env('WORDPRESS_DB_HOST', 'db:3306'));

Config::define('DB_NAME', $dbName);
Config::define('DB_USER', $dbUser);
Config::define('DB_PASSWORD', $dbPassword);
Config::define('DB_HOST', $dbHost);
Config::define('DB_CHARSET', (string) $env('DB_CHARSET', 'utf8mb4'));
Config::define('DB_COLLATE', (string) $env('DB_COLLATE', ''));

$table_prefix = (string) $env('DB_PREFIX', 'wp_');

/**
 * Authentication Unique Keys and Salts (override via .env in staging/production)
 */
Config::define('AUTH_KEY',         (string) $env('AUTH_KEY',         'agy-local-auth-key-2026-change-in-production'));
Config::define('SECURE_AUTH_KEY',  (string) $env('SECURE_AUTH_KEY',  'agy-local-secure-auth-key-2026-change-in-production'));
Config::define('LOGGED_IN_KEY',    (string) $env('LOGGED_IN_KEY',    'agy-local-logged-in-key-2026-change-in-production'));
Config::define('NONCE_KEY',        (string) $env('NONCE_KEY',        'agy-local-nonce-key-2026-change-in-production'));
Config::define('AUTH_SALT',        (string) $env('AUTH_SALT',        'agy-local-auth-salt-2026-change-in-production'));
Config::define('SECURE_AUTH_SALT', (string) $env('SECURE_AUTH_SALT', 'agy-local-secure-auth-salt-2026-change-in-production'));
Config::define('LOGGED_IN_SALT',   (string) $env('LOGGED_IN_SALT',   'agy-local-logged-in-salt-2026-change-in-production'));
Config::define('NONCE_SALT',       (string) $env('NONCE_SALT',       'agy-local-nonce-salt-2026-change-in-production'));

/**
 * Bedrock Hardened Security & Operations Defaults
 */
Config::define('AUTOMATIC_UPDATER_DISABLED', true);
Config::define('DISABLE_WP_CRON', (bool) $env('DISABLE_WP_CRON', false));
Config::define('DISALLOW_FILE_EDIT', true);
Config::define('DISALLOW_FILE_MODS', true);
Config::define('WP_POST_REVISIONS', (int) $env('WP_POST_REVISIONS', 10));
Config::define('CONCATENATE_SCRIPTS', false);

/**
 * WordPress AGY Core Modernization Settings
 */
Config::define('WP_AGY_SANDBOX_MODE', (string) $env('WP_AGY_SANDBOX_MODE', 'audit'));
Config::define('WP_AGY_ROOTS_BEDROCK', true);

/**
 * Debugging defaults (overridden per environment)
 */
Config::define('WP_DEBUG_DISPLAY', false);
Config::define('WP_DEBUG_LOG', false);
Config::define('SCRIPT_DEBUG', false);
ini_set('display_errors', '0');

/**
 * Reverse proxy / Trellis Nginx HTTPS termination awareness
 */
if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
    $_SERVER['HTTPS'] = 'on';
}

/**
 * Load environment-specific overrides: config/environments/{development|staging|production}.php
 */
$envConfig = __DIR__ . '/environments/' . basename($wpEnv) . '.php';
if (is_file($envConfig)) {
    require_once $envConfig;
}

Config::apply();

/**
 * Bootstrap WordPress ABSPATH (dual-mode: root or Bedrock web/wp)
 */
if (!defined('ABSPATH')) {
    if (is_dir($root_dir . '/web/wp') && is_file($root_dir . '/web/wp/wp-settings.php')) {
        define('ABSPATH', $root_dir . '/web/wp/');
    } else {
        define('ABSPATH', $root_dir . '/');
    }
}

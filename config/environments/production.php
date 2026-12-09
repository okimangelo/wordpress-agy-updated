<?php

declare(strict_types=1);

/**
 * Bedrock Production Environment Overrides (Hardened).
 */

use WordPress\Agy\Roots\BedrockConfig as Config;
use WordPress\Agy\Roots\EnvLoader;

Config::define('WP_DEBUG', false);
Config::define('WP_DEBUG_DISPLAY', false);
Config::define('WP_DEBUG_LOG', false);
Config::define('SCRIPT_DEBUG', false);
Config::define('DISALLOW_FILE_EDIT', true);
Config::define('DISALLOW_FILE_MODS', true);
Config::define('FORCE_SSL_ADMIN', true);
Config::define('DISABLE_WP_CRON', true);

// Enforce AGY Plugin Capability Sandbox in production by default
Config::define('WP_AGY_SANDBOX_MODE', (string) EnvLoader::get('WP_AGY_SANDBOX_MODE', 'enforce'));

<?php

declare(strict_types=1);

/**
 * Bedrock Development Environment Overrides.
 */

use WordPress\Agy\Roots\BedrockConfig as Config;
use WordPress\Agy\Roots\EnvLoader;

Config::define('SAVEQUERIES', true);
Config::define('WP_DEBUG', true);
Config::define('WP_DEBUG_DISPLAY', false);
Config::define('WP_DEBUG_LOG', true);
Config::define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
Config::define('SCRIPT_DEBUG', true);
Config::define('DISALLOW_INDEXING', true);

// Allow plugin/theme edits & installations locally during development
Config::define('DISALLOW_FILE_MODS', false);

// Keep AGY Sandbox in audit mode locally unless overridden
Config::define('WP_AGY_SANDBOX_MODE', (string) EnvLoader::get('WP_AGY_SANDBOX_MODE', 'audit'));

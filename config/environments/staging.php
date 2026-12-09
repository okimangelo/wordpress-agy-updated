<?php

declare(strict_types=1);

/**
 * Bedrock Staging Environment Overrides.
 */

use WordPress\Agy\Roots\BedrockConfig as Config;
use WordPress\Agy\Roots\EnvLoader;

Config::define('DISALLOW_INDEXING', true);
Config::define('WP_DEBUG', false);
Config::define('WP_DEBUG_DISPLAY', false);
Config::define('WP_DEBUG_LOG', true);
Config::define('DISALLOW_FILE_EDIT', true);
Config::define('DISALLOW_FILE_MODS', true);
Config::define('WP_AGY_SANDBOX_MODE', (string) EnvLoader::get('WP_AGY_SANDBOX_MODE', 'audit'));

<?php

declare(strict_types=1);

/**
 * WordPress AGY Upgrade Developer Tool — Legacy Site Auditor.
 *
 * Usage:
 *   php tools/upgrade/audit-legacy-site.php --path="/path/to/legacy-wordpress"
 */

$opts = getopt('', ['path:']);
$path = isset($opts['path']) ? rtrim((string) $opts['path'], '/\\') : '';

if ($path === '' || !is_dir($path)) {
    fwrite(STDERR, "Usage: php tools/upgrade/audit-legacy-site.php --path=\"<wordpress_root>\"\n");
    exit(2);
}

// Detect Roots Bedrock layout (web/wp + web/app) vs classic/dual-mode layout
$isBedrockLayout = is_dir($path . DIRECTORY_SEPARATOR . 'web' . DIRECTORY_SEPARATOR . 'wp')
    && is_dir($path . DIRECTORY_SEPARATOR . 'web' . DIRECTORY_SEPARATOR . 'app');

$wpCoreRoot    = $isBedrockLayout ? $path . DIRECTORY_SEPARATOR . 'web' . DIRECTORY_SEPARATOR . 'wp' : $path;
$wpContentRoot = $isBedrockLayout ? $path . DIRECTORY_SEPARATOR . 'web' . DIRECTORY_SEPARATOR . 'app' : $path . DIRECTORY_SEPARATOR . 'wp-content';

$versionFile = $wpCoreRoot . DIRECTORY_SEPARATOR . 'wp-includes' . DIRECTORY_SEPARATOR . 'version.php';
$wpVersion   = 'unknown';
$reqPhp      = 'unknown';

if (is_file($versionFile)) {
    $raw = (string) file_get_contents($versionFile);
    if (preg_match("/\\\$wp_version\s*=\s*'([^']+)'/", $raw, $m)) {
        $wpVersion = $m[1];
    }
    if (preg_match("/\\\$required_php_version\s*=\s*'([^']+)'/", $raw, $m)) {
        $reqPhp = $m[1];
    }
}

$hasAgyCore   = is_file($wpCoreRoot . DIRECTORY_SEPARATOR . 'wp-includes' . DIRECTORY_SEPARATOR . 'agy' . DIRECTORY_SEPARATOR . 'bootstrap.php');
$hasWpConfig  = is_file($path . DIRECTORY_SEPARATOR . 'wp-config.php')
    || is_file($path . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'application.php');
$hasUploads   = is_dir($wpContentRoot . DIRECTORY_SEPARATOR . 'uploads');
$pluginsDir   = $wpContentRoot . DIRECTORY_SEPARATOR . 'plugins';
$themesDir    = $wpContentRoot . DIRECTORY_SEPARATOR . 'themes';

$rootsStack = [
    'layout_mode'           => $isBedrockLayout ? 'bedrock' : (is_file($path . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'application.php') ? 'dual-mode' : 'classic'),
    'bedrock_config'        => is_file($path . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'application.php'),
    'env_example_present'   => is_file($path . DIRECTORY_SEPARATOR . '.env.example'),
    'env_file_present'      => is_file($path . DIRECTORY_SEPARATOR . '.env'),
    'composer_json'         => is_file($path . DIRECTORY_SEPARATOR . 'composer.json'),
    'sage_vite_workflow'    => is_file($themesDir . DIRECTORY_SEPARATOR . 'agy-builder' . DIRECTORY_SEPARATOR . 'vite.config.js'),
    'trellis_ops_present'   => is_file($path . DIRECTORY_SEPARATOR . 'ops' . DIRECTORY_SEPARATOR . 'trellis' . DIRECTORY_SEPARATOR . 'nginx' . DIRECTORY_SEPARATOR . 'wordpress-agy.conf'),
];

$listDirs = static function (string $dir): array {
    if (!is_dir($dir)) {
        return [];
    }
    $items = [];
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        if (is_dir($dir . DIRECTORY_SEPARATOR . $entry)) {
            $items[] = $entry;
        }
    }
    sort($items);
    return $items;
};

$plugins = $listDirs($pluginsDir);
$themes  = $listDirs($themesDir);

$legacyBuilderSlugs = [
    'elementor'                               => 'Elementor',
    'elementor-pro'                           => 'Elementor Pro',
    'js_composer'                             => 'WPBakery Page Builder',
    'divi-builder'                            => 'Divi Builder',
    'bb-plugin'                               => 'Beaver Builder (Pro/Agency)',
    'beaver-builder-lite-version'             => 'Beaver Builder Lite',
    'bb-theme-builder'                        => 'Beaver Themer',
    'bb-ultimate-addon'                       => 'UABB (Ultimate Addons for Beaver Builder)',
    'ultimate-addons-for-beaver-builder-lite' => 'UABB Lite',
    'bbpowerpack'                             => 'PowerPack for Beaver Builder',
    'powerpack-addon-for-beaver-builder'      => 'PowerPack for Beaver Builder',
    'powerpack-lite-for-beaver-builder'       => 'PowerPack Lite for Beaver Builder',
    'oxygen'                                  => 'Oxygen Builder',
];

$supersededCacheSlugs = [
    'wp-rocket',
    'w3-total-cache',
    'wp-super-cache',
    'litespeed-cache',
    'wp-fastest-cache',
];

$detectedBuilders = [];
foreach ($legacyBuilderSlugs as $slug => $label) {
    if (in_array($slug, $plugins, true)) {
        $detectedBuilders[] = ['slug' => $slug, 'name' => $label];
    }
}
if (in_array('Divi', $themes, true) || in_array('divi', $themes, true)) {
    $detectedBuilders[] = ['slug' => 'Divi', 'name' => 'Divi Theme Builder'];
}
if (in_array('bb-theme', $themes, true) || in_array('bb-theme-child', $themes, true)) {
    $detectedBuilders[] = ['slug' => 'bb-theme', 'name' => 'Beaver Builder Theme'];
}

// Detect custom Beaver Builder modules inside active/installed themes
$customBbModules = [];
foreach ($themes as $themeSlug) {
    foreach (['inc/beaver-modules', 'fl-builder/modules'] as $sub) {
        $modPath = $themesDir . DIRECTORY_SEPARATOR . $themeSlug . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sub);
        if (is_dir($modPath)) {
            foreach ($listDirs($modPath) as $modDir) {
                $customBbModules[] = "{$themeSlug}/{$sub}/{$modDir}";
            }
        }
    }
}

$supersededPlugins = array_values(array_intersect($plugins, $supersededCacheSlugs));

// Scan wp-content/plugins and wp-content/themes for PHP 8.3/8.4 compatibility hazards.
$hazardPatterns = [
    'create_function' => '/\bcreate_function\s*\(/',
    'mysql_ext'       => '/\bmysql_(connect|query|select_db|fetch_array)\s*\(/',
    'mcrypt_ext'      => '/\bmcrypt_[a-z_]+\s*\(/',
    'each_func'       => '/(?<!->|::)\beach\s*\(/',
];

$phpHazards = [];
foreach ([$pluginsDir, $themesDir] as $scanRoot) {
    if (!is_dir($scanRoot)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scanRoot, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    /** @var SplFileInfo $file */
    foreach ($it as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($path) + 1));
        if (str_starts_with($rel, 'wp-content/themes/agy-builder/')) {
            continue;
        }
        $content = (string) @file_get_contents($file->getPathname());
        foreach ($hazardPatterns as $hazardName => $regex) {
            if (preg_match($regex, $content)) {
                $phpHazards[] = ['file' => $rel, 'hazard' => $hazardName];
            }
        }
        if (count($phpHazards) >= 50) {
            break 2;
        }
    }
}

$report = [
    'audited_path'             => realpath($path) ?: $path,
    'audited_at'               => gmdate('c'),
    'wordpress_version'        => $wpVersion,
    'required_php_version'     => $reqPhp,
    'already_has_agy_core'     => $hasAgyCore,
    'has_agy_builder_theme'    => in_array('agy-builder', $themes, true),
    'has_wp_config'            => $hasWpConfig,
    'has_uploads_dir'          => $hasUploads,
    'plugins_count'            => count($plugins),
    'plugins'                  => $plugins,
    'themes'                   => $themes,
    'detected_legacy_builders' => $detectedBuilders,
    'custom_beaver_modules'    => $customBbModules,
    'superseded_cache_plugins' => $supersededPlugins,
    'php84_hazards_count'      => count($phpHazards),
    'php84_hazards'            => $phpHazards,
    'roots_stack'              => $rootsStack,
    'recommended_next_steps'   => array_values(array_filter([
        !$hasAgyCore ? 'Overlay WordPress 7.1.5 AGY core (wp-admin, wp-includes, wp-includes/agy, wp-settings.php).' : null,
        !$rootsStack['bedrock_config'] ? 'Adopt Roots Bedrock config (config/application.php, config/environments/*.php, .env, composer.json).' : null,
        !in_array('agy-builder', $themes, true) ? 'Install and activate wp-content/themes/agy-builder (with Sage Vite + Tailwind workflow).' : null,
        !$rootsStack['trellis_ops_present'] ? 'Provision Trellis-style hardened Nginx/PHP-FPM ops (ops/trellis/ + docker-compose.production.yml).' : null,
        $detectedBuilders !== [] ? 'Run migrate-content-to-builder.php to convert legacy builder layouts into _agy_builder_layout JSON.' : 'Run migrate-content-to-builder.php to convert classic/Gutenberg pages into _agy_builder_layout JSON.',
        $supersededPlugins !== [] ? 'Deactivate redundant caching plugins superseded by AGY SurrogateCacheEngine.' : null,
        $phpHazards !== [] ? 'Remediate or replace plugins/themes flagged with PHP 8.4 compatibility hazards.' : null,
    ])),
];

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

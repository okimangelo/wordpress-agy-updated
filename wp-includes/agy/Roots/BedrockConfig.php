<?php

declare(strict_types=1);

namespace WordPress\Agy\Roots;

/**
 * Roots Bedrock-compatible configuration registry and runtime telemetry.
 *
 * Mirrors the Roots\WPConfig\Config API (define / get / remove / apply) so
 * config/application.php and config/environments/*.php work identically with
 * or without Composer vendor packages installed.
 */
final class BedrockConfig
{
    /** @var array<string, mixed> */
    private static array $configMap = [];

    private static bool $applied = false;

    public static function define(string $key, mixed $value): void
    {
        if (class_exists(\Roots\WPConfig\Config::class)) {
            \Roots\WPConfig\Config::define($key, $value);
        }
        self::$configMap[$key] = $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, self::$configMap)) {
            return self::$configMap[$key];
        }
        if (defined($key)) {
            return constant($key);
        }
        return $default;
    }

    public static function remove(string $key): void
    {
        if (class_exists(\Roots\WPConfig\Config::class)) {
            \Roots\WPConfig\Config::remove($key);
        }
        unset(self::$configMap[$key]);
    }

    /**
     * Define all staged constants into PHP's global constant table.
     */
    public static function apply(): void
    {
        if (class_exists(\Roots\WPConfig\Config::class)) {
            \Roots\WPConfig\Config::apply();
            self::$applied = true;
            return;
        }

        foreach (self::$configMap as $key => $value) {
            if (!defined($key)) {
                define($key, $value);
            }
        }
        self::$applied = true;
    }

    public static function reset(): void
    {
        self::$configMap = [];
        self::$applied   = false;
    }

    /**
     * Return Roots stack telemetry for /wp-json/agy/v1/health and QA verification.
     *
     * @return array<string, mixed>
     */
    public function telemetry(?string $rootDir = null): array
    {
        $root = $rootDir ?? (defined('ABSPATH') ? rtrim((string) constant('ABSPATH'), '/\\') : dirname(__DIR__, 3));
        $env  = defined('WP_ENV')
            ? (string) constant('WP_ENV')
            : (string) EnvLoader::get('WP_ENV', 'development');

        $sageManifestPath = $root . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'themes'
            . DIRECTORY_SEPARATOR . 'agy-builder' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'build'
            . DIRECTORY_SEPARATOR . 'manifest.json';

        return [
            'enabled'               => true,
            'layout_mode'           => is_dir($root . DIRECTORY_SEPARATOR . 'web' . DIRECTORY_SEPARATOR . 'wp') ? 'bedrock' : 'dual-mode',
            'environment'           => $env,
            'bedrock_config_active' => self::$applied || is_file($root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'application.php'),
            'env_file_present'      => is_file($root . DIRECTORY_SEPARATOR . '.env'),
            'composer_manifest'     => is_file($root . DIRECTORY_SEPARATOR . 'composer.json'),
            'composer_vendor'       => is_file($root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php'),
            'disallow_file_mods'    => defined('DISALLOW_FILE_MODS') ? (bool) constant('DISALLOW_FILE_MODS') : false,
            'disallow_file_edit'    => defined('DISALLOW_FILE_EDIT') ? (bool) constant('DISALLOW_FILE_EDIT') : false,
            'sage_theme_workflow'   => is_file($root . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'themes' . DIRECTORY_SEPARATOR . 'agy-builder' . DIRECTORY_SEPARATOR . 'vite.config.js'),
            'sage_vite_manifest'    => is_file($sageManifestPath),
            'trellis_ops_present'   => is_file($root . DIRECTORY_SEPARATOR . 'ops' . DIRECTORY_SEPARATOR . 'trellis' . DIRECTORY_SEPARATOR . 'nginx' . DIRECTORY_SEPARATOR . 'wordpress-agy.conf'),
        ];
    }
}

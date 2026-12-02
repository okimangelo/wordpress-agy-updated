<?php

declare(strict_types=1);

namespace WordPress\Agy\Runtime;

/**
 * Enforces the PHP 8.3+ core runtime floor and exposes runtime telemetry (Upgrade 3).
 */
final class RuntimeRequirements
{
    public const MIN_PHP_VERSION = '8.3.0';
    public const AGY_CORE_VERSION = '7.1.5-agy.1';

    public static function meetsMinimumPhp(?string $version = null): bool
    {
        return version_compare($version ?? PHP_VERSION, self::MIN_PHP_VERSION, '>=');
    }

    /**
     * @return array{
     *     agy_version: string,
     *     php_version: string,
     *     min_php_version: string,
     *     php_ok: bool,
     *     sodium_available: bool,
     *     pdo_sqlite_available: bool,
     *     opcache_enabled: bool
     * }
     */
    public static function telemetry(): array
    {
        return [
            'agy_version'          => self::AGY_CORE_VERSION,
            'php_version'          => PHP_VERSION,
            'min_php_version'      => self::MIN_PHP_VERSION,
            'php_ok'               => self::meetsMinimumPhp(),
            'sodium_available'     => extension_loaded('sodium') && function_exists('sodium_crypto_sign_detached'),
            'pdo_sqlite_available' => extension_loaded('pdo_sqlite'),
            'opcache_enabled'      => function_exists('opcache_get_status') && is_array(@opcache_get_status(false)),
        ];
    }
}

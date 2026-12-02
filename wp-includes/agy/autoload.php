<?php

declare(strict_types=1);

/**
 * Zero-dependency PSR-4 autoloader for WordPress\Agy\* core upgrades.
 *
 * @package WordPress\Agy
 */

spl_autoload_register(
    static function (string $class): void {
        $prefix = 'WordPress\\Agy\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file     = __DIR__ . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
);

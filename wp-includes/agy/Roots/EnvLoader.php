<?php

declare(strict_types=1);

namespace WordPress\Agy\Roots;

/**
 * Zero-dependency Bedrock-compatible .env loader and env() helper.
 *
 * When Composer dependencies (vlucas/phpdotenv + oscarotero/env) are installed,
 * BedrockConfig automatically delegates to them; otherwise this pure-PHP loader
 * provides full .env / .env.local parsing and boolean/null coercion.
 */
final class EnvLoader
{
    /**
     * Load one or more dotenv files from $rootDir without overwriting already-set env vars.
     *
     * @param list<string> $files
     * @return list<string> Loaded file paths.
     */
    public static function load(string $rootDir, array $files = ['.env', '.env.local']): array
    {
        $rootDir = rtrim($rootDir, '/\\');
        $loaded  = [];

        // If vlucas/phpdotenv is installed via Composer, use it directly.
        if (class_exists(\Dotenv\Dotenv::class)) {
            $existing = array_values(array_filter(
                $files,
                static fn (string $f): bool => is_file($rootDir . DIRECTORY_SEPARATOR . $f)
            ));
            if ($existing !== []) {
                $dotenv = \Dotenv\Dotenv::createUnsafeImmutable($rootDir, $existing, false);
                $dotenv->safeLoad();
                foreach ($existing as $f) {
                    $loaded[] = $rootDir . DIRECTORY_SEPARATOR . $f;
                }
            }
            return $loaded;
        }

        foreach ($files as $file) {
            $path = $rootDir . DIRECTORY_SEPARATOR . $file;
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }
            self::parseFile($path);
            $loaded[] = $path;
        }

        return $loaded;
    }

    /**
     * Parse a single .env file into $_ENV, $_SERVER, and putenv() (non-destructive).
     */
    public static function parseFile(string $filePath): void
    {
        $lines = @file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return;
        }

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }
            $eqPos = strpos($line, '=');
            if ($eqPos === false || $eqPos === 0) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            $val = trim(substr($line, $eqPos + 1));

            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }

            // Do not overwrite already-defined environment variables (Docker/CI/shell wins).
            if (getenv($key) !== false || array_key_exists($key, $_ENV)) {
                continue;
            }

            $val = self::unquoteValue($val);
            $val = self::interpolate($val);

            putenv("{$key}={$val}");
            $_ENV[$key]    = $val;
            $_SERVER[$key] = $val;
        }
    }

    /**
     * Read an environment variable with Roots/Bedrock type coercion.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        if (function_exists('\Env\env')) {
            $val = \Env\env($key);
            return $val === null ? $default : $val;
        }

        $raw = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($raw === false || $raw === null) {
            return $default;
        }

        if (!is_string($raw)) {
            return $raw;
        }

        return match (strtolower($raw)) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'null', '(null)'   => null,
            'empty', '(empty)' => '',
            default            => $raw,
        };
    }

    private static function unquoteValue(string $val): string
    {
        if ($val === '') {
            return '';
        }

        $first = $val[0];
        if (($first === '"' || $first === "'") && strlen($val) >= 2 && str_ends_with($val, $first)) {
            $inner = substr($val, 1, -1);
            if ($first === '"') {
                return str_replace(['\\n', '\\r', '\\t', '\\"', '\\\\'], ["\n", "\r", "\t", '"', '\\'], $inner);
            }
            return $inner;
        }

        // Strip inline comments for unquoted values (e.g. FOO=bar # comment)
        $commentPos = strpos($val, ' #');
        if ($commentPos !== false) {
            $val = rtrim(substr($val, 0, $commentPos));
        }

        return $val;
    }

    private static function interpolate(string $val): string
    {
        if (!str_contains($val, '${')) {
            return $val;
        }

        return (string) preg_replace_callback(
            '/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/',
            static function (array $m): string {
                $v = $_ENV[$m[1]] ?? $_SERVER[$m[1]] ?? getenv($m[1]);
                return is_string($v) ? $v : '';
            },
            $val
        );
    }
}

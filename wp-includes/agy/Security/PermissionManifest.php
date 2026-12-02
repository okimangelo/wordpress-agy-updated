<?php

declare(strict_types=1);

namespace WordPress\Agy\Security;

use InvalidArgumentException;

/**
 * Declarative plugin.json Permission Manifest & Diff Calculator (Upgrade 1).
 */
final readonly class PermissionManifest
{
    public const ALLOWED_CAPABILITY_PREFIXES = [
        'db:',
        'network:outbound',
        'fs:',
        'users:',
        'options:',
        'cron:',
        'abilities:',
    ];

    /**
     * @param string              $slug
     * @param string              $version
     * @param list<string>        $capabilities
     * @param array<string,string> $dependencies
     */
    public function __construct(
        public string $slug,
        public string $version,
        public array $capabilities = [],
        public array $dependencies = [],
    ) {
    }

    /**
     * Parse and validate a plugin.json manifest string.
     */
    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new InvalidArgumentException('Manifest JSON must decode to an object.');
        }

        $slug    = trim((string) ($data['slug'] ?? ''));
        $version = trim((string) ($data['version'] ?? ''));
        if ($slug === '' || $version === '') {
            throw new InvalidArgumentException('Manifest requires non-empty "slug" and "version".');
        }

        $capabilities = [];
        foreach ($data['permissions'] ?? [] as $cap) {
            if (!is_string($cap) || !self::isValidCapability($cap)) {
                throw new InvalidArgumentException(sprintf('Invalid capability declaration: %s', (string) $cap));
            }
            $capabilities[] = $cap;
        }

        $dependencies = [];
        foreach ($data['dependencies'] ?? [] as $pkg => $constraint) {
            if (is_string($pkg) && is_string($constraint)) {
                $dependencies[$pkg] = $constraint;
            }
        }

        return new self(
            slug: $slug,
            version: $version,
            capabilities: array_values(array_unique($capabilities)),
            dependencies: $dependencies,
        );
    }

    public static function isValidCapability(string $cap): bool
    {
        foreach (self::ALLOWED_CAPABILITY_PREFIXES as $prefix) {
            if (str_starts_with($cap, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check whether this manifest grants a specific capability or scoped host.
     */
    public function grants(string $capability): bool
    {
        if (in_array($capability, $this->capabilities, true)) {
            return true;
        }

        // Check wildcard outbound host matching: network:outbound[*.stripe.com]
        if (str_starts_with($capability, 'network:outbound[') && str_ends_with($capability, ']')) {
            $host = substr($capability, strlen('network:outbound['), -1);
            foreach ($this->capabilities as $declared) {
                if ($declared === 'network:outbound[*]') {
                    return true;
                }
                if (str_starts_with($declared, 'network:outbound[') && str_ends_with($declared, ']')) {
                    $pattern = substr($declared, strlen('network:outbound['), -1);
                    if (self::hostMatches($pattern, $host)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Compute added and removed permissions between this manifest and a newer version.
     *
     * @return array{added: list<string>, removed: list<string>, unchanged: list<string>}
     */
    public function diff(self $newer): array
    {
        return [
            'added'     => array_values(array_diff($newer->capabilities, $this->capabilities)),
            'removed'   => array_values(array_diff($this->capabilities, $newer->capabilities)),
            'unchanged' => array_values(array_intersect($this->capabilities, $newer->capabilities)),
        ];
    }

    private static function hostMatches(string $pattern, string $host): bool
    {
        $pattern = strtolower($pattern);
        $host    = strtolower($host);
        if ($pattern === $host) {
            return true;
        }
        if (str_starts_with($pattern, '*.')) {
            $suffix = substr($pattern, 1);
            return str_ends_with($host, $suffix) && strlen($host) > strlen($suffix);
        }
        return false;
    }
}

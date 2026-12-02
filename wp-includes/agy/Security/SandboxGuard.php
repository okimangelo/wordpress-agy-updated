<?php

declare(strict_types=1);

namespace WordPress\Agy\Security;

use RuntimeException;

/**
 * Runtime Capability Sandbox & Audit Logger for plugins (Upgrade 1).
 */
final class SandboxGuard
{
    public const MODE_AUDIT   = 'audit';
    public const MODE_ENFORCE = 'enforce';

    /** @var array<string, PermissionManifest> */
    private array $manifests = [];

    /** @var list<array{timestamp: string, plugin: string, capability: string, allowed: bool, mode: string}> */
    private array $auditLog = [];

    public function __construct(
        private string $mode = self::MODE_AUDIT,
    ) {
    }

    public function setMode(string $mode): void
    {
        if ($mode !== self::MODE_AUDIT && $mode !== self::MODE_ENFORCE) {
            throw new RuntimeException(sprintf('Invalid sandbox mode: %s', $mode));
        }
        $this->mode = $mode;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function registerManifest(PermissionManifest $manifest): void
    {
        $this->manifests[$manifest->slug] = $manifest;
    }

    /**
     * Evaluate whether a plugin may exercise a capability.
     * In MODE_ENFORCE, throws RuntimeException on violation; in MODE_AUDIT, logs and returns false.
     */
    public function check(string $pluginSlug, string $capability): bool
    {
        $manifest = $this->manifests[$pluginSlug] ?? null;
        $allowed  = $manifest !== null && $manifest->grants($capability);

        $this->auditLog[] = [
            'timestamp'  => gmdate('c'),
            'plugin'     => $pluginSlug,
            'capability' => $capability,
            'allowed'    => $allowed,
            'mode'       => $this->mode,
        ];

        if (!$allowed && $this->mode === self::MODE_ENFORCE) {
            throw new RuntimeException(
                sprintf('Sandbox violation: plugin "%s" is not permitted to use "%s".', $pluginSlug, $capability)
            );
        }

        return $allowed;
    }

    /**
     * Check an outbound HTTP URL for a given plugin.
     */
    public function checkOutboundUrl(string $pluginSlug, string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return $this->check($pluginSlug, 'network:outbound[invalid]');
        }
        return $this->check($pluginSlug, sprintf('network:outbound[%s]', $host));
    }

    /**
     * @return list<array{timestamp: string, plugin: string, capability: string, allowed: bool, mode: string}>
     */
    public function getAuditLog(): array
    {
        return $this->auditLog;
    }

    /**
     * @return list<string>
     */
    public function getUnregisteredPlugins(array $activePluginSlugs): array
    {
        return array_values(array_filter(
            $activePluginSlugs,
            fn (string $slug): bool => !isset($this->manifests[$slug])
        ));
    }
}

<?php

declare(strict_types=1);

namespace WordPress\Agy;

use WordPress\Agy\Cache\SurrogateCacheEngine;
use WordPress\Agy\Container\ServiceContainer;
use WordPress\Agy\Data\OptionsBudgetMonitor;
use WordPress\Agy\Runtime\RuntimeRequirements;
use WordPress\Agy\Security\SandboxGuard;

/**
 * WordPress Admin Control Center for AGY Core Modernization Upgrades (Phase 3).
 */
final class AdminDashboard
{
    public const MENU_SLUG = 'agy-core-dashboard';

    public function __construct(
        private readonly ServiceContainer $container,
    ) {
    }

    public function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }

        \add_action('admin_menu', function (): void {
            if (!function_exists('add_menu_page')) {
                return;
            }
            \add_menu_page(
                'AGY Core Control Center',
                'AGY Core',
                'manage_options',
                self::MENU_SLUG,
                [$this, 'renderPage'],
                'dashicons-superhero-alt',
                3
            );
        });

        \add_action('admin_post_agy_core_action', [$this, 'handleAction']);
    }

    public function handleAction(): void
    {
        if (!function_exists('current_user_can') || !\current_user_can('manage_options')) {
            \wp_die('Unauthorized', 403);
        }

        \check_admin_referer('agy_core_admin_action');

        $action = sanitize_text_field((string) ($_POST['agy_action'] ?? ''));
        $notice = 'done';

        if ($action === 'set_sandbox_mode') {
            $mode = (string) ($_POST['sandbox_mode'] ?? SandboxGuard::MODE_AUDIT);
            if ($mode === SandboxGuard::MODE_AUDIT || $mode === SandboxGuard::MODE_ENFORCE) {
                \update_option('agy_sandbox_mode', $mode, true);
                /** @var SandboxGuard $guard */
                $guard = $this->container->get(SandboxGuard::class);
                $guard->setMode($mode);
                $notice = 'sandbox_updated';
            }
        } elseif ($action === 'purge_cache') {
            /** @var SurrogateCacheEngine $cache */
            $cache = $this->container->get(SurrogateCacheEngine::class);
            $tag   = sanitize_text_field((string) ($_POST['cache_tag'] ?? 'archive:posts'));
            $cache->purgeByTags([$tag !== '' ? $tag : 'archive:posts']);
            $notice = 'cache_purged';
        }

        \wp_safe_redirect(\admin_url('admin.php?page=' . self::MENU_SLUG . '&agy_notice=' . $notice));
        exit;
    }

    /**
     * Audit live wp_options autoload size against OptionsBudgetMonitor.
     *
     * @return array<string, mixed>
     */
    public function auditLiveOptionsBudget(): array
    {
        /** @var OptionsBudgetMonitor $monitor */
        $monitor = $this->container->get(OptionsBudgetMonitor::class);
        $map     = [];

        global $wpdb;
        if (isset($wpdb) && is_object($wpdb) && method_exists($wpdb, 'get_results')) {
            $rows = $wpdb->get_results(
                "SELECT option_name, option_value FROM {$wpdb->options} WHERE autoload IN ('yes', 'on', 'auto-on', 'auto')",
                ARRAY_A
            );
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $map[(string) $row['option_name']] = (string) $row['option_value'];
                }
            }
        }

        return $monitor->audit($map);
    }

    public function renderPage(): void
    {
        $telemetry = RuntimeRequirements::telemetry();
        $budget    = $this->auditLiveOptionsBudget();
        $sandbox   = (string) \get_option('agy_sandbox_mode', SandboxGuard::MODE_AUDIT);
        $notice    = sanitize_text_field((string) ($_GET['agy_notice'] ?? ''));

        $healthUrl  = \esc_url(\rest_url('agy/v1/health'));
        $openApiUrl = \esc_url(\rest_url('agy/v1/openapi.json'));
        $llmsUrl    = \esc_url(\home_url('/llms.txt'));
        $builderUrl = \esc_url(\add_query_arg('agy_builder', '1', \home_url('/')));
        $actionUrl  = \esc_url(\admin_url('admin-post.php'));

        echo '<div class="wrap">';
        echo '<h1>✦ WordPress AGY Core Control Center</h1>';
        echo '<p>Unified management for all 8 AGY Core Modernization subsystems running on WordPress 7.1.5.</p>';

        if ($notice !== '') {
            echo '<div class="notice notice-success is-dismissible"><p>Action completed: <strong>' . \esc_html($notice) . '</strong></p></div>';
        }

        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-top:16px;">';

        // Card 1: Runtime Telemetry
        echo '<div class="card" style="max-width:none;margin:0;padding:18px;">';
        echo '<h2>1. Core Runtime &amp; Extensions</h2>';
        echo '<ul>';
        echo '<li><strong>AGY Version:</strong> ' . \esc_html($telemetry['agy_version']) . '</li>';
        echo '<li><strong>PHP Runtime:</strong> ' . \esc_html($telemetry['php_version']) . ' (' . ($telemetry['php_ok'] ? '✅ OK ≥ 8.3' : '⚠️ Upgrade needed') . ')</li>';
        echo '<li><strong>Ed25519 (ext-sodium):</strong> ' . ($telemetry['sodium_available'] ? '✅ Active' : '⚠️ Fallback HMAC') . '</li>';
        echo '<li><strong>SQLite Driver (pdo_sqlite):</strong> ' . ($telemetry['pdo_sqlite_available'] ? '✅ Available' : '❌ Missing') . '</li>';
        echo '<li><strong>OPcache:</strong> ' . ($telemetry['opcache_enabled'] ? '✅ Enabled' : '⚠️ Disabled') . '</li>';
        echo '</ul></div>';

        // Card 2: Security Sandbox
        echo '<div class="card" style="max-width:none;margin:0;padding:18px;">';
        echo '<h2>2. Plugin Capability Sandbox</h2>';
        echo '<p>Current mode: <strong>' . \esc_html(strtoupper($sandbox)) . '</strong></p>';
        echo '<form method="post" action="' . $actionUrl . '">';
        \wp_nonce_field('agy_core_admin_action');
        echo '<input type="hidden" name="action" value="agy_core_action" />';
        echo '<input type="hidden" name="agy_action" value="set_sandbox_mode" />';
        echo '<select name="sandbox_mode">';
        echo '<option value="audit"' . \selected($sandbox, 'audit', false) . '>Audit (Log Violations)</option>';
        echo '<option value="enforce"' . \selected($sandbox, 'enforce', false) . '>Enforce (Block Undeclared Access)</option>';
        echo '</select> ';
        echo '<button class="button button-primary" type="submit">Update Mode</button>';
        echo '</form></div>';

        // Card 3: wp_options Autoload Budget
        $kbTotal  = round(((int) $budget['total_bytes']) / 1024, 1);
        $kbBudget = round(((int) $budget['budget_bytes']) / 1024, 1);
        echo '<div class="card" style="max-width:none;margin:0;padding:18px;">';
        echo '<h2>3. wp_options Autoload Budget</h2>';
        echo '<p><strong>' . \esc_html((string) $kbTotal) . ' KB</strong> / ' . \esc_html((string) $kbBudget) . ' KB (' . \esc_html((string) $budget['utilization_pct']) . '% — ' . ($budget['within_budget'] ? '✅ Healthy' : '⚠️ Over Budget') . ')</p>';
        if (!empty($budget['oversized_keys'])) {
            echo '<p><strong>Oversized Keys:</strong></p><ul>';
            foreach (array_slice((array) $budget['oversized_keys'], 0, 5) as $k) {
                echo '<li><code>' . \esc_html((string) $k['name']) . '</code> (' . \esc_html((string) round(((int) $k['bytes']) / 1024, 1)) . ' KB)</li>';
            }
            echo '</ul>';
        } else {
            echo '<p>No oversized autoloaded options detected.</p>';
        }
        echo '</div>';

        // Card 4: Edge Cache & Agent Web Endpoints
        echo '<div class="card" style="max-width:none;margin:0;padding:18px;">';
        echo '<h2>4. Edge Cache, Builder &amp; Agent Web</h2>';
        echo '<form method="post" action="' . $actionUrl . '" style="margin-bottom:12px;">';
        \wp_nonce_field('agy_core_admin_action');
        echo '<input type="hidden" name="action" value="agy_core_action" />';
        echo '<input type="hidden" name="agy_action" value="purge_cache" />';
        echo '<input type="text" name="cache_tag" value="archive:posts" class="regular-text" style="width:160px;" /> ';
        echo '<button class="button" type="submit">Purge Surrogate Tag</button>';
        echo '</form>';
        echo '<p>';
        echo '<a class="button button-primary" href="' . $builderUrl . '">✦ Open Visual Builder</a> ';
        echo '<a class="button" href="' . $llmsUrl . '" target="_blank">/llms.txt</a> ';
        echo '<a class="button" href="' . $openApiUrl . '" target="_blank">OpenAPI 3.1</a> ';
        echo '<a class="button" href="' . $healthUrl . '" target="_blank">Health JSON</a>';
        echo '</p></div>';

        echo '</div></div>';
    }
}

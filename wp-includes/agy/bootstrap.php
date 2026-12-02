<?php

declare(strict_types=1);

/**
 * WordPress AGY Core Kernel Bootstrap (Upgrades 1-8).
 *
 * Loaded automatically from wp-settings.php (or directly in CLI/test runners).
 *
 * @package WordPress\Agy
 */

require_once __DIR__ . '/autoload.php';

use WordPress\Agy\AgentWeb\GeoContentNegotiator;
use WordPress\Agy\AgentWeb\McpAbilitiesBridge;
use WordPress\Agy\AgentWeb\ModernAuthManager;
use WordPress\Agy\AgentWeb\OpenApiGenerator;
use WordPress\Agy\Cache\AssetOrchestrator;
use WordPress\Agy\Cache\SurrogateCacheEngine;
use WordPress\Agy\Collaboration\EditorialStateMachine;
use WordPress\Agy\Collaboration\SyncDocumentBroker;
use WordPress\Agy\Container\ServiceContainer;
use WordPress\Agy\Data\MigrationRunner;
use WordPress\Agy\Data\OptionsBudgetMonitor;
use WordPress\Agy\Data\SqlSchemaCompiler;
use WordPress\Agy\Hooks\TypedHookRegistry;
use WordPress\Agy\Multilingual\LocaleRouter;
use WordPress\Agy\Multilingual\TranslationGraph;
use WordPress\Agy\RestApi;
use WordPress\Agy\Security\PackageSigner;
use WordPress\Agy\Security\SandboxGuard;
use WordPress\Agy\Updates\AtomicUpdater;
use WordPress\Agy\Updates\DependencyResolver;

if (!function_exists('wp_agy')) {
    /**
     * Global accessor for the WordPress AGY ServiceContainer singleton.
     */
    function wp_agy(): ServiceContainer
    {
        static $container = null;
        if ($container instanceof ServiceContainer) {
            return $container;
        }

        $container = new ServiceContainer();

        // Upgrade 3: Core Runtime & Typed Hooks
        $container->singleton(TypedHookRegistry::class, TypedHookRegistry::class);

        // Upgrade 1: Security, Signing & Sandboxing
        $container->singleton(PackageSigner::class, PackageSigner::class);
        $container->singleton(SandboxGuard::class, static fn (): SandboxGuard => new SandboxGuard(
            defined('WP_AGY_SANDBOX_MODE') ? (string) constant('WP_AGY_SANDBOX_MODE') : SandboxGuard::MODE_AUDIT
        ));

        // Upgrade 2: Structured Content & Custom Tables Engine
        $container->singleton(SqlSchemaCompiler::class, SqlSchemaCompiler::class);
        $container->singleton(MigrationRunner::class, MigrationRunner::class);
        $container->singleton(OptionsBudgetMonitor::class, OptionsBudgetMonitor::class);

        // Upgrade 4: Atomic Updates & Dependency Resolution
        $container->singleton(AtomicUpdater::class, AtomicUpdater::class);
        $container->singleton(DependencyResolver::class, DependencyResolver::class);

        // Upgrade 5: Edge-Aware Surrogate Cache & Asset Pipeline
        $container->singleton(SurrogateCacheEngine::class, static function (): SurrogateCacheEngine {
            $cacheDir = defined('WP_CONTENT_DIR')
                ? constant('WP_CONTENT_DIR') . '/cache/agy-pages'
                : null;
            return new SurrogateCacheEngine($cacheDir);
        });
        $container->singleton(AssetOrchestrator::class, AssetOrchestrator::class);

        // Upgrade 6: Phase 4 Multilingual Graph & Locale Router
        $container->singleton(TranslationGraph::class, TranslationGraph::class);
        $container->singleton(LocaleRouter::class, static fn (): LocaleRouter => new LocaleRouter('en', ['en']));

        // Upgrade 7: Server-Aware Collaboration & Editorial State Machine
        $container->singleton(EditorialStateMachine::class, EditorialStateMachine::class);
        $container->singleton(SyncDocumentBroker::class, SyncDocumentBroker::class);

        // Upgrade 8: Agent-Native Web, Modern Auth, OpenAPI & MCP Bridge
        $container->singleton(ModernAuthManager::class, ModernAuthManager::class);
        $container->singleton(OpenApiGenerator::class, OpenApiGenerator::class);
        $container->singleton(GeoContentNegotiator::class, GeoContentNegotiator::class);
        $container->singleton(McpAbilitiesBridge::class, static function (ServiceContainer $c): McpAbilitiesBridge {
            $bridge = new McpAbilitiesBridge();
            $bridge->registerAbility(
                'agy.site.health',
                'Inspect WordPress AGY runtime telemetry and module status.',
                ['type' => 'object', 'properties' => (object) []],
                'read',
                static fn (): array => (new RestApi($c))->healthPayload()
            );
            $bridge->registerAbility(
                'agy.cache.purge',
                'Purge edge/page cache entries matching one or more surrogate tags.',
                [
                    'type'       => 'object',
                    'properties' => ['tags' => ['type' => 'array', 'items' => ['type' => 'string']]],
                    'required'   => ['tags'],
                ],
                'manage_options',
                static function (array $args) use ($c): array {
                    /** @var SurrogateCacheEngine $cache */
                    $cache = $c->get(SurrogateCacheEngine::class);
                    $tags  = array_values(array_map('strval', (array) ($args['tags'] ?? [])));
                    return ['purged' => $cache->purgeByTags($tags), 'tags' => $tags];
                }
            );
            return $bridge;
        });

        $container->singleton(RestApi::class, static fn (ServiceContainer $c): RestApi => new RestApi($c));

        return $container;
    }
}

// Wire into WordPress core hooks when running inside a WordPress request.
if (function_exists('add_action')) {
    \add_action(
        'rest_api_init',
        static function (): void {
            /** @var RestApi $rest */
            $rest = wp_agy()->get(RestApi::class);
            $rest->registerRoutes();
        }
    );

    // Automatic surrogate-tag cache invalidation on post/term mutations (Upgrade 5).
    \add_action(
        'save_post',
        static function (int $postId): void {
            /** @var SurrogateCacheEngine $cache */
            $cache = wp_agy()->get(SurrogateCacheEngine::class);
            $cache->purgeByTags(["post:{$postId}", 'archive:posts']);
        }
    );

    \add_action(
        'deleted_post',
        static function (int $postId): void {
            /** @var SurrogateCacheEngine $cache */
            $cache = wp_agy()->get(SurrogateCacheEngine::class);
            $cache->purgeByTags(["post:{$postId}", 'archive:posts']);
        }
    );

    \add_action(
        'edited_term',
        static function (int $termId): void {
            /** @var SurrogateCacheEngine $cache */
            $cache = wp_agy()->get(SurrogateCacheEngine::class);
            $cache->purgeByTags(["term:{$termId}"]);
        }
    );
}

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
use WordPress\Agy\AdminDashboard;
use WordPress\Agy\RestApi;
use WordPress\Agy\Roots\BedrockConfig;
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

        $container->singleton(BedrockConfig::class, BedrockConfig::class);
        $container->singleton(RestApi::class, static fn (ServiceContainer $c): RestApi => new RestApi($c));
        $container->singleton(AdminDashboard::class, static fn (ServiceContainer $c): AdminDashboard => new AdminDashboard($c));

        return $container;
    }
}

// Wire into WordPress core hooks when running inside a WordPress request.
if (function_exists('add_action')) {
    // Roots Bedrock DISALLOW_INDEXING parity (blocks search engine indexing in non-production).
    if (defined('DISALLOW_INDEXING') && constant('DISALLOW_INDEXING') === true && function_exists('add_filter')) {
        \add_filter('pre_option_blog_public', static fn (): string => '0');
    }

    /** @var AdminDashboard $adminDashboard */
    $adminDashboard = wp_agy()->get(AdminDashboard::class);
    $adminDashboard->register();

    \add_action(
        'rest_api_init',
        static function (): void {
            /** @var RestApi $rest */
            $rest = wp_agy()->get(RestApi::class);
            $rest->registerRoutes();
        }
    );

    // Live /llms.txt & Accept: text/markdown GEO content negotiation (Upgrade 8).
    \add_action(
        'template_redirect',
        static function (): void {
            /** @var GeoContentNegotiator $geo */
            $geo = wp_agy()->get(GeoContentNegotiator::class);
            $reqPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

            if ($reqPath === '/llms.txt') {
                $entries = [];
                if (function_exists('get_posts')) {
                    $posts = \get_posts([
                        'post_type'      => ['page', 'post'],
                        'post_status'    => 'publish',
                        'posts_per_page' => 25,
                    ]);
                    foreach ($posts as $p) {
                        $rawContent = (string) ($p->post_excerpt ?: $p->post_content);
                        if (function_exists('strip_shortcodes')) {
                            $rawContent = \strip_shortcodes($rawContent);
                        }
                        // Also strip any unregistered/inactive legacy [shortcode] tags and JS fallback notices
                        $rawContent = (string) preg_replace('/\[\/?[a-zA-Z0-9_-]+(?:\s[^\]]*)?\]/', ' ', $rawContent);
                        $rawContent = (string) preg_replace('/Notice:\s*JavaScript is required for this content\.?/i', '', $rawContent);
                        $rawSummary = trim(\wp_strip_all_tags($rawContent));
                        $rawSummary = (string) preg_replace('/\s+/', ' ', $rawSummary);

                        // Fallback to clean text extracted from _agy_builder_layout if post_content was shortcode-only
                        if ($rawSummary === '' && function_exists('get_post_meta')) {
                            $layoutRaw = \get_post_meta($p->ID, '_agy_builder_layout', true);
                            $layoutArr = is_string($layoutRaw) ? json_decode($layoutRaw, true) : (is_array($layoutRaw) ? $layoutRaw : null);
                            if (is_array($layoutArr) && !empty($layoutArr['sections'])) {
                                $snippets = [];
                                foreach ((array) $layoutArr['sections'] as $sec) {
                                    foreach ((array) ($sec['columns'] ?? []) as $col) {
                                        foreach ((array) ($col['widgets'] ?? []) as $w) {
                                            $ws = (array) ($w['settings'] ?? []);
                                            foreach (['title', 'text', 'subtitle'] as $fk) {
                                                if (!empty($ws[$fk]) && is_string($ws[$fk])) {
                                                    $clean = trim((string) preg_replace('/\[\/?[a-zA-Z0-9_-]+(?:\s[^\]]*)?\]/', '', \wp_strip_all_tags($ws[$fk])));
                                                    if ($clean !== '') {
                                                        $snippets[] = $clean;
                                                    }
                                                }
                                            }
                                            if (count($snippets) >= 3) {
                                                break 3;
                                            }
                                        }
                                    }
                                }
                                $rawSummary = trim(implode(' — ', $snippets));
                            }
                        }

                        if ($rawSummary !== '' && function_exists('wp_trim_words')) {
                            $rawSummary = \wp_trim_words($rawSummary, 18);
                        }

                        $entries[] = [
                            'title'   => html_entity_decode((string) \get_the_title($p), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                            'url'     => (string) \get_permalink($p),
                            'summary' => html_entity_decode($rawSummary, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        ];
                    }
                }
                if (function_exists('status_header')) {
                    \status_header(200);
                }
                if (!headers_sent()) {
                    http_response_code(200);
                    header('Content-Type: text/plain; charset=UTF-8');
                    header('X-Agy-Geo: llms-txt');
                }
                echo $geo->renderLlmsTxt(
                    (string) \get_bloginfo('name'),
                    (string) (\get_bloginfo('description') ?: 'WordPress AGY site'),
                    $entries
                );
                exit;
            }

            $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
            if ($geo->wantsMarkdown($accept) && function_exists('is_singular') && (\is_singular() || \is_front_page())) {
                $post = \get_post();
                if ($post instanceof \WP_Post) {
                    if (!headers_sent()) {
                        header('Content-Type: text/markdown; charset=UTF-8');
                        header('Vary: Accept');
                        header('X-Agy-Geo: markdown');
                    }
                    echo $geo->renderPostAsMarkdown([
                        'title'        => (string) \get_the_title($post),
                        'url'          => (string) \get_permalink($post),
                        'published_at' => (string) \get_the_date('c', $post),
                        'author'       => (string) \get_the_author_meta('display_name', (int) $post->post_author),
                        'html'         => (string) $post->post_content,
                    ]);
                    exit;
                }
            }
        },
        1
    );

    // Emit structured JSON-LD @graph on public pages (Upgrade 8).
    \add_action(
        'wp_head',
        static function (): void {
            if (\is_admin()) {
                return;
            }
            /** @var GeoContentNegotiator $geo */
            $geo   = wp_agy()->get(GeoContentNegotiator::class);
            $post  = \get_post();
            $graph = $geo->buildJsonLdGraph([
                'title'        => $post instanceof \WP_Post ? (string) \get_the_title($post) : (string) \get_bloginfo('name'),
                'url'          => $post instanceof \WP_Post ? (string) \get_permalink($post) : (string) \home_url('/'),
                'published_at' => $post instanceof \WP_Post ? (string) \get_the_date('c', $post) : gmdate('c'),
                'author'       => $post instanceof \WP_Post ? (string) \get_the_author_meta('display_name', (int) $post->post_author) : (string) \get_bloginfo('name'),
                'site_name'    => (string) \get_bloginfo('name'),
                'site_url'     => (string) \home_url('/'),
            ]);
            echo '<script type="application/ld+json">' . \wp_json_encode($graph, JSON_UNESCAPED_SLASHES) . "</script>\n";
        },
        5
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

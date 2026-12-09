<?php

declare(strict_types=1);

namespace WordPress\Agy;

use WordPress\Agy\AgentWeb\GeoContentNegotiator;
use WordPress\Agy\AgentWeb\McpAbilitiesBridge;
use WordPress\Agy\AgentWeb\ModernAuthManager;
use WordPress\Agy\AgentWeb\OpenApiGenerator;
use WordPress\Agy\Cache\AssetOrchestrator;
use WordPress\Agy\Cache\SurrogateCacheEngine;
use WordPress\Agy\Collaboration\EditorialStateMachine;
use WordPress\Agy\Collaboration\SyncDocumentBroker;
use WordPress\Agy\Container\ServiceContainer;
use WordPress\Agy\Data\ContentSchema;
use WordPress\Agy\Data\MigrationRunner;
use WordPress\Agy\Data\OptionsBudgetMonitor;
use WordPress\Agy\Data\SqlSchemaCompiler;
use WordPress\Agy\Hooks\TypedHookRegistry;
use WordPress\Agy\Multilingual\LocaleRouter;
use WordPress\Agy\Multilingual\TranslationGraph;
use WordPress\Agy\Roots\BedrockConfig;
use WordPress\Agy\Runtime\RuntimeRequirements;
use WordPress\Agy\Security\PackageSigner;
use WordPress\Agy\Security\SandboxGuard;
use WordPress\Agy\Updates\AtomicUpdater;
use WordPress\Agy\Updates\DependencyResolver;

/**
 * Registers the WordPress AGY REST API routes under /wp-json/agy/v1/* (Upgrades 1-8).
 */
final class RestApi
{
    public const NAMESPACE = 'agy/v1';

    public function __construct(
        private readonly ServiceContainer $container,
    ) {
    }

    /**
     * Hook into rest_api_init when running inside WordPress.
     */
    public function registerRoutes(): void
    {
        if (!function_exists('register_rest_route')) {
            return;
        }

        \register_rest_route(
            self::NAMESPACE,
            '/health',
            [
                'methods'             => 'GET',
                'callback'            => fn (): array => $this->healthPayload(),
                'permission_callback' => '__return_true',
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/openapi.json',
            [
                'methods'             => 'GET',
                'callback'            => fn (): array => $this->openApiPayload(),
                'permission_callback' => '__return_true',
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/mcp',
            [
                'methods'             => 'POST',
                'callback'            => function (object $request): array {
                    /** @var McpAbilitiesBridge $bridge */
                    $bridge = $this->container->get(McpAbilitiesBridge::class);
                    $body   = method_exists($request, 'get_json_params') ? (array) $request->get_json_params() : [];
                    $caps   = $this->currentUserCapabilities();
                    return $bridge->handleJsonRpc($body, $caps);
                },
                'permission_callback' => static fn (): bool => function_exists('is_user_logged_in') ? \is_user_logged_in() : true,
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/cache/purge',
            [
                'methods'             => 'POST',
                'callback'            => function (object $request): array {
                    /** @var SurrogateCacheEngine $cache */
                    $cache = $this->container->get(SurrogateCacheEngine::class);
                    $body  = method_exists($request, 'get_json_params') ? (array) $request->get_json_params() : [];
                    $tags  = array_values(array_filter(array_map('strval', (array) ($body['tags'] ?? []))));
                    return [
                        'purged_entries' => $cache->purgeByTags($tags),
                        'tags'           => $tags,
                    ];
                },
                'permission_callback' => static fn (): bool => function_exists('current_user_can') ? \current_user_can('manage_options') : false,
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function healthPayload(): array
    {
        /** @var SandboxGuard $sandbox */
        $sandbox = $this->container->get(SandboxGuard::class);
        /** @var BedrockConfig $bedrock */
        $bedrock = $this->container->get(BedrockConfig::class);

        return [
            'status'       => RuntimeRequirements::meetsMinimumPhp() ? 'ok' : 'degraded',
            'runtime'      => RuntimeRequirements::telemetry(),
            'sandbox_mode' => $sandbox->getMode(),
            'roots'        => $bedrock->telemetry(),
            'modules'      => [
                'security_sandboxing',
                'structured_content_tables',
                'core_di_runtime',
                'atomic_updates',
                'surrogate_edge_cache',
                'multilingual_graph',
                'editorial_collaboration',
                'agent_native_web',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function openApiPayload(): array
    {
        /** @var OpenApiGenerator $generator */
        $generator = $this->container->get(OpenApiGenerator::class);
        $siteTitle = function_exists('get_bloginfo') ? (string) \get_bloginfo('name') : 'WordPress AGY';
        $siteUrl   = function_exists('home_url') ? (string) \home_url('/') : 'https://example.org/';

        /** @var list<ContentSchema> $schemas */
        $schemas = [TranslationGraph::tableSchema()];
        if (function_exists('apply_filters')) {
            $schemas = (array) \apply_filters('agy_registered_content_schemas', $schemas);
        }

        return $generator->generate($siteTitle, $siteUrl, $schemas);
    }

    /**
     * @return list<string>
     */
    private function currentUserCapabilities(): array
    {
        if (!function_exists('wp_get_current_user')) {
            return [];
        }
        $user = \wp_get_current_user();
        if (!isset($user->allcaps) || !is_array($user->allcaps)) {
            return [];
        }
        return array_keys(array_filter($user->allcaps));
    }
}

<?php

declare(strict_types=1);

namespace AgyBuilder;

use WordPress\Agy\Cache\SurrogateCacheEngine;

/**
 * REST API controller for AGY Visual Page Builder layouts, global tokens, and templates.
 */
final class RestController
{
    public const NAMESPACE   = 'agy-builder/v1';
    public const META_KEY    = '_agy_builder_layout';
    public const GLOBALS_OPT = 'agy_builder_globals';

    public static function register(): void
    {
        \register_rest_route(
            self::NAMESPACE,
            '/layout/(?P<id>\d+)',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [self::class, 'getLayout'],
                    'permission_callback' => '__return_true',
                ],
                [
                    'methods'             => 'POST',
                    'callback'            => [self::class, 'saveLayout'],
                    'permission_callback' => static fn (): bool => \current_user_can('edit_pages'),
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/globals',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [self::class, 'getGlobals'],
                    'permission_callback' => '__return_true',
                ],
                [
                    'methods'             => 'POST',
                    'callback'            => [self::class, 'saveGlobals'],
                    'permission_callback' => static fn (): bool => \current_user_can('edit_theme_options'),
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/templates',
            [
                'methods'             => 'GET',
                'callback'            => static fn (): array => Templates::all(),
                'permission_callback' => '__return_true',
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultGlobals(): array
    {
        return [
            'primaryColor'  => '#4f46e5',
            'accentColor'   => '#0ea5e9',
            'fontFamily'    => 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
            'borderRadius'  => 12,
            'containerMax'  => 1140,
            'colorScheme'   => 'light dark',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function loadGlobals(): array
    {
        $saved = \get_option(self::GLOBALS_OPT, []);
        return array_merge(self::defaultGlobals(), is_array($saved) ? $saved : []);
    }

    /**
     * @return array<string, mixed>
     */
    public static function loadLayoutForPost(int $postId): array
    {
        $raw = \get_post_meta($postId, self::META_KEY, true);
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['sections'])) {
                return $decoded;
            }
        }
        if (is_array($raw) && isset($raw['sections'])) {
            return $raw;
        }
        return Templates::saasLanding();
    }

    public static function getLayout(\WP_REST_Request $request): \WP_REST_Response
    {
        $postId = (int) $request['id'];
        return new \WP_REST_Response([
            'post_id' => $postId,
            'layout'  => self::loadLayoutForPost($postId),
            'globals' => self::loadGlobals(),
        ], 200);
    }

    public static function saveLayout(\WP_REST_Request $request): \WP_REST_Response
    {
        $postId = (int) $request['id'];
        $body   = (array) $request->get_json_params();
        $layout = is_array($body['layout'] ?? null) ? $body['layout'] : null;

        if ($layout === null || !isset($layout['sections']) || !is_array($layout['sections'])) {
            return new \WP_REST_Response(['error' => 'Invalid layout payload.'], 400);
        }

        $encoded = wp_json_encode($layout);
        \update_post_meta($postId, self::META_KEY, \wp_slash((string) $encoded));

        // Purge AGY Surrogate Cache automatically on visual publish.
        if (function_exists('wp_agy')) {
            /** @var SurrogateCacheEngine $cache */
            $cache = \wp_agy()->get(SurrogateCacheEngine::class);
            $cache->purgeByTags(["post:{$postId}", 'archive:posts']);
        }

        return new \WP_REST_Response([
            'saved'   => true,
            'post_id' => $postId,
            'html'    => Renderer::renderLayout($layout),
        ], 200);
    }

    public static function getGlobals(): \WP_REST_Response
    {
        return new \WP_REST_Response(self::loadGlobals(), 200);
    }

    public static function saveGlobals(\WP_REST_Request $request): \WP_REST_Response
    {
        $body     = (array) $request->get_json_params();
        $defaults = self::defaultGlobals();

        $clean = [
            'primaryColor' => sanitize_hex_color((string) ($body['primaryColor'] ?? $defaults['primaryColor'])) ?: $defaults['primaryColor'],
            'accentColor'  => sanitize_hex_color((string) ($body['accentColor'] ?? $defaults['accentColor'])) ?: $defaults['accentColor'],
            'fontFamily'   => sanitize_text_field((string) ($body['fontFamily'] ?? $defaults['fontFamily'])),
            'borderRadius' => max(0, min(32, (int) ($body['borderRadius'] ?? $defaults['borderRadius']))),
            'containerMax' => max(760, min(1600, (int) ($body['containerMax'] ?? $defaults['containerMax']))),
            'colorScheme'  => in_array($body['colorScheme'] ?? 'light dark', ['light dark', 'light', 'dark'], true)
                ? (string) $body['colorScheme']
                : 'light dark',
        ];

        \update_option(self::GLOBALS_OPT, $clean, true);

        return new \WP_REST_Response(['saved' => true, 'globals' => $clean], 200);
    }
}

<?php

declare(strict_types=1);

namespace AgyBuilder;

use WordPress\Agy\Cache\SurrogateCacheEngine;

/**
 * REST API controller for AGY Visual Page Builder layouts, global tokens, and templates.
 */
final class RestController
{
    public const NAMESPACE          = 'agy-builder/v1';
    public const META_KEY           = '_agy_builder_layout';
    public const GLOBALS_OPT        = 'agy_builder_globals';
    public const USER_TEMPLATES_OPT = 'agy_builder_user_templates';
    public const SUBMISSIONS_OPT    = 'agy_builder_form_submissions';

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
                [
                    'methods'             => 'GET',
                    'callback'            => [self::class, 'getTemplates'],
                    'permission_callback' => '__return_true',
                ],
                [
                    'methods'             => 'POST',
                    'callback'            => [self::class, 'saveUserTemplate'],
                    'permission_callback' => static fn (): bool => \current_user_can('edit_pages'),
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/form-submit',
            [
                [
                    'methods'             => 'POST',
                    'callback'            => [self::class, 'handleFormSubmit'],
                    'permission_callback' => '__return_true',
                ],
                [
                    'methods'             => 'GET',
                    'callback'            => static fn (): \WP_REST_Response => new \WP_REST_Response(
                        (array) \get_option(self::SUBMISSIONS_OPT, []),
                        200
                    ),
                    'permission_callback' => static fn (): bool => \current_user_can('edit_pages'),
                ],
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultGlobals(): array
    {
        return [
            'primaryColor'   => '#4f46e5',
            'accentColor'    => '#0ea5e9',
            'fontFamily'     => 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
            'borderRadius'   => 12,
            'containerMax'   => 1140,
            'colorScheme'    => 'light dark',
            'brandName'      => '',
            'headerCtaLabel' => '✦ Visual Builder',
            'footerText'     => 'Powered by WordPress 7.1.5 + AGY Builder',
            'customCss'      => '',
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
            'primaryColor'   => sanitize_hex_color((string) ($body['primaryColor'] ?? $defaults['primaryColor'])) ?: $defaults['primaryColor'],
            'accentColor'    => sanitize_hex_color((string) ($body['accentColor'] ?? $defaults['accentColor'])) ?: $defaults['accentColor'],
            'fontFamily'     => sanitize_text_field((string) ($body['fontFamily'] ?? $defaults['fontFamily'])),
            'borderRadius'   => max(0, min(32, (int) ($body['borderRadius'] ?? $defaults['borderRadius']))),
            'containerMax'   => max(760, min(1600, (int) ($body['containerMax'] ?? $defaults['containerMax']))),
            'colorScheme'    => in_array($body['colorScheme'] ?? 'light dark', ['light dark', 'light', 'dark'], true)
                ? (string) $body['colorScheme']
                : 'light dark',
            'brandName'      => sanitize_text_field((string) ($body['brandName'] ?? '')),
            'headerCtaLabel' => sanitize_text_field((string) ($body['headerCtaLabel'] ?? $defaults['headerCtaLabel'])),
            'footerText'     => sanitize_text_field((string) ($body['footerText'] ?? $defaults['footerText'])),
            'customCss'      => wp_strip_all_tags((string) ($body['customCss'] ?? '')),
        ];

        \update_option(self::GLOBALS_OPT, $clean, true);

        return new \WP_REST_Response(['saved' => true, 'globals' => $clean], 200);
    }

    public static function getTemplates(): \WP_REST_Response
    {
        $userTemplates = (array) \get_option(self::USER_TEMPLATES_OPT, []);
        return new \WP_REST_Response(array_merge(Templates::all(), array_values($userTemplates)), 200);
    }

    public static function saveUserTemplate(\WP_REST_Request $request): \WP_REST_Response
    {
        $body   = (array) $request->get_json_params();
        $name   = sanitize_text_field((string) ($body['name'] ?? ''));
        $layout = is_array($body['layout'] ?? null) ? $body['layout'] : null;

        if ($name === '' || $layout === null || !isset($layout['sections'])) {
            return new \WP_REST_Response(['error' => 'Template name and valid layout are required.'], 400);
        }

        $saved = (array) \get_option(self::USER_TEMPLATES_OPT, []);
        $id    = 'user-' . sanitize_title($name) . '-' . substr(md5((string) microtime(true)), 0, 6);
        $entry = [
            'id'          => $id,
            'name'        => $name,
            'category'    => 'My Templates',
            'description' => 'Saved custom layout (' . count((array) $layout['sections']) . ' sections).',
            'layout'      => $layout,
        ];
        $saved[$id] = $entry;
        \update_option(self::USER_TEMPLATES_OPT, $saved, false);

        return new \WP_REST_Response(['saved' => true, 'template' => $entry], 201);
    }

    public static function handleFormSubmit(\WP_REST_Request $request): \WP_REST_Response
    {
        $body = $request->get_json_params();
        if (!is_array($body) || $body === []) {
            $body = $request->get_body_params();
        }

        // Honeypot spam trap
        if (!empty($body['website_hp'])) {
            return new \WP_REST_Response(['ok' => true], 200);
        }

        $name    = sanitize_text_field((string) ($body['name'] ?? ''));
        $email   = sanitize_email((string) ($body['email'] ?? ''));
        $message = sanitize_textarea_field((string) ($body['message'] ?? ''));
        $formId  = sanitize_text_field((string) ($body['form_id'] ?? 'default'));

        if ($name === '' || !is_email($email) || $message === '') {
            return new \WP_REST_Response(['ok' => false, 'error' => 'Please provide a valid name, email, and message.'], 422);
        }

        $submissions   = (array) \get_option(self::SUBMISSIONS_OPT, []);
        $submissions[] = [
            'id'           => 'sub_' . substr(md5($email . microtime(true)), 0, 10),
            'form_id'      => $formId,
            'name'         => $name,
            'email'        => $email,
            'message'      => $message,
            'submitted_at' => gmdate('c'),
        ];
        // Keep last 200 entries to protect options budget.
        $submissions = array_slice($submissions, -200);
        \update_option(self::SUBMISSIONS_OPT, $submissions, false);

        return new \WP_REST_Response(['ok' => true, 'message' => 'Thank you! Your message has been received.'], 201);
    }
}

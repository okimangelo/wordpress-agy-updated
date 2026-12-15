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

        \register_rest_route(
            self::NAMESPACE,
            '/theme-parts',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [self::class, 'getThemeParts'],
                    'permission_callback' => static fn (): bool => \current_user_can('edit_pages'),
                ],
                [
                    'methods'             => 'POST',
                    'callback'            => [self::class, 'saveThemePart'],
                    'permission_callback' => static fn (): bool => \current_user_can('edit_theme_options'),
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/theme-parts/(?P<id>\d+)',
            [
                [
                    'methods'             => 'DELETE',
                    'callback'            => [self::class, 'deleteThemePart'],
                    'permission_callback' => static fn (): bool => \current_user_can('edit_theme_options'),
                ],
            ]
        );

        \register_rest_route(
            self::NAMESPACE,
            '/global-sections',
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [self::class, 'getGlobalSections'],
                    'permission_callback' => static fn (): bool => \current_user_can('edit_pages'),
                ],
                [
                    'methods'             => 'POST',
                    'callback'            => [self::class, 'createGlobalSection'],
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
            // General — Layout & Colors
            'primaryColor'         => '#4f46e5',
            'accentColor'          => '#0ea5e9',
            'fontFamily'           => 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
            'borderRadius'         => 12,
            'containerMax'         => 1140,
            'layoutWidth'          => 'full',
            'colorScheme'          => 'light',
            'bgColor'              => '',
            'surfaceColor'         => '',
            'linkColor'            => '',

            // General — Body Typography
            'bodyFont'             => 'Plus Jakarta Sans',
            'bodyWeight'           => '400',
            'bodySize'             => 16,
            'bodyLineHeight'       => 1.65,
            'bodyColor'            => '',

            // General — Headings Typography (H1–H6)
            'headingFont'          => 'Plus Jakarta Sans',
            'headingWeight'        => '700',
            'headingLineHeight'    => 1.2,
            'headingTransform'     => 'none',
            'headingLetterSpacing' => -0.02,
            'headingColor'         => '',
            'h1Size'               => 48,
            'h2Size'               => 36,
            'h3Size'               => 28,
            'h4Size'               => 22,
            'h5Size'               => 18,
            'h6Size'               => 15,

            // General — Buttons
            'btnBgColor'           => '',
            'btnTextColor'         => '#ffffff',
            'btnRadius'            => 10,

            // Header & Footer
            'brandName'            => '',
            'headerCtaLabel'       => '✦ Visual Builder',
            'headerBgColor'        => '',
            'headerTextColor'      => '',
            'headerSticky'         => true,
            'footerText'           => 'Powered by WordPress 7.1.5 + AGY Builder',
            'footerBgColor'        => '',
            'footerTextColor'      => '',

            // Code
            'customCss'            => '',
            'headCode'             => '',
            'footerCode'           => '',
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

        // Purge AGY Surrogate Cache automatically on visual publish (including Global Sections).
        if (class_exists(ThemeBuilder::class) && \get_post_type($postId) === ThemeBuilder::CPT) {
            ThemeBuilder::purgeThemeBuilderCache($postId);
        } elseif (function_exists('wp_agy')) {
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
        $body    = (array) $request->get_json_params();
        $current = self::loadGlobals();

        $optHex = static function (string $key) use ($body, $current): string {
            $raw = trim((string) ($body[$key] ?? $current[$key] ?? ''));
            if ($raw === '') {
                return '';
            }
            return sanitize_hex_color($raw) ?: (string) ($current[$key] ?? '');
        };

        $validTransforms = ['none', 'uppercase', 'capitalize', 'lowercase'];
        $validWeights    = ['300', '400', '500', '600', '700', '800', '900'];

        $clean = array_merge($current, [
            'primaryColor'         => sanitize_hex_color((string) ($body['primaryColor'] ?? $current['primaryColor'])) ?: $current['primaryColor'],
            'accentColor'          => sanitize_hex_color((string) ($body['accentColor'] ?? $current['accentColor'])) ?: $current['accentColor'],
            'fontFamily'           => sanitize_text_field((string) ($body['fontFamily'] ?? $current['fontFamily'])),
            'borderRadius'         => max(0, min(32, (int) ($body['borderRadius'] ?? $current['borderRadius']))),
            'containerMax'         => max(760, min(1600, (int) ($body['containerMax'] ?? $current['containerMax']))),
            'layoutWidth'          => in_array($body['layoutWidth'] ?? $current['layoutWidth'], ['full', 'boxed'], true)
                ? (string) ($body['layoutWidth'] ?? $current['layoutWidth'])
                : 'full',
            'colorScheme'          => in_array($body['colorScheme'] ?? $current['colorScheme'], ['light dark', 'light', 'dark'], true)
                ? (string) ($body['colorScheme'] ?? $current['colorScheme'])
                : 'light dark',
            'bgColor'              => $optHex('bgColor'),
            'surfaceColor'         => $optHex('surfaceColor'),
            'linkColor'            => $optHex('linkColor'),

            'bodyFont'             => sanitize_text_field((string) ($body['bodyFont'] ?? $current['bodyFont'])),
            'bodyWeight'           => in_array((string) ($body['bodyWeight'] ?? $current['bodyWeight']), $validWeights, true)
                ? (string) ($body['bodyWeight'] ?? $current['bodyWeight'])
                : '400',
            'bodySize'             => max(12, min(26, (int) ($body['bodySize'] ?? $current['bodySize']))),
            'bodyLineHeight'       => max(1.1, min(2.4, round((float) ($body['bodyLineHeight'] ?? $current['bodyLineHeight']), 2))),
            'bodyColor'            => $optHex('bodyColor'),

            'headingFont'          => sanitize_text_field((string) ($body['headingFont'] ?? $current['headingFont'])),
            'headingWeight'        => in_array((string) ($body['headingWeight'] ?? $current['headingWeight']), $validWeights, true)
                ? (string) ($body['headingWeight'] ?? $current['headingWeight'])
                : '700',
            'headingLineHeight'    => max(1.0, min(2.0, round((float) ($body['headingLineHeight'] ?? $current['headingLineHeight']), 2))),
            'headingTransform'     => in_array((string) ($body['headingTransform'] ?? $current['headingTransform']), $validTransforms, true)
                ? (string) ($body['headingTransform'] ?? $current['headingTransform'])
                : 'none',
            'headingLetterSpacing' => max(-0.08, min(0.25, round((float) ($body['headingLetterSpacing'] ?? $current['headingLetterSpacing']), 3))),
            'headingColor'         => $optHex('headingColor'),
            'h1Size'               => max(20, min(96, (int) ($body['h1Size'] ?? $current['h1Size']))),
            'h2Size'               => max(18, min(72, (int) ($body['h2Size'] ?? $current['h2Size']))),
            'h3Size'               => max(16, min(56, (int) ($body['h3Size'] ?? $current['h3Size']))),
            'h4Size'               => max(14, min(44, (int) ($body['h4Size'] ?? $current['h4Size']))),
            'h5Size'               => max(13, min(36, (int) ($body['h5Size'] ?? $current['h5Size']))),
            'h6Size'               => max(12, min(28, (int) ($body['h6Size'] ?? $current['h6Size']))),

            'btnBgColor'           => $optHex('btnBgColor'),
            'btnTextColor'         => sanitize_hex_color((string) ($body['btnTextColor'] ?? $current['btnTextColor'])) ?: '#ffffff',
            'btnRadius'            => max(0, min(50, (int) ($body['btnRadius'] ?? $current['btnRadius']))),

            'brandName'            => sanitize_text_field((string) ($body['brandName'] ?? $current['brandName'])),
            'headerCtaLabel'       => sanitize_text_field((string) ($body['headerCtaLabel'] ?? $current['headerCtaLabel'])),
            'headerBgColor'        => $optHex('headerBgColor'),
            'headerTextColor'      => $optHex('headerTextColor'),
            'headerSticky'         => isset($body['headerSticky']) ? (bool) $body['headerSticky'] : (bool) $current['headerSticky'],

            'footerText'           => sanitize_text_field((string) ($body['footerText'] ?? $current['footerText'])),
            'footerBgColor'        => $optHex('footerBgColor'),
            'footerTextColor'      => $optHex('footerTextColor'),

            'customCss'            => wp_strip_all_tags((string) ($body['customCss'] ?? $current['customCss'])),
        ]);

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

    public static function getThemeParts(\WP_REST_Request $request): \WP_REST_Response
    {
        $partType = $request->get_param('part_type');
        $filter   = is_string($partType) && in_array($partType, ThemeBuilder::VALID_PARTS, true) ? $partType : null;
        return new \WP_REST_Response(ThemeBuilder::listParts($filter), 200);
    }

    public static function saveThemePart(\WP_REST_Request $request): \WP_REST_Response
    {
        $body     = (array) $request->get_json_params();
        $postId   = (int) ($body['id'] ?? 0);
        $title    = sanitize_text_field((string) ($body['title'] ?? ''));
        $partType = (string) ($body['part_type'] ?? ThemeBuilder::PART_HEADER);
        if (!in_array($partType, ThemeBuilder::VALID_PARTS, true)) {
            $partType = ThemeBuilder::PART_HEADER;
        }
        if ($title === '') {
            $title = ucfirst($partType) . ' Template';
        }

        if ($postId > 0 && \get_post_type($postId) === ThemeBuilder::CPT) {
            \wp_update_post(['ID' => $postId, 'post_title' => $title]);
        } else {
            $inserted = \wp_insert_post([
                'post_type'   => ThemeBuilder::CPT,
                'post_status' => 'publish',
                'post_title'  => $title,
            ], true);
            if (\is_wp_error($inserted)) {
                return new \WP_REST_Response(['error' => $inserted->get_error_message()], 500);
            }
            $postId = (int) $inserted;
            $layout = is_array($body['layout'] ?? null) && isset($body['layout']['sections'])
                ? $body['layout']
                : ThemeBuilder::defaultPresetLayout($partType);
            \update_post_meta($postId, self::META_KEY, \wp_slash((string) wp_json_encode($layout)));
        }

        \update_post_meta($postId, ThemeBuilder::META_PART_TYPE, $partType);

        $rules = ThemeBuilder::normalizeRules(is_array($body['display_rules'] ?? null) ? $body['display_rules'] : []);
        \update_post_meta($postId, ThemeBuilder::META_DISPLAY_RULES, $rules);

        if ($partType === ThemeBuilder::PART_HEADER) {
            $hOpts = is_array($body['header_options'] ?? null) ? $body['header_options'] : [];
            \update_post_meta($postId, ThemeBuilder::META_HEADER_OPTS, [
                'sticky'      => (bool) ($hOpts['sticky'] ?? true),
                'transparent' => (bool) ($hOpts['transparent'] ?? false),
            ]);
        }

        ThemeBuilder::purgeThemeBuilderCache($postId);

        $parts   = ThemeBuilder::listParts();
        $created = null;
        foreach ($parts as $p) {
            if ((int) $p['id'] === $postId) {
                $created = $p;
                break;
            }
        }

        return new \WP_REST_Response(['saved' => true, 'part' => $created], 201);
    }

    public static function deleteThemePart(\WP_REST_Request $request): \WP_REST_Response
    {
        $postId = (int) $request['id'];
        if ($postId <= 0 || \get_post_type($postId) !== ThemeBuilder::CPT) {
            return new \WP_REST_Response(['error' => 'Theme part not found.'], 404);
        }
        \wp_trash_post($postId);
        ThemeBuilder::purgeThemeBuilderCache($postId);
        return new \WP_REST_Response(['deleted' => true, 'id' => $postId], 200);
    }

    public static function getGlobalSections(): \WP_REST_Response
    {
        return new \WP_REST_Response(ThemeBuilder::listParts(ThemeBuilder::PART_SECTION), 200);
    }

    public static function createGlobalSection(\WP_REST_Request $request): \WP_REST_Response
    {
        $body    = (array) $request->get_json_params();
        $title   = sanitize_text_field((string) ($body['title'] ?? 'Global Section'));
        $section = is_array($body['section'] ?? null) ? $body['section'] : null;

        if ($section === null || !isset($section['columns'])) {
            return new \WP_REST_Response(['error' => 'A valid section payload is required.'], 400);
        }

        unset($section['globalId'], $section['globalTitle']);
        $section['label'] = $title;

        $inserted = \wp_insert_post([
            'post_type'   => ThemeBuilder::CPT,
            'post_status' => 'publish',
            'post_title'  => $title,
        ], true);
        if (\is_wp_error($inserted)) {
            return new \WP_REST_Response(['error' => $inserted->get_error_message()], 500);
        }

        $postId = (int) $inserted;
        \update_post_meta($postId, ThemeBuilder::META_PART_TYPE, ThemeBuilder::PART_SECTION);
        \update_post_meta($postId, ThemeBuilder::META_DISPLAY_RULES, ThemeBuilder::normalizeRules([]));
        \update_post_meta($postId, self::META_KEY, \wp_slash((string) wp_json_encode([
            'version'  => 1,
            'sections' => [$section],
        ])));

        ThemeBuilder::purgeThemeBuilderCache($postId);

        return new \WP_REST_Response([
            'saved'    => true,
            'globalId' => $postId,
            'title'    => $title,
            'edit_url' => \esc_url_raw(\add_query_arg('agy_builder', '1', (string) \get_permalink($postId))),
        ], 201);
    }
}

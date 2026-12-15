<?php

declare(strict_types=1);

namespace AgyBuilder;

use WordPress\Agy\Cache\SurrogateCacheEngine;

/**
 * AGY Theme Builder & Global Reusable Sections (Beaver Themer / Elementor Theme Builder parity).
 *
 * Registers the `agy_template` CPT for:
 *  - `header`  — Visual Header templates with conditional display rules + sticky/transparent options
 *  - `footer`  — Visual Footer templates with conditional display rules
 *  - `section` — Global Reusable Sections synced across every page referencing `globalId`
 */
final class ThemeBuilder
{
    public const CPT                = 'agy_template';
    public const META_PART_TYPE     = '_agy_part_type';
    public const META_DISPLAY_RULES = '_agy_display_rules';
    public const META_HEADER_OPTS   = '_agy_header_options';

    public const PART_HEADER  = 'header';
    public const PART_FOOTER  = 'footer';
    public const PART_SECTION = 'section';

    public const VALID_PARTS = [self::PART_HEADER, self::PART_FOOTER, self::PART_SECTION];

    public const VALID_LOCATIONS = [
        'entire_site',
        'front_page',
        'all_pages',
        'all_posts',
        'specific_ids',
    ];

    public static function registerPostType(): void
    {
        if (!function_exists('register_post_type')) {
            return;
        }

        \register_post_type(self::CPT, [
            'labels' => [
                'name'          => __('Theme Builder', 'agy-builder'),
                'singular_name' => __('Theme Template', 'agy-builder'),
                'add_new_item'  => __('Add Theme Template', 'agy-builder'),
                'edit_item'     => __('Edit Theme Template', 'agy-builder'),
            ],
            'public'              => true,
            'publicly_queryable'  => true,
            'exclude_from_search' => true,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'show_in_rest'        => true,
            'menu_icon'           => 'dashicons-layout',
            'menu_position'       => 25,
            'supports'            => ['title', 'custom-fields'],
            'rewrite'             => ['slug' => 'agy-template', 'with_front' => false],
        ]);
    }

    /**
     * Normalize display rules array.
     *
     * @param array<string, mixed> $raw
     * @return array{location: string, include_ids: list<int>, exclude_ids: list<int>}
     */
    public static function normalizeRules(array $raw): array
    {
        $location = (string) ($raw['location'] ?? 'entire_site');
        if (!in_array($location, self::VALID_LOCATIONS, true)) {
            $location = 'entire_site';
        }

        $parseIds = static function (mixed $val): array {
            if (is_string($val)) {
                $val = preg_split('/[\s,]+/', trim($val)) ?: [];
            }
            if (!is_array($val)) {
                return [];
            }
            $out = [];
            foreach ($val as $item) {
                $id = (int) $item;
                if ($id > 0) {
                    $out[] = $id;
                }
            }
            return array_values(array_unique($out));
        };

        return [
            'location'    => $location,
            'include_ids' => $parseIds($raw['include_ids'] ?? []),
            'exclude_ids' => $parseIds($raw['exclude_ids'] ?? []),
        ];
    }

    /**
     * Evaluate whether a set of display rules matches the given page context.
     *
     * @param array<string, mixed> $rules
     * @param array{post_id?: int, post_type?: string, is_front_page?: bool} $context
     */
    public static function matchesDisplayRules(array $rules, array $context): bool
    {
        $norm      = self::normalizeRules($rules);
        $postId    = (int) ($context['post_id'] ?? 0);
        $postType  = (string) ($context['post_type'] ?? 'page');
        $isFront   = (bool) ($context['is_front_page'] ?? false);

        if ($postId > 0 && in_array($postId, $norm['exclude_ids'], true)) {
            return false;
        }

        return match ($norm['location']) {
            'entire_site'  => true,
            'front_page'   => $isFront,
            'all_pages'    => $postType === 'page',
            'all_posts'    => $postType === 'post',
            'specific_ids' => $postId > 0 && in_array($postId, $norm['include_ids'], true),
            default        => false,
        };
    }

    /**
     * Select the best matching template part from a list of candidates.
     * More specific rules (`specific_ids`, `front_page`) take precedence over `all_pages`/`all_posts` and `entire_site`.
     *
     * @param list<array{id: int, part_type: string, display_rules: array<string, mixed>, layout: array<string, mixed>, header_options?: array<string, mixed>}> $candidates
     * @param array{post_id?: int, post_type?: string, is_front_page?: bool} $context
     * @return ?array<string, mixed>
     */
    public static function resolveActivePart(string $partType, array $candidates, array $context): ?array
    {
        $priorityMap = [
            'specific_ids' => 40,
            'front_page'   => 30,
            'all_pages'    => 20,
            'all_posts'    => 20,
            'entire_site'  => 10,
        ];

        $best      = null;
        $bestScore = -1;

        foreach ($candidates as $cand) {
            if (($cand['part_type'] ?? '') !== $partType) {
                continue;
            }
            $rules = is_array($cand['display_rules'] ?? null) ? $cand['display_rules'] : [];
            if (!self::matchesDisplayRules($rules, $context)) {
                continue;
            }
            $loc   = self::normalizeRules($rules)['location'];
            $score = $priorityMap[$loc] ?? 0;
            if ($score > $bestScore) {
                $bestScore = $score;
                $best      = $cand;
            }
        }

        return $best;
    }

    /**
     * Expand any section referencing `globalId` in a page layout using the supplied loader.
     * Protects against circular self-references.
     *
     * @param array<string, mixed> $layout
     * @param callable(int): ?array<string, mixed> $loader Returns the first section array of the Global Section post, or null.
     * @param list<int> $visited
     * @return array<string, mixed>
     */
    public static function expandGlobalSections(array $layout, callable $loader, array $visited = []): array
    {
        $sections = is_array($layout['sections'] ?? null) ? $layout['sections'] : [];
        $expanded = [];

        foreach ($sections as $sec) {
            if (!is_array($sec)) {
                continue;
            }
            $globalId = isset($sec['globalId']) ? (int) $sec['globalId'] : 0;
            if ($globalId > 0 && !in_array($globalId, $visited, true)) {
                $globalSec = $loader($globalId);
                if (is_array($globalSec)) {
                    $globalSec['globalId']    = $globalId;
                    $globalSec['globalTitle'] = (string) ($sec['globalTitle'] ?? $globalSec['label'] ?? 'Global Section');
                    $expanded[]               = $globalSec;
                    continue;
                }
            }
            $expanded[] = $sec;
        }

        $layout['sections'] = $expanded;
        return $layout;
    }

    /**
     * Load all published Theme Builder parts from WordPress DB (optionally filtered by part_type).
     *
     * @return list<array<string, mixed>>
     */
    public static function listParts(?string $partType = null): array
    {
        if (!function_exists('get_posts')) {
            return [];
        }

        $args = [
            'post_type'      => self::CPT,
            'post_status'    => 'publish',
            'posts_per_page' => 50,
            'orderby'        => 'ID',
            'order'          => 'DESC',
        ];
        if ($partType !== null && in_array($partType, self::VALID_PARTS, true)) {
            $args['meta_key']   = self::META_PART_TYPE;
            $args['meta_value'] = $partType;
        }

        $posts = \get_posts($args);
        $out   = [];

        foreach ($posts as $p) {
            $id    = (int) $p->ID;
            $type  = (string) \get_post_meta($id, self::META_PART_TYPE, true) ?: self::PART_SECTION;
            $rules = \get_post_meta($id, self::META_DISPLAY_RULES, true);
            $hOpts = \get_post_meta($id, self::META_HEADER_OPTS, true);
            $rawL  = \get_post_meta($id, RestController::META_KEY, true);
            $lay   = is_string($rawL) ? json_decode($rawL, true) : (is_array($rawL) ? $rawL : null);
            if (!is_array($lay) || !isset($lay['sections'])) {
                $lay = self::defaultPresetLayout($type);
            }

            $out[] = [
                'id'             => $id,
                'title'          => (string) \get_the_title($p),
                'part_type'      => $type,
                'display_rules'  => self::normalizeRules(is_array($rules) ? $rules : []),
                'header_options' => is_array($hOpts) ? [
                    'sticky'      => (bool) ($hOpts['sticky'] ?? true),
                    'transparent' => (bool) ($hOpts['transparent'] ?? false),
                ] : ['sticky' => true, 'transparent' => false],
                'edit_url'       => \esc_url_raw(\add_query_arg('agy_builder', '1', (string) \get_permalink($p))),
                'layout'         => $lay,
            ];
        }

        return $out;
    }

    /**
     * Load the first section array of a Global Section template by post ID.
     *
     * @return ?array<string, mixed>
     */
    public static function loadGlobalSection(int $postId): ?array
    {
        if ($postId <= 0 || !function_exists('get_post')) {
            return null;
        }
        $post = \get_post($postId);
        if (!$post || $post->post_type !== self::CPT || $post->post_status !== 'publish') {
            return null;
        }
        $raw = \get_post_meta($postId, RestController::META_KEY, true);
        $lay = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        if (!is_array($lay) || empty($lay['sections'][0]) || !is_array($lay['sections'][0])) {
            return null;
        }
        $sec          = $lay['sections'][0];
        $sec['label'] = (string) \get_the_title($post);
        return $sec;
    }

    /**
     * Build current WordPress request context for display rule matching.
     *
     * @return array{post_id: int, post_type: string, is_front_page: bool}
     */
    public static function currentContext(): array
    {
        $postId = function_exists('get_queried_object_id') ? (int) \get_queried_object_id() : 0;
        $post   = ($postId > 0 && function_exists('get_post')) ? \get_post($postId) : null;
        return [
            'post_id'       => $postId,
            'post_type'     => $post ? (string) $post->post_type : 'page',
            'is_front_page' => function_exists('is_front_page') ? (bool) \is_front_page() : false,
        ];
    }

    /**
     * Render the active visual Header template (if any matches the current page).
     * Returns null when no custom Header template is active so header.php falls back cleanly.
     */
    public static function renderActiveHeader(): ?string
    {
        if (function_exists('is_singular') && \is_singular(self::CPT)) {
            return null;
        }
        $active = self::resolveActivePart(self::PART_HEADER, self::listParts(self::PART_HEADER), self::currentContext());
        if ($active === null) {
            return null;
        }

        $opts    = (array) ($active['header_options'] ?? []);
        $classes = ['agy-site-header', 'agy-tb-header'];
        if (!empty($opts['sticky'])) {
            $classes[] = 'is-sticky';
        } else {
            $classes[] = 'is-static';
        }
        if (!empty($opts['transparent'])) {
            $classes[] = 'is-transparent';
        }

        return sprintf(
            '<header id="top" class="%s" data-agy-theme-part="header" data-agy-part-id="%d">%s</header>',
            \esc_attr(implode(' ', $classes)),
            (int) $active['id'],
            Renderer::renderLayout((array) $active['layout'])
        );
    }

    /**
     * Render the active visual Footer template (if any matches the current page).
     * Returns null when no custom Footer template is active so footer.php falls back cleanly.
     */
    public static function renderActiveFooter(): ?string
    {
        if (function_exists('is_singular') && \is_singular(self::CPT)) {
            return null;
        }
        $active = self::resolveActivePart(self::PART_FOOTER, self::listParts(self::PART_FOOTER), self::currentContext());
        if ($active === null) {
            return null;
        }

        return sprintf(
            '<footer class="agy-site-footer agy-tb-footer" data-agy-theme-part="footer" data-agy-part-id="%d">%s</footer>',
            (int) $active['id'],
            Renderer::renderLayout((array) $active['layout'])
        );
    }

    /**
     * Purge AGY Surrogate Cache whenever a Theme Builder part or Global Section is updated.
     */
    public static function purgeThemeBuilderCache(int $postId): void
    {
        if (function_exists('wp_agy')) {
            /** @var SurrogateCacheEngine $cache */
            $cache = \wp_agy()->get(SurrogateCacheEngine::class);
            $cache->purgeByTags(["post:{$postId}", "global-section:{$postId}", 'archive:posts']);
        }
    }

    /**
     * Built-in starter layouts for newly created Theme Builder parts.
     *
     * @return array<string, mixed>
     */
    public static function defaultPresetLayout(string $partType): array
    {
        if ($partType === self::PART_HEADER) {
            return [
                'version'  => 1,
                'sections' => [[
                    'id'       => 'sec_tb_header',
                    'label'    => 'Visual Header Bar',
                    'settings' => ['bg' => 'surface', 'padding' => '14px 24px', 'maxWidth' => '1200px'],
                    'columns'  => [
                        [
                            'id'      => 'col_hdr_logo',
                            'width'   => 25,
                            'widgets' => [[
                                'id'       => 'w_hdr_logo',
                                'type'     => 'site-logo',
                                'settings' => ['imageUrl' => '', 'text' => '', 'maxHeight' => 36, 'align' => 'left'],
                            ]],
                        ],
                        [
                            'id'      => 'col_hdr_nav',
                            'width'   => 55,
                            'widgets' => [[
                                'id'       => 'w_hdr_nav',
                                'type'     => 'nav-menu',
                                'settings' => ['location' => 'primary', 'layout' => 'horizontal', 'align' => 'center'],
                            ]],
                        ],
                        [
                            'id'      => 'col_hdr_cta',
                            'width'   => 20,
                            'widgets' => [[
                                'id'       => 'w_hdr_cta',
                                'type'     => 'button',
                                'settings' => ['label' => 'Get Started', 'url' => '/contact/', 'style' => 'solid', 'align' => 'right'],
                            ]],
                        ],
                    ],
                ]],
            ];
        }

        if ($partType === self::PART_FOOTER) {
            return [
                'version'  => 1,
                'sections' => [[
                    'id'       => 'sec_tb_footer',
                    'label'    => 'Multi-Column Footer',
                    'settings' => ['bg' => 'dark', 'padding' => '56px 24px', 'maxWidth' => '1200px'],
                    'columns'  => [
                        [
                            'id'      => 'col_ft_1',
                            'width'   => 34,
                            'widgets' => [
                                ['id' => 'w_ft_logo', 'type' => 'site-logo', 'settings' => ['imageUrl' => '', 'text' => '', 'maxHeight' => 32, 'align' => 'left']],
                                ['id' => 'w_ft_bio', 'type' => 'text', 'settings' => ['text' => 'Engineered on WordPress 7.1.5 AGY with Roots Bedrock, Sage, and AGY Visual Builder.', 'align' => 'left']],
                            ],
                        ],
                        [
                            'id'      => 'col_ft_2',
                            'width'   => 22,
                            'widgets' => [
                                ['id' => 'w_ft_h2', 'type' => 'heading', 'settings' => ['text' => 'Navigation', 'tag' => 'h4', 'align' => 'left']],
                                ['id' => 'w_ft_nav1', 'type' => 'nav-menu', 'settings' => ['location' => 'primary', 'layout' => 'vertical', 'align' => 'left']],
                            ],
                        ],
                        [
                            'id'      => 'col_ft_3',
                            'width'   => 22,
                            'widgets' => [
                                ['id' => 'w_ft_h3', 'type' => 'heading', 'settings' => ['text' => 'Legal', 'tag' => 'h4', 'align' => 'left']],
                                ['id' => 'w_ft_nav2', 'type' => 'nav-menu', 'settings' => ['location' => 'footer', 'layout' => 'vertical', 'align' => 'left']],
                            ],
                        ],
                        [
                            'id'      => 'col_ft_4',
                            'width'   => 22,
                            'widgets' => [
                                ['id' => 'w_ft_h4', 'type' => 'heading', 'settings' => ['text' => 'Start a Project', 'tag' => 'h4', 'align' => 'left']],
                                ['id' => 'w_ft_btn', 'type' => 'button', 'settings' => ['label' => 'Contact Us', 'url' => '/contact/', 'style' => 'solid', 'align' => 'left']],
                            ],
                        ],
                    ],
                ]],
            ];
        }

        // Global Reusable Section preset
        return [
            'version'  => 1,
            'sections' => [[
                'id'       => 'sec_global_cta',
                'label'    => 'Global CTA Banner',
                'settings' => ['bg' => 'gradient', 'padding' => '64px 24px', 'maxWidth' => '1140px'],
                'columns'  => [[
                    'id'      => 'col_gl_1',
                    'width'   => 100,
                    'widgets' => [[
                        'id'       => 'w_gl_cta',
                        'type'     => 'cta-banner',
                        'settings' => [
                            'title'    => 'Synced Across Every Page',
                            'subtitle' => 'Edit this Global Section once and every page referencing it updates automatically.',
                            'ctaLabel' => 'Get Started',
                            'ctaUrl'   => '/contact/',
                        ],
                    ]],
                ]],
            ]],
        ];
    }
}

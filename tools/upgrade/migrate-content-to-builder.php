<?php

declare(strict_types=1);

/**
 * WordPress AGY Upgrade Developer Tool — Legacy Content to AGY Builder Layout Converter.
 *
 * Converts Elementor (_elementor_data JSON), WPBakery ([vc_*]), Divi ([et_pb_*]),
 * Gutenberg blocks, and Classic HTML into clean AGY Builder JSON (_agy_builder_layout).
 *
 * Usage:
 *   php tools/upgrade/migrate-content-to-builder.php --self-test
 *   php tools/upgrade/migrate-content-to-builder.php --wp-path="/var/www/html" --dry-run
 *   php tools/upgrade/migrate-content-to-builder.php --wp-path="/var/www/html" --apply
 */

final class LegacyContentConverter
{
    private int $seq = 0;

    /**
     * Convert a legacy WordPress post (with optional _elementor_data JSON) into AGY Builder layout JSON.
     *
     * @return array{version: int, source_format: string, sections: list<array<string, mixed>>}
     */
    public function convert(string $postTitle, string $postContent, ?string $elementorJson = null): array
    {
        if (is_string($elementorJson) && trim($elementorJson) !== '') {
            $decoded = json_decode($elementorJson, true);
            if (is_array($decoded) && $decoded !== []) {
                $sections = $this->convertElementorTree($decoded);
                if ($sections !== []) {
                    return [
                        'version'       => 1,
                        'source_format' => 'elementor',
                        'sections'      => $sections,
                    ];
                }
            }
        }

        if (preg_match('/\[(?:vc_row|et_pb_section)\b/i', $postContent)) {
            $sections = $this->convertLegacyShortcodes($postTitle, $postContent);
            return [
                'version'       => 1,
                'source_format' => str_contains($postContent, '[vc_') ? 'wpbakery' : 'divi',
                'sections'      => $sections,
            ];
        }

        return [
            'version'       => 1,
            'source_format' => str_contains($postContent, '<!-- wp:') ? 'gutenberg' : 'classic_html',
            'sections'      => $this->convertHtmlToSections($postTitle, $postContent),
        ];
    }

    /**
     * @param list<array<string, mixed>> $elements
     * @return list<array<string, mixed>>
     */
    private function convertElementorTree(array $elements): array
    {
        $sections = [];

        foreach ($elements as $el) {
            if (!is_array($el)) {
                continue;
            }
            $elType  = (string) ($el['elType'] ?? '');
            $widgets = $this->extractElementorWidgets($el);
            if ($widgets === []) {
                continue;
            }

            $columns = [];
            if ($elType === 'section' || $elType === 'container') {
                $children = is_array($el['elements'] ?? null) ? $el['elements'] : [];
                $colCount = max(1, count(array_filter($children, static fn ($c): bool => is_array($c) && (($c['elType'] ?? '') === 'column'))));
                if ($colCount > 1) {
                    $width = (int) floor(100 / $colCount);
                    foreach ($children as $child) {
                        if (!is_array($child) || ($child['elType'] ?? '') !== 'column') {
                            continue;
                        }
                        $colWidgets = $this->extractElementorWidgets($child);
                        if ($colWidgets !== []) {
                            $columns[] = [
                                'id'      => $this->uid('col'),
                                'width'   => $width,
                                'widgets' => $colWidgets,
                            ];
                        }
                    }
                }
            }

            if ($columns === []) {
                $columns[] = [
                    'id'      => $this->uid('col'),
                    'width'   => 100,
                    'widgets' => $widgets,
                ];
            }

            $sections[] = [
                'id'       => $this->uid('sec'),
                'label'    => 'Migrated Section ' . (count($sections) + 1),
                'settings' => [
                    'bg'       => count($sections) % 2 === 0 ? 'surface' : 'subtle',
                    'padding'  => '64px 24px',
                    'maxWidth' => '1140px',
                ],
                'columns'  => $columns,
            ];
        }

        return $sections;
    }

    /**
     * @param array<string, mixed> $node
     * @return list<array<string, mixed>>
     */
    private function extractElementorWidgets(array $node): array
    {
        $found = [];
        if (($node['elType'] ?? '') === 'widget') {
            $mapped = $this->mapElementorWidget($node);
            if ($mapped !== null) {
                $found[] = $mapped;
            }
        }

        foreach ((array) ($node['elements'] ?? []) as $child) {
            if (is_array($child)) {
                array_push($found, ...$this->extractElementorWidgets($child));
            }
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $widget
     * @return ?array<string, mixed>
     */
    private function mapElementorWidget(array $widget): ?array
    {
        $type = (string) ($widget['widgetType'] ?? '');
        $s    = is_array($widget['settings'] ?? null) ? $widget['settings'] : [];

        return match ($type) {
            'heading' => [
                'id'       => $this->uid('w'),
                'type'     => 'heading',
                'settings' => [
                    'text'  => $this->cleanText((string) ($s['title'] ?? 'Heading')),
                    'tag'   => in_array($s['header_size'] ?? 'h2', ['h1', 'h2', 'h3', 'h4'], true) ? (string) ($s['header_size'] ?? 'h2') : 'h2',
                    'align' => in_array($s['align'] ?? 'left', ['left', 'center', 'right'], true) ? (string) ($s['align'] ?? 'left') : 'left',
                ],
            ],
            'text-editor' => [
                'id'       => $this->uid('w'),
                'type'     => 'text',
                'settings' => [
                    'text'  => $this->cleanText((string) ($s['editor'] ?? '')),
                    'align' => 'left',
                ],
            ],
            'button' => [
                'id'       => $this->uid('w'),
                'type'     => 'button',
                'settings' => [
                    'label' => $this->cleanText((string) ($s['text'] ?? 'Learn More')),
                    'url'   => (string) ($s['link']['url'] ?? '#'),
                    'style' => 'solid',
                    'align' => in_array($s['align'] ?? 'left', ['left', 'center', 'right'], true) ? (string) ($s['align'] ?? 'left') : 'left',
                ],
            ],
            'image' => [
                'id'       => $this->uid('w'),
                'type'     => 'image',
                'settings' => [
                    'url'     => (string) ($s['image']['url'] ?? ''),
                    'alt'     => (string) ($s['image']['alt'] ?? 'Migrated image'),
                    'caption' => (string) ($s['caption'] ?? ''),
                ],
            ],
            'testimonial' => [
                'id'       => $this->uid('w'),
                'type'     => 'testimonial',
                'settings' => [
                    'quote'  => $this->cleanText((string) ($s['testimonial_content'] ?? '')),
                    'author' => $this->cleanText((string) ($s['testimonial_name'] ?? 'Client')),
                    'role'   => $this->cleanText((string) ($s['testimonial_job'] ?? '')),
                    'rating' => 5,
                ],
            ],
            'accordion', 'toggle' => [
                'id'       => $this->uid('w'),
                'type'     => 'accordion',
                'settings' => [
                    'items' => array_map(
                        fn (array $tab): array => [
                            'question' => $this->cleanText((string) ($tab['tab_title'] ?? 'Question')),
                            'answer'   => $this->cleanText((string) ($tab['tab_content'] ?? '')),
                        ],
                        array_values(array_filter((array) ($s['tabs'] ?? []), 'is_array'))
                    ),
                ],
            ],
            'tabs' => [
                'id'       => $this->uid('w'),
                'type'     => 'tabs',
                'settings' => [
                    'items' => array_map(
                        fn (array $tab): array => [
                            'label'   => $this->cleanText((string) ($tab['tab_title'] ?? 'Tab')),
                            'content' => $this->cleanText((string) ($tab['tab_content'] ?? '')),
                        ],
                        array_values(array_filter((array) ($s['tabs'] ?? []), 'is_array'))
                    ),
                ],
            ],
            'video' => [
                'id'       => $this->uid('w'),
                'type'     => 'video-embed',
                'settings' => [
                    'url'   => (string) ($s['youtube_url'] ?? $s['hosted_url']['url'] ?? ''),
                    'title' => 'Migrated Video',
                ],
            ],
            'spacer', 'divider' => [
                'id'       => $this->uid('w'),
                'type'     => 'spacer-divider',
                'settings' => [
                    'height'      => (int) ($s['space']['size'] ?? 32),
                    'showDivider' => $type === 'divider',
                ],
            ],
            default => null,
        };
    }

    /**
     * Convert WPBakery ([vc_*]) and Divi ([et_pb_*]) shortcodes without leaking any shortcode syntax.
     *
     * @return list<array<string, mixed>>
     */
    private function convertLegacyShortcodes(string $postTitle, string $content): array
    {
        $widgets = [];

        if (preg_match_all('/\[(?:vc_btn|et_pb_button)\b([^\]]*)\]/i', $content, $btnMatches)) {
            foreach ($btnMatches[1] as $attrs) {
                $label = preg_match('/(?:title|button_text)=["\']([^"\']+)["\']/', $attrs, $m) ? $m[1] : 'Learn More';
                $url   = preg_match('/(?:link|button_url)=["\']([^"\']+)["\']/', $attrs, $m) ? $m[1] : '#';
                if (str_starts_with($url, 'url:')) {
                    $url = urldecode(explode('|', substr($url, 4))[0]);
                }
                $widgets[] = [
                    'id'       => $this->uid('w'),
                    'type'     => 'button',
                    'settings' => ['label' => $label, 'url' => $url, 'style' => 'solid', 'align' => 'left'],
                ];
            }
        }

        // Strip all legacy shortcode brackets cleanly while preserving inner HTML/text.
        $cleanedHtml = preg_replace('/\[\/?(?:vc_|et_pb_|fl_builder)[^\]]*\]/i', "\n", $content) ?? $content;
        $sections    = $this->convertHtmlToSections($postTitle, $cleanedHtml);

        if ($widgets !== [] && $sections !== []) {
            array_push($sections[count($sections) - 1]['columns'][0]['widgets'], ...$widgets);
        }

        return $sections;
    }

    /**
     * Convert Classic HTML or Gutenberg block markup into AGY Builder sections/widgets.
     *
     * @return list<array<string, mixed>>
     */
    private function convertHtmlToSections(string $postTitle, string $html): array
    {
        $clean   = preg_replace('/<!--\s*\/?wp:[^>]*-->/', "\n", $html) ?? $html;
        $widgets = [];

        if ($postTitle !== '') {
            $widgets[] = [
                'id'       => $this->uid('w'),
                'type'     => 'heading',
                'settings' => ['text' => $postTitle, 'tag' => 'h1', 'align' => 'left'],
            ];
        }

        $pattern = '/<(h[1-4]|p|img|blockquote)\b[^>]*>(.*?)<\/\1>|<img\b[^>]*src=["\']([^"\']+)["\'][^>]*>/is';
        if (preg_match_all($pattern, $clean, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                if (!empty($m[3])) {
                    $widgets[] = [
                        'id'       => $this->uid('w'),
                        'type'     => 'image',
                        'settings' => ['url' => $m[3], 'alt' => 'Migrated image', 'caption' => ''],
                    ];
                    continue;
                }
                $tag  = strtolower($m[1]);
                $text = $this->cleanText($m[2]);
                if ($text === '') {
                    continue;
                }
                if (str_starts_with($tag, 'h')) {
                    $widgets[] = [
                        'id'       => $this->uid('w'),
                        'type'     => 'heading',
                        'settings' => ['text' => $text, 'tag' => $tag, 'align' => 'left'],
                    ];
                } elseif ($tag === 'blockquote') {
                    $widgets[] = [
                        'id'       => $this->uid('w'),
                        'type'     => 'testimonial',
                        'settings' => ['quote' => $text, 'author' => 'Featured Quote', 'role' => '', 'rating' => 5],
                    ];
                } else {
                    $widgets[] = [
                        'id'       => $this->uid('w'),
                        'type'     => 'text',
                        'settings' => ['text' => $text, 'align' => 'left'],
                    ];
                }
            }
        }

        if (count($widgets) <= 1) {
            $fallback = $this->cleanText($clean);
            if ($fallback !== '') {
                $widgets[] = [
                    'id'       => $this->uid('w'),
                    'type'     => 'text',
                    'settings' => ['text' => $fallback, 'align' => 'left'],
                ];
            }
        }

        return [
            [
                'id'       => $this->uid('sec'),
                'label'    => $postTitle !== '' ? $postTitle : 'Main Content',
                'settings' => ['bg' => 'surface', 'padding' => '64px 24px', 'maxWidth' => '1040px'],
                'columns'  => [
                    [
                        'id'      => $this->uid('col'),
                        'width'   => 100,
                        'widgets' => $widgets,
                    ],
                ],
            ],
        ];
    }

    private function cleanText(string $raw): string
    {
        $plain = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/', ' ', $plain) ?? $plain);
    }

    private function uid(string $prefix): string
    {
        $this->seq++;
        return sprintf('%s_mig_%d', $prefix, $this->seq);
    }
}

// CLI execution
if (PHP_SAPI === 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $opts      = getopt('', ['wp-path:', 'dry-run', 'apply', 'self-test']);
    $converter = new LegacyContentConverter();

    if (isset($opts['self-test'])) {
        // 1. Elementor JSON test
        $elementorSample = json_encode([
            [
                'elType'   => 'section',
                'elements' => [
                    [
                        'elType'   => 'column',
                        'elements' => [
                            ['elType' => 'widget', 'widgetType' => 'heading', 'settings' => ['title' => 'Legacy Elementor Hero', 'header_size' => 'h1', 'align' => 'center']],
                            ['elType' => 'widget', 'widgetType' => 'text-editor', 'settings' => ['editor' => '<p>Migrated cleanly to AGY Builder.</p>']],
                            ['elType' => 'widget', 'widgetType' => 'button', 'settings' => ['text' => 'Book Demo', 'link' => ['url' => '/contact']]],
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $elOut = $converter->convert('Home', '', $elementorSample);

        // 2. WPBakery shortcode test
        $vcSample = '[vc_row][vc_column][vc_column_text]<h2>Old WPBakery Heading</h2><p>Legacy copy here.</p>[/vc_column_text][vc_btn title="Contact Us" link="url:%2Fcontact|"][/vc_column][/vc_row]';
        $vcOut    = $converter->convert('Services', $vcSample);

        // 3. Gutenberg test
        $gbSample = '<!-- wp:heading --><h2>About Our Company</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Founded in 2015.</p><!-- /wp:paragraph -->';
        $gbOut    = $converter->convert('About', $gbSample);

        $vcJson = json_encode($vcOut, JSON_THROW_ON_ERROR);
        $ok     = $elOut['source_format'] === 'elementor'
            && count($elOut['sections'][0]['columns'][0]['widgets']) === 3
            && $vcOut['source_format'] === 'wpbakery'
            && !str_contains($vcJson, '[vc_')
            && $gbOut['source_format'] === 'gutenberg';

        echo json_encode([
            'self_test_passed'  => $ok,
            'elementor_widgets' => count($elOut['sections'][0]['columns'][0]['widgets']),
            'wpbakery_clean'    => !str_contains($vcJson, '[vc_'),
            'gutenberg_widgets' => count($gbOut['sections'][0]['columns'][0]['widgets']),
        ], JSON_PRETTY_PRINT) . "\n";
        exit($ok ? 0 : 1);
    }

    $wpPath = isset($opts['wp-path']) ? rtrim((string) $opts['wp-path'], '/\\') : '';
    $apply  = isset($opts['apply']);

    if ($wpPath === '' || !is_file($wpPath . '/wp-load.php')) {
        fwrite(STDERR, "Usage: php tools/upgrade/migrate-content-to-builder.php --wp-path=\"<dir>\" [--dry-run|--apply]\n");
        exit(2);
    }

    $_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $_SERVER['REQUEST_URI'] = '/';
    require_once $wpPath . '/wp-load.php';

    $posts   = \get_posts(['post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => -1]);
    $summary = [];

    foreach ($posts as $post) {
        $elMeta = \get_post_meta($post->ID, '_elementor_data', true);
        $layout = $converter->convert((string) $post->post_title, (string) $post->post_content, is_string($elMeta) ? $elMeta : null);

        if ($apply) {
            \update_post_meta($post->ID, '_agy_builder_layout', \wp_slash((string) \wp_json_encode($layout)));
        }

        $summary[] = [
            'post_id'       => $post->ID,
            'slug'          => $post->post_name,
            'source_format' => $layout['source_format'],
            'sections'      => count($layout['sections']),
            'applied'       => $apply,
        ];
    }

    echo json_encode(['mode' => $apply ? 'apply' : 'dry-run', 'migrated_pages' => $summary], JSON_PRETTY_PRINT) . "\n";
}

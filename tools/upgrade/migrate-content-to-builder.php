<?php

declare(strict_types=1);

/**
 * WordPress AGY Upgrade Developer Tool — Legacy Content to AGY Builder Layout Converter.
 *
 * Converts:
 *  - Beaver Builder (_fl_builder_data PHP-serialized or array), including:
 *      * Core Beaver Builder modules (heading, rich-text, button, photo, callout, cta, accordion, tabs,
 *        testimonials, pricing-table, numbers, video, contact-form, separator, html, etc.)
 *      * UABB — Ultimate Addons for Beaver Builder (uabb-heading, info-box, info-list, uabb-button,
 *        dual-button, uabb-call-to-action, uabb-numbers, uabb-advanced-accordion, uabb-faq, adv-tabs,
 *        adv-testimonials, uabb-price-box, uabb-contact-form, uabb-video, uabb-photo, uabb-separator,
 *        spacer-gap, flip-box, ihover, uabb-hero, etc.)
 *      * PowerPack for Beaver Builder (pp-heading, pp-fancy-heading, pp-infobox, pp-infolist,
 *        pp-smart-button, pp-dual-button, pp-cta, pp-announcement-bar, pp-advanced-accordion, pp-faq,
 *        pp-advanced-tabs, pp-testimonials, pp-pricing-table, pp-counter, pp-contact-form, pp-video,
 *        pp-image, pp-spacer, pp-divider, pp-flipbox, etc.)
 *      * Custom child-theme Beaver Builder modules (generic content-preserving fallback)
 *  - Elementor (_elementor_data JSON)
 *  - WPBakery ([vc_*]) and Divi ([et_pb_*]) shortcodes
 *  - Gutenberg blocks and Classic HTML
 *
 * Usage:
 *   php tools/upgrade/migrate-content-to-builder.php --self-test
 *   php tools/upgrade/migrate-content-to-builder.php --wp-path="/var/www/html" --dry-run
 *   php tools/upgrade/migrate-content-to-builder.php --wp-path="/var/www/html" --apply
 */

final class LegacyContentConverter
{
    private int $seq = 0;

    /** @var list<string> */
    private array $detectedAddons = [];

    /** @var list<string> */
    private array $fallbackModules = [];

    /** @var array<string, mixed> Map of Beaver Builder global template_id => raw _fl_builder_data */
    private array $beaverTemplates = [];

    /** @var array<string, string> Map of external form ID => human title (e.g. Ninja Forms) */
    private array $formTitles = [];

    /** @var ?callable(array<string, mixed>): list<array{title: string, text: string, image?: string, icon?: string}> */
    private $postQueryResolver = null;

    /**
     * Configure optional WordPress context resolvers (global saved templates, Ninja Forms titles, CPT post queries).
     *
     * @param array<string, mixed>  $beaverTemplates Map of _fl_builder_template_id => _fl_builder_data
     * @param array<string, string> $formTitles      Map of form ID => title
     * @param ?callable             $postQueryResolver Callback receiving module settings and returning feature-grid items
     */
    public function setWordPressContext(
        array $beaverTemplates = [],
        array $formTitles = [],
        ?callable $postQueryResolver = null,
    ): void {
        $this->beaverTemplates   = $beaverTemplates;
        $this->formTitles        = $formTitles;
        $this->postQueryResolver = $postQueryResolver;
    }

    /**
     * Convert a legacy WordPress post (with optional _fl_builder_data or _elementor_data)
     * into clean AGY Builder layout JSON (_agy_builder_layout).
     *
     * @param mixed $beaverBuilderData Serialized string or array of Beaver Builder nodes from _fl_builder_data.
     * @return array{
     *     version: int,
     *     source_format: string,
     *     sections: list<array<string, mixed>>,
     *     conversion_meta: array{addons: list<string>, fallback_modules: list<string>}
     * }
     */
    public function convert(
        string $postTitle,
        string $postContent,
        ?string $elementorJson = null,
        mixed $beaverBuilderData = null,
    ): array {
        $this->detectedAddons  = [];
        $this->fallbackModules = [];

        // 1. Beaver Builder + UABB + PowerPack (_fl_builder_data)
        $flNodes = $this->normalizeBeaverData($beaverBuilderData);
        if ($flNodes !== []) {
            $flNodes  = $this->expandBeaverTemplates($flNodes);
            $sections = $this->convertBeaverBuilderTree($flNodes);
            if ($sections !== []) {
                $addons = array_values(array_unique($this->detectedAddons));
                sort($addons);
                $fmt = 'beaver_builder' . ($addons !== [] ? '+' . implode('+', $addons) : '');
                return [
                    'version'         => 1,
                    'source_format'   => $fmt,
                    'sections'        => $sections,
                    'conversion_meta' => [
                        'addons'           => $addons,
                        'fallback_modules' => array_values(array_unique($this->fallbackModules)),
                    ],
                ];
            }
        }

        // 2. Elementor (_elementor_data JSON)
        if (is_string($elementorJson) && trim($elementorJson) !== '') {
            $decoded = json_decode($elementorJson, true);
            if (is_array($decoded) && $decoded !== []) {
                $sections = $this->convertElementorTree($decoded);
                if ($sections !== []) {
                    return [
                        'version'         => 1,
                        'source_format'   => 'elementor',
                        'sections'        => $sections,
                        'conversion_meta' => ['addons' => [], 'fallback_modules' => []],
                    ];
                }
            }
        }

        // 3. WPBakery / Divi / Beaver Shortcodes
        if (preg_match('/\[(?:vc_row|et_pb_section|fl_builder_insert_layout)\b/i', $postContent)) {
            $sections = $this->convertLegacyShortcodes($postTitle, $postContent);
            $fmt      = str_contains($postContent, '[vc_')
                ? 'wpbakery'
                : (str_contains($postContent, '[et_pb_') ? 'divi' : 'beaver_shortcode');
            return [
                'version'         => 1,
                'source_format'   => $fmt,
                'sections'        => $sections,
                'conversion_meta' => ['addons' => [], 'fallback_modules' => []],
            ];
        }

        // 4. Gutenberg / Classic HTML
        return [
            'version'         => 1,
            'source_format'   => str_contains($postContent, '<!-- wp:') ? 'gutenberg' : 'classic_html',
            'sections'        => $this->convertHtmlToSections($postTitle, $postContent),
            'conversion_meta' => ['addons' => [], 'fallback_modules' => []],
        ];
    }

    /**
     * Safely decode PHP-serialized or JSON-encoded _fl_builder_data into a normalized associative array.
     *
     * @return array<string, array<string, mixed>>
     */
    private function normalizeBeaverData(mixed $raw): array
    {
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return [];
            }
            if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                $raw     = is_array($decoded) ? $decoded : [];
            } else {
                // Safe unserialize: only allow stdClass (how Beaver Builder stores node objects).
                $unserialized = @unserialize($trimmed, ['allowed_classes' => [\stdClass::class]]);
                $raw          = is_array($unserialized) ? $unserialized : [];
            }
        }

        if (!is_array($raw) || $raw === []) {
            return [];
        }

        $nodes = [];
        foreach ($raw as $key => $node) {
            $arr = $this->deepToArray($node);
            if (!is_array($arr) || empty($arr['type'])) {
                continue;
            }
            $nodeId          = (string) ($arr['node'] ?? $key);
            $arr['node']     = $nodeId;
            $arr['parent']   = isset($arr['parent']) && $arr['parent'] !== '' ? (string) $arr['parent'] : null;
            $arr['position'] = (int) ($arr['position'] ?? 0);
            $arr['settings'] = is_array($arr['settings'] ?? null) ? $arr['settings'] : [];
            $nodes[$nodeId]  = $arr;
        }

        return $nodes;
    }

    /**
     * Recursively expand Beaver Builder global saved rows/columns/modules referencing a template_id.
     *
     * @param array<string, array<string, mixed>> $nodes
     * @return array<string, array<string, mixed>>
     */
    private function expandBeaverTemplates(array $nodes, int $depth = 0): array
    {
        if ($depth >= 3 || $this->beaverTemplates === []) {
            return $nodes;
        }

        // Index existing children so we only expand placeholder nodes with no inline children
        $hasChildren = [];
        foreach ($nodes as $n) {
            if ($n['parent'] !== null) {
                $hasChildren[$n['parent']] = true;
            }
        }

        $expanded = $nodes;
        $counter  = 0;

        foreach ($nodes as $nodeId => $node) {
            $tplId = trim((string) ($node['template_id'] ?? ''));
            if ($tplId === '' || !isset($this->beaverTemplates[$tplId])) {
                continue;
            }
            if (($node['type'] === 'row' || $node['type'] === 'column-group' || $node['type'] === 'column') && !empty($hasChildren[$nodeId])) {
                continue;
            }

            $tplNodes = $this->normalizeBeaverData($this->beaverTemplates[$tplId]);
            if ($tplNodes === []) {
                continue;
            }
            $tplNodes = $this->expandBeaverTemplates($tplNodes, $depth + 1);

            $counter++;
            $prefix     = "tpl{$depth}_{$counter}_";
            $tplRootId  = trim((string) ($node['template_node_id'] ?? ''));
            $rootSource = $tplRootId !== '' && isset($tplNodes[$tplRootId]) ? $tplNodes[$tplRootId] : null;

            if ($rootSource === null) {
                foreach ($tplNodes as $tn) {
                    if ($tn['type'] === $node['type'] && $tn['parent'] === null) {
                        $rootSource = $tn;
                        $tplRootId  = $tn['node'];
                        break;
                    }
                }
            }

            if ($node['type'] === 'module' && $rootSource !== null) {
                // Global saved module: merge template module settings into the placeholder node
                $expanded[$nodeId]['settings'] = array_merge($rootSource['settings'], $node['settings']);
                continue;
            }

            if ($rootSource !== null) {
                // Merge template root settings (keeping placeholder row's position/parent/id/bg overrides)
                $mergedSettings = $rootSource['settings'];
                foreach ($node['settings'] as $sk => $sv) {
                    if ($sv !== '' && $sv !== null && $sv !== 'none') {
                        $mergedSettings[$sk] = $sv;
                    }
                }
                $expanded[$nodeId]['settings'] = $mergedSettings;

                // Attach all descendant nodes of the template root under the placeholder nodeId
                foreach ($tplNodes as $tnId => $tn) {
                    if ($tnId === $tplRootId) {
                        continue;
                    }
                    $newId             = $prefix . $tnId;
                    $tn['node']        = $newId;
                    $tn['parent']      = ($tn['parent'] === $tplRootId) ? $nodeId : ($tn['parent'] !== null ? $prefix . $tn['parent'] : $nodeId);
                    $expanded[$newId]  = $tn;
                }
            }
        }

        return $expanded;
    }

    /**
     * Convert a Beaver Builder node graph (row -> column-group -> column -> module)
     * into AGY Builder sections/columns/widgets.
     *
     * @param array<string, array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    private function convertBeaverBuilderTree(array $nodes): array
    {
        /** @var array<string, list<array<string, mixed>>> $childrenByParent */
        $childrenByParent = [];
        $rows             = [];

        foreach ($nodes as $node) {
            if ($node['type'] === 'row') {
                $rows[] = $node;
            } elseif ($node['parent'] !== null) {
                $childrenByParent[$node['parent']][] = $node;
            }
        }

        $sortByPos = static fn (array $a, array $b): int => ((int) $a['position']) <=> ((int) $b['position']);
        usort($rows, $sortByPos);
        foreach ($childrenByParent as &$list) {
            usort($list, $sortByPos);
        }
        unset($list);

        $sections = [];

        foreach ($rows as $rowIndex => $row) {
            $rowSettings  = $row['settings'];
            $columnGroups = array_values(array_filter(
                $childrenByParent[$row['node']] ?? [],
                static fn (array $n): bool => $n['type'] === 'column-group'
            ));

            foreach ($columnGroups as $cgIdx => $group) {
                $colNodes = array_values(array_filter(
                    $childrenByParent[$group['node']] ?? [],
                    static fn (array $n): bool => $n['type'] === 'column'
                ));

                $columns = [];
                $colCount = max(1, count($colNodes));

                foreach ($colNodes as $colNode) {
                    $colSettings = $colNode['settings'];
                    $rawSize     = isset($colSettings['size']) && is_numeric($colSettings['size'])
                        ? (int) round((float) $colSettings['size'])
                        : (int) floor(100 / $colCount);
                    $width = max(15, min(100, $rawSize));

                    $widgets = $this->collectBeaverColumnWidgets($colNode['node'], $childrenByParent);
                    if ($widgets !== []) {
                        $columns[] = [
                            'id'      => $this->uid('col'),
                            'width'   => $width,
                            'widgets' => $widgets,
                        ];
                    }
                }

                if ($columns === []) {
                    continue;
                }

                $secSettings = $this->mapBeaverRowSettings($rowSettings, count($sections));
                $isDarkSec   = ($secSettings['bg'] ?? 'surface') === 'dark';

                // Enforce WCAG AA heading contrast on every migrated section
                foreach ($columns as &$colRef) {
                    foreach ($colRef['widgets'] as &$wRef) {
                        if (($wRef['type'] ?? '') === 'heading' && !empty($wRef['settings']['color'])) {
                            $c = (string) $wRef['settings']['color'];
                            if ((!$isDarkSec && $this->isLightHex($c)) || ($isDarkSec && $this->isDarkHex($c))) {
                                $wRef['settings']['color'] = '';
                            }
                        }
                    }
                    unset($wRef);
                }
                unset($colRef);

                $sections[] = [
                    'id'       => $this->uid('sec'),
                    'label'    => $this->deriveBeaverRowLabel($rowSettings, $rowIndex + 1, $cgIdx),
                    'settings' => $secSettings,
                    'columns'  => $columns,
                ];
            }
        }

        return $sections;
    }

    /**
     * Collect modules inside a Beaver Builder column, including nested column-groups.
     *
     * @param array<string, list<array<string, mixed>>> $childrenByParent
     * @return list<array<string, mixed>>
     */
    private function collectBeaverColumnWidgets(string $columnId, array $childrenByParent): array
    {
        $widgets = [];
        foreach ($childrenByParent[$columnId] ?? [] as $child) {
            if ($child['type'] === 'module') {
                $mapped = $this->mapBeaverModule($child['settings']);
                array_push($widgets, ...$mapped);
            } elseif ($child['type'] === 'column-group') {
                // Nested column-group inside a column: flatten its child columns' modules in order.
                foreach ($childrenByParent[$child['node']] ?? [] as $nestedCol) {
                    if ($nestedCol['type'] === 'column') {
                        array_push($widgets, ...$this->collectBeaverColumnWidgets($nestedCol['node'], $childrenByParent));
                    }
                }
            }
        }
        return $widgets;
    }

    /**
     * Map any Core Beaver Builder, UABB, PowerPack, or custom Beaver module into 1+ AGY Builder widgets.
     *
     * @param array<string, mixed> $s Module settings array (contains 'type' slug).
     * @return list<array<string, mixed>>
     */
    private function mapBeaverModule(array $s): array
    {
        $slug = strtolower(trim((string) ($s['type'] ?? '')));

        // Track addon provenance for auditability
        if (str_starts_with($slug, 'uabb-') || in_array($slug, ['info-box', 'info-list', 'dual-button', 'adv-tabs', 'adv-testimonials', 'spacer-gap', 'image-icon', 'flip-box', 'ihover'], true)) {
            $this->detectedAddons[] = 'uabb';
        } elseif (str_starts_with($slug, 'pp-')) {
            $this->detectedAddons[] = 'powerpack';
        }

        $style = $this->extractBeaverModuleStyle($s);

        // --- Headings (Core BB, UABB, PowerPack, Dual-Color Heading) ---
        if (in_array($slug, ['heading', 'uabb-heading', 'pp-heading', 'pp-fancy-heading', 'dual-color-heading', 'uabb-dual-color-heading'], true)) {
            $dualFirst  = trim((string) ($s['first_heading_text'] ?? ''));
            $dualSecond = trim((string) ($s['second_heading_text'] ?? ''));
            $rawTitle   = ($dualFirst !== '' || $dualSecond !== '')
                ? trim($dualFirst . ' ' . $dualSecond)
                : (string) ($s['heading'] ?? $s['heading_title'] ?? $s['title'] ?? 'Heading');
            $title = $this->cleanText($rawTitle);
            $tag   = strtolower((string) ($s['tag'] ?? $s['heading_tag'] ?? $s['dual_tag_selection'] ?? 'h2'));
            $align = $this->normalizeAlign((string) ($s['alignment'] ?? $s['heading_alignment'] ?? $s['dual_color_alignment'] ?? $s['align'] ?? 'left'));
            $color = $this->normalizeHex((string) ($s['color'] ?? $s['heading_color'] ?? $s['first_heading_color'] ?? ''));

            $out = [[
                'id'       => $this->uid('w'),
                'type'     => 'heading',
                'settings' => [
                    'text'  => $title,
                    'tag'   => in_array($tag, ['h1', 'h2', 'h3', 'h4'], true) ? $tag : 'h2',
                    'align' => $align,
                    'color' => $color,
                ],
                'style'    => $style,
            ]];

            $sub = $this->cleanText((string) ($s['description'] ?? $s['desc'] ?? $s['heading_sub_title'] ?? ''));
            if ($sub !== '') {
                $out[] = [
                    'id'       => $this->uid('w'),
                    'type'     => 'text',
                    'settings' => ['text' => $sub, 'align' => $align],
                ];
            }
            return $out;
        }

        // --- Rich Text & HTML (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['rich-text', 'html', 'uabb-raw-html', 'pp-highlight-box'], true)) {
            $raw = (string) ($s['text'] ?? $s['html'] ?? $s['box_content'] ?? '');
            $txt = $this->cleanText($raw);
            if ($txt === '') {
                return [];
            }
            return [[
                'id'       => $this->uid('w'),
                'type'     => 'text',
                'settings' => ['text' => $txt, 'align' => $this->normalizeAlign((string) ($s['align'] ?? 'left'))],
                'style'    => $style,
            ]];
        }

        // --- Buttons & Dual Buttons (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['button', 'button-group', 'uabb-button', 'dual-button', 'pp-smart-button', 'pp-dual-button'], true)) {
            $out = [];
            if ($slug === 'dual-button' || $slug === 'pp-dual-button') {
                $b1Label = $this->cleanText((string) ($s['button_one_title'] ?? $s['button_1_title'] ?? 'Primary Action'));
                $b1Url   = (string) ($s['button_one_link'] ?? $s['button_1_link'] ?? '#');
                $b2Label = $this->cleanText((string) ($s['button_two_title'] ?? $s['button_2_title'] ?? ''));
                $b2Url   = (string) ($s['button_two_link'] ?? $s['button_2_link'] ?? '#');
                $out[]   = [
                    'id'       => $this->uid('w'),
                    'type'     => 'button',
                    'settings' => ['label' => $b1Label, 'url' => $b1Url, 'style' => 'solid', 'align' => 'center'],
                    'style'    => $style,
                ];
                if ($b2Label !== '') {
                    $out[] = [
                        'id'       => $this->uid('w'),
                        'type'     => 'button',
                        'settings' => ['label' => $b2Label, 'url' => $b2Url, 'style' => 'outline', 'align' => 'center'],
                    ];
                }
                return $out;
            }

            if ($slug === 'button-group' && is_array($s['items'] ?? null)) {
                foreach ($s['items'] as $btn) {
                    if (!is_array($btn)) {
                        continue;
                    }
                    $out[] = [
                        'id'       => $this->uid('w'),
                        'type'     => 'button',
                        'settings' => [
                            'label' => $this->cleanText((string) ($btn['text'] ?? 'Learn More')),
                            'url'   => (string) ($btn['link'] ?? '#'),
                            'style' => 'solid',
                            'align' => $this->normalizeAlign((string) ($s['align'] ?? 'left')),
                        ],
                    ];
                }
                return $out;
            }

            return [[
                'id'       => $this->uid('w'),
                'type'     => 'button',
                'settings' => [
                    'label' => $this->cleanText((string) ($s['text'] ?? 'Click Here')),
                    'url'   => (string) ($s['link'] ?? '#'),
                    'style' => ($s['style'] ?? '') === 'transparent' ? 'outline' : 'solid',
                    'align' => $this->normalizeAlign((string) ($s['align'] ?? 'left')),
                ],
                'style'    => $style,
            ]];
        }

        // --- Images & Photos (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['photo', 'uabb-photo', 'pp-image', 'image-icon'], true)) {
            $url = (string) ($s['photo_src'] ?? $s['photo_url'] ?? $s['url'] ?? '');
            if ($url === '') {
                return [];
            }
            return [[
                'id'       => $this->uid('w'),
                'type'     => 'image',
                'settings' => [
                    'url'     => $url,
                    'alt'     => $this->cleanText((string) ($s['caption'] ?? $s['alt'] ?? 'Migrated image')),
                    'caption' => $this->cleanText((string) ($s['caption'] ?? '')),
                ],
                'style'    => $style,
            ]];
        }

        // --- Callouts, Info Boxes, Info Lists & Flip Boxes (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['callout', 'info-box', 'info-list', 'pp-infobox', 'pp-infolist', 'flip-box', 'pp-flipbox', 'ihover'], true)) {
            $items = [];
            $list  = $s['add_list_item'] ?? $s['list_items'] ?? null;
            if (is_array($list) && $list !== []) {
                foreach ($list as $it) {
                    if (!is_array($it)) {
                        continue;
                    }
                    $items[] = [
                        'icon'  => '✦',
                        'title' => $this->cleanText((string) ($it['list_item_title'] ?? $it['title'] ?? 'Feature')),
                        'text'  => $this->cleanText((string) ($it['list_item_description'] ?? $it['description'] ?? $it['text'] ?? '')),
                    ];
                }
            } else {
                $items[] = [
                    'icon'  => '✦',
                    'title' => $this->cleanText((string) ($s['title'] ?? $s['front_title'] ?? 'Highlight')),
                    'text'  => $this->cleanText((string) ($s['text'] ?? $s['description'] ?? $s['front_description'] ?? $s['back_description'] ?? '')),
                ];
            }

            $out = [[
                'id'       => $this->uid('w'),
                'type'     => 'feature-grid',
                'settings' => [
                    'columns' => min(3, max(1, count($items))),
                    'items'   => $items,
                ],
                'style'    => $style,
            ]];

            $ctaText = $this->cleanText((string) ($s['cta_text'] ?? $s['read_more_text'] ?? ''));
            $ctaLink = (string) ($s['link'] ?? '');
            if ($ctaText !== '' && $ctaLink !== '') {
                $out[] = [
                    'id'       => $this->uid('w'),
                    'type'     => 'button',
                    'settings' => ['label' => $ctaText, 'url' => $ctaLink, 'style' => 'outline', 'align' => 'left'],
                ];
            }
            return $out;
        }

        // --- CTA Banners & Heroes (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['cta', 'uabb-call-to-action', 'pp-cta', 'pp-announcement-bar', 'uabb-hero'], true)) {
            if ($slug === 'uabb-hero') {
                return [[
                    'id'       => $this->uid('w'),
                    'type'     => 'hero',
                    'settings' => [
                        'badge'          => $this->cleanText((string) ($s['badge'] ?? '')),
                        'title'          => $this->cleanText((string) ($s['title'] ?? $s['heading'] ?? 'Welcome')),
                        'subtitle'       => $this->cleanText((string) ($s['text'] ?? $s['sub_heading'] ?? '')),
                        'primaryLabel'   => $this->cleanText((string) ($s['btn_text'] ?? 'Get Started')),
                        'primaryUrl'     => (string) ($s['btn_link'] ?? '#'),
                        'secondaryLabel' => '',
                        'secondaryUrl'   => '',
                        'align'          => 'center',
                    ],
                    'style'    => $style,
                ]];
            }

            return [[
                'id'       => $this->uid('w'),
                'type'     => 'cta-banner',
                'settings' => [
                    'title'    => $this->cleanText((string) ($s['title'] ?? $s['announcement_content'] ?? 'Take the Next Step')),
                    'subtitle' => $this->cleanText((string) ($s['text'] ?? $s['sub_title'] ?? '')),
                    'ctaLabel' => $this->cleanText((string) ($s['btn_text'] ?? $s['button_text'] ?? 'Learn More')),
                    'ctaUrl'   => (string) ($s['btn_link'] ?? $s['button_link'] ?? '#'),
                ],
                'style'    => $style,
            ]];
        }

        // --- Accordions & FAQs (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['accordion', 'uabb-advanced-accordion', 'uabb-faq', 'pp-advanced-accordion', 'pp-faq'], true)) {
            $rawItems = $s['items'] ?? $s['acc_items'] ?? $s['faq_items'] ?? [];
            $items    = [];
            foreach ((array) $rawItems as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $items[] = [
                    'question' => $this->cleanText((string) ($it['label'] ?? $it['acc_title'] ?? $it['faq_question'] ?? 'Question')),
                    'answer'   => $this->cleanText((string) ($it['content'] ?? $it['acc_content'] ?? $it['faq_answer'] ?? '')),
                ];
            }
            return $items !== [] ? [[
                'id'       => $this->uid('w'),
                'type'     => 'accordion',
                'settings' => ['items' => $items],
                'style'    => $style,
            ]] : [];
        }

        // --- Tabs (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['tabs', 'adv-tabs', 'pp-advanced-tabs'], true)) {
            $items = [];
            foreach ((array) ($s['items'] ?? []) as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $items[] = [
                    'label'   => $this->cleanText((string) ($it['label'] ?? 'Tab')),
                    'content' => $this->cleanText((string) ($it['content'] ?? $it['ct_content'] ?? '')),
                ];
            }
            return $items !== [] ? [[
                'id'       => $this->uid('w'),
                'type'     => 'tabs',
                'settings' => ['items' => $items],
                'style'    => $style,
            ]] : [];
        }

        // --- Testimonials (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['testimonials', 'adv-testimonials', 'pp-testimonials'], true)) {
            $list = is_array($s['testimonials'] ?? null) ? $s['testimonials'] : [];
            if ($list === [] && (!empty($s['testimonial']) || !empty($s['testimonial_author']))) {
                $list = [$s];
            }
            $out = [];
            foreach ($list as $t) {
                if (!is_array($t)) {
                    continue;
                }
                $out[] = [
                    'id'       => $this->uid('w'),
                    'type'     => 'testimonial',
                    'settings' => [
                        'quote'  => $this->cleanText((string) ($t['testimonial'] ?? '')),
                        'author' => $this->cleanText((string) ($t['testimonial_author'] ?? $t['title'] ?? $t['name'] ?? 'Client')),
                        'role'   => $this->cleanText((string) ($t['testimonial_designation'] ?? $t['subtitle'] ?? '')),
                        'rating' => 5,
                    ],
                    'style'    => $style,
                ];
            }
            return $out;
        }

        // --- Pricing Tables (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['pricing-table', 'uabb-price-box', 'pp-pricing-table'], true)) {
            $plans = [];
            foreach ((array) ($s['pricing_columns'] ?? []) as $col) {
                if (!is_array($col)) {
                    continue;
                }
                $rawFeats = $col['features'] ?? [];
                if (is_string($rawFeats)) {
                    $rawFeats = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $rawFeats) ?: []));
                }
                $plans[] = [
                    'name'     => $this->cleanText((string) ($col['title'] ?? 'Plan')),
                    'price'    => $this->cleanText((string) ($col['price'] ?? '$0')),
                    'period'   => $this->cleanText((string) ($col['duration'] ?? '/mo')),
                    'featured' => !empty($col['featured']) || ($col['set_featured'] ?? '') === 'yes' || ($col['hl_featured'] ?? '') === 'yes',
                    'cta'      => $this->cleanText((string) ($col['button_text'] ?? $col['btn_text'] ?? 'Choose Plan')),
                    'url'      => (string) ($col['button_url'] ?? $col['btn_link'] ?? '#'),
                    'features' => array_values(array_map(fn ($f): string => $this->cleanText((string) $f), (array) $rawFeats)),
                ];
            }
            return $plans !== [] ? [[
                'id'       => $this->uid('w'),
                'type'     => 'pricing-table',
                'settings' => ['plans' => $plans],
                'style'    => $style,
            ]] : [];
        }

        // --- Stats Counters / Numbers (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['numbers', 'uabb-numbers', 'pp-counter'], true)) {
            $prefix = (string) ($s['number_prefix'] ?? $s['before_number_text'] ?? '');
            $number = (string) ($s['number'] ?? '0');
            $suffix = (string) ($s['number_suffix'] ?? $s['after_number_text'] ?? '');
            $label  = $this->cleanText((string) ($s['title'] ?? $s['after_number_text'] ?? $s['before_number_text'] ?? 'Metric'));
            return [[
                'id'       => $this->uid('w'),
                'type'     => 'stats-counter',
                'settings' => [
                    'items' => [
                        ['value' => trim($prefix . $number . $suffix), 'label' => $label],
                    ],
                ],
                'style'    => $style,
            ]];
        }

        // --- Video Embeds (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['video', 'uabb-video', 'pp-video'], true)) {
            $url = (string) ($s['youtube_link'] ?? $s['youtube_url'] ?? $s['vimeo_link'] ?? $s['vimeo_url'] ?? $s['hosted_url'] ?? $s['video_src'] ?? '');
            if ($url === '' && !empty($s['embed_code']) && preg_match('/src=["\']([^"\']+)["\']/', (string) $s['embed_code'], $m)) {
                $url = $m[1];
            }
            return [[
                'id'       => $this->uid('w'),
                'type'     => 'video-embed',
                'settings' => ['url' => $url, 'title' => $this->cleanText((string) ($s['title'] ?? 'Video'))],
                'style'    => $style,
            ]];
        }

        // --- Contact Forms (Core BB, UABB, PowerPack, Ninja Forms) ---
        if (in_array($slug, ['contact-form', 'uabb-contact-form', 'uabb-contact-form7', 'uabb-wpforms', 'uabb-ninja-form', 'pp-contact-form', 'pp-contact-form-7', 'pp-wpforms', 'pp-gravity-form', 'pp-ninja-form', 'ninja-form'], true)) {
            $nfId        = trim((string) ($s['select_form_field'] ?? $s['form_id'] ?? ''));
            $resolvedTit = ($nfId !== '' && isset($this->formTitles[$nfId])) ? $this->formTitles[$nfId] : '';
            $customTitle = $this->cleanText((string) ($s['custom_title'] ?? $s['form_title'] ?? ''));
            $title       = $resolvedTit !== '' ? $resolvedTit : ($customTitle !== '' ? $customTitle : 'Contact Us');
            if ($customTitle !== '' && $resolvedTit !== '' && stripos($resolvedTit, $customTitle) === false && strlen($customTitle) > 4) {
                $title = $resolvedTit;
            }
            $formIdSlug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $title));
            $formIdSlug = trim($formIdSlug, '-') ?: 'contact-form';

            return [[
                'id'       => $this->uid('w'),
                'type'     => 'contact-form',
                'settings' => [
                    'title'       => $title,
                    'submitLabel' => $this->cleanText((string) ($s['btn_text'] ?? $s['button_text'] ?? 'Send Inquiry')),
                    'formId'      => $formIdSlug,
                ],
                'style'    => $style,
            ]];
        }

        // --- Maps (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['map', 'uabb-google-map', 'pp-google-map'], true)) {
            $address = $this->cleanText((string) ($s['address'] ?? $s['map_address'] ?? ''));
            if ($address === '') {
                return [];
            }
            $mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address);
            return [
                [
                    'id'       => $this->uid('w'),
                    'type'     => 'heading',
                    'settings' => ['text' => 'Our Location', 'tag' => 'h3', 'align' => 'left', 'color' => ''],
                ],
                [
                    'id'       => $this->uid('w'),
                    'type'     => 'text',
                    'settings' => ['text' => $address, 'align' => 'left'],
                ],
                [
                    'id'       => $this->uid('w'),
                    'type'     => 'button',
                    'settings' => ['label' => 'View on Google Maps', 'url' => $mapsUrl, 'style' => 'outline', 'align' => 'left'],
                ],
            ];
        }

        // --- CPT / Blog Posts Grids (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['blog-posts', 'post-grid', 'pp-content-grid', 'uabb-blog-posts'], true)) {
            if (is_callable($this->postQueryResolver)) {
                $items = ($this->postQueryResolver)($s);
                if (is_array($items) && $items !== []) {
                    return [[
                        'id'       => $this->uid('w'),
                        'type'     => 'feature-grid',
                        'settings' => [
                            'columns' => min(4, max(2, count($items))),
                            'items'   => $items,
                        ],
                        'style'    => $style,
                    ]];
                }
            }
        }

        // --- Icons & Social Share ---
        if ($slug === 'icon') {
            $txt = $this->cleanText((string) ($s['text'] ?? ''));
            if ($txt === '') {
                return [];
            }
            return [[
                'id'       => $this->uid('w'),
                'type'     => 'text',
                'settings' => ['text' => $txt, 'align' => $this->normalizeAlign((string) ($s['align'] ?? 'left'))],
            ]];
        }
        if (in_array($slug, ['uabb-social-share', 'pp-social-icons'], true)) {
            return [];
        }

        // --- Spacers & Dividers (Core BB, UABB, PowerPack) ---
        if (in_array($slug, ['separator', 'uabb-separator', 'advanced-separator', 'uabb-advanced-separator', 'spacer-gap', 'pp-spacer', 'pp-divider', 'pp-line-separator'], true)) {
            $height = (int) ($s['desktop_space'] ?? $s['spacer_height'] ?? $s['height'] ?? 32);
            return [[
                'id'       => $this->uid('w'),
                'type'     => 'spacer-divider',
                'settings' => [
                    'height'      => max(8, min(200, $height)),
                    'showDivider' => !str_contains($slug, 'spacer'),
                ],
            ]];
        }

        // --- Generic Fallback for Custom Child-Theme or Uncommon BB/UABB/PowerPack Modules ---
        $this->fallbackModules[] = $slug !== '' ? $slug : 'unknown';
        $fallbackWidgets         = [];

        foreach (['title', 'heading', 'heading_title'] as $k) {
            if (!empty($s[$k]) && is_string($s[$k])) {
                $fallbackWidgets[] = [
                    'id'       => $this->uid('w'),
                    'type'     => 'heading',
                    'settings' => ['text' => $this->cleanText($s[$k]), 'tag' => 'h3', 'align' => 'left'],
                ];
                break;
            }
        }
        foreach (['text', 'description', 'content', 'editor'] as $k) {
            if (!empty($s[$k]) && is_string($s[$k])) {
                $txt = $this->cleanText($s[$k]);
                if ($txt !== '') {
                    $fallbackWidgets[] = [
                        'id'       => $this->uid('w'),
                        'type'     => 'text',
                        'settings' => ['text' => $txt, 'align' => 'left'],
                    ];
                }
                break;
            }
        }

        return $fallbackWidgets;
    }

    /**
     * @param array<string, mixed> $rowSettings
     */
    private function deriveBeaverRowLabel(array $rowSettings, int $rowNum, int $cgIdx): string
    {
        $label = trim((string) ($rowSettings['node_label'] ?? $rowSettings['id'] ?? ''));
        if ($label !== '') {
            return $cgIdx === 0 ? $label : "{$label} (Part " . ($cgIdx + 1) . ')';
        }
        return 'Migrated Row ' . $rowNum . ($cgIdx > 0 ? '.' . ($cgIdx + 1) : '');
    }

    /**
     * @param array<string, mixed> $s
     * @return array<string, string>
     */
    private function mapBeaverRowSettings(array $s, int $sectionIndex): array
    {
        $bgType  = (string) ($s['bg_type'] ?? 'none');
        $bgColor = $this->normalizeHex((string) ($s['bg_color'] ?? ''));
        $bg      = $sectionIndex % 2 === 0 ? 'surface' : 'subtle';

        if ($bgType === 'gradient') {
            $bg = 'gradient';
        } elseif (in_array($bgType, ['photo', 'slideshow', 'parallax', 'video'], true)) {
            $bg = 'dark';
        } elseif ($bgColor !== '' && $this->isDarkHex($bgColor)) {
            $bg = 'dark';
        }

        $padTop = isset($s['padding_top']) && is_numeric($s['padding_top']) ? (int) $s['padding_top'] : 64;
        $padBot = isset($s['padding_bottom']) && is_numeric($s['padding_bottom']) ? (int) $s['padding_bottom'] : 64;
        $maxW   = isset($s['max_content_width']) && is_numeric($s['max_content_width']) ? (int) $s['max_content_width'] . 'px' : '1140px';
        $anchor = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string) ($s['id'] ?? ''))) ?? '';

        $out = [
            'bg'       => $bg,
            'padding'  => "{$padTop}px 24px {$padBot}px 24px",
            'maxWidth' => $maxW,
        ];
        if ($anchor !== '') {
            $out['anchor'] = $anchor;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $s
     * @return array<string, mixed>
     */
    private function extractBeaverModuleStyle(array $s): array
    {
        $style = [];
        $bg    = $this->normalizeHex((string) ($s['bg_color'] ?? ''));
        if ($bg !== '') {
            $style['bgColor'] = $bg;
        }
        $anim = strtolower((string) ($s['animation']['style'] ?? $s['animation'] ?? ''));
        if (str_contains($anim, 'fade')) {
            $style['animation'] = 'fade-up';
        } elseif (str_contains($anim, 'zoom')) {
            $style['animation'] = 'zoom-in';
        } elseif (str_contains($anim, 'slide')) {
            $style['animation'] = 'slide-left';
        }
        return $style;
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
                    'align' => $this->normalizeAlign((string) ($s['align'] ?? 'left')),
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
                    'align' => $this->normalizeAlign((string) ($s['align'] ?? 'left')),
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
     * Convert WPBakery ([vc_*]), Divi ([et_pb_*]), and Beaver Builder ([fl_builder_*]) shortcodes.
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

        $cleanedHtml = preg_replace('/\[\/?(?:vc_|et_pb_|fl_builder|uabb_|pp_)[^\]]*\]/i', "\n", $content) ?? $content;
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

    private function deepToArray(mixed $value): mixed
    {
        if (is_object($value)) {
            $value = get_object_vars($value);
        }
        if (is_array($value)) {
            $res = [];
            foreach ($value as $k => $v) {
                $res[$k] = $this->deepToArray($v);
            }
            return $res;
        }
        return $value;
    }

    private function normalizeAlign(string $align): string
    {
        $a = strtolower(trim($align));
        return in_array($a, ['left', 'center', 'right'], true) ? $a : 'left';
    }

    private function normalizeHex(string $raw): string
    {
        $hex = ltrim(trim($raw), '#');
        if (preg_match('/^[0-9a-f]{3}([0-9a-f]{3})?$/i', $hex)) {
            return '#' . strtolower($hex);
        }
        return '';
    }

    private function isDarkHex(string $hex): bool
    {
        $h = ltrim($hex, '#');
        if (strlen($h) === 3) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        if (strlen($h) !== 6) {
            return false;
        }
        $r   = hexdec(substr($h, 0, 2));
        $g   = hexdec(substr($h, 2, 2));
        $b   = hexdec(substr($h, 4, 2));
        $lum = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        return $lum < 0.35;
    }

    private function isLightHex(string $hex): bool
    {
        $h = ltrim($hex, '#');
        if (strlen($h) === 3) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        if (strlen($h) !== 6 || !ctype_xdigit($h)) {
            return false;
        }
        $r   = hexdec(substr($h, 0, 2));
        $g   = hexdec(substr($h, 2, 2));
        $b   = hexdec(substr($h, 4, 2));
        $lum = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        return $lum > 0.65;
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
        // 1. Beaver Builder + UABB + PowerPack PHP-serialized _fl_builder_data test
        $mkNode = static function (string $id, string $type, ?string $parent, int $pos, array $settings): \stdClass {
            $o           = new \stdClass();
            $o->node     = $id;
            $o->type     = $type;
            $o->parent   = $parent;
            $o->position = $pos;
            $o->settings = (object) $settings;
            return $o;
        };

        $bbSerialized = serialize([
            // Row 1: Dark hero with UABB Heading + PowerPack Dual Button
            'row1' => $mkNode('row1', 'row', null, 0, ['node_label' => 'Hero Row', 'bg_type' => 'color', 'bg_color' => '0f172a', 'padding_top' => 90, 'padding_bottom' => 90]),
            'cg1'  => $mkNode('cg1', 'column-group', 'row1', 0, []),
            'c1'   => $mkNode('c1', 'column', 'cg1', 0, ['size' => 100]),
            'm1'   => $mkNode('m1', 'module', 'c1', 0, ['type' => 'uabb-heading', 'heading' => 'Legacy Beaver + UABB Hero', 'tag' => 'h1', 'alignment' => 'center', 'desc' => 'Converted seamlessly to AGY Builder.']),
            'm2'   => $mkNode('m2', 'module', 'c1', 1, ['type' => 'pp-dual-button', 'button_1_title' => 'Start Now', 'button_1_link' => '/start', 'button_2_title' => 'Learn More', 'button_2_link' => '/about']),

            // Row 2: 2-column row with PowerPack InfoBox & Counter + UABB Accordion & Pricing Box
            'row2' => $mkNode('row2', 'row', null, 1, ['node_label' => 'Services & FAQ', 'bg_type' => 'none']),
            'cg2'  => $mkNode('cg2', 'column-group', 'row2', 0, []),
            'c2a'  => $mkNode('c2a', 'column', 'cg2', 0, ['size' => 50]),
            'c2b'  => $mkNode('c2b', 'column', 'cg2', 1, ['size' => 50]),
            'm3'   => $mkNode('m3', 'module', 'c2a', 0, ['type' => 'pp-infobox', 'title' => 'PowerPack Service Card', 'description' => 'Fast, modern architecture.', 'read_more_text' => 'Explore', 'link' => '/services']),
            'm4'   => $mkNode('m4', 'module', 'c2a', 1, ['type' => 'pp-counter', 'number' => '99.9', 'number_suffix' => '%', 'title' => 'Uptime']),
            'm5'   => $mkNode('m5', 'module', 'c2b', 0, ['type' => 'uabb-advanced-accordion', 'acc_items' => [(object) ['acc_title' => 'Does UABB migrate?', 'acc_content' => 'Yes, cleanly to native accordion.']]]),
            'm6'   => $mkNode('m6', 'module', 'c2b', 1, ['type' => 'pp-cta', 'title' => 'Ready to Upgrade?', 'text' => 'Zero plugin bloat.', 'button_text' => 'Contact Us', 'button_link' => '/contact']),

            // Row 3: UABB Price Box + PowerPack Tabs + Testimonials + Contact Form
            'row3' => $mkNode('row3', 'row', null, 2, ['node_label' => 'Pricing & Contact', 'bg_type' => 'gradient']),
            'cg3'  => $mkNode('cg3', 'column-group', 'row3', 0, []),
            'c3'   => $mkNode('c3', 'column', 'cg3', 0, ['size' => 100]),
            'm7'   => $mkNode('m7', 'module', 'c3', 0, ['type' => 'uabb-price-box', 'pricing_columns' => [(object) ['title' => 'Growth', 'price' => '$49', 'duration' => '/mo', 'set_featured' => 'yes', 'features' => "Fast Hosting\nAGY Builder", 'btn_text' => 'Choose', 'btn_link' => '/buy']]]),
            'm8'   => $mkNode('m8', 'module', 'c3', 1, ['type' => 'pp-advanced-tabs', 'items' => [(object) ['label' => 'Speed', 'content' => 'Zero heavy runtime JS.']]]),
            'm9'   => $mkNode('m9', 'module', 'c3', 2, ['type' => 'pp-testimonials', 'testimonials' => [(object) ['testimonial' => 'Migrated in minutes!', 'title' => 'Maria Santos', 'subtitle' => 'Founder']]]),
            'm10'  => $mkNode('m10', 'module', 'c3', 3, ['type' => 'uabb-contact-form', 'form_title' => 'Get In Touch', 'btn_text' => 'Send']),
        ]);

        $bbOut = $converter->convert('Beaver Home', '', null, $bbSerialized);

        // 2. Elementor JSON test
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

        // 3. WPBakery shortcode test
        $vcSample = '[vc_row][vc_column][vc_column_text]<h2>Old WPBakery Heading</h2><p>Legacy copy here.</p>[/vc_column_text][vc_btn title="Contact Us" link="url:%2Fcontact|"][/vc_column][/vc_row]';
        $vcOut    = $converter->convert('Services', $vcSample);

        // 4. Gutenberg test
        $gbSample = '<!-- wp:heading --><h2>About Our Company</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Founded in 2015.</p><!-- /wp:paragraph -->';
        $gbOut    = $converter->convert('About', $gbSample);

        $bbWidgetTypes = [];
        foreach ($bbOut['sections'] as $sec) {
            foreach ($sec['columns'] as $col) {
                foreach ($col['widgets'] as $w) {
                    $bbWidgetTypes[] = $w['type'];
                }
            }
        }

        $vcJson = json_encode($vcOut, JSON_THROW_ON_ERROR);
        $bbOk   = $bbOut['source_format'] === 'beaver_builder+powerpack+uabb'
            && count($bbOut['sections']) === 3
            && $bbOut['sections'][0]['settings']['bg'] === 'dark'
            && count($bbOut['sections'][1]['columns']) === 2
            && in_array('heading', $bbWidgetTypes, true)
            && in_array('feature-grid', $bbWidgetTypes, true)
            && in_array('stats-counter', $bbWidgetTypes, true)
            && in_array('accordion', $bbWidgetTypes, true)
            && in_array('cta-banner', $bbWidgetTypes, true)
            && in_array('pricing-table', $bbWidgetTypes, true)
            && in_array('tabs', $bbWidgetTypes, true)
            && in_array('testimonial', $bbWidgetTypes, true)
            && in_array('contact-form', $bbWidgetTypes, true)
            && $bbOut['conversion_meta']['fallback_modules'] === [];

        $ok = $bbOk
            && $elOut['source_format'] === 'elementor'
            && count($elOut['sections'][0]['columns'][0]['widgets']) === 3
            && $vcOut['source_format'] === 'wpbakery'
            && !str_contains($vcJson, '[vc_')
            && $gbOut['source_format'] === 'gutenberg';

        echo json_encode([
            'self_test_passed'       => $ok,
            'beaver_source_format'   => $bbOut['source_format'],
            'beaver_sections'        => count($bbOut['sections']),
            'beaver_widget_types'    => array_values(array_unique($bbWidgetTypes)),
            'beaver_fallbacks'       => $bbOut['conversion_meta']['fallback_modules'],
            'elementor_widgets'      => count($elOut['sections'][0]['columns'][0]['widgets']),
            'wpbakery_clean'         => !str_contains($vcJson, '[vc_'),
            'gutenberg_widgets'      => count($gbOut['sections'][0]['columns'][0]['widgets']),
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

    global $wpdb;

    // Preload Beaver Builder global saved templates (fl-builder-template) keyed by _fl_builder_template_id
    $bbTemplates = [];
    $tplPosts    = \get_posts([
        'post_type'      => 'fl-builder-template',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
    ]);
    foreach ($tplPosts as $tp) {
        $globalId = trim((string) \get_post_meta($tp->ID, '_fl_builder_template_id', true));
        $tplData  = \get_post_meta($tp->ID, '_fl_builder_data', true);
        if ($globalId !== '' && !empty($tplData)) {
            $bbTemplates[$globalId] = $tplData;
        }
    }

    // Preload Ninja Forms titles if wp_nf3_forms table exists
    $formTitles = [];
    $nfTable    = $wpdb->prefix . 'nf3_forms';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $nfTable)) === $nfTable) {
        $nfRows = $wpdb->get_results("SELECT id, title FROM {$nfTable}", ARRAY_A);
        if (is_array($nfRows)) {
            foreach ($nfRows as $nfRow) {
                $formTitles[(string) $nfRow['id']] = (string) $nfRow['title'];
            }
        }
    }

    // Resolve CPT blog-posts grids (e.g., team_member grouped by category)
    $postQueryResolver = static function (array $modSettings): array {
        $pt = sanitize_key((string) ($modSettings['post_type'] ?? 'post'));
        if ($pt === '' || !post_type_exists($pt)) {
            return [];
        }
        $args = [
            'post_type'      => $pt,
            'post_status'    => 'publish',
            'posts_per_page' => max(1, min(50, (int) ($modSettings['posts_per_page'] ?? 24))),
            'orderby'        => 'menu_order title',
            'order'          => 'ASC',
        ];
        $taxKey = "tax_{$pt}_category";
        $rawCat = trim((string) ($modSettings[$taxKey] ?? $modSettings['tax_post_category'] ?? ''));
        if ($rawCat !== '') {
            $catIds = array_values(array_filter(array_map('intval', explode(',', $rawCat))));
            if ($catIds !== []) {
                $args['category__in'] = $catIds;
            }
        }
        $queried = \get_posts($args);
        $items   = [];
        foreach ($queried as $qp) {
            $role    = trim((string) \get_post_meta($qp->ID, 'job_title', true));
            $excerpt = trim(\wp_strip_all_tags((string) ($qp->post_excerpt ?: $qp->post_content)));
            $terms   = \wp_get_post_terms($qp->ID, 'category', ['fields' => 'names']);
            $catName = (is_array($terms) && $terms !== []) ? (string) $terms[0] : '';
            $desc    = $role !== '' ? $role : ($excerpt !== '' ? \wp_trim_words($excerpt, 18) : $catName);
            $imgUrl  = (string) (\get_the_post_thumbnail_url($qp->ID, 'medium') ?: '');
            $item    = [
                'icon'  => '👤',
                'title' => html_entity_decode((string) \get_the_title($qp), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'text'  => $desc,
            ];
            if ($imgUrl !== '') {
                $item['image'] = $imgUrl;
            }
            $items[] = $item;
        }
        return $items;
    };

    $converter->setWordPressContext($bbTemplates, $formTitles, $postQueryResolver);

    $posts   = \get_posts(['post_type' => ['page', 'post'], 'post_status' => 'publish', 'posts_per_page' => -1]);
    $summary = [];

    foreach ($posts as $post) {
        $bbEnabled = \get_post_meta($post->ID, '_fl_builder_enabled', true);
        $bbMeta    = $bbEnabled ? \get_post_meta($post->ID, '_fl_builder_data', true) : null;
        $elMeta    = \get_post_meta($post->ID, '_elementor_data', true);

        $layout = $converter->convert(
            (string) $post->post_title,
            (string) $post->post_content,
            is_string($elMeta) ? $elMeta : null,
            $bbMeta
        );

        if ($apply) {
            \update_post_meta($post->ID, '_agy_builder_layout', \wp_slash((string) \wp_json_encode($layout)));
        }

        $summary[] = [
            'post_id'          => $post->ID,
            'post_type'        => $post->post_type,
            'slug'             => $post->post_name,
            'source_format'    => $layout['source_format'],
            'sections'         => count($layout['sections']),
            'fallback_modules' => $layout['conversion_meta']['fallback_modules'],
            'applied'          => $apply,
        ];
    }

    echo json_encode(['mode' => $apply ? 'apply' : 'dry-run', 'migrated_items' => $summary], JSON_PRETTY_PRINT) . "\n";
}

<?php

declare(strict_types=1);

namespace AgyBuilder;

/**
 * Server-side JSON Layout -> Clean Semantic HTML5 Renderer.
 * Renders Elementor-style sections, columns, and 10 widgets with zero frontend JS bloat.
 */
final class Renderer
{
    /**
     * Render a full page layout array into semantic HTML.
     *
     * @param array<string, mixed> $layout
     */
    public static function renderLayout(array $layout): string
    {
        if (class_exists(ThemeBuilder::class)) {
            $layout = ThemeBuilder::expandGlobalSections(
                $layout,
                static fn (int $globalId): ?array => ThemeBuilder::loadGlobalSection($globalId)
            );
        }

        $sections = is_array($layout['sections'] ?? null) ? $layout['sections'] : [];
        if ($sections === []) {
            return '<div class="agy-empty-canvas"><p>This page has no sections yet. Open <strong>AGY Builder</strong> to start designing.</p></div>';
        }

        $html = '<div class="agy-page-root">';
        foreach ($sections as $section) {
            if (!is_array($section)) {
                continue;
            }
            $html .= self::renderSection($section);
        }
        $html .= '</div>';

        return $html;
    }

    /**
     * @param array<string, mixed> $section
     */
    private static function renderSection(array $section): string
    {
        $id       = esc_attr((string) ($section['id'] ?? 'sec'));
        $settings = is_array($section['settings'] ?? null) ? $section['settings'] : [];
        $bg       = preg_replace('/[^a-z0-9_-]/i', '', (string) ($settings['bg'] ?? 'surface'));
        $padding  = esc_attr((string) ($settings['padding'] ?? '64px 24px'));
        $maxWidth = esc_attr((string) ($settings['maxWidth'] ?? '1140px'));
        $anchor   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($settings['anchor'] ?? ''));
        $idAttr   = $anchor !== '' ? sprintf(' id="%s"', esc_attr($anchor)) : '';
        $columns  = is_array($section['columns'] ?? null) ? $section['columns'] : [];

        $colTemplate = [];
        foreach ($columns as $col) {
            $w             = max(10, min(100, (int) ($col['width'] ?? 100)));
            $colTemplate[] = $w . 'fr';
        }
        $gridCols = $colTemplate !== [] ? implode(' ', $colTemplate) : '1fr';

        $globalAttr = !empty($section['globalId'])
            ? sprintf(' data-agy-global-section="%d"', (int) $section['globalId'])
            : '';

        $out  = sprintf(
            '<section%s class="agy-section agy-bg-%s" data-agy-section="%s"%s style="--agy-sec-pad:%s;--agy-sec-max:%s;">',
            $idAttr,
            esc_attr($bg),
            $id,
            $globalAttr,
            $padding,
            $maxWidth
        );
        $out .= sprintf('<div class="agy-section-inner" style="--agy-grid-cols:%s;">', esc_attr($gridCols));

        foreach ($columns as $col) {
            if (!is_array($col)) {
                continue;
            }
            $colId   = esc_attr((string) ($col['id'] ?? 'col'));
            $widgets = is_array($col['widgets'] ?? null) ? $col['widgets'] : [];
            $out    .= sprintf('<div class="agy-column" data-agy-column="%s">', $colId);
            foreach ($widgets as $widget) {
                if (is_array($widget)) {
                    $out .= self::renderWidget($widget, $bg);
                }
            }
            $out .= '</div>';
        }

        $out .= '</div></section>';
        return $out;
    }

    /**
     * @param array<string, mixed> $widget
     */
    private static function renderWidget(array $widget, string $sectionBg = 'surface'): string
    {
        $id    = esc_attr((string) ($widget['id'] ?? 'w'));
        $type  = (string) ($widget['type'] ?? 'text');
        $s     = is_array($widget['settings'] ?? null) ? $widget['settings'] : [];
        $style = is_array($widget['style'] ?? null) ? $widget['style'] : [];

        $inlineParts = [];
        if (!empty($style['bgColor'])) {
            $inlineParts[] = 'background:' . esc_attr((string) $style['bgColor']);
        }
        if (!empty($style['textColor'])) {
            $inlineParts[] = 'color:' . esc_attr((string) $style['textColor']);
        }
        if (!empty($style['padding'])) {
            $inlineParts[] = 'padding:' . esc_attr((string) $style['padding']);
        }
        if (isset($style['borderRadius']) && $style['borderRadius'] !== '') {
            $inlineParts[] = 'border-radius:' . (int) $style['borderRadius'] . 'px';
        }
        $inlineAttr = $inlineParts !== [] ? ' style="' . implode(';', $inlineParts) . ';"' : '';
        $animClass  = !empty($style['animation']) && in_array($style['animation'], ['fade-up', 'zoom-in', 'slide-left'], true)
            ? ' agy-anim-' . esc_attr((string) $style['animation'])
            : '';

        $inner = match ($type) {
            'heading'        => self::widgetHeading($s, $sectionBg),
            'text'           => self::widgetText($s),
            'button'         => self::widgetButton($s),
            'image'          => self::widgetImage($s),
            'hero'           => self::widgetHero($s),
            'feature-grid'   => self::widgetFeatureGrid($s),
            'pricing-table'  => self::widgetPricingTable($s),
            'accordion'      => self::widgetAccordion($s),
            'testimonial'    => self::widgetTestimonial($s),
            'spacer-divider' => self::widgetSpacerDivider($s),
            'stats-counter'  => self::widgetStatsCounter($s),
            'cta-banner'     => self::widgetCtaBanner($s),
            'video-embed'    => self::widgetVideoEmbed($s),
            'contact-form'   => self::widgetContactForm($s, $id),
            'tabs'           => self::widgetTabs($s, $id),
            'site-logo'      => self::widgetSiteLogo($s),
            'nav-menu'       => self::widgetNavMenu($s),
            default          => self::widgetText($s),
        };

        return sprintf(
            '<div class="agy-widget agy-widget-%s%s" data-agy-widget="%s"%s>%s</div>',
            esc_attr($type),
            $animClass,
            $id,
            $inlineAttr,
            $inner
        );
    }

    /** @param array<string, mixed> $s */
    private static function widgetHeading(array $s, string $sectionBg = 'surface'): string
    {
        $allowedTags = ['h1', 'h2', 'h3', 'h4'];
        $tag         = in_array($s['tag'] ?? 'h2', $allowedTags, true) ? (string) $s['tag'] : 'h2';
        $align       = in_array($s['align'] ?? 'left', ['left', 'center', 'right'], true) ? (string) $s['align'] : 'left';
        $rawColor    = trim((string) ($s['color'] ?? ''));

        // Enforce WCAG AA contrast: strip near-white colors on light sections & near-black on dark sections
        if ($rawColor !== '' && self::hasPoorContrast($rawColor, $sectionBg === 'dark')) {
            $rawColor = '';
        }
        $color = $rawColor !== '' ? 'color:' . esc_attr($rawColor) . ';' : '';

        return sprintf(
            '<%1$s class="agy-heading agy-align-%2$s" style="%3$s">%4$s</%1$s>',
            $tag,
            $align,
            $color,
            esc_html((string) ($s['text'] ?? 'Heading'))
        );
    }

    private static function hasPoorContrast(string $hex, bool $darkBg): bool
    {
        $clean = ltrim(trim($hex), '#');
        if (strlen($clean) === 3) {
            $clean = $clean[0] . $clean[0] . $clean[1] . $clean[1] . $clean[2] . $clean[2];
        }
        if (strlen($clean) !== 6 || !ctype_xdigit($clean)) {
            return false;
        }
        $r   = hexdec(substr($clean, 0, 2));
        $g   = hexdec(substr($clean, 2, 2));
        $b   = hexdec(substr($clean, 4, 2));
        $lum = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255.0;
        return $darkBg ? ($lum < 0.25) : ($lum > 0.65);
    }

    /** @param array<string, mixed> $s */
    private static function widgetText(array $s): string
    {
        $align = in_array($s['align'] ?? 'left', ['left', 'center', 'right'], true) ? (string) $s['align'] : 'left';
        $raw   = (string) ($s['text'] ?? 'Add your content here.');

        // Execute registered active WordPress shortcodes safely; strip any unregistered legacy [shortcodes]
        if (str_contains($raw, '[') && function_exists('do_shortcode') && function_exists('shortcode_exists')) {
            $hasRegistered = false;
            if (preg_match_all('/\[([a-zA-Z0-9_-]+)/', $raw, $matches)) {
                foreach (array_unique($matches[1]) as $tag) {
                    if (shortcode_exists($tag)) {
                        $hasRegistered = true;
                        break;
                    }
                }
            }
            if ($hasRegistered) {
                $rendered = do_shortcode($raw);
                $rendered = (string) preg_replace('/\[\/?[a-zA-Z0-9_-]+(?:\s[^\]]*)?\]/', '', $rendered);
                return sprintf('<div class="agy-text agy-align-%s">%s</div>', $align, $rendered);
            }
            $raw = trim((string) preg_replace('/\[\/?[a-zA-Z0-9_-]+(?:\s[^\]]*)?\]/', '', $raw));
        }

        $safe = nl2br(esc_html($raw));
        // Auto-link emails (mailto:) and phone numbers (tel:) for improved UX/accessibility
        $safe = (string) preg_replace(
            '/\b([A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,})\b/',
            '<a href="mailto:$1">$1</a>',
            $safe
        );
        $safe = (string) preg_replace_callback(
            '/(?<!["\'>\d])(\+?\d[\d\s().-]{7,18}\d)(?!\d)/',
            static function (array $m): string {
                $display = $m[1];
                $digits  = preg_replace('/[^\d+]/', '', $display) ?? '';
                if (strlen(ltrim($digits, '+')) < 7 || strlen(ltrim($digits, '+')) > 15) {
                    return $display;
                }
                return sprintf('<a href="tel:%s">%s</a>', esc_attr($digits), $display);
            },
            $safe
        );

        return sprintf('<div class="agy-text agy-align-%s"><p>%s</p></div>', $align, $safe);
    }

    /** @param array<string, mixed> $s */
    private static function widgetButton(array $s): string
    {
        $label = esc_html((string) ($s['label'] ?? 'Click Here'));
        $url   = esc_url((string) ($s['url'] ?? '#'));
        $style = in_array($s['style'] ?? 'solid', ['solid', 'outline', 'ghost'], true) ? (string) $s['style'] : 'solid';
        $align = in_array($s['align'] ?? 'left', ['left', 'center', 'right'], true) ? (string) $s['align'] : 'left';

        return sprintf(
            '<div class="agy-btn-wrap agy-align-%s"><a class="agy-btn agy-btn-%s" href="%s">%s</a></div>',
            $align,
            $style,
            $url,
            $label
        );
    }

    /** @param array<string, mixed> $s */
    private static function widgetImage(array $s): string
    {
        $url     = esc_url((string) ($s['url'] ?? 'https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?w=1200&q=80'));
        $alt     = esc_attr((string) ($s['alt'] ?? 'Visual preview'));
        $caption = trim((string) ($s['caption'] ?? ''));

        $out = sprintf('<figure class="agy-image"><img src="%s" alt="%s" loading="lazy" />', $url, $alt);
        if ($caption !== '') {
            $out .= sprintf('<figcaption>%s</figcaption>', esc_html($caption));
        }
        $out .= '</figure>';
        return $out;
    }

    /** @param array<string, mixed> $s */
    private static function widgetHero(array $s): string
    {
        $align = in_array($s['align'] ?? 'center', ['left', 'center', 'right'], true) ? (string) $s['align'] : 'center';
        $badge = trim((string) ($s['badge'] ?? ''));
        $title = esc_html((string) ($s['title'] ?? 'Build Your Website Visually'));
        $sub   = esc_html((string) ($s['subtitle'] ?? ''));
        $pLbl  = trim((string) ($s['primaryLabel'] ?? 'Get Started'));
        $pUrl  = esc_url((string) ($s['primaryUrl'] ?? '#'));
        $sLbl  = trim((string) ($s['secondaryLabel'] ?? ''));
        $sUrl  = esc_url((string) ($s['secondaryUrl'] ?? '#'));

        $out = sprintf('<div class="agy-hero agy-align-%s">', $align);
        if ($badge !== '') {
            $out .= sprintf('<span class="agy-badge">%s</span>', esc_html($badge));
        }
        $out .= sprintf('<h1 class="agy-hero-title">%s</h1>', $title);
        if ($sub !== '') {
            $out .= sprintf('<p class="agy-hero-sub">%s</p>', $sub);
        }
        $out .= '<div class="agy-hero-actions">';
        if ($pLbl !== '') {
            $out .= sprintf('<a class="agy-btn agy-btn-solid" href="%s">%s</a>', $pUrl, esc_html($pLbl));
        }
        if ($sLbl !== '') {
            $out .= sprintf('<a class="agy-btn agy-btn-outline" href="%s">%s</a>', $sUrl, esc_html($sLbl));
        }
        $out .= '</div></div>';

        return $out;
    }

    /** @param array<string, mixed> $s */
    private static function widgetFeatureGrid(array $s): string
    {
        $cols  = max(1, min(4, (int) ($s['columns'] ?? 3)));
        $items = is_array($s['items'] ?? null) ? $s['items'] : [];

        $out = sprintf('<div class="agy-feature-grid" style="--agy-cards-cols:%d;">', $cols);
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $out .= '<article class="agy-feature-card">';
            if (!empty($item['image'])) {
                $out .= sprintf(
                    '<img class="agy-feature-avatar" src="%s" alt="%s" loading="lazy" />',
                    esc_url((string) $item['image']),
                    esc_attr((string) ($item['title'] ?? ''))
                );
            } else {
                $out .= sprintf('<div class="agy-feature-icon">%s</div>', esc_html((string) ($item['icon'] ?? '✦')));
            }
            $out .= sprintf('<h3>%s</h3>', esc_html((string) ($item['title'] ?? 'Feature')));
            $out .= sprintf('<p>%s</p>', esc_html((string) ($item['text'] ?? '')));
            $out .= '</article>';
        }
        $out .= '</div>';

        return $out;
    }

    /** @param array<string, mixed> $s */
    private static function widgetPricingTable(array $s): string
    {
        $plans = is_array($s['plans'] ?? null) ? $s['plans'] : [];
        $out   = '<div class="agy-pricing-grid">';

        foreach ($plans as $plan) {
            if (!is_array($plan)) {
                continue;
            }
            $featured = !empty($plan['featured']) ? ' is-featured' : '';
            $out     .= sprintf('<article class="agy-pricing-card%s">', $featured);
            if ($featured !== '') {
                $out .= '<span class="agy-plan-tag">Most Popular</span>';
            }
            $out .= sprintf('<h3>%s</h3>', esc_html((string) ($plan['name'] ?? 'Plan')));
            $out .= sprintf(
                '<div class="agy-plan-price"><strong>%s</strong><span>%s</span></div>',
                esc_html((string) ($plan['price'] ?? '$0')),
                esc_html((string) ($plan['period'] ?? '/mo'))
            );
            $out .= '<ul class="agy-plan-features">';
            foreach ((array) ($plan['features'] ?? []) as $feat) {
                $out .= sprintf('<li>✓ %s</li>', esc_html((string) $feat));
            }
            $out .= '</ul>';
            $out .= sprintf(
                '<a class="agy-btn %s" href="%s">%s</a>',
                $featured !== '' ? 'agy-btn-solid' : 'agy-btn-outline',
                esc_url((string) ($plan['url'] ?? '#')),
                esc_html((string) ($plan['cta'] ?? 'Choose Plan'))
            );
            $out .= '</article>';
        }

        $out .= '</div>';
        return $out;
    }

    /** @param array<string, mixed> $s */
    private static function widgetAccordion(array $s): string
    {
        $items = is_array($s['items'] ?? null) ? $s['items'] : [];
        $out   = '<div class="agy-accordion">';
        foreach ($items as $i => $item) {
            if (!is_array($item)) {
                continue;
            }
            $open = $i === 0 ? ' open' : '';
            $out .= sprintf(
                '<details class="agy-acc-item"%s><summary>%s</summary><div class="agy-acc-body"><p>%s</p></div></details>',
                $open,
                esc_html((string) ($item['question'] ?? 'Question')),
                esc_html((string) ($item['answer'] ?? ''))
            );
        }
        $out .= '</div>';
        return $out;
    }

    /** @param array<string, mixed> $s */
    private static function widgetTestimonial(array $s): string
    {
        $rating = max(1, min(5, (int) ($s['rating'] ?? 5)));
        $stars  = str_repeat('★', $rating) . str_repeat('☆', 5 - $rating);

        return sprintf(
            '<blockquote class="agy-testimonial"><div class="agy-stars" aria-label="%d out of 5 stars">%s</div><p>“%s”</p><footer><strong>%s</strong><span>%s</span></footer></blockquote>',
            $rating,
            $stars,
            esc_html((string) ($s['quote'] ?? '')),
            esc_html((string) ($s['author'] ?? 'Customer')),
            esc_html((string) ($s['role'] ?? ''))
        );
    }

    /** @param array<string, mixed> $s */
    private static function widgetSpacerDivider(array $s): string
    {
        $height  = max(8, min(200, (int) ($s['height'] ?? 32)));
        $divider = !empty($s['showDivider']);
        return sprintf(
            '<div class="agy-spacer" style="height:%dpx;">%s</div>',
            $height,
            $divider ? '<hr class="agy-divider" />' : ''
        );
    }

    /** @param array<string, mixed> $s */
    private static function widgetStatsCounter(array $s): string
    {
        $items = is_array($s['items'] ?? null) ? $s['items'] : [];
        $out   = '<div class="agy-stats-grid">';
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $out .= '<div class="agy-stat-card">';
            $out .= sprintf('<strong class="agy-stat-value">%s</strong>', esc_html((string) ($item['value'] ?? '0')));
            $out .= sprintf('<span class="agy-stat-label">%s</span>', esc_html((string) ($item['label'] ?? 'Metric')));
            $out .= '</div>';
        }
        $out .= '</div>';
        return $out;
    }

    /** @param array<string, mixed> $s */
    private static function widgetCtaBanner(array $s): string
    {
        $title    = esc_html((string) ($s['title'] ?? 'Ready to get started?'));
        $subtitle = esc_html((string) ($s['subtitle'] ?? ''));
        $ctaLabel = esc_html((string) ($s['ctaLabel'] ?? 'Get Started'));
        $ctaUrl   = esc_url((string) ($s['ctaUrl'] ?? '#'));

        return sprintf(
            '<div class="agy-cta-banner"><div class="agy-cta-copy"><h2>%s</h2>%s</div><a class="agy-btn agy-btn-solid" href="%s">%s</a></div>',
            $title,
            $subtitle !== '' ? '<p>' . $subtitle . '</p>' : '',
            $ctaUrl,
            $ctaLabel
        );
    }

    /** @param array<string, mixed> $s */
    private static function widgetVideoEmbed(array $s): string
    {
        $rawUrl = trim((string) ($s['url'] ?? ''));
        $title  = esc_attr((string) ($s['title'] ?? 'Embedded Video'));

        if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/)([A-Za-z0-9_-]{6,})/', $rawUrl, $m)) {
            $embedUrl = 'https://www.youtube-nocookie.com/embed/' . $m[1];
            return sprintf(
                '<div class="agy-video-wrap"><iframe src="%s" title="%s" loading="lazy" allowfullscreen></iframe></div>',
                esc_url($embedUrl),
                $title
            );
        }

        if ($rawUrl !== '' && str_ends_with(strtolower($rawUrl), '.mp4')) {
            return sprintf(
                '<div class="agy-video-wrap"><video controls preload="metadata" src="%s"></video></div>',
                esc_url($rawUrl)
            );
        }

        return '<div class="agy-video-wrap agy-video-placeholder"><span>▶ Add a YouTube or MP4 video URL in the Inspector</span></div>';
    }

    /** @param array<string, mixed> $s */
    private static function widgetContactForm(array $s, string $widgetId): string
    {
        $title       = esc_html((string) ($s['title'] ?? 'Send us a message'));
        $subtitle    = trim((string) ($s['subtitle'] ?? ''));
        $submitLabel = esc_html((string) ($s['submitLabel'] ?? 'Send Message'));
        $formId      = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($s['formId'] ?? '')) ?: $widgetId;
        $anchor      = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($s['anchor'] ?? ''));
        $idAttr      = $anchor !== '' ? sprintf(' id="%s"', esc_attr($anchor)) : '';
        $endpoint    = esc_url(function_exists('rest_url') ? rest_url(RestController::NAMESPACE . '/form-submit') : '/wp-json/agy-builder/v1/form-submit');
        $subHtml     = $subtitle !== '' ? sprintf('<p class="agy-form-subtitle">%s</p>', esc_html($subtitle)) : '';

        return sprintf(
            '<form%1$s class="agy-contact-form" data-agy-form="%2$s" action="%3$s" method="post">' .
            '<h3>%4$s</h3>%5$s' .
            '<input type="hidden" name="form_id" value="%2$s" />' .
            '<input type="text" name="website_hp" value="" tabindex="-1" autocomplete="off" style="display:none;" aria-hidden="true" />' .
            '<div class="agy-form-row"><label>Name<input type="text" name="name" required placeholder="Your name" /></label>' .
            '<label>Email<input type="email" name="email" required placeholder="you@example.com" /></label></div>' .
            '<label>Message<textarea name="message" rows="4" required placeholder="How can we help?"></textarea></label>' .
            '<button type="submit" class="agy-btn agy-btn-solid">%6$s</button>' .
            '<p class="agy-form-status" role="status" aria-live="polite"></p>' .
            '</form>',
            $idAttr,
            esc_attr($formId),
            $endpoint,
            $title,
            $subHtml,
            $submitLabel
        );
    }

    /** @param array<string, mixed> $s */
    private static function widgetTabs(array $s, string $widgetId): string
    {
        $items = is_array($s['items'] ?? null) ? $s['items'] : [];
        if ($items === []) {
            return '';
        }

        $out = sprintf('<div class="agy-tabs-widget" data-agy-tabs="%s">', esc_attr($widgetId));
        $out .= '<div class="agy-tabs-list" role="tablist">';
        foreach ($items as $i => $item) {
            $active = $i === 0 ? ' is-active' : '';
            $sel    = $i === 0 ? 'true' : 'false';
            $out   .= sprintf(
                '<button type="button" role="tab" class="agy-tabs-trigger%s" aria-selected="%s" data-tab-idx="%d">%s</button>',
                $active,
                $sel,
                $i,
                esc_html((string) ($item['label'] ?? 'Tab'))
            );
        }
        $out .= '</div>';

        foreach ($items as $i => $item) {
            $hidden = $i === 0 ? '' : ' hidden';
            $out   .= sprintf(
                '<div class="agy-tabs-panel" role="tabpanel" data-panel-idx="%d"%s><p>%s</p></div>',
                $i,
                $hidden,
                nl2br(esc_html((string) ($item['content'] ?? '')))
            );
        }
        $out .= '</div>';

        return $out;
    }

    /** @param array<string, mixed> $s */
    private static function widgetSiteLogo(array $s): string
    {
        $align     = in_array((string) ($s['align'] ?? 'left'), ['left', 'center', 'right'], true) ? (string) $s['align'] : 'left';
        $maxHeight = max(20, min(140, (int) ($s['maxHeight'] ?? 36)));
        $imageUrl  = trim((string) ($s['imageUrl'] ?? ''));
        $homeUrl   = function_exists('home_url') ? (string) \home_url('/') : '/';
        $siteName  = trim((string) ($s['text'] ?? ''));
        if ($siteName === '') {
            $siteName = function_exists('get_bloginfo') ? (string) \get_bloginfo('name') : 'WordPress AGY';
        }

        $escUrl  = static fn (string $u): string => function_exists('esc_url') ? \esc_url($u) : htmlspecialchars($u, ENT_QUOTES, 'UTF-8');
        $escAttr = static fn (string $v): string => function_exists('esc_attr') ? \esc_attr($v) : htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $escHtml = static fn (string $v): string => function_exists('esc_html') ? \esc_html($v) : htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        if ($imageUrl !== '') {
            $inner = sprintf(
                '<img src="%s" alt="%s" class="agy-site-logo-img" style="max-height:%dpx;width:auto;" />',
                $escUrl($imageUrl),
                $escAttr($siteName),
                $maxHeight
            );
        } else {
            $inner = sprintf(
                '<span class="agy-brand-dot" aria-hidden="true">✦</span><span>%s</span>',
                $escHtml($siteName)
            );
        }

        return sprintf(
            '<div class="agy-site-logo agy-align-%s"><a class="agy-brand" href="%s">%s</a></div>',
            $escAttr($align),
            $escUrl($homeUrl),
            $inner
        );
    }

    /** @param array<string, mixed> $s */
    private static function widgetNavMenu(array $s): string
    {
        $location = in_array((string) ($s['location'] ?? 'primary'), ['primary', 'footer'], true) ? (string) $s['location'] : 'primary';
        $layout   = ($s['layout'] ?? 'horizontal') === 'vertical' ? 'vertical' : 'horizontal';
        $align    = in_array((string) ($s['align'] ?? 'left'), ['left', 'center', 'right'], true) ? (string) $s['align'] : 'left';
        $escAttr  = static fn (string $v): string => function_exists('esc_attr') ? \esc_attr($v) : htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $escUrl   = static fn (string $u): string => function_exists('esc_url') ? \esc_url($u) : htmlspecialchars($u, ENT_QUOTES, 'UTF-8');

        $menuHtml = '';
        if (function_exists('has_nav_menu') && function_exists('wp_nav_menu') && \has_nav_menu($location)) {
            $menuHtml = (string) \wp_nav_menu([
                'theme_location' => $location,
                'container'      => false,
                'menu_class'     => 'agy-tb-nav-list',
                'depth'          => $layout === 'vertical' ? 1 : 2,
                'echo'           => false,
                'fallback_cb'    => false,
            ]);
        }

        if ($menuHtml === '') {
            $home = function_exists('home_url') ? (string) \home_url('/') : '/';
            $menuHtml = sprintf(
                '<ul class="agy-tb-nav-list"><li><a href="%s">Home</a></li><li><a href="%sabout/">About</a></li><li><a href="%scontact/">Contact</a></li></ul>',
                $escUrl($home),
                $escUrl($home),
                $escUrl($home)
            );
        }

        return sprintf(
            '<nav class="agy-tb-nav agy-tb-nav-%s agy-align-%s" aria-label="%s">%s</nav>',
            $escAttr($layout),
            $escAttr($align),
            $escAttr(ucfirst($location) . ' Navigation'),
            $menuHtml
        );
    }
}

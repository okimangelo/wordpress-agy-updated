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
        $columns  = is_array($section['columns'] ?? null) ? $section['columns'] : [];

        $colTemplate = [];
        foreach ($columns as $col) {
            $w             = max(10, min(100, (int) ($col['width'] ?? 100)));
            $colTemplate[] = $w . 'fr';
        }
        $gridCols = $colTemplate !== [] ? implode(' ', $colTemplate) : '1fr';

        $out  = sprintf(
            '<section class="agy-section agy-bg-%s" data-agy-section="%s" style="--agy-sec-pad:%s;--agy-sec-max:%s;">',
            esc_attr($bg),
            $id,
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
                    $out .= self::renderWidget($widget);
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
    private static function renderWidget(array $widget): string
    {
        $id   = esc_attr((string) ($widget['id'] ?? 'w'));
        $type = (string) ($widget['type'] ?? 'text');
        $s    = is_array($widget['settings'] ?? null) ? $widget['settings'] : [];

        $inner = match ($type) {
            'heading'        => self::widgetHeading($s),
            'text'           => self::widgetText($s),
            'button'         => self::widgetButton($s),
            'image'          => self::widgetImage($s),
            'hero'           => self::widgetHero($s),
            'feature-grid'   => self::widgetFeatureGrid($s),
            'pricing-table'  => self::widgetPricingTable($s),
            'accordion'      => self::widgetAccordion($s),
            'testimonial'    => self::widgetTestimonial($s),
            'spacer-divider' => self::widgetSpacerDivider($s),
            default          => self::widgetText($s),
        };

        return sprintf('<div class="agy-widget agy-widget-%s" data-agy-widget="%s">%s</div>', esc_attr($type), $id, $inner);
    }

    /** @param array<string, mixed> $s */
    private static function widgetHeading(array $s): string
    {
        $allowedTags = ['h1', 'h2', 'h3', 'h4'];
        $tag         = in_array($s['tag'] ?? 'h2', $allowedTags, true) ? (string) $s['tag'] : 'h2';
        $align       = in_array($s['align'] ?? 'left', ['left', 'center', 'right'], true) ? (string) $s['align'] : 'left';
        $color       = !empty($s['color']) ? 'color:' . esc_attr((string) $s['color']) . ';' : '';

        return sprintf(
            '<%1$s class="agy-heading agy-align-%2$s" style="%3$s">%4$s</%1$s>',
            $tag,
            $align,
            $color,
            esc_html((string) ($s['text'] ?? 'Heading'))
        );
    }

    /** @param array<string, mixed> $s */
    private static function widgetText(array $s): string
    {
        $align = in_array($s['align'] ?? 'left', ['left', 'center', 'right'], true) ? (string) $s['align'] : 'left';
        return sprintf(
            '<div class="agy-text agy-align-%s"><p>%s</p></div>',
            $align,
            nl2br(esc_html((string) ($s['text'] ?? 'Add your content here.')))
        );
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
            $out .= sprintf('<div class="agy-feature-icon">%s</div>', esc_html((string) ($item['icon'] ?? '✦')));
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
}

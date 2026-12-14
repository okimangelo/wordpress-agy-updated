<?php

declare(strict_types=1);

namespace AgyBuilder;

/**
 * Beaver Builder-style WordPress Customizer for AGY Builder Theme.
 *
 * Panels:
 *  - General (Layout, Background, Accent Color, Headings H1–H6, Text/Body, Buttons)
 *  - Header (Header Layout, Sticky, Brand, Colors, CTA)
 *  - Footer (Footer Colors & Copyright Text)
 *  - Code (Custom CSS, Head Code, Footer Code)
 *
 * Features:
 *  - Curated Google Fonts catalog with dynamic single-request Google Fonts CSS2 loading
 *  - Full H1–H6 and Body typography controls (font family, weight, size, line-height, transform, letter-spacing, color)
 *  - Two-way option storage in `agy_builder_globals` so Customizer and AGY Builder stay in sync
 */
final class Customizer
{
    public const OPTION_NAME = RestController::GLOBALS_OPT;

    /**
     * Curated Google Fonts catalog (+ System UI) mapped to category & fallback stack.
     *
     * @return array<string, array{label: string, category: string, fallback: string}>
     */
    public static function googleFonts(): array
    {
        return [
            'System UI'         => ['label' => 'System UI (Default — No External Request)', 'category' => 'system', 'fallback' => 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif'],
            // Sans-Serif
            'Plus Jakarta Sans' => ['label' => 'Plus Jakarta Sans (Sans)', 'category' => 'sans-serif', 'fallback' => 'system-ui, sans-serif'],
            'Inter'             => ['label' => 'Inter (Sans)', 'category' => 'sans-serif', 'fallback' => 'system-ui, sans-serif'],
            'Roboto'            => ['label' => 'Roboto (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Open Sans'         => ['label' => 'Open Sans (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Lato'              => ['label' => 'Lato (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Montserrat'        => ['label' => 'Montserrat (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Poppins'           => ['label' => 'Poppins (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'DM Sans'           => ['label' => 'DM Sans (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Nunito'            => ['label' => 'Nunito (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Work Sans'         => ['label' => 'Work Sans (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Manrope'           => ['label' => 'Manrope (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Outfit'            => ['label' => 'Outfit (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Figtree'           => ['label' => 'Figtree (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Raleway'           => ['label' => 'Raleway (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Source Sans 3'     => ['label' => 'Source Sans 3 (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Rubik'             => ['label' => 'Rubik (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Mulish'            => ['label' => 'Mulish (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Space Grotesk'     => ['label' => 'Space Grotesk (Sans)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            // Serif
            'Playfair Display'  => ['label' => 'Playfair Display (Serif)', 'category' => 'serif', 'fallback' => 'Georgia, serif'],
            'Merriweather'      => ['label' => 'Merriweather (Serif)', 'category' => 'serif', 'fallback' => 'Georgia, serif'],
            'Lora'              => ['label' => 'Lora (Serif)', 'category' => 'serif', 'fallback' => 'Georgia, serif'],
            'PT Serif'          => ['label' => 'PT Serif (Serif)', 'category' => 'serif', 'fallback' => 'Georgia, serif'],
            'Libre Baskerville' => ['label' => 'Libre Baskerville (Serif)', 'category' => 'serif', 'fallback' => 'Georgia, serif'],
            'Cormorant Garamond'=> ['label' => 'Cormorant Garamond (Serif)', 'category' => 'serif', 'fallback' => 'Georgia, serif'],
            'Crimson Pro'       => ['label' => 'Crimson Pro (Serif)', 'category' => 'serif', 'fallback' => 'Georgia, serif'],
            'Source Serif 4'    => ['label' => 'Source Serif 4 (Serif)', 'category' => 'serif', 'fallback' => 'Georgia, serif'],
            // Display & Monospace
            'Oswald'            => ['label' => 'Oswald (Display)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Bebas Neue'        => ['label' => 'Bebas Neue (Display)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'Syne'              => ['label' => 'Syne (Display)', 'category' => 'sans-serif', 'fallback' => 'sans-serif'],
            'JetBrains Mono'    => ['label' => 'JetBrains Mono (Mono)', 'category' => 'monospace', 'fallback' => 'ui-monospace, monospace'],
            'Fira Code'         => ['label' => 'Fira Code (Mono)', 'category' => 'monospace', 'fallback' => 'ui-monospace, monospace'],
        ];
    }

    /**
     * Font choices array suitable for WP_Customize_Control select dropdowns.
     *
     * @return array<string, string>
     */
    public static function fontChoices(): array
    {
        $choices = [];
        foreach (self::googleFonts() as $name => $meta) {
            $choices[$name] = $meta['label'];
        }
        return $choices;
    }

    /**
     * Resolve a font name into a full CSS font-family stack.
     */
    public static function cssFontStack(string $fontName): string
    {
        $catalog = self::googleFonts();
        if ($fontName === '' || $fontName === 'System UI' || !isset($catalog[$fontName])) {
            return $catalog['System UI']['fallback'];
        }
        return sprintf('"%s", %s', $fontName, $catalog[$fontName]['fallback']);
    }

    /**
     * Build a single optimized Google Fonts CSS2 stylesheet URL for the active body & heading fonts.
     * Returns null when only System UI is selected.
     *
     * @param array<string, mixed> $globals
     */
    public static function buildGoogleFontsUrl(array $globals): ?string
    {
        $catalog = self::googleFonts();
        $needed  = [];

        $bodyFont    = (string) ($globals['bodyFont'] ?? 'Plus Jakarta Sans');
        $headingFont = (string) ($globals['headingFont'] ?? 'Plus Jakarta Sans');
        $bodyWt      = (int) ($globals['bodyWeight'] ?? 400);
        $headWt      = (int) ($globals['headingWeight'] ?? 700);

        $register = static function (string $font, array $weights) use ($catalog, &$needed): void {
            if ($font === '' || $font === 'System UI' || !isset($catalog[$font])) {
                return;
            }
            if (!isset($needed[$font])) {
                $needed[$font] = [];
            }
            foreach ($weights as $w) {
                $w = max(300, min(900, (int) $w));
                $needed[$font][$w] = $w;
            }
        };

        $register($bodyFont, [$bodyWt, 400, 600, 700]);
        $register($headingFont, [$headWt, 600, 700]);

        if ($needed === []) {
            return null;
        }

        $families = [];
        foreach ($needed as $family => $weights) {
            sort($weights);
            // Bebas Neue only ships 400 weight on Google Fonts
            if ($family === 'Bebas Neue') {
                $families[] = 'family=' . rawurlencode($family);
                continue;
            }
            $families[] = 'family=' . str_replace('%20', '+', rawurlencode($family)) . ':wght@' . implode(';', $weights);
        }

        return 'https://fonts.googleapis.com/css2?' . implode('&', $families) . '&display=swap';
    }

    /**
     * Compile all Customizer & Global Design System settings into CSS custom properties + typography rules.
     *
     * @param array<string, mixed> $g
     */
    public static function buildCss(array $g): string
    {
        $bodyStack    = self::cssFontStack((string) ($g['bodyFont'] ?? 'Plus Jakarta Sans'));
        $headingStack = self::cssFontStack((string) ($g['headingFont'] ?? 'Plus Jakarta Sans'));

        $bodySize   = max(12, min(26, (int) ($g['bodySize'] ?? 16)));
        $bodyWeight = (string) ($g['bodyWeight'] ?? '400');
        $bodyLh     = max(1.1, min(2.4, (float) ($g['bodyLineHeight'] ?? 1.65)));

        $headWeight    = (string) ($g['headingWeight'] ?? '700');
        $headLh        = max(1.0, min(2.0, (float) ($g['headingLineHeight'] ?? 1.2)));
        $headTransform = in_array((string) ($g['headingTransform'] ?? 'none'), ['none', 'uppercase', 'capitalize', 'lowercase'], true)
            ? (string) $g['headingTransform']
            : 'none';
        $headLs        = max(-0.08, min(0.25, (float) ($g['headingLetterSpacing'] ?? -0.02)));

        $h1 = max(20, min(96, (int) ($g['h1Size'] ?? 48)));
        $h2 = max(18, min(72, (int) ($g['h2Size'] ?? 36)));
        $h3 = max(16, min(56, (int) ($g['h3Size'] ?? 28)));
        $h4 = max(14, min(44, (int) ($g['h4Size'] ?? 22)));
        $h5 = max(13, min(36, (int) ($g['h5Size'] ?? 18)));
        $h6 = max(12, min(28, (int) ($g['h6Size'] ?? 15)));

        $primary   = self::safeColor((string) ($g['primaryColor'] ?? '#4f46e5'), '#4f46e5');
        $accent    = self::safeColor((string) ($g['accentColor'] ?? '#0ea5e9'), '#0ea5e9');
        $radius    = max(0, min(32, (int) ($g['borderRadius'] ?? 12)));
        $container = max(760, min(1600, (int) ($g['containerMax'] ?? 1140)));
        $btnRadius = max(0, min(50, (int) ($g['btnRadius'] ?? 10)));
        $btnText   = self::safeColor((string) ($g['btnTextColor'] ?? '#ffffff'), '#ffffff');

        $vars = [
            "--agy-primary:{$primary}",
            "--agy-accent:{$accent}",
            "--agy-font:{$bodyStack}",
            "--agy-font-body:{$bodyStack}",
            "--agy-font-heading:{$headingStack}",
            "--agy-body-size:{$bodySize}px",
            "--agy-body-weight:{$bodyWeight}",
            "--agy-body-lh:{$bodyLh}",
            "--agy-heading-weight:{$headWeight}",
            "--agy-heading-lh:{$headLh}",
            "--agy-heading-transform:{$headTransform}",
            "--agy-heading-ls:{$headLs}em",
            "--agy-h1-size:{$h1}px",
            "--agy-h2-size:{$h2}px",
            "--agy-h3-size:{$h3}px",
            "--agy-h4-size:{$h4}px",
            "--agy-h5-size:{$h5}px",
            "--agy-h6-size:{$h6}px",
            "--agy-radius:{$radius}px",
            "--agy-container:{$container}px",
            "--agy-btn-radius:{$btnRadius}px",
            "--agy-btn-color:{$btnText}",
        ];

        $optVars = [
            'bgColor'         => '--agy-bg',
            'surfaceColor'    => '--agy-surface',
            'bodyColor'       => '--agy-text',
            'headingColor'    => '--agy-heading-color',
            'linkColor'       => '--agy-link-color',
            'btnBgColor'      => '--agy-btn-bg',
            'headerBgColor'   => '--agy-header-bg',
            'headerTextColor' => '--agy-header-color',
            'footerBgColor'   => '--agy-footer-bg',
            'footerTextColor' => '--agy-footer-color',
        ];
        foreach ($optVars as $key => $cssVar) {
            $hex = self::safeColor((string) ($g[$key] ?? ''), '');
            if ($hex !== '') {
                $vars[] = "{$cssVar}:{$hex}";
            }
        }

        $rules = [
            ':root{' . implode(';', $vars) . ';}',
            'body{font-family:var(--agy-font-body);font-size:var(--agy-body-size);font-weight:var(--agy-body-weight);line-height:var(--agy-body-lh);}',
            'h1,h2,h3,h4,h5,h6,.agy-heading,.agy-hero-title{font-family:var(--agy-font-heading);font-weight:var(--agy-heading-weight);line-height:var(--agy-heading-lh);text-transform:var(--agy-heading-transform);letter-spacing:var(--agy-heading-ls);color:var(--agy-heading-color,var(--agy-text));}',
            'h1,.agy-hero-title{font-size:clamp(calc(var(--agy-h1-size) * 0.68),4.5vw,var(--agy-h1-size));}',
            'h2{font-size:clamp(calc(var(--agy-h2-size) * 0.76),3.2vw,var(--agy-h2-size));}',
            'h3{font-size:clamp(calc(var(--agy-h3-size) * 0.82),2.4vw,var(--agy-h3-size));}',
            'h4{font-size:var(--agy-h4-size);}',
            'h5{font-size:var(--agy-h5-size);}',
            'h6{font-size:var(--agy-h6-size);}',
            '.agy-btn{border-radius:var(--agy-btn-radius);}',
            '.agy-btn-solid{background:var(--agy-btn-bg,var(--agy-primary));color:var(--agy-btn-color,#ffffff);}',
        ];

        if (!empty($g['linkColor'])) {
            $rules[] = 'main a:not(.agy-btn){color:var(--agy-link-color);}';
        }
        if (!empty($g['headerBgColor'])) {
            $rules[] = '.agy-site-header{background:var(--agy-header-bg);}';
        }
        if (!empty($g['headerTextColor'])) {
            $rules[] = '.agy-site-header,.agy-site-header a{color:var(--agy-header-color);}';
        }
        if (array_key_exists('headerSticky', $g) && !$g['headerSticky']) {
            $rules[] = '.agy-site-header{position:relative;}';
        }
        if (!empty($g['footerBgColor'])) {
            $rules[] = '.agy-site-footer{background:var(--agy-footer-bg);}';
        }
        if (!empty($g['footerTextColor'])) {
            $rules[] = '.agy-site-footer,.agy-site-footer a{color:var(--agy-footer-color);}';
        }
        if (($g['layoutWidth'] ?? 'full') === 'boxed') {
            $rules[] = 'body:not(.agy-builder-active) .agy-site-main{max-width:var(--agy-container);margin-inline:auto;background:var(--agy-surface);box-shadow:var(--agy-shadow);}';
        }
        if (!empty($g['customCss'])) {
            $rules[] = (string) $g['customCss'];
        }

        return implode("\n", $rules);
    }

    /**
     * Register Beaver Builder-style Panels, Sections, Settings & Controls in WordPress Customizer.
     */
    public static function register(\WP_Customize_Manager $wp_customize): void
    {
        $defaults = RestController::defaultGlobals();
        $fonts    = self::fontChoices();
        $weights  = [
            '300' => '300 — Light',
            '400' => '400 — Regular',
            '500' => '500 — Medium',
            '600' => '600 — Semi Bold',
            '700' => '700 — Bold',
            '800' => '800 — Extra Bold',
            '900' => '900 — Black',
        ];
        $transforms = [
            'none'       => 'None (Default)',
            'uppercase'  => 'UPPERCASE',
            'capitalize' => 'Capitalize',
            'lowercase'  => 'lowercase',
        ];

        // ── Panels (Beaver Builder Theme Hierarchy) ──────────────────────────
        $wp_customize->add_panel('agy_general_panel', [
            'title'       => __('General', 'agy-builder'),
            'description' => __('Layout, backgrounds, brand accent colors, Google Fonts, H1–H6 headings, body text, and buttons.', 'agy-builder'),
            'priority'    => 10,
        ]);
        $wp_customize->add_panel('agy_header_panel', [
            'title'       => __('Header', 'agy-builder'),
            'description' => __('Header layout, sticky behavior, brand title, colors, and CTA button.', 'agy-builder'),
            'priority'    => 20,
        ]);
        $wp_customize->add_panel('agy_footer_panel', [
            'title'       => __('Footer', 'agy-builder'),
            'description' => __('Footer colors and copyright text.', 'agy-builder'),
            'priority'    => 30,
        ]);
        $wp_customize->add_panel('agy_code_panel', [
            'title'       => __('Code', 'agy-builder'),
            'description' => __('Global Custom CSS, Head scripts, and Footer scripts.', 'agy-builder'),
            'priority'    => 40,
        ]);

        // ── General → Layout ─────────────────────────────────────────────────
        $wp_customize->add_section('agy_general_layout', [
            'title'    => __('Layout', 'agy-builder'),
            'panel'    => 'agy_general_panel',
            'priority' => 10,
        ]);
        self::addOption($wp_customize, 'layoutWidth', $defaults['layoutWidth'], 'sanitize_text_field');
        $wp_customize->add_control(self::settingId('layoutWidth'), [
            'label'   => __('Layout Width', 'agy-builder'),
            'section' => 'agy_general_layout',
            'type'    => 'select',
            'choices' => ['full' => 'Full Width', 'boxed' => 'Boxed'],
        ]);
        self::addOption($wp_customize, 'containerMax', $defaults['containerMax'], 'absint');
        $wp_customize->add_control(self::settingId('containerMax'), [
            'label'       => __('Content Max Width (px)', 'agy-builder'),
            'section'     => 'agy_general_layout',
            'type'        => 'number',
            'input_attrs' => ['min' => 760, 'max' => 1600, 'step' => 10],
        ]);
        self::addOption($wp_customize, 'borderRadius', $defaults['borderRadius'], 'absint');
        $wp_customize->add_control(self::settingId('borderRadius'), [
            'label'       => __('Global Border Radius (px)', 'agy-builder'),
            'section'     => 'agy_general_layout',
            'type'        => 'number',
            'input_attrs' => ['min' => 0, 'max' => 32, 'step' => 1],
        ]);
        self::addOption($wp_customize, 'colorScheme', $defaults['colorScheme'], 'sanitize_text_field', 'refresh');
        $wp_customize->add_control(self::settingId('colorScheme'), [
            'label'   => __('Color Scheme', 'agy-builder'),
            'section' => 'agy_general_layout',
            'type'    => 'select',
            'choices' => ['light dark' => 'System (Auto)', 'light' => 'Light', 'dark' => 'Dark'],
        ]);

        // ── General → Background ─────────────────────────────────────────────
        $wp_customize->add_section('agy_general_bg', [
            'title'    => __('Background', 'agy-builder'),
            'panel'    => 'agy_general_panel',
            'priority' => 20,
        ]);
        self::addColor($wp_customize, 'bgColor', __('Page Background Color', 'agy-builder'), 'agy_general_bg', (string) $defaults['bgColor']);
        self::addColor($wp_customize, 'surfaceColor', __('Card / Surface Background Color', 'agy-builder'), 'agy_general_bg', (string) $defaults['surfaceColor']);

        // ── General → Accent Color ───────────────────────────────────────────
        $wp_customize->add_section('agy_general_accent', [
            'title'    => __('Accent Color', 'agy-builder'),
            'panel'    => 'agy_general_panel',
            'priority' => 30,
        ]);
        self::addColor($wp_customize, 'primaryColor', __('Primary Accent Color', 'agy-builder'), 'agy_general_accent', (string) $defaults['primaryColor']);
        self::addColor($wp_customize, 'accentColor', __('Secondary / Hover Accent Color', 'agy-builder'), 'agy_general_accent', (string) $defaults['accentColor']);
        self::addColor($wp_customize, 'linkColor', __('Content Link Color', 'agy-builder'), 'agy_general_accent', (string) $defaults['linkColor']);

        // ── General → Headings (H1–H6) ───────────────────────────────────────
        $wp_customize->add_section('agy_general_headings', [
            'title'       => __('Headings (H1–H6)', 'agy-builder'),
            'description' => __('Choose a Google Font and configure H1–H6 typography.', 'agy-builder'),
            'panel'       => 'agy_general_panel',
            'priority'    => 40,
        ]);
        self::addColor($wp_customize, 'headingColor', __('Heading Color', 'agy-builder'), 'agy_general_headings', (string) $defaults['headingColor']);
        self::addOption($wp_customize, 'headingFont', $defaults['headingFont'], 'sanitize_text_field');
        $wp_customize->add_control(self::settingId('headingFont'), [
            'label'   => __('Heading Font Family (Google Fonts)', 'agy-builder'),
            'section' => 'agy_general_headings',
            'type'    => 'select',
            'choices' => $fonts,
        ]);
        self::addOption($wp_customize, 'headingWeight', $defaults['headingWeight'], 'sanitize_text_field');
        $wp_customize->add_control(self::settingId('headingWeight'), [
            'label'   => __('Heading Font Weight', 'agy-builder'),
            'section' => 'agy_general_headings',
            'type'    => 'select',
            'choices' => $weights,
        ]);
        self::addOption($wp_customize, 'headingTransform', $defaults['headingTransform'], 'sanitize_text_field');
        $wp_customize->add_control(self::settingId('headingTransform'), [
            'label'   => __('Heading Text Transform', 'agy-builder'),
            'section' => 'agy_general_headings',
            'type'    => 'select',
            'choices' => $transforms,
        ]);
        self::addOption($wp_customize, 'headingLineHeight', $defaults['headingLineHeight'], [self::class, 'sanitizeFloat']);
        $wp_customize->add_control(self::settingId('headingLineHeight'), [
            'label'       => __('Heading Line Height', 'agy-builder'),
            'section'     => 'agy_general_headings',
            'type'        => 'number',
            'input_attrs' => ['min' => 1.0, 'max' => 2.0, 'step' => 0.05],
        ]);
        self::addOption($wp_customize, 'headingLetterSpacing', $defaults['headingLetterSpacing'], [self::class, 'sanitizeFloat']);
        $wp_customize->add_control(self::settingId('headingLetterSpacing'), [
            'label'       => __('Heading Letter Spacing (em)', 'agy-builder'),
            'section'     => 'agy_general_headings',
            'type'        => 'number',
            'input_attrs' => ['min' => -0.08, 'max' => 0.25, 'step' => 0.01],
        ]);
        foreach (['h1Size' => ['H1 Font Size (px)', 20, 96], 'h2Size' => ['H2 Font Size (px)', 18, 72], 'h3Size' => ['H3 Font Size (px)', 16, 56], 'h4Size' => ['H4 Font Size (px)', 14, 44], 'h5Size' => ['H5 Font Size (px)', 13, 36], 'h6Size' => ['H6 Font Size (px)', 12, 28]] as $key => [$label, $min, $max]) {
            self::addOption($wp_customize, $key, $defaults[$key], 'absint');
            $wp_customize->add_control(self::settingId($key), [
                'label'       => __($label, 'agy-builder'),
                'section'     => 'agy_general_headings',
                'type'        => 'number',
                'input_attrs' => ['min' => $min, 'max' => $max, 'step' => 1],
            ]);
        }

        // ── General → Text / Body ────────────────────────────────────────────
        $wp_customize->add_section('agy_general_text', [
            'title'       => __('Text (Body Typography)', 'agy-builder'),
            'description' => __('Choose a Google Font and configure base body text.', 'agy-builder'),
            'panel'       => 'agy_general_panel',
            'priority'    => 50,
        ]);
        self::addColor($wp_customize, 'bodyColor', __('Body Text Color', 'agy-builder'), 'agy_general_text', (string) $defaults['bodyColor']);
        self::addOption($wp_customize, 'bodyFont', $defaults['bodyFont'], 'sanitize_text_field');
        $wp_customize->add_control(self::settingId('bodyFont'), [
            'label'   => __('Body Font Family (Google Fonts)', 'agy-builder'),
            'section' => 'agy_general_text',
            'type'    => 'select',
            'choices' => $fonts,
        ]);
        self::addOption($wp_customize, 'bodyWeight', $defaults['bodyWeight'], 'sanitize_text_field');
        $wp_customize->add_control(self::settingId('bodyWeight'), [
            'label'   => __('Body Font Weight', 'agy-builder'),
            'section' => 'agy_general_text',
            'type'    => 'select',
            'choices' => $weights,
        ]);
        self::addOption($wp_customize, 'bodySize', $defaults['bodySize'], 'absint');
        $wp_customize->add_control(self::settingId('bodySize'), [
            'label'       => __('Body Font Size (px)', 'agy-builder'),
            'section'     => 'agy_general_text',
            'type'        => 'number',
            'input_attrs' => ['min' => 12, 'max' => 26, 'step' => 1],
        ]);
        self::addOption($wp_customize, 'bodyLineHeight', $defaults['bodyLineHeight'], [self::class, 'sanitizeFloat']);
        $wp_customize->add_control(self::settingId('bodyLineHeight'), [
            'label'       => __('Body Line Height', 'agy-builder'),
            'section'     => 'agy_general_text',
            'type'        => 'number',
            'input_attrs' => ['min' => 1.1, 'max' => 2.4, 'step' => 0.05],
        ]);

        // ── General → Buttons ────────────────────────────────────────────────
        $wp_customize->add_section('agy_general_buttons', [
            'title'    => __('Buttons', 'agy-builder'),
            'panel'    => 'agy_general_panel',
            'priority' => 60,
        ]);
        self::addColor($wp_customize, 'btnBgColor', __('Button Background Color', 'agy-builder'), 'agy_general_buttons', (string) $defaults['btnBgColor']);
        self::addColor($wp_customize, 'btnTextColor', __('Button Text Color', 'agy-builder'), 'agy_general_buttons', (string) $defaults['btnTextColor']);
        self::addOption($wp_customize, 'btnRadius', $defaults['btnRadius'], 'absint');
        $wp_customize->add_control(self::settingId('btnRadius'), [
            'label'       => __('Button Border Radius (px)', 'agy-builder'),
            'section'     => 'agy_general_buttons',
            'type'        => 'number',
            'input_attrs' => ['min' => 0, 'max' => 50, 'step' => 1],
        ]);

        // ── Header → Header Layout & Style ───────────────────────────────────
        $wp_customize->add_section('agy_header_style', [
            'title'    => __('Header Layout & Style', 'agy-builder'),
            'panel'    => 'agy_header_panel',
            'priority' => 10,
        ]);
        self::addOption($wp_customize, 'brandName', $defaults['brandName'], 'sanitize_text_field');
        $wp_customize->add_control(self::settingId('brandName'), [
            'label'   => __('Header Brand Name', 'agy-builder'),
            'section' => 'agy_header_style',
            'type'    => 'text',
        ]);
        self::addOption($wp_customize, 'headerCtaLabel', $defaults['headerCtaLabel'], 'sanitize_text_field');
        $wp_customize->add_control(self::settingId('headerCtaLabel'), [
            'label'   => __('Header CTA Label', 'agy-builder'),
            'section' => 'agy_header_style',
            'type'    => 'text',
        ]);
        self::addOption($wp_customize, 'headerSticky', $defaults['headerSticky'], 'rest_sanitize_boolean');
        $wp_customize->add_control(self::settingId('headerSticky'), [
            'label'   => __('Sticky Header on Scroll', 'agy-builder'),
            'section' => 'agy_header_style',
            'type'    => 'checkbox',
        ]);
        self::addColor($wp_customize, 'headerBgColor', __('Header Background Color', 'agy-builder'), 'agy_header_style', (string) $defaults['headerBgColor']);
        self::addColor($wp_customize, 'headerTextColor', __('Header Text Color', 'agy-builder'), 'agy_header_style', (string) $defaults['headerTextColor']);

        // ── Footer → Footer Layout & Style ───────────────────────────────────
        $wp_customize->add_section('agy_footer_style', [
            'title'    => __('Footer Layout & Style', 'agy-builder'),
            'panel'    => 'agy_footer_panel',
            'priority' => 10,
        ]);
        self::addOption($wp_customize, 'footerText', $defaults['footerText'], 'sanitize_text_field');
        $wp_customize->add_control(self::settingId('footerText'), [
            'label'   => __('Footer Copyright / Tagline', 'agy-builder'),
            'section' => 'agy_footer_style',
            'type'    => 'text',
        ]);
        self::addColor($wp_customize, 'footerBgColor', __('Footer Background Color', 'agy-builder'), 'agy_footer_style', (string) $defaults['footerBgColor']);
        self::addColor($wp_customize, 'footerTextColor', __('Footer Text Color', 'agy-builder'), 'agy_footer_style', (string) $defaults['footerTextColor']);

        // ── Code → CSS / Head / Footer ───────────────────────────────────────
        $wp_customize->add_section('agy_code_css', [
            'title'    => __('CSS Code', 'agy-builder'),
            'panel'    => 'agy_code_panel',
            'priority' => 10,
        ]);
        self::addOption($wp_customize, 'customCss', $defaults['customCss'], 'wp_strip_all_tags');
        $wp_customize->add_control(self::settingId('customCss'), [
            'label'   => __('Global Custom CSS', 'agy-builder'),
            'section' => 'agy_code_css',
            'type'    => 'textarea',
        ]);

        $wp_customize->add_section('agy_code_head', [
            'title'    => __('Head Code', 'agy-builder'),
            'panel'    => 'agy_code_panel',
            'priority' => 20,
        ]);
        self::addOption($wp_customize, 'headCode', $defaults['headCode'], null, 'refresh');
        $wp_customize->add_control(self::settingId('headCode'), [
            'label'       => __('Custom <head> Code', 'agy-builder'),
            'description' => __('Inserted before </head> (analytics, meta tags, custom fonts).', 'agy-builder'),
            'section'     => 'agy_code_head',
            'type'        => 'textarea',
        ]);

        $wp_customize->add_section('agy_code_footer', [
            'title'    => __('Footer Code', 'agy-builder'),
            'panel'    => 'agy_code_panel',
            'priority' => 30,
        ]);
        self::addOption($wp_customize, 'footerCode', $defaults['footerCode'], null, 'refresh');
        $wp_customize->add_control(self::settingId('footerCode'), [
            'label'       => __('Custom Footer Code', 'agy-builder'),
            'description' => __('Inserted before </body>.', 'agy-builder'),
            'section'     => 'agy_code_footer',
            'type'        => 'textarea',
        ]);
    }

    public static function sanitizeFloat(mixed $val): float
    {
        return round((float) $val, 3);
    }

    private static function settingId(string $key): string
    {
        return self::OPTION_NAME . '[' . $key . ']';
    }

    private static function addOption(
        \WP_Customize_Manager $wp_customize,
        string $key,
        mixed $default,
        mixed $sanitizeCallback = 'sanitize_text_field',
        string $transport = 'postMessage',
    ): void {
        $args = [
            'type'      => 'option',
            'default'   => $default,
            'transport' => $transport,
        ];
        if ($sanitizeCallback !== null) {
            $args['sanitize_callback'] = $sanitizeCallback;
        }
        $wp_customize->add_setting(self::settingId($key), $args);
    }

    private static function addColor(
        \WP_Customize_Manager $wp_customize,
        string $key,
        string $label,
        string $section,
        string $default,
    ): void {
        self::addOption($wp_customize, $key, $default, 'sanitize_hex_color');
        $wp_customize->add_control(
            new \WP_Customize_Color_Control($wp_customize, self::settingId($key), [
                'label'   => $label,
                'section' => $section,
            ])
        );
    }

    private static function safeColor(string $raw, string $fallback): string
    {
        $raw = trim($raw);
        if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $raw)) {
            return $raw;
        }
        return $fallback;
    }
}

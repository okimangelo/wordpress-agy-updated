<?php

declare(strict_types=1);

namespace AgyBuilder;

/**
 * Built-in Elementor-style Starter Page Templates & Default Showcase Layout.
 */
final class Templates
{
    /**
     * @return list<array{id: string, name: string, category: string, description: string, layout: array<string, mixed>}>
     */
    public static function all(): array
    {
        return [
            [
                'id'          => 'saas-landing',
                'name'        => 'SaaS Landing Page',
                'category'    => 'Landing',
                'description' => 'Hero with dual CTAs, 3-column feature grid, pricing table, testimonial, and FAQ accordion.',
                'layout'      => self::saasLanding(),
            ],
            [
                'id'          => 'agency-portfolio',
                'name'        => 'Creative Agency Studio',
                'category'    => 'Agency',
                'description' => 'Bold studio hero, capabilities showcase, client quote, and contact CTA banner.',
                'layout'      => self::agencyPortfolio(),
            ],
            [
                'id'          => 'product-launch',
                'name'        => 'Product Launch',
                'category'    => 'Marketing',
                'description' => 'Announcement hero, highlight cards, pricing tiers, and launch FAQ.',
                'layout'      => self::productLaunch(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function saasLanding(): array
    {
        return [
            'version'  => 1,
            'sections' => [
                [
                    'id'      => 'sec_hero',
                    'label'   => 'Hero Section',
                    'settings' => [
                        'bg'      => 'gradient',
                        'padding' => '88px 24px',
                        'maxWidth' => '1140px',
                    ],
                    'columns' => [
                        [
                            'id'      => 'col_hero_1',
                            'width'   => 100,
                            'widgets' => [
                                [
                                    'id'       => 'w_hero_1',
                                    'type'     => 'hero',
                                    'settings' => [
                                        'badge'          => 'WordPress 7.1.5 + AGY Builder',
                                        'title'          => 'Build Stunning Pages Visually — Without the Bloat',
                                        'subtitle'       => 'Drag-and-drop sections, live responsive controls, global design tokens, and container-query layouts rendered as pure semantic HTML.',
                                        'primaryLabel'   => 'Launch Visual Builder',
                                        'primaryUrl'     => '?agy_builder=1',
                                        'secondaryLabel' => 'Inspect Health API',
                                        'secondaryUrl'   => '/wp-json/agy/v1/health',
                                        'align'          => 'center',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'id'      => 'sec_features',
                    'label'   => 'Features Grid',
                    'settings' => [
                        'bg'       => 'surface',
                        'padding'  => '72px 24px',
                        'maxWidth' => '1140px',
                    ],
                    'columns' => [
                        [
                            'id'      => 'col_feat_1',
                            'width'   => 100,
                            'widgets' => [
                                [
                                    'id'       => 'w_feat_heading',
                                    'type'     => 'heading',
                                    'settings' => [
                                        'text'  => 'Everything You Love About Visual Builders, Engineered for Speed',
                                        'tag'   => 'h2',
                                        'align' => 'center',
                                    ],
                                ],
                                [
                                    'id'       => 'w_feat_grid',
                                    'type'     => 'feature-grid',
                                    'settings' => [
                                        'columns' => 3,
                                        'items'   => [
                                            [
                                                'icon'  => '⚡',
                                                'title' => 'Zero Frontend Builder JS',
                                                'text'  => 'Pages compile server-side into clean HTML5 and CSS variables—no heavy runtime scripts slowing down Core Web Vitals.',
                                            ],
                                            [
                                                'icon'  => '📐',
                                                'title' => 'Container-Query Responsive',
                                                'text'  => 'Cards and grids adapt automatically to their column width using native CSS @container queries.',
                                            ],
                                            [
                                                'icon'  => '🎨',
                                                'title' => 'Global Design System',
                                                'text'  => 'Update primary colors, typography, radii, and light/dark scheme site-wide in real time.',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'id'      => 'sec_pricing',
                    'label'   => 'Pricing Section',
                    'settings' => [
                        'bg'       => 'subtle',
                        'padding'  => '72px 24px',
                        'maxWidth' => '1140px',
                    ],
                    'columns' => [
                        [
                            'id'      => 'col_price_1',
                            'width'   => 100,
                            'widgets' => [
                                [
                                    'id'       => 'w_price_heading',
                                    'type'     => 'heading',
                                    'settings' => [
                                        'text'  => 'Simple, Transparent Pricing',
                                        'tag'   => 'h2',
                                        'align' => 'center',
                                    ],
                                ],
                                [
                                    'id'       => 'w_pricing_1',
                                    'type'     => 'pricing-table',
                                    'settings' => [
                                        'plans' => [
                                            [
                                                'name'     => 'Starter',
                                                'price'    => '$0',
                                                'period'   => '/month',
                                                'featured' => false,
                                                'cta'      => 'Get Started',
                                                'url'      => '#top',
                                                'features' => ['Visual Drag-and-Drop', '10 Core Widgets', 'Surrogate Cache Ready'],
                                            ],
                                            [
                                                'name'     => 'Pro Studio',
                                                'price'    => '$29',
                                                'period'   => '/month',
                                                'featured' => true,
                                                'cta'      => 'Start Free Trial',
                                                'url'      => '#top',
                                                'features' => ['Unlimited Templates', 'Global Design Tokens', 'Editorial Workflows', 'Priority Support'],
                                            ],
                                            [
                                                'name'     => 'Enterprise',
                                                'price'    => '$99',
                                                'period'   => '/month',
                                                'featured' => false,
                                                'cta'      => 'Contact Sales',
                                                'url'      => '#top',
                                                'features' => ['Custom Tables Engine', 'Plugin Sandboxing', 'MCP + OpenAPI 3.1', 'Dedicated SLA'],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'id'      => 'sec_faq',
                    'label'   => 'Testimonial & FAQ',
                    'settings' => [
                        'bg'       => 'surface',
                        'padding'  => '72px 24px',
                        'maxWidth' => '1140px',
                    ],
                    'columns' => [
                        [
                            'id'      => 'col_faq_left',
                            'width'   => 45,
                            'widgets' => [
                                [
                                    'id'       => 'w_test_1',
                                    'type'     => 'testimonial',
                                    'settings' => [
                                        'quote'  => 'AGY Builder gave our marketing team the exact Elementor workflow they wanted while cutting our page weight by 80%.',
                                        'author' => 'Elena Rostova',
                                        'role'   => 'VP of Digital, Northstar Press',
                                        'rating' => 5,
                                    ],
                                ],
                            ],
                        ],
                        [
                            'id'      => 'col_faq_right',
                            'width'   => 55,
                            'widgets' => [
                                [
                                    'id'       => 'w_acc_1',
                                    'type'     => 'accordion',
                                    'settings' => [
                                        'items' => [
                                            [
                                                'question' => 'How do I open the visual page builder?',
                                                'answer'   => 'Log into WP Admin and click "Edit with AGY Builder" in the top admin bar, or append ?agy_builder=1 to any page URL.',
                                            ],
                                            [
                                                'question' => 'Does it slow down my frontend with extra JavaScript?',
                                                'answer'   => 'No. The builder interface only loads for authenticated editors. Visitors receive pure server-rendered HTML and lightweight CSS.',
                                            ],
                                            [
                                                'question' => 'Can I export and reuse page layouts?',
                                                'answer'   => 'Yes! Open the Template Library modal in the top bar to switch starter templates or export/import any layout as JSON.',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function agencyPortfolio(): array
    {
        return [
            'version'  => 1,
            'sections' => [
                [
                    'id'      => 'sec_ag_hero',
                    'label'   => 'Studio Hero',
                    'settings' => ['bg' => 'dark', 'padding' => '96px 24px', 'maxWidth' => '1140px'],
                    'columns' => [
                        [
                            'id'      => 'col_ag_1',
                            'width'   => 100,
                            'widgets' => [
                                [
                                    'id'       => 'w_ag_hero',
                                    'type'     => 'hero',
                                    'settings' => [
                                        'badge'          => 'Digital Design & Engineering',
                                        'title'          => 'We Craft Fast, Unforgettable Web Experiences',
                                        'subtitle'       => 'Brand systems, high-converting marketing sites, and custom WordPress engineering built for modern teams.',
                                        'primaryLabel'   => 'Start a Project',
                                        'primaryUrl'     => '#contact',
                                        'secondaryLabel' => 'View Work',
                                        'secondaryUrl'   => '#work',
                                        'align'          => 'left',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'id'      => 'sec_ag_services',
                    'label'   => 'Capabilities',
                    'settings' => ['bg' => 'surface', 'padding' => '72px 24px', 'maxWidth' => '1140px'],
                    'columns' => [
                        [
                            'id'      => 'col_ag_srv',
                            'width'   => 100,
                            'widgets' => [
                                [
                                    'id'       => 'w_ag_grid',
                                    'type'     => 'feature-grid',
                                    'settings' => [
                                        'columns' => 3,
                                        'items'   => [
                                            ['icon' => '🎯', 'title' => 'Brand & UX Strategy', 'text' => 'Research-backed positioning and conversion-focused information architecture.'],
                                            ['icon' => '✨', 'title' => 'Design Systems', 'text' => 'Tokenized typography, color, and modular component libraries.'],
                                            ['icon' => '🚀', 'title' => 'Performance Engineering', 'text' => '99+ Lighthouse scores with edge caching and clean semantic markup.'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function productLaunch(): array
    {
        return [
            'version'  => 1,
            'sections' => [
                [
                    'id'      => 'sec_pl_hero',
                    'label'   => 'Launch Banner',
                    'settings' => ['bg' => 'gradient', 'padding' => '84px 24px', 'maxWidth' => '1040px'],
                    'columns' => [
                        [
                            'id'      => 'col_pl_1',
                            'width'   => 100,
                            'widgets' => [
                                [
                                    'id'       => 'w_pl_hero',
                                    'type'     => 'hero',
                                    'settings' => [
                                        'badge'          => 'Now Shipping v2.0',
                                        'title'          => 'The Next Generation of Open Publishing Is Here',
                                        'subtitle'       => 'Faster workflows, native AI abilities, and real-time visual editing—all inside your self-hosted WordPress.',
                                        'primaryLabel'   => 'Try It Live',
                                        'primaryUrl'     => '?agy_builder=1',
                                        'secondaryLabel' => 'Read Release Notes',
                                        'secondaryUrl'   => '#details',
                                        'align'          => 'center',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'id'      => 'sec_pl_body',
                    'label'   => 'Highlights',
                    'settings' => ['bg' => 'surface', 'padding' => '64px 24px', 'maxWidth' => '1040px'],
                    'columns' => [
                        [
                            'id'      => 'col_pl_left',
                            'width'   => 50,
                            'widgets' => [
                                [
                                    'id'       => 'w_pl_h',
                                    'type'     => 'heading',
                                    'settings' => ['text' => 'Designed for Speed from Day One', 'tag' => 'h2', 'align' => 'left'],
                                ],
                                [
                                    'id'       => 'w_pl_t',
                                    'type'     => 'text',
                                    'settings' => ['text' => 'Every section, column, and widget compiles into lean HTML with modern CSS Grid and Container Queries. Edit visually on the frontend and publish directly to your edge cache.'],
                                ],
                                [
                                    'id'       => 'w_pl_btn',
                                    'type'     => 'button',
                                    'settings' => ['label' => 'Customize This Page', 'url' => '?agy_builder=1', 'style' => 'solid', 'align' => 'left'],
                                ],
                            ],
                        ],
                        [
                            'id'      => 'col_pl_right',
                            'width'   => 50,
                            'widgets' => [
                                [
                                    'id'       => 'w_pl_test',
                                    'type'     => 'testimonial',
                                    'settings' => [
                                        'quote'  => 'We migrated 40 landing pages in a weekend and doubled our mobile Lighthouse performance.',
                                        'author' => 'Marcus Vance',
                                        'role'   => 'Head of Growth, Launchpad',
                                        'rating' => 5,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}

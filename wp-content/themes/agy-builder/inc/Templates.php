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
            [
                'id'          => 'local-service',
                'name'        => 'Local Service & Lead Gen',
                'category'    => 'Business',
                'description' => 'Trust hero, proof stats, 3-column services grid, customer review, and lead capture form.',
                'layout'      => self::localService(),
            ],
            [
                'id'          => 'about-company',
                'name'        => 'About Us & Mission',
                'category'    => 'Company',
                'description' => 'Story hero, 2-column mission overview, company metrics, core values grid, and hiring CTA.',
                'layout'      => self::aboutCompany(),
            ],
            [
                'id'          => 'contact-us',
                'name'        => 'Contact & Support',
                'category'    => 'Contact',
                'description' => 'Clean header hero, interactive contact form paired with quick answers FAQ, and support CTA.',
                'layout'      => self::contactUs(),
            ],
            [
                'id'          => 'pricing-faq',
                'name'        => 'Pricing & Plans',
                'category'    => 'Sales',
                'description' => 'Conversion hero, 3-tier pricing table, feature comparison tabs, billing FAQ, and enterprise CTA.',
                'layout'      => self::pricingFaq(),
            ],
            [
                'id'          => 'webinar-funnel',
                'name'        => 'Webinar / Lead Funnel',
                'category'    => 'Funnel',
                'description' => 'Pairs with Blank Canvas: high-impact hero, video walkthrough, takeaways grid, and signup form.',
                'layout'      => self::webinarFunnel(),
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

    /**
     * @return array<string, mixed>
     */
    public static function localService(): array
    {
        return [
            'version'  => 1,
            'sections' => [
                [
                    'id'       => 'sec_ls_hero',
                    'label'    => 'Service Hero',
                    'settings' => ['bg' => 'gradient', 'padding' => '84px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [[
                        'id'      => 'col_ls_1',
                        'width'   => 100,
                        'widgets' => [[
                            'id'       => 'w_ls_hero',
                            'type'     => 'hero',
                            'settings' => [
                                'badge'          => 'Licensed & Insured • Same-Week Availability',
                                'title'          => 'Reliable Local Experts You Can Count On',
                                'subtitle'       => 'Transparent upfront pricing, certified specialists, and a 100% satisfaction guarantee on every project.',
                                'primaryLabel'   => 'Request Free Estimate',
                                'primaryUrl'     => '#quote-form',
                                'secondaryLabel' => 'Explore Services',
                                'secondaryUrl'   => '#services',
                                'align'          => 'center',
                            ],
                        ]],
                    ]],
                ],
                [
                    'id'       => 'sec_ls_stats',
                    'label'    => 'Trust Stats',
                    'settings' => ['bg' => 'surface', 'padding' => '48px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [[
                        'id'      => 'col_ls_stats',
                        'width'   => 100,
                        'widgets' => [[
                            'id'       => 'w_ls_stats',
                            'type'     => 'stats-counter',
                            'settings' => [
                                'items' => [
                                    ['value' => '15+', 'label' => 'Years Serving Local Homes'],
                                    ['value' => '4.9★', 'label' => 'Verified Customer Rating'],
                                    ['value' => '2,400+', 'label' => 'Completed Projects'],
                                ],
                            ],
                        ]],
                    ]],
                ],
                [
                    'id'       => 'sec_ls_services',
                    'label'    => 'Core Services',
                    'settings' => ['bg' => 'subtle', 'padding' => '72px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [[
                        'id'      => 'col_ls_srv',
                        'width'   => 100,
                        'widgets' => [
                            ['id' => 'w_ls_h2', 'type' => 'heading', 'settings' => ['text' => 'Our Core Services', 'tag' => 'h2', 'align' => 'center']],
                            [
                                'id'       => 'w_ls_grid',
                                'type'     => 'feature-grid',
                                'settings' => [
                                    'columns' => 3,
                                    'items'   => [
                                        ['icon' => '🛠', 'title' => 'Preventive Maintenance', 'text' => 'Scheduled inspections that catch costly issues early and extend equipment life.'],
                                        ['icon' => '⚡', 'title' => 'Rapid Emergency Response', 'text' => 'Fast dispatch with stocked service vehicles to get you back up and running.'],
                                        ['icon' => '📋', 'title' => 'Full Installations', 'text' => 'Clean, code-compliant upgrades backed by multi-year workmanship warranties.'],
                                    ],
                                ],
                            ],
                        ],
                    ]],
                ],
                [
                    'id'       => 'sec_ls_contact',
                    'label'    => 'Review & Estimate Form',
                    'settings' => ['bg' => 'surface', 'padding' => '72px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [
                        [
                            'id'      => 'col_ls_rev',
                            'width'   => 45,
                            'widgets' => [[
                                'id'       => 'w_ls_test',
                                'type'     => 'testimonial',
                                'settings' => [
                                    'quote'  => 'On time, spotless work, and the final invoice matched the quote to the penny. Easily the best local team we have hired.',
                                    'author' => 'Daniela Morales',
                                    'role'   => 'Homeowner & Verified Client',
                                    'rating' => 5,
                                ],
                            ]],
                        ],
                        [
                            'id'      => 'col_ls_form',
                            'width'   => 55,
                            'widgets' => [[
                                'id'       => 'w_ls_form',
                                'type'     => 'contact-form',
                                'settings' => ['title' => 'Get Your Free Estimate', 'submitLabel' => 'Request Quote'],
                            ]],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function aboutCompany(): array
    {
        return [
            'version'  => 1,
            'sections' => [
                [
                    'id'       => 'sec_ab_hero',
                    'label'    => 'About Hero',
                    'settings' => ['bg' => 'subtle', 'padding' => '80px 24px', 'maxWidth' => '1080px'],
                    'columns'  => [[
                        'id'      => 'col_ab_1',
                        'width'   => 100,
                        'widgets' => [[
                            'id'       => 'w_ab_hero',
                            'type'     => 'hero',
                            'settings' => [
                                'badge'          => 'Our Story',
                                'title'          => 'Built by Engineers & Designers Who Care About Craft',
                                'subtitle'       => 'We help ambitious teams modernize their digital presence with clean architecture, measurable speed, and human-first design.',
                                'primaryLabel'   => 'Meet With Us',
                                'primaryUrl'     => '#contact',
                                'secondaryLabel' => 'Our Values',
                                'secondaryUrl'   => '#values',
                                'align'          => 'center',
                            ],
                        ]],
                    ]],
                ],
                [
                    'id'       => 'sec_ab_mission',
                    'label'    => 'Mission & Metrics',
                    'settings' => ['bg' => 'surface', 'padding' => '68px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [
                        [
                            'id'      => 'col_ab_left',
                            'width'   => 55,
                            'widgets' => [
                                ['id' => 'w_ab_h2', 'type' => 'heading', 'settings' => ['text' => 'Our Mission', 'tag' => 'h2', 'align' => 'left']],
                                ['id' => 'w_ab_txt', 'type' => 'text', 'settings' => ['text' => 'We started with a simple conviction: great websites should be effortless for editors to update and instantaneous for visitors to load. Every project combines pragmatic engineering with durable design systems.']],
                            ],
                        ],
                        [
                            'id'      => 'col_ab_right',
                            'width'   => 45,
                            'widgets' => [[
                                'id'       => 'w_ab_stats',
                                'type'     => 'stats-counter',
                                'settings' => [
                                    'items' => [
                                        ['value' => '120+', 'label' => 'Sites Launched'],
                                        ['value' => '99.9%', 'label' => 'Client Retention'],
                                    ],
                                ],
                            ]],
                        ],
                    ],
                ],
                [
                    'id'       => 'sec_ab_values',
                    'label'    => 'Core Values',
                    'settings' => ['bg' => 'subtle', 'padding' => '68px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [[
                        'id'      => 'col_ab_val',
                        'width'   => 100,
                        'widgets' => [
                            ['id' => 'w_ab_val_h', 'type' => 'heading', 'settings' => ['text' => 'What Guides Our Work', 'tag' => 'h2', 'align' => 'center']],
                            [
                                'id'       => 'w_ab_val_grid',
                                'type'     => 'feature-grid',
                                'settings' => [
                                    'columns' => 3,
                                    'items'   => [
                                        ['icon' => '🧭', 'title' => 'Clarity First', 'text' => 'Straightforward communication, realistic timelines, and zero jargon.'],
                                        ['icon' => '🛡', 'title' => 'Built to Last', 'text' => 'Maintainable code, accessible semantics, and security baked in.'],
                                        ['icon' => '🤝', 'title' => 'Long-Term Partnership', 'text' => 'We measure success by your growth long after launch day.'],
                                    ],
                                ],
                            ],
                        ],
                    ]],
                ],
                [
                    'id'       => 'sec_ab_cta',
                    'label'    => 'Closing CTA',
                    'settings' => ['bg' => 'surface', 'padding' => '56px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [[
                        'id'      => 'col_ab_cta',
                        'width'   => 100,
                        'widgets' => [[
                            'id'       => 'w_ab_cta',
                            'type'     => 'cta-banner',
                            'settings' => [
                                'title'    => 'Want to work with our team?',
                                'subtitle' => 'Tell us about your upcoming project and we will reply within one business day.',
                                'ctaLabel' => 'Get in Touch',
                                'ctaUrl'   => '/contact/',
                            ],
                        ]],
                    ]],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function contactUs(): array
    {
        return [
            'version'  => 1,
            'sections' => [
                [
                    'id'       => 'sec_ct_hero',
                    'label'    => 'Contact Header',
                    'settings' => ['bg' => 'subtle', 'padding' => '64px 24px', 'maxWidth' => '1080px'],
                    'columns'  => [[
                        'id'      => 'col_ct_1',
                        'width'   => 100,
                        'widgets' => [
                            ['id' => 'w_ct_h1', 'type' => 'heading', 'settings' => ['text' => 'Get in Touch', 'tag' => 'h1', 'align' => 'center']],
                            ['id' => 'w_ct_sub', 'type' => 'text', 'settings' => ['text' => 'Have a question, project brief, or support request? Send us a note below and our team will get back to you promptly.', 'align' => 'center']],
                        ],
                    ]],
                ],
                [
                    'id'       => 'sec_ct_body',
                    'label'    => 'Form & Quick Answers',
                    'settings' => ['bg' => 'surface', 'padding' => '64px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [
                        [
                            'id'      => 'col_ct_form',
                            'width'   => 55,
                            'widgets' => [[
                                'id'       => 'w_ct_form',
                                'type'     => 'contact-form',
                                'settings' => ['title' => 'Send Us a Message', 'submitLabel' => 'Send Message'],
                            ]],
                        ],
                        [
                            'id'      => 'col_ct_faq',
                            'width'   => 45,
                            'widgets' => [
                                ['id' => 'w_ct_faq_h', 'type' => 'heading', 'settings' => ['text' => 'Before You Write', 'tag' => 'h3', 'align' => 'left']],
                                [
                                    'id'       => 'w_ct_acc',
                                    'type'     => 'accordion',
                                    'settings' => [
                                        'items' => [
                                            ['question' => 'What are your response hours?', 'answer' => 'Monday to Friday, 9:00 AM – 6:00 PM. Most inquiries receive a reply within 4 business hours.'],
                                            ['question' => 'Do you offer free discovery calls?', 'answer' => 'Yes — include your preferred time window in the message and we will send a calendar invite.'],
                                            ['question' => 'Where is your team located?', 'answer' => 'We operate remotely across North America and Asia-Pacific with clients worldwide.'],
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
    public static function pricingFaq(): array
    {
        return [
            'version'  => 1,
            'sections' => [
                [
                    'id'       => 'sec_pr_hero',
                    'label'    => 'Pricing Header',
                    'settings' => ['bg' => 'subtle', 'padding' => '72px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [[
                        'id'      => 'col_pr_1',
                        'width'   => 100,
                        'widgets' => [[
                            'id'       => 'w_pr_hero',
                            'type'     => 'hero',
                            'settings' => [
                                'badge'          => 'No Hidden Fees • Cancel Anytime',
                                'title'          => 'Predictable Pricing That Scales With You',
                                'subtitle'       => 'Start free, upgrade when your team grows, and switch plans whenever your needs change.',
                                'primaryLabel'   => 'Compare Plans',
                                'primaryUrl'     => '#plans',
                                'secondaryLabel' => 'Talk to Sales',
                                'secondaryUrl'   => '/contact/',
                                'align'          => 'center',
                            ],
                        ]],
                    ]],
                ],
                [
                    'id'       => 'sec_pr_table',
                    'label'    => 'Pricing Tiers',
                    'settings' => ['bg' => 'surface', 'padding' => '64px 24px', 'maxWidth' => '1140px'],
                    'columns'  => [[
                        'id'      => 'col_pr_tbl',
                        'width'   => 100,
                        'widgets' => [[
                            'id'       => 'w_pr_tbl',
                            'type'     => 'pricing-table',
                            'settings' => [
                                'plans' => [
                                    ['name' => 'Starter', 'price' => '$19', 'period' => '/mo', 'featured' => false, 'cta' => 'Start Starter', 'url' => '#signup', 'features' => ['1 Production Site', 'All 15 Builder Widgets', 'Global Typography & Customizer']],
                                    ['name' => 'Growth', 'price' => '$49', 'period' => '/mo', 'featured' => true, 'cta' => 'Start 14-Day Free Trial', 'url' => '#signup', 'features' => ['5 Production Sites', 'Priority Support', 'Reusable Template Library', 'Edge Surrogate Cache']],
                                    ['name' => 'Enterprise', 'price' => '$149', 'period' => '/mo', 'featured' => false, 'cta' => 'Contact Sales', 'url' => '/contact/', 'features' => ['Unlimited Sites', 'Custom SLA & Onboarding', 'Dedicated Staging Stack', 'Security Audit & Sandbox']],
                                ],
                            ],
                        ]],
                    ]],
                ],
                [
                    'id'       => 'sec_pr_tabs',
                    'label'    => 'Plan Details & FAQ',
                    'settings' => ['bg' => 'subtle', 'padding' => '64px 24px', 'maxWidth' => '1080px'],
                    'columns'  => [[
                        'id'      => 'col_pr_tabs',
                        'width'   => 100,
                        'widgets' => [
                            [
                                'id'       => 'w_pr_tabs',
                                'type'     => 'tabs',
                                'settings' => [
                                    'items' => [
                                        ['label' => 'Billing & Invoices', 'content' => 'All plans include automated PDF receipts, annual billing discounts (save 20%), and instant upgrades.'],
                                        ['label' => 'Security & Compliance', 'content' => 'Role-based permissions, signed package verification, and hardened Bedrock/Trellis deployment defaults.'],
                                        ['label' => 'Migration Help', 'content' => 'Moving from Beaver Builder, Elementor, Divi, or WPBakery? Our automated migrator preserves your URLs and content.'],
                                    ],
                                ],
                            ],
                            ['id' => 'w_pr_sp', 'type' => 'spacer-divider', 'settings' => ['height' => 28, 'showDivider' => false]],
                            [
                                'id'       => 'w_pr_acc',
                                'type'     => 'accordion',
                                'settings' => [
                                    'items' => [
                                        ['question' => 'Can I switch plans later?', 'answer' => 'Yes, upgrade or downgrade anytime with automatic proration.'],
                                        ['question' => 'Is there a money-back guarantee?', 'answer' => 'Every paid plan includes a 30-day no-questions-asked refund guarantee.'],
                                    ],
                                ],
                            ],
                        ],
                    ]],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function webinarFunnel(): array
    {
        return [
            'version'  => 1,
            'sections' => [
                [
                    'id'       => 'sec_wb_hero',
                    'label'    => 'Funnel Hero',
                    'settings' => ['bg' => 'dark', 'padding' => '84px 24px', 'maxWidth' => '980px'],
                    'columns'  => [[
                        'id'      => 'col_wb_1',
                        'width'   => 100,
                        'widgets' => [[
                            'id'       => 'w_wb_hero',
                            'type'     => 'hero',
                            'settings' => [
                                'badge'          => 'Free Live Workshop • Limited Seats',
                                'title'          => 'Modernize Legacy WordPress Sites in Under an Hour',
                                'subtitle'       => 'Watch our step-by-step live walkthrough covering Roots Bedrock, Sage Tailwind, and zero-bloat visual page building.',
                                'primaryLabel'   => 'Reserve My Seat',
                                'primaryUrl'     => '#register',
                                'secondaryLabel' => 'Watch Preview',
                                'secondaryUrl'   => '#preview',
                                'align'          => 'center',
                            ],
                        ]],
                    ]],
                ],
                [
                    'id'       => 'sec_wb_video',
                    'label'    => 'Preview Video & Takeaways',
                    'settings' => ['bg' => 'surface', 'padding' => '64px 24px', 'maxWidth' => '980px'],
                    'columns'  => [[
                        'id'      => 'col_wb_vid',
                        'width'   => 100,
                        'widgets' => [
                            ['id' => 'w_wb_vid', 'type' => 'video-embed', 'settings' => ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'Workshop Trailer']],
                            ['id' => 'w_wb_sp', 'type' => 'spacer-divider', 'settings' => ['height' => 24, 'showDivider' => false]],
                            [
                                'id'       => 'w_wb_grid',
                                'type'     => 'feature-grid',
                                'settings' => [
                                    'columns' => 3,
                                    'items'   => [
                                        ['icon' => '1️⃣', 'title' => 'Zero-Downtime Audit', 'text' => 'Spot PHP 8.4 hazards and autoload bloat in minutes.'],
                                        ['icon' => '2️⃣', 'title' => 'Automated Migration', 'text' => 'Convert legacy builder pages cleanly without losing SEO URLs.'],
                                        ['icon' => '3️⃣', 'title' => 'Production Cutover', 'text' => 'Ship behind hardened Nginx with instant edge cache purging.'],
                                    ],
                                ],
                            ],
                        ],
                    ]],
                ],
                [
                    'id'       => 'sec_wb_reg',
                    'label'    => 'Registration Form',
                    'settings' => ['bg' => 'subtle', 'padding' => '68px 24px', 'maxWidth' => '760px'],
                    'columns'  => [[
                        'id'      => 'col_wb_form',
                        'width'   => 100,
                        'widgets' => [[
                            'id'       => 'w_wb_form',
                            'type'     => 'contact-form',
                            'settings' => ['title' => 'Save Your Free Seat', 'submitLabel' => 'Register Now'],
                        ]],
                    ]],
                ],
            ],
        ];
    }
}

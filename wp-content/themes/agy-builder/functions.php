<?php

declare(strict_types=1);

/**
 * AGY Builder Theme Functions.
 * Elementor-inspired visual page builder theme engineered for WordPress 7.1.5 + AGY Core.
 */

require_once __DIR__ . '/inc/Templates.php';
require_once __DIR__ . '/inc/Renderer.php';
require_once __DIR__ . '/inc/RestController.php';
require_once __DIR__ . '/app/View/Composers/AppComposer.php';
require_once __DIR__ . '/inc/SageBridge.php';

use AgyBuilder\RestController;
use AgyBuilder\SageBridge;
use AgyBuilder\Templates;

add_action('after_setup_theme', static function (): void {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);
    register_nav_menus([
        'primary' => __('Primary Header Menu', 'agy-builder'),
        'footer'  => __('Footer Legal Menu', 'agy-builder'),
    ]);
});

add_action('rest_api_init', [RestController::class, 'register']);

function agy_builder_is_editor_mode(): bool
{
    return isset($_GET['agy_builder']) && $_GET['agy_builder'] === '1' && current_user_can('edit_pages');
}

function agy_builder_current_post_id(): int
{
    $id = get_queried_object_id();
    if ($id > 0) {
        return $id;
    }
    $frontId = (int) get_option('page_on_front');
    if ($frontId > 0) {
        return $frontId;
    }
    // Fallback to Sample Page (ID 2) or Post ID 1 so the front page is always editable.
    return get_post(2) ? 2 : 1;
}

add_action('wp_enqueue_scripts', static function (): void {
    $ver = wp_get_theme()->get('Version') ?: '1.0.0';
    wp_enqueue_style('agy-builder-style', get_stylesheet_uri(), [], $ver);

    // Inject Global Design System CSS custom properties + Theme Builder Custom CSS.
    $g   = RestController::loadGlobals();
    $css = sprintf(
        ':root{--agy-primary:%s;--agy-accent:%s;--agy-font:%s;--agy-radius:%dpx;--agy-container:%dpx;}',
        esc_attr((string) $g['primaryColor']),
        esc_attr((string) $g['accentColor']),
        esc_attr((string) $g['fontFamily']),
        (int) $g['borderRadius'],
        (int) $g['containerMax']
    );
    if (!empty($g['customCss'])) {
        $css .= "\n" . (string) $g['customCss'];
    }
    wp_add_inline_style('agy-builder-style', $css);

    if (agy_builder_is_editor_mode()) {
        wp_enqueue_style('agy-builder-editor', get_template_directory_uri() . '/assets/css/builder-ui.css', ['agy-builder-style'], $ver);
        wp_enqueue_script('agy-builder-app', get_template_directory_uri() . '/assets/js/builder-app.js', [], $ver, true);
        (new SageBridge())->enqueueViteAssets(true);

        $postId        = agy_builder_current_post_id();
        $userTemplates = (array) get_option(RestController::USER_TEMPLATES_OPT, []);
        wp_localize_script('agy-builder-app', 'AGY_BUILDER_BOOT', [
            'postId'    => $postId,
            'postTitle' => get_the_title($postId) ?: get_bloginfo('name'),
            'restUrl'   => esc_url_raw(rest_url(RestController::NAMESPACE)),
            'nonce'     => wp_create_nonce('wp_rest'),
            'exitUrl'   => esc_url_raw(remove_query_arg('agy_builder')),
            'layout'    => RestController::loadLayoutForPost($postId),
            'globals'   => $g,
            'templates' => array_merge(Templates::all(), array_values($userTemplates)),
        ]);
    } else {
        wp_enqueue_script('agy-builder-frontend', get_template_directory_uri() . '/assets/js/frontend-widgets.js', [], $ver, true);
        (new SageBridge())->enqueueViteAssets(false);
    }
});

// Add "Edit with AGY Builder" button to the WordPress Admin Bar.
add_action('admin_bar_menu', static function (\WP_Admin_Bar $bar): void {
    if (!current_user_can('edit_pages') || is_admin()) {
        return;
    }
    $isBuilder = agy_builder_is_editor_mode();
    $bar->add_node([
        'id'    => 'agy-builder-toggle',
        'title' => $isBuilder ? '✕ Exit AGY Builder' : '✦ Edit with AGY Builder',
        'href'  => $isBuilder ? remove_query_arg('agy_builder') : add_query_arg('agy_builder', '1'),
        'meta'  => ['class' => 'agy-adminbar-cta'],
    ]);
}, 95);

// Add "Edit with AGY Builder" row action in WP Admin Pages & Posts list.
add_filter('page_row_actions', static function (array $actions, \WP_Post $post): array {
    if (current_user_can('edit_post', $post->ID)) {
        $url                      = add_query_arg('agy_builder', '1', get_permalink($post->ID));
        $actions['agy_builder']   = sprintf('<a href="%s" style="font-weight:600;color:#4f46e5;">Edit with AGY Builder</a>', esc_url($url));
    }
    return $actions;
}, 10, 2);

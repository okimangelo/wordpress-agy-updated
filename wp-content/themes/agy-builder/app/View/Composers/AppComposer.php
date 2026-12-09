<?php

declare(strict_types=1);

namespace AgyBuilder\View\Composers;

use AgyBuilder\RestController;

/**
 * Roots Sage-style App View Composer.
 *
 * Supplies shared site, environment, and AGY Builder global design tokens
 * to every Blade view rendered through SageBridge.
 */
final class AppComposer
{
    /**
     * @return array<string, mixed>
     */
    public static function with(): array
    {
        $globals = class_exists(RestController::class)
            ? RestController::loadGlobals()
            : [];

        return [
            'siteName'     => function_exists('get_bloginfo') ? (string) \get_bloginfo('name') : 'WordPress AGY',
            'siteTagline'  => function_exists('get_bloginfo') ? (string) \get_bloginfo('description') : '',
            'environment'  => defined('WP_ENV') ? (string) constant('WP_ENV') : 'development',
            'isEditorMode' => function_exists('agy_builder_is_editor_mode') ? (bool) \agy_builder_is_editor_mode() : false,
            'globals'      => $globals,
        ];
    }
}

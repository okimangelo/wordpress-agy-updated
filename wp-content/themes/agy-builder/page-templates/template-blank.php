<?php
/**
 * Template Name: Blank Canvas (No Header / Footer)
 * Template Post Type: page, post
 *
 * Distraction-free landing page / funnel template without site header or footer.
 */

declare(strict_types=1);

use AgyBuilder\Renderer;
use AgyBuilder\RestController;

$globals     = RestController::loadGlobals();
$colorScheme = (string) ($globals['colorScheme'] ?? 'light');
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="color-scheme" content="<?php echo esc_attr($colorScheme); ?>" />
  <?php wp_head(); ?>
</head>
<body <?php body_class(agy_builder_is_editor_mode() ? 'agy-builder-active agy-tpl-blank' : 'agy-tpl-blank'); ?>>
<?php wp_body_open(); ?>

<?php
$postId = agy_builder_current_post_id();
$layout = RestController::loadLayoutForPost($postId);

if (agy_builder_is_editor_mode()) : ?>
  <div id="agy-builder-shell" class="agy-builder-shell" aria-label="AGY Visual Page Builder"></div>
<?php else : ?>
  <main id="primary" class="agy-site-main agy-tpl-blank-main">
    <?php echo Renderer::renderLayout($layout); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
  </main>
<?php endif; ?>

<?php wp_footer(); ?>
</body>
</html>

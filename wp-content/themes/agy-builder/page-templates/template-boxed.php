<?php
/**
 * Template Name: Boxed Reading Width
 * Template Post Type: page, post
 *
 * Centered narrow reading container ideal for long-form articles, documentation, and legal pages.
 */

declare(strict_types=1);

use AgyBuilder\Renderer;
use AgyBuilder\RestController;

get_header();

$postId = agy_builder_current_post_id();
$layout = RestController::loadLayoutForPost($postId);

if (agy_builder_is_editor_mode()) : ?>
  <div id="agy-builder-shell" class="agy-builder-shell" aria-label="AGY Visual Page Builder"></div>
<?php else : ?>
  <div class="agy-tpl-boxed-wrap">
    <main id="primary" class="agy-site-main agy-tpl-boxed-card">
      <?php echo Renderer::renderLayout($layout); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </main>
  </div>
<?php endif;

get_footer();

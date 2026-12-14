<?php
/**
 * Template Name: Left Sidebar
 * Template Post Type: page, post
 *
 * Responsive two-column page layout with a left widget sidebar and AGY Builder content.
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
  <div class="agy-tpl-with-sidebar agy-tpl-sidebar-left">
    <aside class="agy-tpl-sidebar" aria-label="<?php esc_attr_e('Page Sidebar', 'agy-builder'); ?>">
      <?php if (is_active_sidebar('agy-primary-sidebar')) : ?>
        <?php dynamic_sidebar('agy-primary-sidebar'); ?>
      <?php else : ?>
        <div class="agy-sidebar-widget">
          <h3><?php esc_html_e('Sidebar Ready', 'agy-builder'); ?></h3>
          <p><?php esc_html_e('Add widgets in Appearance → Widgets → Primary Sidebar to customize this area.', 'agy-builder'); ?></p>
        </div>
      <?php endif; ?>
    </aside>
    <main id="primary" class="agy-site-main agy-tpl-content">
      <?php echo Renderer::renderLayout($layout); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </main>
  </div>
<?php endif;

get_footer();

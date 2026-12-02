<?php
declare(strict_types=1);

use AgyBuilder\Renderer;
use AgyBuilder\RestController;

get_header();

$postId = agy_builder_current_post_id();
$layout = RestController::loadLayoutForPost($postId);

if (agy_builder_is_editor_mode()) : ?>
  <div id="agy-builder-shell" class="agy-builder-shell" aria-label="AGY Visual Page Builder"></div>
<?php else : ?>
  <main id="primary" class="agy-site-main">
    <?php echo Renderer::renderLayout($layout); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
  </main>
<?php endif;

get_footer();

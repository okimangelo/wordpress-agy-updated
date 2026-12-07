<?php
declare(strict_types=1);
use AgyBuilder\RestController;
$footerGlobals = RestController::loadGlobals();
if (!agy_builder_is_editor_mode()) : ?>
<footer class="agy-site-footer">
  <div class="agy-site-footer-inner">
    <p>&copy; <?php echo esc_html(gmdate('Y')); ?> <?php echo esc_html(!empty($footerGlobals['brandName']) ? (string) $footerGlobals['brandName'] : (string) get_bloginfo('name')); ?> — <?php echo esc_html((string) ($footerGlobals['footerText'] ?: 'Powered by WordPress 7.1.5 + AGY Builder')); ?></p>
  </div>
</footer>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>

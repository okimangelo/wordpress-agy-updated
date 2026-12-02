<?php
declare(strict_types=1);
if (!agy_builder_is_editor_mode()) : ?>
<footer class="agy-site-footer">
  <div class="agy-site-footer-inner">
    <p>&copy; <?php echo esc_html(gmdate('Y')); ?> <?php bloginfo('name'); ?> — Powered by <strong>WordPress 7.1.5 + AGY Builder</strong></p>
  </div>
</footer>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>

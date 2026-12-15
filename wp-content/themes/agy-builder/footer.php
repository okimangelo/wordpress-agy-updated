<?php
declare(strict_types=1);
use AgyBuilder\RestController;
use AgyBuilder\ThemeBuilder;
$footerGlobals = RestController::loadGlobals();
if (!agy_builder_is_editor_mode()) :
    $customFooter = ThemeBuilder::renderActiveFooter();
    if ($customFooter !== null) :
        echo $customFooter; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    else : ?>
<footer class="agy-site-footer">
  <div class="agy-site-footer-inner">
    <?php
    if (function_exists('has_nav_menu') && has_nav_menu('footer')) {
        wp_nav_menu([
            'theme_location'  => 'footer',
            'container'       => 'nav',
            'container_class' => 'agy-footer-nav',
            'menu_class'      => 'agy-footer-menu',
            'depth'           => 1,
            'fallback_cb'     => false,
        ]);
    }
    ?>
    <p>&copy; <?php echo esc_html(gmdate('Y')); ?> <?php echo esc_html(!empty($footerGlobals['brandName']) ? (string) $footerGlobals['brandName'] : (string) get_bloginfo('name')); ?> — <?php echo esc_html((string) ($footerGlobals['footerText'] ?: 'Powered by WordPress 7.1.5 + AGY Builder')); ?></p>
  </div>
</footer>
<?php endif; ?>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>

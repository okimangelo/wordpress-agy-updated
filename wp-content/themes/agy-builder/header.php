<?php
declare(strict_types=1);
use AgyBuilder\RestController;
use AgyBuilder\ThemeBuilder;
$globals     = RestController::loadGlobals();
$colorScheme = (string) ($globals['colorScheme'] ?? 'light');
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="color-scheme" content="<?php echo esc_attr($colorScheme); ?>" />
  <script>
    try {
      var saved = localStorage.getItem('agy-color-scheme');
      if (saved) document.querySelector('meta[name="color-scheme"]').content = saved;
    } catch (e) {}
  </script>
  <?php wp_head(); ?>
</head>
<body <?php body_class(agy_builder_is_editor_mode() ? 'agy-builder-active' : ''); ?>>
<?php wp_body_open(); ?>
<?php if (!agy_builder_is_editor_mode()) : ?>
<?php
$customHeader = ThemeBuilder::renderActiveHeader();
if ($customHeader !== null) :
    echo $customHeader; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
else :
?>
<header class="agy-site-header" id="top">
  <div class="agy-site-header-inner">
    <a class="agy-brand" href="<?php echo esc_url(home_url('/')); ?>">
      <span class="agy-brand-dot" aria-hidden="true">✦</span>
      <span><?php echo esc_html(!empty($globals['brandName']) ? (string) $globals['brandName'] : (string) get_bloginfo('name')); ?></span>
    </a>
    <nav class="agy-site-nav" aria-label="Primary">
      <?php
      if (function_exists('has_nav_menu') && has_nav_menu('primary')) {
          wp_nav_menu([
              'theme_location' => 'primary',
              'container'      => false,
              'menu_class'     => 'agy-nav-menu',
              'depth'          => 2,
              'fallback_cb'    => false,
          ]);
      } else {
          echo '<ul class="agy-nav-menu"><li><a href="' . esc_url(home_url('/')) . '">Home</a></li></ul>';
      }
      ?>
      <?php if (current_user_can('edit_pages')) : ?>
        <a class="agy-nav-cta" href="<?php echo esc_url(add_query_arg('agy_builder', '1')); ?>"><?php echo esc_html((string) ($globals['headerCtaLabel'] ?: '✦ Visual Builder')); ?></a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<?php endif; ?>
<?php endif; ?>

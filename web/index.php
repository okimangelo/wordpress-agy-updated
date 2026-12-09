<?php
/**
 * Roots Bedrock dual-mode webroot front controller.
 */

define('WP_USE_THEMES', true);

$rootDir = dirname(__DIR__);
if (is_file($rootDir . '/web/wp/wp-blog-header.php')) {
    require $rootDir . '/web/wp/wp-blog-header.php';
} else {
    require $rootDir . '/wp-blog-header.php';
}

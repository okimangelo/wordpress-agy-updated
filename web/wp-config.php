<?php
/**
 * Roots Bedrock dual-mode webroot wp-config.php shim.
 * Points to ../config/application.php when serving the application with web/ as DOCUMENT_ROOT.
 */

require_once dirname(__DIR__) . '/config/application.php';
require_once ABSPATH . 'wp-settings.php';

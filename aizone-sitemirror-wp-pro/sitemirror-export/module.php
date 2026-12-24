<?php
defined('ABSPATH') || exit;
if (!defined('SMWP_VERSION')) define('SMWP_VERSION', defined('AI_SITE_IMPORTER_VERSION') ? AI_SITE_IMPORTER_VERSION : '11.0.0');
if (!defined('SMWP_FILE')) define('SMWP_FILE', __FILE__);
if (!defined('SMWP_DIR')) define('SMWP_DIR', __DIR__ . '/');
foreach (['url', 'capture', 'local', 'store', 'recovery', 'discovery', 'quality', 'seo', 'search', 'revision', 'manifest', 'speed', 'pass', 'outside', 'handoff', 'large', 'net', 'pack', 'runner', 'helper', 'exporter', 'plugin'] as $smwp_class) {
    require_once SMWP_DIR . 'includes/class-' . $smwp_class . '.php';
}
add_action('plugins_loaded', [\SiteMirrorWP\Plugin::class, 'boot'], 20);

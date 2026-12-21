<?php

/**
 * Plugin Name: Donel API
 * Plugin URI: https://www.purple-web.ru/
 * Description: Интеграция WooCommerce с API и прайс-листами Donel.
 * Version: 1.0.0
 * Author: Purple Web
 * Author URI: https://www.purple-web.ru/
 * Author Email: hello@purple-web.ru
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Text Domain: donel-api
 */

if (!defined('ABSPATH')) {
    exit;
}

define('DONEL_API_VERSION', '1.0.0');
define('DONEL_API_FILE', __FILE__);
define('DONEL_API_PATH', plugin_dir_path(__FILE__));
define('DONEL_API_URL', plugin_dir_url(__FILE__));

require_once DONEL_API_PATH . 'includes/Core/class-plugin.php';
require_once DONEL_API_PATH . 'includes/Admin/class-admin.php';
require_once DONEL_API_PATH . 'includes/API/class-api-client.php';
require_once DONEL_API_PATH . 'includes/Product/class-product-images.php';
require_once DONEL_API_PATH . 'includes/Product/class-product-sync.php';
require_once DONEL_API_PATH . 'includes/Product/class-product-taxonomies.php';
require_once DONEL_API_PATH . 'includes/Product/class-product-importer.php';
require_once __DIR__ . '/includes/Product/class-product-categories.php';
require_once DONEL_API_PATH . 'includes/Product/class-import-log.php';

register_activation_hook(DONEL_API_FILE, static function () {
    \Donel_API\Product\Import_Log::install();
});

add_action('plugins_loaded', static function () {
    \Donel_API\Core\Plugin::instance()->init();
});

<?php
/**
 * Plugin Name: Address in Estonia SEO Agent
 * Description: WordPress foundation for the future Address in Estonia Growth Agent.
 * Version: 0.5.24
 * Author: Dalanta OÜ
 * Text Domain: addressinestonia-seo-agent
 */

if (!defined('ABSPATH')) {
    exit;
}

define('AISEA_VERSION', '0.5.24');
define('AISEA_FILE', __FILE__);
define('AISEA_PATH', plugin_dir_path(__FILE__));
define('AISEA_URL', plugin_dir_url(__FILE__));
define('AISEA_BASENAME', plugin_basename(__FILE__));

require_once AISEA_PATH . 'autoload.php';

register_activation_hook(__FILE__, [\AddressInEstoniaSEOAgent\Core\Activator::class, 'activate']);
register_deactivation_hook(__FILE__, [\AddressInEstoniaSEOAgent\Core\Deactivator::class, 'deactivate']);

add_action('plugins_loaded', static function (): void {
    \AddressInEstoniaSEOAgent\Plugin::instance()->boot();
});

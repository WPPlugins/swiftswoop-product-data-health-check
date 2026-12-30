<?php
/**
 * Plugin Name:          SwiftSwoop Product Data Health Check for WooCommerce
 * Description:          Scans your WooCommerce catalogue for missing images, thin descriptions, missing prices, weights, SKUs and GTINs, and broken variations. Gives every product a score and a fix list, and shows which products are ready for AI shopping assistants and llms.txt.
 * Version:              1.0.3
 * Requires at least:    6.6
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               SwiftSwoop
 * Author URI:           https://swiftswoop.net/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          swiftswoop-product-data-health-check
 * WC requires at least: 9.2
 * WC tested up to:      11.3
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

defined( 'ABSPATH' ) || exit;

// Another copy of the plugin, for example in its earlier folder, is already running: two copies cannot run together.
if ( defined( 'SWS_PDH_VERSION' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Two copies of Product Data Health Check are active. Please deactivate the older one on the Plugins screen. Your scan results and settings are kept.', 'swiftswoop-product-data-health-check' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'SWS_PDH_VERSION', '1.0.3' );
define( 'SWS_PDH_FILE', __FILE__ );
define( 'SWS_PDH_DIR', plugin_dir_path( __FILE__ ) );
define( 'SWS_PDH_URL', plugin_dir_url( __FILE__ ) );

require_once SWS_PDH_DIR . 'includes/functions.php';

/*
 * Class autoloader: SwiftSwoop\ProductDataHealthCheck\Admin\Products_Page => includes/admin/class-products-page.php.
 * The Pro add-on registers its own autoloader for SwiftSwoop\ProductDataHealthCheck\Pro.
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'SwiftSwoop\\ProductDataHealthCheck\\';
		if ( 0 !== strpos( $class_name, $prefix ) || 0 === strpos( $class_name, $prefix . 'Pro\\' ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$class = array_pop( $parts );
		$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$file  = SWS_PDH_DIR . 'includes/' . $dir . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

// Declare compatibility with WooCommerce's order storage (HPOS) and block checkout.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SWS_PDH_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SWS_PDH_FILE, true );
		}
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		\SwiftSwoop\ProductDataHealthCheck\Store::install();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		\SwiftSwoop\ProductDataHealthCheck\Scanner::cancel();
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'Product Data Health Check needs WooCommerce. Please install and activate WooCommerce first.', 'swiftswoop-product-data-health-check' ) . '</p></div>';
					}
				}
			);
			return;
		}
		\SwiftSwoop\ProductDataHealthCheck\Plugin::instance()->boot();
	}
);

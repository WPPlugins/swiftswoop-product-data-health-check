<?php
/**
 * Plugin bootstrap.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin together. The Pro add-on starts on the sws_pdh_loaded action.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Returns the shared instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks. Called on plugins_loaded once WooCommerce is available.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'admin_init', array( Store::class, 'maybe_upgrade' ) );
		add_action( 'init', array( Scanner::class, 'register' ) );
		if ( is_admin() ) {
			( new Admin\Admin() )->register();
			( new Admin\Exports() )->register();
			Admin\Actions::register();
			Admin\Product_Box::register();
		}

		/**
		 * Fires once Product Data Health Check has registered its hooks. The Pro add-on starts here.
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'sws_pdh_loaded', $this );
	}

	/**
	 * Loads translations: from translate.wordpress.org when installed, otherwise the files in /languages.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		I18n::load( 'swiftswoop-product-data-health-check', SWS_PDH_FILE );
		Checks::flush();
	}
}

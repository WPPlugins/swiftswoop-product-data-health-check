<?php
/**
 * Admin menu, tabs, notices and assets.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck\Admin;

use SwiftSwoop\ProductDataHealthCheck\Checks;
use SwiftSwoop\ProductDataHealthCheck\Scanner;
use SwiftSwoop\ProductDataHealthCheck\Score;
use SwiftSwoop\ProductDataHealthCheck\Settings;
use SwiftSwoop\ProductDataHealthCheck\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Adds Products › Health check and routes its tabs.
 */
final class Admin {

	const PAGE = 'swiftswoop-product-data-health-check';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 30 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( Tip::class, 'enqueue' ) );
		add_filter( 'option_page_capability_' . Settings::GROUP, array( Settings::class, 'capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SWS_PDH_FILE ), array( $this, 'action_links' ) );
		add_action( 'update_option_' . Settings::OPTION, array( Settings_Page::class, 'saved' ), 10, 2 );
		Help_Page::register();
	}

	/**
	 * Adds the submenu under Products.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_submenu_page( 'edit.php?post_type=product', __( 'Product health check', 'swiftswoop-product-data-health-check' ), __( 'Health check', 'swiftswoop-product-data-health-check' ), Settings::capability(), self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Registers the settings option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			Settings::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Admin page URL.
	 *
	 * @param array $args Query arguments, for example tab.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => 'product',
					'page'      => self::PAGE,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Tabs of the admin page.
	 *
	 * @return array<string, array{label: string, render: callable, count?: int}>
	 */
	public static function tabs() {
		$totals = Store::DB_VERSION === get_option( 'sws_pdh_db_version' ) ? Store::totals() : array( 'problems' => 0 );
		$tabs   = array(
			'overview' => array(
				'label'  => __( 'Overview', 'swiftswoop-product-data-health-check' ),
				'render' => array( Overview_Page::class, 'render' ),
			),
			'products' => array(
				'label'  => __( 'Fix list', 'swiftswoop-product-data-health-check' ),
				'render' => array( Products_Page::class, 'render' ),
				'count'  => (int) $totals['problems'],
			),
			'settings' => array(
				'label'  => __( 'Settings', 'swiftswoop-product-data-health-check' ),
				'render' => array( Settings_Page::class, 'render' ),
			),
		);

		/**
		 * Filters the tabs of Products › Health check. Pro adds its bulk fixes, rules and history.
		 *
		 * @param array $tabs Tabs keyed by slug, each with label and render callback.
		 */
		$tabs = (array) apply_filters( 'sws_pdh_admin_tabs', $tabs );

		// Help & FAQ is always the last tab.
		unset( $tabs['help'] );
		$tabs['help'] = array(
			'label'  => __( 'Help & FAQ', 'swiftswoop-product-data-health-check' ),
			'render' => array( Help_Page::class, 'render' ),
		);
		return $tabs;
	}

	/**
	 * Current tab.
	 *
	 * @param array|null $tabs Tabs, when already built.
	 * @return string
	 */
	public static function current_tab( $tabs = null ) {
		$tabs    = null === $tabs ? self::tabs() : $tabs;
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $tabs[ $current ] ) ? $current : 'overview';
	}

	/**
	 * Renders the admin page.
	 *
	 * @return void
	 */
	public function render() {
		self::check_cap();
		Store::maybe_upgrade();
		$tabs    = self::tabs();
		$current = self::current_tab( $tabs );

		echo '<div class="wrap sws-pdh">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Product health check', 'swiftswoop-product-data-health-check' ) . '</h1> ';
		echo '<hr class="wp-header-end">';
		Help_Page::render_howto();
		echo '<nav class="nav-tab-wrapper sws-pdh-tabs" aria-label="' . esc_attr__( 'Health check sections', 'swiftswoop-product-data-health-check' ) . '">';
		foreach ( $tabs as $slug => $tab ) {
			$count = ! empty( $tab['count'] ) ? ' <span class="sws-pdh-count">' . esc_html( number_format_i18n( (int) $tab['count'] ) ) . '</span>' : '';
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s%5$s</a>',
				esc_url( self::url( array( 'tab' => $slug ) ) ),
				$slug === $current ? ' nav-tab-active' : '',
				$slug === $current ? ' aria-current="page"' : '',
				esc_html( $tab['label'] ),
				$count // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			);
		}
		echo '</nav>';

		self::render_notice();
		call_user_func( $tabs[ $current ]['render'] );
		echo '</div>';
	}

	/**
	 * Redirects back to the admin page with a notice.
	 *
	 * @param string $code Notice code.
	 * @param array  $args Query arguments.
	 * @return void
	 */
	public static function redirect( $code, array $args = array() ) {
		wp_safe_redirect( self::url( array_merge( $args, array( 'sws_pdh_notice' => $code ) ) ) );
		exit;
	}

	/**
	 * Stops users without the capability.
	 *
	 * @return void
	 */
	public static function check_cap() {
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'swiftswoop-product-data-health-check' ), 403 );
		}
	}

	/**
	 * Notices after actions.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function notices() {
		$messages = array(
			'scanned'   => array( 'success', __( 'The scan is finished.', 'swiftswoop-product-data-health-check' ) ),
			'ignored'   => array( 'success', __( 'This check is ignored for the product now. You find it under “Ignored” in the Fix list.', 'swiftswoop-product-data-health-check' ) ),
			'unignored' => array( 'success', __( 'The check counts for this product again.', 'swiftswoop-product-data-health-check' ) ),
			'rescanned' => array( 'success', __( 'The product was checked again.', 'swiftswoop-product-data-health-check' ) ),
			'cleared'   => array( 'success', __( 'All results were deleted. Start a new scan to check your products again.', 'swiftswoop-product-data-health-check' ) ),
		);

		/**
		 * Filters the notices shown after admin actions. Each entry is array( type, message ).
		 *
		 * @param array $messages Messages keyed by code.
		 */
		return (array) apply_filters( 'sws_pdh_admin_notices', $messages );
	}

	/**
	 * Shows the result of an action after a redirect, and a reminder after settings changed.
	 *
	 * @return void
	 */
	private static function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$code     = isset( $_GET['sws_pdh_notice'] ) ? sanitize_key( wp_unslash( $_GET['sws_pdh_notice'] ) ) : '';
		$messages = self::notices();
		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}
		$last = Scanner::last();
		if ( ! $last || Scanner::state() ) {
			return;
		}
		if ( get_option( Settings_Page::RESCAN_FLAG ) ) {
			$text = __( 'You changed the settings. Scan again so that every product is checked with them.', 'swiftswoop-product-data-health-check' );
		} elseif ( ! empty( $last['checks'] ) && Checks::signature() !== $last['checks'] ) {
			$text = __( 'The checks changed since the last scan, for example because the Pro add-on was switched on or off. Scan again so that every product is checked with them.', 'swiftswoop-product-data-health-check' );
		} else {
			$text = '';
		}
		if ( '' !== $text ) {
			printf(
				'<div class="notice notice-info"><p>%1$s <a class="button button-small" href="%2$s">%3$s</a></p></div>',
				esc_html( $text ),
				esc_url( self::url( array( 'tab' => 'overview', 'scan' => 'now' ) ) ),
				esc_html__( 'Scan now', 'swiftswoop-product-data-health-check' )
			);
		}
	}

	/**
	 * Loads the admin styles and script on the plugin page, the product screen and the product list.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ours   = false !== strpos( (string) $hook, self::PAGE );
		if ( ! $ours && ! ( $screen && 'product' === $screen->post_type && in_array( $screen->base, array( 'post', 'edit' ), true ) ) ) {
			return;
		}
		wp_enqueue_style( 'sws-pdh-admin', SWS_PDH_URL . 'assets/css/admin.css', array(), SWS_PDH_VERSION );
		if ( ! $ours ) {
			return;
		}
		wp_enqueue_script( 'sws-pdh-admin', SWS_PDH_URL . 'assets/js/admin.js', array(), SWS_PDH_VERSION, true );
		wp_localize_script(
			'sws-pdh-admin',
			'swsPdh',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'sws_pdh_scan' ),
				'done'      => self::url( array( 'tab' => 'overview', 'sws_pdh_notice' => 'scanned' ) ),
				/* translators: 1: products checked so far, 2: all products. */
				'progress'  => __( 'Checked %1$s of %2$s products …', 'swiftswoop-product-data-health-check' ),
				'starting'  => __( 'Starting the scan …', 'swiftswoop-product-data-health-check' ),
				'finishing' => __( 'Almost done: looking for copied descriptions …', 'swiftswoop-product-data-health-check' ),
				'failed'    => __( 'The scan stopped because of an error. Click “Continue” to go on where it stopped.', 'swiftswoop-product-data-health-check' ),
				'confirm'   => __( 'Delete all results and scan every product from the start?', 'swiftswoop-product-data-health-check' ),
				'locale'    => str_replace( '_', '-', determine_locale() ),
			)
		);
	}

	/**
	 * Adds an "Open" link on the plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html_x( 'Open', 'link to open the plugin', 'swiftswoop-product-data-health-check' ) . '</a>' );
		return $links;
	}

	/**
	 * Export buttons.
	 *
	 * @param callable $url_for Function that returns the URL of a format.
	 * @return void
	 */
	public static function export_buttons( $url_for ) {
		echo '<div class="sws-pdh-actions">';
		foreach ( Exports::formats() as $format => $label ) {
			printf(
				'<a class="button" href="%1$s"%2$s>%3$s</a>',
				esc_url( call_user_func( $url_for, $format ) ),
				'print' === $format ? ' target="_blank" rel="noopener"' : '',
				esc_html( $label )
			);
		}
		echo '</div>';
	}

	/**
	 * Score badge.
	 *
	 * @param int  $score Score.
	 * @param bool $large Large badge (overview).
	 * @return string HTML.
	 */
	public static function score_badge( $score, $large = false ) {
		$band   = Score::band( (int) $score );
		$labels = self::band_labels();
		return sprintf(
			'<span class="sws-pdh-score is-%1$s%2$s" title="%3$s">%4$s</span>',
			esc_attr( $band ),
			$large ? ' is-large' : '',
			esc_attr( $labels[ $band ] ),
			esc_html( number_format_i18n( (int) $score ) )
		);
	}

	/**
	 * Names of the score bands.
	 *
	 * @return array<string, string>
	 */
	public static function band_labels() {
		return array(
			'good' => __( 'Good', 'swiftswoop-product-data-health-check' ),
			'fair' => __( 'Needs some work', 'swiftswoop-product-data-health-check' ),
			'poor' => __( 'Needs work', 'swiftswoop-product-data-health-check' ),
		);
	}

	/**
	 * Level badge.
	 *
	 * @param string $level Level.
	 * @return string HTML.
	 */
	public static function level_badge( $level ) {
		$levels = \SwiftSwoop\ProductDataHealthCheck\Checks::levels();
		return '<span class="sws-pdh-level is-' . esc_attr( $level ) . '">' . esc_html( isset( $levels[ $level ] ) ? $levels[ $level ] : $level ) . '</span>';
	}
}

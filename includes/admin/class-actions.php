<?php
/**
 * Scan steps and the actions on single products.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck\Admin;

use SwiftSwoop\ProductDataHealthCheck\Checks;
use SwiftSwoop\ProductDataHealthCheck\Scanner;
use SwiftSwoop\ProductDataHealthCheck\Settings;
use SwiftSwoop\ProductDataHealthCheck\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the scan requests from the browser, ignoring a check for a product, checking one product again and
 * deleting all results.
 */
final class Actions {

	/**
	 * Registers the handlers.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'wp_ajax_sws_pdh_scan', array( self::class, 'scan' ) );
		add_action( 'admin_post_sws_pdh_ignore', array( self::class, 'ignore' ) );
		add_action( 'admin_post_sws_pdh_rescan', array( self::class, 'rescan' ) );
		add_action( 'admin_post_sws_pdh_clear', array( self::class, 'clear' ) );
	}

	/**
	 * One scan request: start, step, restart or cancel. Answers with the progress.
	 *
	 * @return void
	 */
	public static function scan() {
		check_ajax_referer( 'sws_pdh_scan', 'nonce' );
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'swiftswoop-product-data-health-check' ) ), 403 );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'step';
		if ( 'cancel' === $do ) {
			Scanner::cancel();
			wp_send_json_success( array( 'finished' => true ) );
		}
		if ( 'start' === $do || 'restart' === $do ) {
			$state = Scanner::start( 'restart' === $do );
			delete_option( Settings_Page::RESCAN_FLAG );
			wp_send_json_success(
				array(
					'done'     => (int) $state['done'],
					'total'    => (int) $state['total'],
					'finished' => false,
				)
			);
		}
		wp_send_json_success( Scanner::step( 6.0 ) );
	}

	/**
	 * Ignores a check for a product, or counts it again.
	 *
	 * @return void
	 */
	public static function ignore() {
		check_admin_referer( 'sws_pdh_ignore' );
		Admin::check_cap();
		$product_id = isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0;
		$check      = isset( $_GET['check'] ) ? sanitize_key( wp_unslash( $_GET['check'] ) ) : '';
		$ignore     = ! empty( $_GET['ignore'] );
		if ( $product_id && '' !== $check && current_user_can( 'edit_post', $product_id ) ) {
			Store::set_ignored( $product_id, $check, $ignore );
		}
		self::back( $ignore ? 'ignored' : 'unignored' );
	}

	/**
	 * Checks one product again.
	 *
	 * @return void
	 */
	public static function rescan() {
		check_admin_referer( 'sws_pdh_rescan' );
		Admin::check_cap();
		$product_id = isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0;
		if ( $product_id ) {
			Scanner::rescan( $product_id );
		}
		self::back( 'rescanned' );
	}

	/**
	 * Deletes all results.
	 *
	 * @return void
	 */
	public static function clear() {
		check_admin_referer( 'sws_pdh_clear' );
		Admin::check_cap();
		Scanner::cancel();
		Store::clear();
		delete_option( Scanner::LAST );
		Admin::redirect( 'cleared', array( 'tab' => 'overview' ) );
	}

	/**
	 * Goes back to the page the action came from, with a notice.
	 *
	 * @param string $code Notice code.
	 * @return void
	 */
	private static function back( $code ) {
		$back = wp_get_referer();
		$back = $back ? remove_query_arg( array( 'sws_pdh_notice' ), $back ) : Admin::url( array( 'tab' => 'products' ) );
		wp_safe_redirect( add_query_arg( 'sws_pdh_notice', $code, $back ) );
		exit;
	}

	/**
	 * URL that ignores a check for a product (or counts it again).
	 *
	 * @param int    $product_id Product id.
	 * @param string $check      Check id.
	 * @param bool   $ignore     Ignore or count again.
	 * @return string
	 */
	public static function ignore_url( $product_id, $check, $ignore = true ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'sws_pdh_ignore',
					'product' => (int) $product_id,
					'check'   => (string) $check,
					'ignore'  => $ignore ? '1' : '0',
				),
				admin_url( 'admin-post.php' )
			),
			'sws_pdh_ignore'
		);
	}

	/**
	 * URL that checks a product again.
	 *
	 * @param int $product_id Product id.
	 * @return string
	 */
	public static function rescan_url( $product_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'sws_pdh_rescan',
					'product' => (int) $product_id,
				),
				admin_url( 'admin-post.php' )
			),
			'sws_pdh_rescan'
		);
	}

	/**
	 * A finding line as HTML: level, label, detail, and an Ignore link.
	 *
	 * @param array $line       Line of Findings::lines().
	 * @param int   $product_id Product id.
	 * @param bool  $help       Show how to fix it below.
	 * @return string
	 */
	public static function line_html( array $line, $product_id, $help = false ) {
		$html  = '<li class="sws-pdh-finding is-' . esc_attr( $line['level'] ) . ( $line['ignored'] ? ' is-ignored' : '' ) . '">';
		$html .= Admin::level_badge( $line['level'] ) . ' ';
		$html .= '<strong title="' . esc_attr( $line['help'] ) . '">' . esc_html( $line['label'] ) . '</strong>';
		if ( '' !== $line['detail'] ) {
			$html .= '<span class="sws-pdh-detail">: ' . $line['detail'] . '</span>';
		}
		if ( $help && '' !== $line['help'] && ! $line['ignored'] ) {
			$html .= '<span class="sws-pdh-help">' . esc_html( $line['help'] ) . '</span>';
		}
		$html .= ' <a class="sws-pdh-ignore" href="' . esc_url( self::ignore_url( $product_id, $line['check'], ! $line['ignored'] ) ) . '">' . ( $line['ignored'] ? esc_html__( 'Count again', 'swiftswoop-product-data-health-check' ) : esc_html__( 'Ignore', 'swiftswoop-product-data-health-check' ) ) . '</a>';
		$html .= '</li>';
		return $html;
	}

	/**
	 * Whether a check id exists (also for links from older pages).
	 *
	 * @param string $check Check id.
	 * @return bool
	 */
	public static function check_exists( $check ) {
		return null !== Checks::get( $check );
	}
}

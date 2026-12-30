<?php
/**
 * Small "?" help icons that explain a term, such as a column heading or a score.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Prints a "?" button with a short explanation next to a term. The explanation shows on mouse hover, on keyboard
 * focus and on a tap (phones), and Escape or a tap elsewhere closes it. Screen readers read it as the button's
 * description. The visible help texts on the pages stay; a tip only explains a term that needs it.
 */
final class Tip {

	/**
	 * Script and style handle.
	 */
	const HANDLE = 'sws-pdh-tip';

	/**
	 * Running number for unique ids on one page.
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * Registers the style and script on every admin screen, and loads them in the page head on the plugin's own
	 * pages. On other screens (a product or order screen), html() loads them when the first tip is printed.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function enqueue( $hook = '' ) {
		self::register();
		if ( false !== strpos( (string) $hook, Admin::PAGE ) ) {
			wp_enqueue_style( self::HANDLE );
			wp_enqueue_script( self::HANDLE );
		}
	}

	/**
	 * Registers the style and script once.
	 *
	 * @return void
	 */
	private static function register() {
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_register_style( self::HANDLE, SWS_PDH_URL . 'assets/css/tip.css', array(), SWS_PDH_VERSION );
			wp_register_script( self::HANDLE, SWS_PDH_URL . 'assets/js/tip.js', array(), SWS_PDH_VERSION, true );
		}
	}

	/**
	 * Returns the HTML of a tip.
	 *
	 * @param string $text Explanation, plain text (escaped here).
	 * @return string
	 */
	public static function html( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return '';
		}
		self::register();
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
		++self::$count;
		$id = self::HANDLE . '-' . self::$count;
		return sprintf(
			'<span class="sws-pdh-tip"><button type="button" class="sws-pdh-tip-btn" aria-label="%1$s" aria-describedby="%2$s"><span aria-hidden="true">?</span></button><span class="sws-pdh-tip-text" id="%2$s" role="tooltip" hidden>%3$s</span></span>',
			esc_attr__( 'More information', 'swiftswoop-product-data-health-check' ),
			esc_attr( $id ),
			esc_html( $text )
		);
	}

	/**
	 * Prints a tip.
	 *
	 * @param string $text Explanation, plain text.
	 * @return void
	 */
	public static function e( $text ) {
		echo self::html( $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in html().
	}
}

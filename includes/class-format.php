<?php
/**
 * Numbers and dates as text.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Money and dates as plain text in the shop's format and language.
 */
final class Format {

	/**
	 * Decimals of the shop currency.
	 *
	 * @return int
	 */
	public static function decimals() {
		return function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
	}

	/**
	 * Decimal separator of the shop.
	 *
	 * @return string
	 */
	public static function decimal_separator() {
		return function_exists( 'wc_get_price_decimal_separator' ) ? (string) wc_get_price_decimal_separator() : '.';
	}

	/**
	 * Money as plain text: "1.234,50 €". Negative amounts get a real minus sign.
	 *
	 * @param float  $value    Amount.
	 * @param string $currency Currency code, or '' for the shop currency.
	 * @return string
	 */
	public static function money( $value, $currency = '' ) {
		$value = round( (float) $value, 2 );
		if ( 0.0 === $value ) {
			$value = 0.0;
		}
		if ( function_exists( 'wc_price' ) ) {
			$args = $currency ? array( 'currency' => $currency ) : array();
			$text = trim( html_entity_decode( wp_strip_all_tags( wc_price( abs( $value ), $args ) ), ENT_QUOTES, 'UTF-8' ) );
			return ( $value < 0 ? '−' : '' ) . $text;
		}
		return number_format( $value, 2 );
	}

	/**
	 * Money as a number for input fields: "1234,50".
	 *
	 * @param float $value Amount.
	 * @return string
	 */
	public static function number( $value ) {
		return number_format( round( (float) $value, self::decimals() ), self::decimals(), self::decimal_separator(), '' );
	}

	/**
	 * A date (Y-m-d) in the site's date format.
	 *
	 * @param string $date Y-m-d.
	 * @return string
	 */
	public static function date( $date ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ) {
			return '';
		}
		return wp_date( (string) get_option( 'date_format' ), strtotime( $date . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * A short date (Y-m-d) for table cells.
	 *
	 * @param string $date Y-m-d.
	 * @return string
	 */
	public static function short_date( $date ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $date ) ) {
			return '';
		}
		/* translators: Short date format for table cells, see https://www.php.net/manual/datetime.format.php. */
		$format = _x( 'Y-m-d', 'short date', 'swiftswoop-product-data-health-check' );
		return wp_date( $format, strtotime( $date . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * A UTC time from the database in the site's date and time format.
	 *
	 * @param string $datetime Y-m-d H:i:s UTC.
	 * @return string
	 */
	public static function datetime( $datetime ) {
		$stamp = $datetime ? strtotime( $datetime . ' UTC' ) : false;
		if ( ! $stamp || $stamp < 86400 ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $stamp );
	}

	/**
	 * A month (Y-m) as "December 2026".
	 *
	 * @param string $month Y-m.
	 * @return string
	 */
	public static function month( $month ) {
		if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', (string) $month ) ) {
			return '';
		}
		return wp_date( 'F Y', strtotime( $month . '-15 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * A weight in kg as text: "2,5 kg".
	 *
	 * @param float $kg Weight in kg.
	 * @return string
	 */
	public static function weight( $kg ) {
		$kg = round( (float) $kg, 2 );
		if ( $kg <= 0 ) {
			return '';
		}
		$decimals = abs( $kg - round( $kg ) ) < 0.005 ? 0 : ( abs( $kg * 10 - round( $kg * 10 ) ) < 0.05 ? 1 : 2 );
		/* translators: %s: weight in kilograms. */
		return sprintf( __( '%s kg', 'swiftswoop-product-data-health-check' ), number_format( $kg, $decimals, self::decimal_separator(), '' ) );
	}

	/**
	 * Money with a plus sign for gains: "+1,20 €", "−3,40 €".
	 *
	 * @param float  $value    Amount.
	 * @param string $currency Currency code, or '' for the shop currency.
	 * @return string
	 */
	public static function signed( $value, $currency = '' ) {
		$value = round( (float) $value, 2 );
		return ( $value > 0 ? '+' : '' ) . self::money( $value, $currency );
	}
}

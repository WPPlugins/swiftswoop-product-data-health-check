<?php
/**
 * GTIN, EAN, UPC and ISBN numbers.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans and validates product codes: GTIN-8 (EAN-8), GTIN-12 (UPC-A), GTIN-13 (EAN-13, ISBN-13), GTIN-14 and
 * the old ten-character ISBN. Works without WordPress.
 */
final class Gtin {

	/** Lengths of GTIN numbers. */
	const LENGTHS = array( 8, 12, 13, 14 );

	/**
	 * Removes spaces, dashes and dots that people type into codes: "400 638133393-2" => "4006381333932".
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function clean( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = strtoupper( trim( (string) $value ) );
		return (string) preg_replace( '/[\s\-\.\x{00A0}\x{2009}\x{202F}]+/u', '', $value );
	}

	/**
	 * GS1 check digit of the digits before it.
	 *
	 * @param string $body Digits without the check digit.
	 * @return int
	 */
	public static function check_digit( $body ) {
		$sum    = 0;
		$weight = 3;
		for ( $i = strlen( $body ) - 1; $i >= 0; $i-- ) {
			$sum   += (int) $body[ $i ] * $weight;
			$weight = 3 === $weight ? 1 : 3;
		}
		return ( 10 - ( $sum % 10 ) ) % 10;
	}

	/**
	 * Check character of a ten-character ISBN (0–9 or X).
	 *
	 * @param string $body First nine digits.
	 * @return string
	 */
	public static function isbn10_check( $body ) {
		$sum = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$sum += (int) $body[ $i ] * ( 10 - $i );
		}
		$check = ( 11 - ( $sum % 11 ) ) % 11;
		return 10 === $check ? 'X' : (string) $check;
	}

	/**
	 * Validates a code.
	 *
	 * @param mixed $value Raw value.
	 * @return array{ok: bool, reason: string, expected?: string} Reason: '' when ok, otherwise empty, chars, length,
	 *                                                            digit (wrong check digit, with the expected one) or
	 *                                                            zeros (only zeros).
	 */
	public static function validate( $value ) {
		$code = self::clean( $value );
		if ( '' === $code ) {
			return array(
				'ok'     => false,
				'reason' => 'empty',
			);
		}
		if ( 10 === strlen( $code ) && preg_match( '/^\d{9}[\dX]$/', $code ) ) {
			$expected = self::isbn10_check( substr( $code, 0, 9 ) );
			return $expected === $code[9]
				? array(
					'ok'     => true,
					'reason' => '',
				)
				: array(
					'ok'       => false,
					'reason'   => 'digit',
					'expected' => $expected,
				);
		}
		if ( ! ctype_digit( $code ) ) {
			return array(
				'ok'     => false,
				'reason' => 'chars',
			);
		}
		if ( ! in_array( strlen( $code ), self::LENGTHS, true ) ) {
			return array(
				'ok'     => false,
				'reason' => 'length',
			);
		}
		if ( '' === trim( $code, '0' ) ) {
			return array(
				'ok'     => false,
				'reason' => 'zeros',
			);
		}
		$expected = self::check_digit( substr( $code, 0, -1 ) );
		if ( (int) substr( $code, -1 ) !== $expected ) {
			return array(
				'ok'       => false,
				'reason'   => 'digit',
				'expected' => (string) $expected,
			);
		}
		return array(
			'ok'     => true,
			'reason' => '',
		);
	}

	/**
	 * Whether a code is valid.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function is_valid( $value ) {
		return self::validate( $value )['ok'];
	}

	/**
	 * Key for finding the same product code written two ways: GTIN-12/13/14 padded to 14 digits, so the UPC
	 * 012345678905 and the EAN 0012345678905 count as the same number.
	 *
	 * @param mixed $value Raw value.
	 * @return string '' for an empty value.
	 */
	public static function key( $value ) {
		$code = self::clean( $value );
		if ( '' === $code ) {
			return '';
		}
		if ( ctype_digit( $code ) && in_array( strlen( $code ), array( 12, 13, 14 ), true ) ) {
			return str_pad( $code, 14, '0', STR_PAD_LEFT );
		}
		return $code;
	}
}

<?php
/**
 * Plugin settings.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and cleans the settings stored in the sws_pdh_settings option.
 */
final class Settings {

	const OPTION = 'sws_pdh_settings';
	const GROUP  = 'sws_pdh_settings_group';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$decimal  = function_exists( 'wc_get_price_decimal_separator' ) ? wc_get_price_decimal_separator() : '.';
		$defaults = array(
			'checks'          => array(),
			'min_words'       => 50,
			'min_image'       => 800,
			'max_title'       => 150,
			'gtin_meta'       => '',
			'include_private' => 'no',
			'include_drafts'  => 'no',
			'list_column'     => 'yes',
			'csv_delimiter'   => ',' === $decimal ? ';' : ',',
			'delete_data'     => 'no',
		);

		/**
		 * Filters the default settings. Pro adds its own keys.
		 *
		 * @param array $defaults Defaults.
		 */
		return (array) apply_filters( 'sws_pdh_settings_defaults', $defaults );
	}

	/**
	 * All settings merged with the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Saves some settings, keeping the others.
	 *
	 * @param array $values Key => value.
	 * @return void
	 */
	public static function update( array $values ) {
		update_option( self::OPTION, self::sanitize( array_merge( self::all(), $values ) ) );
	}

	/**
	 * Capability needed to use the plugin.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability needed to see the health check and change its settings.
		 *
		 * @param string $capability Capability, manage_woocommerce by default.
		 */
		return (string) apply_filters( 'sws_pdh_capability', 'manage_woocommerce' );
	}

	/**
	 * Ids of the checks that are on.
	 *
	 * @return string[]
	 */
	public static function enabled_checks() {
		$switches = self::get( 'checks' );
		return Checks::enabled( is_array( $switches ) ? $switches : array() );
	}

	/**
	 * Post statuses of the products that are checked.
	 *
	 * @return string[]
	 */
	public static function statuses() {
		$statuses = array( 'publish' );
		if ( 'yes' === self::get( 'include_private' ) ) {
			$statuses[] = 'private';
		}
		if ( 'yes' === self::get( 'include_drafts' ) ) {
			$statuses[] = 'draft';
			$statuses[] = 'pending';
			$statuses[] = 'future';
		}

		/**
		 * Filters the post statuses of the products that are checked.
		 *
		 * @param string[] $statuses Statuses.
		 */
		return array_values( array_unique( array_map( 'sanitize_key', (array) apply_filters( 'sws_pdh_statuses', $statuses ) ) ) );
	}

	/**
	 * Cleans settings before they are saved.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$clean    = array();

		$checks = array();
		if ( isset( $input['checks'] ) && is_array( $input['checks'] ) ) {
			foreach ( $input['checks'] as $id => $on ) {
				$id = sanitize_key( (string) $id );
				if ( '' !== $id ) {
					$checks[ $id ] = ! empty( $on ) && 'no' !== $on;
				}
			}
		}
		$clean['checks'] = $checks;

		$clean['min_words'] = self::int_in( $input, 'min_words', $defaults['min_words'], 1, 2000 );
		$clean['min_image'] = self::int_in( $input, 'min_image', $defaults['min_image'], 50, 5000 );
		$clean['max_title'] = self::int_in( $input, 'max_title', $defaults['max_title'], 20, 500 );

		$meta               = isset( $input['gtin_meta'] ) ? trim( sanitize_text_field( wp_unslash( (string) $input['gtin_meta'] ) ) ) : '';
		$clean['gtin_meta'] = preg_match( '/^[A-Za-z0-9_\-:]{1,64}$/', $meta ) ? $meta : '';

		foreach ( array( 'include_private', 'include_drafts', 'list_column', 'delete_data' ) as $key ) {
			$clean[ $key ] = isset( $input[ $key ] ) && 'yes' === $input[ $key ] ? 'yes' : 'no';
		}
		$clean['csv_delimiter'] = isset( $input['csv_delimiter'] ) && in_array( $input['csv_delimiter'], array( ',', ';' ), true ) ? $input['csv_delimiter'] : $defaults['csv_delimiter'];

		/**
		 * Filters the cleaned settings. Pro cleans its own keys here.
		 *
		 * @param array $clean Cleaned settings.
		 * @param array $input Raw input.
		 */
		return (array) apply_filters( 'sws_pdh_sanitize_settings', $clean, $input );
	}

	/**
	 * A whole number from the input, limited to a range.
	 *
	 * @param array  $input   Input.
	 * @param string $key     Key.
	 * @param int    $default Default.
	 * @param int    $min     Lowest value.
	 * @param int    $max     Highest value.
	 * @return int
	 */
	private static function int_in( array $input, $key, $default, $min, $max ) {
		if ( ! isset( $input[ $key ] ) || ! is_numeric( $input[ $key ] ) ) {
			return (int) $default;
		}
		return max( $min, min( $max, (int) $input[ $key ] ) );
	}
}

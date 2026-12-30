<?php
/**
 * Functions for other plugins.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only access to the scan results: sws_pdh_product_health() and sws_pdh_ai_ready_ids().
 */
final class Api {

	/**
	 * Health of a product.
	 *
	 * @param int $product_id Product or variation id.
	 * @return array|null
	 */
	public static function product_health( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id <= 0 || Store::DB_VERSION !== get_option( 'sws_pdh_db_version' ) ) {
			return null;
		}
		if ( 'product_variation' === get_post_type( $product_id ) ) {
			$product_id = (int) wp_get_post_parent_id( $product_id );
		}
		$row = Store::product( $product_id );
		if ( ! $row ) {
			return null;
		}
		$checks   = array();
		$findings = Store::findings( array( $product_id ) );
		foreach ( (array) $findings[ $product_id ] as $finding ) {
			if ( empty( $finding['ignored'] ) ) {
				$checks[ $finding['check'] ] = true;
			}
		}
		return array(
			'score'    => (int) $row['score'],
			'ai_ready' => (bool) $row['ai_ready'],
			'problems' => (int) $row['problems'],
			'warnings' => (int) $row['warnings'],
			'tips'     => (int) $row['tips'],
			'checks'   => Checks::sort( array_keys( $checks ) ),
			'scanned'  => (string) $row['scanned_at'],
		);
	}

	/**
	 * Ids of the products that are ready for AI shopping.
	 *
	 * @return int[]|null
	 */
	public static function ai_ready_ids() {
		global $wpdb;
		if ( Store::DB_VERSION !== get_option( 'sws_pdh_db_version' ) || ! Scanner::last() ) {
			return null;
		}
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT product_id FROM %i WHERE ai_ready = 1 ORDER BY product_id', Store::table( 'products' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

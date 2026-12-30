<?php
/**
 * Functions for other plugins and the Pro add-on.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcut to the plugin instance, for integrations and the Pro add-on.
 *
 * @return \SwiftSwoop\ProductDataHealthCheck\Plugin
 */
function sws_pdh() {
	return \SwiftSwoop\ProductDataHealthCheck\Plugin::instance();
}

/**
 * Health of a product from the last scan, for other plugins (for example an llms.txt generator that leaves out
 * products that are not ready).
 *
 * @param int $product_id Product id (a variation id gives its product).
 * @return array|null Null when the product was not checked (not published, or no scan yet). Otherwise: score
 *                    (0–100), ai_ready (bool), problems, warnings, tips (number of failed checks), checks (ids of
 *                    the failed checks, problems first) and scanned (UTC date and time).
 */
function sws_pdh_product_health( $product_id ) {
	return \SwiftSwoop\ProductDataHealthCheck\Api::product_health( (int) $product_id );
}

/**
 * Ids of the checked products that are ready for AI shopping assistants and llms.txt: with a picture, a real
 * description, a price, a real category and no placeholder text or broken variations.
 *
 * @return int[]|null Null before the first scan.
 */
function sws_pdh_ai_ready_ids() {
	return \SwiftSwoop\ProductDataHealthCheck\Api::ai_ready_ids();
}

<?php
/**
 * The checks and what they mean.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Definitions of every check: group, level, label, how to fix it, whether it counts for "Ready for AI shopping",
 * and whether it is on by default. The Pro add-on adds its own checks through the sws_pdh_checks filter.
 */
final class Checks {

	const PROBLEM = 'problem';
	const WARNING = 'warning';
	const TIP     = 'tip';

	/**
	 * Cached definitions per locale.
	 *
	 * @var array<string, array>
	 */
	private static $cache = array();

	/**
	 * Groups in display order.
	 *
	 * @return array<string, string> Group => label.
	 */
	public static function groups() {
		$groups = array(
			'images'     => __( 'Images', 'swiftswoop-product-data-health-check' ),
			'texts'      => __( 'Title and description', 'swiftswoop-product-data-health-check' ),
			'price'      => __( 'Price and stock', 'swiftswoop-product-data-health-check' ),
			'shipping'   => __( 'Weight and size', 'swiftswoop-product-data-health-check' ),
			'codes'      => __( 'SKU and GTIN', 'swiftswoop-product-data-health-check' ),
			'variations' => __( 'Variations', 'swiftswoop-product-data-health-check' ),
			'categories' => __( 'Categories and brand', 'swiftswoop-product-data-health-check' ),
		);

		/**
		 * Filters the groups of checks. Pro adds its own.
		 *
		 * @param array $groups Group => label.
		 */
		return (array) apply_filters( 'sws_pdh_check_groups', $groups );
	}

	/**
	 * Levels with their labels.
	 *
	 * @return array<string, string>
	 */
	public static function levels() {
		return array(
			self::PROBLEM => __( 'Problem', 'swiftswoop-product-data-health-check' ),
			self::WARNING => __( 'Warning', 'swiftswoop-product-data-health-check' ),
			self::TIP     => __( 'Tip', 'swiftswoop-product-data-health-check' ),
		);
	}

	/**
	 * Points a failed check takes off the score of 100.
	 *
	 * @param string $level Level.
	 * @return int
	 */
	public static function penalty( $level ) {
		$penalties = array(
			self::PROBLEM => 25,
			self::WARNING => 10,
			self::TIP     => 3,
		);
		return isset( $penalties[ $level ] ) ? $penalties[ $level ] : 0;
	}

	/**
	 * All checks.
	 *
	 * @return array<string, array{group: string, level: string, label: string, help: string, ai: bool, on: bool, pro?: bool}>
	 */
	public static function all() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : 'en_US';
		if ( isset( self::$cache[ $locale ] ) ) {
			return self::$cache[ $locale ];
		}

		$checks = array(
			// Images.
			'no_image'              => array( 'images', self::PROBLEM, __( 'No product image', 'swiftswoop-product-data-health-check' ), __( 'Add a picture under “Product image” on the product page. Products without a picture sell less and look broken in Google Shopping and in AI answers.', 'swiftswoop-product-data-health-check' ), true ),
			'broken_image'          => array( 'images', self::PROBLEM, __( 'Image file is missing', 'swiftswoop-product-data-health-check' ), __( 'The product points to an image that was deleted from the media library or from the server. Remove it from the product and upload it again.', 'swiftswoop-product-data-health-check' ), true ),
			'small_image'           => array( 'images', self::WARNING, __( 'Image is small', 'swiftswoop-product-data-health-check' ), __( 'Upload a larger picture. Shops and Google zoom into product pictures, and small ones look blurry. You set the minimum size in Settings.', 'swiftswoop-product-data-health-check' ), false ),
			'no_alt'                => array( 'images', self::TIP, __( 'Image without alt text', 'swiftswoop-product-data-health-check' ), __( 'Open the image in the media library and fill in “Alternative text”, for example the product name and colour. Screen readers, Google Images and AI assistants read it.', 'swiftswoop-product-data-health-check' ), false ),
			'no_gallery'            => array( 'images', self::TIP, __( 'Only one image', 'swiftswoop-product-data-health-check' ), __( 'Add more pictures under “Product gallery”: other sides, details, the product in use.', 'swiftswoop-product-data-health-check' ), false ),
			// Title and description.
			'no_description'        => array( 'texts', self::PROBLEM, __( 'No description', 'swiftswoop-product-data-health-check' ), __( 'Write a description in the big text box of the product. Say what it is, what it is made of, the sizes and who it is for. AI assistants and search engines can only recommend what they can read.', 'swiftswoop-product-data-health-check' ), true ),
			'thin_description'      => array( 'texts', self::WARNING, __( 'Description is very short', 'swiftswoop-product-data-health-check' ), __( 'Add detail: material, size, use, care, what is in the box. You set the minimum number of words in Settings.', 'swiftswoop-product-data-health-check' ), true ),
			'no_excerpt'            => array( 'texts', self::WARNING, __( 'No short description', 'swiftswoop-product-data-health-check' ), __( 'Fill in “Product short description” below the big text box: one or two sentences that most themes show next to the price.', 'swiftswoop-product-data-health-check' ), false ),
			'placeholder_text'      => array( 'texts', self::PROBLEM, __( 'Placeholder text', 'swiftswoop-product-data-health-check' ), __( 'The product still has filler text such as “Lorem ipsum” or “TODO”. Replace it with the real text.', 'swiftswoop-product-data-health-check' ), true ),
			'title_caps'            => array( 'texts', self::TIP, __( 'Title in capital letters', 'swiftswoop-product-data-health-check' ), __( 'Write the title in normal upper and lower case. Titles in capitals look like shouting, and Google Shopping may reject them.', 'swiftswoop-product-data-health-check' ), false ),
			'title_long'            => array( 'texts', self::WARNING, __( 'Title is very long', 'swiftswoop-product-data-health-check' ), __( 'Keep the title short and clear: brand, product, the most important detail. Google Shopping cuts titles after 150 characters.', 'swiftswoop-product-data-health-check' ), false ),
			'duplicate_title'       => array( 'texts', self::WARNING, __( 'Same title as another product', 'swiftswoop-product-data-health-check' ), __( 'Give each product its own title, for example with the colour or size, so customers and search engines can tell them apart.', 'swiftswoop-product-data-health-check' ), false ),
			'duplicate_description' => array( 'texts', self::WARNING, __( 'Same description as another product', 'swiftswoop-product-data-health-check' ), __( 'Write a description of its own for each product. Copied text ranks worse in search engines.', 'swiftswoop-product-data-health-check' ), false ),
			// Price and stock.
			'no_price'              => array( 'price', self::PROBLEM, __( 'No price', 'swiftswoop-product-data-health-check' ), __( 'Without a price, customers cannot add the product to the cart. Enter the regular price.', 'swiftswoop-product-data-health-check' ), true ),
			'zero_price'            => array( 'price', self::WARNING, __( 'Price is 0', 'swiftswoop-product-data-health-check' ), __( 'The product is free. If that is not on purpose, enter the right price.', 'swiftswoop-product-data-health-check' ), false ),
			'sale_not_lower'        => array( 'price', self::PROBLEM, __( 'Sale price not lower than regular price', 'swiftswoop-product-data-health-check' ), __( 'The sale price must be lower than the regular price. Correct one of them or remove the sale price.', 'swiftswoop-product-data-health-check' ), false ),
			'sale_ended'            => array( 'price', self::WARNING, __( 'Sale ended, sale price still set', 'swiftswoop-product-data-health-check' ), __( 'The sale end date has passed, but the sale price is still there. Remove the sale price or set new sale dates.', 'swiftswoop-product-data-health-check' ), false ),
			'negative_stock'        => array( 'price', self::WARNING, __( 'Stock below zero', 'swiftswoop-product-data-health-check' ), __( 'More was sold than you had in stock. Count the stock and correct the number.', 'swiftswoop-product-data-health-check' ), false ),
			'no_stock_number'       => array( 'price', self::WARNING, __( 'Stock tracking on, but no stock number', 'swiftswoop-product-data-health-check' ), __( 'Under Inventory, stock management is switched on but the quantity is empty. Enter the quantity or switch stock management off.', 'swiftswoop-product-data-health-check' ), false ),
			// Weight and size.
			'no_weight'             => array( 'shipping', self::WARNING, __( 'No weight', 'swiftswoop-product-data-health-check' ), __( 'Enter the weight under Shipping. Shipping costs by weight, shipping labels and carrier plugins need it.', 'swiftswoop-product-data-health-check' ), false ),
			'no_dimensions'         => array( 'shipping', self::TIP, __( 'No dimensions', 'swiftswoop-product-data-health-check' ), __( 'Enter length, width and height under Shipping. Customers like to know the size, and some carriers charge by size.', 'swiftswoop-product-data-health-check' ), false ),
			// SKU and GTIN.
			'no_sku'                => array( 'codes', self::WARNING, __( 'No SKU', 'swiftswoop-product-data-health-check' ), __( 'Enter an SKU (your own article number) under Inventory. Stock lists, imports and product feeds need it, and so does each variation.', 'swiftswoop-product-data-health-check' ), false ),
			'duplicate_sku'         => array( 'codes', self::PROBLEM, __( 'SKU used twice', 'swiftswoop-product-data-health-check' ), __( 'Two products share one SKU, so imports and stock syncs can update the wrong one. Give each product its own SKU.', 'swiftswoop-product-data-health-check' ), false ),
			'no_gtin'               => array( 'codes', self::WARNING, __( 'No GTIN or EAN', 'swiftswoop-product-data-health-check' ), __( 'Enter the barcode number (GTIN, EAN, UPC or ISBN) from the packaging under Inventory. Google Shopping and price comparison sites need it for branded products. Downloads and services are not checked. Products you make yourself have none: then switch this check off in Settings.', 'swiftswoop-product-data-health-check' ), false ),
			'invalid_gtin'          => array( 'codes', self::PROBLEM, __( 'GTIN is not valid', 'swiftswoop-product-data-health-check' ), __( 'The barcode number has the wrong length or a wrong last digit, so it was probably mistyped. Copy it again from the packaging.', 'swiftswoop-product-data-health-check' ), false ),
			'duplicate_gtin'        => array( 'codes', self::PROBLEM, __( 'Same GTIN on two products', 'swiftswoop-product-data-health-check' ), __( 'Each product and each variation needs its own barcode number. Check which of them has the wrong one.', 'swiftswoop-product-data-health-check' ), false ),
			// Variations.
			'no_variations'         => array( 'variations', self::PROBLEM, __( 'Variable product without variations', 'swiftswoop-product-data-health-check' ), __( 'Customers cannot buy a variable product that has no variations. Under Variations, click “Generate variations” or change the product type to simple.', 'swiftswoop-product-data-health-check' ), true ),
			'all_variations_off'    => array( 'variations', self::PROBLEM, __( 'All variations are switched off', 'swiftswoop-product-data-health-check' ), __( 'Every variation has “Enabled” unticked, so the product cannot be bought. Tick “Enabled” on the variations you sell.', 'swiftswoop-product-data-health-check' ), true ),
			'variation_any'         => array( 'variations', self::TIP, __( 'Variation accepts “Any” value', 'swiftswoop-product-data-health-check' ), __( 'A variation set to “Any …” lets customers pick combinations you may not sell. Set the exact value, unless that is on purpose.', 'swiftswoop-product-data-health-check' ), false ),
			'variation_orphan'      => array( 'variations', self::PROBLEM, __( 'Variation uses a value the product no longer has', 'swiftswoop-product-data-health-check' ), __( 'The variation uses an attribute value that was removed from the product, so customers cannot choose it. Pick a value that exists, or delete the variation.', 'swiftswoop-product-data-health-check' ), false ),
			'variation_duplicate'   => array( 'variations', self::PROBLEM, __( 'Two variations with the same options', 'swiftswoop-product-data-health-check' ), __( 'Two variations have exactly the same attribute values, so customers only ever get the first one. Change or delete the second.', 'swiftswoop-product-data-health-check' ), false ),
			'variation_no_image'    => array( 'variations', self::TIP, __( 'Variation without its own image', 'swiftswoop-product-data-health-check' ), __( 'Other variations of this product have their own picture, these do not. Customers who pick them still see the main picture.', 'swiftswoop-product-data-health-check' ), false ),
			// Categories and brand.
			'uncategorized'         => array( 'categories', self::WARNING, __( 'No real category', 'swiftswoop-product-data-health-check' ), __( 'The product is only in the default category (usually “Uncategorized”). Put it into a real category so customers and AI assistants can find it.', 'swiftswoop-product-data-health-check' ), true ),
			'no_brand'              => array( 'categories', self::TIP, __( 'No brand', 'swiftswoop-product-data-health-check' ), __( 'Your shop uses brands, but this product has none. Choose one under Brands on the product page.', 'swiftswoop-product-data-health-check' ), false ),
		);

		$all = array();
		foreach ( $checks as $id => $check ) {
			$all[ $id ] = array(
				'group' => $check[0],
				'level' => $check[1],
				'label' => $check[2],
				'help'  => $check[3],
				'ai'    => $check[4],
				'on'    => true,
			);
		}

		/**
		 * Filters the checks. Pro adds the Google Shopping checks and the rules per category.
		 *
		 * @param array $all Checks keyed by id: group, level, label, help, ai (counts for Ready for AI shopping) and
		 *                   on (on by default).
		 */
		$all = (array) apply_filters( 'sws_pdh_checks', $all );

		self::$cache[ $locale ] = $all;
		return $all;
	}

	/**
	 * Forgets the cached definitions, for example after Pro rules changed.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = array();
	}

	/**
	 * Fingerprint of the checks that exist now (Pro rules and Google checks included), so the Overview can
	 * tell when the scores were made with other checks, for example before Pro was switched off.
	 *
	 * @return string
	 */
	public static function signature() {
		$ids = array_keys( self::all() );
		sort( $ids );
		return md5( implode( ',', $ids ) );
	}

	/**
	 * One check, or null.
	 *
	 * @param string $id Check id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Label of a check, or the id for a check that no longer exists (a deleted Pro rule).
	 *
	 * @param string $id Check id.
	 * @return string
	 */
	public static function label( $id ) {
		$check = self::get( $id );
		return $check ? $check['label'] : (string) $id;
	}

	/**
	 * Level of a check.
	 *
	 * @param string $id Check id.
	 * @return string
	 */
	public static function level( $id ) {
		$check = self::get( $id );
		return $check ? $check['level'] : self::TIP;
	}

	/**
	 * Ids of the checks that are switched on.
	 *
	 * @param array $switches Check id => true/false from the settings; missing ids use the check's default.
	 * @return string[]
	 */
	public static function enabled( array $switches ) {
		$on = array();
		foreach ( self::all() as $id => $check ) {
			$enabled = array_key_exists( $id, $switches ) ? (bool) $switches[ $id ] : ! empty( $check['on'] );
			if ( $enabled ) {
				$on[] = $id;
			}
		}
		return $on;
	}

	/**
	 * Sorts check ids: problems first, then warnings, then tips; within a level in definition order.
	 *
	 * @param string[] $ids Check ids.
	 * @return string[]
	 */
	public static function sort( array $ids ) {
		$order = array_flip( array_keys( self::all() ) );
		$rank  = array(
			self::PROBLEM => 0,
			self::WARNING => 1,
			self::TIP     => 2,
		);
		usort(
			$ids,
			static function ( $a, $b ) use ( $order, $rank ) {
				$la = $rank[ self::level( $a ) ] ?? 3;
				$lb = $rank[ self::level( $b ) ] ?? 3;
				if ( $la !== $lb ) {
					return $la - $lb;
				}
				return ( $order[ $a ] ?? 999 ) - ( $order[ $b ] ?? 999 );
			}
		);
		return $ids;
	}
}

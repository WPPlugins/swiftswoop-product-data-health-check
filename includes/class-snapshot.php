<?php
/**
 * Reads a WooCommerce product into plain data for the checks.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the snapshot that Inspector::inspect() checks: texts, prices, stock, codes, weights, images with their
 * size and alt text, categories, brands, attributes and variations. Reading only: nothing is changed.
 */
final class Snapshot {

	/**
	 * Image information per attachment id, for this request.
	 *
	 * @var array<int, array>
	 */
	private static $images = array();

	/**
	 * Snapshot of a product.
	 *
	 * @param \WC_Product $product Product (not a variation).
	 * @return array
	 */
	public static function of( $product ) {
		$id = (int) $product->get_id();
		$p  = array(
			'id'            => $id,
			'type'          => (string) $product->get_type(),
			'status'        => (string) $product->get_status(),
			'title'         => (string) $product->get_name( 'edit' ),
			'description'   => (string) $product->get_description( 'edit' ),
			'excerpt'       => (string) $product->get_short_description( 'edit' ),
			'is_variable'   => $product->is_type( 'variable' ),
			'image'         => self::image( (int) $product->get_image_id( 'edit' ) ),
			'gallery'       => array(),
			'categories'    => array_map( 'intval', (array) $product->get_category_ids( 'edit' ) ),
			'brands'        => self::brands( $id ),
			'attributes'    => self::attributes( $product ),
			'variations'    => array(),
			'meta'          => array(),
		);
		foreach ( (array) $product->get_gallery_image_ids( 'edit' ) as $image_id ) {
			$image = self::image( (int) $image_id );
			if ( $image ) {
				$p['gallery'][] = $image;
			}
		}
		$p = array_merge( $p, self::sellable( $product ) );

		if ( $product->is_type( 'variable' ) ) {
			foreach ( (array) $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( $variation && $variation->is_type( 'variation' ) ) {
					$p['variations'][] = self::variation( $variation );
				}
			}
		}

		/**
		 * Filters the snapshot of a product before the checks run. Pro adds the custom fields its rules need.
		 *
		 * @param array       $p       Snapshot.
		 * @param \WC_Product $product Product.
		 */
		return (array) apply_filters( 'sws_pdh_snapshot', $p, $product );
	}

	/**
	 * Price, stock, code and shipping data of a product or variation.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array
	 */
	private static function sellable( $product ) {
		$to     = $product->get_date_on_sale_to( 'edit' );
		$manage = $product->get_manage_stock( 'edit' );
		return array(
			'virtual'       => (bool) $product->get_virtual( 'edit' ),
			'regular_price' => (string) $product->get_regular_price( 'edit' ),
			'sale_price'    => (string) $product->get_sale_price( 'edit' ),
			'price'         => (string) $product->get_price( 'edit' ),
			'sale_to'       => $to ? (int) $to->getTimestamp() : null,
			'manage_stock'  => true === $manage || 'yes' === $manage,
			'stock'         => self::stock( $product ),
			'sku'           => (string) $product->get_sku( 'edit' ),
			'gtin'          => self::gtin( $product ),
			// The view context: a variation without its own weight or size uses the product's.
			'weight'        => (string) $product->get_weight(),
			'length'        => (string) $product->get_length(),
			'width'         => (string) $product->get_width(),
			'height'        => (string) $product->get_height(),
		);
	}

	/**
	 * Snapshot of a variation.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @return array
	 */
	private static function variation( $variation ) {
		$image_id = (int) $variation->get_image_id( 'edit' );
		return array_merge(
			array(
				'id'         => (int) $variation->get_id(),
				'type'       => 'variation',
				'enabled'    => 'publish' === $variation->get_status( 'edit' ),
				'attributes' => array_map( 'strval', (array) $variation->get_attributes( 'edit' ) ),
				'image'      => $image_id ? self::image( $image_id ) : null,
			),
			self::sellable( $variation )
		);
	}


	/**
	 * Stock number as saved. WooCommerce turns an empty number into 0 when it loads a product, so an import that
	 * left the field empty would look like "0 in stock". The raw meta value tells the two apart.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return int|float|null Null when no number is saved.
	 */
	public static function stock( $product ) {
		$id = $product->get_id();
		if ( $id && '' === (string) get_post_meta( $id, '_stock', true ) && ! array_key_exists( 'stock_quantity', $product->get_changes() ) ) {
			return null;
		}
		return $product->get_stock_quantity( 'edit' );
	}

	/**
	 * Attributes of a product: key (as variations store it) => label, whether used for variations, values.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, array{label: string, variation: bool, options: string[]}>
	 */
	private static function attributes( $product ) {
		$out = array();
		foreach ( (array) $product->get_attributes( 'edit' ) as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}
			$name    = (string) $attribute->get_name();
			$options = array();
			if ( $attribute->is_taxonomy() ) {
				foreach ( (array) $attribute->get_terms() as $term ) {
					if ( $term instanceof \WP_Term ) {
						$options[] = (string) $term->slug;
					}
				}
			} else {
				foreach ( (array) $attribute->get_options() as $option ) {
					$options[] = (string) $option;
					$options[] = sanitize_title( (string) $option );
				}
			}
			$out[ sanitize_title( $name ) ] = array(
				'label'     => (string) wc_attribute_label( $name, $product ),
				'variation' => (bool) $attribute->get_variation(),
				'options'   => array_values( array_unique( $options ) ),
			);
		}
		return $out;
	}

	/**
	 * Brand term ids, when the shop has WooCommerce Brands.
	 *
	 * @param int $product_id Product id.
	 * @return int[]
	 */
	private static function brands( $product_id ) {
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			return array();
		}
		$terms = get_the_terms( $product_id, 'product_brand' );
		return is_array( $terms ) ? array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) ) : array();
	}

	/**
	 * Custom fields where other plugins keep a GTIN or EAN, checked after WooCommerce's own field.
	 *
	 * @return string[]
	 */
	public static function gtin_meta_keys() {
		$keys   = array();
		$custom = (string) Settings::get( 'gtin_meta' );
		if ( '' !== $custom ) {
			$keys[] = $custom;
		}
		$keys = array_merge( $keys, array( '_ts_gtin', '_alg_ean', '_wpm_gtin_code', '_woosea_gtin', '_woosea_ean', '_woosea_upc' ) );

		/**
		 * Filters the custom fields that may hold a product's GTIN, EAN, UPC or ISBN. WooCommerce's own field
		 * (“GTIN, UPC, EAN or ISBN” under Inventory) is always read first.
		 *
		 * @param string[] $keys Meta keys.
		 */
		return array_values( array_unique( array_filter( array_map( 'strval', (array) apply_filters( 'sws_pdh_gtin_meta_keys', $keys ) ) ) ) );
	}

	/**
	 * GTIN of a product or variation: WooCommerce's field, then the fields of GTIN and feed plugins, then the
	 * identifiers of Yoast WooCommerce SEO.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string
	 */
	public static function gtin( $product ) {
		if ( is_callable( array( $product, 'get_global_unique_id' ) ) ) {
			$gtin = trim( (string) $product->get_global_unique_id( 'edit' ) );
			if ( '' !== $gtin ) {
				return $gtin;
			}
		}
		$id = (int) $product->get_id();
		foreach ( self::gtin_meta_keys() as $key ) {
			$value = get_post_meta( $id, $key, true );
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				return trim( (string) $value );
			}
		}
		foreach ( array( 'wpseo_global_identifier_values', 'wpseo_variation_global_identifiers_values' ) as $key ) {
			$values = get_post_meta( $id, $key, true );
			if ( is_array( $values ) ) {
				foreach ( array( 'gtin13', 'gtin12', 'gtin14', 'gtin8', 'isbn' ) as $type ) {
					if ( ! empty( $values[ $type ] ) && is_scalar( $values[ $type ] ) ) {
						return trim( (string) $values[ $type ] );
					}
				}
			}
		}
		return '';
	}

	/**
	 * Image information: whether it exists, its size and alt text.
	 *
	 * @param int $image_id Attachment id.
	 * @return array|null Null when no image is set.
	 */
	public static function image( $image_id ) {
		$image_id = (int) $image_id;
		if ( $image_id <= 0 ) {
			return null;
		}
		if ( isset( self::$images[ $image_id ] ) ) {
			return self::$images[ $image_id ];
		}
		$post   = get_post( $image_id );
		$exists = $post instanceof \WP_Post && 'attachment' === $post->post_type && self::file_exists( $image_id );
		$meta   = $exists ? wp_get_attachment_metadata( $image_id ) : array();
		$image  = array(
			'id'     => $image_id,
			'exists' => $exists,
			'width'  => is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'height' => is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0,
			'alt'    => $exists ? (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) : '',
		);
		self::$images[ $image_id ] = $image;
		return $image;
	}

	/**
	 * Whether an attachment's file is there. Files that a media offload plugin moved to the cloud (their URL is
	 * outside the uploads folder) count as there.
	 *
	 * @param int $image_id Attachment id.
	 * @return bool
	 */
	private static function file_exists( $image_id ) {
		$file   = get_attached_file( $image_id );
		$exists = is_string( $file ) && '' !== $file && file_exists( $file );
		if ( ! $exists ) {
			$url     = (string) wp_get_attachment_url( $image_id );
			$uploads = wp_get_upload_dir();
			$base    = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '';
			if ( '' !== $url && '' !== $base && 0 !== strpos( set_url_scheme( $url, 'https' ), set_url_scheme( $base, 'https' ) ) ) {
				$exists = true;
			}
		}

		/**
		 * Filters whether an image file exists. Return true for images that live elsewhere (a CDN or cloud storage).
		 *
		 * @param bool $exists   Whether the file was found.
		 * @param int  $image_id Attachment id.
		 */
		return (bool) apply_filters( 'sws_pdh_image_exists', $exists, $image_id );
	}

	/**
	 * Forgets cached image information (after a fix changed alt texts).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$images = array();
	}
}

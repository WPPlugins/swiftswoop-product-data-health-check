<?php
/**
 * Runs the checks on one product.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a product snapshot (plain data, see Snapshot::of()) and returns what is wrong with it. Works without
 * WordPress, so the rules are unit-tested.
 *
 * A finding is array( 'check' => id, 'variation' => 0 or variation id, 'data' => details for the message ).
 */
final class Inspector {

	/** Product types without their own price, stock, weight or codes: their children are checked instead. */
	const CONTAINER_TYPES = array( 'grouped' );

	/** At most this many other products are named in a "used twice" finding. */
	const MAX_OTHERS = 5;

	/**
	 * Default context.
	 *
	 * @return array
	 */
	public static function default_context() {
		return array(
			'on'          => array(),
			'min_words'   => 50,
			'min_image'   => 800,
			'max_title'   => 150,
			'now'         => time(),
			'default_cat' => 0,
			'brands_used' => false,
			'skus'        => array(),
			'gtins'       => array(),
			'titles'      => array(),
			'descs'       => array(),
		);
	}

	/**
	 * Checks a product.
	 *
	 * @param array $p   Snapshot.
	 * @param array $ctx Context: on (enabled check ids), min_words, min_image, max_title, now, default_cat,
	 *                   brands_used, and the indexes of values used by more than one product: skus (SKU => post
	 *                   ids), gtins (Gtin::key => post ids), titles (Text::title_key => product ids), descs
	 *                   (Text::fingerprint => product ids).
	 * @return array[] Findings.
	 */
	public static function inspect( array $p, array $ctx ) {
		$ctx      = array_merge( self::default_context(), $ctx );
		$on       = array_flip( $ctx['on'] );
		$findings = array();
		$add      = static function ( $check, $variation = 0, array $data = array() ) use ( &$findings, $on ) {
			if ( isset( $on[ $check ] ) ) {
				$findings[] = array(
					'check'     => $check,
					'variation' => (int) $variation,
					'data'      => $data,
				);
			}
		};

		$p        = self::fill( $p );
		$id       = (int) $p['id'];
		$type     = (string) $p['type'];
		$variable = 'variable' === $type || ! empty( $p['variations'] ) || ! empty( $p['is_variable'] );

		self::images( $p, $ctx, $add );
		self::texts( $p, $ctx, $add );
		self::categories( $p, $ctx, $add );

		if ( $variable ) {
			self::variations( $p, $ctx, $add );
		} elseif ( ! in_array( $type, self::CONTAINER_TYPES, true ) ) {
			self::sellable( $p, 0, $ctx, $add, $id );
		}

		/**
		 * Filters the findings of a product. Pro adds its own checks here.
		 *
		 * @param array[] $findings Findings.
		 * @param array   $p        Snapshot.
		 * @param array   $ctx      Context.
		 */
		$findings = function_exists( 'apply_filters' ) ? (array) apply_filters( 'sws_pdh_inspect', $findings, $p, $ctx ) : $findings;

		// Keep only switched-on checks, also from the filter.
		return array_values(
			array_filter(
				$findings,
				static function ( $finding ) use ( $on ) {
					return is_array( $finding ) && isset( $finding['check'], $on[ $finding['check'] ] );
				}
			)
		);
	}

	/**
	 * Fills missing snapshot keys with empty values.
	 *
	 * @param array $p Snapshot.
	 * @return array
	 */
	public static function fill( array $p ) {
		return array_merge(
			array(
				'id'            => 0,
				'type'          => 'simple',
				'title'         => '',
				'description'   => '',
				'excerpt'       => '',
				'virtual'       => false,
				'regular_price' => '',
				'sale_price'    => '',
				'price'         => '',
				'sale_to'       => null,
				'manage_stock'  => false,
				'stock'         => null,
				'sku'           => '',
				'gtin'          => '',
				'weight'        => '',
				'length'        => '',
				'width'         => '',
				'height'        => '',
				'image'         => null,
				'gallery'       => array(),
				'categories'    => array(),
				'brands'        => array(),
				'attributes'    => array(),
				'variations'    => array(),
			),
			$p
		);
	}

	/**
	 * Image checks: main image, missing files, size, alt text, gallery.
	 *
	 * @param array    $p   Snapshot.
	 * @param array    $ctx Context.
	 * @param callable $add Adds a finding.
	 * @return void
	 */
	private static function images( array $p, array $ctx, $add ) {
		$main = is_array( $p['image'] ) ? $p['image'] : null;
		if ( ! $main ) {
			$add( 'no_image' );
		}
		$missing = array();
		$images  = array();
		foreach ( array_merge( $main ? array( $main ) : array(), (array) $p['gallery'] ) as $image ) {
			if ( ! is_array( $image ) ) {
				continue;
			}
			if ( empty( $image['exists'] ) ) {
				$missing[] = (int) ( $image['id'] ?? 0 );
				continue;
			}
			$images[] = $image;
		}
		if ( $missing ) {
			$add( 'broken_image', 0, array( 'ids' => $missing ) );
		}
		if ( $main && ! empty( $main['exists'] ) ) {
			$w = (int) ( $main['width'] ?? 0 );
			$h = (int) ( $main['height'] ?? 0 );
			if ( $w > 0 && $h > 0 && min( $w, $h ) < (int) $ctx['min_image'] ) {
				$add(
					'small_image',
					0,
					array(
						'w'   => $w,
						'h'   => $h,
						'min' => (int) $ctx['min_image'],
					)
				);
			}
			if ( ! array_filter( (array) $p['gallery'] ) ) {
				$add( 'no_gallery' );
			}
		}
		$no_alt = 0;
		foreach ( $images as $image ) {
			if ( '' === trim( (string) ( $image['alt'] ?? '' ) ) ) {
				++$no_alt;
			}
		}
		if ( $no_alt ) {
			$add(
				'no_alt',
				0,
				array(
					'missing' => $no_alt,
					'total'   => count( $images ),
				)
			);
		}
	}

	/**
	 * Title and description checks.
	 *
	 * @param array    $p   Snapshot.
	 * @param array    $ctx Context.
	 * @param callable $add Adds a finding.
	 * @return void
	 */
	private static function texts( array $p, array $ctx, $add ) {
		$id      = (int) $p['id'];
		$title   = Text::plain( $p['title'] );
		$desc    = Text::plain( $p['description'] );
		$excerpt = Text::plain( $p['excerpt'] );

		if ( '' === $desc ) {
			$add( 'no_description' );
		} else {
			$words = Text::words( $desc );
			if ( $words < (int) $ctx['min_words'] ) {
				$add(
					'thin_description',
					0,
					array(
						'words' => $words,
						'min'   => (int) $ctx['min_words'],
					)
				);
			}
		}
		if ( '' === $excerpt ) {
			$add( 'no_excerpt' );
		}
		foreach ( array(
			'title'       => $title,
			'description' => $desc,
			'excerpt'     => $excerpt,
		) as $field => $text ) {
			$found = Text::placeholder( $text );
			if ( '' !== $found ) {
				$add(
					'placeholder_text',
					0,
					array(
						'field' => $field,
						'text'  => $found,
					)
				);
				break;
			}
		}
		if ( Text::is_caps( $title ) ) {
			$add( 'title_caps' );
		}
		$length = Text::length( $title );
		if ( $length > (int) $ctx['max_title'] ) {
			$add(
				'title_long',
				0,
				array(
					'chars' => $length,
					'max'   => (int) $ctx['max_title'],
				)
			);
		}
		$others = self::others( $ctx['titles'], Text::title_key( $p['title'] ), array( $id ) );
		if ( $others ) {
			$add( 'duplicate_title', 0, array( 'others' => $others ) );
		}
		$others = self::others( $ctx['descs'], Text::fingerprint( $desc ), array( $id ) );
		if ( $others ) {
			$add( 'duplicate_description', 0, array( 'others' => $others ) );
		}
	}

	/**
	 * Category and brand checks.
	 *
	 * @param array    $p   Snapshot.
	 * @param array    $ctx Context.
	 * @param callable $add Adds a finding.
	 * @return void
	 */
	private static function categories( array $p, array $ctx, $add ) {
		$cats    = array_map( 'intval', (array) $p['categories'] );
		$default = (int) $ctx['default_cat'];
		if ( ! $cats || ( $default && array( $default ) === array_values( array_unique( $cats ) ) ) ) {
			$add( 'uncategorized' );
		}
		if ( ! empty( $ctx['brands_used'] ) && ! array_filter( (array) $p['brands'] ) ) {
			$add( 'no_brand' );
		}
	}

	/**
	 * Price, stock, shipping and code checks of something customers buy: a simple product or a variation.
	 *
	 * @param array    $item      Product or variation snapshot.
	 * @param int      $variation Variation id, or 0.
	 * @param array    $ctx       Context.
	 * @param callable $add       Adds a finding.
	 * @param int      $parent_id Product id (the parent of a variation).
	 * @return void
	 */
	private static function sellable( array $item, $variation, array $ctx, $add, $parent_id ) {
		$item   = self::fill( $item );
		$type   = (string) $item['type'];
		$own_id = $variation ? (int) $variation : (int) $parent_id;
		// Never name the product itself or its own variations as "the other product".
		$self = array_merge( array( (int) $parent_id, $own_id ), array_map( 'intval', (array) ( $ctx['family'] ?? array() ) ) );

		// Price.
		$price   = trim( (string) $item['price'] );
		$regular = trim( (string) $item['regular_price'] );
		$sale    = trim( (string) $item['sale_price'] );
		if ( '' === $price && '' === $regular ) {
			$add( 'no_price', $variation );
		} elseif ( '' !== $price && 0.0 === (float) $price && '' === $sale ) {
			$add( 'zero_price', $variation );
		}
		if ( '' !== $sale && '' !== $regular && (float) $regular > 0 && (float) $sale >= (float) $regular ) {
			$add(
				'sale_not_lower',
				$variation,
				array(
					'regular' => (float) $regular,
					'sale'    => (float) $sale,
				)
			);
		}
		if ( '' !== $sale && null !== $item['sale_to'] && (int) $item['sale_to'] > 0 && (int) $item['sale_to'] < (int) $ctx['now'] ) {
			$add( 'sale_ended', $variation, array( 'to' => (int) $item['sale_to'] ) );
		}

		// Stock. External products have none.
		if ( 'external' !== $type && ! empty( $item['manage_stock'] ) ) {
			if ( null === $item['stock'] || '' === $item['stock'] ) {
				$add( 'no_stock_number', $variation );
			} elseif ( (float) $item['stock'] < 0 ) {
				$add( 'negative_stock', $variation, array( 'stock' => (float) $item['stock'] ) );
			}
		}

		// Weight and size, for things that are shipped.
		if ( 'external' !== $type && empty( $item['virtual'] ) ) {
			if ( ! self::positive( $item['weight'] ) ) {
				$add( 'no_weight', $variation );
			}
			if ( ! self::positive( $item['length'] ) || ! self::positive( $item['width'] ) || ! self::positive( $item['height'] ) ) {
				$add( 'no_dimensions', $variation );
			}
		}

		// SKU.
		$sku = trim( (string) $item['sku'] );
		if ( '' === $sku ) {
			$add( 'no_sku', $variation );
		} else {
			$others = self::others( $ctx['skus'], $sku, $self );
			if ( $others ) {
				$add(
					'duplicate_sku',
					$variation,
					array(
						'sku'    => $sku,
						'others' => $others,
					)
				);
			}
		}

		// GTIN.
		$gtin = Gtin::clean( $item['gtin'] );
		if ( '' === $gtin ) {
			// Services and downloads usually have no barcode.
			if ( empty( $item['virtual'] ) ) {
				$add( 'no_gtin', $variation );
			}
		} else {
			$valid = Gtin::validate( $gtin );
			if ( ! $valid['ok'] ) {
				$add(
					'invalid_gtin',
					$variation,
					array(
						'gtin'     => $gtin,
						'reason'   => $valid['reason'],
						'expected' => isset( $valid['expected'] ) ? $valid['expected'] : '',
					)
				);
			}
			$others = self::others( $ctx['gtins'], Gtin::key( $gtin ), $self );
			if ( $others ) {
				$add(
					'duplicate_gtin',
					$variation,
					array(
						'gtin'   => $gtin,
						'others' => $others,
					)
				);
			}
		}

		// Image of a variation: only a missing file is a problem; no image means the main image shows.
		if ( $variation && is_array( $item['image'] ) && empty( $item['image']['exists'] ) ) {
			$add( 'broken_image', $variation, array( 'ids' => array( (int) ( $item['image']['id'] ?? 0 ) ) ) );
		}
	}

	/**
	 * Checks of a variable product and its variations.
	 *
	 * @param array    $p   Snapshot.
	 * @param array    $ctx Context.
	 * @param callable $add Adds a finding.
	 * @return void
	 */
	private static function variations( array $p, array $ctx, $add ) {
		$parent     = (int) $p['id'];
		$variations = array_values( array_filter( (array) $p['variations'], 'is_array' ) );
		if ( ! $variations ) {
			$add( 'no_variations' );
			return;
		}
		$enabled = array_values(
			array_filter(
				$variations,
				static function ( $v ) {
					return ! empty( $v['enabled'] );
				}
			)
		);
		if ( ! $enabled ) {
			$add( 'all_variations_off', 0, array( 'count' => count( $variations ) ) );
			return;
		}

		// Stock kept on the product for all variations.
		if ( ! empty( $p['manage_stock'] ) ) {
			if ( null === $p['stock'] || '' === $p['stock'] ) {
				$add( 'no_stock_number' );
			} elseif ( (float) $p['stock'] < 0 ) {
				$add( 'negative_stock', 0, array( 'stock' => (float) $p['stock'] ) );
			}
		}

		$ctx['family'] = array_map(
			static function ( $v ) {
				return (int) ( $v['id'] ?? 0 );
			},
			$variations
		);

		// Attributes the product uses for variations: name => allowed values (lower case).
		$used = array();
		foreach ( (array) $p['attributes'] as $name => $attribute ) {
			if ( is_array( $attribute ) && ! empty( $attribute['variation'] ) ) {
				$used[ (string) $name ] = array_map( array( self::class, 'value_key' ), (array) ( $attribute['options'] ?? array() ) );
			}
		}

		$with_image = 0;
		foreach ( $enabled as $v ) {
			if ( is_array( $v['image'] ?? null ) ) {
				++$with_image;
			}
		}

		$seen = array();
		foreach ( $enabled as $v ) {
			$vid = (int) ( $v['id'] ?? 0 );
			self::sellable( $v, $vid, $ctx, $add, $parent );

			$values = (array) ( $v['attributes'] ?? array() );
			$any    = array();
			foreach ( $used as $name => $options ) {
				$value = isset( $values[ $name ] ) ? (string) $values[ $name ] : '';
				if ( '' === $value ) {
					$any[] = self::attribute_label( $p, $name );
				} elseif ( ! in_array( self::value_key( $value ), $options, true ) ) {
					$add(
						'variation_orphan',
						$vid,
						array(
							'attribute' => self::attribute_label( $p, $name ),
							'value'     => $value,
						)
					);
				}
			}
			// Values for attributes the product no longer uses for variations.
			foreach ( $values as $name => $value ) {
				if ( '' !== (string) $value && ! isset( $used[ (string) $name ] ) ) {
					$add(
						'variation_orphan',
						$vid,
						array(
							'attribute' => self::attribute_label( $p, (string) $name ),
							'value'     => (string) $value,
							'gone'      => true,
						)
					);
				}
			}
			if ( $any ) {
				$add( 'variation_any', $vid, array( 'attributes' => $any ) );
			}

			$combo = array();
			foreach ( array_keys( $used ) as $name ) {
				$combo[ $name ] = isset( $values[ $name ] ) ? self::value_key( (string) $values[ $name ] ) : '';
			}
			ksort( $combo );
			$key = implode( '|', array_map( 'strval', array_keys( $combo ) ) ) . '=' . implode( '|', $combo );
			if ( isset( $seen[ $key ] ) ) {
				$add( 'variation_duplicate', $vid, array( 'other' => $seen[ $key ] ) );
			} else {
				$seen[ $key ] = $vid;
			}

			if ( $with_image && ! is_array( $v['image'] ?? null ) ) {
				$add( 'variation_no_image', $vid );
			}
		}
	}

	/**
	 * Display name of an attribute.
	 *
	 * @param array  $p    Snapshot.
	 * @param string $name Attribute name (pa_size or a custom name).
	 * @return string
	 */
	private static function attribute_label( array $p, $name ) {
		$attributes = (array) $p['attributes'];
		if ( isset( $attributes[ $name ]['label'] ) && '' !== (string) $attributes[ $name ]['label'] ) {
			return (string) $attributes[ $name ]['label'];
		}
		return (string) preg_replace( '/^pa_/', '', $name );
	}

	/**
	 * Comparable form of an attribute value: lower case, dashes for spaces (WooCommerce stores custom values
	 * either as typed or as a slug).
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function value_key( $value ) {
		$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $value ), 'UTF-8' ) : strtolower( trim( (string) $value ) );
		return (string) preg_replace( '/[\s_]+/u', '-', $value );
	}

	/**
	 * Other products that use the same value.
	 *
	 * @param array  $index Value => post ids.
	 * @param string $key   Value.
	 * @param int[]  $self  Ids that are this product.
	 * @return int[] At most MAX_OTHERS ids.
	 */
	private static function others( $index, $key, array $self ) {
		if ( '' === (string) $key || ! is_array( $index ) || empty( $index[ $key ] ) ) {
			return array();
		}
		$others = array_values( array_diff( array_unique( array_map( 'intval', (array) $index[ $key ] ) ), $self ) );
		sort( $others );
		return array_slice( $others, 0, self::MAX_OTHERS );
	}

	/**
	 * Whether a weight or size is a number above zero.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function positive( $value ) {
		$value = str_replace( ',', '.', trim( (string) $value ) );
		return is_numeric( $value ) && (float) $value > 0;
	}
}


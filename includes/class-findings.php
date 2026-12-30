<?php
/**
 * Turns stored findings into readable lines.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Groups a product's findings by check and writes their details in the admin's language: "No price: Size L,
 * Size XL", "18 words (at least 50)", "Also used by: Blue Mug". Details are stored as data, so they read
 * right in any language.
 */
final class Findings {

	/**
	 * Names of variations and products, for this request.
	 *
	 * @var array<int, string>
	 */
	private static $names = array();

	/**
	 * Lines of a product's findings, one per check, problems first.
	 *
	 * @param array[] $findings Findings of Store::findings() for one product.
	 * @param bool    $html     Links to other products (admin) or plain text (exports).
	 * @param bool    $ignored  Include ignored checks.
	 * @return array[] Each: check, level, label, detail (HTML or text), help, ignored, variations (count).
	 */
	public static function lines( array $findings, $html = true, $ignored = false ) {
		$groups = array();
		$names  = array();
		foreach ( $findings as $finding ) {
			if ( ! $ignored && ! empty( $finding['ignored'] ) ) {
				continue;
			}
			$groups[ $finding['check'] ][] = $finding;
			if ( $finding['variation'] ) {
				$names[] = (int) $finding['variation'];
			}
			foreach ( array( 'others' ) as $key ) {
				if ( ! empty( $finding['data'][ $key ] ) ) {
					$names = array_merge( $names, array_map( 'intval', (array) $finding['data'][ $key ] ) );
				}
			}
			if ( ! empty( $finding['data']['other'] ) ) {
				$names[] = (int) $finding['data']['other'];
			}
		}
		self::prime( $names );

		$lines = array();
		foreach ( Checks::sort( array_keys( $groups ) ) as $check_id ) {
			$items   = $groups[ $check_id ];
			$check   = Checks::get( $check_id );
			if ( ! $check ) {
				// A Pro rule that was deleted, or a Pro check while Pro is switched off: gone with the next scan.
				continue;
			}
			$details = array();
			$count   = 0;
			foreach ( $items as $item ) {
				$detail = self::describe( $check_id, (array) $item['data'], $html );
				if ( $item['variation'] ) {
					++$count;
					$name      = self::name( (int) $item['variation'], $html );
					$details[] = '' !== $detail ? $name . ' (' . $detail . ')' : $name;
				} elseif ( '' !== $detail ) {
					$details[] = $detail;
				}
			}
			$lines[] = array(
				'check'      => $check_id,
				'level'      => $check['level'],
				'label'      => Checks::label( $check_id ),
				'detail'     => implode( $html ? ', ' : '; ', $details ),
				'help'       => $check['help'],
				'ignored'    => ! empty( $items[0]['ignored'] ),
				'variations' => $count,
			);
		}
		return $lines;
	}

	/**
	 * Plain text of a product's findings of one level, for exports: "No price (Size L); No weight".
	 *
	 * @param array[] $findings Findings of one product.
	 * @param string  $level    Level.
	 * @return string
	 */
	public static function text( array $findings, $level ) {
		$parts = array();
		foreach ( self::lines( $findings, false ) as $line ) {
			if ( $line['level'] === $level ) {
				$parts[] = '' !== $line['detail'] ? $line['label'] . ': ' . $line['detail'] : $line['label'];
			}
		}
		return implode( ' | ', $parts );
	}

	/**
	 * Detail of one finding.
	 *
	 * @param string $check_id Check.
	 * @param array  $data     Data.
	 * @param bool   $html     HTML (escaped, with links) or plain text.
	 * @return string
	 */
	public static function describe( $check_id, array $data, $html = true ) {
		$text = '';
		$num  = static function ( $value ) {
			return function_exists( 'number_format_i18n' ) ? number_format_i18n( (float) $value ) : (string) $value;
		};
		switch ( $check_id ) {
			case 'broken_image':
				$ids = array_filter( array_map( 'intval', (array) ( $data['ids'] ?? array() ) ) );
				/* translators: %s: media library ids, for example "123, 456". */
				$text = $ids ? sprintf( __( 'media ID %s', 'swiftswoop-product-data-health-check' ), implode( ', ', $ids ) ) : '';
				break;
			case 'small_image':
				/* translators: 1: width in pixels, 2: height in pixels, 3: minimum size in pixels. */
				$text = sprintf( __( '%1$s × %2$s px, at least %3$s px', 'swiftswoop-product-data-health-check' ), $num( $data['w'] ?? 0 ), $num( $data['h'] ?? 0 ), $num( $data['min'] ?? 0 ) );
				break;
			case 'no_alt':
				/* translators: 1: images without alt text, 2: all images of the product. */
				$text = sprintf( __( '%1$s of %2$s images', 'swiftswoop-product-data-health-check' ), $num( $data['missing'] ?? 0 ), $num( $data['total'] ?? 0 ) );
				break;
			case 'thin_description':
				/* translators: 1: number of words, 2: minimum number of words. */
				$text = sprintf( __( '%1$s words, at least %2$s', 'swiftswoop-product-data-health-check' ), $num( $data['words'] ?? 0 ), $num( $data['min'] ?? 0 ) );
				break;
			case 'placeholder_text':
				$fields = array(
					'title'       => __( 'in the title', 'swiftswoop-product-data-health-check' ),
					'description' => __( 'in the description', 'swiftswoop-product-data-health-check' ),
					'excerpt'     => __( 'in the short description', 'swiftswoop-product-data-health-check' ),
				);
				$field = isset( $data['field'], $fields[ $data['field'] ] ) ? $fields[ $data['field'] ] : '';
				/* translators: 1: the placeholder text found, 2: where, for example "in the description". */
				$text = sprintf( __( '“%1$s” %2$s', 'swiftswoop-product-data-health-check' ), (string) ( $data['text'] ?? '' ), $field );
				break;
			case 'title_long':
				/* translators: 1: characters of the title, 2: maximum. */
				$text = sprintf( __( '%1$s characters, at most %2$s', 'swiftswoop-product-data-health-check' ), $num( $data['chars'] ?? 0 ), $num( $data['max'] ?? 0 ) );
				break;
			case 'sale_not_lower':
				/* translators: 1: sale price, 2: regular price. */
				$text = sprintf( __( 'sale %1$s, regular %2$s', 'swiftswoop-product-data-health-check' ), Format::money( $data['sale'] ?? 0 ), Format::money( $data['regular'] ?? 0 ) );
				break;
			case 'sale_ended':
				$to = (int) ( $data['to'] ?? 0 );
				/* translators: %s: date the sale ended. */
				$text = $to ? sprintf( __( 'ended %s', 'swiftswoop-product-data-health-check' ), wp_date( (string) get_option( 'date_format' ), $to ) ) : '';
				break;
			case 'negative_stock':
				/* translators: %s: stock quantity, for example -3. */
				$text = sprintf( __( 'stock %s', 'swiftswoop-product-data-health-check' ), $num( $data['stock'] ?? 0 ) );
				break;
			case 'invalid_gtin':
				$text = self::gtin_reason( $data );
				break;
			case 'duplicate_sku':
			case 'duplicate_gtin':
			case 'duplicate_title':
			case 'duplicate_description':
				$others = array();
				foreach ( array_map( 'intval', (array) ( $data['others'] ?? array() ) ) as $id ) {
					$others[] = self::name( $id, $html, true );
				}
				$value = isset( $data['sku'] ) ? (string) $data['sku'] : ( isset( $data['gtin'] ) ? (string) $data['gtin'] : '' );
				$list  = implode( ', ', $others );
				if ( '' !== $value ) {
					/* translators: 1: the SKU or GTIN, 2: names of the other products. */
					$format = __( '%1$s, also on %2$s', 'swiftswoop-product-data-health-check' );
					return sprintf( $html ? esc_html( $format ) : $format, $html ? esc_html( $value ) : $value, $list );
				}
				/* translators: %s: names of the other products. */
				$format = __( 'also on %s', 'swiftswoop-product-data-health-check' );
				return sprintf( $html ? esc_html( $format ) : $format, $list );
			case 'all_variations_off':
				$count = (int) ( $data['count'] ?? 0 );
				/* translators: %s: number of variations. */
				$text = sprintf( _n( '%s variation, switched off', '%s variations, all switched off', max( 1, $count ), 'swiftswoop-product-data-health-check' ), $num( $count ) );
				break;
			case 'variation_any':
				/* translators: %s: attribute names, for example "Size, Colour". */
				$text = sprintf( __( 'any %s', 'swiftswoop-product-data-health-check' ), implode( ', ', array_map( 'strval', (array) ( $data['attributes'] ?? array() ) ) ) );
				break;
			case 'variation_orphan':
				if ( ! empty( $data['gone'] ) ) {
					/* translators: %s: attribute name, for example Colour. */
					$text = sprintf( __( '%s is no longer used for variations', 'swiftswoop-product-data-health-check' ), (string) ( $data['attribute'] ?? '' ) );
				} else {
					/* translators: 1: value, for example Red, 2: attribute name, for example Colour. */
					$text = sprintf( __( '“%1$s” is no longer a choice for %2$s', 'swiftswoop-product-data-health-check' ), (string) ( $data['value'] ?? '' ), (string) ( $data['attribute'] ?? '' ) );
				}
				break;
			case 'variation_duplicate':
				$other = (int) ( $data['other'] ?? 0 );
				$sku   = $other ? (string) get_post_meta( $other, '_sku', true ) : '';
				if ( '' !== $sku ) {
					/* translators: %s: SKU of the other variation. */
					$format = __( 'same options as the variation with SKU %s', 'swiftswoop-product-data-health-check' );
					return sprintf( $html ? esc_html( $format ) : $format, $html ? esc_html( $sku ) : $sku );
				}
				/* translators: %d: ID of the other variation. */
				$format = __( 'same options as variation ID %d', 'swiftswoop-product-data-health-check' );
				return sprintf( $html ? esc_html( $format ) : $format, $other );
			default:
				/**
				 * Filters the detail of a finding of a check added by an add-on.
				 *
				 * @param string $text     Detail, plain text.
				 * @param string $check_id Check.
				 * @param array  $data     Data.
				 */
				$text = (string) apply_filters( 'sws_pdh_finding_detail', '', $check_id, $data );
		}
		return $html ? esc_html( $text ) : $text;
	}

	/**
	 * Why a GTIN is not valid.
	 *
	 * @param array $data gtin, reason, expected.
	 * @return string
	 */
	public static function gtin_reason( array $data ) {
		$gtin = (string) ( $data['gtin'] ?? '' );
		switch ( (string) ( $data['reason'] ?? '' ) ) {
			case 'digit':
				/* translators: 1: the GTIN, 2: the last digit it should have. */
				return sprintf( __( '%1$s: the last digit should be %2$s', 'swiftswoop-product-data-health-check' ), $gtin, (string) ( $data['expected'] ?? '' ) );
			case 'length':
				/* translators: 1: the GTIN, 2: its number of digits. */
				return sprintf( __( '%1$s has %2$s digits; GTINs have 8, 12, 13 or 14', 'swiftswoop-product-data-health-check' ), $gtin, number_format_i18n( strlen( $gtin ) ) );
			case 'chars':
				/* translators: %s: the GTIN. */
				return sprintf( __( '%s contains letters or symbols', 'swiftswoop-product-data-health-check' ), $gtin );
			case 'zeros':
				/* translators: %s: the GTIN. */
				return sprintf( __( '%s is only zeros', 'swiftswoop-product-data-health-check' ), $gtin );
		}
		return $gtin;
	}

	/**
	 * Loads the names of many posts at once.
	 *
	 * @param int[] $ids Post ids.
	 * @return void
	 */
	private static function prime( array $ids ) {
		$ids = array_values( array_diff( array_unique( array_filter( array_map( 'intval', $ids ) ) ), array_keys( self::$names ) ) );
		if ( $ids ) {
			_prime_post_caches( $ids, false, false );
		}
	}

	/**
	 * Name of a variation ("Size: L, Colour: Red") or product, linked to its edit screen in HTML.
	 *
	 * @param int  $id          Post id.
	 * @param bool $html        Link and escape.
	 * @param bool $with_parent For a variation of another product: "Product – Size: L".
	 * @return string
	 */
	public static function name( $id, $html = true, $with_parent = false ) {
		$id   = (int) $id;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || 'trash' === $post->post_status ) {
			/* translators: %s: id of a deleted product or variation. */
			$name = sprintf( __( '#%s (deleted)', 'swiftswoop-product-data-health-check' ), $id );
			return $html ? esc_html( $name ) : $name;
		}
		$edit = $id;
		if ( 'product_variation' === $post->post_type ) {
			$name = '' !== trim( (string) $post->post_excerpt ) ? (string) $post->post_excerpt : '#' . $id;
			$edit = (int) $post->post_parent;
			if ( $with_parent ) {
				$name = get_the_title( $edit ) . ' – ' . $name;
			}
		} else {
			$name = (string) get_the_title( $post );
			$name = '' !== $name ? $name : '#' . $id;
		}
		$name = wp_strip_all_tags( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) );
		if ( ! $html ) {
			return $name;
		}
		$url = $edit ? get_edit_post_link( $edit, 'raw' ) : '';
		return $url && ( 'product_variation' !== $post->post_type || $with_parent ) ? '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name );
	}
}

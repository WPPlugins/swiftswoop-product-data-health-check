<?php
/**
 * The Health box on the product screen and the score column in the product list.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck\Admin;

use SwiftSwoop\ProductDataHealthCheck\Findings;
use SwiftSwoop\ProductDataHealthCheck\Format;
use SwiftSwoop\ProductDataHealthCheck\Settings;
use SwiftSwoop\ProductDataHealthCheck\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Shows each product's score and what to fix where the product is edited, so nobody has to switch pages.
 */
final class Product_Box {

	/**
	 * Rows of the products on the current list page.
	 *
	 * @var array<int, array>|null
	 */
	private static $rows = null;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'add_meta_boxes_product', array( self::class, 'add_box' ) );
		add_filter( 'manage_edit-product_columns', array( self::class, 'add_column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( self::class, 'render_column' ), 10, 2 );
	}

	/**
	 * Adds the box to the product screen.
	 *
	 * @return void
	 */
	public static function add_box() {
		if ( current_user_can( Settings::capability() ) ) {
			add_meta_box( 'sws-pdh-health', __( 'Product health', 'swiftswoop-product-data-health-check' ), array( self::class, 'render_box' ), 'product', 'side', 'default' );
		}
	}

	/**
	 * Renders the box.
	 *
	 * @param \WP_Post $post Product post.
	 * @return void
	 */
	public static function render_box( $post ) {
		$id  = (int) $post->ID;
		$row = Store::DB_VERSION === get_option( 'sws_pdh_db_version' ) ? Store::product( $id ) : null;
		if ( ! $row ) {
			if ( 'auto-draft' === $post->post_status ) {
				echo '<p>' . esc_html__( 'The product is checked when you publish it.', 'swiftswoop-product-data-health-check' ) . '</p>';
			} elseif ( ! in_array( $post->post_status, Settings::statuses(), true ) ) {
				echo '<p>' . esc_html__( 'Only published products are checked. You can include drafts and private products in the health check settings.', 'swiftswoop-product-data-health-check' ) . '</p>';
			} else {
				echo '<p>' . esc_html__( 'Not checked yet.', 'swiftswoop-product-data-health-check' ) . ' <a href="' . esc_url( Actions::rescan_url( $id ) ) . '">' . esc_html__( 'Check now', 'swiftswoop-product-data-health-check' ) . '</a></p>';
			}
			return;
		}
		$labels = Admin::band_labels();
		$band   = \SwiftSwoop\ProductDataHealthCheck\Score::band( (int) $row['score'] );
		echo '<div class="sws-pdh-box">';
		echo '<p class="sws-pdh-box-score">' . Admin::score_badge( (int) $row['score'] ) . ' <span>' . esc_html( $labels[ $band ] ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in score_badge().
		echo '<p class="sws-pdh-box-ai">' . ( (int) $row['ai_ready'] ? '✓ ' . esc_html__( 'Ready for AI shopping', 'swiftswoop-product-data-health-check' ) : esc_html__( 'Not ready for AI shopping yet', 'swiftswoop-product-data-health-check' ) ) . '</p>';
		$findings = Store::findings( array( $id ) );
		$lines    = Findings::lines( (array) $findings[ $id ], true, true );
		$open     = array_filter(
			$lines,
			static function ( $line ) {
				return ! $line['ignored'];
			}
		);
		$skipped  = array_filter(
			$lines,
			static function ( $line ) {
				return $line['ignored'];
			}
		);
		if ( $open ) {
			echo '<ul class="sws-pdh-findings">';
			foreach ( $open as $line ) {
				echo Actions::line_html( $line, $id, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in line_html().
			}
			echo '</ul>';
		} else {
			echo '<p class="sws-pdh-all-good">' . esc_html__( 'Nothing to fix.', 'swiftswoop-product-data-health-check' ) . '</p>';
		}
		if ( $skipped ) {
			/* translators: %s: number of ignored checks. */
			echo '<details class="sws-pdh-ignored"><summary>' . esc_html( sprintf( _n( '%s ignored check', '%s ignored checks', count( $skipped ), 'swiftswoop-product-data-health-check' ), number_format_i18n( count( $skipped ) ) ) ) . '</summary><ul class="sws-pdh-findings">';
			foreach ( $skipped as $line ) {
				echo Actions::line_html( $line, $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in line_html().
			}
			echo '</ul></details>';
		}
		/* translators: %s: date and time. */
		echo '<p class="sws-pdh-muted">' . esc_html( sprintf( __( 'Checked %s. Saving the product checks it again.', 'swiftswoop-product-data-health-check' ), Format::datetime( (string) $row['scanned_at'] ) ) ) . '</p>';
		echo '<p><a href="' . esc_url( Admin::url( array( 'tab' => 'products' ) ) ) . '">' . esc_html__( 'Open the Fix list', 'swiftswoop-product-data-health-check' ) . '</a></p>';
		echo '</div>';
	}

	/**
	 * Adds the Health column to the product list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		if ( 'yes' !== Settings::get( 'list_column' ) || ! current_user_can( Settings::capability() ) ) {
			return $columns;
		}
		$out = array();
		foreach ( (array) $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$out['sws_pdh_health'] = __( 'Health', 'swiftswoop-product-data-health-check' );
			}
			$out[ $key ] = $label;
		}
		if ( ! isset( $out['sws_pdh_health'] ) ) {
			$out['sws_pdh_health'] = __( 'Health', 'swiftswoop-product-data-health-check' );
		}
		return $out;
	}

	/**
	 * Renders the Health column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Product id.
	 * @return void
	 */
	public static function render_column( $column, $post_id ) {
		if ( 'sws_pdh_health' !== $column ) {
			return;
		}
		if ( null === self::$rows ) {
			global $wp_query;
			$ids        = $wp_query instanceof \WP_Query ? array_map( 'intval', wp_list_pluck( (array) $wp_query->posts, 'ID' ) ) : array();
			self::$rows = Store::DB_VERSION === get_option( 'sws_pdh_db_version' ) ? Store::products( $ids ) : array();
		}
		$row = isset( self::$rows[ (int) $post_id ] ) ? self::$rows[ (int) $post_id ] : null;
		if ( ! $row ) {
			echo '<span class="sws-pdh-muted" aria-hidden="true">–</span><span class="screen-reader-text">' . esc_html__( 'Not checked', 'swiftswoop-product-data-health-check' ) . '</span>';
			return;
		}
		echo '<a href="' . esc_url( (string) get_edit_post_link( (int) $post_id ) ) . '#sws-pdh-health">' . Admin::score_badge( (int) $row['score'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in score_badge().
	}
}

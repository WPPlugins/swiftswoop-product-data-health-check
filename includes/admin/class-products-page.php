<?php
/**
 * The "Fix list" tab: products with what to fix.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck\Admin;

use SwiftSwoop\ProductDataHealthCheck\Checks;
use SwiftSwoop\ProductDataHealthCheck\Findings;
use SwiftSwoop\ProductDataHealthCheck\Scanner;
use SwiftSwoop\ProductDataHealthCheck\Store;
use SwiftSwoop\ProductDataHealthCheck\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Filters (what, check, category, type, search), the list of products with their score and findings, paging
 * and export buttons.
 */
final class Products_Page {

	/** Products per page. */
	const PER_PAGE = 50;

	/**
	 * Views of the list.
	 *
	 * @return array<string, string> View => label.
	 */
	public static function views() {
		$views = array(
			''         => __( 'All products', 'swiftswoop-product-data-health-check' ),
			'problems' => __( 'With problems', 'swiftswoop-product-data-health-check' ),
			'warnings' => __( 'With warnings', 'swiftswoop-product-data-health-check' ),
			'tips'     => __( 'With tips', 'swiftswoop-product-data-health-check' ),
			'not_ai'   => __( 'Not ready for AI shopping', 'swiftswoop-product-data-health-check' ),
			'ai'       => __( 'Ready for AI shopping', 'swiftswoop-product-data-health-check' ),
			'good'     => __( 'In good shape (90+)', 'swiftswoop-product-data-health-check' ),
			'ignored'  => __( 'With ignored checks', 'swiftswoop-product-data-health-check' ),
		);

		/**
		 * Filters the views of the Fix list. Pro adds "New since the last scan". Each added view needs its
		 * condition from the sws_pdh_list_where filter.
		 *
		 * @param array $views View => label.
		 */
		return (array) apply_filters( 'sws_pdh_list_views', $views );
	}

	/**
	 * Filters from the query string (the page or an export link).
	 *
	 * @return array{view: string, check: string, category: int, type: string, search: string, orderby: string}
	 */
	public static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display filters only.
		$view     = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$check    = isset( $_GET['check'] ) ? sanitize_key( wp_unslash( $_GET['check'] ) ) : '';
		$category = isset( $_GET['category'] ) ? absint( $_GET['category'] ) : 0;
		$type     = isset( $_GET['ptype'] ) ? sanitize_key( wp_unslash( $_GET['ptype'] ) ) : '';
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$orderby  = isset( $_GET['orderby'] ) && 'title' === $_GET['orderby'] ? 'title' : 'score';
		// phpcs:enable
		return array(
			'view'     => isset( self::views()[ $view ] ) ? $view : '',
			'check'    => Checks::get( $check ) ? $check : '',
			'category' => $category,
			'type'     => $type,
			'search'   => Text::shorten( $search, 80, '' ),
			'orderby'  => $orderby,
		);
	}

	/**
	 * Query arguments of the filters, for links.
	 *
	 * @param array $filters Filters.
	 * @return array
	 */
	public static function filter_args( array $filters ) {
		return array_filter(
			array(
				'view'     => $filters['view'],
				'check'    => $filters['check'],
				'category' => $filters['category'] ? (string) $filters['category'] : '',
				'ptype'    => $filters['type'],
				's'        => $filters['search'],
				'orderby'  => 'title' === $filters['orderby'] ? 'title' : '',
			)
		);
	}

	/**
	 * Names of the product types.
	 *
	 * @return array<string, string>
	 */
	public static function type_names() {
		$types = function_exists( 'wc_get_product_types' ) ? wc_get_product_types() : array();
		return is_array( $types ) ? $types : array();
	}

	/**
	 * Plain-text description of the active filters, for exports and the heading.
	 *
	 * @param array $filters Filters.
	 * @return string[]
	 */
	public static function filter_names( array $filters ) {
		$names = array();
		$views = self::views();
		if ( '' !== $filters['view'] ) {
			$names[] = $views[ $filters['view'] ];
		}
		if ( '' !== $filters['check'] ) {
			/* translators: %s: name of a check. */
			$names[] = sprintf( __( 'Check: %s', 'swiftswoop-product-data-health-check' ), Checks::label( $filters['check'] ) );
		}
		if ( $filters['category'] ) {
			$term = get_term( $filters['category'], 'product_cat' );
			if ( $term instanceof \WP_Term ) {
				/* translators: %s: category name. */
				$names[] = sprintf( __( 'Category: %s', 'swiftswoop-product-data-health-check' ), $term->name );
			}
		}
		if ( '' !== $filters['type'] ) {
			$types = self::type_names();
			/* translators: %s: product type, for example "Variable product". */
			$names[] = sprintf( __( 'Type: %s', 'swiftswoop-product-data-health-check' ), isset( $types[ $filters['type'] ] ) ? $types[ $filters['type'] ] : $filters['type'] );
		}
		if ( '' !== $filters['search'] ) {
			/* translators: %s: search words. */
			$names[] = sprintf( __( 'Search: %s', 'swiftswoop-product-data-health-check' ), $filters['search'] );
		}
		return $names;
	}

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Scanner::last() && ! Store::totals()['products'] ) {
			echo '<div class="sws-pdh-empty"><p>' . esc_html__( 'No scan yet. Start the first scan on the Overview tab.', 'swiftswoop-product-data-health-check' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( Admin::url( array( 'tab' => 'overview' ) ) ) . '">' . esc_html__( 'Go to the Overview', 'swiftswoop-product-data-health-check' ) . '</a></p></div>';
			return;
		}
		$filters = self::filters();
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$total   = Store::count( $filters );
		$rows    = Store::rows( $filters, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE, $filters['orderby'] );

		self::render_filters( $filters );

		echo '<div class="sws-pdh-list-head">';
		/* translators: %s: number of products. */
		echo '<h2>' . esc_html( sprintf( _n( '%s product', '%s products', $total, 'swiftswoop-product-data-health-check' ), number_format_i18n( $total ) ) ) . '</h2>';
		Admin::export_buttons(
			static function ( $format ) use ( $filters ) {
				return Exports::url( 'products', $format, self::filter_args( $filters ) );
			}
		);
		echo '</div>';

		if ( ! $rows ) {
			echo '<p class="sws-pdh-empty">' . esc_html__( 'No products match these filters.', 'swiftswoop-product-data-health-check' ) . '</p>';
			return;
		}

		$ids      = array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) );
		$findings = Store::findings( $ids );
		_prime_post_caches( $ids, false, true );
		$types    = self::type_names();
		$ignored  = 'ignored' === $filters['view'];

		echo '<div class="sws-pdh-table-wrap"><table class="widefat striped sws-pdh-table"><thead><tr>';
		echo '<th scope="col" class="sws-pdh-col-product">' . esc_html__( 'Product', 'swiftswoop-product-data-health-check' ) . '</th>';
		echo '<th scope="col" class="sws-pdh-col-score">' . esc_html__( 'Score', 'swiftswoop-product-data-health-check' ) . Tip::html( __( 'Starts at 100. Each problem takes off 25 points, each warning 10 and each tip 3. 90 and more is good, below 60 needs work. Checks you ignore do not count.', 'swiftswoop-product-data-health-check' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Tip::html() escapes.
		echo '<th scope="col" class="sws-pdh-col-ai">' . esc_html__( 'AI ready', 'swiftswoop-product-data-health-check' ) . Tip::html( __( 'Yes when AI assistants such as ChatGPT have what they need to recommend the product: a picture, a real description, a price and a category.', 'swiftswoop-product-data-health-check' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Tip::html() escapes.
		echo '<th scope="col">' . esc_html__( 'What to fix', 'swiftswoop-product-data-health-check' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$id    = (int) $row['product_id'];
			$lines = Findings::lines( (array) $findings[ $id ], true, true );
			echo '<tr><td class="sws-pdh-col-product">';
			echo '<div class="sws-pdh-product">';
			$thumb = get_the_post_thumbnail( $id, array( 48, 48 ) );
			echo '<span class="sws-pdh-thumb">' . ( $thumb ? $thumb : '<span class="sws-pdh-no-thumb" aria-hidden="true"></span>' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core image markup.
			echo '<span><a class="row-title" href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( '' !== $row['title'] ? $row['title'] : '#' . $id ) . '</a>';
			$meta = array();
			if ( '' !== (string) $row['sku'] ) {
				/* translators: %s: SKU. */
				$meta[] = sprintf( __( 'SKU: %s', 'swiftswoop-product-data-health-check' ), $row['sku'] );
			}
			$meta[] = isset( $types[ $row['type'] ] ) ? $types[ $row['type'] ] : $row['type'];
			if ( (int) $row['variations'] ) {
				/* translators: %s: number of variations. */
				$meta[] = sprintf( _n( '%s variation', '%s variations', (int) $row['variations'], 'swiftswoop-product-data-health-check' ), number_format_i18n( (int) $row['variations'] ) );
			}
			if ( 'publish' !== $row['status'] ) {
				$meta[] = get_post_status_object( $row['status'] ) ? get_post_status_object( $row['status'] )->label : $row['status'];
			}
			echo '<span class="sws-pdh-meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>';
			echo '<span class="row-actions visible"><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html__( 'Edit', 'swiftswoop-product-data-health-check' ) . '</a> | ';
			echo '<a href="' . esc_url( (string) get_permalink( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'swiftswoop-product-data-health-check' ) . '</a> | ';
			echo '<a href="' . esc_url( Actions::rescan_url( $id ) ) . '">' . esc_html__( 'Check again', 'swiftswoop-product-data-health-check' ) . '</a></span>';
			echo '</span></div></td>';
			echo '<td class="sws-pdh-col-score">' . Admin::score_badge( (int) $row['score'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in score_badge().
			echo '<td class="sws-pdh-col-ai">' . ( (int) $row['ai_ready'] ? '<span class="sws-pdh-yes" title="' . esc_attr__( 'Ready for AI shopping', 'swiftswoop-product-data-health-check' ) . '">✓</span><span class="screen-reader-text">' . esc_html__( 'Yes', 'swiftswoop-product-data-health-check' ) . '</span>' : '<span class="sws-pdh-no" title="' . esc_attr__( 'Not ready for AI shopping', 'swiftswoop-product-data-health-check' ) . '">–</span><span class="screen-reader-text">' . esc_html__( 'No', 'swiftswoop-product-data-health-check' ) . '</span>' ) . '</td>';
			echo '<td>';
			$open    = array();
			$skipped = array();
			foreach ( $lines as $line ) {
				if ( $line['ignored'] ) {
					$skipped[] = $line;
				} else {
					$open[] = $line;
				}
			}
			if ( $open ) {
				echo '<ul class="sws-pdh-findings">';
				foreach ( $open as $line ) {
					echo Actions::line_html( $line, $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in line_html().
				}
				echo '</ul>';
			} else {
				echo '<p class="sws-pdh-all-good">' . esc_html__( 'Nothing to fix.', 'swiftswoop-product-data-health-check' ) . '</p>';
			}
			if ( $skipped ) {
				/* translators: %s: number of ignored checks. */
				echo '<details class="sws-pdh-ignored"' . ( $ignored ? ' open' : '' ) . '><summary>' . esc_html( sprintf( _n( '%s ignored check', '%s ignored checks', count( $skipped ), 'swiftswoop-product-data-health-check' ), number_format_i18n( count( $skipped ) ) ) ) . '</summary><ul class="sws-pdh-findings">';
				foreach ( $skipped as $line ) {
					echo Actions::line_html( $line, $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in line_html().
				}
				echo '</ul></details>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';

		self::render_pagination( $filters, $page, $total );
	}

	/**
	 * The filter form.
	 *
	 * @param array $filters Filters.
	 * @return void
	 */
	private static function render_filters( array $filters ) {
		$counts = Store::check_counts();
		echo '<form method="get" class="sws-pdh-filters" action="' . esc_url( admin_url( 'edit.php' ) ) . '">';
		echo '<input type="hidden" name="post_type" value="product"><input type="hidden" name="page" value="' . esc_attr( Admin::PAGE ) . '"><input type="hidden" name="tab" value="products">';

		echo '<label class="screen-reader-text" for="sws-pdh-view">' . esc_html__( 'Show', 'swiftswoop-product-data-health-check' ) . '</label><select name="view" id="sws-pdh-view">';
		foreach ( self::views() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $filters['view'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';

		echo '<label class="screen-reader-text" for="sws-pdh-check">' . esc_html__( 'Check', 'swiftswoop-product-data-health-check' ) . '</label><select name="check" id="sws-pdh-check">';
		echo '<option value="">' . esc_html__( 'Any check', 'swiftswoop-product-data-health-check' ) . '</option>';
		$groups = Checks::groups();
		$by     = array();
		foreach ( Checks::all() as $id => $check ) {
			$by[ $check['group'] ][ $id ] = $check;
		}
		foreach ( $groups as $group => $label ) {
			if ( empty( $by[ $group ] ) ) {
				continue;
			}
			echo '<optgroup label="' . esc_attr( $label ) . '">';
			foreach ( $by[ $group ] as $id => $check ) {
				$n = isset( $counts[ $id ] ) ? $counts[ $id ] : 0;
				echo '<option value="' . esc_attr( $id ) . '"' . selected( $filters['check'], $id, false ) . '>' . esc_html( $check['label'] . ' (' . number_format_i18n( $n ) . ')' ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '</select>';

		echo '<label class="screen-reader-text" for="sws-pdh-category">' . esc_html__( 'Category', 'swiftswoop-product-data-health-check' ) . '</label>';
		wp_dropdown_categories(
			array(
				'taxonomy'          => 'product_cat',
				'name'              => 'category',
				'id'                => 'sws-pdh-category',
				'show_option_all'   => __( 'All categories', 'swiftswoop-product-data-health-check' ),
				'hide_empty'        => false,
				'hierarchical'      => true,
				'selected'          => $filters['category'],
				'value_field'       => 'term_id',
				'show_count'        => false,
				'orderby'           => 'name',
			)
		);

		$types = self::type_names();
		echo '<label class="screen-reader-text" for="sws-pdh-type">' . esc_html__( 'Product type', 'swiftswoop-product-data-health-check' ) . '</label><select name="ptype" id="sws-pdh-type"><option value="">' . esc_html__( 'All types', 'swiftswoop-product-data-health-check' ) . '</option>';
		foreach ( Store::types() as $type ) {
			echo '<option value="' . esc_attr( $type ) . '"' . selected( $filters['type'], $type, false ) . '>' . esc_html( isset( $types[ $type ] ) ? $types[ $type ] : $type ) . '</option>';
		}
		echo '</select>';

		echo '<label class="screen-reader-text" for="sws-pdh-search">' . esc_html__( 'Search products', 'swiftswoop-product-data-health-check' ) . '</label>';
		echo '<input type="search" name="s" id="sws-pdh-search" value="' . esc_attr( $filters['search'] ) . '" placeholder="' . esc_attr__( 'Name or SKU', 'swiftswoop-product-data-health-check' ) . '">';

		echo '<label class="screen-reader-text" for="sws-pdh-orderby">' . esc_html__( 'Sort by', 'swiftswoop-product-data-health-check' ) . '</label><select name="orderby" id="sws-pdh-orderby">';
		echo '<option value="score"' . selected( $filters['orderby'], 'score', false ) . '>' . esc_html__( 'Lowest score first', 'swiftswoop-product-data-health-check' ) . '</option>';
		echo '<option value="title"' . selected( $filters['orderby'], 'title', false ) . '>' . esc_html__( 'Name A–Z', 'swiftswoop-product-data-health-check' ) . '</option>';
		echo '</select>';

		echo '<button type="submit" class="button">' . esc_html__( 'Filter', 'swiftswoop-product-data-health-check' ) . '</button>';
		if ( self::filter_args( $filters ) ) {
			echo ' <a href="' . esc_url( Admin::url( array( 'tab' => 'products' ) ) ) . '">' . esc_html__( 'Show all', 'swiftswoop-product-data-health-check' ) . '</a>';
		}
		echo '</form>';
		if ( '' !== $filters['check'] ) {
			$check = Checks::get( $filters['check'] );
			echo '<p class="sws-pdh-check-help"><strong>' . esc_html( $check['label'] ) . ':</strong> ' . esc_html( $check['help'] ) . '</p>';
		}
	}

	/**
	 * Page links.
	 *
	 * @param array $filters Filters.
	 * @param int   $page    Current page.
	 * @param int   $total   Products.
	 * @return void
	 */
	private static function render_pagination( array $filters, $page, $total ) {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages < 2 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', Admin::url( array_merge( array( 'tab' => 'products' ), self::filter_args( $filters ) ) ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => $pages,
				'prev_text' => '‹',
				'next_text' => '›',
			)
		);
		echo '<div class="tablenav"><div class="tablenav-pages sws-pdh-pages">' . wp_kses_post( (string) $links ) . '</div></div>';
	}
}

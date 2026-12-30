<?php
/**
 * The Overview tab: catalogue score, numbers and what to fix first.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck\Admin;

use SwiftSwoop\ProductDataHealthCheck\Checks;
use SwiftSwoop\ProductDataHealthCheck\Format;
use SwiftSwoop\ProductDataHealthCheck\Scanner;
use SwiftSwoop\ProductDataHealthCheck\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the scan button with its progress bar, the score of the whole catalogue, how many products have
 * problems, how many are ready for AI shopping, and the checks that fail most often.
 */
final class Overview_Page {

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public static function render() {
		$last   = Scanner::last();
		$state  = Scanner::state();
		$totals = Store::totals();

		self::render_scan_box( $last, $state );

		if ( ! $last && ! $totals['products'] ) {
			return;
		}

		self::render_cards( $totals, $last );

		/**
		 * Fires after the number cards of the Overview. Pro shows the score history here.
		 *
		 * @param array      $totals Totals of Store::totals().
		 * @param array|null $last   Summary of the last scan.
		 */
		do_action( 'sws_pdh_overview_after_cards', $totals, $last );

		self::render_top_checks( $totals );
		self::render_ai_box( $totals );
	}

	/**
	 * The scan box: first scan, scan again, or continue a scan that stopped.
	 *
	 * @param array|null $last  Last scan.
	 * @param array|null $state Running scan.
	 * @return void
	 */
	private static function render_scan_box( $last, $state ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only starts the scan in the browser after a click elsewhere.
		$auto = isset( $_GET['scan'] ) && 'now' === $_GET['scan'];

		echo '<div class="sws-pdh-scan' . ( $last ? '' : ' is-first' ) . '" id="sws-pdh-scan" data-auto="' . ( $auto ? '1' : '0' ) . '">';
		if ( ! $last && ! $state ) {
			$total = Scanner::total();
			echo '<h2>' . esc_html__( 'Check your product data', 'swiftswoop-product-data-health-check' ) . '</h2>';
			/* translators: %s: number of products. */
			echo '<p>' . esc_html( sprintf( _n( 'The scan reads your %s product and its variations, and lists what is missing or broken: pictures, descriptions, prices, weights, SKUs, GTINs and variations.', 'The scan reads your %s products and their variations, and lists what is missing or broken: pictures, descriptions, prices, weights, SKUs, GTINs and variations.', max( 1, $total ), 'swiftswoop-product-data-health-check' ), number_format_i18n( $total ) ) ) . '</p>';
			echo '<p class="sws-pdh-muted">' . esc_html__( 'The scan does not change your product data.', 'swiftswoop-product-data-health-check' ) . '</p>';
			echo '<p><button type="button" class="button button-primary button-hero sws-pdh-start" data-do="start">' . esc_html__( 'Start the scan', 'swiftswoop-product-data-health-check' ) . '</button></p>';
		} elseif ( $state ) {
			/* translators: 1: products checked, 2: all products. */
			echo '<p><strong>' . esc_html( sprintf( __( 'A scan stopped after %1$s of %2$s products.', 'swiftswoop-product-data-health-check' ), number_format_i18n( (int) $state['done'] ), number_format_i18n( (int) $state['total'] ) ) ) . '</strong></p>';
			echo '<p class="sws-pdh-scan-buttons"><button type="button" class="button button-primary sws-pdh-start" data-do="step">' . esc_html__( 'Continue', 'swiftswoop-product-data-health-check' ) . '</button> ';
			echo '<button type="button" class="button sws-pdh-start" data-do="restart">' . esc_html__( 'Start again', 'swiftswoop-product-data-health-check' ) . '</button></p>';
		} else {
			$when = Format::datetime( (string) $last['finished'] );
			if ( 'schedule' === ( $last['source'] ?? '' ) ) {
				/* translators: %s: date and time of the last scan. */
				$text = __( 'Last scan: %s (scheduled)', 'swiftswoop-product-data-health-check' );
			} else {
				/* translators: %s: date and time of the last scan. */
				$text = __( 'Last scan: %s', 'swiftswoop-product-data-health-check' );
			}
			echo '<p class="sws-pdh-scan-line"><span>' . esc_html( sprintf( $text, $when ) ) . '</span> ';
			echo '<button type="button" class="button button-primary sws-pdh-start" data-do="start">' . esc_html__( 'Scan again', 'swiftswoop-product-data-health-check' ) . '</button></p>';
			echo '<p class="sws-pdh-muted">' . esc_html__( 'Products you save are checked again right away. Scan again after imports, bulk edits or changes in Settings.', 'swiftswoop-product-data-health-check' ) . '</p>';
		}
		echo '<div class="sws-pdh-progress" hidden><div class="sws-pdh-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></div><p class="sws-pdh-progress-text" aria-live="polite"></p>';
		echo '<p class="sws-pdh-progress-error notice notice-error inline" hidden></p></div>';
		echo '</div>';
	}

	/**
	 * Score and number cards.
	 *
	 * @param array      $totals Totals.
	 * @param array|null $last   Last scan.
	 * @return void
	 */
	private static function render_cards( array $totals, $last ) {
		$n     = max( 1, (int) $totals['products'] );
		$share = static function ( $count ) use ( $n ) {
			/* translators: %s: share in percent. */
			return sprintf( __( '%s%% of products', 'swiftswoop-product-data-health-check' ), number_format_i18n( round( 100 * $count / $n ) ) );
		};
		$labels = Admin::band_labels();
		$band   = \SwiftSwoop\ProductDataHealthCheck\Score::band( (int) $totals['score'] );

		echo '<div class="sws-pdh-summary">';
		echo '<div class="sws-pdh-score-card">';
		echo '<span class="sws-pdh-card-label">' . esc_html__( 'Catalogue score', 'swiftswoop-product-data-health-check' ) . '</span>';
		echo Admin::score_badge( (int) $totals['score'], true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in score_badge().
		echo '<span class="sws-pdh-card-note">' . esc_html( $labels[ $band ] ) . '</span>';
		if ( $last && null !== ( $last['previous_score'] ?? null ) ) {
			$diff = (int) $totals['score'] - (int) $last['previous_score'];
			if ( 0 !== $diff ) {
				/* translators: %s: change of the score since the scan before, for example +4 or −2. */
				echo '<span class="sws-pdh-card-note ' . ( $diff > 0 ? 'is-up' : 'is-down' ) . '">' . esc_html( sprintf( __( '%s since the scan before', 'swiftswoop-product-data-health-check' ), ( $diff > 0 ? '+' : '−' ) . number_format_i18n( abs( $diff ) ) ) ) . '</span>';
			}
		}
		echo '</div>';

		echo '<div class="sws-pdh-cards">';
		$variations = (int) $totals['variations'];
		/* translators: %s: number of variations. */
		$note = $variations ? sprintf( _n( 'and %s variation', 'and %s variations', $variations, 'swiftswoop-product-data-health-check' ), number_format_i18n( $variations ) ) : '';
		self::card( __( 'Products checked', 'swiftswoop-product-data-health-check' ), number_format_i18n( (int) $totals['products'] ), $note, Admin::url( array( 'tab' => 'products' ) ), '' );
		self::card( __( 'With problems', 'swiftswoop-product-data-health-check' ), number_format_i18n( (int) $totals['problems'] ), $share( $totals['problems'] ), Admin::url( array( 'tab' => 'products', 'view' => 'problems' ) ), $totals['problems'] ? 'is-problem' : '' );
		self::card( __( 'With warnings', 'swiftswoop-product-data-health-check' ), number_format_i18n( (int) $totals['warnings'] ), $share( $totals['warnings'] ), Admin::url( array( 'tab' => 'products', 'view' => 'warnings' ) ), $totals['warnings'] ? 'is-warning' : '' );
		self::card( __( 'In good shape', 'swiftswoop-product-data-health-check' ), number_format_i18n( (int) $totals['good'] ), __( 'score 90 or more', 'swiftswoop-product-data-health-check' ), Admin::url( array( 'tab' => 'products', 'view' => 'good' ) ), 'is-good' );
		self::card( __( 'Ready for AI shopping', 'swiftswoop-product-data-health-check' ), number_format_i18n( (int) $totals['ai_ready'] ), $share( $totals['ai_ready'] ), Admin::url( array( 'tab' => 'products', 'view' => 'not_ai' ) ), 'is-ai' );
		echo '</div></div>';
	}

	/**
	 * One number card.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $note  Small note.
	 * @param string $url   Link.
	 * @param string $class Extra class.
	 * @return void
	 */
	private static function card( $label, $value, $note, $url, $class ) {
		printf(
			'<a class="sws-pdh-card %1$s" href="%2$s"><span class="sws-pdh-card-label">%3$s</span><span class="sws-pdh-card-value">%4$s</span><span class="sws-pdh-card-note">%5$s</span></a>',
			esc_attr( $class ),
			esc_url( $url ),
			esc_html( $label ),
			esc_html( $value ),
			esc_html( $note )
		);
	}

	/**
	 * The checks that fail most often, problems first.
	 *
	 * @param array $totals Totals.
	 * @return void
	 */
	private static function render_top_checks( array $totals ) {
		$counts = Store::check_counts();
		echo '<h2>' . esc_html__( 'What to fix first', 'swiftswoop-product-data-health-check' ) . '</h2>';
		if ( ! $counts ) {
			echo '<p class="sws-pdh-empty">' . esc_html__( 'Nothing to fix. Every product passed every check.', 'swiftswoop-product-data-health-check' ) . '</p>';
			return;
		}
		$rank = array(
			Checks::PROBLEM => 0,
			Checks::WARNING => 1,
			Checks::TIP     => 2,
		);
		$ids  = array_keys( $counts );
		usort(
			$ids,
			static function ( $a, $b ) use ( $counts, $rank ) {
				$la = $rank[ Checks::level( $a ) ] ?? 3;
				$lb = $rank[ Checks::level( $b ) ] ?? 3;
				return $la !== $lb ? $la - $lb : $counts[ $b ] - $counts[ $a ];
			}
		);
		$n = max( 1, (int) $totals['products'] );
		echo '<table class="widefat striped sws-pdh-top"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Check', 'swiftswoop-product-data-health-check' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Level', 'swiftswoop-product-data-health-check' ) . Tip::html( __( 'Problem: shoppers or Google may skip the product. Warning: it works, but sells worse. Tip: a small improvement.', 'swiftswoop-product-data-health-check' ) ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Tip::html() escapes.
		echo '<th scope="col" class="num">' . esc_html__( 'Products', 'swiftswoop-product-data-health-check' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'How to fix it', 'swiftswoop-product-data-health-check' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $ids as $id ) {
			$check = Checks::get( $id );
			if ( ! $check ) {
				continue;
			}
			$url = Admin::url(
				array(
					'tab'   => 'products',
					'check' => $id,
				)
			);
			echo '<tr><td><a href="' . esc_url( $url ) . '"><strong>' . esc_html( $check['label'] ) . '</strong></a></td>';
			echo '<td>' . Admin::level_badge( $check['level'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in level_badge().
			echo '<td class="num"><a href="' . esc_url( $url ) . '">' . esc_html( number_format_i18n( $counts[ $id ] ) ) . '</a> <span class="sws-pdh-muted">(' . esc_html( number_format_i18n( round( 100 * $counts[ $id ] / $n ) ) ) . '%)</span></td>';
			echo '<td class="sws-pdh-howto-cell">' . esc_html( $check['help'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$ignored = Store::ignored_count();
		if ( $ignored ) {
			/* translators: %s: number of products. */
			echo '<p class="sws-pdh-muted"><a href="' . esc_url( Admin::url( array( 'tab' => 'products', 'view' => 'ignored' ) ) ) . '">' . esc_html( sprintf( _n( '%s product has checks you chose to ignore.', '%s products have checks you chose to ignore.', $ignored, 'swiftswoop-product-data-health-check' ), number_format_i18n( $ignored ) ) ) . '</a></p>';
		}
	}

	/**
	 * What "Ready for AI shopping" means.
	 *
	 * @param array $totals Totals.
	 * @return void
	 */
	private static function render_ai_box( array $totals ) {
		$not = max( 0, (int) $totals['products'] - (int) $totals['ai_ready'] );
		echo '<div class="sws-pdh-ai">';
		echo '<h2>' . esc_html__( 'Ready for AI shopping and llms.txt', 'swiftswoop-product-data-health-check' ) . '</h2>';
		echo '<p>' . esc_html__( 'Shoppers ask ChatGPT, Gemini, Perplexity or Copilot what to buy, and these assistants read shop pages, product feeds and llms.txt files. They can only recommend a product they understand: one with a picture, a real description, a price and a category.', 'swiftswoop-product-data-health-check' ) . '</p>';
		/* translators: 1: products ready, 2: all products. */
		echo '<p><strong>' . esc_html( sprintf( __( '%1$s of %2$s products are ready.', 'swiftswoop-product-data-health-check' ), number_format_i18n( (int) $totals['ai_ready'] ), number_format_i18n( (int) $totals['products'] ) ) ) . '</strong> ';
		if ( $not ) {
			/* translators: %s: number of products. */
			echo '<a href="' . esc_url( Admin::url( array( 'tab' => 'products', 'view' => 'not_ai' ) ) ) . '">' . esc_html( sprintf( _n( 'Show the %s product that is not ready', 'Show the %s products that are not ready', $not, 'swiftswoop-product-data-health-check' ), number_format_i18n( $not ) ) ) . '</a>';
		}
		echo '</p>';
		$ai = array();
		foreach ( Checks::all() as $check ) {
			if ( ! empty( $check['ai'] ) ) {
				$ai[] = $check['label'];
			}
		}
		/* translators: %s: list of checks. */
		echo '<p class="sws-pdh-muted">' . esc_html( sprintf( __( 'A product is ready when none of these checks fail: %s.', 'swiftswoop-product-data-health-check' ), implode( ', ', $ai ) ) ) . '</p>';
		echo '</div>';
	}
}

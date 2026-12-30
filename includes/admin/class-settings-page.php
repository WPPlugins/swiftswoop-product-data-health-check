<?php
/**
 * The Settings tab.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck\Admin;

use SwiftSwoop\ProductDataHealthCheck\Checks;
use SwiftSwoop\ProductDataHealthCheck\Settings;
use SwiftSwoop\ProductDataHealthCheck\Snapshot;
use SwiftSwoop\ProductDataHealthCheck\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Which checks run, the limits they use, where GTINs are kept and which products are checked.
 */
final class Settings_Page {

	/** Option set when a setting changed that needs a new scan. */
	const RESCAN_FLAG = 'sws_pdh_needs_scan';

	/**
	 * After saving: forget the findings of checks that were switched off, and ask for a new scan when limits
	 * or switched-on checks changed.
	 *
	 * @param mixed $old Old value.
	 * @param mixed $new New value.
	 * @return void
	 */
	public static function saved( $old, $new ) {
		$old = is_array( $old ) ? array_merge( Settings::defaults(), $old ) : Settings::defaults();
		$new = is_array( $new ) ? array_merge( Settings::defaults(), $new ) : Settings::defaults();

		$before = Checks::enabled( (array) $old['checks'] );
		$after  = Checks::enabled( (array) $new['checks'] );
		$off    = array_diff( $before, $after );
		if ( $off ) {
			Store::drop_checks( $off );
		}
		$rescan = (bool) array_diff( $after, $before );
		foreach ( array( 'min_words', 'min_image', 'max_title', 'gtin_meta', 'include_private', 'include_drafts' ) as $key ) {
			if ( (string) $old[ $key ] !== (string) $new[ $key ] ) {
				$rescan = true;
			}
		}

		/**
		 * Filters whether changed settings need a new scan. Pro checks its own keys.
		 *
		 * @param bool  $rescan Whether a scan is needed.
		 * @param array $old    Old settings.
		 * @param array $new    New settings.
		 */
		if ( apply_filters( 'sws_pdh_settings_need_scan', $rescan, $old, $new ) ) {
			update_option( self::RESCAN_FLAG, 1, false );
		}
	}

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public static function render() {
		$s      = Settings::all();
		$name   = Settings::OPTION;
		$on     = array_flip( Settings::enabled_checks() );
		$levels = Checks::levels();

		// The settings page is not under Settings, so WordPress does not show "Settings saved." by itself.
		settings_errors();

		echo '<form method="post" action="options.php" class="sws-pdh-settings">';
		settings_fields( Settings::GROUP );

		echo '<h2>' . esc_html__( 'Checks', 'swiftswoop-product-data-health-check' ) . '</h2>';
		echo '<p class="sws-pdh-hint">' . esc_html__( 'Switch off what does not apply to your shop, for example GTINs when you make your products yourself. A problem takes 25 points off a product’s score, a warning 10 and a tip 3.', 'swiftswoop-product-data-health-check' ) . '</p>';
		$by = array();
		foreach ( Checks::all() as $id => $check ) {
			$by[ $check['group'] ][ $id ] = $check;
		}
		echo '<div class="sws-pdh-check-groups">';
		foreach ( Checks::groups() as $group => $label ) {
			if ( empty( $by[ $group ] ) ) {
				continue;
			}
			echo '<fieldset class="sws-pdh-check-group"><legend>' . esc_html( $label ) . '</legend>';
			foreach ( $by[ $group ] as $id => $check ) {
				printf(
					'<label><input type="hidden" name="%1$s[checks][%2$s]" value="no"><input type="checkbox" name="%1$s[checks][%2$s]" value="yes"%3$s> %4$s %5$s</label>',
					esc_attr( $name ),
					esc_attr( $id ),
					checked( isset( $on[ $id ] ), true, false ),
					esc_html( $check['label'] ),
					'<span class="sws-pdh-level is-' . esc_attr( $check['level'] ) . '">' . esc_html( $levels[ $check['level'] ] ?? $check['level'] ) . '</span>'
				);
			}
			echo '</fieldset>';
		}
		echo '</div>';

		echo '<h2>' . esc_html__( 'Limits', 'swiftswoop-product-data-health-check' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		self::number_row( 'min_words', __( 'Shortest description', 'swiftswoop-product-data-health-check' ), (int) $s['min_words'], __( 'words', 'swiftswoop-product-data-health-check' ), __( 'Descriptions with fewer words get “Description is very short”. 50 words are about three sentences. In Chinese and Japanese, two characters count as one word.', 'swiftswoop-product-data-health-check' ) );
		self::number_row( 'min_image', __( 'Smallest image', 'swiftswoop-product-data-health-check' ), (int) $s['min_image'], __( 'pixels', 'swiftswoop-product-data-health-check' ), __( 'Main images whose shorter side is smaller get “Image is small”. 800 pixels let shoppers zoom in; Google Shopping needs at least 100 (250 for clothing).', 'swiftswoop-product-data-health-check' ) );
		self::number_row( 'max_title', __( 'Longest title', 'swiftswoop-product-data-health-check' ), (int) $s['max_title'], __( 'characters', 'swiftswoop-product-data-health-check' ), __( 'Longer titles get “Title is very long”. Google Shopping shows up to 150 characters.', 'swiftswoop-product-data-health-check' ) );
		echo '</table>';

		echo '<h2>' . esc_html__( 'GTIN, EAN and UPC', 'swiftswoop-product-data-health-check' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="sws-pdh-gtin-meta">' . esc_html__( 'Field of another plugin', 'swiftswoop-product-data-health-check' ) . '</label></th><td>';
		echo '<input type="text" class="regular-text code" id="sws-pdh-gtin-meta" name="' . esc_attr( $name ) . '[gtin_meta]" value="' . esc_attr( (string) $s['gtin_meta'] ) . '" placeholder="_my_ean">';
		echo '<p class="description">' . esc_html__( 'The plugin reads WooCommerce’s own “GTIN, UPC, EAN or ISBN” field under Inventory first, then the fields of Germanized, EAN for WooCommerce, Product GTIN for WooCommerce, Product Feed PRO and Yoast WooCommerce SEO. If your GTINs are in another custom field, enter its name (meta key) here.', 'swiftswoop-product-data-health-check' ) . '</p>';
		/* translators: %s: list of meta keys. */
		echo '<p class="description sws-pdh-muted">' . esc_html( sprintf( __( 'Fields read now: %s', 'swiftswoop-product-data-health-check' ), implode( ', ', array_merge( array( '_global_unique_id' ), Snapshot::gtin_meta_keys(), array( 'wpseo_global_identifier_values' ) ) ) ) ) . '</p>';
		echo '</td></tr></table>';

		echo '<h2>' . esc_html__( 'Products and display', 'swiftswoop-product-data-health-check' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row">' . esc_html__( 'Which products', 'swiftswoop-product-data-health-check' ) . '</th><td><fieldset>';
		echo '<p>' . esc_html__( 'Published products are always checked.', 'swiftswoop-product-data-health-check' ) . '</p>';
		self::checkbox( 'include_private', __( 'Also check private products', 'swiftswoop-product-data-health-check' ), 'yes' === $s['include_private'] );
		self::checkbox( 'include_drafts', __( 'Also check drafts, pending and scheduled products', 'swiftswoop-product-data-health-check' ), 'yes' === $s['include_drafts'] );
		echo '</fieldset></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Product list', 'swiftswoop-product-data-health-check' ) . '</th><td>';
		self::checkbox( 'list_column', __( 'Show the health score as a column in Products › All Products', 'swiftswoop-product-data-health-check' ), 'yes' === $s['list_column'] );
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="sws-pdh-delimiter">' . esc_html__( 'CSV separator', 'swiftswoop-product-data-health-check' ) . '</label></th><td><select id="sws-pdh-delimiter" name="' . esc_attr( $name ) . '[csv_delimiter]">';
		foreach (
			array(
				';'  => __( 'Semicolon ( ; ) for Excel in Europe', 'swiftswoop-product-data-health-check' ),
				','  => __( 'Comma ( , )', 'swiftswoop-product-data-health-check' ),
			) as $value => $label
		) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $s['csv_delimiter'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'When deleting the plugin', 'swiftswoop-product-data-health-check' ) . '</th><td>';
		self::checkbox( 'delete_data', __( 'Delete the scan results and settings', 'swiftswoop-product-data-health-check' ), 'yes' === $s['delete_data'] );
		echo '</td></tr>';

		/**
		 * Fires at the end of the settings table. Pro adds its own rows.
		 *
		 * @param array $s Settings.
		 */
		do_action( 'sws_pdh_settings_rows', $s );
		echo '</table>';

		submit_button();
		echo '</form>';

		echo '<h2>' . esc_html__( 'Start over', 'swiftswoop-product-data-health-check' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sws-pdh-clear">';
		echo '<input type="hidden" name="action" value="sws_pdh_clear">';
		wp_nonce_field( 'sws_pdh_clear' );
		echo '<p>' . esc_html__( 'Deletes all scan results. Your products and the checks you ignored stay as they are.', 'swiftswoop-product-data-health-check' ) . '</p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Delete all results', 'swiftswoop-product-data-health-check' ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * A number row.
	 *
	 * @param string $key   Setting.
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @param string $unit  Unit after the field.
	 * @param string $help  Help text.
	 * @return void
	 */
	private static function number_row( $key, $label, $value, $unit, $help ) {
		printf(
			'<tr><th scope="row"><label for="sws-pdh-%1$s">%2$s</label></th><td><input type="number" min="1" step="1" class="small-text" id="sws-pdh-%1$s" name="%3$s[%1$s]" value="%4$s"> %5$s<p class="description">%6$s</p></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Settings::OPTION ),
			esc_attr( (string) $value ),
			esc_html( $unit ),
			esc_html( $help )
		);
	}

	/**
	 * A checkbox with label.
	 *
	 * @param string $key     Setting.
	 * @param string $label   Label.
	 * @param bool   $checked Checked.
	 * @return void
	 */
	private static function checkbox( $key, $label, $checked ) {
		printf(
			'<label><input type="hidden" name="%1$s[%2$s]" value="no"><input type="checkbox" name="%1$s[%2$s]" value="yes"%3$s> %4$s</label><br>',
			esc_attr( Settings::OPTION ),
			esc_attr( $key ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}
}

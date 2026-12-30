<?php
/**
 * "How to use" box and the Help & FAQ tab.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Explains the plugin in simple words: a short "How to use" box above every tab, which each user can close,
 * and a Help & FAQ tab with screenshots and examples. The Pro add-on adds its own steps, sections and questions.
 */
final class Help_Page {

	/** User meta key: the user closed the "How to use" box. */
	const HIDE_META = 'sws_pdh_hide_howto';

	/**
	 * Registers the handler that closes or reopens the box.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_sws_pdh_howto', array( __CLASS__, 'toggle' ) );
	}

	/**
	 * URL of an image in this plugin's assets/images folder.
	 *
	 * @param string $file File name.
	 * @return string
	 */
	public static function image( $file ) {
		return SWS_PDH_URL . 'assets/images/' . $file . '?ver=' . SWS_PDH_VERSION;
	}

	/**
	 * Whether an image URL of this or the Pro plugin points to a file that exists. Missing screenshots are skipped.
	 *
	 * @param string $url Image URL.
	 * @return bool
	 */
	private static function image_exists( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( 0 !== strpos( $url, SWS_PDH_URL ) ) {
			return true; // Images of the Pro add-on: trust them.
		}
		return is_readable( SWS_PDH_DIR . 'assets/images/' . basename( $path ) );
	}

	/**
	 * Steps of the "How to use" box.
	 *
	 * @return array<string, array{title: string, text: string}>
	 */
	public static function howto_steps() {
		$steps = array(
			'scan' => array(
				'title' => __( 'Scan your products.', 'swiftswoop-product-data-health-check' ),
				'text'  => __( 'On the Overview, click “Start the scan”. It reads every published product and variation and changes nothing.', 'swiftswoop-product-data-health-check' ),
			),
			'fix'  => array(
				'title' => __( 'Work through the Fix list.', 'swiftswoop-product-data-health-check' ),
				'text'  => __( 'Problems first: products that cannot be bought or look broken. Open a product, fix it, save it: it is checked again right away.', 'swiftswoop-product-data-health-check' ),
			),
			'tune' => array(
				'title' => __( 'Switch off what does not apply.', 'swiftswoop-product-data-health-check' ),
				'text'  => __( 'In Settings, turn off checks your shop does not need (for example GTINs for handmade goods), or ignore a check for a single product.', 'swiftswoop-product-data-health-check' ),
			),
		);

		/**
		 * Filters the steps of the "How to use" box. Pro adds the bulk fixes.
		 *
		 * @param array $steps Steps keyed by ID, each with title and text.
		 */
		return (array) apply_filters( 'sws_pdh_howto_steps', $steps );
	}

	/**
	 * Whether the current user closed the "How to use" box.
	 *
	 * @return bool
	 */
	public static function is_hidden() {
		return (bool) get_user_meta( get_current_user_id(), self::HIDE_META, true );
	}

	/**
	 * URL that closes (hide = 1) or reopens (hide = 0) the box.
	 *
	 * @param bool $hide Close or reopen.
	 * @return string
	 */
	public static function toggle_url( $hide ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'sws_pdh_howto',
					'hide'   => $hide ? '1' : '0',
				),
				admin_url( 'admin-post.php' )
			),
			'sws_pdh_howto'
		);
	}

	/**
	 * Closes or reopens the box for the current user, then goes back.
	 *
	 * @return void
	 */
	public static function toggle() {
		check_admin_referer( 'sws_pdh_howto' );
		if ( ! current_user_can( \SwiftSwoop\ProductDataHealthCheck\Settings::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'swiftswoop-product-data-health-check' ), 403 );
		}
		$hide = ! empty( $_GET['hide'] );
		if ( $hide ) {
			update_user_meta( get_current_user_id(), self::HIDE_META, 1 );
		} else {
			delete_user_meta( get_current_user_id(), self::HIDE_META );
		}
		$requested_with = isset( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ) : '';
		if ( 'fetch' === $requested_with ) {
			wp_send_json_success();
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : Admin::url() );
		exit;
	}

	/**
	 * The "How to use" box above the tabs.
	 *
	 * @return void
	 */
	public static function render_howto() {
		if ( self::is_hidden() ) {
			return;
		}
		echo '<div class="sws-pdh-howto" id="sws-pdh-howto" role="region" aria-labelledby="sws-pdh-howto-title">';
		printf(
			'<a class="sws-pdh-howto-close" href="%1$s" aria-label="%2$s" title="%2$s"><span aria-hidden="true">&times;</span></a>',
			esc_url( self::toggle_url( true ) ),
			esc_attr__( 'Close this box', 'swiftswoop-product-data-health-check' )
		);
		echo '<h2 id="sws-pdh-howto-title">' . esc_html__( 'How to use the product health check', 'swiftswoop-product-data-health-check' ) . '</h2>';
		echo '<p>' . esc_html__( 'Missing pictures, thin descriptions, prices of 0, missing weights and broken variations cost sales, and they keep your products out of Google Shopping and AI answers. This check finds them all in one list.', 'swiftswoop-product-data-health-check' ) . '</p>';
		echo '<ol class="sws-pdh-howto-steps">';
		foreach ( self::howto_steps() as $step ) {
			echo '<li><strong>' . esc_html( $step['title'] ) . '</strong> ' . esc_html( $step['text'] ) . '</li>';
		}
		echo '</ol>';
		printf(
			'<p class="sws-pdh-howto-more"><a href="%1$s">%2$s</a></p>',
			esc_url( Admin::url( array( 'tab' => 'help' ) ) ),
			esc_html__( 'More help, screenshots and examples: Help & FAQ', 'swiftswoop-product-data-health-check' )
		);
		echo '</div>';
	}

	/**
	 * Sections of the Help & FAQ tab.
	 *
	 * Each section has an id and title and may have text (paragraphs), steps (a numbered list),
	 * example (title and lines, shown in a box) and image (src, alt, caption).
	 *
	 * @return array<int, array>
	 */
	public static function sections() {
		$sections = array(
			array(
				'id'      => 'idea',
				'title'   => __( 'The idea in one minute', 'swiftswoop-product-data-health-check' ),
				'text'    => array(
					__( 'Shops grow product by product: imported from a supplier list, copied from an older product, added in a hurry before a market. Over the years, gaps pile up: a product without a picture, a description of one line, a variation without a price, a weight nobody entered. Each gap is small, but together they cost sales, break shipping rates and keep products out of Google Shopping, price comparison sites and AI shopping assistants.', 'swiftswoop-product-data-health-check' ),
					__( 'The health check reads every product and variation, runs 34 checks and gives each product a score from 0 to 100. The Fix list shows the products with the lowest score first, with exactly what is missing.', 'swiftswoop-product-data-health-check' ),
				),
				'example' => array(
					'title' => __( 'Example: a shop with 240 products', 'swiftswoop-product-data-health-check' ),
					'lines' => array(
						__( 'The first scan takes under a minute. Catalogue score: 71.', 'swiftswoop-product-data-health-check' ),
						__( '9 products have problems: 3 without a picture, 2 variable products whose variations were all switched off, 4 variations without a price.', 'swiftswoop-product-data-health-check' ),
						__( '58 products have no weight, so the shipping rates by weight charge too little for them.', 'swiftswoop-product-data-health-check' ),
						__( 'After an afternoon with the Fix list, the score is 88 and 210 products are ready for AI shopping.', 'swiftswoop-product-data-health-check' ),
					),
				),
				'image'   => array(
					'src'     => self::image( 'help-overview.jpg' ),
					'alt'     => __( 'The Overview with the catalogue score, number cards and the checks that fail most', 'swiftswoop-product-data-health-check' ),
					'caption' => __( 'Overview: the score of the whole catalogue and what to fix first.', 'swiftswoop-product-data-health-check' ),
				),
			),
			array(
				'id'    => 'scan',
				'title' => __( 'Step 1: Scan', 'swiftswoop-product-data-health-check' ),
				'text'  => array(
					__( 'Click “Start the scan” on the Overview. The scan runs in small steps while the page is open, so even shops with tens of thousands of products never hit a time limit. If you close the page, the scan waits; click “Continue” to go on.', 'swiftswoop-product-data-health-check' ),
					__( 'After the first scan you rarely need to scan again: every product you save is checked again right away, and so are the products that share its SKU, GTIN or title. Scan again after a big import, a bulk edit, or a change in Settings.', 'swiftswoop-product-data-health-check' ),
				),
			),
			array(
				'id'      => 'fix',
				'title'   => __( 'Step 2: Work through the Fix list', 'swiftswoop-product-data-health-check' ),
				'text'    => array(
					__( 'The Fix list starts with the lowest scores. Each line names the check, the detail (which variation, how many words, which other product has the same SKU) and, when you point at it, how to fix it. Filter by problems, by one check, by category or by product type, and print or download the list for whoever does the work.', 'swiftswoop-product-data-health-check' ),
					__( 'Open a product with its name, fix it and save it. The Product health box on the right of the product screen shows the same findings, so you do not need to switch pages.', 'swiftswoop-product-data-health-check' ),
				),
				'example' => array(
					'title' => __( 'How the score works', 'swiftswoop-product-data-health-check' ),
					'lines' => array(
						__( 'Every product starts at 100. A problem takes off 25 points, a warning 10 and a tip 3.', 'swiftswoop-product-data-health-check' ),
						__( 'A check counts once per product, however many variations fail it.', 'swiftswoop-product-data-health-check' ),
						__( 'From 90 a product is in good shape; below 60 it needs work. The catalogue score is the average of all products.', 'swiftswoop-product-data-health-check' ),
					),
				),
				'image'   => array(
					'src'     => self::image( 'help-fix-list.jpg' ),
					'alt'     => __( 'The Fix list with scores and findings per product', 'swiftswoop-product-data-health-check' ),
					'caption' => __( 'Fix list: the products with the lowest score first, with what to fix.', 'swiftswoop-product-data-health-check' ),
				),
			),
			array(
				'id'    => 'checks',
				'title' => __( 'What the checks look at', 'swiftswoop-product-data-health-check' ),
				'text'  => array(
					__( 'Images: a main picture, pictures whose file was deleted, small pictures, alt text, a gallery. Title and description: a description at all, a real length, a short description, placeholder text such as “Lorem ipsum”, titles in capitals or too long, titles and descriptions copied from another product.', 'swiftswoop-product-data-health-check' ),
					__( 'Price and stock: no price, a price of 0, a sale price that is not lower, a sale that ended, stock below zero, stock tracking without a number. Weight and size: weight and dimensions of everything that is shipped (virtual products are skipped). SKU and GTIN: missing, used twice, and GTINs with a wrong length or check digit (services and downloads are not asked for a GTIN).', 'swiftswoop-product-data-health-check' ),
					__( 'Variations: variable products without variations or with all variations switched off, variations set to “Any”, variations using a value the product no longer has, two variations with the same options, and variations without their own picture while others have one. Categories and brand: products only in “Uncategorized”, and products without a brand when your shop uses brands.', 'swiftswoop-product-data-health-check' ),
				),
			),
			array(
				'id'    => 'ai',
				'title' => __( 'Ready for AI shopping and llms.txt', 'swiftswoop-product-data-health-check' ),
				'text'  => array(
					__( 'More and more shoppers ask an AI assistant such as ChatGPT, Gemini, Perplexity or Copilot what to buy. These assistants read your product pages, your product feed and files such as llms.txt, a plain list of your most important pages and products for AI tools. They can only recommend what they understand.', 'swiftswoop-product-data-health-check' ),
					__( 'A product counts as ready when it has a picture that exists, a description of at least the minimum length without placeholder text, a price, a real category and, for variable products, working variations. The Overview shows how many of your products are ready; the Fix list filters the others.', 'swiftswoop-product-data-health-check' ),
					__( 'Other plugins can ask for this: an llms.txt generator, for example, can leave out products that are not ready (functions sws_pdh_product_health() and sws_pdh_ai_ready_ids()).', 'swiftswoop-product-data-health-check' ),
				),
			),
			array(
				'id'    => 'tune',
				'title' => __( 'Fit the checks to your shop', 'swiftswoop-product-data-health-check' ),
				'text'  => array(
					__( 'Not every check fits every shop. Products you make yourself have no GTIN; a shop of digital downloads needs no weights (virtual products are skipped anyway); some shops never use the short description. Switch such checks off in Settings, and set the limits for description length, image size and title length.', 'swiftswoop-product-data-health-check' ),
					__( 'If a check is right in general but not for one product, click “Ignore” next to it in the Fix list or the product box. The product no longer loses points for it, and you find it again under “With ignored checks”.', 'swiftswoop-product-data-health-check' ),
				),
			),
			array(
				'id'    => 'privacy',
				'title' => __( 'What the plugin changes and stores', 'swiftswoop-product-data-health-check' ),
				'text'  => array(
					__( 'The free plugin does not change your product data. It keeps its results in two tables of its own (one row per product, one row per finding) and remembers the checks you ignored in a hidden field of the product (_sws_pdh_ignored). Nothing is sent anywhere.', 'swiftswoop-product-data-health-check' ),
				),
			),
		);

		/**
		 * Filters the sections of the Help & FAQ tab. The Pro add-on adds its own.
		 *
		 * @param array $sections Sections.
		 */
		return (array) apply_filters( 'sws_pdh_help_sections', $sections );
	}

	/**
	 * Questions and answers of the Help & FAQ tab.
	 *
	 * @return array<int, array{q: string, a: string, id?: string}>
	 */
	public static function faq() {
		$faq = array(
			array(
				'q' => __( 'Does the scan slow down my shop?', 'swiftswoop-product-data-health-check' ),
				'a' => __( 'No. It runs only in your admin, in small steps of a few seconds, and only while you have the page open. Customers never wait for it. Checking a product after saving it takes a fraction of a second.', 'swiftswoop-product-data-health-check' ),
			),
			array(
				'q' => __( 'I fixed a product, but it still shows the old finding.', 'swiftswoop-product-data-health-check' ),
				'a' => __( 'Saving a product checks it again. Changes made elsewhere, for example alt text in the media library, an import, or a bulk edit, are not always noticed: click “Check again” next to the product, or scan again.', 'swiftswoop-product-data-health-check' ),
			),
			array(
				'q' => __( 'Where do I enter a GTIN?', 'swiftswoop-product-data-health-check' ),
				'a' => __( 'On the product screen under Product data › Inventory, field “GTIN, UPC, EAN or ISBN” (WooCommerce 9.2 and newer). For variations, open the variation: each size or colour usually has its own number. If you keep GTINs in another plugin’s field, enter its name in Settings.', 'swiftswoop-product-data-health-check' ),
			),
			array(
				'q' => __( 'My products have no GTIN. Do I need one?', 'swiftswoop-product-data-health-check' ),
				'a' => __( 'Only for products made by a brand that gave them one, which you find as the barcode number on the packaging. Handmade goods, your own products and many food items have none. Then switch the GTIN check off in Settings.', 'swiftswoop-product-data-health-check' ),
			),
			array(
				'q' => __( 'Why does a variation have no weight when I entered the weight on the product?', 'swiftswoop-product-data-health-check' ),
				'a' => __( 'It does not: variations without their own weight use the product’s weight, and the check knows that. If a variation is listed without weight, neither the variation nor the product has one.', 'swiftswoop-product-data-health-check' ),
			),
			array(
				'q' => __( 'Which products are checked?', 'swiftswoop-product-data-health-check' ),
				'a' => __( 'All published products of every type, with their variations. Private products and drafts can be included in Settings. Grouped products are checked for pictures, texts and categories; their price, weight and codes come from the products in the group.', 'swiftswoop-product-data-health-check' ),
			),
			array(
				'q' => __( 'Does it change my products?', 'swiftswoop-product-data-health-check' ),
				'a' => __( 'No. The free plugin does not change your product data. It only remembers the checks you ignored, in a hidden field of the product. Product Data Health Check Pro adds bulk fixes (alt text, short descriptions, weights, SKUs, GTIN import) that change products only after you saw a preview and clicked to apply them, and each change can be undone.', 'swiftswoop-product-data-health-check' ),
			),
			array(
				'q' => __( 'Who can use it?', 'swiftswoop-product-data-health-check' ),
				'a' => __( 'Everyone who may manage WooCommerce (shop managers and administrators).', 'swiftswoop-product-data-health-check' ),
			),
		);

		/**
		 * Filters the questions of the Help & FAQ tab. The Pro add-on adds its own.
		 *
		 * @param array $faq Questions with answers.
		 */
		return (array) apply_filters( 'sws_pdh_help_faq', $faq );
	}

	/**
	 * Renders the Help & FAQ tab.
	 *
	 * @return void
	 */
	public static function render() {
		$sections = self::sections();

		echo '<div class="sws-pdh-help">';
		echo '<nav class="sws-pdh-help-toc" aria-label="' . esc_attr__( 'Topics', 'swiftswoop-product-data-health-check' ) . '"><strong>' . esc_html__( 'Topics:', 'swiftswoop-product-data-health-check' ) . '</strong> ';
		foreach ( $sections as $section ) {
			echo '<a href="#sws-pdh-help-' . esc_attr( $section['id'] ) . '">' . esc_html( $section['title'] ) . '</a> ';
		}
		echo '<a href="#sws-pdh-help-all-checks">' . esc_html__( 'All checks', 'swiftswoop-product-data-health-check' ) . '</a> ';
		echo '<a href="#sws-pdh-help-faq">' . esc_html__( 'Questions and answers', 'swiftswoop-product-data-health-check' ) . '</a>';
		echo '</nav>';

		if ( self::is_hidden() ) {
			printf(
				'<p><a class="button" href="%1$s">%2$s</a></p>',
				esc_url( self::toggle_url( false ) ),
				esc_html__( 'Show the “How to use” box again', 'swiftswoop-product-data-health-check' )
			);
		}

		foreach ( $sections as $section ) {
			echo '<section class="sws-pdh-help-section" id="sws-pdh-help-' . esc_attr( $section['id'] ) . '">';
			echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
			echo '<div class="sws-pdh-help-body"><div class="sws-pdh-help-text">';
			foreach ( isset( $section['text'] ) ? (array) $section['text'] : array() as $paragraph ) {
				echo '<p>' . esc_html( $paragraph ) . '</p>';
			}
			if ( ! empty( $section['steps'] ) ) {
				echo '<ol>';
				foreach ( (array) $section['steps'] as $step ) {
					echo '<li>' . esc_html( $step ) . '</li>';
				}
				echo '</ol>';
			}
			if ( ! empty( $section['example'] ) ) {
				echo '<div class="sws-pdh-help-example"><strong>' . esc_html( $section['example']['title'] ) . '</strong><ul>';
				foreach ( (array) $section['example']['lines'] as $line ) {
					echo '<li>' . esc_html( $line ) . '</li>';
				}
				echo '</ul></div>';
			}
			if ( ! empty( $section['code'] ) ) {
				echo '<pre class="sws-pdh-help-code">' . esc_html( $section['code'] ) . '</pre>';
			}
			echo '</div>';
			if ( ! empty( $section['image'] ) && self::image_exists( $section['image']['src'] ) ) {
				printf(
					'<figure class="sws-pdh-help-shot"><a href="%1$s" target="_blank" rel="noopener"><img src="%1$s" alt="%2$s" loading="lazy"></a><figcaption>%3$s</figcaption></figure>',
					esc_url( $section['image']['src'] ),
					esc_attr( $section['image']['alt'] ),
					esc_html( $section['image']['caption'] )
				);
			}
			echo '</div></section>';
		}

		self::render_checks();

		echo '<section class="sws-pdh-help-section" id="sws-pdh-help-faq"><h2>' . esc_html__( 'Questions and answers', 'swiftswoop-product-data-health-check' ) . '</h2>';
		foreach ( self::faq() as $item ) {
			echo '<details class="sws-pdh-faq"><summary>' . esc_html( $item['q'] ) . '</summary><p>' . esc_html( $item['a'] ) . '</p></details>';
		}
		echo '</section>';
		echo '</div>';
	}
	/**
	 * Table of all checks with their level and how to fix them.
	 *
	 * @return void
	 */
	private static function render_checks() {
		$levels = \SwiftSwoop\ProductDataHealthCheck\Checks::levels();
		$groups = \SwiftSwoop\ProductDataHealthCheck\Checks::groups();
		echo '<section class="sws-pdh-help-section" id="sws-pdh-help-all-checks"><h2>' . esc_html__( 'All checks', 'swiftswoop-product-data-health-check' ) . '</h2>';
		echo '<table class="widefat striped sws-pdh-checks-table"><thead><tr><th scope="col">' . esc_html__( 'Check', 'swiftswoop-product-data-health-check' ) . '</th><th scope="col">' . esc_html__( 'Level', 'swiftswoop-product-data-health-check' ) . '</th><th scope="col">' . esc_html__( 'How to fix it', 'swiftswoop-product-data-health-check' ) . '</th></tr></thead><tbody>';
		$group = '';
		foreach ( \SwiftSwoop\ProductDataHealthCheck\Checks::all() as $check ) {
			if ( $check['group'] !== $group ) {
				$group = $check['group'];
				echo '<tr class="sws-pdh-group-row"><th colspan="3" scope="colgroup">' . esc_html( isset( $groups[ $group ] ) ? $groups[ $group ] : $group ) . '</th></tr>';
			}
			echo '<tr><td><strong>' . esc_html( $check['label'] ) . '</strong>' . ( ! empty( $check['ai'] ) ? ' <span class="sws-pdh-ai-tag">' . esc_html__( 'AI', 'swiftswoop-product-data-health-check' ) . '</span>' : '' ) . '</td><td><span class="sws-pdh-level is-' . esc_attr( $check['level'] ) . '">' . esc_html( isset( $levels[ $check['level'] ] ) ? $levels[ $check['level'] ] : $check['level'] ) . '</span></td><td>' . esc_html( $check['help'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="sws-pdh-muted">' . esc_html__( 'Checks marked AI count for “Ready for AI shopping”.', 'swiftswoop-product-data-health-check' ) . '</p>';
		echo '</section>';
	}
}

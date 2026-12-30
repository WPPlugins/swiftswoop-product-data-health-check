<?php
/**
 * Scans the catalogue in small batches, and single products when they are saved.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * A full scan runs in steps (one browser request each, or one cron run for Pro), so large shops never hit a
 * time limit. Saving a product checks it again right away.
 */
final class Scanner {

	/** Option with the state of a running scan. */
	const STATE = 'sws_pdh_scan';

	/** Option with the summary of the last finished scan. */
	const LAST = 'sws_pdh_last_scan';

	/** Products read, compared and checked together within a step. */
	const BATCH = 100;

	/** Rows read at once when looking for products that use the same SKU or GTIN. */
	const MAX_ROWS = 5000;

	/** Products looked at for one value that very many products share, such as the GTIN "N/A". */
	const MAX_SAME = 200;

	/** Checks that compare a product with the whole catalogue, done after all products were read. */
	const COMPARED_LAST = array(
		'title_key' => 'duplicate_title',
		'desc_hash' => 'duplicate_description',
	);

	/**
	 * Products saved in this request, checked again on shutdown.
	 *
	 * @var array<int, bool>
	 */
	private static $queue = array();

	/**
	 * Registers the hooks that check products again after a change.
	 *
	 * @return void
	 */
	public static function register() {
		/**
		 * Filters whether a product is checked again right after it is saved. Turn it off during large imports.
		 *
		 * @param bool $on True by default.
		 */
		if ( ! apply_filters( 'sws_pdh_scan_on_save', true ) ) {
			return;
		}
		add_action( 'woocommerce_new_product', array( self::class, 'queue' ) );
		add_action( 'woocommerce_update_product', array( self::class, 'queue' ) );
		add_action( 'woocommerce_new_product_variation', array( self::class, 'queue_variation' ) );
		add_action( 'woocommerce_update_product_variation', array( self::class, 'queue_variation' ) );
		add_action( 'woocommerce_delete_product_variation', array( self::class, 'queue_variation' ) );
		add_action( 'trashed_post', array( self::class, 'queue_post' ) );
		add_action( 'untrashed_post', array( self::class, 'queue_post' ) );
		add_action( 'deleted_post', array( self::class, 'forget_post' ) );
		add_action( 'transition_post_status', array( self::class, 'status_changed' ), 10, 3 );
		add_action( 'added_post_meta', array( self::class, 'image_meta_changed' ), 10, 4 );
		add_action( 'updated_post_meta', array( self::class, 'image_meta_changed' ), 10, 4 );
		add_action( 'delete_attachment', array( self::class, 'attachment_deleted' ) );
		add_action( 'shutdown', array( self::class, 'process_queue' ) );
	}

	/**
	 * Queues a product.
	 *
	 * @param int $product_id Product id.
	 * @return void
	 */
	public static function queue( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id > 0 ) {
			self::$queue[ $product_id ] = true;
		}
	}

	/**
	 * Takes the queued products out of the queue, for code that checks them itself (Pro's bulk fixes).
	 *
	 * @return int[] Product ids.
	 */
	public static function take_queue() {
		$ids         = array_map( 'intval', array_keys( self::$queue ) );
		self::$queue = array();
		return $ids;
	}

	/**
	 * Queues the product of a variation.
	 *
	 * @param int $variation_id Variation id.
	 * @return void
	 */
	public static function queue_variation( $variation_id ) {
		$parent = (int) wp_get_post_parent_id( (int) $variation_id );
		if ( $parent ) {
			self::queue( $parent );
		}
	}

	/**
	 * Queues a product or the product of a variation after it was moved to or out of the trash.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function queue_post( $post_id ) {
		$type = get_post_type( (int) $post_id );
		if ( 'product' === $type ) {
			self::queue( $post_id );
		} elseif ( 'product_variation' === $type ) {
			self::queue_variation( $post_id );
		}
	}

	/**
	 * A product's status changed (published, drafted, made private): check it again or remove it.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public static function status_changed( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof \WP_Post && in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			self::queue_post( $post->ID );
		}
	}

	/**
	 * Removes a deleted product's results.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function forget_post( $post_id ) {
		if ( Store::product( (int) $post_id ) ) {
			Store::delete_product( (int) $post_id );
		}
		unset( self::$queue[ (int) $post_id ] );
	}

	/**
	 * Alt text of an image changed in the media library: check the products that show it.
	 *
	 * @param int    $meta_id    Meta id.
	 * @param int    $object_id  Attachment id.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Value.
	 * @return void
	 */
	public static function image_meta_changed( $meta_id, $object_id, $meta_key, $meta_value ) {
		unset( $meta_id, $meta_value );
		if ( '_wp_attachment_image_alt' === $meta_key ) {
			foreach ( self::products_with_image( (int) $object_id ) as $product_id ) {
				self::queue( $product_id );
			}
		}
	}

	/**
	 * An image was deleted: check the products that showed it.
	 *
	 * @param int $attachment_id Attachment id.
	 * @return void
	 */
	public static function attachment_deleted( $attachment_id ) {
		foreach ( self::products_with_image( (int) $attachment_id ) as $product_id ) {
			self::queue( $product_id );
		}
	}

	/**
	 * Products (at most 50) whose main image, gallery or variation image is an attachment.
	 *
	 * @param int $attachment_id Attachment id.
	 * @return int[]
	 */
	private static function products_with_image( $attachment_id ) {
		global $wpdb;
		if ( $attachment_id <= 0 ) {
			return array();
		}
		$like = '%' . $wpdb->esc_like( (string) $attachment_id ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Rare event, limited.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_type, p.post_parent, pm.meta_key, pm.meta_value FROM %i pm JOIN %i p ON p.ID = pm.post_id WHERE ( ( pm.meta_key = '_thumbnail_id' AND pm.meta_value = %s ) OR ( pm.meta_key = '_product_image_gallery' AND pm.meta_value LIKE %s ) ) AND p.post_type IN ('product','product_variation') LIMIT 200", $wpdb->postmeta, $wpdb->posts, (string) $attachment_id, $like ), ARRAY_A );
		$ids  = array();
		foreach ( $rows as $row ) {
			if ( '_product_image_gallery' === $row['meta_key'] && ! in_array( (string) $attachment_id, array_map( 'trim', explode( ',', (string) $row['meta_value'] ) ), true ) ) {
				continue;
			}
			$ids[] = 'product_variation' === $row['post_type'] ? (int) $row['post_parent'] : (int) $row['ID'];
		}
		return array_slice( array_values( array_unique( array_filter( $ids ) ) ), 0, 50 );
	}

	/**
	 * Checks the queued products at the end of the request.
	 *
	 * @return void
	 */
	public static function process_queue() {
		if ( ! self::$queue || Store::DB_VERSION !== get_option( 'sws_pdh_db_version' ) ) {
			return;
		}
		$queue       = array_keys( self::$queue );
		self::$queue = array();
		foreach ( array_slice( $queue, 0, 100 ) as $product_id ) {
			self::rescan( $product_id );
		}
	}

	/**
	 * The parts of the check context that do not depend on the product.
	 *
	 * @return array
	 */
	public static function base_context() {
		$brands_used = false;
		if ( taxonomy_exists( 'product_brand' ) ) {
			$brands_used = (int) wp_count_terms(
				array(
					'taxonomy'   => 'product_brand',
					'hide_empty' => false,
				)
			) > 0;
		}
		$ctx = array(
			'on'          => Settings::enabled_checks(),
			'min_words'   => (int) Settings::get( 'min_words' ),
			'min_image'   => (int) Settings::get( 'min_image' ),
			'max_title'   => (int) Settings::get( 'max_title' ),
			'now'         => time(),
			'default_cat' => (int) get_option( 'default_product_cat', 0 ),
			'brands_used' => $brands_used,
		);

		/**
		 * Filters the context the checks run with.
		 *
		 * @param array $ctx Context.
		 */
		return (array) apply_filters( 'sws_pdh_context', $ctx );
	}

	/**
	 * Meta keys that hold GTINs: WooCommerce's own field and those of other plugins.
	 *
	 * @return string[]
	 */
	private static function gtin_keys() {
		return array_values( array_unique( array_merge( array( '_global_unique_id' ), Snapshot::gtin_meta_keys() ) ) );
	}

	/**
	 * Who uses the SKUs and GTINs of some products. Only the values of these products are looked up, so the
	 * memory needed depends on the batch, not on the size of the catalogue.
	 *
	 * @param array[]  $snapshots Snapshots.
	 * @param string[] $on        Enabled checks.
	 * @return array{skus: array, gtins: array} Value => ids of the products and variations that use it.
	 */
	private static function codes_index( array $snapshots, array $on ) {
		$skus  = array();
		$gtins = array();
		foreach ( $snapshots as $p ) {
			foreach ( array_merge( array( $p ), array_filter( (array) $p['variations'], 'is_array' ) ) as $item ) {
				$sku = trim( (string) ( $item['sku'] ?? '' ) );
				if ( '' !== $sku ) {
					$skus[ $sku ] = $sku;
				}
				$key = Gtin::key( $item['gtin'] ?? '' );
				if ( '' !== $key ) {
					// The same number may be stored with or without leading zeros.
					$forms = array( $key );
					if ( ctype_digit( $key ) && 14 === strlen( $key ) ) {
						foreach ( array( 1, 2 ) as $zeros ) {
							if ( str_repeat( '0', $zeros ) === substr( $key, 0, $zeros ) ) {
								$forms[] = substr( $key, $zeros );
							}
						}
					}
					foreach ( $forms as $form ) {
						$gtins[ $form ] = $form;
					}
				}
			}
		}
		return array(
			'skus'  => in_array( 'duplicate_sku', $on, true ) ? self::users_of( array( '_sku' ), array_values( $skus ), false ) : array(),
			'gtins' => in_array( 'duplicate_gtin', $on, true ) ? self::users_of( self::gtin_keys(), array_values( $gtins ), true ) : array(),
		);
	}

	/**
	 * Products and variations that store one of some values in a custom field.
	 *
	 * @param string[] $meta_keys Custom fields.
	 * @param string[] $values    Values.
	 * @param bool     $is_gtin   Compare without spaces, dashes and dots, and return Gtin::key() as keys.
	 * @return array<string, int[]> Value => post ids.
	 */
	private static function users_of( array $meta_keys, array $values, $is_gtin ) {
		$out = array();
		foreach ( array_chunk( $values, 500 ) as $chunk ) {
			$rows = self::code_rows( $meta_keys, $chunk, $is_gtin, self::MAX_ROWS );
			if ( count( $rows ) >= self::MAX_ROWS ) {
				// Some values are used very often: read those one by one, and only the first products.
				$rows  = array();
				$group = array();
				$sum   = 0;
				foreach ( self::code_counts( $meta_keys, $chunk, $is_gtin ) as $value => $count ) {
					if ( $count > self::MAX_SAME ) {
						$rows = array_merge( $rows, self::code_rows( $meta_keys, array( (string) $value ), $is_gtin, self::MAX_SAME ) );
						continue;
					}
					if ( $sum + $count > self::MAX_ROWS ) {
						$rows  = array_merge( $rows, self::code_rows( $meta_keys, $group, $is_gtin, self::MAX_ROWS ) );
						$group = array();
						$sum   = 0;
					}
					$group[] = (string) $value;
					$sum    += $count;
				}
				if ( $group ) {
					$rows = array_merge( $rows, self::code_rows( $meta_keys, $group, $is_gtin, self::MAX_ROWS ) );
				}
			}
			foreach ( $rows as $row ) {
				// The database compares without regard to case; SKUs that differ in case are not the same.
				$key = $is_gtin ? Gtin::key( $row[1] ) : trim( (string) $row[1] );
				if ( '' !== $key ) {
					$out[ $key ][ (int) $row[0] ] = (int) $row[0];
				}
			}
		}
		return array_map( 'array_values', $out );
	}

	/**
	 * The shared part of the two queries below: tables, joins and conditions.
	 *
	 * @param string[] $meta_keys Custom fields.
	 * @param string[] $values    Values.
	 * @param bool     $is_gtin   Compare without spaces, dashes and dots.
	 * @return array{0: string, 1: array, 2: string, 3: array} Compared expression, its values, FROM and WHERE, their values.
	 */
	private static function code_sql( array $meta_keys, array $values, $is_gtin ) {
		global $wpdb;
		$expr = 'pm.meta_value';
		$args = array();
		if ( $is_gtin ) {
			// Same as Gtin::clean().
			$expr = 'UPPER(pm.meta_value)';
			foreach ( array( ' ', '-', '.', "\t", "\n", "\r", "\xC2\xA0", "\xE2\x80\x89", "\xE2\x80\xAF" ) as $char ) {
				$expr   = "REPLACE($expr, %s, '')";
				$args[] = $char;
			}
		}
		$in_keys   = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
		$in_values = implode( ',', array_fill( 0, count( $values ), '%s' ) );
		return array(
			$expr,
			$args,
			"FROM %i pm JOIN %i p ON p.ID = pm.post_id WHERE pm.meta_key IN ($in_keys) AND pm.meta_value <> '' AND $expr IN ($in_values) AND p.post_type IN ('product','product_variation') AND p.post_status NOT IN ('trash','auto-draft')",
			array_merge( array( $wpdb->postmeta, $wpdb->posts ), $meta_keys, $args, $values ),
		);
	}

	/**
	 * Products and variations that store one of some values.
	 *
	 * @param string[] $meta_keys Custom fields.
	 * @param string[] $values    Values.
	 * @param bool     $is_gtin   Compare without spaces, dashes and dots.
	 * @param int      $limit     Most rows to read.
	 * @return array[] Post id and stored value.
	 */
	private static function code_rows( array $meta_keys, array $values, $is_gtin, $limit ) {
		global $wpdb;
		if ( ! $meta_keys || ! $values ) {
			return array();
		}
		list( , , $from, $args ) = self::code_sql( $meta_keys, $values, $is_gtin );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $from is built in code_sql() from fixed SQL and placeholders only.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT pm.post_id, pm.meta_value $from ORDER BY pm.post_id LIMIT %d", array_merge( $args, array( (int) $limit ) ) ), ARRAY_N );
	}

	/**
	 * How often some values are stored.
	 *
	 * @param string[] $meta_keys Custom fields.
	 * @param string[] $values    Values.
	 * @param bool     $is_gtin   Compare without spaces, dashes and dots.
	 * @return array<string, int> Value => rows.
	 */
	private static function code_counts( array $meta_keys, array $values, $is_gtin ) {
		global $wpdb;
		list( $expr, $expr_args, $from, $args ) = self::code_sql( $meta_keys, $values, $is_gtin );
		$out                                    = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $expr and $from are built in code_sql() from fixed SQL and placeholders only.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT $expr AS code, COUNT(*) AS n $from GROUP BY code", array_merge( $expr_args, $args ) ), ARRAY_N ) as $row ) {
			$out[ (string) $row[0] ] = (int) $row[1];
		}
		return $out;
	}

	/**
	 * Index for one product: who else uses its SKUs, GTINs, title and description.
	 *
	 * @param array $p Snapshot.
	 * @return array{skus: array, gtins: array, titles: array, descs: array}
	 */
	private static function index_for( array $p ) {
		$codes     = self::codes_index( array( $p ), Settings::enabled_checks() );
		$title_key = Text::title_key( (string) $p['title'] );
		$desc_hash = Text::fingerprint( Text::plain( (string) $p['description'] ) );
		return array(
			'skus'   => $codes['skus'],
			'gtins'  => $codes['gtins'],
			'titles' => '' !== $title_key ? array( $title_key => array_merge( Store::products_with( 'title_key', $title_key ), array( (int) $p['id'] ) ) ) : array(),
			'descs'  => '' !== $desc_hash ? array( $desc_hash => array_merge( Store::products_with( 'desc_hash', $desc_hash ), array( (int) $p['id'] ) ) ) : array(),
		);
	}

	/**
	 * Checks one product and saves the result.
	 *
	 * @param array $p     Snapshot.
	 * @param array $ctx   Context.
	 * @param int   $run   Run id.
	 * @param array $later Ids of checks done later in this scan, whose stored findings stay until then.
	 * @return array{score: array, findings: array[]}
	 */
	private static function check( array $p, array $ctx, $run, array $later = array() ) {
		$findings = Inspector::inspect( $p, $ctx );
		$score    = Store::save(
			array(
				'product_id' => (int) $p['id'],
				'title'      => (string) $p['title'],
				'sku'        => (string) ( $p['sku'] ?? '' ),
				'type'       => (string) $p['type'],
				'status'     => (string) ( $p['status'] ?? '' ),
				'variations' => count( (array) $p['variations'] ),
				'title_key'  => Text::title_key( (string) $p['title'] ),
				'desc_hash'  => Text::fingerprint( Text::plain( (string) $p['description'] ) ),
				'run'        => (int) $run,
			),
			$findings,
			$later
		);
		return array(
			'score'    => $score,
			'findings' => $findings,
		);
	}

	/**
	 * Checks one product again, for example after it was saved. Products named in its "used twice" findings,
	 * before and after, are checked again too, so both sides stay right.
	 *
	 * @param int  $product_id    Product or variation id.
	 * @param bool $with_partners Also check the products that share a value.
	 * @return array|null Score, or null when the product is not checked (deleted, draft, not a product).
	 */
	public static function rescan( $product_id, $with_partners = true ) {
		$product_id = (int) $product_id;
		if ( 'product_variation' === get_post_type( $product_id ) ) {
			$product_id = (int) wp_get_post_parent_id( $product_id );
		}
		$partners = $with_partners ? self::partners( $product_id ) : array();
		$product  = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product || $product->is_type( 'variation' ) || ! in_array( $product->get_status(), Settings::statuses(), true ) ) {
			if ( Store::product( $product_id ) ) {
				Store::delete_product( $product_id );
			}
			self::rescan_partners( $partners, $product_id );
			return null;
		}
		Snapshot::flush();
		$p      = Snapshot::of( $product );
		$ctx    = array_merge( self::base_context(), self::index_for( $p ) );
		$last   = get_option( self::LAST );
		$run    = is_array( $last ) && isset( $last['run'] ) ? (int) $last['run'] : 0;
		$result = self::check( $p, $ctx, $run );
		if ( $with_partners ) {
			self::rescan_partners( array_merge( $partners, self::partners( $product_id ) ), $product_id );
		}
		return $result['score'];
	}

	/**
	 * Checks partner products again.
	 *
	 * @param int[] $partners   Product or variation ids.
	 * @param int   $product_id The product itself.
	 * @return void
	 */
	private static function rescan_partners( array $partners, $product_id ) {
		$done = array( (int) $product_id => true );
		foreach ( array_slice( array_unique( array_map( 'intval', $partners ) ), 0, 20 ) as $id ) {
			$parent = 'product_variation' === get_post_type( $id ) ? (int) wp_get_post_parent_id( $id ) : $id;
			if ( $parent && ! isset( $done[ $parent ] ) ) {
				$done[ $parent ] = true;
				self::rescan( $parent, false );
			}
		}
	}

	/**
	 * Products named in a product's stored "used twice" findings.
	 *
	 * @param int $product_id Product id.
	 * @return int[]
	 */
	private static function partners( $product_id ) {
		$ids      = array();
		$findings = Store::findings( array( (int) $product_id ) );
		foreach ( (array) ( $findings[ (int) $product_id ] ?? array() ) as $finding ) {
			if ( 0 === strpos( $finding['check'], 'duplicate_' ) && ! empty( $finding['data']['others'] ) ) {
				$ids = array_merge( $ids, array_map( 'intval', (array) $finding['data']['others'] ) );
			}
		}
		return $ids;
	}

	/**
	 * Ids of products to scan after an id, in id order.
	 *
	 * @param int $after Last id done.
	 * @param int $limit Number.
	 * @return int[]
	 */
	private static function next_ids( $after, $limit ) {
		global $wpdb;
		$statuses = Settings::statuses();
		$in       = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type = 'product' AND post_status IN ($in) AND ID > %d ORDER BY ID ASC LIMIT %d", array_merge( array( $wpdb->posts ), $statuses, array( (int) $after, (int) $limit ) ) ) ) );
	}

	/**
	 * Number of products a full scan checks.
	 *
	 * @return int
	 */
	public static function total() {
		global $wpdb;
		$statuses = Settings::statuses();
		$in       = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = 'product' AND post_status IN ($in)", array_merge( array( $wpdb->posts ), $statuses ) ) );
	}

	/**
	 * State of the running scan, or null.
	 *
	 * @return array|null
	 */
	public static function state() {
		$state = get_option( self::STATE );
		return is_array( $state ) && isset( $state['run'] ) ? $state : null;
	}

	/**
	 * Summary of the last finished scan, or null.
	 *
	 * @return array|null
	 */
	public static function last() {
		$last = get_option( self::LAST );
		return is_array( $last ) && ! empty( $last['finished'] ) ? $last : null;
	}

	/**
	 * Starts a full scan. A scan that is already running continues unless $restart is true.
	 *
	 * @param bool   $restart Start again from the first product.
	 * @param string $source  Who started it: admin or schedule.
	 * @return array State.
	 */
	public static function start( $restart = false, $source = 'admin' ) {
		$state = self::state();
		if ( $state && ! $restart ) {
			return $state;
		}
		Store::maybe_upgrade();
		$state = array(
			'run'     => (int) ( microtime( true ) * 1000 ),
			'started' => current_time( 'mysql', true ),
			'source'  => sanitize_key( $source ),
			'last_id' => 0,
			'done'    => 0,
			'total'   => self::total(),
			'phase'   => 'products',
			'updated' => time(),
		);
		update_option( self::STATE, $state, false );
		return $state;
	}

	/**
	 * Checks the next products of the running scan for up to a number of seconds.
	 *
	 * @param float $seconds Time to work.
	 * @return array{done: int, total: int, finished: bool, summary?: array}
	 */
	public static function step( $seconds = 8.0 ) {
		$state = self::state();
		if ( ! $state ) {
			return array(
				'done'     => 0,
				'total'    => 0,
				'finished' => true,
			);
		}
		$started = microtime( true );
		$ctx     = self::base_context();
		$later   = array_intersect( self::COMPARED_LAST, $ctx['on'] );
		do {
			if ( 'duplicates' !== ( $state['phase'] ?? '' ) ) {
				$ids = self::next_ids( (int) $state['last_id'], self::BATCH );
				if ( $ids ) {
					self::check_batch( $ids, $ctx, (int) $state['run'], $later );
					$state['last_id'] = end( $ids );
					$state['done']   += count( $ids );
					continue;
				}
				$state['phase']   = 'duplicates';
				$state['last_id'] = 0;
			}
			$last_id = $later ? Store::compare( (int) $state['run'], (int) $state['last_id'], self::BATCH, $later ) : 0;
			if ( ! $last_id ) {
				$summary = self::finish( $state );
				return array(
					'done'     => (int) $state['done'],
					'total'    => (int) $state['total'],
					'finished' => true,
					'summary'  => $summary,
				);
			}
			$state['last_id'] = $last_id;
		} while ( microtime( true ) - $started < $seconds );

		$state['total']   = max( (int) $state['total'], (int) $state['done'] );
		$state['updated'] = time();
		update_option( self::STATE, $state, false );
		return array(
			'done'     => (int) $state['done'],
			'total'    => (int) $state['total'],
			'finished' => false,
		);
	}

	/**
	 * Checks some products of a full scan.
	 *
	 * @param int[]    $ids   Product ids.
	 * @param array    $ctx   Context.
	 * @param int      $run   Run id.
	 * @param string[] $later Checks done at the end of the scan.
	 * @return void
	 */
	private static function check_batch( array $ids, array $ctx, $run, array $later ) {
		$snapshots = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product && ! $product->is_type( 'variation' ) ) {
				$snapshots[] = Snapshot::of( $product );
			}
		}
		$ctx = array_merge( $ctx, self::codes_index( $snapshots, $ctx['on'] ) );
		foreach ( $snapshots as $p ) {
			self::check( $p, $ctx, $run, $later );
		}
		Snapshot::flush();
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * Finishes a scan: removes products that are gone and saves the summary.
	 *
	 * @param array $state State.
	 * @return array Summary.
	 */
	private static function finish( array $state ) {
		$run = (int) $state['run'];
		Store::delete_stale( $run );

		$previous = self::last();
		$totals   = Store::totals();
		$summary  = array_merge(
			$totals,
			array(
				'run'              => $run,
				'started'          => (string) $state['started'],
				'finished'         => current_time( 'mysql', true ),
				'source'           => (string) ( $state['source'] ?? 'admin' ),
				'previous_started' => $previous ? (string) $previous['started'] : '',
				'previous_score'   => $previous ? (int) $previous['score'] : null,
				'checks'           => Checks::signature(),
			)
		);
		update_option( self::LAST, $summary, false );
		delete_option( self::STATE );

		/**
		 * Fires after a full scan finished. Pro keeps the score history and sends the weekly report here.
		 *
		 * @param array $summary  Totals, run, started, finished, previous_started, previous_score.
		 * @param array $previous Summary of the scan before, or null.
		 */
		do_action( 'sws_pdh_scan_finished', $summary, $previous );
		return $summary;
	}

	/**
	 * Stops the running scan. Results saved so far stay.
	 *
	 * @return void
	 */
	public static function cancel() {
		delete_option( self::STATE );
	}

	/**
	 * Runs a whole scan within a time budget, for scheduled scans. Returns false when it needs another run.
	 *
	 * @param float $seconds Time budget.
	 * @return bool Whether the scan finished.
	 */
	public static function run( $seconds = 20.0 ) {
		if ( ! self::state() ) {
			self::start( false, 'schedule' );
		}
		$result = self::step( $seconds );
		return ! empty( $result['finished'] );
	}
}

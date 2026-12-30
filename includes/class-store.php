<?php
/**
 * Database tables of the scan results.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Two tables: one row per checked product with its score, and one row per finding. Products themselves are
 * never changed by the free plugin. Ignored checks are kept in the product's _sws_pdh_ignored meta, so they
 * survive a new scan.
 */
final class Store {

	const DB_VERSION = '1';

	/** Product meta with the check ids the shop owner chose to ignore for this product. */
	const IGNORED_META = '_sws_pdh_ignored';

	/**
	 * Table names.
	 *
	 * @param string $name products or findings.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'sws_pdh_' . $name;
	}

	/**
	 * Creates or updates the tables.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset  = $wpdb->get_charset_collate();
		$products = self::table( 'products' );
		$findings = self::table( 'findings' );
		dbDelta(
			"CREATE TABLE {$products} (
product_id bigint(20) unsigned NOT NULL DEFAULT 0,
title varchar(255) NOT NULL DEFAULT '',
sku varchar(100) NOT NULL DEFAULT '',
type varchar(40) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT '',
score tinyint(3) unsigned NOT NULL DEFAULT 100,
problems smallint(5) unsigned NOT NULL DEFAULT 0,
warnings smallint(5) unsigned NOT NULL DEFAULT 0,
tips smallint(5) unsigned NOT NULL DEFAULT 0,
ai_ready tinyint(1) unsigned NOT NULL DEFAULT 0,
variations smallint(5) unsigned NOT NULL DEFAULT 0,
title_key varchar(190) NOT NULL DEFAULT '',
desc_hash char(32) NOT NULL DEFAULT '',
run bigint(20) unsigned NOT NULL DEFAULT 0,
scanned_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
PRIMARY KEY  (product_id),
KEY score (score),
KEY title_key (title_key),
KEY desc_hash (desc_hash),
KEY run (run)
) {$charset};
CREATE TABLE {$findings} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
product_id bigint(20) unsigned NOT NULL DEFAULT 0,
variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
check_id varchar(64) NOT NULL DEFAULT '',
level varchar(10) NOT NULL DEFAULT '',
data text NULL,
ignored tinyint(1) unsigned NOT NULL DEFAULT 0,
first_seen datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
PRIMARY KEY  (id),
UNIQUE KEY finding (product_id,variation_id,check_id),
KEY check_id (check_id),
KEY first_seen (first_seen)
) {$charset};"
		);
		update_option( 'sws_pdh_db_version', self::DB_VERSION, false );
	}

	/**
	 * Installs the tables after an update that did not run the activation hook.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( 'sws_pdh_db_version' ) ) {
			self::install();
		}
	}

	/**
	 * Saves the result of one product: its row and its findings. Keeps the date each finding was first seen.
	 *
	 * @param array   $row      product_id, title, sku, type, status, variations, title_key, desc_hash, run.
	 * @param array[] $findings Findings from Inspector::inspect().
	 * @param array   $keep     Ids of checks whose stored findings stay (see compare()).
	 * @return array Score of Score::of().
	 */
	public static function save( array $row, array $findings, array $keep = array() ) {
		global $wpdb;
		$product_id = (int) $row['product_id'];
		$table      = self::table( 'findings' );
		$now        = current_time( 'mysql', true );

		$first = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT variation_id, check_id, first_seen FROM %i WHERE product_id = %d', $table, $product_id ), ARRAY_A ) as $old ) {
			$first[ (int) $old['variation_id'] . ':' . $old['check_id'] ] = (string) $old['first_seen'];
		}
		// An empty id matches no finding, so the list is never empty.
		$keep   = array_values( array_merge( array( '' ), $keep ) );
		$not_in = implode( ',', array_fill( 0, count( $keep ), '%s' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE product_id = %d AND check_id NOT IN ($not_in)", array_merge( array( $table, $product_id ), $keep ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $not_in holds placeholders only.

		$ignored = self::ignored( $product_id );
		$done    = array();
		foreach ( $findings as $finding ) {
			$key = (int) $finding['variation'] . ':' . (string) $finding['check'];
			if ( isset( $done[ $key ] ) ) {
				continue;
			}
			$done[ $key ] = true;
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$table,
				array(
					'product_id'   => $product_id,
					'variation_id' => (int) $finding['variation'],
					'check_id'     => substr( (string) $finding['check'], 0, 64 ),
					'level'        => Checks::level( (string) $finding['check'] ),
					'data'         => empty( $finding['data'] ) ? '' : (string) wp_json_encode( $finding['data'] ),
					'ignored'      => in_array( (string) $finding['check'], $ignored, true ) ? 1 : 0,
					'first_seen'   => isset( $first[ $key ] ) ? $first[ $key ] : $now,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%s' )
			);
		}

		$score = Score::of( $findings, $ignored );
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table( 'products' ),
			array(
				'product_id' => $product_id,
				'title'      => Text::shorten( (string) $row['title'], 250 ),
				'sku'        => Text::shorten( (string) $row['sku'], 100, '' ),
				'type'       => substr( (string) $row['type'], 0, 40 ),
				'status'     => substr( (string) $row['status'], 0, 20 ),
				'score'      => (int) $score['score'],
				'problems'   => (int) $score['problems'],
				'warnings'   => (int) $score['warnings'],
				'tips'       => (int) $score['tips'],
				'ai_ready'   => $score['ai_ready'] ? 1 : 0,
				'variations' => min( 65535, (int) $row['variations'] ),
				'title_key'  => (string) $row['title_key'],
				'desc_hash'  => (string) $row['desc_hash'],
				'run'        => (int) $row['run'],
				'scanned_at' => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%d', '%s' )
		);
		return $score;
	}

	/**
	 * Adds findings to a product that was already saved (the duplicate titles and descriptions found after a scan) and
	 * scores it again.
	 *
	 * @param int     $product_id Product id.
	 * @param array[] $findings   Findings.
	 * @return void
	 */
	public static function add_findings( $product_id, array $findings ) {
		global $wpdb;
		$ignored = self::ignored( $product_id );
		$now     = current_time( 'mysql', true );
		foreach ( $findings as $finding ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE product_id = %d AND variation_id = %d AND check_id = %s', self::table( 'findings' ), $product_id, (int) $finding['variation'], (string) $finding['check'] ) );
			$data   = empty( $finding['data'] ) ? '' : (string) wp_json_encode( $finding['data'] );
			if ( $exists ) {
				$wpdb->update( self::table( 'findings' ), array( 'data' => $data ), array( 'id' => (int) $exists ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				continue;
			}
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::table( 'findings' ),
				array(
					'product_id'   => (int) $product_id,
					'variation_id' => (int) $finding['variation'],
					'check_id'     => (string) $finding['check'],
					'level'        => Checks::level( (string) $finding['check'] ),
					'data'         => $data,
					'ignored'      => in_array( (string) $finding['check'], $ignored, true ) ? 1 : 0,
					'first_seen'   => $now,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%s' )
			);
		}
		self::rescore( array( (int) $product_id ) );
	}

	/**
	 * Calculates the scores again from the stored findings, for example after a check was ignored or switched off.
	 *
	 * @param int[] $product_ids Products.
	 * @return void
	 */
	public static function rescore( array $product_ids ) {
		global $wpdb;
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		foreach ( array_chunk( $product_ids, 200 ) as $chunk ) {
			$in   = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT product_id, variation_id, check_id, ignored FROM %i WHERE product_id IN ($in)", array_merge( array( self::table( 'findings' ) ), $chunk ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
			$by   = array_fill_keys( $chunk, array() );
			foreach ( $rows as $r ) {
				if ( ! (int) $r['ignored'] ) {
					$by[ (int) $r['product_id'] ][] = array(
						'check'     => (string) $r['check_id'],
						'variation' => (int) $r['variation_id'],
					);
				}
			}
			// Most products share a few results, so save each result once for all of its products.
			$same = array();
			foreach ( $by as $product_id => $findings ) {
				$score  = Score::of( $findings );
				$values = array( (int) $score['score'], (int) $score['problems'], (int) $score['warnings'], (int) $score['tips'], $score['ai_ready'] ? 1 : 0 );

				$same[ implode( ',', $values ) ][] = (int) $product_id;
			}
			foreach ( $same as $values => $ids ) {
				$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET score = %d, problems = %d, warnings = %d, tips = %d, ai_ready = %d WHERE product_id IN ($in)", array_merge( array( self::table( 'products' ) ), array_map( 'intval', explode( ',', $values ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
			}
		}
	}

	/**
	 * Removes the findings of checks that were switched off, and scores the products again.
	 *
	 * @param string[] $check_ids Checks.
	 * @return int Products changed.
	 */
	public static function drop_checks( array $check_ids ) {
		global $wpdb;
		$check_ids = array_values( array_filter( array_map( 'strval', $check_ids ) ) );
		if ( ! $check_ids ) {
			return 0;
		}
		$in       = implode( ',', array_fill( 0, count( $check_ids ), '%s' ) );
		$products = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT product_id FROM %i WHERE check_id IN ($in)", array_merge( array( self::table( 'findings' ) ), $check_ids ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE check_id IN ($in)", array_merge( array( self::table( 'findings' ) ), $check_ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
		self::rescore( $products );
		return count( $products );
	}

	/**
	 * Removes a product's results.
	 *
	 * @param int $product_id Product id.
	 * @return void
	 */
	public static function delete_product( $product_id ) {
		global $wpdb;
		$wpdb->delete( self::table( 'findings' ), array( 'product_id' => (int) $product_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::table( 'products' ), array( 'product_id' => (int) $product_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Removes products that a full scan did not see again (deleted, unpublished or no longer a product).
	 *
	 * @param int $run Run id of the scan.
	 * @return int Products removed.
	 */
	public static function delete_stale( $run ) {
		global $wpdb;
		$stale = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE run <> %d', self::table( 'products' ), (int) $run ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// Findings without a product row (of the products just removed, or left over from an interrupted scan).
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE product_id NOT IN (SELECT product_id FROM %i)', self::table( 'findings' ), self::table( 'products' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $stale;
	}

	/**
	 * Check ids ignored for a product.
	 *
	 * @param int $product_id Product id.
	 * @return string[]
	 */
	public static function ignored( $product_id ) {
		$ignored = get_post_meta( (int) $product_id, self::IGNORED_META, true );
		return is_array( $ignored ) ? array_values( array_filter( array_map( 'strval', $ignored ) ) ) : array();
	}

	/**
	 * Ignores a check for a product, or takes it back.
	 *
	 * @param int    $product_id Product id.
	 * @param string $check_id   Check.
	 * @param bool   $ignore     True to ignore, false to check again.
	 * @return void
	 */
	public static function set_ignored( $product_id, $check_id, $ignore ) {
		global $wpdb;
		$ignored = self::ignored( $product_id );
		if ( $ignore ) {
			$ignored[] = (string) $check_id;
		} else {
			$ignored = array_diff( $ignored, array( (string) $check_id ) );
		}
		$ignored = array_values( array_unique( $ignored ) );
		if ( $ignored ) {
			update_post_meta( (int) $product_id, self::IGNORED_META, $ignored );
		} else {
			delete_post_meta( (int) $product_id, self::IGNORED_META );
		}
		$wpdb->update( self::table( 'findings' ), array( 'ignored' => $ignore ? 1 : 0 ), array( 'product_id' => (int) $product_id, 'check_id' => (string) $check_id ), array( '%d' ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::rescore( array( (int) $product_id ) );
	}

	/**
	 * Stored row of a product.
	 *
	 * @param int $product_id Product id.
	 * @return array|null
	 */
	public static function product( $product_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE product_id = %d', self::table( 'products' ), (int) $product_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Rows of several products, keyed by id.
	 *
	 * @param int[] $product_ids Product ids.
	 * @return array<int, array>
	 */
	public static function products( array $product_ids ) {
		global $wpdb;
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		if ( ! $product_ids ) {
			return array();
		}
		$in   = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE product_id IN ($in)", array_merge( array( self::table( 'products' ) ), $product_ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['product_id'] ] = $row;
		}
		return $out;
	}

	/**
	 * Findings of products, grouped by product id, with decoded data.
	 *
	 * @param int[] $product_ids Product ids.
	 * @return array<int, array[]>
	 */
	public static function findings( array $product_ids ) {
		global $wpdb;
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		$out         = array_fill_keys( $product_ids, array() );
		if ( ! $product_ids ) {
			return $out;
		}
		$in   = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE product_id IN ($in) ORDER BY product_id, check_id, variation_id", array_merge( array( self::table( 'findings' ) ), $product_ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
		foreach ( $rows as $row ) {
			$data = '' !== (string) $row['data'] ? json_decode( (string) $row['data'], true ) : array();
			$out[ (int) $row['product_id'] ][] = array(
				'check'      => (string) $row['check_id'],
				'variation'  => (int) $row['variation_id'],
				'level'      => (string) $row['level'],
				'data'       => is_array( $data ) ? $data : array(),
				'ignored'    => (bool) $row['ignored'],
				'first_seen' => (string) $row['first_seen'],
			);
		}
		return $out;
	}

	/**
	 * The first 100 products that have a value in a column, for duplicate titles and descriptions.
	 *
	 * @param string $column title_key or desc_hash.
	 * @param string $value  Value.
	 * @return int[]
	 */
	public static function products_with( $column, $value ) {
		global $wpdb;
		if ( '' === (string) $value || ! in_array( $column, array( 'title_key', 'desc_hash' ), true ) ) {
			return array();
		}
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT product_id FROM %i WHERE %i = %s ORDER BY product_id LIMIT 100', self::table( 'products' ), $column, (string) $value ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Compares titles and descriptions of the next products of a scan with those of all other products, and adds
	 * or removes the "used twice" findings. Works in small pages, so the size of the catalogue does not matter.
	 *
	 * @param int                   $run    Run id.
	 * @param int                   $after  Last product id done.
	 * @param int                   $limit  Products.
	 * @param array<string, string> $checks Column (title_key, desc_hash) => check id.
	 * @return int Last product id done, 0 when there are no more products.
	 */
	public static function compare( $run, $after, $limit, array $checks ) {
		global $wpdb;
		$table = self::table( 'products' );
		$page  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, title_key, desc_hash FROM %i WHERE run = %d AND product_id > %d ORDER BY product_id LIMIT %d', $table, (int) $run, (int) $after, (int) $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $page ) {
			return 0;
		}
		$ids = array_map( 'intval', wp_list_pluck( $page, 'product_id' ) );
		foreach ( $checks as $column => $check ) {
			$users  = self::users( $column, $run, array_map( 'strval', wp_list_pluck( $page, $column ) ) );
			$no_dup = array();
			foreach ( $page as $row ) {
				$id     = (int) $row['product_id'];
				$others = array_values( array_diff( $users[ (string) $row[ $column ] ] ?? array(), array( $id ) ) );
				if ( ! $others ) {
					$no_dup[] = $id;
					continue;
				}
				self::add_findings(
					$id,
					array(
						array(
							'check'     => $check,
							'variation' => 0,
							'data'      => array( 'others' => array_slice( $others, 0, Inspector::MAX_OTHERS ) ),
						),
					)
				);
			}
			if ( $no_dup ) {
				$in = implode( ',', array_fill( 0, count( $no_dup ), '%d' ) );
				$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE check_id = %s AND product_id IN ($in)", array_merge( array( self::table( 'findings' ), $check ), $no_dup ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
			}
		}
		return max( $ids );
	}

	/**
	 * Products of a scan that share a title or description. At most 100 products per value are read.
	 *
	 * @param string   $column title_key or desc_hash.
	 * @param int      $run    Run id.
	 * @param string[] $values Values.
	 * @return array<string, int[]> Value => product ids, only for values used more than once.
	 */
	private static function users( $column, $run, array $values ) {
		global $wpdb;
		$values = array_values( array_unique( array_filter( $values, 'strlen' ) ) );
		if ( ! $values || ! in_array( $column, array( 'title_key', 'desc_hash' ), true ) ) {
			return array();
		}
		$table  = self::table( 'products' );
		$in     = implode( ',', array_fill( 0, count( $values ), '%s' ) );
		$shared = (array) $wpdb->get_col( $wpdb->prepare( "SELECT %i FROM %i WHERE run = %d AND %i IN ($in) GROUP BY %i HAVING COUNT(*) > 1", array_merge( array( $column, $table, (int) $run, $column ), $values, array( $column ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in holds placeholders only.
		$out    = array();
		foreach ( $shared as $value ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT product_id, %i AS v FROM %i WHERE run = %d AND %i = %s ORDER BY product_id LIMIT 100', $column, $table, (int) $run, $column, (string) $value ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $rows as $row ) {
				// The database may treat "cafe" and "café" as the same; here only equal texts count.
				$out[ (string) $row['v'] ][] = (int) $row['product_id'];
			}
		}
		return $out;
	}

	/**
	 * Totals of the stored results.
	 *
	 * @return array{products: int, score: int, problems: int, warnings: int, tips: int, good: int, ai_ready: int, variations: int}
	 */
	public static function totals() {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS products, AVG(score) AS score, SUM(CASE WHEN problems > 0 THEN 1 ELSE 0 END) AS problems, SUM(CASE WHEN warnings > 0 THEN 1 ELSE 0 END) AS warnings, SUM(CASE WHEN tips > 0 THEN 1 ELSE 0 END) AS tips, SUM(CASE WHEN score >= %d THEN 1 ELSE 0 END) AS good, SUM(ai_ready) AS ai_ready, SUM(variations) AS variations FROM %i', Score::GOOD, self::table( 'products' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = is_array( $row ) ? $row : array();
		return array(
			'products'   => (int) ( $row['products'] ?? 0 ),
			'score'      => (int) round( (float) ( $row['score'] ?? 0 ) ),
			'problems'   => (int) ( $row['problems'] ?? 0 ),
			'warnings'   => (int) ( $row['warnings'] ?? 0 ),
			'tips'       => (int) ( $row['tips'] ?? 0 ),
			'good'       => (int) ( $row['good'] ?? 0 ),
			'ai_ready'   => (int) ( $row['ai_ready'] ?? 0 ),
			'variations' => (int) ( $row['variations'] ?? 0 ),
		);
	}

	/**
	 * Number of products per failed check (ignored findings left out).
	 *
	 * @return array<string, int> Check id => products.
	 */
	public static function check_counts() {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT check_id, COUNT(DISTINCT product_id) AS n FROM %i WHERE ignored = 0 GROUP BY check_id', self::table( 'findings' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (string) $row['check_id'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Number of ignored findings.
	 *
	 * @return int
	 */
	public static function ignored_count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT product_id) FROM %i WHERE ignored = 1', self::table( 'findings' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * WHERE clause and values of a list query.
	 *
	 * @param array $args view (problems, warnings, tips, not_ai, ai, good, ignored, or one added by Pro), check,
	 *                    category (term id), type, search.
	 * @return array{0: string, 1: array}
	 */
	private static function where( array $args ) {
		global $wpdb;
		$where  = array( '1=1' );
		$values = array();
		$view   = isset( $args['view'] ) ? (string) $args['view'] : '';
		$f      = self::table( 'findings' );

		if ( 'problems' === $view ) {
			$where[] = 'p.problems > 0';
		} elseif ( 'warnings' === $view ) {
			$where[] = 'p.warnings > 0';
		} elseif ( 'tips' === $view ) {
			$where[] = 'p.tips > 0';
		} elseif ( 'not_ai' === $view ) {
			$where[] = 'p.ai_ready = 0';
		} elseif ( 'ai' === $view ) {
			$where[] = 'p.ai_ready = 1';
		} elseif ( 'good' === $view ) {
			$where[]  = 'p.score >= %d';
			$values[] = Score::GOOD;
		} elseif ( 'ignored' === $view ) {
			$where[]  = 'p.product_id IN (SELECT product_id FROM %i WHERE ignored = 1)';
			$values[] = $f;
		}
		if ( ! empty( $args['check'] ) ) {
			$where[]  = 'p.product_id IN (SELECT product_id FROM %i WHERE check_id = %s AND ignored = 0)';
			$values[] = $f;
			$values[] = (string) $args['check'];
		}
		if ( ! empty( $args['category'] ) ) {
			$tt = self::category_tt_ids( (int) $args['category'] );
			if ( $tt ) {
				$where[]  = 'p.product_id IN (SELECT object_id FROM %i WHERE term_taxonomy_id IN (' . implode( ',', array_fill( 0, count( $tt ), '%d' ) ) . '))';
				$values[] = $wpdb->term_relationships;
				$values   = array_merge( $values, $tt );
			} else {
				$where[] = '1=0';
			}
		}
		if ( ! empty( $args['type'] ) ) {
			$where[]  = 'p.type = %s';
			$values[] = (string) $args['type'];
		}
		if ( isset( $args['search'] ) && '' !== (string) $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(p.title LIKE %s OR p.sku LIKE %s)';
			$values[] = $like;
			$values[] = $like;
		}

		/**
		 * Filters the conditions of the product list, for views added by Pro. Each condition may use %-placeholders
		 * whose values are appended to the values array; the product table is aliased "p".
		 *
		 * @param array $clause array( conditions[], values[] ).
		 * @param array $args   List arguments.
		 */
		$clause = (array) apply_filters( 'sws_pdh_list_where', array( $where, $values ), $args );
		return array( implode( ' AND ', (array) $clause[0] ), (array) $clause[1] );
	}

	/**
	 * Term taxonomy ids of a category and its subcategories.
	 *
	 * @param int $term_id Category id.
	 * @return int[]
	 */
	private static function category_tt_ids( $term_id ) {
		$ids = array_merge( array( (int) $term_id ), array_map( 'intval', (array) get_term_children( (int) $term_id, 'product_cat' ) ) );
		$tt  = array();
		foreach ( $ids as $id ) {
			$term = get_term( $id, 'product_cat' );
			if ( $term instanceof \WP_Term ) {
				$tt[] = (int) $term->term_taxonomy_id;
			}
		}
		return $tt;
	}

	/**
	 * A page of the product list.
	 *
	 * @param array  $args    Filters, see where().
	 * @param int    $limit   Rows.
	 * @param int    $offset  Offset.
	 * @param string $orderby score (worst first), title, or new (newest findings first).
	 * @return array[]
	 */
	public static function rows( array $args, $limit = 50, $offset = 0, $orderby = 'score' ) {
		global $wpdb;
		list( $where, $values ) = self::where( $args );
		$order                  = 'title' === $orderby ? 'p.title ASC, p.product_id ASC' : 'p.score ASC, p.problems DESC, p.warnings DESC, p.title ASC, p.product_id ASC';
		$sql                    = "SELECT p.* FROM %i p WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d";
		$rows                   = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( self::table( 'products' ) ), $values, array( (int) $limit, (int) $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where and $order are built in this class from fixed SQL and placeholders only.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of products in the list.
	 *
	 * @param array $args Filters.
	 * @return int
	 */
	public static function count( array $args ) {
		global $wpdb;
		list( $where, $values ) = self::where( $args );
		$sql                    = "SELECT COUNT(*) FROM %i p WHERE {$where}";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, array_merge( array( self::table( 'products' ) ), $values ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where and $order are built in this class from fixed SQL and placeholders only.
	}

	/**
	 * Product types that occur in the results.
	 *
	 * @return string[]
	 */
	public static function types() {
		global $wpdb;
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT type FROM %i ORDER BY type', self::table( 'products' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Deletes all results (Scan from scratch, uninstall).
	 *
	 * @return void
	 */
	public static function clear() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table( 'findings' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table( 'products' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Drops the tables.
	 *
	 * @return void
	 */
	public static function drop() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( 'findings' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( 'products' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		delete_option( 'sws_pdh_db_version' );
	}
}

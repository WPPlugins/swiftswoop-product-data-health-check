<?php
/**
 * Health score of a product.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Turns findings into a score from 0 to 100: each failed check takes off 25 points for a problem, 10 for a warning
 * and 3 for a tip. A check counts once per product, however many variations fail it.
 */
final class Score {

	/** Score from which a product counts as good. */
	const GOOD = 90;

	/** Score below which a product needs work. */
	const POOR = 60;

	/**
	 * Score and counts of a product.
	 *
	 * @param array[]  $findings Findings (check, variation, data).
	 * @param string[] $ignored  Check ids ignored for this product.
	 * @return array{score: int, problems: int, warnings: int, tips: int, ai_ready: bool, checks: string[]}
	 */
	public static function of( array $findings, array $ignored = array() ) {
		$ignored = array_flip( $ignored );
		$checks  = array();
		foreach ( $findings as $finding ) {
			$id = is_array( $finding ) && isset( $finding['check'] ) ? (string) $finding['check'] : '';
			if ( '' !== $id && ! isset( $ignored[ $id ] ) ) {
				$checks[ $id ] = true;
			}
		}
		$counts = array(
			Checks::PROBLEM => 0,
			Checks::WARNING => 0,
			Checks::TIP     => 0,
		);
		$score  = 100;
		$ready  = true;
		foreach ( array_keys( $checks ) as $id ) {
			$check = Checks::get( $id );
			if ( ! $check ) {
				continue;
			}
			if ( isset( $counts[ $check['level'] ] ) ) {
				++$counts[ $check['level'] ];
			}
			$score -= Checks::penalty( $check['level'] );
			if ( ! empty( $check['ai'] ) ) {
				$ready = false;
			}
		}
		return array(
			'score'    => max( 0, $score ),
			'problems' => $counts[ Checks::PROBLEM ],
			'warnings' => $counts[ Checks::WARNING ],
			'tips'     => $counts[ Checks::TIP ],
			'ai_ready' => $ready,
			'checks'   => Checks::sort( array_keys( $checks ) ),
		);
	}

	/**
	 * Band of a score: good, fair or poor.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	public static function band( $score ) {
		$score = (int) $score;
		if ( $score >= self::GOOD ) {
			return 'good';
		}
		return $score >= self::POOR ? 'fair' : 'poor';
	}
}

<?php
/**
 * Text helpers for product titles and descriptions.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Turns product HTML into plain text, counts words (also in Chinese and Japanese) and spots placeholder text.
 * Works without WordPress.
 */
final class Text {

	/** Han, Hiragana, Katakana and Hangul: languages written without spaces between words. */
	const CJK = '\x{3040}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}\x{AC00}-\x{D7AF}';

	/**
	 * Plain text of product HTML: no tags, shortcodes, page-builder comments or entities; one space between words.
	 *
	 * @param mixed $html HTML.
	 * @return string
	 */
	public static function plain( $html ) {
		if ( ! is_scalar( $html ) ) {
			return '';
		}
		$text = (string) $html;
		$text = (string) preg_replace( '/<!--.*?-->/s', ' ', $text );
		$text = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $text );
		// Shortcodes such as [gallery ids="1,2"] or [/vc_column]; text between an opening and closing tag stays.
		$text = (string) preg_replace( '/\[\/?[a-zA-Z][\w\-]*(?:\s[^\]]*)?\]/', ' ', $text );
		$text = (string) preg_replace( '/<[^>]*>/', ' ', $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/[\s\x{00A0}\x{200B}]+/u', ' ', $text );
		return trim( $text );
	}

	/**
	 * Number of words. In Chinese and Japanese, which have no spaces, two characters count as one word.
	 *
	 * @param string $text Plain text.
	 * @return int
	 */
	public static function words( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return 0;
		}
		$cjk   = (int) preg_match_all( '/[' . self::CJK . ']/u', $text );
		$rest  = (string) preg_replace( '/[' . self::CJK . ']/u', ' ', $text );
		$words = (int) preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\p{M}\'’\-]*/u', $rest );
		return $words + (int) ceil( $cjk / 2 );
	}

	/**
	 * Length in characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/**
	 * Whether a title is written in capital letters only ("BLUE COTTON SHIRT"). Short codes such as "USB" or a
	 * title with fewer than six letters do not count.
	 *
	 * @param string $title Title.
	 * @return bool
	 */
	public static function is_caps( $title ) {
		$letters = (string) preg_replace( '/[^\p{L}]/u', '', (string) $title );
		$count   = self::length( $letters );
		if ( $count < 6 || ! preg_match( '/\p{Lu}/u', $letters ) ) {
			return false;
		}
		// Only letters that have a lower case form count: Chinese or Japanese titles are never "in capitals".
		$cased = (string) preg_replace( '/[^\p{Lu}\p{Ll}\p{Lt}]/u', '', $letters );
		if ( self::length( $cased ) < 6 ) {
			return false;
		}
		return ! preg_match( '/[\p{Ll}]/u', $cased ) && preg_match_all( '/\p{L}{2,}/u', (string) $title ) >= 2;
	}

	/**
	 * Placeholder text patterns: lorem ipsum, TODO notes, "description follows".
	 *
	 * @return string[] Regular expressions.
	 */
	public static function placeholder_patterns() {
		$patterns = array(
			'/\blorem\s+ipsum\b/i',
			'/\bdolor\s+sit\s+amet\b/i',
			'/\bconsectetur\s+adipiscing\b/i',
			'/\b(TODO|TBD|FIXME)\b/',
			'/\[\s*(insert|add|your)\b[^\]]*\]/i',
			'/\b(description|text)\s+(coming\s+soon|follows|to\s+follow)\b/i',
			'/\b(beschreibung|text)\s+folgt\b/i',
			'/\bdescription\s+à\s+venir\b/iu',
		);

		/**
		 * Filters the patterns (regular expressions) that count as placeholder text.
		 *
		 * @param string[] $patterns Patterns.
		 */
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'sws_pdh_placeholder_patterns', $patterns ) : $patterns;
	}

	/**
	 * The first placeholder found in a text, or ''.
	 *
	 * @param string $text Plain text.
	 * @return string The words that matched, at most 40 characters.
	 */
	public static function placeholder( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		foreach ( self::placeholder_patterns() as $pattern ) {
			if ( @preg_match( $pattern, $text, $match ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Patterns may come from a filter.
				return self::shorten( $match[0], 40 );
			}
		}
		return '';
	}

	/**
	 * Key for spotting the same title twice: lower case, single spaces.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public static function title_key( $title ) {
		$title = self::plain( $title );
		$title = function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
		return self::shorten( $title, 190, '' );
	}

	/**
	 * Fingerprint of a description, for spotting the same description on two products. Very short descriptions
	 * (under ten words) get none: "Great quality." on many products is a thin description, not copied text.
	 *
	 * @param string $plain Plain text.
	 * @return string MD5 hash, or ''.
	 */
	public static function fingerprint( $plain ) {
		$plain = (string) $plain;
		if ( self::words( $plain ) < 10 ) {
			return '';
		}
		$plain = function_exists( 'mb_strtolower' ) ? mb_strtolower( $plain, 'UTF-8' ) : strtolower( $plain );
		$plain = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $plain );
		return md5( trim( $plain ) );
	}

	/**
	 * Shortens a text to a number of characters.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Characters.
	 * @param string $more  Appended when shortened.
	 * @return string
	 */
	public static function shorten( $text, $limit, $more = '…' ) {
		$text = (string) $text;
		if ( self::length( $text ) <= $limit ) {
			return $text;
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit, 'UTF-8' ) : substr( $text, 0, $limit );
		return rtrim( $cut ) . $more;
	}

	/**
	 * The first sentences of a text, up to a number of characters: for a short description made from the long one.
	 *
	 * @param string $plain Plain text.
	 * @param int    $limit Characters.
	 * @return string
	 */
	public static function lead( $plain, $limit = 160 ) {
		$plain = trim( (string) $plain );
		if ( '' === $plain ) {
			return '';
		}
		$sentences = preg_split( '/(?<=[\.\!\?。！？])\s*/u', $plain, -1, PREG_SPLIT_NO_EMPTY );
		$sentences = is_array( $sentences ) ? $sentences : array( $plain );
		$lead      = '';
		foreach ( $sentences as $sentence ) {
			$sentence = trim( $sentence );
			$next     = '' === $lead ? $sentence : $lead . ( preg_match( '/[。！？]$/u', $lead ) ? '' : ' ' ) . $sentence;
			if ( self::length( $next ) > $limit ) {
				break;
			}
			$lead = $next;
		}
		if ( '' === $lead ) {
			// The first sentence alone is too long: cut it at a word.
			$cut  = self::shorten( $plain, $limit, '' );
			$word = preg_replace( '/\s+\S*$/u', '', $cut );
			$lead = rtrim( ( '' !== (string) $word && self::length( (string) $word ) > $limit / 2 ? (string) $word : $cut ), ' ,;:-' ) . '…';
		}
		return $lead;
	}
}

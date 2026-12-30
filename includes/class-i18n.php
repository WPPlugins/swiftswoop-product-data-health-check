<?php
/**
 * Loads the translations that ship with the plugins.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Loads a plugin's bundled translations from its languages/ folder.
 *
 * Translations installed by WordPress (wp-content/languages/plugins) win over the bundled ones. A locale without
 * its own file, such as de_CH or es_MX, falls back to the bundled file of its language (de_DE, es_ES). The Pro
 * add-on uses this class for its own text domain.
 */
final class I18n {

	/**
	 * Bundled locale for each language. Other variants of a language fall back to these.
	 *
	 * @var array<string, string>
	 */
	const FALLBACKS = array(
		'de' => 'de_DE',
		'es' => 'es_ES',
		'fr' => 'fr_FR',
		'it' => 'it_IT',
		'ja' => 'ja',
		'nl' => 'nl_NL',
		'pl' => 'pl_PL',
		'pt' => 'pt_BR',
		'zh' => 'zh_CN',
	);

	/**
	 * Locales that must not fall back to a bundled file of the same language: Traditional Chinese.
	 *
	 * @var string[]
	 */
	const NO_FALLBACK = array( 'zh_TW', 'zh_HK', 'zh_MO' );

	/**
	 * Text domains loaded through this class, with their main plugin file.
	 *
	 * @var array<string, string>
	 */
	private static $domains = array();

	/**
	 * Loads the translations of a text domain. Call it on init.
	 *
	 * @param string $domain      Text domain.
	 * @param string $plugin_file Main plugin file.
	 * @return void
	 */
	public static function load( $domain, $plugin_file ) {
		$relative = dirname( plugin_basename( $plugin_file ) ) . '/languages';
		load_plugin_textdomain( $domain, false, $relative ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Loads the translations bundled in /languages; files from translate.wordpress.org still win.

		if ( empty( self::$domains ) ) {
			add_action( 'change_locale', array( __CLASS__, 'reload' ) );
		}
		self::$domains[ $domain ] = $plugin_file;
		self::load_fallback( $domain, $plugin_file, determine_locale() );
	}

	/**
	 * After switch_to_locale(): loads the bundled fallback file again for locales without a file of their own.
	 *
	 * @param string $locale The new locale.
	 * @return void
	 */
	public static function reload( $locale ) {
		foreach ( self::$domains as $domain => $plugin_file ) {
			self::load_fallback( $domain, $plugin_file, (string) $locale );
		}
	}

	/**
	 * Switches to the site language, for text the customer reads (emails, statements), so that it does not
	 * follow the language of the staff member who clicked. Call restore() afterwards when this returned true.
	 *
	 * @return bool Whether the language was switched.
	 */
	public static function switch_to_site_locale() {
		if ( ! function_exists( 'switch_to_locale' ) ) {
			return false;
		}
		$site = get_locale();
		return determine_locale() !== $site && switch_to_locale( $site );
	}

	/**
	 * Goes back to the language before switch_to_site_locale().
	 *
	 * @param bool $switched What switch_to_site_locale() returned.
	 * @return void
	 */
	public static function restore( $switched ) {
		if ( $switched ) {
			restore_previous_locale();
		}
	}

	/**
	 * Loads the bundled file of the language when the locale has no file of its own (de_CH uses de_DE).
	 *
	 * @param string $domain      Text domain.
	 * @param string $plugin_file Main plugin file.
	 * @param string $locale      Locale.
	 * @return void
	 */
	private static function load_fallback( $domain, $plugin_file, $locale ) {
		$fallback = self::fallback_locale( $locale );
		if ( null === $fallback ) {
			return;
		}
		$bundled = dirname( $plugin_file ) . '/languages/';
		foreach ( array( WP_LANG_DIR . '/plugins/', $bundled ) as $dir ) {
			if ( is_readable( $dir . $domain . '-' . $locale . '.mo' ) || is_readable( $dir . $domain . '-' . $locale . '.l10n.php' ) ) {
				return;
			}
		}
		load_textdomain( $domain, $bundled . $domain . '-' . $fallback . '.mo', $locale );
	}

	/**
	 * Bundled locale to use for a locale that has no file of its own, or null.
	 *
	 * @param string $locale Locale, such as de_CH.
	 * @return string|null
	 */
	public static function fallback_locale( $locale ) {
		if ( in_array( $locale, self::FALLBACKS, true ) || in_array( $locale, self::NO_FALLBACK, true ) ) {
			return null;
		}
		$parts    = explode( '_', (string) $locale );
		$language = strtolower( $parts[0] );
		return isset( self::FALLBACKS[ $language ] ) ? self::FALLBACKS[ $language ] : null;
	}
}

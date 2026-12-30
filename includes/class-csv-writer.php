<?php
/**
 * CSV download helper.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Streams a CSV file to the browser. Files open cleanly in Excel: UTF-8 with a byte order mark, the
 * configured separator, and text that could be read as a spreadsheet formula is neutralised.
 */
final class Csv_Writer {

	/**
	 * Output stream.
	 *
	 * @var resource|null
	 */
	private $handle = null;

	/**
	 * Column separator.
	 *
	 * @var string
	 */
	private $delimiter;

	/**
	 * Constructor.
	 *
	 * @param string|null $delimiter Column separator. Defaults to the configured separator.
	 */
	public function __construct( $delimiter = null ) {
		$this->delimiter = null === $delimiter ? (string) Settings::get( 'csv_delimiter' ) : (string) $delimiter;
		if ( ! in_array( $this->delimiter, array( ',', ';' ), true ) ) {
			$this->delimiter = ',';
		}
	}

	/**
	 * Decimal separator to use for numbers: a comma when columns are separated by semicolons.
	 *
	 * @return string
	 */
	public function decimal_separator() {
		return ';' === $this->delimiter ? ',' : '.';
	}

	/**
	 * Sends download headers and opens the output stream.
	 *
	 * @param string $filename File name.
	 * @return void
	 */
	public function start( $filename ) {
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$this->open( 'php://output' );
	}

	/**
	 * Opens a stream without sending headers. Used by tests and by code that writes to a file.
	 *
	 * @param string $target Stream or file path.
	 * @return void
	 */
	public function open( $target ) {
		$this->handle = fopen( $target, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $this->handle, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	}

	/**
	 * Writes one row. Numbers are written as numbers; text is protected against formula injection.
	 *
	 * @param array $row Cells.
	 * @return void
	 */
	public function row( array $row ) {
		$cells = array();
		foreach ( $row as $cell ) {
			$cell    = ( is_int( $cell ) || is_float( $cell ) ) ? $this->number( $cell ) : self::escape( (string) $cell );
			$cells[] = $this->quote( $cell );
		}
		fwrite( $this->handle, implode( $this->delimiter, $cells ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	}

	/**
	 * Quotes a cell only when it contains the separator, a quote or a line break (RFC 4180).
	 *
	 * @param string $cell Cell.
	 * @return string
	 */
	private function quote( $cell ) {
		if ( strpbrk( $cell, $this->delimiter . "\"\r\n" ) === false ) {
			return $cell;
		}
		return '"' . str_replace( '"', '""', $cell ) . '"';
	}

	/**
	 * Closes the stream.
	 *
	 * @return void
	 */
	public function finish() {
		if ( $this->handle ) {
			fclose( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$this->handle = null;
		}
	}

	/**
	 * Prefixes text that a spreadsheet would run as a formula with an apostrophe.
	 *
	 * @param string $text Cell text.
	 * @return string
	 */
	public static function escape( $text ) {
		if ( '' !== $text && preg_match( '/^(?:[=+\-@\t\r\n]|\xEF\xBC[\x9D\x8B\x8D\xA0])/', $text ) ) {
			return "'" . $text;
		}
		return $text;
	}

	/**
	 * Formats a number with the decimal separator that matches the column separator.
	 *
	 * @param int|float $number Number.
	 * @return string
	 */
	private function number( $number ) {
		if ( is_int( $number ) ) {
			return (string) $number;
		}
		// Up to four decimals, at least two: 18.9 => 18.90, 0.8180 => 0.818.
		$text = rtrim( rtrim( number_format( (float) $number, 4, '.', '' ), '0' ), '.' );
		if ( false === strpos( $text, '.' ) ) {
			$text .= '.00';
		} elseif ( strlen( substr( $text, strpos( $text, '.' ) + 1 ) ) < 2 ) {
			$text .= '0';
		}
		return '.' === $this->decimal_separator() ? $text : str_replace( '.', ',', $text );
	}
}

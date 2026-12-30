<?php
/**
 * Print view and downloads of the lists.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck\Admin;

use SwiftSwoop\ProductDataHealthCheck\Csv_Writer;
use SwiftSwoop\ProductDataHealthCheck\Findings;
use SwiftSwoop\ProductDataHealthCheck\Pdf_Writer;
use SwiftSwoop\ProductDataHealthCheck\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the Fix list as print view, CSV, PDF or Word.
 */
final class Exports {

	/**
	 * Registers the handler.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_sws_pdh_export', array( $this, 'handle' ) );
	}

	/**
	 * Formats with their button labels.
	 *
	 * @return array<string, string>
	 */
	public static function formats() {
		return array(
			'print' => __( 'Print', 'swiftswoop-product-data-health-check' ),
			'csv'   => __( 'Download CSV', 'swiftswoop-product-data-health-check' ),
			'pdf'   => __( 'Download PDF', 'swiftswoop-product-data-health-check' ),
			'doc'   => __( 'Download Word (.doc)', 'swiftswoop-product-data-health-check' ),
		);
	}

	/**
	 * URL of an export.
	 *
	 * @param string $what   products, or a list Pro adds.
	 * @param string $format Format.
	 * @param array  $args   More query arguments.
	 * @return string
	 */
	public static function url( $what, $format, array $args = array() ) {
		return wp_nonce_url(
			add_query_arg(
				array_merge(
					array(
						'action' => 'sws_pdh_export',
						'what'   => $what,
						'format' => $format,
					),
					$args
				),
				admin_url( 'admin-post.php' )
			),
			'sws_pdh_export'
		);
	}

	/**
	 * Sends an export.
	 *
	 * @return void
	 */
	public function handle() {
		check_admin_referer( 'sws_pdh_export' );
		Admin::check_cap();
		$what   = isset( $_GET['what'] ) ? sanitize_key( wp_unslash( $_GET['what'] ) ) : 'products';
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv';
		$format = isset( self::formats()[ $format ] ) ? $format : 'csv';
		if ( 'products' === $what ) {
			self::send_products( $format );
		} else {
			/**
			 * Sends an export that the Pro add-on defines.
			 *
			 * @param string $what   List.
			 * @param string $format Format.
			 */
			do_action( 'sws_pdh_export_' . $what, $format );
		}
		exit;
	}

	/**
	 * Shop name as plain text.
	 *
	 * @return string
	 */
	public static function shop() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * "Printed …" footer.
	 *
	 * @return string
	 */
	public static function printed() {
		/* translators: %s: date and time. */
		return sprintf( __( 'Printed %s', 'swiftswoop-product-data-health-check' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) );
	}

	/**
	 * A file name part in the admin language: lowercase, no spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function file_part( $text ) {
		return sanitize_file_name( strtolower( remove_accents( $text ) ) );
	}

	/**
	 * Sends the Fix list with the filters of the link.
	 *
	 * @param string $format Format.
	 * @return void
	 */
	private static function send_products( $format ) {
		$filters = Products_Page::filters();
		$types   = Products_Page::type_names();
		$yes     = __( 'Yes', 'swiftswoop-product-data-health-check' );
		$no      = __( 'No', 'swiftswoop-product-data-health-check' );
		/* translators: Part of a file name: lowercase, no spaces, ideally plain letters. */
		$file = self::file_part( __( 'product-health', 'swiftswoop-product-data-health-check' ) . '-' . wp_date( 'Y-m-d' ) );

		if ( 'csv' === $format ) {
			$csv = new Csv_Writer();
			$csv->start( $file . '.csv' );
			$csv->row(
				array(
					__( 'ID', 'swiftswoop-product-data-health-check' ),
					__( 'Product', 'swiftswoop-product-data-health-check' ),
					__( 'SKU', 'swiftswoop-product-data-health-check' ),
					__( 'Type', 'swiftswoop-product-data-health-check' ),
					__( 'Score', 'swiftswoop-product-data-health-check' ),
					__( 'AI ready', 'swiftswoop-product-data-health-check' ),
					__( 'Problems', 'swiftswoop-product-data-health-check' ),
					__( 'Warnings', 'swiftswoop-product-data-health-check' ),
					__( 'Tips', 'swiftswoop-product-data-health-check' ),
					__( 'Edit link', 'swiftswoop-product-data-health-check' ),
				)
			);
			// Read and written in pages, so a large catalogue does not have to fit in memory.
			$offset = 0;
			do {
				$rows     = Store::rows( $filters, 500, $offset, $filters['orderby'] );
				$findings = Store::findings( array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) ) );
				foreach ( $rows as $row ) {
					$id = (int) $row['product_id'];
					$f  = isset( $findings[ $id ] ) ? (array) $findings[ $id ] : array();
					$csv->row(
						array(
							$id,
							(string) $row['title'],
							(string) $row['sku'],
							isset( $types[ $row['type'] ] ) ? $types[ $row['type'] ] : (string) $row['type'],
							(int) $row['score'],
							(int) $row['ai_ready'] ? $yes : $no,
							Findings::text( $f, 'problem' ),
							Findings::text( $f, 'warning' ),
							Findings::text( $f, 'tip' ),
							admin_url( 'post.php?post=' . $id . '&action=edit' ),
						)
					);
				}
				$offset += 500;
			} while ( 500 === count( $rows ) );
			$csv->finish();
			return;
		}

		$rows     = Store::rows( $filters, 20000, 0, $filters['orderby'] );
		$findings = array();
		foreach ( array_chunk( array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) ), 500 ) as $chunk ) {
			$findings += Store::findings( $chunk );
		}

		$columns = array(
			array(
				'label' => __( 'Product', 'swiftswoop-product-data-health-check' ),
				'width' => 150,
				'align' => 'left',
			),
			array(
				'label' => __( 'SKU', 'swiftswoop-product-data-health-check' ),
				'width' => 70,
				'align' => 'left',
			),
			array(
				'label' => __( 'Score', 'swiftswoop-product-data-health-check' ),
				'width' => 40,
				'align' => 'right',
			),
			array(
				'label' => __( 'AI ready', 'swiftswoop-product-data-health-check' ),
				'width' => 44,
				'align' => 'left',
			),
			array(
				'label' => __( 'What to fix', 'swiftswoop-product-data-health-check' ),
				'width' => 0,
				'align' => 'left',
				'lines' => 12,
			),
		);
		$lines   = array();
		$levels  = \SwiftSwoop\ProductDataHealthCheck\Checks::levels();
		foreach ( $rows as $row ) {
			$id    = (int) $row['product_id'];
			$parts = array();
			foreach ( Findings::lines( isset( $findings[ $id ] ) ? (array) $findings[ $id ] : array(), false ) as $line ) {
				$parts[] = ( isset( $levels[ $line['level'] ] ) ? $levels[ $line['level'] ] . ': ' : '' ) . $line['label'] . ( '' !== $line['detail'] ? ' (' . $line['detail'] . ')' : '' );
			}
			$lines[] = array(
				'type'  => 'row',
				'bold'  => false,
				'cells' => array(
					(string) $row['title'],
					(string) $row['sku'],
					number_format_i18n( (int) $row['score'] ),
					(int) $row['ai_ready'] ? $yes : $no,
					$parts ? implode( "\n", $parts ) : __( 'Nothing to fix.', 'swiftswoop-product-data-health-check' ),
				),
			);
		}
		$meta = array(
			/* translators: %s: number of products. */
			implode( ' · ', array_merge( array( sprintf( _n( '%s product', '%s products', count( $rows ), 'swiftswoop-product-data-health-check' ), number_format_i18n( count( $rows ) ) ) ), Products_Page::filter_names( $filters ) ) ),
		);
		$last = \SwiftSwoop\ProductDataHealthCheck\Scanner::last();
		if ( $last ) {
			/* translators: %s: date and time. */
			$meta[] = sprintf( __( 'Last scan: %s', 'swiftswoop-product-data-health-check' ), \SwiftSwoop\ProductDataHealthCheck\Format::datetime( (string) $last['finished'] ) );
		}
		$doc = array(
			'title'   => __( 'Product health check', 'swiftswoop-product-data-health-check' ),
			'shop'    => self::shop(),
			'heading' => __( 'Fix list', 'swiftswoop-product-data-health-check' ),
			'meta'    => $meta,
			'columns' => $columns,
			'rows'    => $lines,
			'after'   => array(),
			'empty'   => __( 'No products match these filters.', 'swiftswoop-product-data-health-check' ),
			'file'    => $file,
			'footer'  => self::printed(),
		);
		self::send_list( $doc, $format );
	}

	/**
	 * Sends a landscape list as print view, PDF or Word.
	 *
	 * @param array  $doc    Document.
	 * @param string $format Format.
	 * @return void
	 */
	public static function send_list( array $doc, $format ) {
		$doc['columns'] = self::fill_widths( $doc['columns'] );
		if ( 'pdf' === $format ) {
			self::send_pdf( $doc['file'], ( new Pdf_Writer() )->documents( array( $doc ), $doc['footer'], true ) );
		} elseif ( 'doc' === $format ) {
			self::send_doc( array( $doc ), true );
		} else {
			self::send_print( array( $doc ), true );
		}
	}

	/**
	 * Sends documents with fixed column widths (portrait or landscape) as print view, PDF or Word. Used by the
	 * Pro add-on for its report.
	 *
	 * @param array[] $docs      Documents, see Pdf_Writer::documents(). The first one names the file.
	 * @param string  $format    pdf, doc or print.
	 * @param bool    $landscape Landscape pages.
	 * @return void
	 */
	public static function send_documents( array $docs, $format, $landscape ) {
		$docs = array_values( $docs );
		if ( 'pdf' === $format ) {
			self::send_pdf( $docs[0]['file'], ( new Pdf_Writer() )->documents( $docs, $docs[0]['footer'], $landscape ) );
		} elseif ( 'doc' === $format ) {
			self::send_doc( $docs, $landscape );
		} else {
			self::send_print( $docs, $landscape );
		}
	}

	/**
	 * Gives a column of width 0 the room the other columns leave on a landscape page (761 points), and
	 * shrinks all columns when they are too wide, for example after an add-on added columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function fill_widths( array $columns ) {
		$total = 761.0;
		$fixed = 0.0;
		$flex  = null;
		foreach ( $columns as $index => $column ) {
			if ( (float) $column['width'] <= 0 && null === $flex ) {
				$flex = $index;
			} else {
				$fixed += max( 30.0, (float) $column['width'] );
			}
		}
		$room = null === $flex ? 0.0 : 120.0;
		$zoom = $fixed + $room > $total ? $total / ( $fixed + $room ) : 1.0;
		$used = 0.0;
		foreach ( $columns as $index => $column ) {
			if ( $index !== $flex ) {
				$columns[ $index ]['width'] = round( max( 30.0, (float) $column['width'] ) * $zoom, 2 );
				$used                      += $columns[ $index ]['width'];
			}
		}
		if ( null !== $flex ) {
			$columns[ $flex ]['width'] = max( 60.0, $total - $used );
		}
		return $columns;
	}

	/**
	 * Sends a PDF.
	 *
	 * @param string $file File name without extension.
	 * @param string $pdf  PDF bytes.
	 * @return void
	 */
	public static function send_pdf( $file, $pdf ) {
		self::download_headers( $file . '.pdf', 'application/pdf' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF.
	}

	/**
	 * Sends download headers.
	 *
	 * @param string $filename     File name.
	 * @param string $content_type Content type.
	 * @return void
	 */
	public static function download_headers( $filename, $content_type ) {
		nocache_headers();
		header( 'Content-Type: ' . $content_type );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	/**
	 * Writes the HTML table for print and Word.
	 *
	 * @param array $doc  Document.
	 * @param bool  $word Inline styles for Word.
	 * @return void
	 */
	private static function html_table( array $doc, $word ) {
		$cell = $word ? 'border-bottom:1px solid #999999;padding:4pt 3pt;vertical-align:top;font-size:9.5pt;' : '';
		$head = $word ? 'border-bottom:1.5pt solid #000000;padding:3pt;font-size:7.5pt;text-transform:uppercase;' : '';
		echo '<table cellspacing="0" cellpadding="0" class="sws-pdh-print-table" style="width:100%;border-collapse:collapse"><thead><tr>';
		foreach ( $doc['columns'] as $column ) {
			echo '<th style="' . esc_attr( $head . 'text-align:' . $column['align'] ) . '">' . esc_html( $column['label'] ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $doc['rows'] as $row ) {
			echo '<tr' . ( ! empty( $row['bold'] ) ? ' class="is-total"' : '' ) . '>';
			foreach ( $row['cells'] as $index => $text ) {
				echo '<td style="' . esc_attr( $cell . 'text-align:' . $doc['columns'][ $index ]['align'] . ( ! empty( $row['bold'] ) ? ';font-weight:bold' : '' ) ) . '">' . nl2br( esc_html( $text ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Paragraphs after the table, bold where asked.
	 *
	 * @param array $after Paragraphs: strings, or array( text, bold ).
	 * @param bool  $word  Inline styles for Word.
	 * @return void
	 */
	private static function html_after( array $after, $word ) {
		foreach ( $after as $paragraph ) {
			$bold = is_array( $paragraph ) && ! empty( $paragraph[1] );
			$text = is_array( $paragraph ) ? (string) $paragraph[0] : (string) $paragraph;
			$css  = ( $word ? 'margin:6pt 0 0;font-size:10pt;' : '' ) . ( $bold ? 'font-weight:bold;' : '' );
			echo '<p style="' . esc_attr( $css ) . '">' . nl2br( esc_html( $text ) ) . '</p>';
		}
	}

	/**
	 * Sends a print view of one or more documents.
	 *
	 * @param array[] $docs      Documents.
	 * @param bool    $landscape Landscape page (lists) or portrait (statements).
	 * @return void
	 */
	private static function send_print( array $docs, $landscape ) {
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="' . esc_attr( str_replace( '_', '-', determine_locale() ) ) . '"><head><meta charset="utf-8"><title>' . esc_html( $docs[0]['heading'] ) . '</title>';
		echo '<style>@page{size:A4 ' . ( $landscape ? 'landscape' : 'portrait' ) . ';margin:14mm}body{font:10.5pt/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;color:#000;margin:16px;max-width:' . ( $landscape ? 'none' : '820px' ) . '}h1{font-size:20pt;margin:2pt 0 6pt}.top{font-size:8.5pt;font-weight:700;text-transform:uppercase;display:flex;justify-content:space-between}p{margin:0 0 2pt}table{border-collapse:collapse;width:100%;margin-top:12pt}th{font-size:7.5pt;text-transform:uppercase;border-bottom:1.5pt solid #000;padding:4pt}td{border-bottom:1px solid #bbb;padding:5pt 4pt;vertical-align:top}tr.is-total td{border-top:1.5pt solid #000;border-bottom:2px solid #000;font-size:11pt}.after{margin-top:12pt}.after p{margin:0 0 6pt}.foot{margin-top:16pt;font-size:8pt;color:#555}.doc+.doc{break-before:page;margin-top:24px}.noprint{margin-bottom:12px}@media print{.noprint{display:none}body{margin:0}}</style></head><body>';
		echo '<p class="noprint"><button onclick="window.print()">' . esc_html__( 'Print', 'swiftswoop-product-data-health-check' ) . '</button></p>';
		foreach ( $docs as $doc ) {
			echo '<div class="doc"><p class="top"><span>' . esc_html( $doc['title'] ) . '</span><span>' . esc_html( $doc['shop'] ) . '</span></p>';
			echo '<h1>' . esc_html( $doc['heading'] ) . '</h1>';
			foreach ( $doc['meta'] as $meta ) {
				echo '<p>' . esc_html( $meta ) . '</p>';
			}
			if ( $doc['rows'] ) {
				self::html_table( $doc, false );
			} else {
				echo '<p style="margin-top:12pt">' . esc_html( $doc['empty'] ) . '</p>';
			}
			if ( ! empty( $doc['after'] ) ) {
				echo '<div class="after">';
				self::html_after( $doc['after'], false );
				echo '</div>';
			}
			echo '<p class="foot">' . esc_html( $doc['footer'] ) . '</p></div>';
		}
		echo '<script>window.addEventListener("load",function(){window.print();});</script>';
		echo '</body></html>';
	}

	/**
	 * Sends a Word document (HTML that Word, LibreOffice and Pages open as a document).
	 *
	 * @param array[] $docs      Documents.
	 * @param bool    $landscape Landscape page.
	 * @return void
	 */
	private static function send_doc( array $docs, $landscape ) {
		self::download_headers( $docs[0]['file'] . '.doc', 'application/msword; charset=utf-8' );
		echo "\xEF\xBB\xBF";
		echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word" xmlns="http://www.w3.org/TR/REC-html40">';
		echo '<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"><title>' . esc_html( $docs[0]['heading'] ) . '</title>';
		echo '<!--[if gte mso 9]><xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom></w:WordDocument></xml><![endif]-->';
		echo '<style>@page Section1{size:' . ( $landscape ? '841.9pt 595.3pt;mso-page-orientation:landscape' : '595.3pt 841.9pt' ) . ';margin:1.5cm 1.5cm 1.5cm 1.5cm}div.Section1{page:Section1}body{font-family:Arial,Helvetica,sans-serif;font-size:10pt}table{border-collapse:collapse;width:100%}</style></head><body><div class="Section1">';
		foreach ( $docs as $doc ) {
			echo '<p style="margin:0;font-size:9pt;font-weight:bold;text-transform:uppercase">' . esc_html( $doc['title'] ) . ' · ' . esc_html( $doc['shop'] ) . '</p>';
			echo '<h1 style="font-size:18pt;margin:4pt 0">' . esc_html( $doc['heading'] ) . '</h1>';
			foreach ( $doc['meta'] as $meta ) {
				echo '<p style="margin:0;font-size:10pt">' . esc_html( $meta ) . '</p>';
			}
			echo '<hr style="border:0;border-top:2pt solid #000000;margin:8pt 0">';
			if ( $doc['rows'] ) {
				self::html_table( $doc, true );
			} else {
				echo '<p>' . esc_html( $doc['empty'] ) . '</p>';
			}
			if ( ! empty( $doc['after'] ) ) {
				self::html_after( $doc['after'], true );
			}
			echo '<p style="margin-top:12pt;font-size:8pt;color:#555555">' . esc_html( $doc['footer'] ) . '</p>';
		}
		echo '</div></body></html>';
	}
}

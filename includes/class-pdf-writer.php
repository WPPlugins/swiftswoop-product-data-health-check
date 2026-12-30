<?php
/**
 * Small PDF writer for tables, such as payout statements.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

namespace SwiftSwoop\ProductDataHealthCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Writes an A4 table as a PDF without any library, with automatic page breaks and "Page x of y" footers.
 *
 * Fonts are not embedded, which keeps files small:
 * - Latin, Greek and Cyrillic text uses the built-in Helvetica. Letters outside Windows-1252, such as the
 *   Polish ł or ś, get spare codes of the font encoding, named by their Unicode glyph names.
 * - Chinese, Japanese and Korean text uses the standard Adobe CJK fonts (STSong, Kozuka Mincho, MSung,
 *   HY Myeongjo), which PDF viewers supply themselves.
 */
final class Pdf_Writer {

	const A4_SHORT = 595.28;
	const A4_LONG  = 841.89;
	const MARGIN = 40;

	/**
	 * Characters Helvetica does not have, drawn from the standard Symbol font: code point => array( byte, width ).
	 */
	const SYMBOLS = array(
		0x2190 => array( 0xAC, 987 ),
		0x2192 => array( 0xAE, 987 ),
		0x2264 => array( 0xA3, 549 ),
		0x2265 => array( 0xB3, 549 ),
		0x2248 => array( 0xBB, 549 ),
		0x2260 => array( 0xB9, 549 ),
	);

	/**
	 * Glyphs Helvetica has outside Windows-1252: code point => array( glyph name, width ).
	 */
	const HELVETICA_EXTRA = array(
		0x2212 => array( 'minus', 584 ),
		0x2044 => array( 'fraction', 167 ),
	);

	/** Helvetica glyph widths (1/1000 em) for characters 32 to 126. */
	const WIDTHS = array( 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584 );

	/** Helvetica glyph widths for U+00A0 to U+00FF. */
	const LATIN1_WIDTHS = array( 278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 333, 333, 333, 556, 537, 278, 333, 333, 365, 556, 834, 834, 834, 611, 667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611, 556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278, 556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556, 500 );

	/** Windows-1252 bytes 0x80 to 0x9F: Unicode code point => array( byte, Helvetica width ). */
	const CP1252_EXTRA = array(
		0x20AC => array( 0x80, 556 ),
		0x201A => array( 0x82, 222 ),
		0x0192 => array( 0x83, 556 ),
		0x201E => array( 0x84, 333 ),
		0x2026 => array( 0x85, 1000 ),
		0x2020 => array( 0x86, 556 ),
		0x2021 => array( 0x87, 556 ),
		0x02C6 => array( 0x88, 333 ),
		0x2030 => array( 0x89, 1000 ),
		0x0160 => array( 0x8A, 667 ),
		0x2039 => array( 0x8B, 333 ),
		0x0152 => array( 0x8C, 1000 ),
		0x017D => array( 0x8E, 611 ),
		0x2018 => array( 0x91, 222 ),
		0x2019 => array( 0x92, 222 ),
		0x201C => array( 0x93, 333 ),
		0x201D => array( 0x94, 333 ),
		0x2022 => array( 0x95, 350 ),
		0x2013 => array( 0x96, 556 ),
		0x2014 => array( 0x97, 1000 ),
		0x02DC => array( 0x98, 333 ),
		0x2122 => array( 0x99, 1000 ),
		0x0161 => array( 0x9A, 500 ),
		0x203A => array( 0x9B, 333 ),
		0x0153 => array( 0x9C, 944 ),
		0x017E => array( 0x9E, 500 ),
		0x0178 => array( 0x9F, 667 ),
	);

	/** Glyph names of U+0100 to U+017F (Latin Extended-A), from the Adobe Glyph List. */
	const LATIN_EXT_A = 'Amacron amacron Abreve abreve Aogonek aogonek Cacute cacute Ccircumflex ccircumflex Cdotaccent cdotaccent Ccaron ccaron Dcaron dcaron Dcroat dcroat Emacron emacron Ebreve ebreve Edotaccent edotaccent Eogonek eogonek Ecaron ecaron Gcircumflex gcircumflex Gbreve gbreve Gdotaccent gdotaccent Gcommaaccent gcommaaccent Hcircumflex hcircumflex Hbar hbar Itilde itilde Imacron imacron Ibreve ibreve Iogonek iogonek Idotaccent dotlessi IJ ij Jcircumflex jcircumflex Kcommaaccent kcommaaccent kgreenlandic Lacute lacute Lcommaaccent lcommaaccent Lcaron lcaron Ldot ldot Lslash lslash Nacute nacute Ncommaaccent ncommaaccent Ncaron ncaron napostrophe Eng eng Omacron omacron Obreve obreve Ohungarumlaut ohungarumlaut OE oe Racute racute Rcommaaccent rcommaaccent Rcaron rcaron Sacute sacute Scircumflex scircumflex Scedilla scedilla Scaron scaron Tcommaaccent tcommaaccent Tcaron tcaron Tbar tbar Utilde utilde Umacron umacron Ubreve ubreve Uring uring Uhungarumlaut uhungarumlaut Uogonek uogonek Wcircumflex wcircumflex Ycircumflex ycircumflex Ydieresis Zacute zacute Zdotaccent zdotaccent Zcaron zcaron longs';

	/**
	 * Standard Adobe CJK fonts: base font, CMap, character collection, supplement, and widths of the
	 * proportional Latin glyphs (CIDs 1 to 95, the characters 32 to 126).
	 */
	const CJK_FONTS = array(
		'GB1'    => array( 'STSongStd-Light-Acro', 'UniGB-UCS2-H', 'GB1', 4, '207 270 342 467 462 797 710 239 374 374 423 605 238 375 238 334 462 462 462 462 462 462 462 462 462 462 238 238 605 605 605 344 748 684 560 695 739 563 511 729 793 318 312 666 526 896 758 772 544 772 628 465 607 753 711 972 647 620 607 374 333 374 606 500 239 417 503 427 529 415 264 444 518 241 230 495 228 793 527 524 524 504 338 336 277 517 450 652 466 452 407 370 258 370 605' ),
		'Japan1' => array( 'KozMinPro-Regular-Acro', 'UniJIS-UCS2-H', 'Japan1', 4, '278 299 353 614 614 721 735 216 323 323 449 529 219 306 219 453 614 614 614 614 614 614 614 614 614 614 219 219 529 529 529 486 744 646 604 617 681 567 537 647 738 320 433 637 566 904 710 716 605 716 623 517 601 690 668 990 681 634 578 316 614 316 529 500 387 509 566 478 565 503 337 549 580 275 266 544 276 854 579 550 578 566 410 444 340 575 512 760 503 529 453 326 380 326 387' ),
		'CNS1'   => array( 'MSungStd-Light-Acro', 'UniCNS-UCS2-H', 'CNS1', 0, '' ),
		'Korea1' => array( 'HYSMyeongJoStd-Medium-Acro', 'UniKS-UCS2-H', 'Korea1', 1, '' ),
	);

	/**
	 * Page width in points.
	 *
	 * @var float
	 */
	private $page_w = self::A4_LONG;

	/**
	 * Page height in points.
	 *
	 * @var float
	 */
	private $page_h = self::A4_SHORT;

	/**
	 * Columns of the table being written.
	 *
	 * @var array<int, array{label: string, width: float, align: string}>
	 */
	private $columns = array();

	/**
	 * Font mode of the document: latin (single-byte Helvetica) or the key of CJK_FONTS.
	 *
	 * @var string
	 */
	private $mode = 'latin';

	/**
	 * Codes for letters outside Windows-1252: Unicode code point => byte.
	 *
	 * @var array<int, int>
	 */
	private $extra_codes = array();

	/**
	 * Glyph names of those codes: byte => glyph name.
	 *
	 * @var array<int, string>
	 */
	private $differences = array();

	/**
	 * Widths of the Latin glyphs of the CJK font, for characters 32 to 126.
	 *
	 * @var int[]
	 */
	private $cjk_widths = array();

	/**
	 * Finished page content streams.
	 *
	 * @var string[]
	 */
	private $pages = array();

	/**
	 * Content stream of the page being written.
	 *
	 * @var string
	 */
	private $page = '';

	/**
	 * Document number of each finished page, for page numbers per document.
	 *
	 * @var int[]
	 */
	private $page_sections = array();

	/**
	 * Number of the document being written.
	 *
	 * @var int
	 */
	private $section = 0;

	/**
	 * Current vertical position, from the bottom of the page.
	 *
	 * @var float
	 */
	private $y = 0.0;

	/**
	 * Builds a table document on A4 landscape (or portrait).
	 *
	 * @param string   $title      Document title, for example "Payout statement".
	 * @param string   $shop       Shop name.
	 * @param string   $heading    Main heading, for example a carrier and a month.
	 * @param string[] $meta_lines Lines under the heading.
	 * @param array    $columns    Columns: array( label, width in points, align left|right ). Widths should add up
	 *                             to the printable width (761 points landscape, 515 portrait); the last column
	 *                             takes what is left.
	 * @param array    $rows       Rows: array( type => row, cells => string[], bold => bool ) or
	 *                             array( type => group, label => string ).
	 * @param string   $empty      Text shown when there are no rows.
	 * @param string   $footer     Footer text, for example the print time.
	 * @param bool     $landscape  Landscape page.
	 * @param array    $after      Paragraphs after the table: strings, or array( text, bold ).
	 * @return string PDF bytes.
	 */
	public function table( $title, $shop, $heading, array $meta_lines, array $columns, array $rows, $empty, $footer, $landscape = true, array $after = array() ) {
		return $this->documents(
			array(
				array(
					'title'   => $title,
					'shop'    => $shop,
					'heading' => $heading,
					'meta'    => $meta_lines,
					'columns' => $columns,
					'rows'    => $rows,
					'empty'   => $empty,
					'after'   => $after,
				),
			),
			$footer,
			$landscape
		);
	}

	/**
	 * Builds several table documents in one PDF, for example one report per carrier. Each document starts
	 * on a new page and has its own page numbers ("Page 1 of 2").
	 *
	 * @param array[] $docs      Documents, each with title, shop, heading, meta (string[]), columns, rows, empty
	 *                           and after, as in table().
	 * @param string  $footer    Footer text.
	 * @param bool    $landscape Landscape pages.
	 * @return string PDF bytes.
	 */
	public function documents( array $docs, $footer, $landscape = true ) {
		$this->page_w        = $landscape ? self::A4_LONG : self::A4_SHORT;
		$this->page_h        = $landscape ? self::A4_SHORT : self::A4_LONG;
		$this->pages         = array();
		$this->page          = '';
		$this->section       = 0;
		$this->page_sections = array();

		$texts = array( $footer, $this->page_label( 1, 1 ) );
		foreach ( $docs as $doc ) {
			$texts[] = (string) $doc['title'];
			$texts[] = (string) $doc['shop'];
			$texts[] = (string) $doc['heading'];
			$texts[] = (string) $doc['empty'];
			foreach ( (array) $doc['meta'] as $text ) {
				$texts[] = (string) $text;
			}
			foreach ( (array) $doc['columns'] as $column ) {
				$texts[] = (string) $column['label'];
			}
			foreach ( isset( $doc['after'] ) ? (array) $doc['after'] : array() as $paragraph ) {
				$texts[] = is_array( $paragraph ) ? (string) $paragraph[0] : (string) $paragraph;
			}
			foreach ( (array) $doc['rows'] as $row ) {
				$texts = array_merge( $texts, isset( $row['cells'] ) ? array_map( 'strval', $row['cells'] ) : array( (string) $row['label'] ) );
			}
		}
		$this->prepare_fonts( $texts );

		foreach ( array_values( $docs ) as $index => $doc ) {
			// The page of the previous document is finished before the new document starts.
			$this->new_page();
			$this->section = $index;
			$this->document( $doc );
		}
		return $this->output( $footer );
	}

	/**
	 * Writes one document, starting at the top of the current page.
	 *
	 * @param array $doc Document, see documents().
	 * @return void
	 */
	private function document( array $doc ) {
		$columns       = (array) $doc['columns'];
		$this->columns = array();
		$left          = $this->page_w - 2 * self::MARGIN;
		foreach ( array_values( $columns ) as $index => $column ) {
			$width           = $index === count( $columns ) - 1 ? $left : (float) $column['width'];
			$left           -= $width;
			$this->columns[] = array(
				'label' => (string) $column['label'],
				'width' => $width,
				'align' => isset( $column['align'] ) ? $column['align'] : 'left',
				'lines' => isset( $column['lines'] ) ? max( 1, (int) $column['lines'] ) : 3,
			);
		}

		$this->text( self::MARGIN, $this->y, 9, true, $this->upper( (string) $doc['title'] ) );
		$this->text_right( $this->page_w - self::MARGIN, $this->y, 9, false, (string) $doc['shop'] );
		$this->y -= 24;
		$this->text( self::MARGIN, $this->y, 16, true, (string) $doc['heading'] );
		foreach ( (array) $doc['meta'] as $meta ) {
			$this->y -= 14;
			$this->text( self::MARGIN, $this->y, 9.5, false, (string) $meta );
		}
		$this->y -= 10;
		$this->line( self::MARGIN, $this->y, $this->page_w - self::MARGIN, $this->y, 2 );
		$this->y -= 4;

		$rows  = (array) $doc['rows'];
		$after = isset( $doc['after'] ) ? (array) $doc['after'] : array();
		if ( ! $rows ) {
			$this->y -= 16;
			$this->text( self::MARGIN, $this->y, 11, false, (string) $doc['empty'] );
			$this->y -= 8;
			$this->paragraphs( $after );
			return;
		}

		$this->table_header();
		foreach ( $rows as $row ) {
			if ( 'group' === $row['type'] ) {
				$this->ensure_space( 40 );
				$this->y -= 4;
				$this->rect( self::MARGIN, $this->y - 16, $this->page_w - 2 * self::MARGIN, 16, true );
				$this->text( self::MARGIN + 5, $this->y - 11.5, 9.5, true, $row['label'] );
				$this->y -= 16;
				continue;
			}
			$bold    = ! empty( $row['bold'] );
			$wrapped = array();
			$height  = 0;
			foreach ( $this->columns as $index => $column ) {
				$cell              = isset( $row['cells'][ $index ] ) ? (string) $row['cells'][ $index ] : '';
				$wrapped[ $index ] = 'right' === $column['align'] ? array( $this->fit( $cell, 9, $column['width'] - 8 ) ) : array_slice( $this->wrap( $cell, 9, $column['width'] - 8 ), 0, $column['lines'] );
				$height            = max( $height, count( $wrapped[ $index ] ) );
			}
			$height = 8 + 11 * max( 1, $height );
			$this->ensure_space( $height );
			$x = self::MARGIN;
			foreach ( $this->columns as $index => $column ) {
				$y = $this->y - 13;
				foreach ( $wrapped[ $index ] as $text ) {
					if ( 'right' === $column['align'] ) {
						$this->text_right( $x + $column['width'] - 4, $y, 9, $bold, $text );
					} else {
						$this->text( $x + 4, $y, 9, $bold, $text );
					}
					$y -= 11;
				}
				$x += $column['width'];
			}
			$this->y -= $height;
			$this->line( self::MARGIN, $this->y, $this->page_w - self::MARGIN, $this->y, $bold ? 1.2 : 0.4 );
		}
		$this->paragraphs( $after );
	}

	/**
	 * Writes paragraphs below the table, on a new page when they do not fit.
	 *
	 * @param array $after Paragraphs: strings, or array( text, bold ).
	 * @return void
	 */
	private function paragraphs( array $after ) {
		if ( $after ) {
			$this->y -= 8;
		}
		foreach ( $after as $paragraph ) {
			$bold = is_array( $paragraph ) && ! empty( $paragraph[1] );
			$text = is_array( $paragraph ) ? (string) $paragraph[0] : (string) $paragraph;
			foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $part ) {
				$lines = $this->wrap( $part, 9.5, $this->page_w - 2 * self::MARGIN );
				if ( ! $lines ) {
					$this->y -= 6;
					continue;
				}
				foreach ( $lines as $line ) {
					if ( $this->y - 14 < self::MARGIN + 24 ) {
						$this->new_page();
					}
					$this->y -= 13;
					$this->text( self::MARGIN, $this->y, 9.5, $bold, $line );
				}
			}
			$this->y -= 5;
		}
	}

	/**
	 * Starts a new page.
	 *
	 * @return void
	 */
	private function new_page() {
		if ( '' !== $this->page ) {
			$this->pages[]         = $this->page;
			$this->page_sections[] = $this->section;
		}
		$this->page = '';
		$this->y    = $this->page_h - self::MARGIN - 6;
	}

	/**
	 * Breaks the page when the next block does not fit, and repeats the column headings.
	 *
	 * @param float $height Height of the next block.
	 * @return void
	 */
	private function ensure_space( $height ) {
		if ( $this->y - $height < self::MARGIN + 24 ) {
			$this->new_page();
			$this->table_header();
		}
	}

	/**
	 * Column headings.
	 *
	 * @return void
	 */
	private function table_header() {
		$this->y -= 14;
		$x        = self::MARGIN;
		$height   = 1;
		foreach ( $this->columns as $column ) {
			// A long heading ("Commission rate") takes two lines instead of being cut. A long single word
			// (German "Bestellungen") gets a smaller font first, down to 6.5 points, and is cut only then.
			$label = $this->upper( $column['label'] );
			$size  = 7.5;
			do {
				$lines = $this->wrap( $label, $size, ( $column['width'] - 8 ) / 1.06 );
				$cut   = count( $lines ) > 2 || ( false !== strpos( implode( '', $lines ), '...' ) && false === strpos( $label, '...' ) );
				$size -= 0.5;
			} while ( $cut && $size >= 6.5 );
			$size += 0.5;
			if ( count( $lines ) > 2 ) {
				$lines = array( $lines[0], $this->fit( implode( ' ', array_slice( $lines, 1 ) ), $size, ( $column['width'] - 8 ) / 1.06 ) );
			}
			$height = max( $height, count( $lines ) );
			foreach ( $lines as $index => $text ) {
				if ( 'right' === $column['align'] ) {
					$this->text_right( $x + $column['width'] - 4, $this->y - 9 * $index, $size, true, $text );
				} else {
					$this->text( $x + 4, $this->y - 9 * $index, $size, true, $text );
				}
			}
			$x += $column['width'];
		}
		$this->y -= 6 + 9 * ( $height - 1 );
		$this->line( self::MARGIN, $this->y, $this->page_w - self::MARGIN, $this->y, 1.2 );
	}

	/**
	 * Writes text at a position.
	 *
	 * @param float  $x    Left edge.
	 * @param float  $y    Baseline.
	 * @param float  $size Font size.
	 * @param bool   $bold Bold.
	 * @param string $text UTF-8 text.
	 * @return void
	 */
	private function text( $x, $y, $size, $bold, $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return;
		}
		if ( 'latin' === $this->mode ) {
			// Runs of Helvetica text, with arrows and the like from the Symbol font in between.
			$font  = $bold ? 'F2' : 'F1';
			$runs  = '';
			$plain = '';
			foreach ( $this->code_points( $text ) as $code ) {
				if ( isset( self::SYMBOLS[ $code ] ) ) {
					if ( '' !== $plain ) {
						$runs .= sprintf( '/%s %.2F Tf (%s) Tj ', $font, $size, $this->escape( $this->encode_points( $plain ) ) );
						$plain = '';
					}
					$runs .= sprintf( '/F3 %.2F Tf (%s) Tj ', $size, $this->escape( chr( self::SYMBOLS[ $code ][0] ) ) );
					continue;
				}
				$plain .= pack( 'N', $code );
			}
			if ( '' !== $plain ) {
				$runs .= sprintf( '/%s %.2F Tf (%s) Tj ', $font, $size, $this->escape( $this->encode_points( $plain ) ) );
			}
			$this->page .= sprintf( "BT %.2F %.2F Td %sET\n", $x, $y, $runs );
			return;
		}
		// The CJK fonts have no bold weight: bold text is filled and outlined. Letters such as ä, ß or € come
		// from Helvetica, because the CJK fonts draw them full width, which leaves a gap after them.
		$style = $bold ? sprintf( '2 Tr %.2F w 0 G ', $size * 0.03 ) : '0 Tr ';
		$runs  = '';
		$run   = array();
		$latin = null;
		$flush = function () use ( &$runs, &$run, &$latin, $size ) {
			if ( ! $run ) {
				return;
			}
			if ( $latin ) {
				$bytes = '';
				foreach ( $run as $code ) {
					$bytes .= chr( (int) $this->cp1252( $code ) );
				}
				$runs .= sprintf( '/F4 %.2F Tf (%s) Tj ', $size, $this->escape( $bytes ) );
			} else {
				$runs .= sprintf( '/F1 %.2F Tf <%s> Tj ', $size, $this->encode_codes( $run ) );
			}
			$run = array();
		};
		foreach ( $this->code_points( $text ) as $code ) {
			$code = 0x2212 === $code ? 0x2D : $code;
			$is   = $this->cjk_latin( $code );
			if ( null !== $latin && $is !== $latin ) {
				$flush();
			}
			$latin = $is;
			$run[] = $code;
		}
		$flush();
		$this->page .= sprintf( "BT %s%.2F %.2F Td %sET\n", $style, $x, $y, $runs );
	}

	/**
	 * Whether a CJK document draws a character with Helvetica: Latin letters and signs beyond ASCII that
	 * Windows-1252 has, such as ä, ß, €, „ or ±.
	 *
	 * @param int $code Unicode code point.
	 * @return bool
	 */
	private function cjk_latin( $code ) {
		return $code > 0x7F && null !== $this->cp1252( $code ) && ( $code >= 0xA0 || isset( self::CP1252_EXTRA[ $code ] ) );
	}

	/**
	 * Writes text that ends at a position.
	 *
	 * @param float  $right Right edge.
	 * @param float  $y     Baseline.
	 * @param float  $size  Font size.
	 * @param bool   $bold  Bold.
	 * @param string $text  UTF-8 text.
	 * @return void
	 */
	private function text_right( $right, $y, $size, $bold, $text ) {
		$this->text( $right - $this->width( $text, $size, $bold ), $y, $size, $bold, $text );
	}

	/**
	 * Draws a line.
	 *
	 * @param float $x1    Start x.
	 * @param float $y1    Start y.
	 * @param float $x2    End x.
	 * @param float $y2    End y.
	 * @param float $width Line width.
	 * @return void
	 */
	private function line( $x1, $y1, $x2, $y2, $width ) {
		$gray         = $width < 1 ? '0.6' : '0';
		$this->page .= sprintf( "%s G %.2F w %.2F %.2F m %.2F %.2F l S\n", $gray, $width, $x1, $y1, $x2, $y2 );
	}

	/**
	 * Draws a rectangle: a light grey band, or a black outline such as a tick box.
	 *
	 * @param float $x      Left.
	 * @param float $y      Bottom.
	 * @param float $w      Width.
	 * @param float $h      Height.
	 * @param bool  $filled Grey fill instead of an outline.
	 * @return void
	 */
	private function rect( $x, $y, $w, $h, $filled ) {
		if ( $filled ) {
			$this->page .= sprintf( "0.92 g %.2F %.2F %.2F %.2F re f 0 g\n", $x, $y, $w, $h );
		} else {
			$this->page .= sprintf( "0 G 1.2 w %.2F %.2F %.2F %.2F re S\n", $x, $y, $w, $h );
		}
	}

	/**
	 * Width of a text in points.
	 *
	 * @param string $text UTF-8 text.
	 * @param float  $size Font size.
	 * @param bool   $bold Bold.
	 * @return float
	 */
	private function width( $text, $size, $bold = false ) {
		$units = 0;
		foreach ( $this->code_points( $text ) as $code ) {
			$units += $this->char_width( $code );
		}
		return $units * $size / 1000 * ( $bold ? 1.06 : 1 );
	}

	/**
	 * Width of one character in 1/1000 em.
	 *
	 * @param int $code Unicode code point.
	 * @return int
	 */
	private function char_width( $code ) {
		if ( 'latin' !== $this->mode ) {
			if ( 0x2212 === $code ) {
				$code = 0x2D;
			}
			if ( $code >= 32 && $code <= 126 ) {
				return isset( $this->cjk_widths[ $code - 32 ] ) ? $this->cjk_widths[ $code - 32 ] : 500;
			}
			if ( $this->cjk_latin( $code ) ) {
				return $code >= 0xA0 && $code <= 0xFF ? self::LATIN1_WIDTHS[ $code - 0xA0 ] : self::CP1252_EXTRA[ $code ][1];
			}
			return 1000;
		}
		if ( $code >= 32 && $code <= 126 ) {
			return self::WIDTHS[ $code - 32 ];
		}
		if ( $code >= 0xA0 && $code <= 0xFF ) {
			return self::LATIN1_WIDTHS[ $code - 0xA0 ];
		}
		if ( isset( self::CP1252_EXTRA[ $code ] ) ) {
			return self::CP1252_EXTRA[ $code ][1];
		}
		if ( isset( self::SYMBOLS[ $code ] ) ) {
			return self::SYMBOLS[ $code ][1];
		}
		if ( isset( self::HELVETICA_EXTRA[ $code ] ) ) {
			return self::HELVETICA_EXTRA[ $code ][1];
		}
		if ( $code >= 0x100 && $code <= 0x17F ) {
			// Accented letters are about as wide as their base letter, which starts the glyph name.
			$name = $this->glyph_name( $code );
			$base = 'dotlessi' === $name ? 'i' : $name[0];
			return self::WIDTHS[ ord( $base ) - 32 ];
		}
		return 556;
	}

	/**
	 * Unicode code points of a text. Line breaks and tabs become spaces.
	 *
	 * @param string $text UTF-8 text.
	 * @return int[]
	 */
	private function code_points( $text ) {
		$text  = str_replace( array( "\r", "\n", "\t" ), ' ', (string) $text );
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( false === $chars ) {
			// Not valid UTF-8: keep the ASCII characters.
			$chars = str_split( (string) preg_replace( '/[^\x20-\x7E]/', '?', $text ) );
		}
		$codes = array();
		foreach ( $chars as $char ) {
			$bytes = array_values( unpack( 'C*', $char ) );
			if ( $bytes[0] < 0x80 ) {
				$codes[] = $bytes[0];
			} elseif ( $bytes[0] < 0xE0 ) {
				$codes[] = ( ( $bytes[0] & 0x1F ) << 6 ) | ( $bytes[1] & 0x3F );
			} elseif ( $bytes[0] < 0xF0 ) {
				$codes[] = ( ( $bytes[0] & 0x0F ) << 12 ) | ( ( $bytes[1] & 0x3F ) << 6 ) | ( $bytes[2] & 0x3F );
			} else {
				$codes[] = ( ( $bytes[0] & 0x07 ) << 18 ) | ( ( $bytes[1] & 0x3F ) << 12 ) | ( ( $bytes[2] & 0x3F ) << 6 ) | ( $bytes[3] & 0x3F );
			}
		}
		return $codes;
	}

	/**
	 * Whether a code point is Chinese, Japanese or Korean script.
	 *
	 * @param int $code Unicode code point.
	 * @return bool
	 */
	private static function is_cjk( $code ) {
		return ( $code >= 0x1100 && $code <= 0x11FF ) || ( $code >= 0x2E80 && $code <= 0x9FFF ) || ( $code >= 0xAC00 && $code <= 0xD7AF ) || ( $code >= 0xF900 && $code <= 0xFAFF ) || ( $code >= 0xFE30 && $code <= 0xFE4F ) || ( $code >= 0xFF00 && $code <= 0xFFEF ) || ( $code >= 0x20000 && $code <= 0x2FFFF );
	}

	/**
	 * Chooses the fonts for all texts of the document.
	 *
	 * @param string[] $texts Every text the document shows.
	 * @return void
	 */
	private function prepare_fonts( array $texts ) {
		$codes = array();
		foreach ( $texts as $text ) {
			$text = (string) $text;
			foreach ( array_merge( $this->code_points( $text ), $this->code_points( $this->upper( $text ) ) ) as $code ) {
				$codes[ $code ] = true;
			}
		}
		ksort( $codes );

		$kana   = false;
		$hangul = false;
		$cjk    = false;
		foreach ( array_keys( $codes ) as $code ) {
			$cjk    = $cjk || self::is_cjk( $code );
			$kana   = $kana || ( $code >= 0x3040 && $code <= 0x30FF );
			$hangul = $hangul || ( $code >= 0xAC00 && $code <= 0xD7AF ) || ( $code >= 0x1100 && $code <= 0x11FF ) || ( $code >= 0x3130 && $code <= 0x318F );
		}
		if ( $cjk ) {
			$locale = function_exists( 'determine_locale' ) ? (string) determine_locale() : '';
			if ( $kana || ( ! $hangul && 0 === strpos( $locale, 'ja' ) ) ) {
				$this->mode = 'Japan1';
			} elseif ( $hangul || 0 === strpos( $locale, 'ko' ) ) {
				$this->mode = 'Korea1';
			} elseif ( in_array( $locale, array( 'zh_TW', 'zh_HK', 'zh_MO' ), true ) ) {
				$this->mode = 'CNS1';
			} else {
				$this->mode = 'GB1';
			}
			$widths           = self::CJK_FONTS[ $this->mode ][4];
			$this->cjk_widths = '' === $widths ? array() : array_map( 'intval', explode( ' ', $widths ) );
			return;
		}

		// Letters outside Windows-1252 take codes the document does not use otherwise.
		$used   = array();
		$extras = array();
		foreach ( array_keys( $codes ) as $code ) {
			$byte = $this->cp1252( $code );
			if ( null !== $byte ) {
				$used[ $byte ] = true;
			} elseif ( $code > 0x7F && ! isset( self::SYMBOLS[ $code ] ) ) {
				$extras[] = $code;
			}
		}
		$free = array();
		for ( $byte = 0x80; $byte <= 0xFF; $byte++ ) {
			if ( ! isset( $used[ $byte ] ) && 0xA0 !== $byte && 0xAD !== $byte ) {
				$free[] = $byte;
			}
		}
		foreach ( $extras as $code ) {
			if ( ! $free ) {
				break;
			}
			$byte                       = array_shift( $free );
			$this->extra_codes[ $code ] = $byte;
			$this->differences[ $byte ] = $this->glyph_name( $code );
		}
	}

	/**
	 * Windows-1252 byte of a code point, or null.
	 *
	 * @param int $code Unicode code point.
	 * @return int|null
	 */
	private function cp1252( $code ) {
		if ( $code < 0x80 || ( $code >= 0xA0 && $code <= 0xFF ) ) {
			return $code;
		}
		return isset( self::CP1252_EXTRA[ $code ] ) ? self::CP1252_EXTRA[ $code ][0] : null;
	}

	/**
	 * PostScript glyph name of a code point.
	 *
	 * @param int $code Unicode code point.
	 * @return string
	 */
	private function glyph_name( $code ) {
		if ( isset( self::HELVETICA_EXTRA[ $code ] ) ) {
			return self::HELVETICA_EXTRA[ $code ][0];
		}
		if ( $code >= 0x100 && $code <= 0x17F ) {
			$names = explode( ' ', self::LATIN_EXT_A );
			return $names[ $code - 0x100 ];
		}
		return sprintf( $code > 0xFFFF ? 'u%05X' : 'uni%04X', $code );
	}

	/**
	 * Footer page label.
	 *
	 * @param int $page  Page number.
	 * @param int $total Number of pages.
	 * @return string
	 */
	private function page_label( $page, $total ) {
		/* translators: 1: page number, 2: number of pages. */
		return sprintf( __( 'Page %1$d of %2$d', 'swiftswoop-product-data-health-check' ), $page, $total );
	}

	/**
	 * Splits a text into lines no wider than a width.
	 *
	 * @param string $text  UTF-8 text.
	 * @param float  $size  Font size.
	 * @param float  $max   Width in points.
	 * @return string[]
	 */
	private function wrap( $text, $size, $max ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return array();
		}
		// Line breaks in the text start a new line.
		if ( false !== strpos( $text, "\n" ) ) {
			$lines = array();
			foreach ( explode( "\n", $text ) as $paragraph ) {
				$lines = array_merge( $lines, $this->wrap( $paragraph, $size, $max ) );
			}
			return $lines;
		}
		// A number stays on one line with its percent or currency sign.
		$text    = (string) preg_replace( '/(?<=\d) (?=[%€$£¥])|(?<=[€$£¥]) (?=[\d−-])/u', "\u{00A0}", $text );
		$lines   = array();
		$current = '';
		// Chinese and Japanese have no spaces between words: there a line may break after any character.
		$tokens = array();
		foreach ( preg_split( '/[ \t\r\n]+/', $text ) as $index => $word ) {
			$parts = 'latin' === $this->mode ? array( $word ) : (array) preg_split( '/(?<=[\x{2E80}-\x{9FFF}\x{F900}-\x{FAFF}\x{FF00}-\x{FFEF}])|(?=[\x{2E80}-\x{9FFF}\x{F900}-\x{FAFF}\x{FF00}-\x{FFEF}])/u', $word, -1, PREG_SPLIT_NO_EMPTY );
			foreach ( $parts as $position => $part ) {
				$tokens[] = array( $part, $index > 0 && 0 === $position );
			}
		}
		foreach ( $tokens as $token ) {
			list( $word, $space ) = $token;
			$candidate            = '' === $current ? $word : $current . ( $space ? ' ' : '' ) . $word;
			if ( '' === $current || $this->width( $candidate, $size ) <= $max ) {
				$current = $candidate;
			} else {
				$lines[] = $current;
				$current = $word;
			}
			// A single word wider than the column is cut.
			if ( $this->width( $current, $size ) > $max ) {
				$current = $this->fit( $current, $size, $max );
			}
		}
		$lines[] = $current;
		return $lines;
	}

	/**
	 * Shortens a text with an ellipsis until it fits a width.
	 *
	 * @param string $text UTF-8 text.
	 * @param float  $size Font size.
	 * @param float  $max  Width in points.
	 * @return string
	 */
	private function fit( $text, $size, $max ) {
		$text = (string) $text;
		if ( $this->width( $text, $size ) <= $max ) {
			return $text;
		}
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		while ( $chars && $this->width( implode( '', $chars ) . '...', $size ) > $max ) {
			array_pop( $chars );
		}
		return implode( '', $chars ) . '...';
	}

	/**
	 * Upper case, multibyte safe.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function upper( $text ) {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( (string) $text, 'UTF-8' ) : strtoupper( (string) $text );
	}

	/**
	 * Encodes UTF-8 text for the document's font: single bytes for Helvetica, or hex UCS-2 for a CJK font.
	 * Characters the font cannot show become a question mark.
	 *
	 * @param string $text UTF-8 text.
	 * @return string
	 */
	private function encode( $text ) {
		return $this->encode_codes( $this->code_points( $text ) );
	}

	/**
	 * Encodes code points packed as 32-bit big-endian numbers.
	 *
	 * @param string $packed Packed code points.
	 * @return string
	 */
	private function encode_points( $packed ) {
		return $this->encode_codes( array_values( unpack( 'N*', $packed ) ) );
	}

	/**
	 * Encodes code points for the current fonts.
	 *
	 * @param int[] $codes Unicode code points.
	 * @return string
	 */
	private function encode_codes( array $codes ) {
		$out = '';
		foreach ( $codes as $code ) {
			if ( 'latin' !== $this->mode ) {
				$out .= $code <= 0xFFFF ? sprintf( '%04X', $code ) : '003F';
				continue;
			}
			$byte = $this->cp1252( $code );
			if ( null === $byte ) {
				$byte = isset( $this->extra_codes[ $code ] ) ? $this->extra_codes[ $code ] : 0x3F;
			}
			$out .= chr( $byte );
		}
		return $out;
	}

	/**
	 * Escapes a string for a PDF literal.
	 *
	 * @param string $text Encoded text.
	 * @return string
	 */
	private function escape( $text ) {
		return str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $text );
	}

	/**
	 * Font objects from number 3: the regular and bold fonts and, for CJK text, the descendant font and its descriptor.
	 *
	 * @return array<int, string>
	 */
	private function font_objects() {
		if ( 'latin' === $this->mode ) {
			$encoding = '/WinAnsiEncoding';
			if ( $this->differences ) {
				$list = '';
				foreach ( $this->differences as $byte => $name ) {
					$list .= ' ' . $byte . ' /' . $name;
				}
				$encoding = '<< /Type /Encoding /BaseEncoding /WinAnsiEncoding /Differences [' . ltrim( $list ) . '] >>';
			}
			return array(
				3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding ' . $encoding . ' >>',
				4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding ' . $encoding . ' >>',
				5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Symbol >>',
			);
		}
		list( $name, $cmap, $ordering, $supplement ) = self::CJK_FONTS[ $this->mode ];
		$widths = $this->cjk_widths ? ' /W [1 [' . implode( ' ', $this->cjk_widths ) . ']]' : ' /W [1 95 500]';
		$type0  = '<< /Type /Font /Subtype /Type0 /BaseFont /' . $name . ' /Encoding /' . $cmap . ' /DescendantFonts [5 0 R] >>';
		return array(
			3 => $type0,
			4 => $type0,
			5 => '<< /Type /Font /Subtype /CIDFontType0 /BaseFont /' . $name . ' /CIDSystemInfo << /Registry (Adobe) /Ordering (' . $ordering . ') /Supplement ' . $supplement . ' >> /FontDescriptor 6 0 R /DW 1000' . $widths . ' >>',
			6 => '<< /Type /FontDescriptor /FontName /' . $name . ' /Flags 6 /FontBBox [-200 -300 1200 1100] /ItalicAngle 0 /Ascent 880 /Descent -120 /CapHeight 740 /StemV 80 >>',
			7 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
		);
	}

	/**
	 * Adds footers and assembles the file.
	 *
	 * @param string $footer Footer text.
	 * @return string
	 */
	private function output( $footer ) {
		$this->pages[]         = $this->page;
		$this->page_sections[] = $this->section;
		$this->page            = '';
		$total                 = count( $this->pages );
		$counts                = array_count_values( $this->page_sections );
		$seen                  = array();

		$objects = array( 1 => '<< /Type /Catalog /Pages 2 0 R >>' ) + $this->font_objects();
		$kids    = array();
		$number  = max( array_keys( $objects ) ) + 1;
		$fonts   = '/F1 3 0 R /F2 4 0 R' . ( 'latin' === $this->mode ? ' /F3 5 0 R' : ' /F4 7 0 R' );
		foreach ( $this->pages as $index => $content ) {
			$this->page = '';
			$this->line( self::MARGIN, self::MARGIN + 4, $this->page_w - self::MARGIN, self::MARGIN + 4, 0.5 );
			$this->text( self::MARGIN, self::MARGIN - 8, 8, false, $footer );
			$section          = $this->page_sections[ $index ];
			$seen[ $section ] = isset( $seen[ $section ] ) ? $seen[ $section ] + 1 : 1;
			$this->text_right( $this->page_w - self::MARGIN, self::MARGIN - 8, 8, false, $this->page_label( $seen[ $section ], $counts[ $section ] ) );
			$stream = $content . $this->page;

			$filter = '';
			if ( function_exists( 'gzcompress' ) ) {
				$stream = gzcompress( $stream );
				$filter = ' /Filter /FlateDecode';
			}
			$objects[ $number ]     = sprintf( '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << %s >> >> /Contents %d 0 R >>', $this->page_w, $this->page_h, $fonts, $number + 1 );
			$objects[ $number + 1 ] = '<< /Length ' . strlen( $stream ) . $filter . " >>\nstream\n" . $stream . "\nendstream";
			$kids[]                 = $number . ' 0 R';
			$number                += 2;
		}
		$objects[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $total . ' >>';
		ksort( $objects );

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $objects as $id => $body ) {
			$offsets[ $id ] = strlen( $pdf );
			$pdf           .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= 'xref' . "\n0 " . ( $number ) . "\n0000000000 65535 f \n";
		for ( $id = 1; $id < $number; $id++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $id ] );
		}
		$pdf .= 'trailer' . "\n<< /Size " . $number . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
		return $pdf;
	}
}

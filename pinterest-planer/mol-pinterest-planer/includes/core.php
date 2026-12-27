<?php
/**
 * Kernfunktionen ohne WordPress-Abhängigkeit (testbar per Kommandozeile).
 * Etsy-Export-CSV -> Pinterest-Bulk-CSV.
 */

if ( ! function_exists( 'molp_clean' ) ) {

	/** Entfernt den Namen des Lehrers aus Pin-Titeln (Schreibregel). */
	function molp_strip_teacher( $text ) {
		$text = preg_replace( '/\b(Zen Master\s+)?Thich\s+Nh[aấ]t\s+H[aạ]nh\b[\'’]?s?/iu', '', $text );
		$text = preg_replace( '/\b(in the style of|style of|by|of|from|quote)\s+(Zen Master|Master|Zen)?\s*$/iu', '', trim( $text, " \t-–—|,:" ) );
		$text = preg_replace( '/\b(in the style of|style of|by|of|from)\s+(Zen Master|Master)\b/iu', '', $text );
		$text = preg_replace( '/\s{2,}/u', ' ', $text );
		return trim( $text, " \t-–—|,:" );
	}

	function molp_clean( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( $text );
	}

	function molp_cut( $text, $max ) {
		if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $max - 1, 'UTF-8' );
		$sp  = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		if ( $sp !== false && $sp > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $sp, 'UTF-8' );
		}
		return rtrim( $cut, " ,;:-" ) . '…';
	}

	/** Standard-Textbausteine. {title} wird eingesetzt. Reihum verwendet. */
	function molp_default_templates() {
		return array(
			"{title}. Painted by hand by me, in homage to the art of my teacher, Zen Master Thich Nhat Hanh. A quiet reminder for your home, your desk or a gift to someone you love.",
			"Hand-painted calligraphy by me, in homage to the art of my teacher, Zen Master Thich Nhat Hanh: {title}. Bring a moment of calm and mindfulness into your day.",
			"{title}. Every brushstroke is painted by me in homage to my teacher, Zen Master Thich Nhat Hanh. Find it as a print, gift or digital download in my Etsy shop.",
		);
	}

	/** Etsy-Export-CSV einlesen. Spalten werden anhand ihrer Namen erkannt. */
	function molp_parse_csv_file( $path ) {
		$fh = fopen( $path, 'r' );
		if ( ! $fh ) {
			return array( 'error' => 'Datei nicht lesbar.', 'rows' => array() );
		}
		$first = fgets( $fh );
		rewind( $fh );
		$delim = ( substr_count( $first, ';' ) > substr_count( $first, ',' ) ) ? ';' : ',';
		$head  = fgetcsv( $fh, 0, $delim );
		if ( ! $head ) {
			return array( 'error' => 'Keine Kopfzeile gefunden.', 'rows' => array() );
		}
		$head[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $head[0] );
		$map     = array();
		foreach ( $head as $i => $h ) {
			$map[ strtoupper( trim( $h ) ) ] = $i;
		}
		if ( ! isset( $map['TITLE'] ) ) {
			return array( 'error' => 'Spalte TITLE fehlt – ist das der Etsy-Export „Angebote“?', 'rows' => array() );
		}
		$get  = function ( $row, $names ) use ( $map ) {
			foreach ( (array) $names as $n ) {
				if ( isset( $map[ $n ] ) && isset( $row[ $map[ $n ] ] ) && $row[ $map[ $n ] ] !== '' ) {
					return trim( $row[ $map[ $n ] ] );
				}
			}
			return '';
		};
		$rows = array();
		while ( ( $r = fgetcsv( $fh, 0, $delim ) ) !== false ) {
			if ( count( $r ) < 2 ) {
				continue;
			}
			$images = array();
			for ( $k = 1; $k <= 10; $k++ ) {
				$u = $get( $r, 'IMAGE' . $k );
				if ( $u !== '' ) {
					$images[] = $u;
				}
			}
			$rows[] = array(
				'title'  => $get( $r, 'TITLE' ),
				'tags'   => $get( $r, 'TAGS' ),
				'id'     => $get( $r, array( 'LISTING_ID', 'LISTING ID', 'ID' ) ),
				'url'    => $get( $r, array( 'URL', 'LISTING_URL', 'LINK' ) ),
				'images' => $images,
			);
		}
		fclose( $fh );
		return array( 'error' => '', 'rows' => $rows );
	}

	/**
	 * Pins bauen.
	 * $o: board, shop_url, per_day, start (Y-m-d), hour (0-23), max, images_per_listing, templates[]
	 */
	function molp_build_pins( $rows, $o ) {
		$o = array_merge(
			array(
				'board' => '', 'shop_url' => '', 'per_day' => 6, 'start' => date( 'Y-m-d', time() + 86400 ),
				'hour' => 9, 'max' => 200, 'images_per_listing' => 1, 'templates' => molp_default_templates(),
			),
			$o
		);
		$tpl   = $o['templates'] ? $o['templates'] : molp_default_templates();
		$pins  = array();
		$n     = 0;
		$slots = max( 1, (int) $o['per_day'] );
		// Pins pro Tag gleichmäßig über 10 Stunden verteilen, ab $hour.
		foreach ( $rows as $row ) {
			$imgs = array_slice( $row['images'], 0, max( 1, (int) $o['images_per_listing'] ) );
			foreach ( $imgs as $ii => $img ) {
				if ( count( $pins ) >= (int) $o['max'] ) {
					break 2;
				}
				$title = molp_strip_teacher( molp_clean( $row['title'] ) );
				$link  = $row['url'];
				if ( $link === '' && $row['id'] !== '' ) {
					$link = 'https://www.etsy.com/listing/' . $row['id'];
				}
				$warn = array();
				if ( $link === '' ) {
					$link   = $o['shop_url'];
					$warn[] = 'Link zum Angebot fehlt (Shop-Link verwendet)';
				}
				$day   = intdiv( $n, $slots );
				$slot  = $n % $slots;
				$min   = $slots > 1 ? (int) round( $slot * 600 / $slots ) : 0;
				$ts    = strtotime( $o['start'] . ' ' . sprintf( '%02d:00:00', (int) $o['hour'] ) . ' +' . $day . ' day +' . $min . ' minute' );
				$desc  = str_replace( '{title}', $title, $tpl[ $n % count( $tpl ) ] );
				$kw    = array_filter( array_map( 'trim', explode( ',', $row['tags'] ) ) );
				$kw    = array_map( 'molp_strip_teacher', $kw );
				$kw    = array_slice( array_filter( $kw ), 0, 10 );
				if ( mb_strlen( $title, 'UTF-8' ) > 100 ) {
					$warn[] = 'Titel gekürzt';
				}
				if ( mb_strlen( $desc, 'UTF-8' ) > 500 ) {
					$warn[] = 'Beschreibung gekürzt';
				}
				if ( ! preg_match( '#^https?://#', $img ) ) {
					$warn[] = 'Bild-URL ungültig';
				}
				$pins[] = array(
					'Title'           => molp_cut( $title, 100 ),
					'Media URL'       => $img,
					'Pinterest board' => $o['board'],
					'Description'     => molp_cut( $desc, 500 ),
					'Link'            => $link,
					'Publish date'    => date( 'Y-m-d\TH:i:s', $ts ),
					'Keywords'        => implode( ',', $kw ),
					'_warn'           => implode( '; ', $warn ),
				);
				$n++;
			}
		}
		return $pins;
	}

	function molp_pins_to_csv( $pins ) {
		$cols = array( 'Title', 'Media URL', 'Pinterest board', 'Description', 'Link', 'Publish date', 'Keywords' );
		$fh   = fopen( 'php://temp', 'w+' );
		fwrite( $fh, "\xEF\xBB\xBF" );
		fputcsv( $fh, $cols );
		foreach ( $pins as $p ) {
			$line = array();
			foreach ( $cols as $c ) {
				$line[] = $p[ $c ];
			}
			fputcsv( $fh, $line );
		}
		rewind( $fh );
		$out = stream_get_contents( $fh );
		fclose( $fh );
		return $out;
	}
}

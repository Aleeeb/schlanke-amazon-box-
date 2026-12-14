<?php
/**
 * SEO-Ampel und GEO-Check: eine Seite im Admin (Einstellungen > SEO-Ampel).
 * Prüft nur lesend. Die Prüfung läuft auf Knopfdruck, das Ergebnis bleibt gespeichert.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anteil (0 bis 1) in eine Ampelfarbe übersetzen.
 *
 * @param float $anteil Anteil guter Fälle.
 * @param float $gruen  Ab hier grün.
 * @param float $gelb   Ab hier gelb.
 * @return string gruen, gelb oder rot
 */
function ab_seo_ampel_farbe( $anteil, $gruen = 0.9, $gelb = 0.6 ) {
	if ( $anteil >= $gruen ) {
		return 'gruen';
	}
	return $anteil >= $gelb ? 'gelb' : 'rot';
}

/**
 * Klartext ohne Tags.
 *
 * @param string $html HTML.
 * @return string
 */
function ab_seo_ampel_text( $html ) {
	$t = html_entity_decode( strip_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $t ) );
}

/**
 * Ein Eintrag der Ergebnisliste.
 *
 * @param string $gruppe  seo oder geo.
 * @param string $titel   Name der Prüfung.
 * @param string $farbe   gruen, gelb, rot.
 * @param string $text    Befund in einem Satz.
 * @param string $tipp    Was zu tun ist (nur bei gelb/rot).
 * @param array  $liste   Betroffene Seiten: array( titel, url ).
 * @return array
 */
function ab_seo_ampel_eintrag( $gruppe, $titel, $farbe, $text, $tipp = '', $liste = array() ) {
	return array(
		'gruppe' => $gruppe,
		'titel'  => $titel,
		'farbe'  => $farbe,
		'text'   => $text,
		'tipp'   => 'gruen' === $farbe ? '' : $tipp,
		'liste'  => array_slice( $liste, 0, 15 ),
	);
}

/**
 * Eigenschaften eines Beitrags aus seinem Inhalt (rein rechnerisch, ohne WordPress).
 *
 * @param string $html Inhalt.
 * @return array
 */
function ab_seo_ampel_inhalt_analysieren( $html ) {
	$html  = (string) $html;
	$text  = ab_seo_ampel_text( $html );
	$bilder_gesamt = 0;
	$bilder_ohne   = 0;
	if ( preg_match_all( '~<img\b[^>]*>~i', $html, $b ) ) {
		foreach ( $b[0] as $tag ) {
			++$bilder_gesamt;
			if ( ! preg_match( '~\balt\s*=\s*("([^"]*)"|\'([^\']*)\')~i', $tag, $a ) || '' === trim( $a[2] . ( isset( $a[3] ) ? $a[3] : '' ) ) ) {
				++$bilder_ohne;
			}
		}
	}
	$links = array();
	if ( preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']~i', $html, $l ) ) {
		$links = $l[1];
	}
	$erster = '';
	$davor  = $html;
	if ( preg_match( '~<h[1-6]\b~i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		$davor = substr( $html, 0, $m[0][1] );
	}
	if ( preg_match_all( '~<p\b[^>]*>(.*?)</p>~is', $davor, $ps ) ) {
		foreach ( $ps[1] as $p ) {
			$t = ab_seo_ampel_text( $p );
			if ( mb_strlen( $t ) >= 40 ) {
				$erster = $t;
				break;
			}
		}
	}
	$fragen = 0;
	if ( preg_match_all( '~<h[23]\b[^>]*>(.*?)</h[23]>~is', $html, $h ) ) {
		foreach ( $h[1] as $ueb ) {
			if ( '?' === substr( ab_seo_ampel_text( $ueb ), -1 ) ) {
				++$fragen;
			}
		}
	}
	return array(
		'woerter'      => preg_match_all( '/\p{L}[\p{L}\p{N}\'’-]*/u', $text ),
		'h1'           => preg_match_all( '~<h1\b~i', $html ),
		'h2'           => preg_match_all( '~<h2\b~i', $html ),
		'ueberspringt' => (bool) preg_match( '~<h2\b.*?<h4\b~is', preg_replace( '~<h3\b.*?</h3>~is', '', $html ) ),
		'bilder'       => $bilder_gesamt,
		'bilder_ohne'  => $bilder_ohne,
		'links'        => $links,
		'erster'       => $erster,
		'kurz_gesagt'  => (bool) preg_match( '~(Kurz gesagt|In short|TL;DR)~iu', mb_substr( $text, 0, 800 ) ),
		'fragen'       => $fragen,
		'faq'          => function_exists( 'ab_seo_faq_aus_html' ) ? count( ab_seo_faq_aus_html( $html ) ) : 0,
		'quellen'      => function_exists( 'ab_seo_quellen_aus_html' ) ? count( ab_seo_quellen_aus_html( $html ) ) : 0,
	);
}

/**
 * Pfad einer internen Adresse, sonst leer.
 *
 * @param string $href Adresse.
 * @param string $host Eigener Host ohne www.
 * @return string
 */
function ab_seo_ampel_intern( $href, $host ) {
	$href = trim( (string) $href );
	if ( '' === $href || '#' === $href[0] || preg_match( '~^(mailto|tel|javascript):~i', $href ) ) {
		return '';
	}
	$teile = parse_url( $href );
	if ( ! empty( $teile['host'] ) && preg_replace( '/^www\./', '', strtolower( $teile['host'] ) ) !== $host ) {
		return '';
	}
	$pfad = isset( $teile['path'] ) ? $teile['path'] : '/';
	return '/' . trim( $pfad, '/' );
}

/**
 * robots.txt prüfen.
 *
 * @param string $text Inhalt.
 * @return array sitemap (bool), alles_gesperrt (bool), crawl_delay (int), ki_gesperrt (Liste)
 */
function ab_seo_ampel_robots_pruefen( $text ) {
	$gruppen = array();
	$aktuell = array();
	$neu     = true;
	$sitemap = false;
	$delay   = 0;
	$css_js  = false;
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $zeile ) {
		$zeile = trim( preg_replace( '/#.*/', '', $zeile ) );
		if ( '' === $zeile || false === strpos( $zeile, ':' ) ) {
			continue;
		}
		list( $k, $w ) = array_map( 'trim', explode( ':', $zeile, 2 ) );
		$k = strtolower( $k );
		if ( 'sitemap' === $k ) {
			$sitemap = true;
		} elseif ( 'user-agent' === $k ) {
			if ( ! $neu ) {
				$aktuell = array();
			}
			$aktuell[] = strtolower( $w );
			$neu       = true;
		} else {
			$neu = false;
			foreach ( $aktuell as $ua ) {
				if ( 'disallow' === $k && '/' === $w ) {
					$gruppen[ $ua ] = true;
				}
				if ( 'crawl-delay' === $k && '*' === $ua ) {
					$delay = (int) $w;
				}
				if ( 'disallow' === $k && '*' === $ua && ( 0 === strpos( $w, '/wp-includes' ) || 0 === strpos( $w, '/wp-content' ) ) ) {
					$css_js = true;
				}
			}
		}
	}
	$ki = array();
	foreach ( array( 'GPTBot', 'OAI-SearchBot', 'ClaudeBot', 'PerplexityBot', 'Google-Extended' ) as $bot ) {
		if ( ! empty( $gruppen[ strtolower( $bot ) ] ) ) {
			$ki[] = $bot;
		}
	}
	return array(
		'sitemap'        => $sitemap,
		'alles_gesperrt' => ! empty( $gruppen['*'] ),
		'crawl_delay'    => $delay,
		'ki_gesperrt'    => $ki,
		'css_js'         => $css_js,
	);
}

/**
 * Die ausgelieferte HTML-Seite prüfen (Titel, Beschreibung, Canonical, H1, Schema ...).
 *
 * @param string $html     HTML.
 * @param string $erwartet Adresse, die der Canonical haben soll.
 * @param string $header   Wert des X-Robots-Tag-Headers.
 * @return array
 */
function ab_seo_ampel_html_pruefen( $html, $erwartet, $header = '' ) {
	$html = (string) $html;
	$r    = array(
		'titel'     => '',
		'beschr'    => '',
		'canonical' => '',
		'h1'        => preg_match_all( '~<h1\b~i', $html ),
		'noindex'   => false !== stripos( $header, 'noindex' ),
		'og_bild'   => (bool) preg_match( '~<meta[^>]+property=["\']og:image["\']~i', $html ),
		'lang'      => (bool) preg_match( '~<html[^>]+\blang=~i', $html ),
		'typen'     => array(),
	);
	if ( preg_match( '~<title[^>]*>(.*?)</title>~is', $html, $m ) ) {
		$r['titel'] = ab_seo_ampel_text( $m[1] );
	}
	if ( preg_match( '~<meta[^>]+name=["\']description["\'][^>]*content=["\']([^"\']*)["\']~i', $html, $m ) ) {
		$r['beschr'] = ab_seo_ampel_text( $m[1] );
	}
	if ( preg_match( '~<link[^>]+rel=["\']canonical["\'][^>]*href=["\']([^"\']+)["\']~i', $html, $m ) ) {
		$r['canonical'] = html_entity_decode( $m[1] );
	}
	if ( preg_match_all( '~<meta[^>]+name=["\']robots["\'][^>]*content=["\']([^"\']*)["\']~i', $html, $m ) ) {
		foreach ( $m[1] as $c ) {
			if ( false !== stripos( $c, 'noindex' ) ) {
				$r['noindex'] = true;
			}
		}
	}
	$r['canonical_ok'] = '' !== $r['canonical'] && rtrim( $r['canonical'], '/' ) === rtrim( $erwartet, '/' );
	if ( preg_match_all( '~<script[^>]+application/ld\+json[^>]*>(.*?)</script>~is', $html, $m ) ) {
		foreach ( $m[1] as $json ) {
			$d = json_decode( $json, true );
			if ( ! is_array( $d ) ) {
				continue;
			}
			$knoten = isset( $d['@graph'] ) ? $d['@graph'] : array( $d );
			foreach ( $knoten as $k ) {
				if ( isset( $k['@type'] ) ) {
					foreach ( (array) $k['@type'] as $t ) {
						$r['typen'][ $t ] = true;
					}
				}
			}
		}
	}
	$r['typen'] = array_keys( $r['typen'] );
	return $r;
}

/**
 * Zeigt die Seite ein „Aktualisiert“-Datum an (Text oder zweites Zeitelement mit anderem Datum)?
 *
 * @param string $html Seitenquelltext eines Artikels.
 * @return bool
 */
function ab_seo_ampel_datum_sichtbar( $html ) {
	$sichtbar = preg_replace( '~<(script|style|head)\b.*?</\1>~is', '', (string) $html );
	$text     = html_entity_decode( strip_tags( $sichtbar ), ENT_QUOTES, 'UTF-8' );
	if ( preg_match( '~\b(aktualisiert|zuletzt geändert|überarbeitet|updated|last modified|actualizado|actualizada|mis à jour|modifié)\b~iu', $text ) ) {
		return true;
	}
	return (bool) preg_match( '~<time\b[^>]*class="[^"]*\b(updated|modified|entry-modified)\b[^"]*"~i', $sichtbar );
}

/**
 * Adresse laden (nur die eigene Seite).
 *
 * @param string $url Adresse.
 * @return array code, body, header
 */
function ab_seo_ampel_laden( $url ) {
	$a = wp_remote_get(
		$url,
		array(
			'timeout'     => 12,
			'redirection' => 3,
			'user-agent'  => '1AB-SEO-Ampel',
		)
	);
	if ( is_wp_error( $a ) ) {
		return array( 'code' => 0, 'body' => '', 'header' => '' );
	}
	return array(
		'code'   => (int) wp_remote_retrieve_response_code( $a ),
		'body'   => (string) wp_remote_retrieve_body( $a ),
		'header' => (string) wp_remote_retrieve_header( $a, 'x-robots-tag' ),
	);
}

/**
 * Alle Prüfungen durchführen.
 *
 * @return array Ergebnis mit zeit und eintraege.
 */
function ab_seo_ampel_pruefen() {
	$e      = array();
	$p      = ab_seo_profil();
	$host   = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$name   = $p['name'];
	$beitr  = get_posts(
		array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => 'publish',
			'posts_per_page' => 1000,
			'no_found_rows'  => true,
		)
	);
	$anzahl = count( $beitr );
	$d      = array();
	$ziele  = array();
	foreach ( $beitr as $s ) {
		$a                = ab_seo_ampel_inhalt_analysieren( $s->post_content );
		$hand_t           = trim( (string) get_post_meta( $s->ID, '_ab_seo_titel', true ) );
		$hand_b           = trim( (string) get_post_meta( $s->ID, '_ab_seo_beschr', true ) );
		$a['titel']       = '' !== $hand_t ? $hand_t : wp_strip_all_tags( get_the_title( $s ) ) . ' ' . ab_seo_trenner() . ' ' . $name;
		$a['beschr']      = '' !== $hand_b ? $hand_b : ( '' !== trim( (string) $s->post_excerpt ) ? ab_seo_ampel_text( $s->post_excerpt ) : $a['erster'] );
		$a['eigene']      = '' !== $hand_b || '' !== trim( (string) $s->post_excerpt );
		$a['s']           = array( wp_strip_all_tags( get_the_title( $s ) ), get_permalink( $s ) );
		$a['edit']        = get_edit_post_link( $s->ID, 'raw' );
		$a['alt_tage']    = ( time() - strtotime( $s->post_modified_gmt . ' UTC' ) ) / DAY_IN_SECONDS;
		$a['passwort']    = '' !== (string) $s->post_password;
		$a['pfad']        = ab_seo_ampel_intern( get_permalink( $s ), $host );
		$d[ $s->ID ]      = $a;
	}
	foreach ( $d as $id => $a ) {
		foreach ( $a['links'] as $href ) {
			$pf = ab_seo_ampel_intern( $href, $host );
			if ( '' !== $pf && $pf !== $a['pfad'] ) {
				$ziele[ $pf ] = true;
				$d[ $id ]['intern'] = isset( $d[ $id ]['intern'] ) ? $d[ $id ]['intern'] + 1 : 1;
			}
		}
	}
	$liste = function ( $filter ) use ( $d ) {
		$out = array();
		foreach ( $d as $a ) {
			if ( $filter( $a ) ) {
				$out[] = array( $a['s'][0], $a['edit'] ? $a['edit'] : $a['s'][1] );
			}
		}
		return $out;
	};
	$anteil_ok = function ( $filter ) use ( $d, $anzahl ) {
		if ( ! $anzahl ) {
			return 1;
		}
		$ok = 0;
		foreach ( $d as $a ) {
			if ( $filter( $a ) ) {
				++$ok;
			}
		}
		return $ok / $anzahl;
	};
	// $problem beschreibt den schlechten Fall (Gelb/Rot), $gut den guten Fall (wenn kein Problem).
	$satz = function ( $schlecht, $problem, $gut ) use ( $anzahl ) {
		return 0 === $schlecht ? 'Alle ' . $anzahl . ' Seiten ' . $gut . '.' : $schlecht . ' von ' . $anzahl . ' Seiten ' . $problem . '.';
	};

	// ---- Grundlagen der Website.
	$e[] = ab_seo_ampel_eintrag(
		'seo',
		'Sichtbarkeit für Suchmaschinen',
		get_option( 'blog_public' ) ? 'gruen' : 'rot',
		get_option( 'blog_public' ) ? 'Die Seite darf indexiert werden.' : 'WordPress bittet Suchmaschinen, die Seite NICHT aufzunehmen.',
		'Einstellungen > Lesen > „Suchmaschinen davon abhalten“ abschalten.'
	);
	$https = 0 === strpos( home_url(), 'https://' );
	$e[]   = ab_seo_ampel_eintrag( 'seo', 'HTTPS', $https ? 'gruen' : 'rot', $https ? 'Die Adresse beginnt mit https.' : 'Die Seite läuft ohne HTTPS.', 'In Einstellungen > Allgemein beide Adressen auf https umstellen.' );
	$perma = (string) get_option( 'permalink_structure' );
	$e[]   = ab_seo_ampel_eintrag( 'seo', 'Lesbare Adressen', '' !== $perma ? 'gruen' : 'gelb', '' !== $perma ? 'Adressen sind lesbar (' . $perma . ').' : 'Adressen sehen aus wie ?p=123.', 'Einstellungen > Permalinks: „Beitragsname“ wählen.' );

	// ---- Inhalte: SEO.
	$f_titel = function ( $a ) {
		$l = mb_strlen( $a['titel'] );
		return $l >= 30 && $l <= 70;
	};
	$bad = count( $liste( function ( $a ) use ( $f_titel ) {
		return ! $f_titel( $a );
	} ) );
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Titellänge (30 bis 70 Zeichen)', ab_seo_ampel_farbe( $anteil_ok( $f_titel ) ), $satz( $bad, 'haben einen zu kurzen oder zu langen Titel', 'haben einen Titel mit guter Länge' ), 'Im Feld „SEO-Titel“ kürzen oder ergänzen. Zu lange Titel werden in Google abgeschnitten.', $liste( function ( $a ) use ( $f_titel ) {
		return ! $f_titel( $a );
	} ) );

	$zaehl = array();
	foreach ( $d as $a ) {
		$zaehl[ mb_strtolower( $a['titel'] ) ][] = $a;
	}
	$doppelt_t = function ( $a ) use ( $zaehl ) {
		return count( $zaehl[ mb_strtolower( $a['titel'] ) ] ) > 1;
	};
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Doppelte Titel', ab_seo_ampel_farbe( $anteil_ok( function ( $a ) use ( $doppelt_t ) {
		return ! $doppelt_t( $a );
	} ), 0.99, 0.95 ), $satz( count( $liste( $doppelt_t ) ), 'teilen sich einen Titel mit einer anderen Seite', 'haben einen eigenen Titel' ), 'Jede Seite braucht einen eigenen Titel, sonst konkurrieren sie bei Google miteinander.', $liste( $doppelt_t ) );

	$f_beschr = function ( $a ) {
		return mb_strlen( $a['beschr'] ) >= 70;
	};
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Meta-Beschreibung vorhanden', ab_seo_ampel_farbe( $anteil_ok( $f_beschr ) ), $satz( count( $liste( function ( $a ) use ( $f_beschr ) {
		return ! $f_beschr( $a );
	} ) ), 'haben keine brauchbare Beschreibung', 'haben eine brauchbare Beschreibung' ), 'Auszug oder Feld „Beschreibung für Suchergebnisse“ ausfüllen (120 bis 160 Zeichen).', $liste( function ( $a ) use ( $f_beschr ) {
		return ! $f_beschr( $a );
	} ) );
	$eigene = count( $liste( function ( $a ) {
		return $a['eigene'];
	} ) );
	$e[]    = ab_seo_ampel_eintrag( 'seo', 'Eigene Beschreibung statt automatischer', ab_seo_ampel_farbe( $anteil_ok( function ( $a ) {
		return $a['eigene'];
	} ), 0.8, 0.3 ), $eigene . ' von ' . $anzahl . ' Seiten haben eine selbst geschriebene Beschreibung, bei den übrigen nimmt das Plugin den ersten Absatz.', 'Für die wichtigsten Artikel eine eigene Beschreibung schreiben, die zum Klicken einlädt.', $liste( function ( $a ) {
		return ! $a['eigene'];
	} ) );

	$zb = array();
	foreach ( $d as $a ) {
		$zb[ mb_strtolower( $a['beschr'] ) ][] = 1;
	}
	$doppelt_b = function ( $a ) use ( $zb ) {
		return '' !== $a['beschr'] && count( $zb[ mb_strtolower( $a['beschr'] ) ] ) > 1;
	};
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Doppelte Beschreibungen', ab_seo_ampel_farbe( $anteil_ok( function ( $a ) use ( $doppelt_b ) {
		return ! $doppelt_b( $a );
	} ), 0.99, 0.95 ), $satz( count( $liste( $doppelt_b ) ), 'haben dieselbe Beschreibung wie eine andere Seite', 'haben eine eigene Beschreibung' ), 'Beschreibungen unterscheiden.', $liste( $doppelt_b ) );

	$f_h1 = function ( $a ) {
		return 0 === $a['h1'];
	};
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Genau eine H1 (Überschrift 1)', ab_seo_ampel_farbe( $anteil_ok( $f_h1 ), 0.99, 0.9 ), $satz( count( $liste( function ( $a ) use ( $f_h1 ) {
		return ! $f_h1( $a );
	} ) ), 'haben im Text selbst eine H1, obwohl das Theme den Titel schon als H1 setzt', 'haben keine zusätzliche H1 im Text' ), 'Im Text die H1 in eine H2 umwandeln.', $liste( function ( $a ) use ( $f_h1 ) {
		return ! $f_h1( $a );
	} ) );

	$f_gl = function ( $a ) {
		return $a['woerter'] < 500 || ( $a['h2'] > 0 && ! $a['ueberspringt'] );
	};
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Zwischenüberschriften', ab_seo_ampel_farbe( $anteil_ok( $f_gl ), 0.9, 0.7 ), $satz( count( $liste( function ( $a ) use ( $f_gl ) {
		return ! $f_gl( $a );
	} ) ), 'sind lang ohne H2 oder springen von H2 auf H4', 'sind sauber gegliedert' ), 'Lange Texte mit H2 gliedern, keine Ebene überspringen.', $liste( function ( $a ) use ( $f_gl ) {
		return ! $f_gl( $a );
	} ) );

	$bilder     = 0;
	$bilder_bad = 0;
	foreach ( $d as $a ) {
		$bilder     += $a['bilder'];
		$bilder_bad += $a['bilder_ohne'];
	}
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Alt-Texte der Bilder', ab_seo_ampel_farbe( $bilder ? 1 - $bilder_bad / $bilder : 1, 0.95, 0.8 ), $bilder_bad . ' von ' . $bilder . ' Bildern im Text haben keinen Alt-Text.', 'Im Editor beim Bild eine kurze Beschreibung eintragen (Alt-Text), reine Dekobilder dürfen leer bleiben.', $liste( function ( $a ) {
		return $a['bilder_ohne'] > 0;
	} ) );

	$f_int = function ( $a ) {
		return ! empty( $a['intern'] );
	};
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Interne Links im Text', ab_seo_ampel_farbe( $anteil_ok( $f_int ), 0.9, 0.6 ), $satz( count( $liste( function ( $a ) use ( $f_int ) {
		return ! $f_int( $a );
	} ) ), 'verlinken auf keine andere eigene Seite', 'verlinken auf mindestens eine andere eigene Seite' ), 'Mindestens einen passenden Artikel verlinken (Linktext = echter Titel, keine Themen vermischen).', $liste( function ( $a ) use ( $f_int ) {
		return ! $f_int( $a );
	} ) );
	$f_wai = function ( $a ) use ( $ziele ) {
		return '/' === $a['pfad'] || isset( $ziele[ $a['pfad'] ] );
	};
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Waisenseiten (von keiner Seite verlinkt)', ab_seo_ampel_farbe( $anteil_ok( $f_wai ), 0.9, 0.7 ), $satz( count( $liste( function ( $a ) use ( $f_wai ) {
		return ! $f_wai( $a );
	} ) ), 'werden im Text keiner anderen Seite verlinkt', 'werden von mindestens einer anderen Seite verlinkt' ), 'Von einem verwandten Artikel aus verlinken. Menü und „Weiterlesen“-Karten zählen hier nicht mit.', $liste( function ( $a ) use ( $f_wai ) {
		return ! $f_wai( $a );
	} ) );

	$kb_p  = function_exists( 'ab_seo_kb_paare' ) ? ab_seo_kb_paare() : array();
	$kb_w  = function_exists( 'ab_seo_kb_weitere' ) ? ab_seo_kb_weitere() : array( 'titel' => array(), 'beschr' => array(), 'anker' => array() );
	$kb_l  = array();
	$kb_rot = false;
	foreach ( $kb_p as $x ) {
		$kb_l[] = array( $x['a']['titel'] . ' ↔ ' . $x['b']['titel'], $x['a']['edit'] );
		if ( 'rot' === $x['farbe'] ) {
			$kb_rot = true;
		}
	}
	foreach ( $kb_w['titel'] as $x ) {
		$kb_l[] = array( 'Fast gleicher Titel: ' . $x[0]['titel'] . ' ↔ ' . $x[1]['titel'], $x[0]['edit'] );
	}
	foreach ( $kb_w['beschr'] as $x ) {
		$kb_l[] = array( 'Fast gleiche Beschreibung: ' . $x[0]['titel'] . ' ↔ ' . $x[1]['titel'], $x[0]['edit'] );
	}
	foreach ( $kb_w['anker'] as $x ) {
		$kb_l[] = array( 'Linktext „' . $x['text'] . '“ führt zu ' . count( $x['ziele'] ) . ' Artikeln', admin_url( 'admin.php?page=ab-seo&tab=kannibal' ) );
	}
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Keine Kannibalisierung', $kb_l ? ( $kb_rot ? 'rot' : 'gelb' ) : 'gruen', $kb_l ? count( $kb_l ) . ' Warnungen: Artikel konkurrieren um dasselbe Thema (gleiches Keyword, fast gleiche Titel oder Beschreibungen, gleicher Linktext auf verschiedene Artikel).' : 'Keine Artikel mit gleichem oder sehr ähnlichem Keyword, Titel oder Linktext gefunden.', 'Im Reiter „Kannibalisierung“ steht je Paar eine Empfehlung: zusammenführen, Keyword trennen oder Titel ändern.', $kb_l );
	// Eckpfeiler-Artikel (0.17.0): Sie sollten von mindestens 5 anderen Artikeln verlinkt werden.
	$eck_l = array();
	$eck_n = 0;
	$eck_rot = false;
	if ( function_exists( 'ab_seo_links_daten' ) && function_exists( 'ab_seo_ist_eckpfeiler' ) ) {
		foreach ( ab_seo_links_daten() as $eid => $ex ) {
			if ( ! ab_seo_ist_eckpfeiler( $eid ) ) {
				continue;
			}
			++$eck_n;
			$ein = count( $ex['ein'] );
			if ( $ein < 5 ) {
				$eck_l[] = array( $ex['titel'] . ' (' . $ein . ' eingehende Links)', $ex['edit'] );
				if ( $ein < 2 ) {
					$eck_rot = true;
				}
			}
		}
	}
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Eckpfeiler-Artikel gut verlinkt', $eck_l ? ( $eck_rot ? 'rot' : 'gelb' ) : 'gruen', $eck_n ? ( $eck_l ? count( $eck_l ) . ' von ' . $eck_n . ' Eckpfeiler-Artikeln haben unter 5 eingehende Links im Text.' : 'Alle ' . $eck_n . ' Eckpfeiler-Artikel haben mindestens 5 eingehende Links.' ) : 'Noch kein Artikel als Eckpfeiler markiert (Haken im Editor unter „1AB SEO“).', 'Aus verwandten Artikeln im Text auf den Eckpfeiler-Artikel verlinken.', $eck_l );
	// Weiterleitungen (0.17.0): keine Ketten, Schleifen oder Weiterleitungen auf sich selbst.
	$wl_f = function_exists( 'ab_seo_wl_pruefen' ) ? ab_seo_wl_pruefen( ab_seo_wl_liste() ) : array();
	$wl_l = array();
	$wl_rot = false;
	foreach ( $wl_f as $wf ) {
		$wl_l[] = array( $wf['text'], admin_url( 'admin.php?page=ab-seo&tab=einstellungen' ) );
		if ( 'kette' !== $wf['art'] ) {
			$wl_rot = true;
		}
	}
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Weiterleitungen ohne Ketten und Schleifen', $wl_f ? ( $wl_rot ? 'rot' : 'gelb' ) : 'gruen', $wl_f ? count( $wl_f ) . ' Weiterleitungen sind Ketten, Schleifen oder zeigen auf sich selbst.' : 'Alle Weiterleitungen gehen in einem Sprung ans Ziel.', 'Unter Einstellungen die Liste aufräumen: jede alte Adresse direkt auf das Endziel zeigen lassen.', $wl_l );
	// 404-Monitor (0.18.0): Adressen, die oft nicht gefunden werden.
	if ( function_exists( 'ab_seo_404_auffaellig' ) ) {
		$m404_l = array();
		foreach ( ab_seo_404_auffaellig() as $mp => $md ) {
			$m404_l[] = array( $mp . ' (' . (int) $md['n'] . ' Aufrufe)', admin_url( 'admin.php?page=ab-seo&tab=404' ) );
		}
		$e[] = ab_seo_ampel_eintrag( 'seo', 'Keine häufigen 404-Fehler', $m404_l ? 'gelb' : 'gruen', $m404_l ? count( $m404_l ) . ' Adressen wurden in den letzten 30 Tagen mindestens 3 Mal nicht gefunden.' : 'Keine Adresse wurde in den letzten 30 Tagen oft nicht gefunden.', 'Im Reiter „404-Monitor“ eine Weiterleitung auf den passenden Artikel anlegen.', $m404_l );
	}
	// Kaputte interne Links (0.18.0): Ergebnis der letzten Prüfung.
	if ( function_exists( 'ab_seo_lp_lauf' ) ) {
		$lp   = (array) get_option( 'ab_seo_lp', array() );
		$lp_l = array();
		if ( empty( $lp['zeit'] ) ) {
			$e[] = ab_seo_ampel_eintrag( 'seo', 'Kaputte interne Links', 'gelb', 'Die Links im Text wurden noch nie geprüft.', 'Im Reiter „Kaputte Links“ auf „Jetzt prüfen“ drücken.' );
		} else {
			$lp_rot = false;
			foreach ( array_slice( (array) $lp['befunde'], 0, 15 ) as $lb ) {
				$lp_l[] = array( $lb['titel'] . ': ' . $lb['href'] . ' (' . ab_seo_lp_art_text( $lb['art'] ) . ')', $lb['edit'] );
			}
			foreach ( (array) $lp['befunde'] as $lb ) {
				if ( 'fehlt' === $lb['art'] || 'unveroeffentlicht' === $lb['art'] ) {
					$lp_rot = true;
					break;
				}
			}
			$alt = (int) $lp['zeit'] < time() - 30 * DAY_IN_SECONDS;
			$e[] = ab_seo_ampel_eintrag( 'seo', 'Kaputte interne Links', $lp_l ? ( $lp_rot ? 'rot' : 'gelb' ) : ( $alt ? 'gelb' : 'gruen' ), $lp_l ? (int) $lp['gesamt'] . ' Links im Text führen ins Leere oder über eine Weiterleitung (Stand ' . wp_date( 'd.m.Y', (int) $lp['zeit'] ) . ').' : ( $alt ? 'Letzte Prüfung ist älter als 30 Tage.' : 'Alle internen Links im Text funktionieren (Stand ' . wp_date( 'd.m.Y', (int) $lp['zeit'] ) . ').' ), 'Im Reiter „Kaputte Links“ neu prüfen und die Links im Artikel korrigieren.', $lp_l );
		}
	}
	// Aktualisiert-Datum (0.18.0, GEO): zeigt ein Beispielartikel das Änderungsdatum?
	$neu_post = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 1, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true ) );
	if ( $neu_post ) {
		$da = ab_seo_ampel_laden( get_permalink( $neu_post[0] ) );
		if ( 200 === $da['code'] ) {
			$da_ok = ab_seo_ampel_datum_sichtbar( $da['body'] );
			$e[]   = ab_seo_ampel_eintrag( 'geo', 'Aktualisiert-Datum sichtbar', $da_ok ? 'gruen' : 'gelb', $da_ok ? 'Im zuletzt geänderten Artikel steht ein Aktualisiert-Datum.' : 'Im zuletzt geänderten Artikel steht kein sichtbares Aktualisiert-Datum (nur im Schema).', 'Im Theme neben dem Veröffentlichungsdatum „Aktualisiert am …“ anzeigen. KI-Suchen und Leser bevorzugen erkennbar aktuelle Artikel.', array( array( get_the_title( $neu_post[0] ), get_permalink( $neu_post[0] ) ) ) );
		}
	}
	// Gegenprobe Sitemap, noindex und Canonical (0.18.0).
	$gp_l = array();
	$gp_rot = false;
	$gp_ps = get_posts(
		array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'OR',
				array( 'key' => '_ab_seo_canonical', 'value' => '', 'compare' => '!=' ),
				array( 'key' => '_ab_seo_noindex', 'value' => '1' ),
			),
		)
	);
	foreach ( $gp_ps as $gp ) {
		$gp_c = trim( (string) get_post_meta( $gp->ID, '_ab_seo_canonical', true ) );
		$gp_n = '1' === (string) get_post_meta( $gp->ID, '_ab_seo_noindex', true );
		$gp_t = wp_strip_all_tags( get_the_title( $gp ) );
		if ( $gp_n && function_exists( 'ab_seo_ist_eckpfeiler' ) && ab_seo_ist_eckpfeiler( $gp->ID ) ) {
			$gp_l[]  = array( $gp_t . ': Eckpfeiler-Artikel steht auf noindex', get_edit_post_link( $gp->ID, 'raw' ) );
			$gp_rot = true;
		}
		if ( $gp_n && '' !== $gp_c ) {
			$gp_l[]  = array( $gp_t . ': noindex und Canonical zugleich (Google bekommt zwei Signale)', get_edit_post_link( $gp->ID, 'raw' ) );
			$gp_rot = true;
		}
		if ( ! $gp_n && '' !== $gp_c && untrailingslashit( $gp_c ) !== untrailingslashit( get_permalink( $gp ) ) ) {
			$gp_l[] = array( $gp_t . ': Canonical zeigt auf ' . $gp_c . ' (Seite ist deshalb nicht in der Sitemap)', get_edit_post_link( $gp->ID, 'raw' ) );
		}
	}
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Sitemap, noindex und Canonical passen zusammen', $gp_l ? ( $gp_rot ? 'rot' : 'gelb' ) : 'gruen', $gp_l ? count( $gp_l ) . ' Seiten mit widersprüchlichen oder zu prüfenden Angaben.' : 'Keine widersprüchlichen noindex- oder Canonical-Angaben gefunden.', 'Nur ein Signal pro Seite setzen: entweder noindex oder eine andere Hauptadresse (Canonical), und wichtige Artikel nie auf noindex.', $gp_l );
	$f_due = function ( $a ) {
		return $a['woerter'] >= 300;
	};
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Dünne Inhalte (unter 300 Wörter)', ab_seo_ampel_farbe( $anteil_ok( $f_due ), 0.9, 0.75 ), $satz( count( $liste( function ( $a ) use ( $f_due ) {
		return ! $f_due( $a );
	} ) ), 'haben weniger als 300 Wörter', 'haben mindestens 300 Wörter' ), 'Ausbauen oder mit einem verwandten Artikel zusammenführen.', $liste( function ( $a ) use ( $f_due ) {
		return ! $f_due( $a );
	} ) );

	$pw = $liste( function ( $a ) {
		return $a['passwort'];
	} );
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Passwortgeschützte Seiten', $pw ? 'gelb' : 'gruen', $pw ? count( $pw ) . ' Seiten sind passwortgeschützt und nicht indexierbar.' : 'Keine passwortgeschützten Seiten.', 'Falls Absicht: nichts tun. Sonst Passwort entfernen.', $pw );

	// ---- Live-Stichprobe: Startseite plus bis zu 5 Seiten, so wie Besucher sie sehen.
	$proben = array( array( 'Startseite', home_url( '/' ), true ) );
	$rand   = get_posts(
		array(
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'publish',
			'posts_per_page' => 5,
			'orderby'        => 'rand',
			'no_found_rows'  => true,
		)
	);
	foreach ( $rand as $s ) {
		$proben[] = array( wp_strip_all_tags( get_the_title( $s ) ), get_permalink( $s ), false );
	}
	$live = array();
	foreach ( $proben as $pr ) {
		$g = ab_seo_ampel_laden( $pr[1] );
		if ( 200 !== $g['code'] ) {
			$live[] = array( $pr, null, $g['code'] );
			continue;
		}
		$live[] = array( $pr, ab_seo_ampel_html_pruefen( $g['body'], $pr[1], $g['header'] ), 200 );
	}
	$erreicht = array_filter( $live, function ( $x ) {
		return null !== $x[1];
	} );
	$n_live   = count( $erreicht );
	$nicht    = array();
	foreach ( $live as $x ) {
		if ( null === $x[1] ) {
			$nicht[] = array( $x[0][0] . ' (Antwort ' . $x[2] . ')', $x[0][1] );
		}
	}
	$e[] = ab_seo_ampel_eintrag( 'seo', 'Seiten erreichbar (Stichprobe)', $nicht ? 'rot' : 'gruen', $nicht ? count( $nicht ) . ' von ' . count( $live ) . ' Stichproben nicht mit Status 200 erreichbar.' : 'Alle ' . count( $live ) . ' Stichproben liefern Status 200.', 'Seite im Browser öffnen; Firewall/Cloudflare oder Weiterleitungen prüfen.', $nicht );
	if ( $n_live ) {
		$pruef = function ( $titel, $filter, $fehltext, $tipp, $gruppe = 'seo', $gruen = 0.99, $gelb = 0.8 ) use ( $erreicht, $n_live, &$e ) {
			$ok = 0;
			$li = array();
			foreach ( $erreicht as $x ) {
				if ( $filter( $x[1], $x[0][2] ) ) {
					++$ok;
				} else {
					$li[] = array( $x[0][0], $x[0][1] );
				}
			}
			$e[] = ab_seo_ampel_eintrag( $gruppe, $titel, ab_seo_ampel_farbe( $ok / $n_live, $gruen, $gelb ), $ok === $n_live ? 'In allen ' . $n_live . ' Stichproben in Ordnung.' : ( $n_live - $ok ) . ' von ' . $n_live . ' Stichproben: ' . $fehltext, $tipp, $li );
		};
		$pruef( 'Canonical-Adresse', function ( $r ) {
			return $r['canonical_ok'];
		}, 'Canonical fehlt oder weicht von der Adresse ab.', 'Die Seite muss auf sich selbst als bevorzugte Adresse zeigen.' );
		$pruef( 'Indexierbarkeit (noindex)', function ( $r ) {
			return ! $r['noindex'];
		}, 'Seite trägt „noindex“ und wird nicht in Google erscheinen.', 'noindex entfernen, falls die Seite auffindbar sein soll (Plugin, Theme oder Cloudflare-Regel prüfen).' );
		$pruef( 'Titel im ausgelieferten HTML', function ( $r ) {
			return mb_strlen( $r['titel'] ) >= 20 && mb_strlen( $r['titel'] ) <= 75;
		}, 'Titel fehlt oder hat unpassende Länge.', 'SEO-Titel der Seite anpassen.' );
		$pruef( 'Beschreibung im ausgelieferten HTML', function ( $r ) {
			return mb_strlen( $r['beschr'] ) >= 70;
		}, 'Meta-Beschreibung fehlt oder ist zu kurz.', 'Beschreibung ergänzen.' );
		$pruef( 'Genau eine H1 im ausgelieferten HTML', function ( $r ) {
			return 1 === $r['h1'];
		}, 'H1 fehlt oder ist mehrfach vorhanden.', 'Theme und Text prüfen: pro Seite genau eine H1.' );
		$pruef( 'Teilen-Bild (og:image)', function ( $r ) {
			return $r['og_bild'];
		}, 'kein Vorschaubild beim Teilen.', 'Beitragsbild setzen oder Standardbild in den Einstellungen wählen.', 'seo', 0.9, 0.6 );
		$pruef( 'Sprachangabe (html lang)', function ( $r ) {
			return $r['lang'];
		}, 'lang-Attribut fehlt.', 'Theme muss language_attributes() ausgeben.' );
		$pruef( 'Schema: Artikel und Brotkrumen', function ( $r, $start ) {
			return $start || ( array_intersect( $r['typen'], array( 'Article', 'BlogPosting', 'NewsArticle', 'WebPage' ) ) && in_array( 'BreadcrumbList', $r['typen'], true ) );
		}, 'Artikel-Schema oder BreadcrumbList fehlt.', 'Schema-Ausgabe des Plugins prüfen (Fremd-SEO-Plugin aktiv?).', 'seo', 0.9, 0.6 );
		// Startseite: Organisation, WebSite.
		$s0 = $live[0][1];
		if ( $s0 ) {
			$person = in_array( 'Person', $s0['typen'], true ) || ( isset( $live[1][1]['typen'] ) && in_array( 'Person', $live[1][1]['typen'], true ) );
			$e[] = ab_seo_ampel_eintrag( 'geo', 'Organisation und WebSite als Schema auf der Startseite', ( in_array( 'Organization', $s0['typen'], true ) && in_array( 'WebSite', $s0['typen'], true ) ) ? 'gruen' : 'rot', ( in_array( 'Organization', $s0['typen'], true ) && in_array( 'WebSite', $s0['typen'], true ) ) ? 'Organisation und WebSite sind im Schema der Startseite hinterlegt.' : ( in_array( 'Organization', $s0['typen'], true ) ? 'Im Schema der Startseite fehlt WebSite.' : 'Keine Organisation im Schema der Startseite.' ), 'Plugin-Schema aktivieren; Name, Logo und Profile (Social) in den Einstellungen pflegen.' );
			$e[] = ab_seo_ampel_eintrag( 'geo', 'Autor als Person (Schema)', $person ? 'gruen' : 'gelb', $person ? 'Der Autor ist als Person im Schema hinterlegt.' : 'Kein Autor als Person im Schema gefunden. KI-Suchen zitieren lieber Quellen mit erkennbarem Autor.', 'Autor im Benutzerprofil mit Name, Kurztext und Foto pflegen; Seite „Über mich“ verlinken.' );
		}
	}

	// ---- GEO.
	$f_antwort = function ( $a ) {
		return $a['kurz_gesagt'] || ( mb_strlen( $a['erster'] ) >= 80 && mb_strlen( $a['erster'] ) <= 400 );
	};
	$e[] = ab_seo_ampel_eintrag( 'geo', 'Klare Antwort am Artikelanfang', ab_seo_ampel_farbe( $anteil_ok( $f_antwort ), 0.8, 0.5 ), $satz( count( $liste( function ( $a ) use ( $f_antwort ) {
		return ! $f_antwort( $a );
	} ) ), 'beginnen nicht mit einer kurzen Antwort (80 bis 400 Zeichen oder „Kurz gesagt“)', 'beginnen mit einer kurzen Antwort' ), 'Vor der ersten Überschrift die Kernantwort in 2 bis 3 Sätzen geben. KI-Suchen zitieren genau diese Stelle.', $liste( function ( $a ) use ( $f_antwort ) {
		return ! $f_antwort( $a );
	} ) );
	$f_faq = function ( $a ) {
		return $a['faq'] > 0;
	};
	$e[] = ab_seo_ampel_eintrag( 'geo', 'FAQ-Abschnitt (wird zu FAQ-Schema)', ab_seo_ampel_farbe( $anteil_ok( $f_faq ), 0.5, 0.2 ), count( $liste( $f_faq ) ) . ' von ' . $anzahl . ' Seiten haben einen FAQ-Abschnitt.', 'Bei wichtigen Artikeln H2 „FAQ“ mit Fragen als H3 anlegen; das Plugin macht daraus das Schema.', $liste( function ( $a ) use ( $f_faq ) {
		return ! $f_faq( $a ) && $a['woerter'] > 600;
	} ) );
	$f_fr = function ( $a ) {
		return $a['fragen'] > 0 || $a['woerter'] < 500;
	};
	$e[] = ab_seo_ampel_eintrag( 'geo', 'Überschriften als Fragen', ab_seo_ampel_farbe( $anteil_ok( $f_fr ), 0.6, 0.3 ), $satz( count( $liste( function ( $a ) use ( $f_fr ) {
		return ! $f_fr( $a );
	} ) ), 'haben keine Überschrift in Frageform', 'haben eine Überschrift in Frageform oder sind kurz' ), 'Mindestens eine H2/H3 als echte Nutzerfrage formulieren („Was hilft gegen …?“).', $liste( function ( $a ) use ( $f_fr ) {
		return ! $f_fr( $a );
	} ) );
	$f_qu = function ( $a ) {
		return $a['quellen'] > 0 || $a['woerter'] < 500;
	};
	$e[] = ab_seo_ampel_eintrag( 'geo', 'Quellen genannt', ab_seo_ampel_farbe( $anteil_ok( $f_qu ), 0.8, 0.5 ), $satz( count( $liste( function ( $a ) use ( $f_qu ) {
		return ! $f_qu( $a );
	} ) ), 'nennen keine Quellen (Abschnitt „Quellen“ mit Links)', 'nennen Quellen oder sind kurz' ), 'Quellen als H2 „Quellen“ mit Adressen ergänzen. Belegte Aussagen werden eher zitiert.', $liste( function ( $a ) use ( $f_qu ) {
		return ! $f_qu( $a );
	} ) );
	$f_ak = function ( $a ) {
		return $a['alt_tage'] <= 730;
	};
	$e[] = ab_seo_ampel_eintrag( 'geo', 'Aktualität (in 2 Jahren überarbeitet)', ab_seo_ampel_farbe( $anteil_ok( $f_ak ), 0.8, 0.5 ), $satz( count( $liste( function ( $a ) use ( $f_ak ) {
		return ! $f_ak( $a );
	} ) ), 'wurden seit über 2 Jahren nicht geändert', 'wurden in den letzten 2 Jahren überarbeitet' ), 'Durchsehen und mit „Aktualisiert am“ erneuern.', $liste( function ( $a ) use ( $f_ak ) {
		return ! $f_ak( $a );
	} ) );
	$aut = ab_seo_autor_daten( $beitr ? (int) $beitr[0]->post_author : 0 );
	$e[] = ab_seo_ampel_eintrag( 'geo', 'Autorenangaben (Name, Text, Seite „Über mich“)', ( '' !== $aut['name'] && '' !== $aut['text'] && '' !== $aut['link'] ) ? 'gruen' : 'gelb', ( '' !== $aut['name'] && '' !== $aut['text'] && '' !== $aut['link'] ) ? 'Autor „' . $aut['name'] . '“ mit Kurztext und Verlinkung gefunden.' : 'Beim Autor fehlt: ' . implode( ', ', array_filter( array( '' === $aut['name'] ? 'Name' : '', '' === $aut['text'] ? 'Kurztext' : '', '' === $aut['link'] ? 'Seite „Über mich“' : '' ) ) ) . '.', 'Seite „Über mich“ anlegen, Kurztext im Benutzerprofil eintragen.' );

	// ---- Dateien.
	$rb   = ab_seo_ampel_laden( home_url( '/robots.txt' ) );
	$ri   = ab_seo_ampel_robots_pruefen( $rb['body'] );
	$farbe = 'gruen';
	$msg   = array();
	if ( 200 !== $rb['code'] ) {
		$farbe = 'rot';
		$msg[] = 'robots.txt nicht erreichbar (Status ' . $rb['code'] . ')';
	} else {
		if ( $ri['alles_gesperrt'] ) {
			$farbe = 'rot';
			$msg[] = 'sperrt alle Crawler aus';
		}
		if ( ! $ri['sitemap'] ) {
			$farbe = 'rot' === $farbe ? 'rot' : 'gelb';
			$msg[] = 'enthält keine Sitemap-Zeile';
		}
		if ( $ri['crawl_delay'] > 2 ) {
			$farbe = 'rot' === $farbe ? 'rot' : 'gelb';
			$msg[] = 'Crawl-delay ' . $ri['crawl_delay'] . ' bremst Crawler unnötig';
		}
		if ( ! empty( $ri['css_js'] ) ) {
			$farbe = 'rot' === $farbe ? 'rot' : 'gelb';
			$msg[] = 'sperrt /wp-includes/ oder /wp-content/ (Google braucht CSS und JavaScript, um die Seite richtig zu sehen)';
		}
	}
	$e[]  = ab_seo_ampel_eintrag( 'seo', 'robots.txt', $farbe, $msg ? 'robots.txt ' . implode( ', ', $msg ) . '.' : 'robots.txt ist erreichbar, mit Sitemap-Zeile.', 'Unter Einstellungen > 1AB SEO & Social den Knopf „SEO- und GEO-freundliche robots.txt anlegen“ drücken. Er legt eine echte Datei im Hauptordner an; die hat Vorrang vor Standard-Dateien des Hosters (z. B. DreamHost) und vor fremden Dateien.' );
	$sm   = ab_seo_ampel_laden( home_url( '/wp-sitemap.xml' ) );
	$e[]  = ab_seo_ampel_eintrag( 'seo', 'Sitemap', 200 === $sm['code'] ? 'gruen' : 'rot', 200 === $sm['code'] ? 'wp-sitemap.xml ist erreichbar.' : 'wp-sitemap.xml liefert Status ' . $sm['code'] . '.', 'Permalinks neu speichern; prüfen, ob ein Plugin die Sitemap abschaltet; in der Search Console einreichen.' );
	$ll   = ab_seo_ampel_laden( home_url( '/llms.txt' ) );
	$e[]  = ab_seo_ampel_eintrag( 'geo', 'llms.txt für KI-Assistenten', ( 200 === $ll['code'] && strlen( $ll['body'] ) > 100 ) ? 'gruen' : 'rot', ( 200 === $ll['code'] && strlen( $ll['body'] ) > 100 ) ? 'llms.txt ist erreichbar (' . substr_count( $ll['body'], "\n- [" ) . ' Seiten gelistet).' : ( 200 === $ll['code'] ? 'llms.txt ist erreichbar, aber fast leer.' : 'llms.txt liefert Status ' . $ll['code'] . '.' ), 'Plugin-Teil für llms.txt aktiv lassen; Cloudflare-Regeln prüfen.' );
	if ( function_exists( 'ab_seo_robots_training_gesperrt' ) && ab_seo_robots_training_gesperrt() ) {
		$ri['ki_gesperrt'] = array_values( array_diff( $ri['ki_gesperrt'], ab_seo_robots_ki_training() ) ); // Gewollt: nur das Training ist gesperrt.
	}
	if ( 200 === $rb['code'] ) {
		$e[] = ab_seo_ampel_eintrag( 'geo', 'KI-Crawler zugelassen', ( $ri['ki_gesperrt'] || $ri['alles_gesperrt'] ) ? 'rot' : 'gruen', $ri['ki_gesperrt'] ? 'Gesperrt: ' . implode( ', ', $ri['ki_gesperrt'] ) . '.' : ( $ri['alles_gesperrt'] ? 'robots.txt sperrt alle Crawler, auch die KI-Crawler.' : 'robots.txt sperrt keinen bekannten KI-Crawler.' ), 'Nur sperren, wenn gewollt: wer gesperrt ist, wird in KI-Antworten nicht zitiert.' );
	}

	return array(
		'zeit'     => time(),
		'seiten'   => $anzahl,
		'eintraege' => $e,
	);
}

/**
 * Wertung 0 bis 100 und Zählung für eine Gruppe.
 *
 * @param array  $eintraege Alle Einträge.
 * @param string $gruppe    seo, geo oder leer für alle.
 * @return array punkte, gruen, gelb, rot
 */
function ab_seo_ampel_wertung( $eintraege, $gruppe = '' ) {
	$z = array( 'gruen' => 0, 'gelb' => 0, 'rot' => 0 );
	foreach ( $eintraege as $x ) {
		if ( '' === $gruppe || $x['gruppe'] === $gruppe ) {
			++$z[ $x['farbe'] ];
		}
	}
	$n = array_sum( $z );
	return array(
		'punkte' => $n ? (int) round( ( $z['gruen'] + 0.5 * $z['gelb'] ) / $n * 100 ) : 0,
		'gruen'  => $z['gruen'],
		'gelb'   => $z['gelb'],
		'rot'    => $z['rot'],
	);
}

/**
 * Die Admin-Seite.
 */
function ab_seo_ampel_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['ab_seo_ampel_los'] ) && check_admin_referer( 'ab_seo_ampel', '_wpnonce_ampel' ) ) {
		update_option( 'ab_seo_ampel_ergebnis', ab_seo_ampel_pruefen(), false );
	}
	$er    = get_option( 'ab_seo_ampel_ergebnis' );
	$farbe = array(
		'gruen' => array( '#1a7f37', 'Grün' ),
		'gelb'  => array( '#b7791f', 'Gelb' ),
		'rot'   => array( '#c0392b', 'Rot' ),
	);
	echo '<div class="wrap"><h1>1AB SEO &amp; Social</h1>';
	ab_seo_reiter( 'ampel' );
	echo '<p>Prüft nur lesend, ändert nichts. GEO heißt: Wie gut können KI-Suchen (ChatGPT, Perplexity, Google KI) die Seite finden und zitieren.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'ab_seo_ampel', '_wpnonce_ampel' );
	echo '<p><button class="button button-primary" name="ab_seo_ampel_los" value="1">' . ( $er ? 'Jetzt neu prüfen' : 'Jetzt prüfen' ) . '</button> <span class="description">Dauert einige Sekunden (liest alle Seiten und ruft ein paar eigene Adressen ab).</span></p></form>';
	if ( ! $er || empty( $er['eintraege'] ) ) {
		echo '</div>';
		return;
	}
	$alle = $er['eintraege'];
	echo '<p class="description">Stand: ' . esc_html( wp_date( 'd.m.Y H:i', $er['zeit'] ) ) . ' · ' . (int) $er['seiten'] . ' Seiten geprüft</p>';
	echo '<div style="display:flex;gap:16px;flex-wrap:wrap;margin:12px 0">';
	foreach ( array( '' => 'Gesamt', 'seo' => 'SEO', 'geo' => 'GEO (KI-Suche)' ) as $g => $beschriftung ) {
		$w   = ab_seo_ampel_wertung( $alle, $g );
		$f   = $w['punkte'] >= 80 ? 'gruen' : ( $w['punkte'] >= 55 ? 'gelb' : 'rot' );
		echo '<div style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:12px 16px;min-width:230px"><strong>' . esc_html( $beschriftung ) . ': ' . (int) $w['punkte'] . ' von 100</strong>';
		echo '<div style="height:12px;background:#e5e5e5;border-radius:6px;overflow:hidden;margin:8px 0"><div style="height:12px;width:' . (int) $w['punkte'] . '%;background:' . esc_attr( $farbe[ $f ][0] ) . '"></div></div>';
		echo '<span style="color:' . esc_attr( $farbe['gruen'][0] ) . '">' . (int) $w['gruen'] . ' grün</span> · <span style="color:' . esc_attr( $farbe['gelb'][0] ) . '">' . (int) $w['gelb'] . ' gelb</span> · <span style="color:' . esc_attr( $farbe['rot'][0] ) . '">' . (int) $w['rot'] . ' rot</span></div>';
	}
	echo '</div>';
	$rang = array( 'rot' => 0, 'gelb' => 1, 'gruen' => 2 );
	usort(
		$alle,
		function ( $a, $b ) use ( $rang ) {
			return $rang[ $a['farbe'] ] <=> $rang[ $b['farbe'] ];
		}
	);
	$zuerst = array_slice( array_filter( $alle, function ( $x ) {
		return 'gruen' !== $x['farbe'] && '' !== $x['tipp'];
	} ), 0, 5 );
	if ( $zuerst ) {
		echo '<h2>Das lohnt sich zuerst</h2><ol>';
		foreach ( $zuerst as $x ) {
			echo '<li><strong>' . esc_html( $x['titel'] ) . ':</strong> ' . esc_html( $x['tipp'] ) . '</li>';
		}
		echo '</ol>';
	}
	foreach ( array( 'seo' => 'SEO', 'geo' => 'GEO: Auffindbarkeit und Zitierbarkeit durch KI' ) as $g => $ueberschrift ) {
		echo '<h2>' . esc_html( $ueberschrift ) . '</h2><table class="widefat striped"><tbody>';
		foreach ( $alle as $x ) {
			if ( $x['gruppe'] !== $g ) {
				continue;
			}
			$c = $farbe[ $x['farbe'] ];
			echo '<tr><td style="width:90px;white-space:nowrap"><span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' . esc_attr( $c[0] ) . ';vertical-align:middle"></span> <strong style="color:' . esc_attr( $c[0] ) . '">' . esc_html( $c[1] ) . '</strong></td><td><strong>' . esc_html( $x['titel'] ) . '</strong><br>' . esc_html( $x['text'] );
			if ( '' !== $x['tipp'] ) {
				echo '<br><em>So geht es besser:</em> ' . esc_html( $x['tipp'] );
			}
			if ( $x['liste'] ) {
				echo '<details style="margin-top:4px"><summary>Betroffene Seiten (' . count( $x['liste'] ) . ' gezeigt)</summary><ul style="margin:4px 0 0 18px;list-style:disc">';
				foreach ( $x['liste'] as $z ) {
					echo '<li><a href="' . esc_url( $z[1] ) . '">' . esc_html( $z[0] ) . '</a></li>';
				}
				echo '</ul></details>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

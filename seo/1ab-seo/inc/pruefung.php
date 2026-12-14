<?php
/**
 * Prüfung je Artikel (SEO, Lesbarkeit, GEO, Keywords), rein rechnerisch ohne WordPress-Aufrufe.
 * Wird vom Editor-Feld (inc/editor.php) per Ajax aufgerufen, damit die Prüfung beim Schreiben mitläuft.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wortstamm für die Suche: kürzt das Ende, damit „Ratte“ auch „Ratten“ und „Rattenfalle“ findet.
 *
 * @param string $wort Wort.
 * @return string
 */
function ab_seo_pr_stamm( $wort ) {
	$n = mb_strlen( $wort );
	if ( $n >= 7 ) {
		return mb_substr( $wort, 0, $n - 2 );
	}
	if ( $n >= 5 ) {
		return mb_substr( $wort, 0, $n - 1 );
	}
	return $wort;
}

/**
 * Regulärer Ausdruck für ein Keyword (mehrere Wörter in dieser Reihenfolge, Endungen egal).
 *
 * @param string $kw Keyword.
 * @return string Leer, wenn das Keyword unbrauchbar ist.
 */
function ab_seo_pr_regex( $kw ) {
	$teile = preg_split( '/[\s\-]+/u', trim( mb_strtolower( $kw ) ), -1, PREG_SPLIT_NO_EMPTY );
	$teile = array_map(
		function ( $w ) {
			return preg_quote( ab_seo_pr_stamm( preg_replace( '/[^\p{L}\p{N}]/u', '', $w ) ), '~' );
		},
		$teile
	);
	$teile = array_filter( $teile );
	if ( ! $teile ) {
		return '';
	}
	return '~(?<![\p{L}\p{N}])' . implode( '[\p{L}\p{N}]*[\s\-]+', $teile ) . '~iu';
}

/**
 * Sätze eines Textes.
 *
 * @param string $text Text.
 * @return string[]
 */
function ab_seo_pr_saetze( $text ) {
	return preg_split( '/(?<=[.!?…])\s+(?=[\p{Lu}„"»(\d])/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
}

/**
 * Wörter, die bei der Suche nach den Inhaltswörtern eines Keywords übergangen werden.
 *
 * @return string[]
 */
function ab_seo_pr_stopwoerter() {
	return array( 'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einen', 'einem', 'einer', 'und', 'oder', 'im', 'in', 'am', 'an', 'auf', 'aus', 'bei', 'mit', 'von', 'vom', 'zu', 'zum', 'zur', 'für', 'fuer', 'gegen', 'ohne', 'um', 'über', 'wie', 'was', 'wo', 'wer', 'wann', 'warum', 'wieso', 'welche', 'welcher', 'welches', 'ist', 'sind', 'war', 'hat', 'haben', 'man', 'kann', 'können', 'gibt', 'es', 'sich', 'nicht', 'auch', 'nach', 'vor', 'durch', 'als', 'wenn', 'dass', 'ich', 'du', 'darf', 'muss' );
}

/**
 * Wortstämme der Inhaltswörter eines Keywords (ohne „der“, „im“, „wie“ usw.).
 *
 * @param string $kw Keyword.
 * @return string[]
 */
function ab_seo_pr_kern( $kw ) {
	$w    = preg_split( '/[\s\-]+/u', trim( mb_strtolower( $kw ) ), -1, PREG_SPLIT_NO_EMPTY );
	$stop = ab_seo_pr_stopwoerter();
	$out  = array();
	foreach ( $w as $x ) {
		$x = preg_replace( '/[^\p{L}\p{N}]/u', '', $x );
		if ( '' === $x || in_array( $x, $stop, true ) ) {
			continue;
		}
		$out[] = ab_seo_pr_stamm( $x );
	}
	return array_values( array_unique( $out ) );
}

/**
 * Wie oft kommt das Keyword (oder ein Synonym) im Text vor?
 *
 * Zählt die genaue Wortfolge (Endungen egal) und zusätzlich jeden Satz, in dem alle Inhaltswörter des Keywords
 * in beliebiger Reihenfolge stehen („wirkt Rattengift nicht“ für „Rattengift wirkt nicht“). Das entspricht dem Vorgehen von Yoast.
 *
 * @param string   $text Text.
 * @param string[] $formen Keyword und Synonyme.
 * @return int
 */
function ab_seo_pr_zaehlen( $text, $formen ) {
	$n      = 0;
	$saetze = null;
	foreach ( $formen as $f ) {
		$re = ab_seo_pr_regex( $f );
		if ( '' !== $re ) {
			$n += (int) preg_match_all( $re, $text );
		}
		$kern = ab_seo_pr_kern( $f );
		if ( count( $kern ) >= 2 ) {
			if ( null === $saetze ) {
				$saetze = array_map( 'mb_strtolower', ab_seo_pr_saetze( $text ) );
			}
			foreach ( $saetze as $satz ) {
				if ( '' !== $re && preg_match( $re, $satz ) ) {
					continue;
				}
				$alle = true;
				foreach ( $kern as $st ) {
					if ( ! preg_match( '~(?<![\p{L}\p{N}])' . preg_quote( $st, '~' ) . '~u', $satz ) ) {
						$alle = false;
						break;
					}
				}
				if ( $alle ) {
					++$n;
				}
			}
		}
	}
	return $n;
}

/**
 * Ist das Keyword (oder ein Synonym) in der Adresse?
 *
 * @param string   $slug Adresse (Slug).
 * @param string[] $formen Keyword und Synonyme.
 * @return bool
 */
function ab_seo_pr_im_slug( $slug, $formen ) {
	$slug = strtolower( function_exists( 'remove_accents' ) ? remove_accents( $slug ) : $slug );
	foreach ( $formen as $f ) {
		$w = preg_split( '/[\s\-]+/u', trim( mb_strtolower( $f ) ), -1, PREG_SPLIT_NO_EMPTY );
		$ok = ! empty( $w );
		foreach ( $w as $x ) {
			$x  = ab_seo_pr_stamm( $x );
			$x  = strtolower( function_exists( 'remove_accents' ) ? remove_accents( $x ) : $x );
			$x  = preg_replace( '/[^a-z0-9]/', '', str_replace( array( 'ä', 'ö', 'ü', 'ß' ), array( 'ae', 'oe', 'ue', 'ss' ), $x ) );
			if ( '' === $x || false === strpos( $slug, $x ) ) {
				$ok = false;
				break;
			}
		}
		if ( $ok ) {
			return true;
		}
	}
	return false;
}

/**
 * Einfachen Text aus HTML.
 *
 * @param string $html HTML.
 * @return string
 */
function ab_seo_pr_text( $html ) {
	$html = preg_replace( '~<!--.*?-->~s', ' ', (string) $html );
	$html = preg_replace( '~<(script|style)\b.*?</\1>~is', ' ', $html );
	$html = preg_replace( '~\[/?[a-z_\-]+[^\]]*\]~i', ' ', $html );
	$t    = html_entity_decode( strip_tags( str_replace( array( '</p>', '</li>', '<br>', '<br />', '</h2>', '</h3>', '</h4>' ), ' ', $html ) ), ENT_QUOTES, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $t ) );
}

/**
 * Prüfpunkt anlegen.
 *
 * @param string $gruppe seo, lesen, geo oder links.
 * @param string $farbe  gruen, gelb oder rot.
 * @param string $text   Satz.
 * @return array
 */
function ab_seo_pr_punkt( $gruppe, $farbe, $text ) {
	return array( 'gruppe' => $gruppe, 'farbe' => $farbe, 'text' => $text );
}

/**
 * Keyword-Ampel: je ein Eintrag für das Haupt-Keyword und jedes weitere Keyword.
 *
 * Haupt-Keyword: grün = im Text, im SEO-Titel und in einer Überschrift oder im ersten Absatz; gelb = im Text, aber Titel oder Überschrift fehlen; rot = kommt im Text nicht vor.
 * Weiteres Keyword: muss nicht den ganzen Artikel prägen. Grün = in einer Überschrift, im Titel oder in der Beschreibung, oder mindestens 2x im Text; gelb = nur 1x im Text; rot = fehlt.
 *
 * @param string   $titel  SEO-Titel (oder automatischer Titel).
 * @param string   $beschr Beschreibung.
 * @param string   $html   Inhalt (HTML).
 * @param string   $kw     Haupt-Keyword.
 * @param string[] $syn    Synonyme des Haupt-Keywords.
 * @param string[] $zusatz Zeilen „Keyword: Synonym, Synonym“.
 * @return array[] Liste mit name, art (haupt|weitere), n, wo (Liste), farbe, text.
 */
function ab_seo_pr_kw_ampel( $titel, $beschr, $html, $kw, $syn, $zusatz ) {
	$text = ab_seo_pr_text( $html );
	$ueb  = array();
	if ( preg_match_all( '~<h([2-4])\b[^>]*>(.*?)</h\1>~is', (string) $html, $m ) ) {
		foreach ( $m[2] as $x ) {
			$ueb[] = ab_seo_pr_text( $x );
		}
	}
	$erster = '';
	if ( preg_match_all( '~<p\b[^>]*>(.*?)</p>~is', (string) $html, $m ) ) {
		foreach ( $m[1] as $x ) {
			$t = ab_seo_pr_text( $x );
			if ( mb_strlen( $t ) >= 40 ) {
				$erster = $t;
				break;
			}
		}
	}
	$zeilen = array();
	$kw     = trim( (string) $kw );
	if ( '' !== $kw ) {
		$zeilen[] = array( 'haupt', $kw, array_values( array_filter( array_merge( array( $kw ), array_map( 'trim', (array) $syn ) ) ) ) );
	}
	foreach ( (array) $zusatz as $z ) {
		$z = trim( (string) $z );
		if ( '' === $z ) {
			continue;
		}
		$teile = explode( ':', $z, 2 );
		$name  = trim( $teile[0] );
		$f     = array_values( array_filter( array_merge( array( $name ), isset( $teile[1] ) ? array_map( 'trim', explode( ',', $teile[1] ) ) : array() ) ) );
		if ( $f ) {
			$zeilen[] = array( 'weitere', $name, $f );
		}
	}
	$aus = array();
	foreach ( $zeilen as $zl ) {
		list( $art, $name, $f ) = $zl;
		$n    = ab_seo_pr_zaehlen( $text, $f );
		$wo   = array();
		$i_t  = ab_seo_pr_zaehlen( $titel, $f ) > 0;
		$i_b  = ab_seo_pr_zaehlen( $beschr, $f ) > 0;
		$i_u  = false;
		foreach ( $ueb as $u ) {
			if ( ab_seo_pr_zaehlen( $u, $f ) ) {
				$i_u = true;
				break;
			}
		}
		$i_e = '' !== $erster && ab_seo_pr_zaehlen( $erster, $f ) > 0;
		if ( $i_t ) {
			$wo[] = 'Titel';
		}
		if ( $i_b ) {
			$wo[] = 'Beschreibung';
		}
		if ( $i_u ) {
			$wo[] = 'Überschrift';
		}
		if ( $i_e ) {
			$wo[] = 'erster Absatz';
		}
		$extra = array();
		$dichte = null;
		if ( 'haupt' === $art ) {
			$worte  = (int) preg_match_all( '/\p{L}[\p{L}\p{N}\'’-]*/u', $text );
			$dichte = $worte ? $n / $worte * 100 : 0;
			$n_h    = ab_seo_pr_zaehlen( $text, array( $name ) );
			$n_s    = count( $f ) > 1 ? ab_seo_pr_zaehlen( $text, array_slice( $f, 1 ) ) : 0;
			$hart   = false;
			if ( $worte < 100 ) {
				$dichte = null;
			} elseif ( $dichte > 4 ) {
				$hart    = true;
				$extra[] = 'Dichte ' . round( $dichte, 1 ) . ' %: das wirkt überladen (über 4 %). Mit Synonymen auflockern.';
			} elseif ( $dichte > 3 ) {
				$extra[] = 'Dichte ' . round( $dichte, 1 ) . ' %: eher hoch (über 3 %). Mit Synonymen auflockern.';
			} elseif ( $n > 0 && $dichte < 0.3 && $worte >= 300 ) {
				$extra[] = 'Dichte nur ' . round( $dichte, 1 ) . ' %: das Thema könnte im Text deutlicher werden (ab etwa 0,5 % gut).';
			}
			$ueberladen = 0;
			if ( $worte >= 100 && preg_match_all( '~<p\b[^>]*>(.*?)</p>~is', (string) $html, $pm ) ) {
				foreach ( $pm[1] as $px ) {
					$pt = ab_seo_pr_text( $px );
					$pw = (int) preg_match_all( '/\p{L}[\p{L}\p{N}\'’-]*/u', $pt );
					if ( $pw >= 20 ) {
						$pc = ab_seo_pr_zaehlen( $pt, $f );
						if ( $pc >= 3 || $pc / $pw * 100 > 6 ) {
							++$ueberladen;
						}
					}
				}
			}
			if ( $ueberladen ) {
				$extra[] = $ueberladen . ' Absatz/Absätze mit dem Keyword gehäuft. Besser verteilen.';
			}
			$hm = 0;
			foreach ( $ueb as $u ) {
				if ( ab_seo_pr_zaehlen( $u, $f ) ) {
					++$hm;
				}
			}
			if ( count( $ueb ) >= 4 && $hm / count( $ueb ) > 0.6 ) {
				$extra[] = 'Das Keyword steht in ' . $hm . ' von ' . count( $ueb ) . ' Überschriften. Das wirkt gestopft.';
			}
			if ( $n_h >= 8 && count( $f ) > 1 && 0 === $n_s ) {
				$extra[] = 'Synonyme sind eingetragen, kommen aber im Text nicht vor. Abwechslung hilft beim Lesen.';
			} elseif ( $n_h >= 8 && 1 === count( $f ) && $dichte > 2 ) {
				$extra[] = 'Tipp: Synonyme eintragen und im Text nutzen.';
			}
			if ( 0 === $n || $hart ) {
				$farbe = 'rot';
			} elseif ( $i_t && ( $i_u || $i_e ) && ! $extra ) {
				$farbe = 'gruen';
			} else {
				$farbe = 'gelb';
			}
		} elseif ( 0 === $n ) {
			$farbe = 'rot';
		} elseif ( $i_u || $i_t || $i_b || $n >= 2 ) {
			$farbe = 'gruen';
		} else {
			$farbe = 'gelb';
		}
		$aus[] = array(
			'name'    => $name,
			'art'     => $art,
			'n'       => $n,
			'wo'      => $wo,
			'farbe'   => $farbe,
			'dichte'  => $dichte,
			'hinweise' => $extra,
			'text'    => 0 === $n ? 'kommt im Text nicht vor.' : $n . 'x im Text' . ( null !== $dichte ? ' (' . round( $dichte, 1 ) . ' %)' : '' ) . ( $wo ? ', auch in: ' . implode( ', ', $wo ) . '.' : '.' ) . ( $extra ? ' ' . implode( ' ', $extra ) : '' ),
		);
	}
	return $aus;
}

/**
 * Geschätzte Breite eines Titels in Pixeln (Schrift wie in den Google-Ergebnissen, 20 px). Grenze etwa 580 px.
 *
 * @param string $t Titel.
 * @return int
 */
function ab_seo_pr_titelbreite( $t ) {
	$b = 0.0;
	foreach ( preg_split( '//u', (string) $t, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
		if ( false !== strpos( "iljtf.,:;'|!()", $c ) ) {
			$b += 0.28;
		} elseif ( false !== strpos( 'mwMW@%', $c ) ) {
			$b += 0.86;
		} elseif ( ' ' === $c ) {
			$b += 0.28;
		} elseif ( preg_match( '/\p{Lu}/u', $c ) ) {
			$b += 0.67;
		} else {
			$b += 0.55;
		}
	}
	return (int) round( $b * 20 );
}

/**
 * Weitere Prüfungen nach Yoast, Ahrefs und Semrush: Titelbreite, Bilder und Alt-Texte, Keyword-Länge,
 * Verteilung des Keywords im Text, Linktext mit dem Keyword.
 *
 * @param string   $titel Titel.
 * @param string   $html Inhalt.
 * @param string   $kw Haupt-Keyword.
 * @param string[] $formen Keyword und Synonyme.
 * @param int      $worte Wörter im Text.
 * @param string   $text Reintext.
 * @return array Punkte wie ab_seo_pr_punkt().
 */
function ab_seo_pr_extra( $titel, $html, $kw, $formen, $worte, $text ) {
	$p = array();
	if ( '' !== $titel ) {
		$px = ab_seo_pr_titelbreite( $titel );
		if ( $px > 580 ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Der Titel ist etwa ' . $px . ' Pixel breit. Google schneidet ab etwa 580 Pixeln ab.' );
		}
	}
	// Bilder und Alt-Texte.
	$bilder = array();
	if ( preg_match_all( '~<img\b[^>]*>~i', (string) $html, $m ) ) {
		$bilder = $m[0];
	}
	if ( ! $bilder ) {
		if ( $worte >= 300 ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Kein Bild im Text. Bilder lockern lange Texte auf und kommen in die Bildersuche.' );
		}
	} else {
		$alts = array();
		$kein = 0;
		$dateiname = 0;
		foreach ( $bilder as $img ) {
			if ( preg_match( '~\balt\s*=\s*(["\'])(.*?)\1~is', $img, $am ) ) {
				$a = trim( html_entity_decode( $am[2], ENT_QUOTES, 'UTF-8' ) );
			} else {
				$a = '';
			}
			if ( '' === $a ) {
				++$kein;
				continue;
			}
			if ( preg_match( '~\.(jpe?g|png|webp|gif)$~i', $a ) || preg_match( '~^(img|dsc|image|bild|foto|screenshot|pxl|p)[-_ ]?\d{2,}~i', $a ) ) {
				++$dateiname;
				continue;
			}
			$alts[] = $a;
		}
		$n = count( $bilder );
		if ( $kein ) {
			$p[] = ab_seo_pr_punkt( 'seo', $kein * 2 > $n ? 'rot' : 'gelb', $kein . ' von ' . $n . ' Bildern haben keinen Alt-Text.' );
		}
		if ( $dateiname ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'gelb', $dateiname . ' Alt-Text(e) sind nur ein Dateiname. Besser kurz beschreiben, was auf dem Bild zu sehen ist.' );
		}
		if ( $formen && $alts ) {
			$treffer = 0;
			$stopft  = 0;
			foreach ( $alts as $a ) {
				$c = ab_seo_pr_zaehlen( $a, $formen );
				if ( $c > 0 ) {
					++$treffer;
				}
				if ( $c > 1 ) {
					++$stopft;
				}
			}
			if ( $stopft ) {
				$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Das Keyword steht in einem Alt-Text mehrfach. Das wirkt gestopft.' );
			} elseif ( 0 === $treffer ) {
				$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Kein Alt-Text nennt das Keyword oder ein Synonym. Bei einem passenden Bild eintragen.' );
			} elseif ( $treffer * 2 > count( $alts ) && count( $alts ) >= 4 ) {
				$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Das Keyword steht in über der Hälfte der Alt-Texte. Besser abwechseln.' );
			} else {
				$p[] = ab_seo_pr_punkt( 'seo', 'gruen', 'Das Keyword oder ein Synonym steht in ' . $treffer . ' Alt-Text(en).' );
			}
		}
	}
	if ( '' === trim( (string) $kw ) ) {
		return $p;
	}
	// Länge des Keywords.
	$w = count( preg_split( '/\s+/u', trim( $kw ), -1, PREG_SPLIT_NO_EMPTY ) );
	if ( $w > 4 ) {
		$p[] = ab_seo_pr_punkt( 'seo', $w > 6 ? 'rot' : 'gelb', 'Das Haupt-Keyword hat ' . $w . ' Wörter. Besser höchstens 4, den Rest als Synonym oder weiteres Keyword eintragen.' );
	}
	// Verteilung: Drittel des Textes.
	if ( $worte >= 300 ) {
		$saetze = ab_seo_pr_saetze( $text );
		$anz    = count( $saetze );
		if ( $anz >= 9 ) {
			$leer = array();
			for ( $i = 0; $i < 3; $i++ ) {
				$teil = implode( ' ', array_slice( $saetze, (int) floor( $anz * $i / 3 ), (int) ( floor( $anz * ( $i + 1 ) / 3 ) - floor( $anz * $i / 3 ) ) ) );
				if ( 0 === ab_seo_pr_zaehlen( $teil, $formen ) ) {
					$leer[] = array( 'im ersten Drittel', 'im mittleren Drittel', 'im letzten Drittel' )[ $i ];
				}
			}
			if ( count( $leer ) >= 2 ) {
				$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Das Keyword fehlt ' . implode( ' und ', $leer ) . ' des Textes. Besser über den ganzen Text verteilen, auch mit Synonymen.' );
			} elseif ( 1 === count( $leer ) ) {
				$p[] = ab_seo_pr_punkt( 'seo', 'gruen', 'Das Keyword ist über den Text verteilt (nur ' . $leer[0] . ' fehlt es).' );
			} else {
				$p[] = ab_seo_pr_punkt( 'seo', 'gruen', 'Das Keyword ist über den ganzen Text verteilt.' );
			}
		}
	}
	// Linktext mit dem Keyword zu einer anderen eigenen Seite.
	if ( preg_match_all( '~<a\b[^>]*href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>~is', (string) $html, $lm, PREG_SET_ORDER ) ) {
		$re   = ab_seo_pr_regex( $kw );
		$eigen = 0;
		foreach ( $lm as $l ) {
			$ziel = $l[2];
			$intern = ( 0 === strpos( $ziel, '/' ) && 0 !== strpos( $ziel, '//' ) ) || ( function_exists( 'home_url' ) && 0 === strpos( $ziel, (string) home_url( '/' ) ) );
			if ( $intern && '' !== $re && preg_match( $re, ab_seo_pr_text( $l[3] ) ) && false === strpos( $ziel, '#' ) ) {
				++$eigen;
			}
		}
		if ( $eigen ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'gelb', $eigen . ' Link(s) mit dem Keyword als Linktext führen auf eine andere Seite. Das kann mit diesem Artikel um das Keyword konkurrieren (Kannibalisierung). Besser einen anderen Linktext nehmen.' );
		}
	}
	return $p;
}

/**
 * Ganze Prüfung.
 *
 * Eingabe: titel (SEO-Titel, leer = auto), titel_auto, beschr, slug, inhalt, kw, syn (Liste), zusatz (Liste von Zeilen „Keyword: Synonym, Synonym“),
 * ausgehend_intern (int), aktualisiert_tage (int|null), autor (bool), doppelt (Titel anderer Artikel mit gleichem Keyword).
 *
 * @param array $a Eingabe.
 * @return array Liste der Punkte plus 'wertung'.
 */
function ab_seo_pruefung( $a ) {
	$a = array_merge(
		array(
			'titel'             => '',
			'titel_auto'        => '',
			'beschr'            => '',
			'slug'              => '',
			'inhalt'            => '',
			'kw'                => '',
			'syn'               => array(),
			'zusatz'            => array(),
			'ausgehend_intern'  => 0,
			'aktualisiert_tage' => null,
			'autor'             => true,
			'doppelt'           => array(),
		),
		$a
	);
	$p      = array();
	$html   = (string) $a['inhalt'];
	$text   = ab_seo_pr_text( $html );
	$worte  = (int) preg_match_all( '/\p{L}[\p{L}\p{N}\'’-]*/u', $text );
	$titel  = '' !== trim( $a['titel'] ) ? trim( $a['titel'] ) : trim( $a['titel_auto'] );
	$beschr = trim( $a['beschr'] );
	$kw     = trim( $a['kw'] );
	$formen = array_values( array_filter( array_merge( array( $kw ), array_map( 'trim', (array) $a['syn'] ) ) ) );
	$p      = array_merge( $p, ab_seo_pr_extra( $titel, $html, $kw, $formen, $worte, $text ) );

	// Absätze, Überschriften.
	$absaetze = array();
	if ( preg_match_all( '~<p\b[^>]*>(.*?)</p>~is', $html, $m ) ) {
		foreach ( $m[1] as $x ) {
			$t = ab_seo_pr_text( $x );
			if ( '' !== $t ) {
				$absaetze[] = $t;
			}
		}
	}
	$ueb = array();
	if ( preg_match_all( '~<h([2-4])\b[^>]*>(.*?)</h\1>~is', $html, $m ) ) {
		foreach ( $m[2] as $x ) {
			$ueb[] = ab_seo_pr_text( $x );
		}
	}
	$erster = '';
	foreach ( $absaetze as $x ) {
		if ( mb_strlen( $x ) >= 40 ) {
			$erster = $x;
			break;
		}
	}

	// ---- SEO: Titel, Beschreibung, Länge.
	$tl = mb_strlen( $titel );
	if ( $tl >= 30 && $tl <= 60 ) {
		$p[] = ab_seo_pr_punkt( 'seo', 'gruen', 'Titel hat ' . $tl . ' Zeichen (gut: 30 bis 60).' );
	} elseif ( $tl > 60 && $tl <= 70 ) {
		$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Titel hat ' . $tl . ' Zeichen. Über etwa 60 wird er in Google bald abgeschnitten.' );
	} else {
		$p[] = ab_seo_pr_punkt( 'seo', 'rot', $tl < 30 ? 'Titel ist mit ' . $tl . ' Zeichen sehr kurz (gut: 30 bis 60).' : 'Titel ist mit ' . $tl . ' Zeichen zu lang (gut: 30 bis 60).' );
	}
	$bl = mb_strlen( $beschr );
	if ( 0 === $bl ) {
		$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Keine eigene Beschreibung. Google nimmt dann den ersten Absatz.' );
	} elseif ( $bl >= 110 && $bl <= 160 ) {
		$p[] = ab_seo_pr_punkt( 'seo', 'gruen', 'Beschreibung hat ' . $bl . ' Zeichen (gut: 110 bis 160).' );
	} else {
		$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Beschreibung hat ' . $bl . ' Zeichen (gut: 110 bis 160).' );
	}
	if ( $worte >= 300 ) {
		$p[] = ab_seo_pr_punkt( 'seo', 'gruen', 'Text hat ' . $worte . ' Wörter.' );
	} else {
		$p[] = ab_seo_pr_punkt( 'seo', $worte >= 150 ? 'gelb' : 'rot', 'Text hat nur ' . $worte . ' Wörter (ab 300 gilt er als ausführlich).' );
	}

	// ---- Keyword.
	if ( '' === $kw ) {
		$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Noch kein Haupt-Keyword gesetzt. Ohne Keyword fallen die Keyword-Prüfungen weg.' );
	} else {
		$im_titel = ab_seo_pr_zaehlen( $titel, $formen ) > 0;
		$p[]      = ab_seo_pr_punkt( 'seo', $im_titel ? 'gruen' : 'rot', $im_titel ? 'Keyword steht im Titel.' : 'Keyword fehlt im SEO-Titel.' );
		if ( $im_titel ) {
			$re = ab_seo_pr_regex( $kw );
			if ( '' !== $re && preg_match( $re, $titel, $mm, PREG_OFFSET_CAPTURE ) && $mm[0][1] > 25 ) {
				$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Das Keyword steht im Titel erst weit hinten. Besser am Anfang.' );
			}
		}
		$in_b = ab_seo_pr_zaehlen( $beschr, $formen ) > 0;
		$p[]  = ab_seo_pr_punkt( 'seo', $in_b ? 'gruen' : 'gelb', $in_b ? 'Keyword steht in der Beschreibung.' : 'Keyword fehlt in der Beschreibung.' );
		$in_s = ab_seo_pr_im_slug( $a['slug'], $formen );
		$p[]  = ab_seo_pr_punkt( 'seo', $in_s ? 'gruen' : 'gelb', $in_s ? 'Keyword steht in der Adresse.' : 'Keyword fehlt in der Adresse (Slug). Bei bestehenden Artikeln nur ändern, wenn nötig, die Weiterleitung legt das Plugin selbst an.' );
		$in_e = ab_seo_pr_zaehlen( $erster, $formen ) > 0;
		$p[]  = ab_seo_pr_punkt( 'seo', $in_e ? 'gruen' : 'gelb', $in_e ? 'Keyword steht im ersten Absatz.' : 'Keyword fehlt im ersten Absatz.' );
		$h_ok = 0;
		foreach ( $ueb as $u ) {
			if ( ab_seo_pr_zaehlen( $u, $formen ) > 0 ) {
				++$h_ok;
			}
		}
		if ( $ueb ) {
			$p[] = ab_seo_pr_punkt( 'seo', $h_ok > 0 ? 'gruen' : 'gelb', $h_ok > 0 ? 'Keyword steht in ' . $h_ok . ' von ' . count( $ueb ) . ' Zwischenüberschriften.' : 'Keyword steht in keiner Zwischenüberschrift.' );
		}
		$n_kw = ab_seo_pr_zaehlen( $text, $formen );
		$dich = $worte ? $n_kw / $worte * 100 : 0;
		if ( 0 === $n_kw ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'rot', 'Das Keyword kommt im Text gar nicht vor.' );
		} elseif ( $worte < 100 ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'gruen', 'Keyword kommt ' . $n_kw . 'x vor (Text unter 100 Wörtern, Dichte wird nicht bewertet).' );
		} elseif ( $dich > 4 ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'rot', 'Keyword kommt ' . $n_kw . 'x vor (' . round( $dich, 1 ) . ' %). Das wirkt überladen, mit Synonymen auflockern.' );
		} elseif ( $dich > 3 ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Keyword kommt ' . $n_kw . 'x vor (' . round( $dich, 1 ) . ' %). Eher hoch, mit Synonymen auflockern.' );
		} elseif ( $dich < 0.3 && $worte >= 300 ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'gelb', 'Keyword kommt nur ' . $n_kw . 'x vor (' . round( $dich, 1 ) . ' %). Gut sind etwa 0,5 bis 3 %.' );
		} else {
			$p[] = ab_seo_pr_punkt( 'seo', 'gruen', 'Keyword kommt ' . $n_kw . 'x vor (' . round( $dich, 1 ) . ' %).' );
		}
		foreach ( ab_seo_pr_kw_ampel( $titel, $beschr, $html, $kw, $a['syn'], array() ) as $hk ) {
			foreach ( (array) $hk['hinweise'] as $hw ) {
				if ( 0 !== strpos( $hw, 'Dichte' ) ) {
					$p[] = ab_seo_pr_punkt( 'seo', 'gelb', $hw );
				}
			}
		}
		if ( $a['doppelt'] ) {
			$p[] = ab_seo_pr_punkt( 'seo', 'rot', 'Dasselbe Haupt-Keyword nutzt schon: ' . implode( ', ', array_slice( (array) $a['doppelt'], 0, 3 ) ) . '. Das kann sich in Google gegenseitig Konkurrenz machen.' );
		} else {
			$p[] = ab_seo_pr_punkt( 'seo', 'gruen', 'Kein anderer Artikel nutzt dieses Haupt-Keyword.' );
		}
	}
	// Weitere Keywords: je ein kurzer Check (Regeln siehe ab_seo_pr_kw_ampel).
	foreach ( ab_seo_pr_kw_ampel( $titel, $beschr, $html, $kw, $a['syn'], $a['zusatz'] ) as $k ) {
		if ( 'weitere' === $k['art'] ) {
			$p[] = ab_seo_pr_punkt( 'seo', $k['farbe'], 'Weiteres Keyword „' . $k['name'] . '“: ' . $k['text'] );
		}
	}

	// ---- Links und Bilder.
	if ( $a['ausgehend_intern'] > 0 ) {
		$p[] = ab_seo_pr_punkt( 'links', 'gruen', $a['ausgehend_intern'] . ' interne(r) Link(s) im Text.' );
	} else {
		$p[] = ab_seo_pr_punkt( 'links', 'gelb', 'Der Text verlinkt keinen anderen eigenen Artikel.' );
	}
	$bilder = 0;
	$ohne   = 0;
	$kw_alt = false;
	if ( preg_match_all( '~<img\b[^>]*>~i', $html, $m ) ) {
		foreach ( $m[0] as $tag ) {
			++$bilder;
			$alt = '';
			if ( preg_match( '~\balt\s*=\s*("([^"]*)"|\'([^\']*)\')~i', $tag, $q ) ) {
				$alt = trim( $q[2] . ( isset( $q[3] ) ? $q[3] : '' ) );
			}
			if ( '' === $alt ) {
				++$ohne;
			} elseif ( '' !== $kw && ab_seo_pr_zaehlen( $alt, $formen ) ) {
				$kw_alt = true;
			}
		}
	}
	if ( $bilder ) {
		$p[] = ab_seo_pr_punkt( 'seo', 0 === $ohne ? 'gruen' : 'gelb', 0 === $ohne ? 'Alle ' . $bilder . ' Bilder haben einen Alt-Text.' : $ohne . ' von ' . $bilder . ' Bildern ohne Alt-Text.' );
		if ( '' !== $kw ) {
			$p[] = ab_seo_pr_punkt( 'seo', $kw_alt ? 'gruen' : 'gelb', $kw_alt ? 'Das Keyword steht in einem Alt-Text.' : 'Kein Alt-Text enthält das Keyword (nur wo es passt).' );
		}
	}

	// ---- Lesbarkeit.
	$saetze = preg_split( '/(?<=[.!?…])\s+(?=[\p{Lu}„"»(\d])/u', implode( ' ', $absaetze ), -1, PREG_SPLIT_NO_EMPTY );
	$ns     = count( $saetze );
	if ( $ns >= 3 ) {
		$lang = 0;
		$ueber = 0;
		$trans = 0;
		$passiv = 0;
		$uw    = '~(?<![\p{L}])(aber|auch|außerdem|ausserdem|dabei|daher|darum|deshalb|deswegen|dann|denn|doch|jedoch|trotzdem|zudem|zusätzlich|also|folglich|schließlich|zunächst|danach|dagegen|dennoch|sondern|weil|obwohl|während|damit|bevor|nachdem|sobald|falls|wenn|so|somit|zum beispiel|zunaechst|außerdem|zuerst|zuletzt|erstens|zweitens|kurz gesagt|insgesamt|allerdings|stattdessen|dadurch|hingegen|ebenso|ebenfalls|schon|noch|nur)(?![\p{L}])~iu';
		foreach ( $saetze as $s ) {
			$w = preg_match_all( '/\p{L}[\p{L}\p{N}\'’-]*/u', $s );
			if ( $w > 20 ) {
				++$lang;
			}
			if ( preg_match( $uw, $s ) ) {
				++$trans;
			}
			if ( preg_match( '~\b(wird|werden|wurde|wurden|worden|wurdest)\b(\s+\S+){0,4}\s+(ge\p{L}+(t|en)|\p{L}+iert)\b~iu', $s ) ) {
				++$passiv;
			}
		}
		$anteil = $lang / $ns * 100;
		$p[]    = ab_seo_pr_punkt( 'lesen', $anteil <= 25 ? 'gruen' : ( $anteil <= 35 ? 'gelb' : 'rot' ), round( $anteil ) . ' % der Sätze haben über 20 Wörter (gut: höchstens 25 %).' );
		$ta     = $trans / $ns * 100;
		$p[]    = ab_seo_pr_punkt( 'lesen', $ta >= 30 ? 'gruen' : ( $ta >= 20 ? 'gelb' : 'rot' ), round( $ta ) . ' % der Sätze enthalten ein Übergangswort wie „aber“, „deshalb“, „dann“ (gut: mindestens 30 %).' );
		$pa     = $passiv / $ns * 100;
		$p[]    = ab_seo_pr_punkt( 'lesen', $pa <= 10 ? 'gruen' : ( $pa <= 20 ? 'gelb' : 'rot' ), round( $pa ) . ' % Passivsätze (gut: höchstens 10 %).' );
		// Gleicher Satzanfang dreimal hintereinander.
		$serie = 0;
		$max   = 0;
		$prev  = '';
		foreach ( $saetze as $s ) {
			$erstes = mb_strtolower( strtok( $s, ' ' ) );
			$serie  = ( $erstes === $prev ) ? $serie + 1 : 1;
			$max    = max( $max, $serie );
			$prev   = $erstes;
		}
		$p[] = ab_seo_pr_punkt( 'lesen', $max >= 3 ? 'gelb' : 'gruen', $max >= 3 ? 'Drei Sätze hintereinander beginnen mit demselben Wort.' : 'Die Satzanfänge wechseln.' );
	}
	$lang_abs = 0;
	foreach ( $absaetze as $x ) {
		if ( preg_match_all( '/\p{L}[\p{L}\p{N}\'’-]*/u', $x ) > 150 ) {
			++$lang_abs;
		}
	}
	if ( $absaetze ) {
		$p[] = ab_seo_pr_punkt( 'lesen', 0 === $lang_abs ? 'gruen' : 'gelb', 0 === $lang_abs ? 'Kein Absatz ist länger als 150 Wörter.' : $lang_abs . ' Absatz/Absätze mit über 150 Wörtern. Besser teilen.' );
	}
	if ( $worte > 300 ) {
		// Abschnitte ohne Zwischenüberschrift.
		$teile = preg_split( '~<h[2-4]\b.*?</h[2-4]>~is', $html );
		$max_w = 0;
		foreach ( $teile as $t ) {
			$max_w = max( $max_w, (int) preg_match_all( '/\p{L}[\p{L}\p{N}\'’-]*/u', ab_seo_pr_text( $t ) ) );
		}
		$p[] = ab_seo_pr_punkt( 'lesen', $max_w <= 300 ? 'gruen' : ( $max_w <= 400 ? 'gelb' : 'rot' ), $max_w <= 300 ? 'Zwischenüberschriften gliedern den Text gut.' : 'Ein Abschnitt hat ' . $max_w . ' Wörter ohne Zwischenüberschrift (gut: höchstens 300).' );
	}

	// ---- GEO (KI-Suche).
	if ( $erster ) {
		$w1  = preg_match_all( '/\p{L}[\p{L}\p{N}\'’-]*/u', $erster );
		$p[] = ab_seo_pr_punkt( 'geo', $w1 <= 60 ? 'gruen' : 'gelb', $w1 <= 60 ? 'Der erste Absatz ist kurz genug (' . $w1 . ' Wörter), um als direkte Antwort zitiert zu werden.' : 'Der erste Absatz hat ' . $w1 . ' Wörter. KI-Suchen zitieren lieber eine Antwort in 40 bis 60 Wörtern am Anfang.' );
	}
	$fragen = 0;
	foreach ( $ueb as $u ) {
		if ( '?' === substr( $u, -1 ) ) {
			++$fragen;
		}
	}
	$p[] = ab_seo_pr_punkt( 'geo', $fragen > 0 ? 'gruen' : 'gelb', $fragen > 0 ? $fragen . ' Zwischenüberschrift(en) als Frage, das passt zu dem, was Menschen die KI fragen.' : 'Keine Zwischenüberschrift als Frage. Fragen wie „Was hilft gegen …?“ passen zu KI-Suchen.' );
	$liste = (bool) preg_match( '~<(ul|ol|table)\b~i', $html );
	$p[]   = ab_seo_pr_punkt( 'geo', $liste ? 'gruen' : 'gelb', $liste ? 'Liste oder Tabelle vorhanden, die KI-Suchen leicht übernehmen.' : 'Weder Liste noch Tabelle. Aufzählungen werden gern zitiert.' );
	$extern = false;
	if ( preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\'](https?://[^"\']+)["\']~i', $html, $m ) ) {
		$host = function_exists( 'home_url' ) ? preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) : '';
		foreach ( $m[1] as $u ) {
			if ( preg_replace( '/^www\./', '', strtolower( (string) parse_url( $u, PHP_URL_HOST ) ) ) !== $host ) {
				$extern = true;
				break;
			}
		}
	}
	$p[] = ab_seo_pr_punkt( 'geo', $extern ? 'gruen' : 'gelb', $extern ? 'Mindestens eine Quelle außerhalb der Seite ist verlinkt.' : 'Keine Quelle verlinkt. Belegte Aussagen werden von KI-Suchen eher zitiert.' );
	if ( null !== $a['aktualisiert_tage'] ) {
		$t   = (int) $a['aktualisiert_tage'];
		$p[] = ab_seo_pr_punkt( 'geo', $t <= 365 ? 'gruen' : 'gelb', $t <= 365 ? 'Zuletzt vor ' . $t . ' Tagen aktualisiert.' : 'Seit über einem Jahr nicht aktualisiert. Aktuelle Seiten werden häufiger zitiert.' );
	}
	$p[] = ab_seo_pr_punkt( 'geo', $a['autor'] ? 'gruen' : 'gelb', $a['autor'] ? 'Autor ist erkennbar.' : 'Kein Autor erkennbar.' );

	$z = array( 'gruen' => 0, 'gelb' => 0, 'rot' => 0 );
	foreach ( $p as $x ) {
		++$z[ $x['farbe'] ];
	}
	$n = array_sum( $z );
	return array(
		'punkte'  => $p,
		'wertung' => $n ? (int) round( ( $z['gruen'] + 0.5 * $z['gelb'] ) / $n * 100 ) : 0,
		'zahl'    => $z,
	);
}

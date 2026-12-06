<?php
/**
 * Kannibalisierungsschutz: erkennt Artikel, die auf dasselbe Suchthema zielen und sich in Google gegenseitig Konkurrenz machen.
 *
 * Rot  = dasselbe Haupt-Keyword (oder gleiche Wortstämme).
 * Gelb = sehr ähnliches Keyword / Synonym überschneidet sich / der Titel eines anderen Artikels enthält das Haupt-Keyword.
 *
 * Warnlampen: Editor-Box, SEO-Ampel, Zahl am Menüpunkt „1AB SEO“, Reiter „Kannibalisierung“.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wortstämme eines Ausdrucks ohne Füllwörter.
 *
 * @param string $s Text.
 * @return string[]
 */
function ab_seo_kb_stamme( $s ) {
	$stop  = array( 'im', 'in', 'am', 'an', 'auf', 'aus', 'bei', 'mit', 'von', 'vom', 'zu', 'zum', 'zur', 'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einen', 'und', 'oder', 'für', 'fuer', 'gegen', 'was', 'wie', 'wo', 'ist', 'sind', 'the', 'a', 'of', 'to', 'for', 'and', 'in' );
	$w     = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( (string) $s ), -1, PREG_SPLIT_NO_EMPTY );
	$stamm = array();
	foreach ( $w as $x ) {
		if ( in_array( $x, $stop, true ) ) {
			continue;
		}
		$stamm[] = preg_replace( '/(en|er|es|e|n|s)$/u', '', $x ) ?: $x;
	}
	return array_values( array_unique( $stamm ) );
}

/**
 * Ähnlichkeit zweier Stammmengen (0 bis 1).
 *
 * @param string[] $a Menge A.
 * @param string[] $b Menge B.
 * @return float
 */
function ab_seo_kb_aehnlich( $a, $b ) {
	if ( ! $a || ! $b ) {
		return 0.0;
	}
	$gem = count( array_intersect( $a, $b ) );
	$alle = count( array_unique( array_merge( $a, $b ) ) );
	return $alle ? $gem / $alle : 0.0;
}

/**
 * Basisdaten aller Artikel mit Keyword (zwischengespeichert).
 *
 * @return array<int,array>
 */
function ab_seo_kb_basis() {
	$z = get_transient( 'ab_seo_kb_v1' );
	if ( is_array( $z ) ) {
		return $z;
	}
	$ps = get_posts(
		array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => 2000,
			'no_found_rows'  => true,
		)
	);
	$d = array();
	foreach ( $ps as $s ) {
		$k = ab_seo_keywords( $s->ID );
		if ( '' === $k['kw'] ) {
			continue;
		}
		$formen = array_merge( array( $k['kw'] ), $k['syn'] );
		foreach ( $k['zusatz'] as $zl ) {
			$t        = explode( ':', $zl, 2 );
			$formen[] = trim( $t[0] );
		}
		$d[ $s->ID ] = array(
			'id'     => $s->ID,
			'titel'  => wp_strip_all_tags( get_the_title( $s ) ),
			'seo_t'  => (string) get_post_meta( $s->ID, '_ab_seo_titel', true ),
			'kw'     => $k['kw'],
			'syn'    => $k['syn'],
			'formen' => array_values( array_filter( $formen ) ),
			'edit'   => get_edit_post_link( $s->ID, 'raw' ),
		);
	}
	set_transient( 'ab_seo_kb_v1', $d, 12 * HOUR_IN_SECONDS );
	return $d;
}

foreach ( array( 'save_post', 'deleted_post' ) as $ab_seo_h ) {
	add_action(
		$ab_seo_h,
		function () {
			delete_transient( 'ab_seo_kb_v1' );
			delete_transient( 'ab_seo_kb_paare_v1' );
			delete_transient( 'ab_seo_kb_weitere_v1' );
		}
	);
}

/**
 * Vergleich eines Artikels A (Keyword-Daten) mit einem anderen Artikel B.
 *
 * @param array $a kw, syn, formen
 * @param array $b Eintrag aus ab_seo_kb_basis().
 * @return array|null farbe, grund, tipp
 */
function ab_seo_kb_vergleich( $a, $b ) {
	$sa = ab_seo_kb_stamme( $a['kw'] );
	$sb = ab_seo_kb_stamme( $b['kw'] );
	if ( ! $sa || ! $sb ) {
		return null;
	}
	if ( count( $sa ) === count( $sb ) && ! array_diff( $sa, $sb ) ) {
		return array(
			'farbe' => 'rot',
			'grund' => 'Haupt-Keyword ist dasselbe („' . $a['kw'] . '“ und „' . $b['kw'] . '“).',
			'tipp'  => 'Einen der beiden Artikel auf ein anderes Keyword ausrichten oder beide zusammenführen und den schwächeren per 301 auf den stärkeren leiten.',
		);
	}
	if ( ab_seo_kb_aehnlich( $sa, $sb ) >= 0.67 ) {
		return array(
			'farbe' => 'gelb',
			'grund' => 'Die Haupt-Keywords sind fast gleich („' . $a['kw'] . '“ und „' . $b['kw'] . '“).',
			'tipp'  => 'Prüfen, ob beide Artikel dieselbe Suchfrage beantworten. Wenn ja: zusammenführen. Wenn nein: Keyword und Titel klarer trennen.',
		);
	}
	// Synonym oder weiteres Keyword des einen ist Haupt-Keyword des anderen.
	foreach ( $a['formen'] as $f ) {
		$sf = ab_seo_kb_stamme( $f );
		if ( $sf && count( $sf ) === count( $sb ) && ! array_diff( $sf, $sb ) ) {
			return array(
				'farbe' => 'gelb',
				'grund' => '„' . $f . '“ (Synonym oder weiteres Keyword) ist das Haupt-Keyword des anderen Artikels.',
				'tipp'  => 'Das Synonym aus diesem Artikel nehmen oder auf den anderen Artikel verlinken.',
			);
		}
	}
	foreach ( $b['formen'] as $f ) {
		$sf = ab_seo_kb_stamme( $f );
		if ( $sf && count( $sf ) === count( $sa ) && ! array_diff( $sf, $sa ) ) {
			return array(
				'farbe' => 'gelb',
				'grund' => 'Das Haupt-Keyword „' . $a['kw'] . '“ steht beim anderen Artikel als Synonym oder weiteres Keyword.',
				'tipp'  => 'Beim anderen Artikel prüfen, ob das Keyword dort wirklich nötig ist.',
			);
		}
	}
	// Titel des anderen Artikels enthält mein Haupt-Keyword (nur bei mindestens zwei Wörtern, sonst zu viele Treffer).
	if ( count( $sa ) >= 2 ) {
		$st = ab_seo_kb_stamme( '' !== trim( $b['seo_t'] ) ? $b['seo_t'] : $b['titel'] );
		if ( ! array_diff( $sa, $st ) ) {
			return array(
				'farbe' => 'gelb',
				'grund' => 'Der Titel des anderen Artikels enthält das Keyword „' . $a['kw'] . '“.',
				'tipp'  => 'Titel eines der beiden Artikels so ändern, dass nur einer dieses Keyword trägt.',
			);
		}
	}
	return null;
}

/**
 * Konflikte eines Artikels (im Editor, mit dem Stand der Felder).
 *
 * @param int    $id      Beitrag (0 bei neu).
 * @param string $kw      Haupt-Keyword.
 * @param array  $syn     Synonyme.
 * @param array  $zusatz  Zeilen weiterer Keywords.
 * @return array[] farbe, text
 */
function ab_seo_kb_fuer( $id, $kw, $syn, $zusatz ) {
	$aus = array();
	if ( '' === trim( $kw ) ) {
		return $aus;
	}
	$formen = array_merge( array( $kw ), $syn );
	foreach ( $zusatz as $zl ) {
		$t        = explode( ':', $zl, 2 );
		$formen[] = trim( $t[0] );
	}
	$a = array( 'kw' => $kw, 'syn' => $syn, 'formen' => array_filter( $formen ) );
	foreach ( ab_seo_kb_basis() as $b ) {
		if ( (int) $b['id'] === (int) $id ) {
			continue;
		}
		$v = ab_seo_kb_vergleich( $a, $b );
		if ( $v ) {
			$aus[] = array( 'farbe' => $v['farbe'], 'text' => 'Konkurriert mit „' . $b['titel'] . '“: ' . $v['grund'] . ' ' . $v['tipp'], 'edit' => $b['edit'] );
		}
	}
	return $aus;
}

/**
 * Alle Paare mit Konflikt (zwischengespeichert).
 *
 * @return array[] a, b (Einträge), farbe, grund, tipp
 */
function ab_seo_kb_paare() {
	$z = get_transient( 'ab_seo_kb_paare_v1' );
	if ( is_array( $z ) ) {
		return $z;
	}
	$b     = array_values( ab_seo_kb_basis() );
	$paare = array();
	$n     = count( $b );
	for ( $i = 0; $i < $n; $i++ ) {
		for ( $j = $i + 1; $j < $n; $j++ ) {
			$v = ab_seo_kb_vergleich( $b[ $i ], $b[ $j ] );
			if ( ! $v ) {
				$v = ab_seo_kb_vergleich( $b[ $j ], $b[ $i ] );
			}
			if ( $v ) {
				$paare[] = array( 'a' => $b[ $i ], 'b' => $b[ $j ], 'farbe' => $v['farbe'], 'grund' => $v['grund'], 'tipp' => $v['tipp'] );
			}
		}
	}
	usort(
		$paare,
		function ( $x, $y ) {
			return ( 'rot' === $y['farbe'] ) <=> ( 'rot' === $x['farbe'] );
		}
	);
	set_transient( 'ab_seo_kb_paare_v1', $paare, 12 * HOUR_IN_SECONDS );
	return $paare;
}


/**
 * Weitere Warnungen über alle veröffentlichten Seiten: fast gleiche Titel und Beschreibungen,
 * gleicher Linktext auf verschiedene Artikel.
 *
 * @return array titel (Paare), beschr (Paare), anker (Liste)
 */
function ab_seo_kb_weitere() {
	$z = get_transient( 'ab_seo_kb_weitere_v1' );
	if ( is_array( $z ) ) {
		return $z;
	}
	$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$ps   = get_posts(
		array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => 'publish',
			'posts_per_page' => 2000,
			'no_found_rows'  => true,
		)
	);
	$info = array();
	$pfad = array();
	foreach ( $ps as $s ) {
		$ti            = wp_strip_all_tags( get_the_title( $s ) );
		$hand          = trim( (string) get_post_meta( $s->ID, '_ab_seo_titel', true ) );
		$info[ $s->ID ] = array(
			'titel' => $ti,
			'st'    => ab_seo_kb_stamme( '' !== $hand ? $hand : $ti ),
			'sb'    => ab_seo_kb_stamme( (string) get_post_meta( $s->ID, '_ab_seo_beschr', true ) ),
			'edit'  => get_edit_post_link( $s->ID, 'raw' ),
		);
		$pf = ab_seo_ampel_intern( get_permalink( $s ), $host );
		if ( '' !== $pf ) {
			$pfad[ $pf ] = $s->ID;
		}
	}
	$paare = function ( $feld, $min_woerter ) use ( $info ) {
		$ids = array_keys( $info );
		$aus = array();
		$n   = count( $ids );
		for ( $i = 0; $i < $n; $i++ ) {
			for ( $j = $i + 1; $j < $n; $j++ ) {
				$a = $info[ $ids[ $i ] ][ $feld ];
				$b = $info[ $ids[ $j ] ][ $feld ];
				if ( count( $a ) >= $min_woerter && count( $b ) >= $min_woerter && ab_seo_kb_aehnlich( $a, $b ) >= 0.8 ) {
					$aus[] = array( $info[ $ids[ $i ] ], $info[ $ids[ $j ] ] );
				}
			}
		}
		return $aus;
	};
	$egal  = array( 'hier', 'mehr', 'weiterlesen', 'mehr erfahren', 'mehr lesen', 'zum artikel', 'hier klicken', 'link', 'klicken', 'lesen', 'artikel', 'zur seite', 'siehe', 'hier lesen', 'details' );
	$anker = array();
	foreach ( $ps as $s ) {
		if ( ! preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</a>~is', (string) $s->post_content, $m, PREG_SET_ORDER ) ) {
			continue;
		}
		foreach ( $m as $x ) {
			$pf = ab_seo_ampel_intern( $x[1], $host );
			if ( '' === $pf || ! isset( $pfad[ $pf ] ) || $pfad[ $pf ] === $s->ID ) {
				continue;
			}
			$t = mb_strtolower( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $x[2] ) ) ) );
			if ( mb_strlen( $t ) < 4 || in_array( $t, $egal, true ) ) {
				continue;
			}
			$anker[ $t ][ $pfad[ $pf ] ][ $s->ID ] = true;
		}
	}
	$liste = array();
	foreach ( $anker as $t => $ziele ) {
		if ( count( $ziele ) > 1 ) {
			$z2 = array();
			foreach ( $ziele as $zid => $von ) {
				$z2[] = array( $info[ $zid ]['titel'], $info[ $zid ]['edit'], count( $von ) );
			}
			$liste[] = array( 'text' => $t, 'ziele' => $z2 );
		}
	}
	$z = array(
		'titel'  => $paare( 'st', 2 ),
		'beschr' => $paare( 'sb', 4 ),
		'anker'  => $liste,
	);
	set_transient( 'ab_seo_kb_weitere_v1', $z, 12 * HOUR_IN_SECONDS );
	return $z;
}

/**
 * Zahl der Warnungen (rot zählt voll, gelb mit).
 *
 * @return array rot, gelb
 */
function ab_seo_kb_zahlen() {
	$r = 0;
	$g = 0;
	foreach ( ab_seo_kb_paare() as $p ) {
		if ( 'rot' === $p['farbe'] ) {
			++$r;
		} else {
			++$g;
		}
	}
	$w = ab_seo_kb_weitere();
	$g += count( $w['titel'] ) + count( $w['beschr'] ) + count( $w['anker'] );
	return array( 'rot' => $r, 'gelb' => $g );
}

/**
 * Reiter „Kannibalisierung“.
 */
function ab_seo_kb_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['ab_seo_kb_neu'] ) && check_admin_referer( 'ab_seo_kb', '_wpnonce_kb' ) ) {
		delete_transient( 'ab_seo_kb_v1' );
		delete_transient( 'ab_seo_kb_paare_v1' );
			delete_transient( 'ab_seo_kb_weitere_v1' );
	}
	$basis = ab_seo_kb_basis();
	$paare = ab_seo_kb_paare();
	$z     = ab_seo_kb_zahlen();
	echo '<div class="wrap"><h1>1AB SEO &amp; Social</h1>';
	ab_seo_reiter( 'kannibal' );
	echo '<p>Kannibalisierung heißt: Zwei Artikel zielen auf dasselbe Suchthema, und Google weiß nicht, welchen es zeigen soll. Beide rutschen dann oft nach hinten. Geprüft wird über das <strong>Haupt-Keyword</strong>, die Synonyme und weiteren Keywords im Editor-Feld. Artikel ohne Keyword werden nicht geprüft.</p>';
	echo '<p><span style="color:#c0392b;font-weight:600">' . (int) $z['rot'] . ' rot</span> (gleiches Keyword), <span style="color:#b7791f;font-weight:600">' . (int) $z['gelb'] . ' gelb</span> (ähnlich), <strong>' . count( $basis ) . '</strong> Artikel mit Keyword. <form method="post" style="display:inline">';
	wp_nonce_field( 'ab_seo_kb', '_wpnonce_kb' );
	echo '<button class="button" name="ab_seo_kb_neu" value="1">Neu prüfen</button></form></p>';
	if ( ! $basis ) {
		echo '<p class="description">Noch kein Artikel hat ein Haupt-Keyword. Das Keyword trägst Du im Editor in der Box „1AB SEO“ ein.</p>';
	} elseif ( ! $paare ) {
		echo '<div class="notice notice-success inline"><p>Keine Keyword-Kannibalisierung gefunden.</p></div>';
	} else {
		echo '<h2>Keywords</h2><table class="widefat striped"><thead><tr><th style="width:60px">Lampe</th><th>Artikel A</th><th>Artikel B</th><th>Grund und Empfehlung</th></tr></thead><tbody>';
		foreach ( $paare as $p ) {
			$f = 'rot' === $p['farbe'] ? '#c0392b' : '#b7791f';
			echo '<tr><td><span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:' . esc_attr( $f ) . '"></span></td><td><a href="' . esc_url( $p['a']['edit'] ) . '"><strong>' . esc_html( $p['a']['titel'] ) . '</strong></a><br><span class="description">' . esc_html( $p['a']['kw'] ) . '</span></td><td><a href="' . esc_url( $p['b']['edit'] ) . '"><strong>' . esc_html( $p['b']['titel'] ) . '</strong></a><br><span class="description">' . esc_html( $p['b']['kw'] ) . '</span></td><td>' . esc_html( $p['grund'] ) . '<br><em>' . esc_html( $p['tipp'] ) . '</em></td></tr>';
		}
		echo '</tbody></table>';
	}
	$w = ab_seo_kb_weitere();
	foreach ( array( 'titel' => 'Fast gleiche Titel', 'beschr' => 'Fast gleiche Beschreibungen' ) as $k => $ue ) {
		echo '<h2>' . esc_html( $ue ) . '</h2>';
		if ( ! $w[ $k ] ) {
			echo '<p class="description">Keine gefunden.</p>';
			continue;
		}
		echo '<table class="widefat striped"><tbody>';
		foreach ( $w[ $k ] as $pa ) {
			echo '<tr><td><span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:#b7791f"></span></td><td><a href="' . esc_url( $pa[0]['edit'] ) . '">' . esc_html( $pa[0]['titel'] ) . '</a></td><td><a href="' . esc_url( $pa[1]['edit'] ) . '">' . esc_html( $pa[1]['titel'] ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '<h2>Gleicher Linktext auf verschiedene Artikel</h2>';
	if ( ! $w['anker'] ) {
		echo '<p class="description">Keine gefunden.</p>';
	} else {
		echo '<p class="description">Wenn derselbe Linktext mal hierhin und mal dorthin führt, weiß Google nicht, welcher Artikel für diesen Begriff gemeint ist.</p><table class="widefat striped"><tbody>';
		foreach ( $w['anker'] as $x ) {
			$l = array();
			foreach ( $x['ziele'] as $zl ) {
				$l[] = '<a href="' . esc_url( $zl[1] ) . '">' . esc_html( $zl[0] ) . '</a> (' . (int) $zl[2] . 'x)';
			}
			echo '<tr><td><span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:#b7791f"></span></td><td><strong>„' . esc_html( $x['text'] ) . '“</strong></td><td>' . wp_kses( implode( ', ', $l ), array( 'a' => array( 'href' => array() ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

/**
 * Warnzahl am Menüpunkt „1AB SEO“ (rote Blase) und Hinweis im Backend.
 */
add_action(
	'admin_menu',
	function () {
		global $menu;
		if ( ! is_array( $menu ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$z = ab_seo_kb_zahlen();
		$n = $z['rot'] + $z['gelb'];
		if ( ! $n ) {
			return;
		}
		foreach ( $menu as $k => $m ) {
			if ( isset( $m[2] ) && 'ab-seo' === $m[2] ) {
				$menu[ $k ][0] .= ' <span class="awaiting-mod count-' . (int) $n . '" title="Kannibalisierung"><span class="pending-count">' . (int) $n . '</span></span>'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
			}
		}
	},
	99
);

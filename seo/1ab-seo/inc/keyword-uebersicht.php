<?php
/**
 * Keyword-Ampel und SEO-Übersicht (nur im Backend, Besucher sehen nichts davon):
 * - Spalten in den Listen Seiten und Beiträge: SEO, Lesbarkeit, Keyword, Externe Links (wie früher bei Yoast),
 * - Reiter „Keyword-Übersicht“ mit allen Artikeln, Haupt- und weiteren Keywords als Ampel, Filter nach Farbe,
 * - Hilfsfunktionen für die Keyword-Ampel im Editor (inc/editor.php).
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Farbpunkt als HTML.
 *
 * @param string $farbe gruen, gelb, rot oder grau.
 * @param string $titel Erklärung beim Darüberfahren.
 * @return string
 */
function ab_seo_ku_punkt( $farbe, $titel = '' ) {
	$f = array(
		'gruen' => '#1a7f37',
		'gelb'  => '#b7791f',
		'rot'   => '#c0392b',
		'grau'  => '#a7aaad',
	);
	$c = isset( $f[ $farbe ] ) ? $f[ $farbe ] : $f['grau'];
	return '<span title="' . esc_attr( $titel ) . '" style="display:inline-block;width:11px;height:11px;border-radius:50%;background:' . esc_attr( $c ) . ';vertical-align:middle;margin-right:5px"></span>';
}

/**
 * Schlechteste Farbe einer Liste.
 *
 * @param string[] $farben Farben.
 * @return string
 */
function ab_seo_ku_schlechteste( $farben ) {
	if ( ! $farben ) {
		return 'grau';
	}
	if ( in_array( 'rot', $farben, true ) ) {
		return 'rot';
	}
	if ( in_array( 'gelb', $farben, true ) ) {
		return 'gelb';
	}
	return 'gruen';
}

/**
 * Zusammenfassung der Prüfung eines Beitrags (zwischengespeichert im Beitrags-Feld _ab_seo_ku, solange sich nichts ändert).
 *
 * @param WP_Post $p Beitrag.
 * @return array kw (Liste aus ab_seo_pr_kw_ampel), kw_farbe, seo_farbe, seo_wert, lesen_farbe, extern, intern_aus, worte, haupt
 */
function ab_seo_ku_daten( $p ) {
	$k      = ab_seo_keywords( $p->ID );
	$titel  = (string) get_post_meta( $p->ID, '_ab_seo_titel', true );
	$beschr = (string) get_post_meta( $p->ID, '_ab_seo_beschr', true );
	$sig    = md5( implode( '|', array( $p->post_modified_gmt, strlen( $p->post_content ), $p->post_name, $p->post_title, $titel, $beschr, $k['kw'], implode( ',', $k['syn'] ), implode( "\n", $k['zusatz'] ), AB_SEO_VERSION ) ) );
	$z      = get_post_meta( $p->ID, '_ab_seo_ku', true );
	if ( is_array( $z ) && isset( $z['sig'], $z['d'] ) && $z['sig'] === $sig ) {
		return $z['d'];
	}
	$inhalt = (string) $p->post_content;
	$prof   = ab_seo_profil();
	$auto_t = wp_strip_all_tags( $p->post_title ) . ' ' . ab_seo_trenner() . ' ' . $prof['name'];
	$auto_b = '' !== trim( (string) $p->post_excerpt ) ? (string) $p->post_excerpt : ab_seo_erster_absatz( $inhalt );
	$besch  = '' !== trim( $beschr ) ? $beschr : ab_seo_kuerzen( $auto_b, 170 );
	$host   = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$intern = 0;
	$extern = 0;
	if ( preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']~i', $inhalt, $m ) ) {
		foreach ( $m[1] as $h ) {
			if ( '' !== ab_seo_ampel_intern( $h, $host ) ) {
				++$intern;
			} elseif ( preg_match( '~^https?://~i', $h ) ) {
				++$extern;
			}
		}
	}
	$er = ab_seo_pruefung(
		array(
			'titel'            => $titel,
			'titel_auto'       => $auto_t,
			'beschr'           => $besch,
			'slug'             => $p->post_name,
			'inhalt'           => $inhalt,
			'kw'               => $k['kw'],
			'syn'              => $k['syn'],
			'zusatz'           => $k['zusatz'],
			'ausgehend_intern' => $intern,
		)
	);
	$kw = ab_seo_pr_kw_ampel( '' !== trim( $titel ) ? $titel : $auto_t, $besch, $inhalt, $k['kw'], $k['syn'], $k['zusatz'] );
	$sg = 0;
	$sn = 0;
	$lr = array();
	foreach ( $er['punkte'] as $x ) {
		if ( 'seo' === $x['gruppe'] ) {
			++$sn;
			$sg += 'gruen' === $x['farbe'] ? 1 : ( 'gelb' === $x['farbe'] ? 0.5 : 0 );
		} elseif ( 'lesen' === $x['gruppe'] ) {
			$lr[] = $x['farbe'];
		}
	}
	$anteil = $sn ? $sg / $sn : 0;
	$gelbe  = count( array_filter( $lr, function ( $f ) {
		return 'gelb' === $f;
	} ) );
	if ( ! $lr ) {
		$lesen = 'grau';
	} elseif ( in_array( 'rot', $lr, true ) ) {
		$lesen = 'rot';
	} else {
		$lesen = $gelbe >= 2 ? 'gelb' : 'gruen';
	}
	$d = array(
		'haupt'       => $k['kw'],
		'kw'          => $kw,
		'kw_farbe'    => $kw ? ab_seo_ku_schlechteste( array_column( $kw, 'farbe' ) ) : 'grau',
		'seo_farbe'   => '' === $k['kw'] ? 'gelb' : ( $anteil >= 0.75 ? 'gruen' : ( $anteil >= 0.5 ? 'gelb' : 'rot' ) ),
		'seo_wert'    => (int) round( $anteil * 100 ),
		'lesen_farbe' => $lesen,
		'dichte'      => ( $kw && 'haupt' === $kw[0]['art'] ) ? $kw[0]['dichte'] : null,
		'extern'      => $extern,
		'intern_aus'  => $intern,
		'worte'       => (int) preg_match_all( '/\p{L}[\p{L}\p{N}\'’-]*/u', ab_seo_pr_text( $inhalt ) ),
	);
	update_post_meta( $p->ID, '_ab_seo_ku', array( 'sig' => $sig, 'd' => $d ) );
	return $d;
}

/**
 * Keyword-Ampel als HTML-Tabelle (Editor und Übersicht).
 *
 * @param array[] $kw Ergebnis von ab_seo_pr_kw_ampel().
 * @return string
 */
function ab_seo_ku_tabelle( $kw ) {
	if ( ! $kw ) {
		return '<p class="description">Noch kein Keyword eingetragen.</p>';
	}
	$h = '<table class="widefat striped" style="max-width:760px"><thead><tr><th>Keyword</th><th style="width:60px">Ampel</th><th>Wo es vorkommt</th></tr></thead><tbody>';
	foreach ( $kw as $x ) {
		$h .= '<tr><td>' . ( 'haupt' === $x['art'] ? '<strong>' . esc_html( $x['name'] ) . '</strong> <span class="description">(Haupt)</span>' : esc_html( $x['name'] ) ) . '</td><td>' . ab_seo_ku_punkt( $x['farbe'], $x['text'] ) . '</td><td>' . esc_html( $x['text'] ) . '</td></tr>';
	}
	return $h . '</tbody></table><p class="description">Haupt-Keyword: grün = im Text, im Titel und in einer Überschrift oder im ersten Absatz, Dichte etwa 0,5 bis 3 % (Synonyme zählen mit), nicht gehäuft in einem Absatz oder in den Überschriften. Weitere Keywords müssen nicht den ganzen Artikel prägen: grün = in einer Überschrift oder im Titel oder mindestens zweimal im Text, gelb = nur einmal erwähnt, rot = fehlt. Nur für Dich sichtbar, nicht für Besucher.</p>';
}

// ---- Spalten in den Listen Seiten und Beiträge.
foreach ( array( 'posts', 'pages' ) as $ab_seo_liste ) {
	add_filter(
		'manage_' . $ab_seo_liste . '_columns',
		function ( $sp ) {
			$sp['ab_seo_s']  = 'SEO';
			$sp['ab_seo_l']  = 'Lesbarkeit';
			$sp['ab_seo_k']  = 'Keyword';
			$sp['ab_seo_ex'] = 'Extern';
			return $sp;
		}
	);
	add_action(
		'manage_' . $ab_seo_liste . '_custom_column',
		function ( $spalte, $id ) {
			if ( ! in_array( $spalte, array( 'ab_seo_s', 'ab_seo_l', 'ab_seo_k', 'ab_seo_ex' ), true ) ) {
				return;
			}
			$p = get_post( $id );
			if ( ! $p || 'auto-draft' === $p->post_status ) {
				echo '–';
				return;
			}
			$d = ab_seo_ku_daten( $p );
			if ( 'ab_seo_s' === $spalte ) {
				echo ab_seo_ku_punkt( $d['seo_farbe'], 'SEO-Wertung ' . (int) $d['seo_wert'] . ' von 100' ) . (int) $d['seo_wert']; // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( 'ab_seo_l' === $spalte ) {
				$t = array( 'gruen' => 'Gut lesbar', 'gelb' => 'Teils schwer lesbar', 'rot' => 'Schwer lesbar', 'grau' => 'Zu wenig Text' );
				echo ab_seo_ku_punkt( $d['lesen_farbe'], $t[ $d['lesen_farbe'] ] ) . esc_html( $t[ $d['lesen_farbe'] ] ); // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( 'ab_seo_k' === $spalte ) {
				if ( '' === $d['haupt'] ) {
					echo ab_seo_ku_punkt( 'grau', 'Kein Haupt-Keyword' ) . '–'; // phpcs:ignore WordPress.Security.EscapeOutput
					return;
				}
				$weitere = max( 0, count( $d['kw'] ) - 1 );
				echo ab_seo_ku_punkt( $d['kw_farbe'], 'Schlechteste Ampel aller Keywords dieses Artikels' ) . esc_html( $d['haupt'] ) . ( $weitere ? ' <span class="description">+' . (int) $weitere . '</span>' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				echo '<span style="' . ( 0 === (int) $d['extern'] ? 'color:#b7791f' : '' ) . '">' . (int) $d['extern'] . '</span>';
			}
		},
		10,
		2
	);
}
add_action(
	'admin_head-edit.php',
	function () {
		echo '<style>.column-ab_seo_s,.column-ab_seo_l,.column-ab_seo_ex{width:96px}.column-ab_seo_k{width:170px}.column-ab_seo_ex{width:60px}</style>';
	}
);

/**
 * Reiter „Keyword-Übersicht“.
 */
function ab_seo_ku_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$nur  = isset( $_GET['farbe'] ) ? sanitize_key( wp_unslash( $_GET['farbe'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$stat = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$arr  = array( 'publish', 'draft', 'pending', 'future', 'private' );
	if ( in_array( $stat, $arr, true ) ) {
		$arr = array( $stat );
	}
	$ps = get_posts(
		array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => $arr,
			'posts_per_page' => 500,
			'no_found_rows'  => true,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	$zeilen = array();
	$zahl   = array( 'gruen' => 0, 'gelb' => 0, 'rot' => 0, 'grau' => 0 );
	foreach ( $ps as $p ) {
		$d = ab_seo_ku_daten( $p );
		++$zahl[ $d['kw_farbe'] ];
		$zeilen[] = array( $p, $d );
	}
	$rang = array( 'rot' => 0, 'grau' => 1, 'gelb' => 2, 'gruen' => 3 );
	usort(
		$zeilen,
		function ( $a, $b ) use ( $rang ) {
			return array( $rang[ $a[1]['kw_farbe'] ], $a[0]->post_title ) <=> array( $rang[ $b[1]['kw_farbe'] ], $b[0]->post_title );
		}
	);
	$basis = admin_url( 'admin.php?page=ab-seo&tab=keywords' );
	echo '<div class="wrap"><h1>1AB SEO &amp; Social</h1>';
	ab_seo_reiter( 'keywords' );
	echo '<p>Alle Artikel mit Haupt-Keyword und weiteren Keywords als Ampel. Nur im Backend sichtbar. Dichte = wie oft Haupt-Keyword und Synonyme im Text stehen, in Prozent der Wörter (gut: etwa 0,5 bis 3 %). Die Regeln stehen unter der Tabelle im Editor jedes Artikels.</p>';
	echo '<p><a href="' . esc_url( $basis ) . '">Alle (' . count( $ps ) . ')</a> · ';
	foreach ( array( 'rot' => 'Rot', 'gelb' => 'Gelb', 'gruen' => 'Grün', 'grau' => 'Ohne Keyword' ) as $k => $t ) {
		echo '<a href="' . esc_url( add_query_arg( 'farbe', $k, $basis ) ) . '">' . ab_seo_ku_punkt( $k ) . esc_html( $t ) . ' (' . (int) $zahl[ $k ] . ')</a> · '; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '<a href="' . esc_url( add_query_arg( 'status', 'draft', $basis ) ) . '">Nur Entwürfe</a></p>';
	echo '<table class="widefat striped"><thead><tr><th>Artikel</th><th>Haupt-Keyword</th><th>Weitere Keywords</th><th style="width:70px">Dichte</th><th style="width:70px">SEO</th><th style="width:100px">Lesbarkeit</th><th style="width:90px">Links int./ext.</th><th style="width:70px">Wörter</th></tr></thead><tbody>';
	$lt = array( 'gruen' => 'gut', 'gelb' => 'teils schwer', 'rot' => 'schwer', 'grau' => '–' );
	foreach ( $zeilen as $z ) {
		list( $p, $d ) = $z;
		if ( $nur && $d['kw_farbe'] !== $nur ) {
			continue;
		}
		$haupt   = '–';
		$weitere = array();
		foreach ( $d['kw'] as $x ) {
			$pkt = ab_seo_ku_punkt( $x['farbe'], $x['text'] ) . esc_html( $x['name'] );
			if ( 'haupt' === $x['art'] ) {
				$haupt = $pkt;
			} else {
				$weitere[] = '<span style="white-space:nowrap;margin-right:10px" title="' . esc_attr( $x['text'] ) . '">' . $pkt . '</span>';
			}
		}
		echo '<tr><td><a href="' . esc_url( get_edit_post_link( $p->ID, 'raw' ) ) . '"><strong>' . esc_html( wp_strip_all_tags( $p->post_title ) ) . '</strong></a>' . ( 'publish' !== $p->post_status ? ' <span class="description">(' . esc_html( $p->post_status ) . ')</span>' : '' ) . '</td>';
		echo '<td>' . $haupt . '</td><td>' . ( $weitere ? implode( ' ', $weitere ) : '–' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<td>' . ( null === $d['dichte'] ? '–' : esc_html( number_format_i18n( $d['dichte'], 1 ) ) . ' %' ) . '</td><td>' . ab_seo_ku_punkt( $d['seo_farbe'] ) . (int) $d['seo_wert'] . '</td><td>' . ab_seo_ku_punkt( $d['lesen_farbe'] ) . esc_html( $lt[ $d['lesen_farbe'] ] ) . '</td><td>' . (int) $d['intern_aus'] . ' / ' . (int) $d['extern'] . '</td><td>' . (int) $d['worte'] . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</tbody></table></div>';
}

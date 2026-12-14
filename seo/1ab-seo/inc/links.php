<?php
/**
 * Interne Links: wer verlinkt wen, verwaiste Artikel, Spalte in der Beitragsliste, Reiter „Interne Links“.
 * Gezählt werden nur Links im Text (Menü, Seitenleiste und „Weiterlesen“-Karten zählen nicht).
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ist der Beitrag als Eckpfeiler-Artikel markiert (Feld im Editor, kommt auch aus dem Yoast-Umzug)?
 *
 * @param int $id Beitrag.
 * @return bool
 */
function ab_seo_ist_eckpfeiler( $id ) {
	return '1' === (string) get_post_meta( (int) $id, '_ab_seo_eckpfeiler', true );
}

/**
 * Link-Zuordnung für alle veröffentlichten Seiten und Beiträge (zwischengespeichert).
 *
 * @param bool $neu true = Zwischenspeicher verwerfen.
 * @return array<int,array> id => titel, url, edit, ein (ids), aus (ids), extern (int)
 */
function ab_seo_links_daten( $neu = false ) {
	if ( $neu ) {
		delete_transient( 'ab_seo_links_v1' );
	}
	$z = get_transient( 'ab_seo_links_v1' );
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
	$d    = array();
	$pfad = array();
	foreach ( $ps as $s ) {
		$d[ $s->ID ] = array(
			'titel'  => wp_strip_all_tags( get_the_title( $s ) ),
			'url'    => get_permalink( $s ),
			'edit'   => get_edit_post_link( $s->ID, 'raw' ),
			'typ'    => $s->post_type,
			'ein'    => array(),
			'aus'    => array(),
			'extern' => 0,
		);
		$pf          = ab_seo_ampel_intern( get_permalink( $s ), $host );
		if ( '' !== $pf ) {
			$pfad[ $pf ] = $s->ID;
		}
	}
	foreach ( $ps as $s ) {
		if ( ! preg_match_all( '~<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']~i', (string) $s->post_content, $m ) ) {
			continue;
		}
		foreach ( $m[1] as $href ) {
			$pf = ab_seo_ampel_intern( $href, $host );
			if ( '' === $pf ) {
				if ( preg_match( '~^https?://~i', $href ) ) {
					++$d[ $s->ID ]['extern'];
				}
				continue;
			}
			if ( isset( $pfad[ $pf ] ) && $pfad[ $pf ] !== $s->ID ) {
				$ziel = $pfad[ $pf ];
				if ( ! in_array( $ziel, $d[ $s->ID ]['aus'], true ) ) {
					$d[ $s->ID ]['aus'][] = $ziel;
				}
				if ( ! in_array( $s->ID, $d[ $ziel ]['ein'], true ) ) {
					$d[ $ziel ]['ein'][] = $s->ID;
				}
			}
		}
	}
	set_transient( 'ab_seo_links_v1', $d, 12 * HOUR_IN_SECONDS );
	return $d;
}

// Zwischenspeicher leeren, wenn sich ein Beitrag ändert.
add_action(
	'save_post',
	function () {
		delete_transient( 'ab_seo_links_v1' );
	}
);
add_action(
	'deleted_post',
	function () {
		delete_transient( 'ab_seo_links_v1' );
	}
);

/**
 * Spalte „Links ein/aus“ in den Listen Beiträge und Seiten.
 */
foreach ( array( 'posts', 'pages' ) as $ab_seo_liste ) {
	add_filter(
		'manage_' . $ab_seo_liste . '_columns',
		function ( $sp ) {
			$sp['ab_seo_links'] = 'Links ein/aus';
			return $sp;
		}
	);
	add_action(
		'manage_' . $ab_seo_liste . '_custom_column',
		function ( $spalte, $id ) {
			if ( 'ab_seo_links' !== $spalte ) {
				return;
			}
			$d = ab_seo_links_daten();
			if ( ! isset( $d[ $id ] ) ) {
				echo '–';
				return;
			}
			$ein = count( $d[ $id ]['ein'] );
			echo ab_seo_ist_eckpfeiler( $id ) ? '★ ' : '';
			echo '<span style="' . ( 0 === $ein ? 'color:#c0392b;font-weight:600' : '' ) . '">' . (int) $ein . '</span> / ' . count( $d[ $id ]['aus'] );
		},
		10,
		2
	);
}

/**
 * Reiter „Interne Links“.
 */
function ab_seo_links_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['ab_seo_links_neu'] ) && check_admin_referer( 'ab_seo_links', '_wpnonce_links' ) ) {
		ab_seo_links_daten( true );
	}
	$d = ab_seo_links_daten();
	echo '<div class="wrap"><h1>1AB SEO &amp; Social</h1>';
	ab_seo_reiter( 'links' );
	$waisen = 0;
	$wenig  = 0;
	foreach ( $d as $x ) {
		if ( 0 === count( $x['ein'] ) ) {
			++$waisen;
		} elseif ( count( $x['ein'] ) < 3 ) {
			++$wenig;
		}
	}
	echo '<p>Zeigt, wie viele andere Artikel im Text auf einen Artikel verlinken (eingehend) und wie viele eigene Artikel er selbst verlinkt (ausgehend). Menü, Seitenleiste und „Weiterlesen“-Karten zählen nicht.</p>';
	echo '<p><strong>' . (int) $waisen . '</strong> verwaiste Artikel (kein eingehender Link), <strong>' . (int) $wenig . '</strong> mit nur 1 bis 2 eingehenden Links, <strong>' . count( $d ) . '</strong> insgesamt. <form method="post" style="display:inline">';
	wp_nonce_field( 'ab_seo_links', '_wpnonce_links' );
	echo '<button class="button" name="ab_seo_links_neu" value="1">Neu zählen</button></form></p>';
	$nur = isset( $_GET['nur'] ) && 'waisen' === sanitize_key( wp_unslash( $_GET['nur'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	echo '<p>' . ( $nur ? '<a href="' . esc_url( admin_url( 'admin.php?page=ab-seo&tab=links' ) ) . '">Alle zeigen</a>' : '<a href="' . esc_url( admin_url( 'admin.php?page=ab-seo&tab=links&nur=waisen' ) ) . '">Nur verwaiste zeigen</a>' ) . '</p>';
	uasort(
		$d,
		function ( $a, $b ) {
			return count( $a['ein'] ) <=> count( $b['ein'] );
		}
	);
	echo '<table class="widefat striped"><thead><tr><th>Artikel</th><th style="width:90px">Eingehend</th><th style="width:90px">Ausgehend</th><th style="width:110px">Externe Links</th><th>Verlinkt von</th></tr></thead><tbody>';
	foreach ( $d as $id => $x ) {
		if ( $nur && count( $x['ein'] ) > 0 ) {
			continue;
		}
		$von = array();
		foreach ( array_slice( $x['ein'], 0, 4 ) as $q ) {
			$von[] = '<a href="' . esc_url( $d[ $q ]['edit'] ) . '">' . esc_html( $d[ $q ]['titel'] ) . '</a>';
		}
		if ( count( $x['ein'] ) > 4 ) {
			$von[] = '… +' . ( count( $x['ein'] ) - 4 );
		}
		echo '<tr><td>' . ( ab_seo_ist_eckpfeiler( $id ) ? '<span title="Eckpfeiler-Artikel">★ </span>' : '' ) . '<a href="' . esc_url( $x['edit'] ) . '"><strong>' . esc_html( $x['titel'] ) . '</strong></a> <a href="' . esc_url( $x['url'] ) . '" target="_blank" rel="noopener">↗</a></td><td style="' . ( 0 === count( $x['ein'] ) ? 'color:#c0392b;font-weight:600' : '' ) . '">' . count( $x['ein'] ) . '</td><td>' . count( $x['aus'] ) . '</td><td>' . (int) $x['extern'] . '</td><td>' . ( $von ? wp_kses( implode( ', ', $von ), array( 'a' => array( 'href' => array() ) ) ) : '–' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}

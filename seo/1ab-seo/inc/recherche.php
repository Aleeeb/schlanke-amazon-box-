<?php
/**
 * Recherche je Artikel (ab 0.19.0): Keywords mit Suchvolumen, Zahlen aus der Search Console, echte Suchfragen
 * und FAQ-Entwürfe. Alles nur im Backend. Besucher sehen nichts, es gibt keinen einzigen Frontend-Hook.
 * Läuft auch im Umzugsmodus (solange Yoast aktiv ist). Der Import speichert nur Beitrags-Felder,
 * das Änderungsdatum der Artikel bleibt unverändert.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bereinigt einen Recherche-Datensatz.
 *
 * @param array $r Rohdaten eines Artikels.
 * @return array
 */
function ab_seo_re_saeubern( $r ) {
	$t    = function ( $v ) {
		return trim( sanitize_text_field( (string) $v ) );
	};
	$zahl = function ( $v ) {
		return ( null === $v || '' === $v ) ? '' : (int) $v;
	};
	$out  = array(
		'stand'    => $t( isset( $r['stand'] ) ? $r['stand'] : '' ),
		'keywords' => array(),
		'fragen'   => array(),
		'faq'      => array(),
		'hinweise' => array(),
	);
	foreach ( (array) ( isset( $r['keywords'] ) ? $r['keywords'] : array() ) as $k ) {
		if ( empty( $k['wort'] ) ) {
			continue;
		}
		$out['keywords'][] = array(
			'wort'     => $t( $k['wort'] ),
			'haupt'    => ! empty( $k['haupt'] ),
			'volumen'  => $zahl( isset( $k['volumen'] ) ? $k['volumen'] : '' ),
			'einbl'    => $zahl( isset( $k['einbl'] ) ? $k['einbl'] : '' ),
			'klicks'   => $zahl( isset( $k['klicks'] ) ? $k['klicks'] : '' ),
			'position' => $t( isset( $k['position'] ) ? $k['position'] : '' ),
		);
	}
	foreach ( (array) ( isset( $r['fragen'] ) ? $r['fragen'] : array() ) as $f ) {
		if ( empty( $f['frage'] ) ) {
			continue;
		}
		$out['fragen'][] = array(
			'frage'  => $t( $f['frage'] ),
			'einbl'  => $zahl( isset( $f['einbl'] ) ? $f['einbl'] : '' ),
			'status' => $t( isset( $f['status'] ) ? $f['status'] : '' ),
		);
	}
	foreach ( (array) ( isset( $r['faq'] ) ? $r['faq'] : array() ) as $f ) {
		if ( empty( $f['frage'] ) || empty( $f['antwort'] ) ) {
			continue;
		}
		$out['faq'][] = array(
			'frage'   => $t( $f['frage'] ),
			'antwort' => trim( sanitize_textarea_field( (string) $f['antwort'] ) ),
		);
	}
	foreach ( (array) ( isset( $r['hinweise'] ) ? $r['hinweise'] : array() ) as $h ) {
		if ( '' !== $t( $h ) ) {
			$out['hinweise'][] = $t( $h );
		}
	}
	return $out;
}

/**
 * Importiert eine Recherche-Datei. Format: {"seite":"beispiel.de","artikel":[{"id":1,"slug":"x",...}]}.
 * Ein Artikel wird nur übernommen, wenn ID und Adresse (Slug) zusammenpassen.
 *
 * @param array $daten    Dekodierte Datei.
 * @param bool  $keywords Haupt- und weitere Keywords auch in die Keyword-Felder schreiben.
 * @return array ok (Anzahl), fehler (Liste), meldung
 */
function ab_seo_re_importieren( $daten, $keywords ) {
	$erg  = array( 'ok' => 0, 'fehler' => array() );
	$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	if ( empty( $daten['artikel'] ) || empty( $daten['seite'] ) || preg_replace( '/^www\./', '', strtolower( (string) $daten['seite'] ) ) !== $host ) {
		$erg['fehler'][] = 'Die Datei gehört nicht zu dieser Seite oder ist leer.';
		return $erg;
	}
	$sicherung = array();
	foreach ( (array) $daten['artikel'] as $a ) {
		$id = isset( $a['id'] ) ? (int) $a['id'] : 0;
		$p  = $id ? get_post( $id ) : null;
		if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page' ), true ) || (string) $p->post_name !== (string) ( isset( $a['slug'] ) ? $a['slug'] : '' ) ) {
			$erg['fehler'][] = 'Nicht zugeordnet: ' . $id . ' ' . sanitize_text_field( (string) ( isset( $a['slug'] ) ? $a['slug'] : '' ) );
			continue;
		}
		$r = ab_seo_re_saeubern( $a );
		update_post_meta( $id, '_ab_seo_recherche', wp_slash( $r ) );
		++$erg['ok'];
		if ( ! $keywords ) {
			continue;
		}
		$haupt   = '';
		$weitere = array();
		foreach ( $r['keywords'] as $k ) {
			if ( $k['haupt'] && '' === $haupt ) {
				$haupt = $k['wort'];
			} else {
				$weitere[] = $k['wort'];
			}
		}
		if ( '' === $haupt ) {
			continue;
		}
		$sicherung[ $id ] = array(
			'kw'     => (string) get_post_meta( $id, '_ab_seo_keyword', true ),
			'zusatz' => (string) get_post_meta( $id, '_ab_seo_zusatz', true ),
		);
		update_post_meta( $id, '_ab_seo_keyword', wp_slash( $haupt ) );
		update_post_meta( $id, '_ab_seo_zusatz', wp_slash( implode( "\n", $weitere ) ) );
	}
	if ( $sicherung ) {
		update_option( 'ab_seo_re_sicherung_' . gmdate( 'Ymd_His' ), $sicherung, false );
	}
	return $erg;
}

/**
 * Zahl oder Strich.
 *
 * @param mixed $v Wert.
 * @return string
 */
function ab_seo_re_zahl( $v ) {
	return '' === $v || null === $v ? '–' : number_format_i18n( (int) $v );
}

/**
 * Darstellung eines Datensatzes.
 *
 * @param array $r Datensatz.
 * @return string
 */
function ab_seo_re_html( $r ) {
	$h = '<p class="description">Stand ' . esc_html( $r['stand'] ) . '. Nur für Dich sichtbar. Suchen/Monat: Karma Keyword Tool (ältere Daten), Einblendungen: Search Console, 12 Monate.</p>';
	foreach ( $r['hinweise'] as $x ) {
		$h .= '<p style="border-left:4px solid #b7791f;background:#fff8e5;padding:6px 10px">' . esc_html( $x ) . '</p>';
	}
	$h .= '<table class="widefat striped"><thead><tr><th>Keyword</th><th>Suchen/Monat</th><th>Einblendungen</th><th>Klicks</th><th>Position</th></tr></thead><tbody>';
	foreach ( $r['keywords'] as $k ) {
		$h .= '<tr><td>' . ( $k['haupt'] ? '<strong>' . esc_html( $k['wort'] ) . '</strong> (Haupt)' : esc_html( $k['wort'] ) ) . '</td><td>' . ab_seo_re_zahl( $k['volumen'] ) . '</td><td>' . ab_seo_re_zahl( $k['einbl'] ) . '</td><td>' . ab_seo_re_zahl( $k['klicks'] ) . '</td><td>' . esc_html( $k['position'] ) . '</td></tr>';
	}
	$h .= '</tbody></table>';
	if ( $r['fragen'] ) {
		$h .= '<h4>Was die Leute suchen</h4><table class="widefat striped"><thead><tr><th>Frage</th><th>Einblendungen</th><th>Im Artikel beantwortet</th></tr></thead><tbody>';
		foreach ( $r['fragen'] as $f ) {
			$h .= '<tr><td>' . esc_html( $f['frage'] ) . '</td><td>' . ab_seo_re_zahl( $f['einbl'] ) . '</td><td>' . esc_html( $f['status'] ) . '</td></tr>';
		}
		$h .= '</tbody></table>';
	}
	if ( $r['faq'] ) {
		$h .= '<h4>FAQ-Entwurf (noch nicht im Artikel)</h4>';
		foreach ( $r['faq'] as $f ) {
			$h .= '<p><strong>' . esc_html( $f['frage'] ) . '</strong><br>' . nl2br( esc_html( $f['antwort'] ) ) . '</p>';
		}
	}
	return $h;
}

add_action(
	'add_meta_boxes',
	function () {
		foreach ( array( 'post', 'page' ) as $typ ) {
			add_meta_box(
				'ab_seo_recherche',
				'1AB SEO: Keyword-Recherche und FAQ-Entwurf',
				function ( $post ) {
					$r = get_post_meta( $post->ID, '_ab_seo_recherche', true );
					echo is_array( $r ) ? ab_seo_re_html( $r ) : '<p>Für diesen Artikel ist noch keine Recherche hinterlegt.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
				},
				$typ,
				'normal',
				'default'
			);
		}
	}
);

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'ab-seo', 'Recherche', 'Recherche', 'manage_options', 'ab-seo-recherche', 'ab_seo_re_seite' );
	},
	20
);

add_action(
	'admin_post_ab_seo_re_import',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'ab_seo_re_import' );
		$roh = isset( $_POST['daten'] ) ? (string) wp_unslash( $_POST['daten'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! empty( $_FILES['datei']['tmp_name'] ) && is_uploaded_file( $_FILES['datei']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$roh = (string) file_get_contents( $_FILES['datei']['tmp_name'] ); // phpcs:ignore
		}
		$daten = json_decode( $roh, true );
		$erg   = is_array( $daten ) ? ab_seo_re_importieren( $daten, ! empty( $_POST['keywords'] ) ) : array( 'ok' => 0, 'fehler' => array( 'Keine lesbare JSON-Datei.' ) );
		set_transient( 'ab_seo_re_meldung', $erg, 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=ab-seo-recherche' ) );
		exit;
	}
);

/**
 * Seite „Recherche“.
 */
function ab_seo_re_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>1AB SEO: Recherche</h1>';
	$m = get_transient( 'ab_seo_re_meldung' );
	if ( is_array( $m ) ) {
		delete_transient( 'ab_seo_re_meldung' );
		echo '<div class="notice notice-info"><p>' . (int) $m['ok'] . ' Artikel importiert. ' . esc_html( implode( ' · ', array_slice( $m['fehler'], 0, 20 ) ) ) . '</p></div>';
	}
	$id = isset( $_GET['artikel'] ) ? (int) $_GET['artikel'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$r  = $id ? get_post_meta( $id, '_ab_seo_recherche', true ) : null;
	if ( is_array( $r ) ) {
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ab-seo-recherche' ) ) . '">← Alle Artikel</a></p><h2>' . esc_html( wp_strip_all_tags( get_the_title( $id ) ) ) . '</h2>' . ab_seo_re_html( $r ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		return;
	}
	$ps = get_posts(
		array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => 500,
			'no_found_rows'  => true,
			'meta_key'       => '_ab_seo_recherche', // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	$zeilen = array();
	foreach ( $ps as $p ) {
		$r = get_post_meta( $p->ID, '_ab_seo_recherche', true );
		if ( ! is_array( $r ) ) {
			continue;
		}
		$haupt = array( 'wort' => '–', 'volumen' => '', 'einbl' => '' );
		foreach ( $r['keywords'] as $k ) {
			if ( $k['haupt'] ) {
				$haupt = $k;
				break;
			}
		}
		$zeilen[] = array( $p, $r, $haupt );
	}
	usort(
		$zeilen,
		function ( $a, $b ) {
			return (int) $b[2]['volumen'] <=> (int) $a[2]['volumen'];
		}
	);
	echo '<p>Keywords, Suchvolumen, Suchfragen und FAQ-Entwürfe je Artikel. Nichts davon ist für Besucher sichtbar.</p>';
	echo '<table class="widefat striped"><thead><tr><th>Artikel</th><th>Haupt-Keyword</th><th>Suchen/Monat</th><th>Einblendungen</th><th>Fragen</th><th>FAQ-Entwurf</th></tr></thead><tbody>';
	foreach ( $zeilen as $z ) {
		list( $p, $r, $k ) = $z;
		echo '<tr><td><a href="' . esc_url( admin_url( 'admin.php?page=ab-seo-recherche&artikel=' . $p->ID ) ) . '">' . esc_html( wp_strip_all_tags( $p->post_title ) ) . '</a></td><td>' . esc_html( $k['wort'] ) . '</td><td>' . ab_seo_re_zahl( $k['volumen'] ) . '</td><td>' . ab_seo_re_zahl( $k['einbl'] ) . '</td><td>' . count( $r['fragen'] ) . '</td><td>' . count( $r['faq'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</tbody></table>';
	echo '<h2>Recherche importieren</h2><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'ab_seo_re_import' );
	echo '<input type="hidden" name="action" value="ab_seo_re_import"><p><input type="file" name="datei" accept=".json"></p><p><label><input type="checkbox" name="keywords" value="1"> Haupt- und weitere Keywords auch in die Keyword-Felder übernehmen (die alten Werte werden gesichert)</label></p><p><button class="button button-primary">Importieren</button></p></form></div>';
}

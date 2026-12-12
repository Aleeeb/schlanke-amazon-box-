<?php
/**
 * Tierhilfe – Schriften: immer vom eigenen Server, nur die gewählte.
 *
 * Aufgabe:
 * - Für die gewählte Text- und Überschriftenschrift (Customizer > Schrift) die @font-face-Regeln erzeugen.
 *   Sie stehen im Inline-Block der CSS-Variablen (Grenze 2 KB), es gibt also keine weitere CSS-Datei.
 * - Nur die gewählten Dateien vorladen (<link rel="preload">). Keine andere Schrift wird je geladen.
 * - Eigene WOFF2-Datei aus der Mediathek erlauben (nur für Leute, die das Theme einstellen dürfen;
 *   die Datei muss wirklich mit der WOFF2-Kennung „wOF2“ beginnen).
 *
 * Mitgelieferte Schriften (fonts/, SIL Open Font License, Untermenge Latin mit Umlauten, ß, ñ, ç, é, œ, €, „“):
 *   <name>.woff2      variabel, Stärke 400–700 (für Text, fett im Text inklusive)
 *   <name>-700.woff2  feste Stärke 700 (für Überschriften, wenn sie eine andere Schrift als der Text haben)
 * Größe je Seite höchstens rund 50 KB (größte Kombination), Grenze 60 KB (geprüft in theme/pruefung/pruefe-theme.php).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Daten der mitgelieferten Schriften. ersatz: lokale Systemschrift mit angepassten Maßen für die Zeit,
 * bis die Datei da ist (font-display: swap), damit beim Austausch kaum etwas springt.
 *
 * @return array<string,array<string,string>>
 */
function tierhilfe_schrift_dateien() {
	return array(
		'fraunces' => array(
			'name'   => 'Fraunces TH',
			'ersatz' => 'local("Times New Roman"),local("Times");size-adjust:124%;ascent-override:79%;descent-override:21%;line-gap-override:0%',
		),
		'nunito'   => array(
			'name'   => 'Nunito TH',
			'ersatz' => 'local("Arial"),local("Helvetica");size-adjust:101%;ascent-override:100%;descent-override:35%;line-gap-override:0%',
		),
		'inter'    => array(
			'name'   => 'Inter TH',
			'ersatz' => 'local("Arial"),local("Helvetica");size-adjust:107%;ascent-override:90%;descent-override:22%;line-gap-override:0%',
		),
	);
}

/**
 * Welche Schriftdateien braucht die Seite? Liste aus [ Familie, URL, Stärke, Ersatz ].
 *
 * @return array<int,array<int,string>>
 */
function tierhilfe_schrift_bedarf() {
	$text    = tierhilfe_wert( 'schrift_text' );
	$titel   = tierhilfe_wert( 'schrift_titel' );
	$dateien = tierhilfe_schrift_dateien();
	$basis   = get_template_directory_uri() . '/fonts/';
	$bedarf  = array();
	foreach ( array_unique( array( $text, $titel ) ) as $schrift ) {
		if ( isset( $dateien[ $schrift ] ) ) {
			// Überschriften in einer anderen Schrift als der Text: nur die kleine Datei mit Stärke 700.
			$nur_titel = $schrift === $titel && $schrift !== $text;
			$bedarf[]  = array(
				$dateien[ $schrift ]['name'],
				$basis . $schrift . ( $nur_titel ? '-700' : '' ) . '.woff2',
				$nur_titel ? '700' : '400 700',
				$dateien[ $schrift ]['ersatz'],
			);
		} elseif ( 'eigen' === $schrift ) {
			$url = wp_get_attachment_url( (int) tierhilfe_wert( 'schrift_eigen' ) );
			if ( $url ) {
				$bedarf[] = array( 'Tierhilfe Eigen', set_url_scheme( $url ), '100 900', '' );
			}
		}
	}
	return $bedarf;
}

/**
 * Schriftregeln (@font-face) für die gewählten Schriften, leer bei Systemschrift.
 *
 * @return string
 */
function tierhilfe_schrift_css() {
	$css = '';
	foreach ( tierhilfe_schrift_bedarf() as $schrift ) {
		$css .= '@font-face{font-family:"' . $schrift[0] . '";src:url("' . esc_url_raw( $schrift[1] ) . '") format("woff2");font-weight:' . $schrift[2] . ';font-display:swap}';
		if ( '' !== $schrift[3] ) {
			$css .= '@font-face{font-family:"' . $schrift[0] . ' Ersatz";src:' . $schrift[3] . '}';
		}
	}
	return $css;
}

/**
 * Nur die gewählten Schriftdateien vorladen (früh im Kopf).
 */
function tierhilfe_schrift_vorladen() {
	if ( is_admin() ) {
		return;
	}
	foreach ( tierhilfe_schrift_bedarf() as $schrift ) {
		printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( $schrift[1] ) );
	}
}
add_action( 'wp_head', 'tierhilfe_schrift_vorladen', 2 );

/**
 * WOFF2 in der Mediathek erlauben – nur für Leute, die das Theme einstellen dürfen.
 *
 * @param array<string,string> $typen Erlaubte Dateitypen.
 * @return array<string,string>
 */
function tierhilfe_woff2_erlauben( $typen ) {
	if ( current_user_can( 'edit_theme_options' ) ) {
		$typen['woff2'] = 'font/woff2';
	}
	return $typen;
}
add_filter( 'upload_mimes', 'tierhilfe_woff2_erlauben' );

/**
 * WordPress erkennt WOFF2 je nach Server nicht sicher. Echte WOFF2-Dateien (Kennung „wOF2“) hier bestätigen.
 *
 * @param array<string,mixed> $daten    Ergebnis der WordPress-Prüfung.
 * @param string              $datei    Pfad der hochgeladenen Datei.
 * @param string              $name     Dateiname.
 * @return array<string,mixed>
 */
function tierhilfe_woff2_pruefen( $daten, $datei, $name ) {
	if ( ! empty( $daten['type'] ) || 'woff2' !== strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) ) || ! current_user_can( 'edit_theme_options' ) ) {
		return $daten;
	}
	$kopf = is_readable( $datei ) ? (string) file_get_contents( $datei, false, null, 0, 4 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- nur die ersten 4 Bytes einer lokalen Datei.
	if ( 'wOF2' === $kopf ) {
		$daten['ext']             = 'woff2';
		$daten['type']            = 'font/woff2';
		$daten['proper_filename'] = false;
	}
	return $daten;
}
add_filter( 'wp_check_filetype_and_ext', 'tierhilfe_woff2_pruefen', 10, 3 );

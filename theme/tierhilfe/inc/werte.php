<?php
/**
 * Tierhilfe – Werte, Farbpakete und Prüffunktionen.
 *
 * Aufgabe dieser Datei: die EINE Quelle für alle Einstellungen des Themes.
 * - tierhilfe_design_werte(): die rund 25 Design-Werte (werden zu CSS-Variablen --th-…).
 * - tierhilfe_optionen(): alle übrigen Schalter (Kopf, Hero, Seitenleiste, Footer …).
 * - tierhilfe_farbpakete(): fertige Farbvorlagen je Seite.
 * - tierhilfe_bereinige(): prüft jeden Wert (Farbe, Zahl, Auswahl, URL, Text).
 * - tierhilfe_wert(): liest einen Wert sicher aus (immer geprüft, nie leer).
 *
 * Wer einen Design-Wert ergänzt, trägt ihn nur hier ein; Customizer, Live-Vorschau,
 * Export/Import und CSS-Ausgabe lesen diese Liste. Beschreibung: DESIGN.md.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schriftstapel. „system“ und „serif“ sind Systemschriften (keine Datei). fraunces, nunito und inter liegen
 * als WOFF2 in fonts/ (SIL OFL, Untermenge Latin); „eigen“ ist eine WOFF2 aus der Mediathek (th_schrift_eigen).
 * Geladen wird nur die gewählte Schrift (inc/schriften.php). Jeder Stapel endet mit einer Ersatzschrift
 * mit angepassten Maßen, damit beim Nachladen nichts springt.
 *
 * @return array<string,string>
 */
function tierhilfe_schriften() {
	return array(
		'system'   => 'system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',
		'serif'    => '"Iowan Old Style","Palatino Linotype",Palatino,"Book Antiqua",Georgia,serif',
		'fraunces' => '"Fraunces TH","Fraunces TH Ersatz",Georgia,serif',
		'nunito'   => '"Nunito TH","Nunito TH Ersatz",system-ui,sans-serif',
		'inter'    => '"Inter TH","Inter TH Ersatz",system-ui,sans-serif',
		'eigen'    => '"Tierhilfe Eigen",system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif',
	);
}

/**
 * Die Design-Werte. Schlüssel => Beschreibung.
 * typ: farbe | zahl | schrift. Bei zahl: min, max, schritt, einheit.
 * bereich: Customizer-Abschnitt (siehe inc/customizer.php).
 *
 * @return array<string,array<string,mixed>>
 */
function tierhilfe_design_werte() {
	static $werte = null;
	if ( null !== $werte ) {
		return $werte;
	}
	$werte = array(
		// Farben.
		'farbe_leit'              => array(
			'typ'      => 'farbe',
			'standard' => '#1d6b4a',
			'bereich'  => 'farben',
			'label'    => __( 'Brand colour (buttons, links)', 'tierhilfe' ),
		),
		'farbe_leit_text'         => array(
			'typ'      => 'farbe',
			'standard' => '#ffffff',
			'bereich'  => 'farben',
			'label'    => __( 'Text on brand colour', 'tierhilfe' ),
		),
		'farbe_akzent'            => array(
			'typ'      => 'farbe',
			'standard' => '#f2b84b',
			'bereich'  => 'farben',
			'label'    => __( 'Accent colour (labels, wave lines)', 'tierhilfe' ),
		),
		'farbe_akzent_text'       => array(
			'typ'      => 'farbe',
			'standard' => '#2a1f00',
			'bereich'  => 'farben',
			'label'    => __( 'Text on accent colour', 'tierhilfe' ),
		),
		'farbe_hintergrund'       => array(
			'typ'      => 'farbe',
			'standard' => '#fffcf7',
			'bereich'  => 'farben',
			'label'    => __( 'Page background', 'tierhilfe' ),
		),
		'farbe_flaeche'           => array(
			'typ'      => 'farbe',
			'standard' => '#f4efe4',
			'bereich'  => 'farben',
			'label'    => __( 'Surface (cards, sidebar)', 'tierhilfe' ),
		),
		'farbe_flaeche_2'         => array(
			'typ'      => 'farbe',
			'standard' => '#e7efe7',
			'bereich'  => 'farben',
			'label'    => __( 'Second surface (boxes, quotes)', 'tierhilfe' ),
		),
		'farbe_text'              => array(
			'typ'      => 'farbe',
			'standard' => '#1f2a24',
			'bereich'  => 'farben',
			'label'    => __( 'Text', 'tierhilfe' ),
		),
		'farbe_text_leise'        => array(
			'typ'      => 'farbe',
			'standard' => '#545e58',
			'bereich'  => 'farben',
			'label'    => __( 'Muted text (date, notes)', 'tierhilfe' ),
		),
		'farbe_linie'             => array(
			'typ'      => 'farbe',
			'standard' => '#e2dccf',
			'bereich'  => 'farben',
			'label'    => __( 'Lines and borders', 'tierhilfe' ),
		),
		'farbe_fuss'              => array(
			'typ'      => 'farbe',
			'standard' => '#173f30',
			'bereich'  => 'farben',
			'label'    => __( 'Footer background', 'tierhilfe' ),
		),
		'farbe_fuss_text'         => array(
			'typ'      => 'farbe',
			'standard' => '#e7f0ea',
			'bereich'  => 'farben',
			'label'    => __( 'Footer text', 'tierhilfe' ),
		),
		// Schrift.
		'schrift_text'            => array(
			'typ'      => 'schrift',
			'standard' => 'system',
			'bereich'  => 'schrift',
			'label'    => __( 'Body font', 'tierhilfe' ),
		),
		'schrift_titel'           => array(
			'typ'      => 'schrift',
			'standard' => 'system',
			'bereich'  => 'schrift',
			'label'    => __( 'Heading font', 'tierhilfe' ),
		),
		'schrift_groesse'         => array(
			'typ'      => 'zahl',
			'standard' => 18,
			'min'      => 15,
			'max'      => 22,
			'schritt'  => 1,
			'einheit'  => 'px',
			'bereich'  => 'schrift',
			'label'    => __( 'Font size on phones (px)', 'tierhilfe' ),
		),
		'schrift_groesse_desktop' => array(
			'typ'      => 'zahl',
			'standard' => 19,
			'min'      => 15,
			'max'      => 24,
			'schritt'  => 1,
			'einheit'  => 'px',
			'bereich'  => 'schrift',
			'label'    => __( 'Font size on desktop (px)', 'tierhilfe' ),
		),
		'zeilenhoehe'             => array(
			'typ'      => 'zahl',
			'standard' => 1.65,
			'min'      => 1.3,
			'max'      => 2,
			'schritt'  => 0.05,
			'einheit'  => '',
			'bereich'  => 'schrift',
			'label'    => __( 'Line height', 'tierhilfe' ),
		),
		'titel_gewicht'           => array(
			'typ'      => 'zahl',
			'standard' => 700,
			'min'      => 400,
			'max'      => 800,
			'schritt'  => 100,
			'einheit'  => '',
			'bereich'  => 'schrift',
			'label'    => __( 'Heading weight', 'tierhilfe' ),
		),
		// Layout.
		'breite_seite'            => array(
			'typ'      => 'zahl',
			'standard' => 1200,
			'min'      => 900,
			'max'      => 1600,
			'schritt'  => 10,
			'einheit'  => 'px',
			'bereich'  => 'layout',
			'label'    => __( 'Page width (px)', 'tierhilfe' ),
		),
		'lesebreite'              => array(
			'typ'      => 'zahl',
			'standard' => 68,
			'min'      => 55,
			'max'      => 80,
			'schritt'  => 1,
			'einheit'  => 'ch',
			'bereich'  => 'layout',
			'label'    => __( 'Reading column (characters)', 'tierhilfe' ),
		),
		'breite_seitenleiste'     => array(
			'typ'      => 'zahl',
			'standard' => 320,
			'min'      => 240,
			'max'      => 420,
			'schritt'  => 10,
			'einheit'  => 'px',
			'bereich'  => 'layout',
			'label'    => __( 'Sidebar width (px)', 'tierhilfe' ),
		),
		'radius'                  => array(
			'typ'      => 'zahl',
			'standard' => 16,
			'min'      => 0,
			'max'      => 28,
			'schritt'  => 1,
			'einheit'  => 'px',
			'bereich'  => 'layout',
			'label'    => __( 'Corner radius (px)', 'tierhilfe' ),
		),
		'radius_klein'            => array(
			'typ'      => 'zahl',
			'standard' => 10,
			'min'      => 0,
			'max'      => 20,
			'schritt'  => 1,
			'einheit'  => 'px',
			'bereich'  => 'layout',
			'label'    => __( 'Small corner radius (px)', 'tierhilfe' ),
		),
		'abstand'                 => array(
			'typ'      => 'zahl',
			'standard' => 24,
			'min'      => 12,
			'max'      => 40,
			'schritt'  => 2,
			'einheit'  => 'px',
			'bereich'  => 'layout',
			'label'    => __( 'Base spacing (px)', 'tierhilfe' ),
		),
		'uebergang'               => array(
			'typ'      => 'zahl',
			'standard' => 180,
			'min'      => 0,
			'max'      => 200,
			'schritt'  => 10,
			'einheit'  => 'ms',
			'bereich'  => 'layout',
			'label'    => __( 'Transition duration (ms, max. 200)', 'tierhilfe' ),
		),
		// Kopf und Hero.
		'logo_breite'             => array(
			'typ'      => 'zahl',
			'standard' => 180,
			'min'      => 60,
			'max'      => 400,
			'schritt'  => 5,
			'einheit'  => 'px',
			'bereich'  => 'kopf',
			'label'    => __( 'Logo width (px)', 'tierhilfe' ),
		),
		'hero_hoehe'              => array(
			'typ'      => 'zahl',
			'standard' => 62,
			'min'      => 30,
			'max'      => 100,
			'schritt'  => 1,
			'einheit'  => 'vh',
			'bereich'  => 'hero',
			'label'    => __( 'Hero height (% of screen)', 'tierhilfe' ),
		),
		'hero_abdunklung'         => array(
			'typ'      => 'zahl',
			'standard' => 55,
			'min'      => 0,
			'max'      => 85,
			'schritt'  => 5,
			'einheit'  => '%',
			'bereich'  => 'hero',
			'label'    => __( 'Hero darkening (%; below 55 white text may become hard to read)', 'tierhilfe' ),
		),
	);
	return $werte;
}

/**
 * Farbpakete je Seite. Nur Farben; alles andere bleibt, wie es ist.
 *
 * @return array<string,array<string,mixed>>
 */
function tierhilfe_farbpakete() {
	$basis  = array(
		'farbe_leit_text'   => '#ffffff',
		'farbe_hintergrund' => '#fffcf7',
		'farbe_text'        => '#1f2a24',
		'farbe_text_leise'  => '#545e58',
		'farbe_linie'       => '#e2dccf',
	);
	$pakete = array(
		'schnecke'          => array(
			'name'  => __( 'Snail (forest green, sun yellow)', 'tierhilfe' ),
			'werte' => array(
				'farbe_leit'        => '#1d6b4a',
				'farbe_akzent'      => '#f2b84b',
				'farbe_akzent_text' => '#2a1f00',
				'farbe_flaeche'     => '#f4efe4',
				'farbe_flaeche_2'   => '#e7efe7',
				'farbe_fuss'        => '#173f30',
				'farbe_fuss_text'   => '#e7f0ea',
			),
		),
		'feder'             => array(
			'name'  => __( 'Feather (sky blue, robin orange)', 'tierhilfe' ),
			'werte' => array(
				'farbe_leit'        => '#155a96',
				'farbe_akzent'      => '#e8833a',
				'farbe_akzent_text' => '#2b1300',
				'farbe_flaeche'     => '#eef3f8',
				'farbe_flaeche_2'   => '#f6efe6',
				'farbe_fuss'        => '#12395e',
				'farbe_fuss_text'   => '#e6eef6',
			),
		),
		'zecke'             => array(
			'name'  => __( 'Tick (moss green, poppy red)', 'tierhilfe' ),
			'werte' => array(
				'farbe_leit'        => '#4a6a1f',
				'farbe_akzent'      => '#c8372d',
				'farbe_akzent_text' => '#ffffff',
				'farbe_flaeche'     => '#f2f0e4',
				'farbe_flaeche_2'   => '#eaf0e0',
				'farbe_fuss'        => '#2b3f16',
				'farbe_fuss_text'   => '#eef3e4',
			),
		),
		'maulwurf'          => array(
			'name'  => __( 'Mole, variant earth (earth brown, clover green)', 'tierhilfe' ),
			'werte' => array(
				'farbe_leit'        => '#6b4a2e',
				'farbe_akzent'      => '#7bb662',
				'farbe_akzent_text' => '#10240a',
				'farbe_flaeche'     => '#f5eee5',
				'farbe_flaeche_2'   => '#eaf1e4',
				'farbe_fuss'        => '#3a2818',
				'farbe_fuss_text'   => '#f3ebe1',
			),
		),
		'maulwurf_petrol'   => array(
			'name'  => __( 'Mole, variant petrol (petrol green, ochre)', 'tierhilfe' ),
			'werte' => array(
				'farbe_leit'        => '#17605a',
				'farbe_akzent'      => '#dda15e',
				'farbe_akzent_text' => '#2b1a05',
				'farbe_flaeche'     => '#edf3f1',
				'farbe_flaeche_2'   => '#f6efe4',
				'farbe_fuss'        => '#0f3a37',
				'farbe_fuss_text'   => '#e3f0ed',
			),
		),
		'maulwurf_schiefer' => array(
			'name'  => __( 'Mole, variant slate (warm slate, clover green)', 'tierhilfe' ),
			'werte' => array(
				'farbe_leit'        => '#4f565d',
				'farbe_akzent'      => '#7bb662',
				'farbe_akzent_text' => '#10240a',
				'farbe_flaeche'     => '#f1efeb',
				'farbe_flaeche_2'   => '#eaf1e4',
				'farbe_fuss'        => '#2c3136',
				'farbe_fuss_text'   => '#eceae6',
			),
		),
		'achtsam'           => array(
			'name'  => __( 'Mindful (lotus blue, lavender)', 'tierhilfe' ),
			'werte' => array(
				'farbe_leit'        => '#2f5aae',
				'farbe_akzent'      => '#b9a6e3',
				'farbe_akzent_text' => '#1e1433',
				'farbe_flaeche'     => '#f1f0f8',
				'farbe_flaeche_2'   => '#f6f1ea',
				'farbe_fuss'        => '#1e3566',
				'farbe_fuss_text'   => '#e9eef9',
			),
		),
	);
	foreach ( $pakete as $schluessel => $paket ) {
		$pakete[ $schluessel ]['werte'] = array_merge( $basis, $paket['werte'] );
	}
	return $pakete;
}

/**
 * Welches Farbpaket passt zu dieser Seite? Erkennt die 8 Seiten an der Adresse.
 *
 * @return string Schlüssel aus tierhilfe_farbpakete().
 */
function tierhilfe_paket_der_seite() {
	$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$karte = array(
		'federhilfe'    => 'feder',
		'zeckenhilfe'   => 'zecke',
		'maulwurfhilfe' => 'maulwurf',
		'hilftachtsam'  => 'achtsam',
	);
	foreach ( $karte as $teil => $paket ) {
		if ( false !== strpos( $host, $teil ) ) {
			return $paket;
		}
	}
	return 'schnecke'; // Schneckenhilfe, Slughelp, Ayuda-Babosas, Aide-Limaces und alles Unbekannte.
}

/**
 * Domain der Website ohne „www.“, klein geschrieben (für Voreinstellungen einzelner Websites).
 *
 * @return string
 */
function tierhilfe_host() {
	return (string) preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
}

/**
 * Alle übrigen Einstellungen (keine CSS-Variablen). typ: janein | auswahl | text | textlang | url | bild | video | schriftdatei | zahl.
 *
 * @return array<string,array<string,mixed>>
 */
function tierhilfe_optionen() {
	static $optionen = null;
	if ( null !== $optionen ) {
		return $optionen;
	}
	$seitenleiste = array(
		'rechts' => __( 'Right', 'tierhilfe' ),
		'links'  => __( 'Left', 'tierhilfe' ),
		'aus'    => __( 'Off', 'tierhilfe' ),
	);
	$pakete       = array();
	foreach ( tierhilfe_farbpakete() as $schluessel => $paket ) {
		$pakete[ $schluessel ] = $paket['name'];
	}
	$optionen = array(
		'farbpaket'         => array(
			'typ'      => 'auswahl',
			'standard' => tierhilfe_paket_der_seite(),
			'auswahl'  => $pakete,
			'bereich'  => 'farben',
			'label'    => __( 'Colour preset (sets all colours, adjust freely afterwards)', 'tierhilfe' ),
		),
		'schrift_eigen'     => array(
			'typ'      => 'schriftdatei',
			'standard' => 0,
			'bereich'  => 'schrift',
			'label'    => __( 'Own font from the media library (WOFF2, ideally ≤ 60 KB; choose “Own font” above)', 'tierhilfe' ),
		),
		// Kopf.
		'kopf_layout'       => array(
			'typ'      => 'auswahl',
			'standard' => 'rechts',
			'auswahl'  => array(
				'rechts' => __( 'Menu right of the logo', 'tierhilfe' ),
				'unten'  => __( 'Menu below the logo', 'tierhilfe' ),
			),
			'bereich'  => 'kopf',
			'label'    => __( 'Header layout', 'tierhilfe' ),
		),
		'kopf_suche'        => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'kopf',
			'label'    => __( 'Show search in the header', 'tierhilfe' ),
		),
		'kopf_knopf_text'   => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'kopf',
			'label'    => __( 'Header button text (empty = no button)', 'tierhilfe' ),
		),
		'kopf_knopf_url'    => array(
			'typ'      => 'url',
			'standard' => '',
			'bereich'  => 'kopf',
			'label'    => __( 'Header button link', 'tierhilfe' ),
		),
		'kopf_mitlaufend'   => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'kopf',
			'label'    => __( 'Header stays visible when scrolling', 'tierhilfe' ),
		),
		// Startseite und Hero.
		'start_modus'       => array(
			'typ'      => 'auswahl',
			'standard' => 'auto',
			'auswahl'  => array(
				'auto'  => __( 'Automatic (static page as it is, otherwise theme front page)', 'tierhilfe' ),
				'seite' => __( 'Static page only, as it is today', 'tierhilfe' ),
				'theme' => __( 'Theme front page with hero, cards and steps', 'tierhilfe' ),
			),
			'bereich'  => 'hero',
			'label'    => __( 'Front page', 'tierhilfe' ),
		),
		'start_karten_ids' => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Front page cards: IDs of posts or pages, comma separated (empty = latest posts)', 'tierhilfe' ),
		),
		'start_karten_titel' => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Front page cards: heading', 'tierhilfe' ),
		),
		'start_join_text' => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Button text in the support box of the front page', 'tierhilfe' ),
		),
		'start_join_url' => array(
			'typ'      => 'url',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Button link in the support box of the front page', 'tierhilfe' ),
		),
		'hero_an'           => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'hero',
			'label'    => __( 'Show hero on the theme front page', 'tierhilfe' ),
		),
		'hero_bild'         => array(
			'typ'      => 'bild',
			'standard' => 0,
			'bereich'  => 'hero',
			'label'    => __( 'Hero image (also the still image for the video)', 'tierhilfe' ),
		),
		'hero_bild_handy'   => array(
			'typ'      => 'bild',
			'standard' => 0,
			'bereich'  => 'hero',
			'label'    => __( 'Hero image for phones (optional, portrait format looks best)', 'tierhilfe' ),
		),
		'hero_ausrichtung'  => array(
			'typ'      => 'auswahl',
			'standard' => 'links',
			'auswahl'  => array(
				'links' => __( 'Left', 'tierhilfe' ),
				'mitte' => __( 'Centred', 'tierhilfe' ),
			),
			'bereich'  => 'hero',
			'label'    => __( 'Text alignment in the hero', 'tierhilfe' ),
		),
		'hero_titel'        => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Hero heading (empty = site title)', 'tierhilfe' ),
		),
		'hero_text'         => array(
			'typ'      => 'textlang',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Hero text (empty = tagline)', 'tierhilfe' ),
		),
		'hero_knopf1_text'  => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Button 1 text', 'tierhilfe' ),
		),
		'hero_knopf1_url'   => array(
			'typ'      => 'url',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Button 1 link', 'tierhilfe' ),
		),
		'hero_knopf2_text'  => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Button 2 text', 'tierhilfe' ),
		),
		'hero_knopf2_url'   => array(
			'typ'      => 'url',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Button 2 link', 'tierhilfe' ),
		),
		'hero_video_an'     => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'hero',
			'label'    => __( 'Play background video', 'tierhilfe' ),
		),
		'hero_video'        => array(
			'typ'      => 'video',
			'standard' => 0,
			'bereich'  => 'hero',
			'label'    => __( 'Video file MP4 (silent, 10–20 s, ideally ≤ 2 MB)', 'tierhilfe' ),
		),
		'hero_video_2'      => array(
			'typ'      => 'video',
			'standard' => 0,
			'bereich'  => 'hero',
			'label'    => __( 'Second video MP4 (optional; one video is picked at random per visit, only that one loads)', 'tierhilfe' ),
		),
		'hero_video_3'      => array(
			'typ'      => 'video',
			'standard' => 0,
			'bereich'  => 'hero',
			'label'    => __( 'Third video MP4 (optional, random like the second)', 'tierhilfe' ),
		),
		'hero_video_4'      => array(
			'typ'      => 'video',
			'standard' => 0,
			'bereich'  => 'hero',
			'label'    => __( 'Fourth video MP4 (optional, random like the second)', 'tierhilfe' ),
		),
		'hero_video_fuss_a' => array(
			'typ'      => 'video',
			'standard' => 0,
			'bereich'  => 'hero',
			'label'    => __( 'Own footer video MP4 (optional; then the footer only uses these)', 'tierhilfe' ),
		),
		'hero_video_fuss_b' => array(
			'typ'      => 'video',
			'standard' => 0,
			'bereich'  => 'hero',
			'label'    => __( 'Second own footer video MP4 (optional, picked at random)', 'tierhilfe' ),
		),
		'hero_video_fuss'   => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'hero',
			'label'    => __( 'Footer video: the footer shows one of the other videos (needs at least two; loads only when the footer comes near)', 'tierhilfe' ),
		),
		'hero_video_fuss_einmal' => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'hero',
			'label'    => __( 'Footer video plays only once when it comes into view, then stays as a still image', 'tierhilfe' ),
		),
		'hero_video_fuss_dauer' => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'hero',
			'label'    => __( 'Footer video keeps playing (does not pause after one minute; the pause button still works)', 'tierhilfe' ),
		),
		'hero_video_fuss_ueberall' => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'hero',
			'label'    => __( 'Footer video on every page, not only on pages with a hero video (needs the footer video)', 'tierhilfe' ),
		),
		'hero_video_fest'  => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'hero',
			'label'    => __( 'Fixed order: video 1 always on top, video 2 always in the footer (no random change)', 'tierhilfe' ),
		),
		'hero_video_webm'   => array(
			'typ'      => 'video',
			'standard' => 0,
			'bereich'  => 'hero',
			'label'    => __( 'Video file WebM (optional, often smaller; browsers that can play it take it first)', 'tierhilfe' ),
		),
		'hero_video_handy'  => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'hero',
			'label'    => __( 'Also play the video on phones (never with data saver)', 'tierhilfe' ),
		),
		'hero_video_ab'     => array(
			'typ'      => 'zahl',
			'standard' => 768,
			'min'      => 0,
			'max'      => 2000,
			'schritt'  => 1,
			'bereich'  => 'hero',
			'label'    => __( 'Video only from this screen width (px)', 'tierhilfe' ),
		),
		'start_kacheln'     => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'hero',
			'label'    => __( 'Show latest posts as cards', 'tierhilfe' ),
		),
		'start_schritte'    => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'hero',
			'label'    => __( 'Show “How you can help” steps', 'tierhilfe' ),
		),
		'schritt1_titel'    => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Step 1 title', 'tierhilfe' ),
		),
		'schritt1_text'     => array(
			'typ'      => 'textlang',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Step 1 text', 'tierhilfe' ),
		),
		'schritt2_titel'    => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Step 2 title', 'tierhilfe' ),
		),
		'schritt2_text'     => array(
			'typ'      => 'textlang',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Step 2 text', 'tierhilfe' ),
		),
		'schritt3_titel'    => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Step 3 title', 'tierhilfe' ),
		),
		'schritt3_text'     => array(
			'typ'      => 'textlang',
			'standard' => '',
			'bereich'  => 'hero',
			'label'    => __( 'Step 3 text', 'tierhilfe' ),
		),
		// Layout.
		'sl_beitrag'        => array(
			'typ'      => 'auswahl',
			'standard' => 'rechts',
			'auswahl'  => $seitenleiste,
			'bereich'  => 'layout',
			'label'    => __( 'Sidebar on posts', 'tierhilfe' ),
		),
		'sl_seite'          => array(
			'typ'      => 'auswahl',
			'standard' => 'rechts',
			'auswahl'  => $seitenleiste,
			'bereich'  => 'layout',
			'label'    => __( 'Sidebar on pages', 'tierhilfe' ),
		),
		'sl_archiv'         => array(
			'typ'      => 'auswahl',
			'standard' => 'rechts',
			'auswahl'  => $seitenleiste,
			'bereich'  => 'layout',
			'label'    => __( 'Sidebar on archives and search', 'tierhilfe' ),
		),
		'sl_mitlaufend'     => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Widgets in “Sidebar, sticky” stay visible when scrolling', 'tierhilfe' ),
		),
		'nach_oben'         => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Show a small “back to top” button', 'tierhilfe' ),
		),
		'bildlupe'          => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Magnifier and large view for upright images in the text', 'tierhilfe' ),
		),
		'nachtmodus'        => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Dark mode (follows the device setting)', 'tierhilfe' ),
		),
		'nacht_logo'        => array(
			'typ'      => 'bild',
			'standard' => 0,
			'bereich'  => 'layout',
			'label'    => __( 'Logo for dark mode (empty = day logo on a light box)', 'tierhilfe' ),
		),
		'nacht_link'        => array(
			'typ'      => 'farbe',
			'standard' => '',
			'bereich'  => 'layout',
			'label'    => __( 'Dark mode: link colour (empty = from brand colour)', 'tierhilfe' ),
		),
		'nacht_knopf'       => array(
			'typ'      => 'farbe',
			'standard' => '',
			'bereich'  => 'layout',
			'label'    => __( 'Dark mode: button colour (empty = brand colour)', 'tierhilfe' ),
		),
		'bausteine_immer'   => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'layout',
			'label'    => __( 'Always load all building-block styles (safety switch; slightly slower)', 'tierhilfe' ),
		),
		'beitrag_titelbild' => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Show featured image on posts', 'tierhilfe' ),
		),
		'seite_titelbild'   => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Show featured image on pages', 'tierhilfe' ),
		),
		'titel_unter_bild' => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Show the image above the title', 'tierhilfe' ),
		),
		'beitrag_datum'     => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'layout',
			'label'    => __( 'Show date on posts', 'tierhilfe' ),
		),
		'beitrag_kategorien' => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'layout',
			'label'    => __( 'Show categories on posts', 'tierhilfe' ),
		),
		'autorenbox'       => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Show author box below posts', 'tierhilfe' ),
		),
		'autorenbox_foto'  => array(
			'typ'      => 'bild',
			'standard' => 0,
			'bereich'  => 'layout',
			'label'    => __( 'Author box photo (empty = initial letter)', 'tierhilfe' ),
		),
		'leiste_wachsen'    => array(
			'typ'      => 'janein',
			'standard' => false,
			'bereich'  => 'layout',
			'label'    => __( 'Sidebar grows with long articles (more recommendations, at most 5 products)', 'tierhilfe' ),
		),
		'toc_aktiv'         => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Show a table of contents in the text', 'tierhilfe' ),
		),
		'toc_seiten'        => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( 'Table of contents also on pages (not only on posts)', 'tierhilfe' ),
		),
		'toc_min'           => array(
			'typ'      => 'zahl',
			'standard' => 4,
			'min'      => 2,
			'max'      => 10,
			'schritt'  => 1,
			'bereich'  => 'layout',
			'label'    => __( 'Table of contents from this many headings', 'tierhilfe' ),
		),
		'toc_zu'            => array(
			'typ'      => 'zahl',
			'standard' => 10,
			'min'      => 0,
			'max'      => 40,
			'schritt'  => 1,
			'bereich'  => 'layout',
			'label'    => __( 'Table of contents starts collapsed above this many entries (0 = always open)', 'tierhilfe' ),
		),
		'kopf_schmal'       => array(
			'typ'      => 'janein',
			'standard' => true, // beta.168: ganze Kopfzeile wird beim Scrollen schmal (Alexanders Wunsch, 27.12.2026).
			'bereich'  => 'layout',
			'label'    => __( 'Header shrinks while scrolling', 'tierhilfe' ),
		),
		'weiterlesen_bewegung' => array(
			'typ'      => 'janein',
			'standard' => true,
			'bereich'  => 'layout',
			'label'    => __( '“Read more” cards float in once while scrolling', 'tierhilfe' ),
		),
		'kommentarform_oben' => array(
			'typ'      => 'janein',
			'standard' => in_array( tierhilfe_host(), array( 'schneckenhilfe.de', 'federhilfe.de', 'zeckenhilfe.de', 'maulwurfhilfe.de' ), true ),
			'bereich'  => 'layout',
			'label'    => __( 'Comment form above the comments', 'tierhilfe' ),
		),
		'knopf_leitfarbe'   => array(
			'typ'      => 'janein',
			'standard' => 'rattenhilfe.net' === tierhilfe_host(),
			'bereich'  => 'layout',
			'label'    => __( 'Search and form buttons in the main colour instead of green', 'tierhilfe' ),
		),
		'toc_klapp'         => array(
			'typ'      => 'janein',
			'standard' => true, // beta.87: gleiche Optik wie Rattenhilfe auf allen Seiten.
			'bereich'  => 'layout',
			'label'    => __( 'Table of contents: open, subheadings folded behind arrows', 'tierhilfe' ),
		),
		'toc_ebenen'        => array(
			'typ'      => 'auswahl',
			'standard' => '3',
			'auswahl'  => array(
				'2' => __( 'h2 only', 'tierhilfe' ),
				'3' => __( 'h2 and h3', 'tierhilfe' ),
				'4' => __( 'h2 to h4', 'tierhilfe' ),
			),
			'bereich'  => 'layout',
			'label'    => __( 'Headings in the table of contents', 'tierhilfe' ),
		),
		'toc_titel'         => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'layout',
			'label'    => __( 'Table of contents title (empty = “Contents”)', 'tierhilfe' ),
		),
		'archiv_stil'       => array(
			'typ'      => 'auswahl',
			'standard' => 'raster',
			'auswahl'  => array(
				'raster' => __( 'Card grid', 'tierhilfe' ),
				'liste'  => __( 'List', 'tierhilfe' ),
			),
			'bereich'  => 'layout',
			'label'    => __( 'Archives and search', 'tierhilfe' ),
		),
		// Handy.
		'sl_handy'          => array(
			'typ'      => 'auswahl',
			'standard' => 'unten',
			'auswahl'  => array(
				'unten'   => __( 'All widgets below the text', 'tierhilfe' ),
				'auswahl' => __( 'Only widgets with the CSS class th-handy', 'tierhilfe' ),
				'aus'     => __( 'No sidebar on phones', 'tierhilfe' ),
			),
			'bereich'  => 'handy',
			'label'    => __( 'Sidebar on phones', 'tierhilfe' ),
		),
		// Footer.
		'fuss_spalten'      => array(
			'typ'      => 'zahl',
			'standard' => 3,
			'min'      => 1,
			'max'      => 4,
			'schritt'  => 1,
			'bereich'  => 'fuss',
			'label'    => __( 'Footer widget columns', 'tierhilfe' ),
		),
		'fuss_wunsch'       => array(
			'typ'      => 'text',
			'standard' => '',
			'bereich'  => 'fuss',
			'label'    => __( 'Closing wish (centered, italic, below the footer menu; empty = none)', 'tierhilfe' ),
		),
		'fuss_copyright'    => array(
			'typ'      => 'text',
			'standard' => '© {jahr} {name}',
			'bereich'  => 'fuss',
			'label'    => __( 'Copyright line ({jahr} = current year, {name} = site title)', 'tierhilfe' ),
		),
	);
	return $optionen;
}

/**
 * Beschreibung eines Wertes (Design-Wert oder Option).
 *
 * @param string $schluessel Schlüssel ohne Präfix th_.
 * @return array<string,mixed>|null
 */
function tierhilfe_beschreibung( $schluessel ) {
	$werte = tierhilfe_design_werte();
	if ( isset( $werte[ $schluessel ] ) ) {
		return $werte[ $schluessel ];
	}
	$optionen = tierhilfe_optionen();
	return isset( $optionen[ $schluessel ] ) ? $optionen[ $schluessel ] : null;
}

/**
 * Standardwert. Farben kommen aus dem gewählten Farbpaket (oder dem Paket der Seite).
 *
 * @param string $schluessel Schlüssel ohne Präfix.
 * @return mixed
 */
function tierhilfe_standard( $schluessel ) {
	$b = tierhilfe_beschreibung( $schluessel );
	if ( null === $b ) {
		return '';
	}
	if ( 'farbe' === $b['typ'] ) {
		$pakete = tierhilfe_farbpakete();
		$paket  = (string) get_theme_mod( 'th_farbpaket', tierhilfe_paket_der_seite() );
		if ( isset( $pakete[ $paket ]['werte'][ $schluessel ] ) ) {
			return $pakete[ $paket ]['werte'][ $schluessel ];
		}
	}
	return $b['standard'];
}

/**
 * Prüft einen Wert nach seiner Beschreibung. Ungültig => Standardwert.
 *
 * @param string $schluessel Schlüssel ohne Präfix.
 * @param mixed  $wert       Rohwert.
 * @return mixed Geprüfter Wert.
 */
function tierhilfe_bereinige( $schluessel, $wert ) {
	$b = tierhilfe_beschreibung( $schluessel );
	if ( null === $b ) {
		return '';
	}
	switch ( $b['typ'] ) {
		case 'farbe':
			$farbe = is_string( $wert ) ? sanitize_hex_color( strtolower( trim( $wert ) ) ) : null;
			return $farbe ? $farbe : tierhilfe_standard( $schluessel );
		case 'zahl':
			if ( ! is_numeric( $wert ) ) {
				return $b['standard'];
			}
			$zahl = max( (float) $b['min'], min( (float) $b['max'], (float) $wert ) );
			return ( floor( $b['schritt'] ) === (float) $b['schritt'] ) ? (int) round( $zahl ) : round( $zahl, 2 );
		case 'schrift':
			return ( is_string( $wert ) && isset( tierhilfe_schriften()[ $wert ] ) ) ? $wert : $b['standard'];
		case 'auswahl':
			return ( is_string( $wert ) && isset( $b['auswahl'][ $wert ] ) ) ? $wert : $b['standard'];
		case 'janein':
			return in_array( $wert, array( true, 1, '1', 'true', 'on' ), true );
		case 'url':
			return is_string( $wert ) ? esc_url_raw( trim( $wert ), array( 'http', 'https', 'mailto' ) ) : '';
		case 'bild':
		case 'video':
			return absint( $wert );
		case 'schriftdatei':
			$datei = absint( $wert );
			return ( $datei && 'woff2' === strtolower( pathinfo( (string) get_attached_file( $datei ), PATHINFO_EXTENSION ) ) ) ? $datei : 0;
		case 'textlang':
			return is_string( $wert ) ? sanitize_textarea_field( $wert ) : '';
		default:
			return is_string( $wert ) ? sanitize_text_field( $wert ) : '';
	}
}

/**
 * Liest einen Wert, immer geprüft.
 *
 * @param string $schluessel Schlüssel ohne Präfix.
 * @return mixed
 */
function tierhilfe_wert( $schluessel ) {
	return tierhilfe_bereinige( $schluessel, get_theme_mod( 'th_' . $schluessel, tierhilfe_standard( $schluessel ) ) );
}

/**
 * Text eines Textfelds, bei leerem Feld der übersetzte Ersatztext.
 *
 * @param string $schluessel Schlüssel ohne Präfix.
 * @param string $ersatz     Text, wenn das Feld leer ist.
 * @return string
 */
function tierhilfe_text( $schluessel, $ersatz = '' ) {
	$text = (string) tierhilfe_wert( $schluessel );
	return '' !== trim( $text ) ? $text : $ersatz;
}

/**
 * Der CSS-Wert eines Design-Werts, so wie er in :root steht (mit Einheit bzw. Schriftstapel).
 *
 * @param string $schluessel Schlüssel ohne Präfix.
 * @return string
 */
function tierhilfe_css_wert( $schluessel ) {
	$b    = tierhilfe_design_werte()[ $schluessel ];
	$wert = tierhilfe_wert( $schluessel );
	if ( 'schrift' === $b['typ'] ) {
		return tierhilfe_schriften()[ $wert ];
	}
	if ( 'zahl' === $b['typ'] ) {
		return $wert . $b['einheit'];
	}
	return (string) $wert;
}

/**
 * Name der CSS-Variablen eines Design-Werts: farbe_leit => --th-leit, radius_klein => --th-radius-klein.
 *
 * @param string $schluessel Schlüssel ohne Präfix.
 * @return string
 */
function tierhilfe_css_name( $schluessel ) {
	return '--th-' . str_replace( '_', '-', preg_replace( '/^farbe_/', '', $schluessel ) );
}

/**
 * CSS-Variablen für :root. Alle Werte sind vorher geprüft (Farbe, Zahl, Auswahl).
 *
 * @return string
 */
function tierhilfe_css_variablen() {
	$css = '';
	foreach ( array_keys( tierhilfe_design_werte() ) as $schluessel ) {
		$css .= tierhilfe_css_name( $schluessel ) . ':' . tierhilfe_css_wert( $schluessel ) . ';';
	}
	return ':root{' . $css . '}';
}

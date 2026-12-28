<?php
/**
 * Tierhilfe – Customizer, Live-Vorschau, Export und Import.
 *
 * Aufgabe: Baut aus inc/werte.php den Bereich „Tierhilfe“ im Customizer:
 * Farben, Schrift, Layout, Kopf, Startseite & Hero, Footer, Handy, Einstellungen sichern.
 * Jede Einstellung hat eine Prüffunktion (tierhilfe_customizer_pruefen → tierhilfe_bereinige).
 * Design-Werte ändern sich in der Vorschau sofort (postMessage, js/th-customizer-vorschau.js).
 *
 * Export/Import: ohne eigenes Formular, ohne AJAX. Der Export steht als JSON in einem Textfeld
 * (mit Knopf „Herunterladen“, erzeugt im Browser). Der Import ist eine normale Customizer-Einstellung:
 * JSON einfügen, „Veröffentlichen“ – WordPress prüft Rechte und Nonce, jeder Wert wird einzeln geprüft.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prüffunktion für alle Theme-Einstellungen im Customizer.
 *
 * @param mixed                $wert    Neuer Wert.
 * @param WP_Customize_Setting $setting Einstellung.
 * @return mixed
 */
function tierhilfe_customizer_pruefen( $wert, $setting ) {
	return tierhilfe_bereinige( substr( $setting->id, 3 ), $wert );
}

/**
 * Import-Feld: nur gültiges JSON eines Tierhilfe-Exports, höchstens 50 KB.
 *
 * @param mixed $wert Eingefügter Text.
 * @return string
 */
function tierhilfe_import_pruefen( $wert ) {
	if ( ! is_string( $wert ) || '' === trim( $wert ) || strlen( $wert ) > 51200 ) {
		return '';
	}
	$daten = json_decode( $wert, true );
	if ( ! is_array( $daten ) || ( ! isset( $daten['werte'] ) && ! isset( $daten['einstellungen'] ) ) ) {
		return '';
	}
	return wp_json_encode( $daten );
}

/**
 * Meldung bei ungültigem Import.
 *
 * @param WP_Error $fehler Fehlerobjekt.
 * @param mixed    $wert   Eingefügter Text.
 * @return WP_Error
 */
function tierhilfe_import_bestaetigen( $fehler, $wert ) {
	if ( is_string( $wert ) && '' !== trim( $wert ) && '' === tierhilfe_import_pruefen( $wert ) ) {
		$fehler->add( 'th_import', __( 'This is not a valid Speed and Light settings file (JSON with “werte” or “einstellungen”).', 'tierhilfe' ) );
	}
	return $fehler;
}

/**
 * Alle Einstellungen als Daten für den Export.
 *
 * @return array<string,mixed>
 */
function tierhilfe_export_daten() {
	$daten = array(
		'format'        => 'tierhilfe-einstellungen',
		'theme_version' => tierhilfe_version(),
		'seite'         => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		'werte'         => array(),
		'einstellungen' => array(),
	);
	foreach ( array_keys( tierhilfe_design_werte() ) as $schluessel ) {
		$daten['werte'][ $schluessel ] = tierhilfe_wert( $schluessel );
	}
	foreach ( array_keys( tierhilfe_optionen() ) as $schluessel ) {
		$daten['einstellungen'][ $schluessel ] = tierhilfe_wert( $schluessel );
	}
	return $daten;
}

/**
 * Übernimmt importierte Daten. Bild- und Video-IDs nur, wenn der Export von derselben Seite stammt.
 * Auch per WP-CLI nutzbar: wp eval 'tierhilfe_import_anwenden( json_decode( file_get_contents( "x.json" ), true ) );'
 *
 * @param array<string,mixed> $daten Daten im Export-Format.
 * @return int Zahl der übernommenen Werte.
 */
function tierhilfe_import_anwenden( $daten ) {
	if ( ! is_array( $daten ) ) {
		return 0;
	}
	$gleiche_seite = isset( $daten['seite'] ) && wp_parse_url( home_url(), PHP_URL_HOST ) === $daten['seite'];
	$alle          = array_merge(
		isset( $daten['einstellungen'] ) && is_array( $daten['einstellungen'] ) ? $daten['einstellungen'] : array(),
		isset( $daten['werte'] ) && is_array( $daten['werte'] ) ? $daten['werte'] : array()
	);
	$anzahl        = 0;
	if ( isset( $alle['farbpaket'] ) ) {
		set_theme_mod( 'th_farbpaket', tierhilfe_bereinige( 'farbpaket', $alle['farbpaket'] ) );
		unset( $alle['farbpaket'] );
		++$anzahl;
	}
	foreach ( $alle as $schluessel => $wert ) {
		$b = tierhilfe_beschreibung( (string) $schluessel );
		if ( null === $b || ( in_array( $b['typ'], array( 'bild', 'video', 'schriftdatei' ), true ) && ! $gleiche_seite ) ) {
			continue;
		}
		set_theme_mod( 'th_' . $schluessel, tierhilfe_bereinige( (string) $schluessel, $wert ) );
		++$anzahl;
	}
	return $anzahl;
}

/**
 * Nach dem Speichern: Import ausführen und das Feld leeren.
 */
function tierhilfe_import_nach_speichern() {
	$roh = (string) get_theme_mod( 'th_import', '' );
	if ( '' === $roh ) {
		return;
	}
	remove_theme_mod( 'th_import' );
	tierhilfe_import_anwenden( json_decode( $roh, true ) );
}
add_action( 'customize_save_after', 'tierhilfe_import_nach_speichern', 5 );

/**
 * Customizer aufbauen.
 *
 * @param WP_Customize_Manager $c Customizer.
 */
function tierhilfe_customizer( $c ) {
	require_once get_template_directory() . '/inc/class-tierhilfe-export-control.php';

	$c->add_panel(
		'tierhilfe',
		array(
			'title'    => __( 'Speed and Light theme', 'tierhilfe' ),
			'priority' => 25,
		)
	);
	$bereiche   = array(
		'farben'  => __( 'Colours', 'tierhilfe' ),
		'schrift' => __( 'Typography', 'tierhilfe' ),
		'layout'  => __( 'Layout', 'tierhilfe' ),
		'kopf'    => __( 'Header', 'tierhilfe' ),
		'hero'    => __( 'Front page, hero and video', 'tierhilfe' ),
		'fuss'    => __( 'Footer', 'tierhilfe' ),
		'handy'   => __( 'Phones', 'tierhilfe' ),
		'daten'   => __( 'Export and import settings', 'tierhilfe' ),
	);
	$prioritaet = 10;
	foreach ( $bereiche as $id => $titel ) {
		$c->add_section(
			'th_' . $id,
			array(
				'title'    => $titel,
				'panel'    => 'tierhilfe',
				'priority' => $prioritaet,
			)
		);
		$prioritaet += 10;
	}

	$schrift_auswahl = array(
		'system'   => __( 'System font (fastest, no download)', 'tierhilfe' ),
		'serif'    => __( 'Warm serif (system fonts, no download)', 'tierhilfe' ),
		'fraunces' => __( 'Fraunces – round, warm serif (own server)', 'tierhilfe' ),
		'nunito'   => __( 'Nunito – friendly, rounded sans (own server)', 'tierhilfe' ),
		'inter'    => __( 'Inter – modern, clear sans (own server)', 'tierhilfe' ),
		'eigen'    => __( 'Own font from the media library (WOFF2)', 'tierhilfe' ),
	);

	$alle = array_merge( tierhilfe_optionen(), tierhilfe_design_werte() );
	// Farbpaket zuerst, damit es oben im Abschnitt Farben steht.
	$alle = array( 'farbpaket' => $alle['farbpaket'] ) + $alle;

	foreach ( $alle as $schluessel => $b ) {
		$id     = 'th_' . $schluessel;
		$design = isset( tierhilfe_design_werte()[ $schluessel ] );
		$c->add_setting(
			$id,
			array(
				'default'           => tierhilfe_standard( $schluessel ),
				'sanitize_callback' => 'tierhilfe_customizer_pruefen',
				'transport'         => $design && 'schrift' !== $b['typ'] ? 'postMessage' : 'refresh',
				'capability'        => 'edit_theme_options',
			)
		);
		$basis = array(
			'label'    => $b['label'],
			'section'  => 'th_' . $b['bereich'],
			'priority' => 'schriftdatei' === $b['typ'] ? 50 : 10, // Schriftdatei unter die Schriftauswahl.
		);
		switch ( $b['typ'] ) {
			case 'farbe':
				$c->add_control( new WP_Customize_Color_Control( $c, $id, $basis ) );
				break;
			case 'bild':
			case 'video':
			case 'schriftdatei':
				$arten = array(
					'bild'         => 'image',
					'video'        => 'video',
					'schriftdatei' => 'font',
				);
				$c->add_control( new WP_Customize_Media_Control( $c, $id, array_merge( $basis, array( 'mime_type' => $arten[ $b['typ'] ] ) ) ) );
				break;
			case 'zahl':
				$c->add_control(
					$id,
					array_merge(
						$basis,
						array(
							'type'        => 'number',
							'input_attrs' => array(
								'min'  => $b['min'],
								'max'  => $b['max'],
								'step' => $b['schritt'],
							),
						)
					)
				);
				break;
			case 'schrift':
				$c->add_control(
					$id,
					array_merge(
						$basis,
						array(
							'type'    => 'select',
							'choices' => $schrift_auswahl,
						)
					)
				);
				break;
			case 'auswahl':
				$c->add_control(
					$id,
					array_merge(
						$basis,
						array(
							'type'    => 'select',
							'choices' => $b['auswahl'],
						)
					)
				);
				break;
			case 'janein':
				$c->add_control( $id, array_merge( $basis, array( 'type' => 'checkbox' ) ) );
				break;
			case 'textlang':
				$c->add_control( $id, array_merge( $basis, array( 'type' => 'textarea' ) ) );
				break;
			case 'url':
				$c->add_control( $id, array_merge( $basis, array( 'type' => 'url' ) ) );
				break;
			default:
				$c->add_control( $id, array_merge( $basis, array( 'type' => 'text' ) ) );
		}
	}

	// Export (nur Anzeige) und Import.
	$c->add_setting(
		'th_export',
		array(
			'type'              => 'theme_mod',
			'sanitize_callback' => '__return_empty_string',
			'capability'        => 'edit_theme_options',
		)
	);
	$c->add_control(
		new Tierhilfe_Export_Control(
			$c,
			'th_export',
			array(
				'label'       => __( 'Export', 'tierhilfe' ),
				'description' => __( 'All theme settings as JSON. Copy or download; reload the Customizer after publishing to see new values.', 'tierhilfe' ),
				'section'     => 'th_daten',
			)
		)
	);
	$c->add_setting(
		'th_import',
		array(
			'type'              => 'theme_mod',
			'default'           => '',
			'sanitize_callback' => 'tierhilfe_import_pruefen',
			'validate_callback' => 'tierhilfe_import_bestaetigen',
			'capability'        => 'edit_theme_options',
		)
	);
	$c->add_control(
		'th_import',
		array(
			'type'        => 'textarea',
			'label'       => __( 'Import', 'tierhilfe' ),
			'description' => __( 'Paste a Speed and Light export here and click “Publish”. Every value is checked; images and videos are only taken over from the same site.', 'tierhilfe' ),
			'section'     => 'th_daten',
		)
	);
}
add_action( 'customize_register', 'tierhilfe_customizer' );

/**
 * Skript für die Steuerleiste (Farbpakete, Export-Download).
 */
function tierhilfe_customizer_steuerung() {
	wp_enqueue_script( 'tierhilfe-customizer-steuerung', get_template_directory_uri() . '/js/th-customizer-steuerung.js', array( 'customize-controls' ), tierhilfe_version(), true );
	$pakete = array();
	foreach ( tierhilfe_farbpakete() as $schluessel => $paket ) {
		$pakete[ $schluessel ] = $paket['werte'];
	}
	// Größen-Hinweise: Video über 5 MB, eigene Schrift über 60 KB (%s = Größe der gewählten Datei).
	$grenzen = array(
		/* translators: %s: file size, e.g. "7.4 MB" */
		'th_hero_video'      => array( 5242880, __( 'This video file is %s. Videos over 5 MB load slowly on many connections – ideally ≤ 2 MB (10–20 s, 720p, without sound).', 'tierhilfe' ) ),
		/* translators: %s: file size, e.g. "7.4 MB" */
		'th_hero_video_2'    => array( 5242880, __( 'This video file is %s. Videos over 5 MB load slowly on many connections – ideally ≤ 2 MB (10–20 s, 720p, without sound).', 'tierhilfe' ) ),
		/* translators: %s: file size, e.g. "7.4 MB" */
		'th_hero_video_3'    => array( 5242880, __( 'This video file is %s. Videos over 5 MB load slowly on many connections – ideally ≤ 2 MB (10–20 s, 720p, without sound).', 'tierhilfe' ) ),
		/* translators: %s: file size, e.g. "7.4 MB" */
		'th_hero_video_4'    => array( 5242880, __( 'This video file is %s. Videos over 5 MB load slowly on many connections – ideally ≤ 2 MB (10–20 s, 720p, without sound).', 'tierhilfe' ) ),
		/* translators: %s: file size, e.g. "7.4 MB" */
		'th_hero_video_webm' => array( 5242880, __( 'This video file is %s. Videos over 5 MB load slowly on many connections – ideally ≤ 2 MB (10–20 s, 720p, without sound).', 'tierhilfe' ) ),
		/* translators: %s: file size, e.g. "84 KB" */
		'th_schrift_eigen'   => array( 61440, __( 'This font file is %s. More than 60 KB slows down every page – use a Latin subset.', 'tierhilfe' ) ),
	);
	wp_add_inline_script(
		'tierhilfe-customizer-steuerung',
		'window.tierhilfePakete=' . wp_json_encode( $pakete ) . ';window.tierhilfeSeite=' . wp_json_encode( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . ';window.tierhilfeGrenzen=' . wp_json_encode( $grenzen ) . ';',
		'before'
	);
}
add_action( 'customize_controls_enqueue_scripts', 'tierhilfe_customizer_steuerung' );

/**
 * Skript für die Live-Vorschau (setzt CSS-Variablen ohne Neuladen).
 */
function tierhilfe_customizer_vorschau() {
	wp_enqueue_script( 'tierhilfe-customizer-vorschau', get_template_directory_uri() . '/js/th-customizer-vorschau.js', array( 'customize-preview' ), tierhilfe_version(), true );
	$werte = array();
	foreach ( tierhilfe_design_werte() as $schluessel => $b ) {
		$werte[ $schluessel ] = array(
			'var'     => tierhilfe_css_name( $schluessel ),
			'einheit' => isset( $b['einheit'] ) ? $b['einheit'] : '',
			'typ'     => $b['typ'],
		);
	}
	wp_add_inline_script(
		'tierhilfe-customizer-vorschau',
		'window.tierhilfeWerte=' . wp_json_encode( $werte ) . ';window.tierhilfeSchriften=' . wp_json_encode( tierhilfe_schriften() ) . ';',
		'before'
	);
}
add_action( 'customize_preview_init', 'tierhilfe_customizer_vorschau' );

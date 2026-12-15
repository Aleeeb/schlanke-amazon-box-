<?php
/**
 * Tierhilfe – Seitenleiste mischen: Organisationen verteilen, „Meistgelesen“ einfügen.
 *
 * Aufgabe: Sitzt im Widget-Bereich „sidebar-1“ das Widget „Naturschutz-Boxen“ (Plugin 1AB SEO), zeigt das Theme nicht
 * eine lange Karte am Ende, sondern je Organisation eine eigene Karte (Logo und Knöpfe) und verteilt diese gleichmäßig
 * zwischen die anderen Widgets. So wechseln sich Menüs, Bilder und Spendenhinweise ab. Dazu kommt, wenn die Statistik
 * (Plugin 1AB-Test-Statistik) Aufrufe dieser Seite gespeichert hat, die Karte „Meistgelesen in dieser Woche“ mit den
 * drei Artikeln der letzten sieben Tage (Vorschaubild und Titel, Daten 6 Stunden zwischengespeichert). Ohne Plugin oder
 * ohne Daten bleibt alles beim bisherigen Verhalten. Abschalten: add_filter( 'tierhilfe_seitenleiste_mix', '__return_false' ).
 * Gestaltung: css/seitenleiste.css und css/favoriten.css (wird bei aktiver Karte geladen).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ist das Mischen an und gibt es das Naturschutz-Widget?
 *
 * @return bool
 */
function tierhilfe_mix_aktiv() {
	return (bool) apply_filters( 'tierhilfe_seitenleiste_mix', true ) && function_exists( 'ab_seo_profil' ) && class_exists( 'AB_SEO_Widget_Natur' );
}

/**
 * Einschubplan für „sidebar-1“: Liste von Karten und der Platz (Anzahl Widgets davor).
 * Wird je Seitenaufruf einmal gebaut.
 *
 * @return array{plan:array<int,array>,natur:array<int,string>}
 */
function tierhilfe_mix_plan() {
	static $plan = null;
	if ( null !== $plan ) {
		return $plan;
	}
	$plan = array(
		'plan'  => array(),
		'natur' => array(),
	);
	$bereiche = wp_get_sidebars_widgets();
	$ids      = isset( $bereiche['sidebar-1'] ) ? (array) $bereiche['sidebar-1'] : array();
	$andere   = 0;
	$karten   = array();
	$schluess = array();
	$alle     = (array) get_option( 'widget_ab_natur', array() );
	foreach ( $ids as $id ) {
		if ( 0 === strpos( $id, 'ab_natur-' ) ) {
			$plan['natur'][] = $id;
			$nr              = (int) substr( $id, 9 );
			$inst            = isset( $alle[ $nr ] ) ? (array) $alle[ $nr ] : array();
			$profil          = ab_seo_profil();
			$keys            = ! empty( $inst['nur'] ) ? array_map( 'trim', explode( ',', $inst['nur'] ) ) : array_keys( (array) $profil['orgs'] );
			foreach ( $keys as $k ) {
				if ( isset( $profil['orgs'][ $k ] ) ) {
					$schluess[] = $k;
				}
			}
			continue;
		}
		++$andere;
	}
	foreach ( array_unique( $schluess ) as $k ) {
		$karten[] = array(
			'art' => 'org',
			'key' => $k,
		);
	}
	if ( tierhilfe_mix_top() ) {
		// „Meistgelesen“ nach dem ersten Drittel der Seitenleiste, die Organisationen danach gleichmäßig verteilt.
		array_splice(
			$karten,
			0,
			0,
			array(
				array( 'art' => 'top' ),
			)
		);
	}
	$n = count( $karten );
	foreach ( $karten as $i => $karte ) {
		// Gleichmäßig auf die Lücken nach dem 2. Widget bis vor das letzte verteilen.
		$platz                  = (int) max( 2, round( ( $i + 1 ) * ( $andere + 1 ) / ( $n + 1 ) ) );
		$karte['platz']         = min( $platz, max( 1, $andere ) );
		$plan['plan'][]         = $karte;
	}
	return $plan;
}

/**
 * Die drei meistgelesenen Artikel der letzten sieben Tage aus der Statistik dieser Seite.
 *
 * @return WP_Post[]
 */
function tierhilfe_mix_top() {
	static $liste = null;
	if ( null !== $liste ) {
		return $liste;
	}
	$liste = array();
	if ( ! apply_filters( 'tierhilfe_meistgelesen', true ) ) {
		return $liste;
	}
	$ids = get_transient( 'tierhilfe_meistgelesen' );
	if ( false === $ids ) {
		$ids = array();
		global $wpdb;
		$tabelle = $wpdb->prefix . 'mini_statistik';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tabelle ) ) ) === $tabelle ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$ohne  = preg_replace( '/^www\./', '', $host );
			$von   = gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS );
			$zeile = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT path, COUNT(DISTINCT visitor) AS n FROM {$tabelle} WHERE kind = 'view' AND hum = 1 AND day >= %s AND site IN (%s, %s) AND path LIKE %s GROUP BY path ORDER BY n DESC LIMIT 12", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$von,
					$host,
					$ohne,
					$wpdb->esc_like( '/artikel/' ) . '%'
				)
			);
			foreach ( (array) $zeile as $z ) {
				$seite = get_page_by_path( trim( (string) $z->path, '/' ) );
				if ( $seite && 'publish' === $seite->post_status ) {
					$ids[] = (int) $seite->ID;
				}
				if ( count( $ids ) >= 3 ) {
					break;
				}
			}
		}
		set_transient( 'tierhilfe_meistgelesen', $ids, 6 * HOUR_IN_SECONDS );
	}
	if ( $ids ) {
		$liste = get_posts(
			array(
				'post__in'            => array_map( 'absint', (array) $ids ),
				'post_type'           => array( 'post', 'page' ),
				'post_status'         => 'publish',
				'orderby'             => 'post__in',
				'posts_per_page'      => 3,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
	}
	return $liste;
}

/**
 * Karte „Meistgelesen in dieser Woche“.
 */
function tierhilfe_mix_top_ausgeben() {
	$liste = tierhilfe_mix_top();
	if ( ! $liste ) {
		return;
	}
	echo '<section class="widget th-widget th-top"><h2 class="widget-title th-widget__titel">' . esc_html__( 'Most read this week', 'tierhilfe' ) . '</h2><ol class="th-fav th-top__liste">';
	foreach ( $liste as $beitrag ) {
		$bild = get_the_post_thumbnail(
			$beitrag,
			'thumbnail',
			array(
				'class'    => 'th-fav__bild',
				'alt'      => '',
				'loading'  => 'lazy',
				'decoding' => 'async',
				'width'    => 60,
				'height'   => 60,
			)
		);
		if ( '' === $bild ) {
			$bild = '<span class="th-fav__bild th-fav__bild--leer" aria-hidden="true"></span>';
		}
		echo '<li><a href="' . esc_url( get_permalink( $beitrag ) ) . '">' . wp_kses_post( $bild ) . '<span class="th-fav__titel">' . esc_html( get_the_title( $beitrag ) ) . '</span></a></li>';
	}
	echo '</ol></section>';
}

/**
 * Eine Organisation als eigene Karte (Logo, Knöpfe; Name und Kurztext zeigt das Logo über den alt-Text).
 *
 * @param string $schluessel Schlüssel aus dem Profil des Plugins 1AB SEO.
 * @param bool   $mit_titel  Überschrift über der Karte (nur bei der ersten).
 */
function tierhilfe_mix_org_ausgeben( $schluessel, $mit_titel ) {
	$profil = ab_seo_profil();
	if ( ! isset( $profil['orgs'][ $schluessel ] ) ) {
		return;
	}
	list( $name, $kurz, $mitglied, $spende ) = $profil['orgs'][ $schluessel ];
	$logos = (array) get_option( 'ab_seo_logos', array() );
	$logo  = ! empty( $logos[ $schluessel ] ) ? wp_get_attachment_image( (int) $logos[ $schluessel ], 'medium', false, array( 'class' => 'ab-org__logo', 'loading' => 'lazy', 'alt' => $name ) ) : '';
	echo '<section class="widget th-widget ab-widget ab-widget--natur th-mix-org">';
	if ( $mit_titel && ! empty( $profil['natur_titel'] ) ) {
		echo '<h2 class="widget-title th-widget__titel">' . esc_html( $profil['natur_titel'] ) . '</h2>';
	}
	echo '<ul class="ab-orgs"><li class="ab-org">' . ( $logo ? '<span class="ab-org__logobox">' . wp_kses_post( $logo ) . '</span>' : '' ) . '<strong class="ab-org__name">' . esc_html( $name ) . '</strong><span class="ab-org__kurz">' . esc_html( $kurz ) . '</span><span class="ab-btn-reihe">';
	// Die Knöpfe sind in ab_seo_button() einzeln maskiert.
	echo ab_seo_button( $mitglied, $profil['mitglied'], 'sekundaer' ) . ab_seo_button( $spende, $mitglied ? $profil['spenden'] : $profil['unterstuetzen'], 'spende' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '</span></li></ul></section>';
}

/**
 * Wird „sidebar-1“ gerade wirklich ausgegeben? Den Filter „dynamic_sidebar_params“ ruft WordPress auch auf, wenn es nur
 * ein einzelnes Widget rendert (Widgets-Bildschirm, REST-Schnittstelle). Eine Ausgabe dort landet vor der JSON-Antwort.
 *
 * @param bool|null $setzen Neuer Zustand oder null zum Abfragen.
 * @return bool
 */
function tierhilfe_mix_in_ausgabe( $setzen = null ) {
	static $an = false;
	if ( null !== $setzen ) {
		$an = (bool) $setzen;
	}
	return $an;
}
add_action(
	'dynamic_sidebar_before',
	function ( $index ) {
		tierhilfe_mix_in_ausgabe( 'sidebar-1' === $index );
	}
);
add_action(
	'dynamic_sidebar_after',
	function () {
		tierhilfe_mix_in_ausgabe( false );
	},
	20
);

/**
 * Vor jedem Widget von „sidebar-1“: fällige Einschübe ausgeben.
 *
 * @param array $params Parameter des Widgets.
 * @return array
 */
function tierhilfe_mix_vor_widget( $params ) {
	static $gezaehlt = 0;
	static $titel_da = false;
	if ( ! tierhilfe_mix_in_ausgabe() || ! isset( $params[0]['id'] ) || 'sidebar-1' !== $params[0]['id'] || ! tierhilfe_mix_aktiv() ) {
		return $params;
	}
	$widget_id = isset( $params[0]['widget_id'] ) ? (string) $params[0]['widget_id'] : '';
	$plan      = tierhilfe_mix_plan();
	if ( in_array( $widget_id, $plan['natur'], true ) ) {
		return $params; // wird über widget_display_callback ausgeblendet; kein Zählen.
	}
	foreach ( $plan['plan'] as $i => $karte ) {
		if ( ! isset( $plan['plan'][ $i ]['fertig'] ) && $karte['platz'] === $gezaehlt ) {
			tierhilfe_mix_karte( $karte, $titel_da );
		}
	}
	++$gezaehlt;
	return $params;
}
add_filter( 'dynamic_sidebar_params', 'tierhilfe_mix_vor_widget' );

/**
 * Gibt eine Karte des Plans aus.
 *
 * @param array $karte     Eintrag des Plans.
 * @param bool  $titel_da  Wurde die Überschrift schon gezeigt (wird gesetzt).
 */
function tierhilfe_mix_karte( $karte, &$titel_da ) {
	static $gezeigt = array();
	$kennung = 'top' === $karte['art'] ? 'top' : 'org-' . $karte['key'];
	if ( isset( $gezeigt[ $kennung ] ) ) {
		return;
	}
	$gezeigt[ $kennung ] = true;
	if ( 'top' === $karte['art'] ) {
		tierhilfe_mix_top_ausgeben();
		return;
	}
	tierhilfe_mix_org_ausgeben( $karte['key'], ! $titel_da );
	$titel_da = true;
}

/**
 * Nach dem letzten Widget: noch nicht gezeigte Karten anhängen (zu wenige Widgets).
 *
 * @param int|string $index Widget-Bereich.
 */
function tierhilfe_mix_rest( $index ) {
	if ( 'sidebar-1' !== $index || ! tierhilfe_mix_aktiv() ) {
		return;
	}
	$titel_da = true;
	foreach ( tierhilfe_mix_plan()['plan'] as $karte ) {
		tierhilfe_mix_karte( $karte, $titel_da );
	}
}
add_action( 'dynamic_sidebar_after', 'tierhilfe_mix_rest' );

/**
 * Das Naturschutz-Widget selbst an seinem Platz weglassen (seine Organisationen erscheinen als einzelne Karten).
 *
 * @param array|false $instance Einstellungen.
 * @param WP_Widget   $widget   Widget-Objekt.
 * @return array|false
 */
function tierhilfe_mix_natur_weglassen( $instance, $widget ) {
	if ( $widget instanceof AB_SEO_Widget_Natur && tierhilfe_mix_aktiv() && in_array( $widget->id, tierhilfe_mix_plan()['natur'], true ) ) {
		return false;
	}
	return $instance;
}
add_filter( 'widget_display_callback', 'tierhilfe_mix_natur_weglassen', 10, 2 );

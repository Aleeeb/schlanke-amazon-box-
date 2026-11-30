<?php
/**
 * 1AB Speed – WordPress schlanker machen (alles standardmäßig aus)
 *
 * - spec:       Links beim Draufzeigen vorab laden (WordPress 6.8+ „Speculative Loading“, Stufe „moderate“).
 *               Nur „prefetch“ (die Seite wird geholt, aber kein JavaScript ausgeführt). Kein „prerender“, weil die
 *               1AB-Test-Statistik Aufrufe per JavaScript zählt und vorab angezeigte Seiten sonst mitzählen würden.
 * - xmlrpc:     XML-RPC abschalten (häufiges Angriffsziel; nur Jetpack und die alte Handy-App brauchen es).
 * - embeds:     Eigene Beiträge nicht mehr als „Einbettung“ für fremde Seiten anbieten (wp-embed.js, Discovery-Links).
 *               YouTube, Vimeo & Co. in eigenen Beiträgen funktionieren weiter.
 * - head_clean: RSD-, wlwmanifest- und Shortlink-Zeilen sowie die WordPress-Versionsnummer aus dem Kopf entfernen.
 * - heartbeat:  WordPress-„Herzschlag“ (Autospeichern, Sperren im Editor) nur alle 60 statt 15–60 Sekunden.
 *
 * Bewusst NICHT dabei: Dashicons abschalten. Für Besucher lädt WordPress sie nur, wenn Theme/Plugin sie wirklich
 * benutzt – Abschalten würde dort Symbole entfernen (und abhängige Styles gleich mit).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ---------- Links vorab laden ---------- */
add_filter( 'wp_speculation_rules_configuration', 'abspeed_spec_config', 20 );
function abspeed_spec_config( $config ) {
	if ( ! abspeed_opt( 'spec' ) || ! is_array( $config ) ) { return $config; } // null = von WordPress/anderen abgeschaltet: so lassen
	if ( function_exists( 'abspeed_view_mode' ) && abspeed_view_mode() === 'off' ) { return $config; }
	$config['mode']      = 'prefetch';
	$config['eagerness'] = 'moderate';
	return $config;
}
/* Nie vorab laden: Warenkorb/Kasse (Anmelde- und Admin-Seiten schließt WordPress selbst aus) */
add_filter( 'wp_speculation_rules_href_exclude_paths', 'abspeed_spec_exclude', 20, 2 );
function abspeed_spec_exclude( $paths, $mode = '' ) {
	if ( ! abspeed_opt( 'spec' ) || ! is_array( $paths ) ) { return $paths; }
	return array_merge( $paths, array( '/warenkorb/*', '/kasse/*', '/cart/*', '/checkout/*' ) );
}

/* ---------- XML-RPC ---------- */
add_filter( 'xmlrpc_enabled', function ( $on ) { return abspeed_opt( 'xmlrpc' ) ? false : $on; }, 20 );
add_filter( 'xmlrpc_methods', function ( $m ) {
	if ( ! abspeed_opt( 'xmlrpc' ) || ! is_array( $m ) ) { return $m; }
	unset( $m['pingback.ping'], $m['pingback.extensions.getPingbacks'] ); // auch Pingback-Missbrauch (DDoS über fremde Seiten) verhindern
	return $m;
}, 20 );
add_filter( 'wp_headers', function ( $h ) {
	if ( abspeed_opt( 'xmlrpc' ) && is_array( $h ) ) { unset( $h['X-Pingback'] ); }
	return $h;
}, 20 );

/* ---------- Embeds, Kopfzeilen, Heartbeat ---------- */
add_action( 'init', 'abspeed_slim_init', 20 );
function abspeed_slim_init() {
	if ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) { return; }
	if ( abspeed_opt( 'xmlrpc' ) ) { remove_action( 'wp_head', 'rsd_link' ); }
	if ( abspeed_opt( 'embeds' ) ) {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		add_action( 'wp_footer', function () { wp_dequeue_script( 'wp-embed' ); }, 1 );
	}
	if ( abspeed_opt( 'head_clean' ) ) {
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
	}
}
add_filter( 'heartbeat_settings', function ( $s ) {
	if ( abspeed_opt( 'heartbeat' ) && is_array( $s ) ) { $s['interval'] = 60; $s['minimalInterval'] = 60; }
	return $s;
}, 20 );

/* ---------- VG-Wort METIS: Admin-Stylesheet nicht für Besucher laden ---------- */
/* Prüfbericht 23.11.: vgw-metis-sidebar.css ist eine Datei für den Editor, wird aber auf jeder Seite mitgeladen.
   Nur für nicht angemeldete Besucher, und nur, wenn kein anderes Stylesheet davon abhängt. Die Zählmarke bleibt unberührt. */
add_action( 'wp_print_styles', 'abspeed_vgw_css', 1 );
function abspeed_vgw_css() {
	if ( ! abspeed_opt( 'vgw_css' ) || is_admin() || is_user_logged_in() || ! function_exists( 'wp_styles' ) ) { return; }
	$ws = wp_styles();
	foreach ( (array) $ws->queue as $h ) {
		if ( empty( $ws->registered[ $h ] ) ) { continue; }
		$src = (string) $ws->registered[ $h ]->src;
		if ( stripos( $src, 'vgw-metis' ) === false || stripos( $src, 'sidebar' ) === false ) { continue; }
		foreach ( (array) $ws->queue as $o ) { if ( $o !== $h && ! empty( $ws->registered[ $o ] ) && in_array( $h, (array) $ws->registered[ $o ]->deps, true ) ) { continue 2; } }
		wp_dequeue_style( $h );
	}
}

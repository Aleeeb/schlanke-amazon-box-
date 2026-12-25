<?php
/**
 * 1AB Speed – Ersatz für a3 Lazy Load (Ergänzungen zum Lazy Load im Hauptplugin)
 *
 * Was a3 Lazy Load kann und 1AB Speed bisher fehlte:
 * - Bilder/Iframes/Videos außerhalb des Beitragstexts (Theme-Teile, alle Widgets, Ähnliche Beiträge, WooCommerce …)
 *   => „Ganze Seite“: ein Durchgang über die fertige Seite, setzt natives loading="lazy" (ohne JavaScript-Tausch).
 * - Gravatare / Kommentarbilder => Filter get_avatar.
 * - Block- und HTML-Widgets => widget_block_content, widget_custom_html_content (volle Behandlung inkl. YouTube-Klickvorschau).
 * - Ausschluss ganzer Seiten (Adressteile) und einzelner Bilder per Dateiname, data-no-lazy / data-skip-lazy.
 * - Zusätzlich (a3 kann das nicht): Hintergrundbilder aus style="background-image:url(…)" erst laden, wenn sie fast sichtbar sind.
 *
 * Kein doppeltes Lazy Load: Ist a3 aktiv, lässt 1AB Speed Bilder, Iframes und Hintergründe a3 und zeigt im Backend
 * „a3 Lazy Load kann jetzt deaktiviert werden“. Sobald a3 aus ist, übernimmt 1AB Speed automatisch.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Teil der Adresse, auf dem 1AB Speed nichts verändern soll (eine Zeile pro Eintrag). */
function abspeed_url_excluded( $uri = null ) {
	if ( null === $uri ) { $uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; }
	foreach ( preg_split( '/[\r\n]+/', (string) abspeed_opt( 'exclude_urls' ) ) as $p ) {
		$p = trim( $p );
		if ( $p !== '' && stripos( $uri, $p ) !== false ) { return true; }
	}
	return false;
}

/** Darf hier lazy geladen werden (Plugin an, keine ausgeschlossene Seite, a3 nicht aktiv)? */
function abspeed_lazy_here() {
	return abspeed_active() && ! abspeed_url_excluded() && ! abspeed_a3_active();
}

/* ---------- Widgets und Avatare ---------- */
add_filter( 'widget_block_content', 'abspeed_content', 99 );
add_filter( 'widget_custom_html_content', 'abspeed_content', 99 );
add_filter( 'get_avatar', 'abspeed_avatar', 99 );
function abspeed_avatar( $html ) {
	if ( ! abspeed_opt( 'avatars' ) || ! is_string( $html ) || ! abspeed_lazy_here() ) { return $html; }
	return preg_replace_callback( '#<img\b[^>]*>#i', function ( $m ) {
		$t = $m[0];
		if ( abspeed_excluded( $t ) || abspeed_foreign_lazy( $t ) || stripos( $t, ' loading=' ) !== false ) { return $t; }
		return abspeed_sizes_auto( preg_replace( '/<img\b/i', '<img loading="lazy" decoding="async"', $t, 1 ), true );
	}, $html );
}

/** Hat schon ein anderes Lazy-Load (a3, WP Rocket, lazysizes …) Hand angelegt? */
function abspeed_foreign_lazy( $tag ) {
	return (bool) ( preg_match( '/\s(data-src|data-lazy-src|data-lazy|data-bg|data-abs-src)=/i', $tag ) || preg_match( '/class=["\'][^"\']*\b(lazyload|lazyloaded|a3-lazy|lazy-hidden|abspeed-bg)\b/i', $tag ) );
}

/* ---------- Hintergrundbilder ---------- */
/** Öffnendes Tag mit style="…background…url(…)": Klasse abspeed-bg ergänzen; das Bild lädt erst kurz vor dem Sichtbarwerden. */
function abspeed_bg_tag( $tag ) {
	if ( ! preg_match( '/\sstyle\s*=\s*(["\'])(.*?)\1/is', $tag, $s ) ) { return $tag; }
	if ( ! preg_match( '/background(-image)?\s*:[^;]*url\(/i', $s[2] ) ) { return $tag; }
	if ( abspeed_excluded( $tag ) || abspeed_foreign_lazy( $tag ) ) { return $tag; }
	$GLOBALS['abspeed_bg_count'] = isset( $GLOBALS['abspeed_bg_count'] ) ? $GLOBALS['abspeed_bg_count'] + 1 : 1;
	// Erstes Hintergrundbild vor jedem anderen Bild: wahrscheinlich ein großes Titelbild ganz oben -> sofort laden
	if ( $GLOBALS['abspeed_bg_count'] === 1 && empty( $GLOBALS['abspeed_img_count'] ) && abspeed_opt( 'skip_first' ) ) { return $tag; }
	$GLOBALS['abspeed_bg'] = true;
	if ( preg_match( '/\sclass\s*=\s*(["\'])/i', $tag, $c ) ) {
		return preg_replace( '/(\sclass\s*=\s*' . $c[1] . ')/i', '$1abspeed-bg ', $tag, 1 );
	}
	return preg_replace( '/^<([a-z][a-z0-9-]*)/i', '<$1 class="abspeed-bg"', $tag, 1 );
}
function abspeed_bg_html( $html ) {
	if ( stripos( $html, 'url(' ) === false ) { return $html; }
	$r = preg_replace_callback( '#<(?!img\b|iframe\b|video\b|script\b|style\b|source\b)[a-z][a-z0-9-]*\s[^>]*\bstyle\s*=[^>]*>#i', function ( $m ) { return abspeed_bg_tag( $m[0] ); }, $html );
	return is_string( $r ) ? $r : $html;
}
add_filter( 'the_content', 'abspeed_bg_content', 100 );
add_filter( 'widget_text_content', 'abspeed_bg_content', 100 );
add_filter( 'widget_block_content', 'abspeed_bg_content', 100 );
function abspeed_bg_content( $html ) {
	if ( ! abspeed_opt( 'bg' ) || ! is_string( $html ) || $html === '' || ! abspeed_lazy_here() ) { return $html; }
	return abspeed_protected( $html, 'abspeed_bg_html' );
}
/* Im Kopf: bei aktivem JavaScript Hintergründe mit Klasse abspeed-bg vorerst ausblenden (ohne JavaScript: normal sichtbar). */
add_action( 'wp_head', 'abspeed_bg_head', 2 );
function abspeed_bg_head() {
	if ( ! abspeed_opt( 'bg' ) || ! abspeed_lazy_here() ) { return; }
	echo '<script data-cfasync="false" data-no-optimize="1" data-no-defer="1">document.documentElement.className+=" abs-js";addEventListener("load",function(){if(!window.abspeedBg)document.documentElement.className=document.documentElement.className.replace(" abs-js","")});</script><style>.abs-js .abspeed-bg{background-image:none!important}</style>' . "\n";
}
add_action( 'wp_footer', 'abspeed_bg_footer', 98 );
function abspeed_bg_footer() {
	if ( ! abspeed_opt( 'bg' ) || ! abspeed_lazy_here() ) { return; }
	// Immer ausgeben, wenn die Funktion an ist: der Ganze-Seite-Durchgang findet weitere Hintergründe erst nach dem Fuß.
	echo '<script data-cfasync="false" data-no-optimize="1" data-no-defer="1">(function(){window.abspeedBg=1;function go(e){e.classList.remove("abspeed-bg")}function run(){var l=document.querySelectorAll(".abspeed-bg");if(!l.length)return;if(!("IntersectionObserver" in window)){for(var i=0;i<l.length;i++)go(l[i]);return}var o=new IntersectionObserver(function(x){for(var i=0;i<x.length;i++){if(x[i].isIntersecting){o.unobserve(x[i].target);go(x[i].target)}}},{rootMargin:"300px 0px"});for(var j=0;j<l.length;j++)o.observe(l[j])}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",run)}else{run()}})();</script>';
}

/* ---------- Ganze Seite: alles, was nicht durch die Inhaltsfilter lief ---------- */
add_action( 'template_redirect', 'abspeed_page_start', 9999 );
function abspeed_page_start() {
	$lazy    = abspeed_opt( 'page' ) && abspeed_lazy_here();
	$preload = ( abspeed_opt( 'preload' ) || ( function_exists( 'abspeed_img_active' ) && abspeed_img_active() ) ) && abspeed_active() && ! abspeed_url_excluded();
	if ( ! $lazy && ! $preload ) { return; }
	if ( ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) || ( function_exists( 'amp_is_request' ) && amp_is_request() ) ) { return; }
	ob_start( 'abspeed_page_pass' );
}

/** Wo fängt der Hauptinhalt an? Alles davor (Kopfbereich, Logo) bleibt ungebremst. */
function abspeed_main_pos( $html ) {
	$p = stripos( $html, '<main' );
	if ( $p !== false ) { return $p; }
	if ( preg_match( '/\sid=["\'](content|primary|main)["\']/i', $html, $m, PREG_OFFSET_CAPTURE ) ) { return $m[0][1]; }
	return false;
}

function abspeed_page_pass( $html ) {
	if ( ! is_string( $html ) || strlen( $html ) < 200 || stripos( $html, '<html' ) === false ) { return $html; }
	if ( function_exists( 'headers_list' ) ) {
		foreach ( headers_list() as $h ) { if ( stripos( $h, 'content-type:' ) === 0 && stripos( $h, 'text/html' ) === false ) { return $html; } }
	}
	if ( ! ( abspeed_opt( 'page' ) && abspeed_lazy_here() ) ) { return abspeed_final_pass( $html ); } // nur WebP/Vorladen
	$GLOBALS['abspeed_pp_main']  = abspeed_main_pos( $html );
	$GLOBALS['abspeed_pp_first'] = false;
	$bg = abspeed_opt( 'bg' ) ? '|<(?!img\b|iframe\b|video\b|source\b)[a-z][a-z0-9-]*\s[^>]*\bstyle\s*=[^>]*url\([^>]*>' : '';
	$re = '#<(script|style|noscript|textarea|template)\b[^>]*>.*?</\1\s*>|<img\b[^>]*>|<iframe\b[^>]*>|<video\b[^>]*>' . $bg . '#is';
	$out = preg_replace_callback( $re, 'abspeed_page_cb', $html, -1, $n, PREG_OFFSET_CAPTURE );
	return abspeed_final_pass( is_string( $out ) ? $out : $html ); // Regex-Fehler: Seite unverändert ausliefern
}

/** Zum Schluss: WebP-Adressen einsetzen (nur außerhalb von <script>/<style>), dann Hauptbild vorladen (mit den WebP-Adressen) */
function abspeed_final_pass( $html ) {
	$html = abspeed_yt_sharpen( $html );
	if ( function_exists( 'abspeed_img_html' ) && abspeed_img_active() ) {
		$html = abspeed_protected( $html, 'abspeed_img_html' );
		if ( function_exists( 'abspeed_img_extra' ) ) { $html = abspeed_img_extra( $html ); } // 0.12: <template> und Hintergrundbilder im style-Attribut
	}
	return abspeed_preload_pass( $html );
}

/** Video-Vorschaubilder aus eigenen Snippets („uploads/yt-thumbs/ID.jpg“, nur 480 px): scharfe Fassung als srcset ergänzen. */
function abspeed_yt_sharpen( $html ) {
	if ( ! is_string( $html ) || stripos( $html, '/yt-thumbs/' ) === false || ! function_exists( 'abspeed_yt_local_hd' ) || ! abspeed_active() ) { return $html; }
	$r = preg_replace_callback( '#<img\b[^>]*\ssrc="([^"]*/yt-thumbs/([A-Za-z0-9_-]{11})\.jpg)"[^>]*>#i', function ( $m ) {
		if ( stripos( $m[0], ' srcset=' ) !== false ) { return $m[0]; }
		$hd = abspeed_yt_local_hd( $m[2] );
		if ( ! $hd ) { return $m[0]; }
		return preg_replace( '/\ssrc="/i', ' srcset="' . esc_url( $m[1] ) . ' 480w, ' . esc_url( $hd[0] ) . ' ' . (int) $hd[1] . 'w" sizes="(max-width:800px) 100vw, 800px" src="', $m[0], 1 );
	}, $html );
	return is_string( $r ) ? $r : $html;
}

/**
 * Hauptbild vorladen: das erste Bild mit fetchpriority="high" im Seitenkörper bekommt einen <link rel="preload"> im Kopf –
 * mit genau seinen src/srcset/sizes. So lädt der Browser es so früh wie möglich und nie doppelt (gleiche Datei).
 */
function abspeed_preload_pass( $html ) {
	if ( ! abspeed_opt( 'preload' ) || ! is_string( $html ) ) { return $html; }
	$hp = stripos( $html, '</head>' );
	if ( $hp === false || stripos( $html, 'rel="preload" as="image"' ) !== false || stripos( $html, "rel='preload' as='image'" ) !== false ) { return $html; } // schon vorhanden (Theme/anderes Plugin)
	$body = substr( $html, $hp );
	$body = preg_replace( '#<(script|style|noscript|template|textarea)\b[^>]*>.*?</\1\s*>#is', '', $body );
	if ( ! is_string( $body ) || ! preg_match( '#<img\b[^>]*\sfetchpriority=["\']high["\'][^>]*>#i', $body, $m ) ) { return $html; }
	$t = $m[0];
	if ( preg_match( '/\sloading=["\']?lazy/i', $t ) || ! preg_match( '/\ssrc=(["\'])(.*?)\1/is', $t, $src ) || stripos( $src[2], 'data:' ) === 0 ) { return $html; }
	$link = '<link rel="preload" as="image" href="' . esc_attr( html_entity_decode( $src[2] ) ) . '"';
	/* Steckt das Bild in einem von uns gebauten <picture>? Dann die erste Quelle (AVIF/WebP) vorladen – mit Typ, damit Browser ohne das Format nichts doppelt laden */
	if ( preg_match( '#<picture class="abspeed-pic">((?:<source\b[^>]*>)+)\s*' . preg_quote( $t, '#' ) . '#', $body, $pm ) && preg_match( '#<source\b[^>]*\stype="([^"]+)"[^>]*\ssrcset="([^"]*)"([^>]*)>#i', $pm[1], $ps ) ) {
		$first = trim( preg_split( '/[\s,]+/', html_entity_decode( $ps[2] ) )[0] );
		$link = '<link rel="preload" as="image" type="' . esc_attr( $ps[1] ) . '" href="' . esc_attr( $first ) . '" imagesrcset="' . esc_attr( html_entity_decode( $ps[2] ) ) . '"';
		if ( preg_match( '/\ssizes="([^"]*)"/i', $ps[3], $pz ) && trim( $pz[1] ) !== '' ) { $link .= ' imagesizes="' . esc_attr( html_entity_decode( $pz[1] ) ) . '"'; }
	} elseif ( preg_match( '/\ssrcset=(["\'])(.*?)\1/is', $t, $ss ) && trim( $ss[2] ) !== '' ) {
		$link .= ' imagesrcset="' . esc_attr( html_entity_decode( $ss[2] ) ) . '"';
		if ( preg_match( '/\ssizes=(["\'])(.*?)\1/is', $t, $sz ) && stripos( trim( $sz[2] ), 'auto' ) !== 0 ) { $link .= ' imagesizes="' . esc_attr( html_entity_decode( $sz[2] ) ) . '"'; }
	}
	$link .= ' fetchpriority="high">' . "\n";
	/* möglichst weit oben: direkt nach <meta charset> bzw. <head> */
	$hs = stripos( $html, '<head' );
	if ( $hs === false || $hs > $hp ) { return $html; }
	$ins = strpos( $html, '>', $hs );
	if ( preg_match( '#<meta\s+charset=[^>]*>#i', substr( $html, $hs, $hp - $hs ), $mc, PREG_OFFSET_CAPTURE ) ) { $ins = $hs + $mc[0][1] + strlen( $mc[0][0] ) - 1; }
	if ( $ins === false ) { return $html; }
	return substr( $html, 0, $ins + 1 ) . "\n" . $link . substr( $html, $ins + 1 );
}

function abspeed_page_cb( $m ) {
	$t   = $m[0][0];
	$pos = $m[0][1];
	if ( isset( $m[1] ) && $m[1][1] !== -1 && $m[1][0] !== '' ) { return $t; } // Skripte, Styles, noscript … nie anfassen
	$main = $GLOBALS['abspeed_pp_main'];
	if ( $main !== false && $pos < $main ) { return $t; } // Kopfbereich (Logo, Menü)
	$name = strtolower( substr( $t, 1, 6 ) );
	if ( strpos( $name, 'img' ) === 0 ) {
		if ( abspeed_excluded( $t ) || abspeed_foreign_lazy( $t ) || preg_match( '/\s(loading|fetchpriority)=/i', $t ) ) { return $t; }
		if ( $main === false && ! $GLOBALS['abspeed_pp_first'] ) { $GLOBALS['abspeed_pp_first'] = true; return $t; } // ohne erkennbaren Hauptteil: erstes Bild sofort
		return abspeed_sizes_auto( preg_replace( '/<img\b/i', '<img loading="lazy"' . ( stripos( $t, ' decoding=' ) === false ? ' decoding="async"' : '' ), $t, 1 ), true );
	}
	if ( strpos( $name, 'iframe' ) === 0 ) {
		if ( ! abspeed_opt( 'iframes' ) || abspeed_excluded( $t ) || abspeed_foreign_lazy( $t ) || stripos( $t, ' loading=' ) !== false ) { return $t; }
		return preg_replace( '/<iframe\b/i', '<iframe loading="lazy"', $t, 1 );
	}
	if ( strpos( $name, 'video' ) === 0 ) {
		return abspeed_opt( 'video' ) ? abspeed_video( array( $t ) ) : $t;
	}
	return abspeed_bg_tag( $t );
}

/* ---------- Hinweis: a3 Lazy Load kann weg ---------- */
add_action( 'admin_notices', 'abspeed_a3_notice' );
function abspeed_a3_notice() {
	if ( ! abspeed_a3_active() || ! current_user_can( 'activate_plugins' ) ) { return; }
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && ! in_array( $screen->id, array( 'dashboard', 'plugins', 'toplevel_page_abspeed' ), true ) ) { return; }
	echo '<div class="notice notice-info"><p><strong>a3 Lazy Load kann jetzt deaktiviert werden.</strong> 1AB Speed &amp; Care übernimmt danach automatisch das verzögerte Laden von Bildern, Iframes, Videos, Gravataren und (wenn eingeschaltet) Hintergrundbildern – mit Ausnahmen und ohne das erste Bild zu bremsen. Solange a3 aktiv ist, hält sich 1AB Speed &amp; Care bei Bildern und Iframes zurück, damit nichts doppelt verzögert wird. <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">Zu den Plugins</a></p></div>';
}

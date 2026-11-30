<?php
/**
 * Plugin Name: 1AB Speed
 * Description: Schlankes Lazy Load für Bilder, Hintergrundbilder, Videos und Iframes (YouTube-Klickvorschau ohne Datenabfrage vor dem Klick, ersetzt a3 Lazy Load), Inline-CSS auslagern, plus Auswertungsseite mit Tempo-Hinweisen.
 * Version: 0.7.0
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Author: 1AB
 * License: GPL-2.0-or-later
 * Text Domain: 1ab-speed
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABSPEED_VER', '0.7.0' );
define( 'ABSPEED_REPO', 'https://github.com/Aleeeb/schlanke-amazon-box-/' );
define( 'ABSPEED_JSON', 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/update-1ab-speed.json' );

/* Notaus: in wp-config.php  define('ABSPEED_OFF', true);  */
function abspeed_defaults() {
	return array(
		'images'      => 1, // loading=lazy, decoding=async für Bilder
		'skip_first'  => 1, // erstes Bild (LCP) nie verzögern, fetchpriority=high
		'iframes'     => 1, // loading=lazy für Iframes
		'youtube'     => 1, // YouTube/Vimeo als Klickvorschau
		'yt_thumb'    => 0, // Vorschaubild von YouTube laden (Datenschutz: nein)
		'video'       => 1, // <video> preload=none
		'dims'        => 1, // fehlende Breite/Höhe an Bildern aus der Mediathek ergänzen (damit natives Lazy Load greift, kein Layout-Sprung)
		'emojis'      => 1, // WordPress-Emoji-Script/-Styles entfernen (spart 1 Script + CSS pro Seite)
		'exclude'     => 'no-lazy skip-lazy',
		'skip_n'      => 1, // so viele erste Bilder (inkl. Hintergrundbilder/Autoplay-Videos) im Beitrag sofort laden
		'bgimages'    => 1, // Hintergrundbilder aus style="background-image:url(…)" erst laden, wenn sie fast sichtbar sind
		'video_lazy'  => 1, // Autoplay-Videos (z. B. stumme Hintergrundvideos) erst laden, wenn sie fast sichtbar sind
		'exclude_src' => '', // Bilder/Iframes, deren Adresse einen dieser Teile enthält, nie verzögern
		'exclude_pages' => '', // auf Seiten, deren Adresse einen dieser Teile enthält, nichts verzögern
		'css_extern'  => 0, // großes Inline-CSS im Kopf als gecachte Datei laden
		'css_ids'     => 'wp-custom-css generate-style-inline-css neve-style-inline-css global-styles-inline-css',
		'css_auto'    => 0, // zusätzlich andere große <style>-Blöcke im Kopf (ab 4 KB) auslagern
		'jq_migrate'  => 0, // jquery-migrate nur laden, wenn ein Skript es ausdrücklich verlangt
	);
}
function abspeed_opt( $k ) {
	$o = get_option( 'abspeed_options', array() );
	$d = abspeed_defaults();
	if ( ! is_array( $o ) ) { $o = array(); }
	return array_key_exists( $k, $o ) ? $o[ $k ] : $d[ $k ];
}
function abspeed_active() {
	if ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) { return false; }
	if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() ) { return false; }
	if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) { return false; }
	return true;
}
/** a3 Lazy Load aktiv? (Konstanten/Klassen, falls schon geladen, sonst Liste der aktiven Plugins) */
function abspeed_a3_active() {
	if ( defined( 'A3_LAZY_VERSION' ) || defined( 'A3_LAZY_LOAD_VERSION' ) || defined( 'A3_LAZY_LOAD_FILE_PATH' ) || class_exists( 'A3_Lazy_Load', false ) || class_exists( 'A3_Lazy_Load_Global_Settings', false ) ) { return true; }
	foreach ( (array) get_option( 'active_plugins', array() ) as $p ) { if ( strpos( (string) $p, 'a3-lazy-load/' ) === 0 ) { return true; } }
	if ( function_exists( 'is_multisite' ) && is_multisite() ) { foreach ( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) as $p ) { if ( strpos( (string) $p, 'a3-lazy-load/' ) === 0 ) { return true; } } }
	return false;
}

/** Text mit Leerzeichen/Kommas/Zeilen → Liste */
function abspeed_list( $s ) {
	return array_values( array_filter( array_map( 'trim', (array) preg_split( '/[\s,]+/', (string) $s ) ), 'strlen' ) );
}
/** So viele erste Bilder/Hintergründe/Autoplay-Videos im Beitrag sofort laden (0 = keins) */
function abspeed_skip_n() {
	if ( ! abspeed_opt( 'skip_first' ) ) { return 0; }
	return max( 1, min( 20, (int) abspeed_opt( 'skip_n' ) ) );
}
/** Diese Seite steht in der Ausnahmeliste (Adressteile)? */
function abspeed_page_excluded() {
	$l = abspeed_list( abspeed_opt( 'exclude_pages' ) );
	if ( ! $l ) { return false; }
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( (string) $_SERVER['REQUEST_URI'] ) : '';
	foreach ( $l as $x ) { if ( $uri !== '' && stripos( $uri, $x ) !== false ) { return true; } }
	return false;
}

/* ---------- Filter für Inhalte ---------- */
add_filter( 'the_content', 'abspeed_content', 99 );
add_filter( 'post_thumbnail_html', 'abspeed_content', 99 );
/* Seitenleiste, Block-Widgets, Profilbilder: verzögern, aber nie als „erstes Bild“ zählen (sind nie das Hauptbild) */
add_filter( 'widget_text_content', 'abspeed_content_extra', 99 );
add_filter( 'widget_block_content', 'abspeed_content_extra', 99 );
add_filter( 'get_avatar', 'abspeed_content_extra', 99 );

$GLOBALS['abspeed_img_count'] = 0;
$GLOBALS['abspeed_facade']    = false;
$GLOBALS['abspeed_nocount']   = false;

function abspeed_content_extra( $html ) {
	$GLOBALS['abspeed_nocount'] = true;
	$r = abspeed_content( $html );
	$GLOBALS['abspeed_nocount'] = false;
	return $r;
}

/** Position des nächsten Bildes im Beitrag (1, 2, …) oder 0, wenn nicht gezählt wird */
function abspeed_next_pos() {
	if ( ! empty( $GLOBALS['abspeed_nocount'] ) ) { return 0; }
	return ++$GLOBALS['abspeed_img_count'];
}

/** Ausnahmen: Klassen, data-no-lazy/data-skip-lazy, Adressteile von Bildern/Iframes/Hintergründen */
function abspeed_excluded( $tag ) {
	foreach ( abspeed_list( abspeed_opt( 'exclude' ) ) as $c ) {
		if ( preg_match( '/\sclass=["\'][^"\']*(?<![\w-])' . preg_quote( $c, '/' ) . '(?![\w-])/i', $tag ) ) { return true; }
	}
	if ( preg_match( '/\sdata-(?:no|skip)-lazy\b/i', $tag ) ) { return true; }
	$src = abspeed_list( abspeed_opt( 'exclude_src' ) );
	if ( $src && preg_match_all( '/\s(?:src|srcset|poster|data-src)=(["\'])(.*?)\1|url\(\s*["\']?([^"\')]+)/is', $tag, $mm, PREG_SET_ORDER ) ) {
		foreach ( $mm as $x ) {
			$u = isset( $x[3] ) && $x[3] !== '' ? $x[3] : $x[2];
			foreach ( $src as $s ) { if ( stripos( $u, $s ) !== false ) { return true; } }
		}
	}
	return false;
}
/** Ein anderes Lazy-Load-Plugin (a3 & Co.) hat das Element schon bearbeitet */
function abspeed_foreign_lazy( $tag ) {
	return (bool) ( preg_match( '/\s(data-src|data-lazy-src|data-lazy|data-srcset|data-bg|data-lazy-bg)=/i', $tag ) || preg_match( '/class=["\'][^"\']*\b(lazyload|lazyloaded|a3-lazy|lazy-hidden|lazy-loaded)\b/i', $tag ) );
}

function abspeed_content( $html ) {
	if ( ! abspeed_active() || ! is_string( $html ) || $html === '' ) { return $html; }
	if ( abspeed_page_excluded() ) { return $html; }
	if ( ( abspeed_opt( 'youtube' ) || abspeed_opt( 'iframes' ) ) && stripos( $html, '<iframe' ) !== false ) {
		$r = preg_replace_callback( '#<iframe\b[^>]*>.*?</iframe>#is', 'abspeed_iframe', $html );
		if ( is_string( $r ) ) { $html = $r; }
	}
	/* Bilder, Videos und Hintergrundbilder in einem Durchgang, damit „die ersten N“ in der echten Reihenfolge gezählt werden */
	$parts = array();
	if ( abspeed_opt( 'video' ) && stripos( $html, '<video' ) !== false ) { $parts[] = '<video\b[^>]*>(?:.*?</video>)?'; }
	if ( abspeed_opt( 'images' ) && stripos( $html, '<img' ) !== false ) { $parts[] = '<img\b[^>]*>'; }
	if ( abspeed_opt( 'bgimages' ) && ! abspeed_a3_active() && stripos( $html, 'url(' ) !== false ) { $parts[] = '<[a-z][a-z0-9-]*\s[^>]*?\bstyle=[^>]*url\([^>]*>'; }
	if ( ! $parts ) { return $html; }
	/* Inhalt von <script>-Blöcken nie anfassen (HTML in JavaScript-Texten würde sonst kaputtgehen) */
	$keep = array();
	if ( stripos( $html, '<script' ) !== false ) {
		$m = preg_replace_callback( '#<script\b[^>]*>.*?</script>#is', function ( $x ) use ( &$keep ) { $keep[] = $x[0]; return "\x01ABSPEED" . ( count( $keep ) - 1 ) . "\x01"; }, $html );
		if ( ! is_string( $m ) ) { return $html; }
		$html = $m;
	}
	$r = preg_replace_callback( '#' . implode( '|', $parts ) . '#is', 'abspeed_tag', $html );
	if ( ! is_string( $r ) ) { $r = $html; }
	if ( $keep ) { $r = preg_replace_callback( '/\x01ABSPEED(\d+)\x01/', function ( $x ) use ( $keep ) { return $keep[ (int) $x[1] ]; }, $r ); }
	return $r;
}

function abspeed_tag( $m ) {
	$t = $m[0];
	if ( preg_match( '/^<video\b/i', $t ) ) { return abspeed_video_el( $t ); }
	if ( preg_match( '/^<img\b/i', $t ) ) { return abspeed_opt( 'images' ) ? abspeed_img( array( $t ) ) : $t; }
	return abspeed_bg( $t );
}

function abspeed_img( $m ) {
	$tag = $m[0];
	if ( abspeed_excluded( $tag ) ) { return $tag; }
	// a3 Lazy Load / andere Plugins am Werk: nicht anfassen
	if ( abspeed_foreign_lazy( $tag ) ) { return $tag; }
	if ( abspeed_opt( 'dims' ) ) { $tag = abspeed_add_dims( $tag ); }
	$pos = abspeed_next_pos();
	if ( $pos && $pos <= abspeed_skip_n() ) {
		// Hauptbild(er): sofort laden, das allererste mit hoher Priorität
		$tag = preg_replace( '/\sloading=["\']?lazy["\']?/i', '', $tag );
		if ( $pos === 1 && stripos( $tag, 'fetchpriority' ) === false ) { $tag = preg_replace( '/<img\b/i', '<img fetchpriority="high"', $tag, 1 ); }
		if ( abspeed_a3_active() ) { $tag = abspeed_add_class( $tag, 'a3-notlazy' ); } // a3 soll das Hauptbild auch nicht verzögern
		return $tag;
	}
	if ( abspeed_a3_active() ) { return $tag; } // kein doppeltes Lazy Load: a3 macht die übrigen Bilder
	if ( stripos( $tag, ' loading=' ) === false ) { $tag = preg_replace( '/<img\b/i', '<img loading="lazy"', $tag, 1 ); }
	if ( stripos( $tag, ' decoding=' ) === false ) { $tag = preg_replace( '/<img\b/i', '<img decoding="async"', $tag, 1 ); }
	return $tag;
}

/** Klasse an ein Start-Tag hängen */
function abspeed_add_class( $tag, $cls ) {
	if ( preg_match( '/\sclass=(["\'])/i', $tag ) ) { return preg_replace( '/(\sclass=(["\']))/i', '${1}' . $cls . ' ', $tag, 1 ); }
	return preg_replace( '/^<([a-z][a-z0-9-]*)/i', '<${1} class="' . $cls . '"', $tag, 1 );
}

/** Hintergrundbild aus style="background(-image): url(…)": Klasse abspeed-bg; ein kleiner Stil blendet das Bild aus, bis es fast sichtbar ist.
    Ohne JavaScript greift der Stil nicht (er hängt an html.abspeed-js) → Bild lädt normal. Das Markup bleibt sonst unverändert. */
function abspeed_bg( $tag ) {
	if ( preg_match( '/^<(img|video|iframe|source|link|meta|script|style|svg|input)\b/i', $tag ) ) { return $tag; }
	if ( ! preg_match( '/\sstyle=(["\'])(.*?)\1/is', $tag, $s ) ) { return $tag; }
	if ( ! preg_match( '/background(?:-image)?\s*:[^;]*url\(/i', $s[2] ) ) { return $tag; }
	if ( abspeed_excluded( $tag ) || abspeed_foreign_lazy( $tag ) ) { return $tag; }
	if ( preg_match( '/\sclass=(["\'])[^"\']*\babspeed-bg\b/i', $tag ) ) { return $tag; }
	/* Vorschaubild der YouTube-Klickvorschau: verzögern, aber nicht als Hauptbild zählen */
	if ( preg_match( '/\sclass=(["\'])[^"\']*\babspeed-fc\b/i', $tag ) ) { $GLOBALS['abspeed_bg'] = true; return abspeed_add_class( $tag, 'abspeed-bg' ); }
	$pos = abspeed_next_pos();
	if ( $pos && $pos <= abspeed_skip_n() ) { return $tag; }
	$GLOBALS['abspeed_bg'] = true;
	return abspeed_add_class( $tag, 'abspeed-bg' );
}


/** Breite/Höhe aus der Datei lesen (nur Bilder aus dem Uploads-Ordner), 30 Tage zwischengespeichert. */
function abspeed_dims( $src ) {
	static $up = null;
	if ( null === $up ) { $up = wp_upload_dir( null, false ); }
	if ( empty( $up['baseurl'] ) || empty( $up['basedir'] ) ) { return false; }
	$src = html_entity_decode( $src );
	$src = preg_replace( '/^https?:/i', '', strtok( $src, '?#' ) );
	$base = preg_replace( '/^https?:/i', '', $up['baseurl'] );
	if ( strpos( $src, $base . '/' ) !== 0 ) { return false; }
	$rel = rawurldecode( substr( $src, strlen( $base ) ) );
	if ( strpos( $rel, '..' ) !== false || ! preg_match( '/\.(jpe?g|png|gif|webp)$/i', $rel ) ) { return false; }
	$key = 'abspeed_d_' . md5( $rel );
	$c   = get_transient( $key );
	if ( is_array( $c ) ) { return $c; }
	if ( 'none' === $c ) { return false; }
	$file = $up['basedir'] . $rel;
	$size = is_readable( $file ) ? @getimagesize( $file ) : false;
	if ( $size && $size[0] > 0 && $size[1] > 0 ) {
		$d = array( (int) $size[0], (int) $size[1] );
		set_transient( $key, $d, 30 * DAY_IN_SECONDS );
		return $d;
	}
	set_transient( $key, 'none', DAY_IN_SECONDS );
	return false;
}

function abspeed_add_dims( $tag ) {
	$hasw = preg_match( '/\swidth=["\']?(\d+)/i', $tag, $wm );
	$hash = preg_match( '/\sheight=["\']?(\d+)/i', $tag, $hm );
	if ( $hasw && $hash ) { return $tag; }
	if ( ! preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $tag, $sm ) ) { return $tag; }
	$d = abspeed_dims( $sm[1] );
	if ( ! $d ) { return $tag; }
	if ( $hasw && ! $hash ) {
		$h = (int) round( (int) $wm[1] * $d[1] / $d[0] );
		return $h > 0 ? preg_replace( '/<img\b/i', '<img height="' . $h . '"', $tag, 1 ) : $tag;
	}
	if ( $hash && ! $hasw ) {
		$w = (int) round( (int) $hm[1] * $d[0] / $d[1] );
		return $w > 0 ? preg_replace( '/<img\b/i', '<img width="' . $w . '"', $tag, 1 ) : $tag;
	}
	return preg_replace( '/<img\b/i', '<img width="' . $d[0] . '" height="' . $d[1] . '"', $tag, 1 );
}

/** Ganzes <video>-Element: ohne Autoplay → preload=none (wie bisher); mit Autoplay → Quelle erst laden, wenn fast sichtbar */
function abspeed_video_el( $el ) {
	if ( ! preg_match( '/^<video\b[^>]*>/i', $el, $o ) ) { return $el; }
	$open = $o[0];
	if ( abspeed_excluded( $open ) ) { return $el; }
	if ( ! preg_match( '/\sautoplay\b/i', $open ) ) { return abspeed_video( array( $open ) ) . substr( $el, strlen( $open ) ); }
	if ( ! abspeed_opt( 'video_lazy' ) || abspeed_a3_active() || abspeed_foreign_lazy( $open ) ) { return $el; }
	$pos = abspeed_next_pos();
	if ( $pos && $pos <= abspeed_skip_n() ) { return $el; }
	$new = preg_replace_callback( '#<(?:video|source)\b[^>]*>#i', function ( $t ) { return preg_replace( '/\ssrc=(["\'])/i', ' data-abs-src=$1', $t[0], 1 ); }, $el );
	if ( ! is_string( $new ) || $new === $el ) { return $el; } // keine Quelle gefunden
	$new = preg_replace( '/^<video\b/i', '<video data-abs-video="1"', $new, 1 );
	if ( ! preg_match( '/\spreload=/i', $open ) ) { $new = preg_replace( '/^<video\b/i', '<video preload="none"', $new, 1 ); }
	$GLOBALS['abspeed_lz'] = true;
	return $new;
}

function abspeed_video( $m ) {
	$tag = $m[0];
	if ( abspeed_excluded( $tag ) || preg_match( '/\bautoplay\b/i', $tag ) ) { return $tag; }
	if ( preg_match( '/\spreload=/i', $tag ) ) { return preg_replace( '/\spreload=["\']?\w+["\']?/i', ' preload="none"', $tag ); }
	return preg_replace( '/<video\b/i', '<video preload="none"', $tag, 1 );
}

function abspeed_iframe( $m ) {
	$tag = $m[0];
	if ( abspeed_excluded( $tag ) || abspeed_foreign_lazy( $tag ) ) { return $tag; }
	if ( ! preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $tag, $s ) ) { return $tag; }
	$src = html_entity_decode( $s[1] );
	if ( strpos( $src, '//' ) === 0 ) { $src = 'https:' . $src; }
	$id = '';
	$provider = '';
	if ( abspeed_opt( 'youtube' ) ) {
		if ( preg_match( '#^https://(?:www\.)?(?:youtube\.com|youtube-nocookie\.com)/embed/([A-Za-z0-9_-]{6,15})#', $src, $y ) ) { $id = $y[1]; $provider = 'yt'; }
		elseif ( preg_match( '#^https://player\.vimeo\.com/video/(\d+)#', $src, $y ) ) { $id = $y[1]; $provider = 'vimeo'; }
	}
	if ( $provider === '' ) {
		// andere Iframes: nur lazy
		if ( ! abspeed_opt( 'iframes' ) ) { return $tag; }
		// Andere Iframes (z. B. xeno-canto, Karten, Wikimedia): erst laden, wenn sie fast sichtbar sind (Beobachter + Rückfall noscript).
		// Solange a3 Lazy Load aktiv ist, nur das eingebaute loading=lazy (sonst würden beide Plugins die Adresse austauschen).
		if ( ! abspeed_a3_active() && preg_match( '#^https?://#i', $src ) && stripos( $tag, 'srcdoc=' ) === false ) {
			$GLOBALS['abspeed_lz'] = true;
			$lazy = preg_replace( '/\ssrc=(["\'])[^"\']+\1/i', ' src="about:blank" data-abs-src="' . esc_attr( $src ) . '"', $tag, 1 );
			if ( stripos( $lazy, ' loading=' ) === false ) { $lazy = preg_replace( '/<iframe\b/i', '<iframe loading="lazy"', $lazy, 1 ); }
			return $lazy . '<noscript>' . $tag . '</noscript>';
		}
		if ( stripos( $tag, ' loading=' ) === false ) { return preg_replace( '/<iframe\b/i', '<iframe loading="lazy"', $tag, 1 ); }
		return $tag;
	}
	$w = 16; $h = 9;
	if ( preg_match( '/\swidth=["\']?(\d+)/i', $tag, $a ) && preg_match( '/\sheight=["\']?(\d+)/i', $tag, $b ) && $a[1] > 0 && $b[1] > 0 ) { $w = (int) $a[1]; $h = (int) $b[1]; }
	$title = 'Video abspielen';
	if ( preg_match( '/\stitle=["\']([^"\']*)["\']/i', $tag, $t ) && $t[1] !== '' ) { $title = $t[1]; }
	if ( $provider === 'yt' ) {
		$embed = 'https://www.youtube-nocookie.com/embed/' . $id . '?autoplay=1&rel=0';
		if ( preg_match( '/[?&](start|list)=([^&"\']+)/', $src, $q ) ) { $embed .= '&' . $q[1] . '=' . $q[2]; }
	} else {
		$embed = 'https://player.vimeo.com/video/' . $id . '?autoplay=1&dnt=1';
	}
	$bg = '';
	/* Ein einziges style-Attribut (vorher zwei: der Browser nahm nur das erste, das Vorschaubild erschien nie) */
	if ( $provider === 'yt' && abspeed_opt( 'yt_thumb' ) ) { $bg = ';background-image:url(https://i.ytimg.com/vi/' . esc_attr( $id ) . '/hqdefault.jpg)'; }
	$GLOBALS['abspeed_facade'] = true;
	return '<div class="abspeed-fc" data-embed="' . esc_attr( $embed ) . '" data-title="' . esc_attr( $title ) . '" style="aspect-ratio:' . $w . '/' . $h . $bg . '">'
		. '<button type="button" class="abspeed-play" aria-label="' . esc_attr( $title ) . ' (Video abspielen)"><svg viewBox="0 0 68 48" width="68" height="48" aria-hidden="true"><path d="M66.5 7.7a8 8 0 0 0-5.6-5.7C56 .7 34 .7 34 .7s-22 0-26.900 1.300A8 8 0 0 0 1.500 7.700C.2 12.600.2 24 .2 24s0 11.400 1.300 16.300a8 8 0 0 0 5.600 5.700C12 47.300 34 47.300 34 47.300s22 0 26.900-1.300a8 8 0 0 0 5.600-5.700C67.800 35.400 67.800 24 67.800 24s0-11.400-1.300-16.300z" fill="#212121" fill-opacity=".85"/><path d="M45 24 27 14v20z" fill="#fff"/></svg></button>'
		. '<noscript><a href="' . esc_url( $embed ) . '">' . esc_html( $title ) . '</a></noscript></div>';
}


/* Früh im Kopf (nur wenn Hintergrundbilder verzögert werden): Merker „JavaScript läuft“ + Stil, der markierte Hintergründe bis zum Sichtbarwerden ausblendet.
   Sicherheitsnetz: Ist nach dem vollständigen Laden der Seite das Fußskript nicht gelaufen (z. B. wp_footer fehlt im Theme), wird der Merker
   wieder entfernt und alle Hintergründe erscheinen. data-cfasync/data-no-optimize: Cloudflare Rocket Loader & Co. sollen das nicht verschieben. */
add_action( 'wp_head', 'abspeed_head', 2 );
function abspeed_head() {
	if ( ! abspeed_active() || ! abspeed_opt( 'bgimages' ) || abspeed_a3_active() || abspeed_page_excluded() ) { return; }
	echo '<script data-cfasync="false" data-no-optimize="1" data-no-defer="1">document.documentElement.classList.add("abspeed-js");addEventListener("load",function(){if(!window.abspeedLz)document.documentElement.classList.remove("abspeed-js")});</script>'
		. '<style>.abspeed-js .abspeed-bg:not(.abspeed-on){background-image:none!important}</style>' . "\n";
}

/* Facade-CSS + Klick-Skript nur wenn nötig (klein, inline) */
add_action( 'wp_footer', 'abspeed_footer', 99 );
function abspeed_footer() {
	if ( ! empty( $GLOBALS['abspeed_lz'] ) || ! empty( $GLOBALS['abspeed_bg'] ) ) {
		/* Ein Beobachter für Iframes, Autoplay-Videos und Hintergrundbilder (400 px Vorlauf) */
		echo '<script data-cfasync="false" data-no-optimize="1" data-no-defer="1">(function(){window.abspeedLz=1;var l=document.querySelectorAll("iframe[data-abs-src],video[data-abs-video],.abspeed-bg");function go(e){var t=e.tagName;if(t==="IFRAME"){var s=e.getAttribute("data-abs-src");if(s){e.removeAttribute("data-abs-src");e.src=s;}}else if(t==="VIDEO"){e.removeAttribute("data-abs-video");var q=[e].concat([].slice.call(e.querySelectorAll("source[data-abs-src]")));for(var i=0;i<q.length;i++){var u=q[i].getAttribute("data-abs-src");if(u){q[i].removeAttribute("data-abs-src");q[i].setAttribute("src",u);}}try{e.load();if(e.autoplay){var p=e.play();if(p&&p.catch)p.catch(function(){});}}catch(x){}}else{e.classList.add("abspeed-on");}}if(!("IntersectionObserver" in window)){for(var i=0;i<l.length;i++)go(l[i]);return;}var o=new IntersectionObserver(function(en){for(var i=0;i<en.length;i++){if(en[i].isIntersecting){o.unobserve(en[i].target);go(en[i].target);}}},{rootMargin:"400px 0px"});for(var j=0;j<l.length;j++)o.observe(l[j]);})();</script>';
	}
	if ( empty( $GLOBALS['abspeed_facade'] ) ) { return; }
	echo '<style>.abspeed-fc{position:relative;width:100%;max-width:100%;background:#111 center/cover no-repeat;cursor:pointer;overflow:hidden;border-radius:6px}.abspeed-fc iframe{position:absolute;inset:0;width:100%;height:100%;border:0}.abspeed-play{position:absolute;inset:0;margin:auto;width:68px;height:48px;border:0;padding:0;background:none;cursor:pointer}.abspeed-fc:hover path:first-child{fill:#f00;fill-opacity:1}</style>';
	echo '<script>(function(){function go(b){var e=b.closest(".abspeed-fc");if(!e||e.querySelector("iframe"))return;var f=document.createElement("iframe");f.src=e.getAttribute("data-embed");f.title=e.getAttribute("data-title")||"Video";f.allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture;fullscreen";f.setAttribute("allowfullscreen","");e.appendChild(f);var p=e.querySelector(".abspeed-play");if(p)p.remove();}document.addEventListener("click",function(ev){var t=ev.target.closest&&ev.target.closest(".abspeed-fc");if(t)go(t);});})();</script>';
}

/* ---------- Admin ---------- */
add_action( 'admin_menu', function () {
	/* Ein Hauptmenü „1AB Speed“ (direkt unter „Affiliate Help“) mit Untermenüs Speed, Sicherung, Updates */
	add_menu_page( '1AB Speed', '1AB Speed', 'manage_options', 'abspeed', 'abspeed_page', 'dashicons-performance', '58.5' );
	add_submenu_page( 'abspeed', 'Speed', 'Speed', 'manage_options', 'abspeed', 'abspeed_page' );
	add_submenu_page( 'abspeed', 'Updates', 'Updates', 'manage_options', 'abspeed-updates', function () { $_GET['tab'] = 'updates'; abspeed_page(); } );
} );
add_action( 'admin_init', function () {
	register_setting( 'abspeed', 'abspeed_options', array( 'sanitize_callback' => 'abspeed_sanitize' ) );
} );
function abspeed_sanitize( $in ) {
	$out = array();
	if ( ! is_array( $in ) ) { $in = array(); }
	foreach ( array( 'images', 'skip_first', 'iframes', 'youtube', 'yt_thumb', 'video', 'dims', 'emojis', 'bgimages', 'video_lazy', 'css_extern', 'css_auto', 'jq_migrate' ) as $k ) { $out[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
	$out['exclude']       = isset( $in['exclude'] ) ? sanitize_text_field( $in['exclude'] ) : '';
	$out['skip_n']        = max( 1, min( 20, isset( $in['skip_n'] ) ? (int) $in['skip_n'] : 1 ) );
	$out['exclude_src']   = isset( $in['exclude_src'] ) ? sanitize_text_field( implode( ' ', abspeed_list( $in['exclude_src'] ) ) ) : '';
	$out['exclude_pages'] = isset( $in['exclude_pages'] ) ? sanitize_text_field( implode( ' ', abspeed_list( $in['exclude_pages'] ) ) ) : '';
	$ids = array();
	foreach ( abspeed_list( isset( $in['css_ids'] ) ? $in['css_ids'] : '' ) as $x ) { if ( preg_match( '/^[A-Za-z0-9_-]{1,80}$/', $x ) ) { $ids[] = $x; } }
	$out['css_ids'] = implode( ' ', array_unique( $ids ) );
	delete_transient( 'abspeed_report' );
	/* Beim (erneuten) Einschalten: Ordner und Erreichbarkeit der Datei prüfen. Klappt es nicht, bleibt das CSS inline. */
	if ( $out['css_extern'] && function_exists( 'abspeed_css_selftest' ) && empty( $GLOBALS['abspeed_selftest_done'] ) ) { $GLOBALS['abspeed_selftest_done'] = 1; abspeed_css_selftest(); }
	return $out;
}

function abspeed_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$tab = 'settings';
	if ( isset( $_GET['tab'] ) && in_array( $_GET['tab'], array( 'report', 'updates' ), true ) ) { $tab = $_GET['tab']; }
	if ( ! empty( $_GET['abspeed_update_now'] ) && check_admin_referer( 'abspeed_update_now' ) ) { abspeed_update_check( true ); }
	if ( ! empty( $_POST['abspeed_install_now'] ) && check_admin_referer( 'abspeed_install_now' ) ) {
		$r = abspeed_install_now();
		echo '<div class="notice notice-' . ( $r['ok'] ? 'success' : 'error' ) . '"><p>' . esc_html( $r['msg'] ) . '</p></div>';
	}
	if ( ! empty( $_POST['abspeed_upd_save'] ) && check_admin_referer( 'abspeed_upd_save' ) ) {
		update_option( 'abspeed_auto', empty( $_POST['abspeed_auto'] ) ? 0 : 1, false );
		$mo = isset( $_POST['abspeed_upd_mode'] ) ? sanitize_key( $_POST['abspeed_upd_mode'] ) : 'adaptive';
		update_option( 'abspeed_upd_mode', in_array( $mo, array( 'adaptive', 'hourly', 'daily', 'off' ), true ) ? $mo : 'adaptive', false );
		update_option( 'abspeed_upd_max_h', max( 1, min( 168, isset( $_POST['abspeed_upd_max_h'] ) ? (int) $_POST['abspeed_upd_max_h'] : 12 ) ), false );
		update_option( 'abspeed_upd', array( 'iv' => 600, 'seen' => ABSPEED_VER, 'fails' => 0 ), false );
		wp_clear_scheduled_hook( 'abspeed_update_cron' );
		if ( $mo !== 'off' ) { wp_schedule_single_event( time() + 60, 'abspeed_update_cron' ); }
	}
	echo '<div class="wrap"><h1>1AB Speed <small>v' . esc_html( ABSPEED_VER ) . '</small></h1><h2 class="nav-tab-wrapper">';
	echo '<a class="nav-tab ' . ( $tab === 'settings' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed' ) ) . '">Einstellungen</a>';
	echo '<a class="nav-tab ' . ( $tab === 'report' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=report' ) ) . '">Auswertung</a>';
	echo '<a class="nav-tab ' . ( $tab === 'updates' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=updates' ) ) . '">Updates</a></h2>';
	abspeed_update_box();
	if ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) { echo '<div class="notice notice-warning"><p>Notaus aktiv (ABSPEED_OFF in wp-config.php). Das Plugin verändert nichts.</p></div>'; }
	if ( $tab === 'report' ) { abspeed_report_page(); } elseif ( $tab === 'updates' ) { abspeed_updates_page(); } else { abspeed_settings_page(); }
	echo '</div>';
}

function abspeed_settings_page() {
	$box = function ( $k, $label ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="checkbox" name="abspeed_options[' . esc_attr( $k ) . ']" value="1" ' . checked( 1, (int) abspeed_opt( $k ), false ) . '></td></tr>';
	};
	$text = function ( $k, $label, $desc = '' ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="text" class="large-text" name="abspeed_options[' . esc_attr( $k ) . ']" value="' . esc_attr( abspeed_opt( $k ) ) . '">' . ( $desc !== '' ? '<p class="description">' . esc_html( $desc ) . '</p>' : '' ) . '</td></tr>';
	};
	if ( abspeed_a3_active() ) { abspeed_a3_notice_html(); }
	echo '<form method="post" action="options.php">';
	settings_fields( 'abspeed' );
	echo '<h2>Verzögertes Laden (Lazy Load)</h2><table class="form-table">';
	$box( 'images', 'Bilder: verzögert laden (loading=lazy), auch in Widgets und bei Profilbildern' );
	$box( 'skip_first', 'Die ersten Bilder im Beitrag sofort laden (schnellere Hauptbild-Anzeige, das erste mit hoher Priorität)' );
	echo '<tr><th>Wie viele erste Bilder sofort laden?</th><td><input type="number" min="1" max="20" style="width:70px" name="abspeed_options[skip_n]" value="' . (int) abspeed_opt( 'skip_n' ) . '"> <span class="description">Zählt Bilder, Hintergrundbilder und Autoplay-Videos in der Reihenfolge im Beitrag (Beitragsbild zuerst). Standard 1.</span></td></tr>';
	$box( 'bgimages', 'Hintergrundbilder (style="background-image:url(…)" im Beitrag) erst laden, wenn sie fast sichtbar sind' );
	$box( 'iframes', 'Andere Iframes (Karten, Audio, …) verzögert laden' );
	$box( 'youtube', 'YouTube/Vimeo erst nach Klick laden (youtube-nocookie, spart viel Ladezeit)' );
	$box( 'yt_thumb', 'YouTube-Vorschaubild laden (schöner, aber verbindet beim Seitenaufruf mit Google)' );
	$box( 'video', 'Eigene Videos: erst beim Abspielen laden (preload=none)' );
	$box( 'video_lazy', 'Autoplay-Videos (z. B. stumme Hintergrundvideos) erst laden, wenn sie fast sichtbar sind' );
	$box( 'dims', 'Fehlende Breite/Höhe an Mediathek-Bildern ergänzen (damit Lazy Load sauber greift, weniger Layout-Sprung)' );
	$text( 'exclude', 'Ausschluss-Klassen (Leerzeichen getrennt)', 'Elemente mit einer dieser Klassen (oder dem Merkmal data-no-lazy) werden nie verzögert.' );
	$text( 'exclude_src', 'Ausschluss nach Bildadresse', 'Teile von Datei-Adressen, z. B. „logo“ oder „/2024/05/titelbild“. Passende Bilder, Iframes und Hintergründe laden sofort.' );
	$text( 'exclude_pages', 'Ausschluss ganzer Seiten', 'Teile von Seitenadressen, z. B. „/kontakt/“. Dort verzögert 1AB Speed nichts.' );
	echo '</table>';
	echo '<h2>Weitere Beschleunigung</h2><table class="form-table">';
	$box( 'emojis', 'WordPress-Emoji-Script und -Styles entfernen (ersetzt das Plugin „Disable Emojis“; normale Emojis im Text bleiben sichtbar)' );
	$box( 'css_extern', 'Großes Inline-CSS im Seitenkopf als Datei laden (Browser speichert sie, jede Seite wird kleiner)' );
	$text( 'css_ids', 'Welche Style-Blöcke? (IDs)', 'Standard: wp-custom-css (Customizer „Zusätzliches CSS“) generate-style-inline-css neve-style-inline-css global-styles-inline-css. Blöcke unter 1 KB und alle anderen bleiben inline.' );
	$box( 'css_auto', 'Zusätzlich andere große Style-Blöcke im Kopf (ab 4 KB, auch ohne ID, z. B. beim Theme Sparkling) auslagern' );
	$box( 'jq_migrate', 'jquery-migrate nicht mehr automatisch laden (nur noch, wenn ein Skript es ausdrücklich verlangt)' );
	echo '</table>';
	if ( function_exists( 'abspeed_css_status_html' ) ) { echo abspeed_css_status_html(); } // phpcs:ignore
	echo '<p class="description">Nach dem Einschalten von „Inline-CSS als Datei“ oder „jquery-migrate“ bitte 2–3 Seiten im Browser (privates Fenster) ansehen. Seiten-Cache (Cloudflare/Hoster) danach leeren.</p>';
	submit_button();
	echo '</form>';
	echo '<p>Notaus: <code>define(\'ABSPEED_OFF\', true);</code> in wp-config.php.</p>';
}

/* ---------- a3 Lazy Load ablösen ---------- */
function abspeed_a3_notice_html() {
	echo '<div class="notice notice-info"><p><strong>a3 Lazy Load kann jetzt deaktiviert werden.</strong> 1AB Speed übernimmt Bilder, Iframes, Videos und Hintergrundbilder (mit Ausnahmen und „erstes Bild sofort“). '
		. 'Solange a3 aktiv ist, hält sich 1AB Speed bei Bildern, Iframes, Hintergründen und Autoplay-Videos zurück, damit nichts doppelt verzögert wird. '
		. '<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">Zu den Plugins</a></p></div>';
}
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'activate_plugins' ) || ! abspeed_a3_active() || ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) ) { return; }
	$scr = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $scr || ! in_array( $scr->id, array( 'plugins', 'dashboard' ), true ) ) { return; } // nur Plugin-Liste und Dashboard (eigene Seite zeigt es selbst)
	abspeed_a3_notice_html();
} );

/* ---------- jquery-migrate nur bei Bedarf ---------- */
/* WordPress hängt jquery-migrate an „jquery“. Wir lösen nur diese automatische Verbindung (nur im Frontend).
   Skripte, die jquery-migrate ausdrücklich als Abhängigkeit angeben, bekommen es weiterhin. */
add_action( 'wp_enqueue_scripts', 'abspeed_jq_migrate', PHP_INT_MAX );
add_action( 'wp_print_scripts', 'abspeed_jq_migrate', 0 );
function abspeed_jq_migrate() {
	if ( ! abspeed_opt( 'jq_migrate' ) || ! abspeed_active() || abspeed_page_excluded() ) { return; }
	if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) { return; }
	$s = function_exists( 'wp_scripts' ) ? wp_scripts() : null;
	if ( ! $s || empty( $s->registered['jquery'] ) || ! is_array( $s->registered['jquery']->deps ) ) { return; }
	$s->registered['jquery']->deps = array_values( array_diff( $s->registered['jquery']->deps, array( 'jquery-migrate' ) ) );
}

/* ---------- Auswertung ---------- */
function abspeed_check( $label, $status, $value, $tip = '' ) {
	return array( 'label' => $label, 'status' => $status, 'value' => $value, 'tip' => $tip );
}

function abspeed_build_report() {
	global $wpdb;
	$r = array();
	$php = PHP_VERSION;
	$r[] = abspeed_check( 'PHP-Version', version_compare( $php, '8.2', '>=' ) ? 'ok' : ( version_compare( $php, '8.0', '>=' ) ? 'warn' : 'bad' ), $php, version_compare( $php, '8.2', '>=' ) ? '' : 'Im Hoster-Panel auf PHP 8.2/8.3 stellen (schneller und sicherer).' );
	$op = function_exists( 'opcache_get_status' ) && ini_get( 'opcache.enable' );
	$r[] = abspeed_check( 'OPcache', $op ? 'ok' : 'warn', $op ? 'an' : 'aus/unbekannt', $op ? '' : 'OPcache beim Hoster aktivieren lassen.' );
	$mem = ini_get( 'memory_limit' );
	$r[] = abspeed_check( 'PHP-Speicherlimit', 'info', $mem );
	$oc = wp_using_ext_object_cache();
	$r[] = abspeed_check( 'Objekt-Cache (Redis/Memcached)', $oc ? 'ok' : 'info', $oc ? 'aktiv' : 'nicht aktiv', $oc ? '' : 'Optional; bringt vor allem bei vielen Datenbankabfragen im Backend etwas.' );
	$act = (array) get_option( 'active_plugins', array() );
	$n = count( $act );
	$r[] = abspeed_check( 'Aktive Plugins', $n <= 15 ? 'ok' : ( $n <= 25 ? 'warn' : 'bad' ), (string) $n, $n > 15 ? 'Nicht genutzte Plugins löschen.' : '' );
	// Revisionen, Transients, Autoload
	$rev = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='revision'" );
	$r[] = abspeed_check( 'Beitrags-Revisionen', $rev < 500 ? 'ok' : 'warn', (string) $rev, $rev >= 500 ? 'Alte Revisionen löschen (Datenbank aufräumen).' : '' );
	$tr = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_%'" );
	$r[] = abspeed_check( 'Transients in der Datenbank', $tr < 500 ? 'ok' : 'warn', (string) $tr, $tr >= 500 ? 'Abgelaufene Transients entfernen.' : '' );
	$al = (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')" );
	$r[] = abspeed_check( 'Autoload-Optionen (bei jedem Aufruf geladen)', $al < 1000000 ? 'ok' : ( $al < 3000000 ? 'warn' : 'bad' ), size_format( $al ), $al >= 1000000 ? 'Große Autoload-Einträge alter Plugins prüfen/löschen.' : '' );
	// Konkurrenz-Plugins
	$seen = array();
	foreach ( $act as $p ) {
		foreach ( array( 'a3-lazy-load' => 'a3 Lazy Load', 'sg-cachepress' => 'SiteGround Optimizer', 'wp-rocket' => 'WP Rocket', 'autoptimize' => 'Autoptimize', 'w3-total-cache' => 'W3 Total Cache', 'wp-super-cache' => 'WP Super Cache', 'litespeed-cache' => 'LiteSpeed Cache', 'contextual-related-posts' => 'Contextual Related Posts', 'aawp' => 'AAWP', 'easyazon' => 'EasyAzon' ) as $slug => $name ) {
			if ( strpos( $p, $slug ) === 0 ) { $seen[] = $name; }
		}
	}
	if ( $seen ) { $r[] = abspeed_check( 'Plugins mit Tempo-Einfluss', 'info', implode( ', ', $seen ), ( in_array( 'a3 Lazy Load', $seen, true ) ? 'a3 Lazy Load kann deaktiviert werden (1AB Speed übernimmt). ' : '' ) . 'SiteGround Optimizer nach Umzug zu DreamHost entfernen; Contextual Related Posts belastet die Datenbank.' ); }
	// Startseite abrufen
	$t0 = microtime( true );
	$res = wp_remote_get( home_url( '/' ), array( 'timeout' => 15, 'redirection' => 3, 'headers' => array( 'Accept-Encoding' => 'gzip, br', 'Cache-Control' => 'no-cache' ), 'user-agent' => '1AB-Speed-Report' ) );
	$dt = round( ( microtime( true ) - $t0 ) * 1000 );
	if ( is_wp_error( $res ) ) {
		$r[] = abspeed_check( 'Startseite abrufen', 'warn', $res->get_error_message() );
		return $r;
	}
	$body = wp_remote_retrieve_body( $res );
	$h    = wp_remote_retrieve_headers( $res );
	$r[] = abspeed_check( 'Startseite: Abrufzeit vom Server selbst', $dt < 800 ? 'ok' : ( $dt < 2000 ? 'warn' : 'bad' ), $dt . ' ms', $dt >= 800 ? 'Seiten-Cache/Cloudflare-Cache prüfen; Besucher sehen meist die Cache-Version.' : '' );
	$size = strlen( $body );
	$r[] = abspeed_check( 'Startseite: HTML-Größe', $size < 150000 ? 'ok' : 'warn', size_format( $size ) );
	$enc = isset( $h['content-encoding'] ) ? $h['content-encoding'] : '';
	$r[] = abspeed_check( 'Komprimierung (gzip/br)', $enc ? 'ok' : 'warn', $enc ? $enc : 'keine erkannt', $enc ? '' : 'Komprimierung beim Hoster/Cloudflare einschalten.' );
	$cf = isset( $h['cf-cache-status'] ) ? $h['cf-cache-status'] : '';
	$srv = isset( $h['server'] ) ? $h['server'] : '';
	$r[] = abspeed_check( 'Cloudflare-Cache', $cf ? ( stripos( $cf, 'HIT' ) !== false ? 'ok' : 'info' ) : 'warn', $cf ? $cf : 'Kein Cloudflare-Header (Abruf kam evtl. direkt)', stripos( (string) $cf, 'HIT' ) === false ? 'Cloudflare: Cache-Regel „Alles cachen“ für Besucher ohne Login, lange Cache-Dauer.' : '' );
	$cc = isset( $h['cache-control'] ) ? $h['cache-control'] : '';
	$r[] = abspeed_check( 'Cache-Control der Startseite', 'info', $cc ? $cc : 'leer' );
	if ( isset( $h['sg-f-cache'] ) || isset( $h['x-sg-cache'] ) ) { $r[] = abspeed_check( 'SiteGround-Cache-Header', 'warn', 'gefunden', 'Reste des SiteGround Optimizers entfernen.' ); }
	$r[] = abspeed_check( 'Server', 'info', $srv ? $srv : '–' );
	$css = preg_match_all( '#<link[^>]+rel=["\']stylesheet["\'][^>]*>#i', $body );
	$js  = preg_match_all( '#<script\b[^>]*\ssrc=#i', $body );
	$r[] = abspeed_check( 'Stylesheets (extern geladen)', $css <= 8 ? 'ok' : 'warn', (string) $css, $css > 8 ? 'Zusammenfassen/Plugins entfernen, die eigene CSS laden.' : '' );
	$inl = 0;
	if ( preg_match( '#<head\b.*?</head>#is', $body, $hd ) && preg_match_all( '#<style\b[^>]*>(.*?)</style>#is', $hd[0], $sm ) ) { foreach ( $sm[1] as $c ) { $inl += strlen( $c ); } }
	$r[] = abspeed_check( 'Inline-CSS im Seitenkopf', $inl < 30000 ? 'ok' : 'warn', size_format( $inl ), $inl >= 30000 ? ( abspeed_opt( 'css_extern' ) ? 'Weitere Blöcke in den Einstellungen unter „Welche Style-Blöcke?“ eintragen (oder „andere große Style-Blöcke“ einschalten).' : 'Einstellung „Großes Inline-CSS im Seitenkopf als Datei laden“ einschalten.' ) : '' );
	$jm = preg_match( '#jquery-migrate#i', $body );
	$r[] = abspeed_check( 'jquery-migrate', $jm ? 'info' : 'ok', $jm ? 'geladen' : 'nicht geladen', $jm ? 'Wird meist nicht gebraucht: Einstellung „jquery-migrate nicht mehr automatisch laden“ testen.' : '' );
	$r[] = abspeed_check( 'Skripte (extern geladen)', $js <= 10 ? 'ok' : 'warn', (string) $js, $js > 10 ? 'Nicht benötigte Skripte/Plugins entfernen, Rest mit defer laden.' : '' );
	$ext = array();
	if ( preg_match_all( '#(?:<(?:script|img|iframe|source|video|audio)\b[^>]*\ssrc|<link\b[^>]*\shref)=["\'](https?://([^/"\']+)[^"\']*)["\']#i', $body, $mm ) ) {
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $mm[2] as $d ) { if ( strcasecmp( $d, $home ) !== 0 && stripos( $d, preg_replace( '/^www\./', '', $home ) ) === false ) { $ext[ strtolower( $d ) ] = 1; } }
	}
	$r[] = abspeed_check( 'Fremde Domains (geladene Dateien, ohne Links)', count( $ext ) <= 5 ? 'ok' : 'warn', (string) count( $ext ) . ( $ext ? ': ' . implode( ', ', array_slice( array_keys( $ext ), 0, 8 ) ) : '' ), count( $ext ) > 5 ? 'Jede fremde Domain kostet Verbindungszeit. Unnötiges entfernen.' : '' );
	$fonts = preg_match_all( '#fonts\.googleapis\.com|fonts\.gstatic\.com#i', $body ) + preg_match_all( '#\.(woff2?|ttf)\b#i', $body );
	$r[] = abspeed_check( 'Schrift-Verweise (Fonts)', $fonts === 0 ? 'ok' : 'info', (string) $fonts, preg_match( '#fonts\.googleapis\.com#i', $body ) ? 'Google Fonts lokal hosten (schneller, besser für Datenschutz).' : '' );
	$ga = preg_match( '#googletagmanager\.com|google-analytics\.com#i', $body );
	$r[] = abspeed_check( 'Google Analytics/Tag Manager', $ga ? 'warn' : 'ok', $ga ? 'geladen' : 'nicht gefunden', $ga ? 'Abschalten, sobald die eigene Mini-Statistik reicht.' : '' );
	$imgs = preg_match_all( '#<img\b[^>]*>#i', $body, $im );
	$nolazy = 0; $nodim = 0;
	foreach ( $im[0] as $i => $t ) { if ( $i > 0 && stripos( $t, 'loading=' ) === false && stripos( $t, 'data-src' ) === false ) { $nolazy++; } if ( ! preg_match( '/\swidth=/i', $t ) || ! preg_match( '/\sheight=/i', $t ) ) { $nodim++; } }
	$r[] = abspeed_check( 'Bilder auf der Startseite', 'info', (string) $imgs );
	$r[] = abspeed_check( 'Bilder ohne verzögertes Laden (ab 2. Bild)', $nolazy === 0 ? 'ok' : 'warn', (string) $nolazy, $nolazy ? 'Lazy Load für Bilder aktivieren (Einstellungen).' : '' );
	$r[] = abspeed_check( 'Bilder ohne Breite/Höhe (Layout-Sprung)', $nodim === 0 ? 'ok' : 'warn', (string) $nodim, $nodim ? 'Breite und Höhe an Bildern ergänzen (verbessert CLS).' : '' );
	$ifr = preg_match_all( '#<iframe\b#i', $body );
	$r[] = abspeed_check( 'Iframes mit sofortigem Laden (Startseite)', $ifr === 0 ? 'ok' : 'warn', (string) $ifr, $ifr ? 'Iframes/Videos per Klickvorschau laden (Einstellungen).' : '' );
	$r[] = abspeed_check( 'HTTP-Version / Protokoll', 'info', isset( $h['alt-svc'] ) ? 'HTTP/3 angeboten' : 'keine Angabe' );
	return $r;
}

function abspeed_report_page() {
	$r = get_transient( 'abspeed_report' );
	if ( isset( $_GET['refresh'] ) && check_admin_referer( 'abspeed_refresh' ) ) { $r = false; }
	if ( ! $r ) { $r = abspeed_build_report(); set_transient( 'abspeed_report', $r, 1800 ); }
	echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=abspeed&tab=report&refresh=1' ), 'abspeed_refresh' ) ) . '">Neu messen</a> <span class="description">Messung vom Server selbst; echte Besucherwerte stehen in der Statistik.</span></p>';
	$ic = array( 'ok' => '🟢', 'warn' => '🟠', 'bad' => '🔴', 'info' => '⚪' );
	echo '<table class="widefat striped"><thead><tr><th></th><th>Punkt</th><th>Wert</th><th>Verbesserungsvorschlag</th></tr></thead><tbody>';
	foreach ( $r as $c ) {
		echo '<tr><td>' . $ic[ $c['status'] ] . '</td><td>' . esc_html( $c['label'] ) . '</td><td>' . esc_html( $c['value'] ) . '</td><td>' . esc_html( $c['tip'] ) . '</td></tr>';
	}
	echo '</tbody></table>';
}


/* ---------- Updates über GitHub (wie bei 1AB Affiliate Help) ---------- */
add_filter( 'pre_set_site_transient_update_plugins', 'abspeed_update_filter' );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $l ) {
	$l[] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=abspeed&tab=updates&abspeed_update_now=1' ), 'abspeed_update_now' ) ) . '">Nach Update suchen</a>';
	return $l;
} );
add_action( 'abspeed_update_cron', 'abspeed_update_cron' );
add_action( 'admin_init', function () {
	if ( ! current_user_can( 'update_plugins' ) ) { return; }
	if ( get_option( 'abspeed_upd_mode', 'adaptive' ) !== 'off' && ! wp_next_scheduled( 'abspeed_update_cron' ) ) { wp_schedule_single_event( time() + 120, 'abspeed_update_cron' ); }
	abspeed_update_verify();
	// Frisch installiert: Eintrag bei WordPress anlegen, damit der Schalter „Automatische Updates“ sofort erscheint
	$key = plugin_basename( __FILE__ );
	$t   = get_site_transient( 'update_plugins' );
	if ( is_object( $t ) && ! isset( $t->no_update[ $key ] ) && ! isset( $t->response[ $key ] ) && time() > (int) get_option( 'abspeed_try', 0 ) ) {
		update_option( 'abspeed_try', time() + 3600, false );
		abspeed_update_check();
	}
} );
register_activation_hook( __FILE__, function () { abspeed_update_check(); } );

function abspeed_update_json( $force = false ) {
	$m = $force ? false : get_transient( 'abspeed_update_json' );
	if ( $m === false ) {
		$r    = wp_remote_get( ABSPEED_JSON . '?t=' . time(), array( 'timeout' => 8 ) );
		$code = is_wp_error( $r ) ? $r->get_error_message() : wp_remote_retrieve_response_code( $r );
		$m    = ( ! is_wp_error( $r ) && 200 === $code ) ? json_decode( (string) wp_remote_retrieve_body( $r ), true ) : array();
		if ( ! is_array( $m ) ) { $m = array(); }
		update_option( 'abspeed_update_status', array( 'ts' => time(), 'code' => (string) $code, 'version' => isset( $m['version'] ) ? (string) $m['version'] : '' ), false );
		set_transient( 'abspeed_update_json', $m, $m ? 3600 : 300 );
	}
	return $m;
}

function abspeed_update_filter( $t ) {
	if ( ! is_object( $t ) || empty( $t->checked ) ) { return $t; }
	if ( isset( $_GET['force-check'] ) ) { delete_transient( 'abspeed_update_json' ); }
	$m   = abspeed_update_json();
	$v   = isset( $m['version'] ) ? (string) $m['version'] : '';
	$zip = isset( $m['zip'] ) ? (string) $m['zip'] : '';
	if ( $v === '' || strpos( $zip, ABSPEED_REPO ) !== 0 ) { return $t; }
	$key = plugin_basename( __FILE__ );
	$e   = (object) array( 'id' => 'github.com/Aleeeb/schlanke-amazon-box-/1ab-speed', 'slug' => dirname( $key ), 'plugin' => $key, 'new_version' => $v, 'package' => $zip, 'url' => ABSPEED_REPO );
	if ( ! isset( $t->response ) || ! is_array( $t->response ) ) { $t->response = array(); }
	if ( ! isset( $t->no_update ) || ! is_array( $t->no_update ) ) { $t->no_update = array(); }
	if ( version_compare( $v, ABSPEED_VER, '<=' ) ) { $t->no_update[ $key ] = $e; unset( $t->response[ $key ] ); } else { $t->response[ $key ] = $e; }
	return $t;
}

/** Sofort bei GitHub nachsehen und WordPress die neue Version melden. Gibt neue Version oder '' zurück. */
function abspeed_update_check( $force = false ) {
	delete_transient( 'abspeed_update_json' );
	$key = plugin_basename( __FILE__ );
	$t   = get_site_transient( 'update_plugins' );
	if ( ! is_object( $t ) ) { $t = new stdClass(); }
	if ( empty( $t->checked ) || ! is_array( $t->checked ) ) { $t->checked = array(); }
	if ( ! isset( $t->checked[ $key ] ) ) { $t->checked[ $key ] = ABSPEED_VER; }
	if ( empty( $t->last_checked ) ) { $t->last_checked = time(); }
	$t = abspeed_update_filter( $t );
	set_site_transient( 'update_plugins', $t );
	return isset( $t->response[ $key ] ) ? (string) $t->response[ $key ]->new_version : '';
}

/* Sperre: Nicht mitten in Sicherung/Wiederherstellung aktualisieren */
function abspeed_busy() { return function_exists( 'abbk_busy' ) && abbk_busy(); }

/* Nächster Abstand: nach einer Veröffentlichung zuerst alle 10 Min., dann jeweils doppelt so lang bis zum Höchstwert (Standard 12 Std.), bis wieder eine neue Version kommt. */
function abspeed_next_interval( $found_new ) {
	$mode = get_option( 'abspeed_upd_mode', 'adaptive' );
	if ( $mode === 'off' ) { return 0; }
	if ( $mode === 'hourly' ) { return 3600; }
	if ( $mode === 'daily' ) { return 86400; }
	$st  = (array) get_option( 'abspeed_upd', array() );
	$max = max( 1, min( 168, (int) get_option( 'abspeed_upd_max_h', 12 ) ) ) * 3600;
	$iv  = isset( $st['iv'] ) ? (int) $st['iv'] : $max;
	$seen = isset( $st['seen'] ) ? (string) $st['seen'] : '';
	if ( $found_new || $seen !== ABSPEED_VER ) { $iv = 600; } else { $iv = min( $max, max( 600, $iv * 2 ) ); }
	$st['iv'] = $iv; $st['seen'] = ABSPEED_VER;
	update_option( 'abspeed_upd', $st, false );
	return $iv;
}

/* Nach dem Neuladen mit neuer Version: Ergebnis des letzten Installationsversuchs festhalten */
function abspeed_update_verify() {
	$l = (array) get_option( 'abspeed_upd_log', array() );
	if ( ! empty( $l['to'] ) && empty( $l['done'] ) && version_compare( ABSPEED_VER, $l['to'], '>=' ) ) {
		$l['done'] = time(); $l['ok'] = true; update_option( 'abspeed_upd_log', $l, false );
		$st = (array) get_option( 'abspeed_upd', array() ); $st['fails'] = 0; update_option( 'abspeed_upd', $st, false );
	}
}

function abspeed_update_cron() {
	if ( abspeed_busy() ) { wp_schedule_single_event( time() + 900, 'abspeed_update_cron' ); return; }
	$neu = abspeed_update_check( true );
	$key = plugin_basename( __FILE__ );
	$st  = (array) get_option( 'abspeed_upd', array() );
	$fails = isset( $st['fails'] ) ? (int) $st['fails'] : 0;
	$lg = (array) get_option( 'abspeed_upd_log', array() );
	if ( $neu !== '' && ( empty( $lg['to'] ) || $lg['to'] !== $neu ) ) { $fails = 0; } // andere (neuere) Version: wieder versuchen
	$auto = get_option( 'abspeed_auto', 1 ) || in_array( $key, (array) get_site_option( 'auto_update_plugins', array() ), true );
	if ( $neu !== '' && $auto && $fails < 3 && function_exists( 'wp_maybe_auto_update' ) ) {
		update_option( 'abspeed_upd_log', array( 'from' => ABSPEED_VER, 'to' => $neu, 'start' => time(), 'done' => 0, 'ok' => false ), false );
		$st['fails'] = $fails + 1; update_option( 'abspeed_upd', $st, false ); // wird bei Erfolg nach dem Neuladen auf 0 gesetzt
		$only = function ( $u, $i ) use ( $key ) { return is_object( $i ) && isset( $i->plugin ) && (string) $i->plugin === $key ? true : $u; };
		add_filter( 'auto_update_plugin', $only, 99999, 2 );
		wp_maybe_auto_update();
		remove_filter( 'auto_update_plugin', $only, 99999 );
	}
	$iv = abspeed_next_interval( $neu !== '' );
	if ( $iv ) { wp_schedule_single_event( time() + $iv, 'abspeed_update_cron' ); }
}

function abspeed_updates_page() {
	$key  = plugin_basename( __FILE__ );
	$st   = (array) get_option( 'abspeed_update_status', array() );
	$t    = get_site_transient( 'update_plugins' );
	$neu  = ( is_object( $t ) && isset( $t->response[ $key ] ) ) ? $t->response[ $key ]->new_version : '';
	$auto = in_array( $key, (array) get_site_option( 'auto_update_plugins', array() ), true );
	echo '<p>Installiert: <strong>' . esc_html( ABSPEED_VER ) . '</strong></p>';
	if ( $neu ) {
		echo '<p><strong>Neue Version ' . esc_html( $neu ) . ' verfügbar.</strong> <a class="button button-primary" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">Jetzt unter Plugins aktualisieren</a></p>';
	} elseif ( ! empty( $st['ts'] ) ) {
		echo '<p>Aktuell (neueste Version bei GitHub: ' . esc_html( $st['version'] ? $st['version'] : 'unbekannt' ) . ').</p>';
	}
	echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=abspeed&tab=updates&abspeed_update_now=1' ), 'abspeed_update_now' ) ) . '">Nach Update suchen</a></p>';
	if ( ! empty( $st['ts'] ) ) {
		echo '<p class="description">Letzte Abfrage bei GitHub vor ' . max( 0, (int) round( ( time() - (int) $st['ts'] ) / 60 ) ) . ' Min (Antwort: ' . esc_html( $st['code'] ) . ').</p>';
	}
	$mode = get_option( 'abspeed_upd_mode', 'adaptive' ); $auto2 = (bool) get_option( 'abspeed_auto', 1 ); $mx = (int) get_option( 'abspeed_upd_max_h', 12 );
	$l = (array) get_option( 'abspeed_upd_log', array() ); $nx = wp_next_scheduled( 'abspeed_update_cron' );
	echo '<h3>Selbst suchen und installieren</h3><form method="post">';
	wp_nonce_field( 'abspeed_upd_save' );
	echo '<p><label><input type="checkbox" name="abspeed_auto" value="1"' . ( $auto2 ? ' checked' : '' ) . '> Neue Versionen selbst installieren (nicht während einer Sicherung)</label></p>';
	echo '<p>Prüfen: <select name="abspeed_upd_mode">';
	foreach ( array( 'adaptive' => 'nach einer neuen Version oft, dann immer seltener', 'hourly' => 'stündlich', 'daily' => 'täglich', 'off' => 'gar nicht' ) as $k => $t ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $mode, $k, false ) . '>' . esc_html( $t ) . '</option>'; }
	echo '</select> · höchster Abstand bei „immer seltener“: <input type="number" name="abspeed_upd_max_h" min="1" max="168" value="' . (int) $mx . '" style="width:60px"> Std. <span class="description">Ablauf: zuerst alle 10 Min., dann 20, 40 … bis zum höchsten Abstand, bis wieder eine neue Version kommt.</span></p>';
	echo '<p><button class="button button-primary" name="abspeed_upd_save" value="1">Speichern</button></p></form>';
	echo '<p class="description">' . ( $nx ? 'Nächste Prüfung: ' . esc_html( wp_date( 'd.m.Y H:i', $nx ) ) . '. ' : 'Keine Prüfung geplant. ' ) . ( ! empty( $l['to'] ) ? 'Letzter Installationsversuch: ' . esc_html( $l['from'] ) . ' → ' . esc_html( $l['to'] ) . ' am ' . esc_html( wp_date( 'd.m.Y H:i', (int) $l['start'] ) ) . ( ! empty( $l['ok'] ) ? ' – geklappt.' : ' – noch nicht bestätigt (nach spätestens 3 Fehlversuchen gibt das Plugin auf; dann unter Plugins von Hand aktualisieren oder per FTP).' ) : '' ) . '</p>';
}


/* Eigene Prüfsummen-Kontrolle: Läuft vor der von 1AB Affiliate Help (die sonst jedes ZIP aus diesem Repo gegen ihre eigene Summe prüft).
   GitHub (raw.githubusercontent.com) hält Dateien bis zu 5 Minuten im Zwischenspeicher. Darum: ZIP mit Zufallsanhang direkt von raw laden;
   bei falscher Summe noch einmal frisch versuchen; danach automatisch in 10 Minuten erneut (klare Meldung). */
add_filter( 'upgrader_pre_download', 'abspeed_pre_download', 5, 3 );
function abspeed_raw_url( $url, $bust ) {
	$p = ABSPEED_REPO . 'raw/';
	if ( strpos( $url, $p ) === 0 ) { $url = 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/' . substr( $url, strlen( $p ) ); }
	return $bust ? $url . ( strpos( $url, '?' ) === false ? '?' : '&' ) . 't=' . time() . wp_rand( 100, 999 ) : $url;
}
function abspeed_pre_download( $reply, $package ) {
	if ( false !== $reply || ! is_string( $package ) || strpos( $package, ABSPEED_REPO ) !== 0 || ! preg_match( '#/1ab-speed[^/]*\.zip$#', $package ) ) { return $reply; }
	if ( ! function_exists( 'download_url' ) ) { require_once ABSPATH . 'wp-admin/includes/file.php'; }
	$last = '';
	for ( $try = 1; $try <= 2; $try++ ) {
		$m = abspeed_update_json( true ); // immer frisch: Summe muss zum aktuellen ZIP passen, nicht zum Zwischenspeicher
		$h = strtolower( isset( $m['sha256'] ) ? (string) $m['sha256'] : '' );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $h ) ) { return new WP_Error( 'abspeed_summe', 'Keine Prüfsumme in der Update-Datei. Es wurde nichts installiert.' ); }
		$zip = ( isset( $m['zip'] ) && strpos( (string) $m['zip'], ABSPEED_REPO ) === 0 ) ? (string) $m['zip'] : $package;
		$file = download_url( abspeed_raw_url( $zip, true ), 300 );
		if ( is_wp_error( $file ) ) { $last = $file->get_error_message(); }
		elseif ( hash_equals( $h, (string) hash_file( 'sha256', $file ) ) ) { update_option( 'abspeed_upd_err', '', false ); return $file; }
		else { @unlink( $file ); $last = 'Prüfsumme stimmt nicht'; }
		if ( $try === 1 ) { sleep( 3 ); }
	}
	update_option( 'abspeed_upd_err', array( 'ts' => time(), 'msg' => $last ), false );
	if ( function_exists( 'wp_schedule_single_event' ) ) { wp_clear_scheduled_hook( 'abspeed_update_cron' ); wp_schedule_single_event( time() + 600, 'abspeed_update_cron' ); }
	return new WP_Error( 'abspeed_summe', 'Das Update konnte nicht geprüft werden (' . $last . '). Meist liegt es daran, dass GitHub eine alte Datei bis zu 5 Minuten zwischenspeichert. Es wurde nichts installiert; das Plugin versucht es in 10 Minuten automatisch erneut.' );
}

/* WordPress deaktiviert ein Plugin vor einem Update (außer im Cron) und aktiviert es nur über die Oberfläche wieder. Nach einem Update über
   den Knopf oder die Plugin-Seite blieb 1AB Speed deshalb aus. Darum: Direkt nach dem Deaktivieren wieder eintragen (nur Option, keine Hooks, kein Extra-Aufwand). */
add_filter( 'upgrader_pre_install', 'abspeed_keep_active', 11, 2 );
function abspeed_keep_active( $response, $hook_extra ) {
	$key = plugin_basename( __FILE__ );
	if ( is_wp_error( $response ) || ! is_array( $hook_extra ) || empty( $hook_extra['plugin'] ) || (string) $hook_extra['plugin'] !== $key ) { return $response; }
	$act = (array) get_option( 'active_plugins', array() );
	if ( ! in_array( $key, $act, true ) ) { $act[] = $key; sort( $act ); update_option( 'active_plugins', $act ); }
	return $response;
}

/* Knopf „Jetzt aktualisieren“: prüft sofort bei GitHub und installiert, wenn es eine neue Version gibt */
function abspeed_install_now() {
	$neu = abspeed_update_check( true );
	if ( $neu === '' ) { return array( 'ok' => true, 'msg' => 'Du hast die neueste Version (' . ABSPEED_VER . ').' ); }
	if ( abspeed_busy() ) { return array( 'ok' => false, 'msg' => 'Gerade läuft eine Sicherung oder Wiederherstellung. Bitte danach noch einmal klicken.' ); }
	require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/misc.php'; require_once ABSPATH . 'wp-admin/includes/plugin.php'; require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	$key  = plugin_basename( __FILE__ );
	$skin = new Automatic_Upgrader_Skin();
	$up   = new Plugin_Upgrader( $skin );
	$res  = $up->upgrade( $key );
	update_option( 'abspeed_upd_log', array( 'from' => ABSPEED_VER, 'to' => $neu, 'start' => time(), 'done' => 0, 'ok' => false ), false );
	if ( is_wp_error( $res ) ) { return array( 'ok' => false, 'msg' => 'Update auf ' . $neu . ' nicht möglich: ' . $res->get_error_message() ); }
	if ( $res === false ) { $e = $skin->get_errors(); return array( 'ok' => false, 'msg' => 'Update auf ' . $neu . ' nicht möglich' . ( is_wp_error( $e ) && $e->has_errors() ? ': ' . $e->get_error_message() : ' (Dateirechte? Bitte unter Plugins von Hand aktualisieren).' ) ); }
	return array( 'ok' => true, 'msg' => 'Aktualisiert auf Version ' . $neu . '. Bitte die Seite neu laden.' );
}
/* Sichtbarer Kasten mit Version und Knopf (Plugin-Seiten und Sicherung) */
function abspeed_update_box() {
	$key = plugin_basename( __FILE__ );
	$t   = get_site_transient( 'update_plugins' );
	$neu = ( is_object( $t ) && isset( $t->response[ $key ] ) ) ? $t->response[ $key ]->new_version : '';
	$err = (array) get_option( 'abspeed_upd_err', array() );
	echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=updates' ) ) . '" style="background:#fff;border-left:4px solid ' . ( $neu ? '#dba617' : '#00a32a' ) . ';padding:8px 12px;margin:10px 0;max-width:900px">';
	wp_nonce_field( 'abspeed_install_now' );
	echo '1AB Speed Version <strong>' . esc_html( ABSPEED_VER ) . '</strong>' . ( $neu ? ' – <strong>neu: ' . esc_html( $neu ) . '</strong>' : ' – aktuell' ) . ' <button class="button ' . ( $neu ? 'button-primary' : '' ) . '" name="abspeed_install_now" value="1">Jetzt aktualisieren</button>';
	echo ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=abspeed' ) ) . '">1AB-Dashboard</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=abspeed-backup' ) ) . '">Sicherung</a> <a class="button" href="' . esc_url( admin_url( 'index.php' ) ) . '">WordPress-Dashboard</a>';
	if ( ! empty( $err['msg'] ) ) { echo '<br><span style="color:#b32d2e">Letzter Versuch fehlgeschlagen (' . esc_html( $err['msg'] ) . '), nächster Versuch automatisch.</span>'; }
	echo '</form>';
}

/* Modul Überwachung (Zentrale prüft die anderen Seiten) */
/* Emojis: WordPress-Emoji-Script/-Styles entfernen (wie das Plugin „Disable Emojis“). Emojis im Text zeigt der Browser selbst an. */
add_action( 'init', function () {
	if ( ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) || ! abspeed_opt( 'emojis' ) ) { return; }
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	remove_action( 'embed_head', 'print_emoji_detection_script' );
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	add_filter( 'emoji_svg_url', '__return_false' );
	add_filter( 'tiny_mce_plugins', function ( $p ) { return is_array( $p ) ? array_diff( $p, array( 'wpemoji' ) ) : $p; } );
	add_filter( 'wp_resource_hints', function ( $urls, $rel ) {
		if ( 'dns-prefetch' === $rel && is_array( $urls ) ) {
			$urls = array_filter( $urls, function ( $u ) { $h = is_array( $u ) ? ( $u['href'] ?? '' ) : $u; return false === strpos( (string) $h, 's.w.org' ); } );
		}
		return $urls;
	}, 10, 2 );
} );

/* Modul Inline-CSS auslagern */
if ( file_exists( __DIR__ . '/modules/css-extern.php' ) ) { require_once __DIR__ . '/modules/css-extern.php'; }

if ( file_exists( __DIR__ . '/modules/monitor.php' ) ) { require_once __DIR__ . '/modules/monitor.php'; }

/* Modul Sicherung/Wiederherstellung (eigene Datei, legt Untermenü „Sicherung“ an) */
if ( file_exists( __DIR__ . '/modules/backup.php' ) ) { require_once __DIR__ . '/modules/backup.php'; }

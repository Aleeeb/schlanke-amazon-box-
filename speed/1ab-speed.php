<?php
/**
 * Plugin Name: 1AB Speed & Care
 * Description: Schlankes Lazy Load für Bilder, Hintergrundbilder, Videos und Iframes (ersetzt a3 Lazy Load; YouTube-Klickvorschau ohne Datenabfrage vor dem Klick), Inline-CSS als Datei, Hauptbild vorladen, Bilder als WebP/AVIF (Reiter Bilder), Testmodus, Übersicht, Aufräumen, Auswertung mit Bilder-Check.
 * Version: 0.12.14
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Author: 1AB
 * License: GPL-2.0-or-later
 * Text Domain: 1ab-speed
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABSPEED_VER', '0.12.14' );
define( 'ABSPEED_REPO', 'https://github.com/Aleeeb/schlanke-amazon-box-/' );
define( 'ABSPEED_JSON', 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/update-1ab-speed.json' );

/* Notaus: in wp-config.php  define('ABSPEED_OFF', true);  */
function abspeed_defaults() {
	return array(
		'images'      => 1, // loading=lazy, decoding=async für Bilder
		'skip_first'  => 1, // erstes Bild (LCP) nie verzögern, fetchpriority=high
		'iframes'     => 1, // loading=lazy für Iframes
		'youtube'     => 1, // YouTube/Vimeo als Klickvorschau
		'audio_klick' => 1, // Player von xeno-canto und Wikimedia Commons erst nach Klick
		'yt_thumb'    => 0, // Vorschaubild direkt von YouTube laden (Datenschutz: nein)
		'yt_local'    => 1, // Vorschaubild einmal auf den eigenen Server holen und von dort zeigen (Besucher verbinden sich nicht mit Google)
		'video'       => 1, // <video> preload=none
		'dims'        => 1, // fehlende Breite/Höhe an Bildern aus der Mediathek ergänzen (damit natives Lazy Load greift, kein Layout-Sprung)
		'emojis'      => 1, // WordPress-Emoji-Script/-Styles entfernen (spart 1 Script + CSS pro Seite)
		'exclude'     => 'no-lazy skip-lazy',
		'page'        => 0, // ganze Seite: auch Bilder/Iframes außerhalb des Beitrags (Theme, Widgets) verzögern. Standard aus (erst per Testmodus prüfen)
		'avatars'     => 1, // Gravatare verzögern
		'bg'          => 0, // Hintergrundbilder aus style="…url()" verzögern
		'exclude_src' => '', // Bilder/Iframes, deren Adresse diesen Text enthält, nie verzögern
		'exclude_urls'=> '', // Seiten (Teil der Adresse), auf denen 1AB Speed nichts verändert
		'css_file'    => 0, // Inline-CSS im Kopf in eine Datei auslagern
		'css_skip'    => '', // Style-Handles, die inline bleiben sollen
		'jq_migrate'  => 0, // jQuery Migrate nur bei Bedarf laden
		'jq_need'     => '', // Skript-Handles, die jQuery Migrate brauchen
		/* Neu in 0.8 (alle standardmäßig aus) */
		'testmode'    => 0, // Testmodus: Funktionen aus abspeed_testable() wirken nur für angemeldete Admins
		'preload'     => 0, // Hauptbild im Seitenkopf vorladen (<link rel="preload">), genau mit seinen srcset/sizes
		'spec'        => 0, // Links beim Draufzeigen vorab laden (Speculation Rules „moderate“, nur prefetch, ab WordPress 6.8)
		'xmlrpc'      => 0, // XML-RPC abschalten (Sicherheit; nicht bei Jetpack oder Handy-App nötig)
		'embeds'      => 0, // eigene Beiträge nicht mehr als oEmbed anbieten (wp-embed.js, Discovery-Links); YouTube & Co. im Beitrag gehen weiter
		'head_clean'  => 0, // überflüssige Kopfzeilen weg (RSD, wlwmanifest, Shortlink, WordPress-Version)
		'heartbeat'   => 0, // WordPress-Heartbeat auf 60 Sekunden verlangsamen (weniger Last auf dem Server)
		'max_px'      => 0, // Höchstgröße neuer Uploads in Pixeln (0 = WordPress-Standard 2560)
		'srcset_old'  => 0, // alte Bilder ohne srcset (direkt eingefügte Mediathek-Adresse) bekommen srcset/sizes
		'webp'        => 0, // neue Uploads: Zwischengrößen als WebP erzeugen (Original bleibt JPEG/PNG)
		'webp_old'    => 0, // vorhandene Bilder im Hintergrund nach WebP umwandeln und ausliefern
		'avif'        => 0, // (0.9) zusätzlich AVIF erzeugen (nur mit picture)
		'picture'     => 0, // (0.9) Auslieferung per <picture> mit AVIF/WebP-Quellen, <img> bleibt als Rückfall
		'png_webp'    => 0, // (0.9) PNG-Grafiken als verlustfreies WebP
		'img_q'       => 82, // (0.9) Qualität WebP
		'avif_q'      => 55, // (0.9) Qualität AVIF
		'shrink_px'   => 1920, // (0.9) Ziel beim Verkleinern der Originale (Knopf im Reiter Bilder)
		'extra_sizes' => 0, // (0.11) Zusatzbreiten für Bilder (Fassungen für Handy bis 4K-Fernseher)
		'extra_widths' => '480,640,960,1440,1600,1920,2560', // (0.11) welche Breiten
		'srcset_fix'  => 1, // (0.10.2) Bildgrößen ohne Datei aus dem srcset entfernen (Standard AN)
		'vgw_css'     => 0, // VG-Wort-METIS-Editor-Stylesheet (vgw-metis-sidebar.css) nicht für Besucher laden
	);
}
/** Funktionen, die im Testmodus nur für Admins wirken (alles Neue und alles, was das Aussehen/Verhalten ändern kann) */
function abspeed_testable() {
	return array( 'page', 'bg', 'css_file', 'jq_migrate', 'preload', 'spec', 'embeds', 'srcset_old', 'webp_old', 'picture', 'vgw_css' );
}
function abspeed_opt( $k ) {
	$o = get_option( 'abspeed_options', array() );
	$d = abspeed_defaults();
	if ( ! is_array( $o ) ) { $o = array(); }
	$v = array_key_exists( $k, $o ) ? $o[ $k ] : ( array_key_exists( $k, $d ) ? $d[ $k ] : 0 );
	/* Nur im Frontend: Vergleichsansicht (?abspeed=off) und Testmodus */
	if ( isset( $d[ $k ] ) && is_int( $d[ $k ] ) && ! in_array( $k, array( 'testmode', 'max_px', 'img_q', 'avif_q', 'shrink_px' ), true ) && function_exists( 'abspeed_view_mode' ) ) {
		$m = abspeed_view_mode();
		if ( $m === 'off' ) { return 0; }
		if ( $m === 'visitor' && in_array( $k, abspeed_testable(), true ) && ! empty( $o['testmode'] ) ) { return 0; }
	}
	return $v;
}
function abspeed_active() {
	if ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) { return false; }
	if ( function_exists( 'abspeed_view_mode' ) && abspeed_view_mode() === 'off' ) { return false; } // Vergleichsansicht ?abspeed=off
	if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() ) { return false; }
	if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) { return false; }
	/* REST-API (/wp-json/…), XML-RPC, Cron, WP-CLI: Inhalte gehen an Apps/andere Seiten ohne unser CSS/JS – nichts umbauen */
	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) { return false; }
	if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) { return false; }
	if ( function_exists( 'wp_is_xml_request' ) && wp_is_xml_request() ) { return false; }
	return true;
}
function abspeed_a3_active() {
	static $on = null;
	if ( null !== $on ) { return $on; }
	$on = defined( 'A3_LAZY_LOAD_VERSION' ) || defined( 'A3_LAZY_VERSION' ) || class_exists( 'A3_Lazy_Load' ) || class_exists( 'A3_Lazy_Load_Global_Settings' );
	if ( ! $on ) {
		foreach ( (array) get_option( 'active_plugins', array() ) as $p ) { if ( strpos( (string) $p, 'a3-lazy-load/' ) === 0 ) { $on = true; break; } }
	}
	return $on;
}

/* ---------- Filter für Inhalte ---------- */
add_filter( 'the_content', 'abspeed_content', 99 );
add_filter( 'widget_text_content', 'abspeed_content', 99 );
add_filter( 'post_thumbnail_html', 'abspeed_content', 99 );

$GLOBALS['abspeed_img_count'] = 0;
$GLOBALS['abspeed_facade']    = false;

function abspeed_excluded( $tag ) {
	if ( preg_match( '/\sdata-(no|skip)-lazy\b/i', $tag ) ) { return true; }
	$ex = preg_split( '/\s+/', trim( (string) abspeed_opt( 'exclude' ) ) );
	foreach ( $ex as $c ) {
		if ( $c !== '' && preg_match( '/class=["\'][^"\']*\b' . preg_quote( $c, '/' ) . '\b/i', $tag ) ) { return true; }
	}
	// Ausschluss nach Dateiname/Adresse (z. B. logo.png, /werbung/)
	foreach ( preg_split( '/[\s,]+/', trim( (string) abspeed_opt( 'exclude_src' ) ) ) as $x ) {
		if ( $x !== '' && preg_match( '/\s(src|data-src|srcset|style)=["\'][^"\']*' . preg_quote( $x, '/' ) . '/i', $tag ) ) { return true; }
	}
	return false;
}

function abspeed_content( $html ) {
	if ( ! abspeed_active() || ! is_string( $html ) || $html === '' ) { return $html; }
	if ( function_exists( 'abspeed_url_excluded' ) && abspeed_url_excluded() ) { return $html; }
	return abspeed_protected( $html, 'abspeed_content_inner' );
}

/** $cb nur auf den Teil des HTML anwenden, der nicht in <script>, <style>, <textarea> oder <template> steht.
    HTML in JavaScript-Texten (z. B. "<img src=\"x.jpg\">") würde sonst durch eingefügte Anführungszeichen kaputtgehen. */
function abspeed_protected( $html, $cb ) {
	$keep = array();
	if ( preg_match( '#<(script|style|textarea|template)\b#i', $html ) ) {
		$m = preg_replace_callback( '#<(script|style|textarea|template)\b[^>]*>.*?</\1\s*>#is', function ( $x ) use ( &$keep ) { $keep[] = $x[0]; return "\x01ABSKEEP" . ( count( $keep ) - 1 ) . "\x01"; }, $html );
		if ( ! is_string( $m ) ) { return $html; } // Regex-Grenze erreicht: lieber gar nichts ändern
		$html = $m;
	}
	$html = call_user_func( $cb, $html );
	if ( $keep ) {
		$r = preg_replace_callback( '/\x01ABSKEEP(\d+)\x01/', function ( $x ) use ( $keep ) { return $keep[ (int) $x[1] ]; }, $html );
		$html = is_string( $r ) ? $r : $html;
	}
	return $html;
}

function abspeed_content_inner( $html ) {
	if ( ( abspeed_opt( 'youtube' ) || abspeed_opt( 'iframes' ) || abspeed_opt( 'audio_klick' ) ) && stripos( $html, '<iframe' ) !== false ) {
		$html = preg_replace_callback( '#<iframe\b[^>]*>.*?</iframe>#is', 'abspeed_iframe', $html );
	}
	if ( abspeed_opt( 'images' ) && stripos( $html, '<img' ) !== false ) {
		$html = preg_replace_callback( '#<img\b[^>]*>#i', 'abspeed_img', $html );
	}
	if ( abspeed_opt( 'video' ) && stripos( $html, '<video' ) !== false ) {
		$html = preg_replace_callback( '#<video\b[^>]*>#i', 'abspeed_video', $html );
	}
	return $html;
}

function abspeed_img( $m ) {
	$tag = $m[0];
	if ( abspeed_excluded( $tag ) ) { return $tag; }
	// a3 Lazy Load / andere Plugins am Werk: nicht anfassen
	if ( preg_match( '/\b(data-src|data-lazy-src|data-lazy)=/i', $tag ) || preg_match( '/class=["\'][^"\']*\b(lazyload|lazyloaded|a3-lazy|lazy-hidden)\b/i', $tag ) ) { return $tag; }
	if ( function_exists( 'abspeed_srcset_old' ) ) { $tag = abspeed_srcset_old( $tag ); }
	if ( abspeed_opt( 'dims' ) ) { $tag = abspeed_add_dims( $tag ); }
	$GLOBALS['abspeed_img_count']++;
	$first = ( $GLOBALS['abspeed_img_count'] === 1 && abspeed_opt( 'skip_first' ) );
	if ( $first ) {
		// Hauptbild: sofort laden, hohe Priorität
		$tag = preg_replace( '/\sloading=["\']?lazy["\']?/i', '', $tag );
		$tag = abspeed_sizes_auto( $tag, false ); // „auto“ in sizes gilt nur bei loading=lazy, sonst nimmt der Browser 100vw (zu großes Hauptbild)
		if ( stripos( $tag, 'fetchpriority' ) === false ) { $tag = preg_replace( '/<img\b/i', '<img fetchpriority="high"', $tag, 1 ); }
		return $tag;
	}
	if ( abspeed_a3_active() ) { return $tag; }
	if ( stripos( $tag, ' loading=' ) === false ) { $tag = preg_replace( '/<img\b/i', '<img loading="lazy"', $tag, 1 ); }
	if ( stripos( $tag, ' decoding=' ) === false ) { $tag = preg_replace( '/<img\b/i', '<img decoding="async"', $tag, 1 ); }
	return abspeed_sizes_auto( $tag, true );
}

/** sizes="auto, …" (WordPress 6.7+): bei verzögerten Bildern ergänzen (der Browser wählt dann die passende Bildgröße aus srcset
    nach der wirklichen Anzeigebreite), bei sofort geladenen Bildern entfernen (dort ist „auto“ ungültig). */
function abspeed_sizes_auto( $tag, $lazy ) {
	if ( $lazy ) {
		if ( ! preg_match( '/\sloading=["\']?lazy\b/i', $tag ) ) { return $tag; }
		return function_exists( 'wp_img_tag_add_auto_sizes' ) ? wp_img_tag_add_auto_sizes( $tag ) : $tag;
	}
	$r = preg_replace( '/(\ssizes=["\'])\s*auto\s*,\s*/i', '$1', $tag, 1 );
	return is_string( $r ) ? $r : $tag;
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

function abspeed_video( $m ) {
	$tag = $m[0];
	if ( abspeed_excluded( $tag ) || preg_match( '/\bautoplay\b/i', $tag ) ) { return $tag; }
	if ( preg_match( '/\spreload=/i', $tag ) ) { return preg_replace( '/\spreload=["\']?\w+["\']?/i', ' preload="none"', $tag ); }
	return preg_replace( '/<video\b/i', '<video preload="none"', $tag, 1 );
}

/** Platzhalter für Player von xeno-canto und Wikimedia Commons (ab 0.12.4, früher ein Code-Snippet auf Federhilfe): lädt erst beim Klick. */
function abspeed_audio_klick( $tag, $src, $quelle ) {
	$w = preg_match( '/\swidth=["\']?(\d+)(?!\d*%)/i', $tag, $a ) && $a[1] > 0 ? (int) $a[1] : 340;
	$h = preg_match( '/\sheight=["\']?(\d+)(?!\d*%)/i', $tag, $b ) && $b[1] > 0 ? max( 70, (int) $b[1] ) : 220;
	$t = array(
		'de' => array( 'Aufnahme anhören', 'Player von %s wird beim Klick geladen' ),
		'en' => array( 'Listen to the recording', 'The player from %s loads when you click' ),
		'es' => array( 'Escuchar la grabación', 'El reproductor de %s se carga al hacer clic' ),
		'fr' => array( 'Écouter l’enregistrement', 'Le lecteur de %s se charge au clic' ),
	);
	$l = substr( (string) get_locale(), 0, 2 );
	$t = isset( $t[ $l ] ) ? $t[ $l ] : $t['en'];
	$titel = preg_match( '/\stitle=["\']([^"\']+)["\']/i', $tag, $x ) ? html_entity_decode( $x[1], ENT_QUOTES, 'UTF-8' ) : $t[0];
	$GLOBALS['abspeed_audio'] = true;
	return '<span class="abspeed-ton" style="max-width:' . $w . 'px;height:' . $h . 'px" data-embed="' . esc_attr( preg_replace( '#^http:#i', 'https:', $src ) ) . '" data-title="' . esc_attr( $titel ) . '">'
		. '<button type="button"><span class="abspeed-ton-i" aria-hidden="true"></span><span class="abspeed-ton-t">' . esc_html( $titel ) . '<small>' . esc_html( sprintf( $t[1], $quelle ) ) . '</small></span></button>'
		. '<noscript><a href="' . esc_url( $src ) . '">' . esc_html( $titel ) . '</a></noscript></span>';
}

function abspeed_iframe( $m ) {
	$tag = $m[0];
	if ( abspeed_excluded( $tag ) ) { return $tag; }
	// Schon von a3 Lazy Load o. Ä. umgebaut: nicht noch einmal verzögern
	if ( preg_match( '/\s(data-src|data-lazy-src|data-abs-src)=/i', $tag ) || preg_match( '/class=["\'][^"\']*\b(lazyload|lazyloaded|a3-lazy|lazy-hidden)\b/i', $tag ) ) { return $tag; }
	if ( ! preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $tag, $s ) ) { return $tag; }
	$src = html_entity_decode( $s[1] );
	if ( strpos( $src, '//' ) === 0 ) { $src = 'https:' . $src; }
	if ( abspeed_opt( 'audio_klick' ) && preg_match( '#^https?://(?:www\.)?(xeno-canto\.org|commons\.wikimedia\.org)/#i', $src, $q ) ) { return abspeed_audio_klick( $tag, $src, strtolower( $q[1] ) ); }
	$id = '';
	$provider = '';
	if ( ! abspeed_opt( 'youtube' ) ) { /* Klickvorschau aus: wie andere Iframes behandeln */ }
	elseif ( preg_match( '#^https://(?:www\.)?(?:youtube\.com|youtube-nocookie\.com)/embed/([A-Za-z0-9_-]{6,15})#', $src, $y ) ) { $id = $y[1]; $provider = 'yt'; }
	elseif ( preg_match( '#^https://player\.vimeo\.com/video/(\d+)#', $src, $y ) ) { $id = $y[1]; $provider = 'vimeo'; }
	if ( $provider === '' ) {
		// andere Iframes: nur lazy
		if ( ! abspeed_opt( 'iframes' ) || abspeed_a3_active() ) { return $tag; } // a3 aktiv: a3 macht Iframes
		// Andere Iframes (z. B. xeno-canto, Karten, Wikimedia): erst laden, wenn sie fast sichtbar sind (Beobachter + Rückfall noscript)
		if ( preg_match( '#^https?://#i', $src ) && stripos( $tag, 'srcdoc=' ) === false ) {
			$GLOBALS['abspeed_lziframe'] = true;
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
	$img = '';
	/* Ein einziges style-Attribut (vorher zwei: der Browser nahm nur das erste, das Vorschaubild erschien nie) */
	if ( $provider === 'yt' ) {
		$thumb = abspeed_opt( 'yt_local' ) ? abspeed_yt_local_thumb( $id ) : '';
		if ( $thumb === '' && abspeed_opt( 'yt_thumb' ) ) { $thumb = 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg'; }
		$hd = ( $thumb !== '' && abspeed_opt( 'yt_local' ) && strpos( $thumb, 'i.ytimg.com' ) === false ) ? abspeed_yt_local_hd( $id ) : null;
		if ( $hd ) {
			/* Echtes <img> mit srcset: kleine Geräte laden 480 px, große Bildschirme die scharfe Fassung. Maße sagt „sizes“. */
			$img = '<img class="abspeed-yt-img" src="' . esc_url( $thumb ) . '" srcset="' . esc_url( $thumb ) . ' 480w, ' . esc_url( $hd[0] ) . ' ' . (int) $hd[1] . 'w" sizes="auto, (max-width:800px) 100vw, 800px" width="1280" height="720" alt="" loading="lazy" decoding="async">';
		} elseif ( $thumb !== '' ) { $bg = ';background-image:url(' . esc_url( $thumb ) . ')'; }
	}
	$GLOBALS['abspeed_facade'] = true;
	return '<div class="abspeed-fc" data-embed="' . esc_attr( $embed ) . '" data-title="' . esc_attr( $title ) . '" style="aspect-ratio:' . $w . '/' . $h . $bg . '">' . $img
		. '<button type="button" class="abspeed-play" aria-label="' . esc_attr( $title ) . ' (Video abspielen)"><svg viewBox="0 0 68 48" width="68" height="48" aria-hidden="true"><path d="M66.5 7.7a8 8 0 0 0-5.6-5.7C56 .7 34 .7 34 .7s-22 0-26.900 1.300A8 8 0 0 0 1.500 7.700C.2 12.600.2 24 .2 24s0 11.400 1.300 16.300a8 8 0 0 0 5.600 5.700C12 47.300 34 47.300 34 47.300s22 0 26.900-1.300a8 8 0 0 0 5.600-5.700C67.800 35.400 67.800 24 67.800 24s0-11.400-1.300-16.300z" fill="#212121" fill-opacity=".85"/><path d="M45 24 27 14v20z" fill="#fff"/></svg></button>'
		. '<noscript><a href="' . esc_url( $embed ) . '">' . esc_html( $title ) . '</a></noscript></div>';
}

/**
 * YouTube-Vorschaubild lokal: Der Server holt das Bild einmal von YouTube und legt es in
 * uploads/1ab-speed/yt/<ID>.jpg ab. Besucher laden es danach nur noch von der eigenen Seite
 * (keine Verbindung zu Google beim Seitenaufruf). Fehlschläge werden 1 Tag gemerkt.
 * Pro Seitenaufruf höchstens 12 neue Bilder und höchstens 6 Sekunden, damit auch Seiten mit
 * vielen Videos beim ersten Aufruf vollständig sind (sonst speichert der Seiten-Cache eine halbe Fassung).
 */
function abspeed_yt_local_thumb( $id ) {
	if ( ! preg_match( '/^[A-Za-z0-9_-]{6,15}$/', $id ) ) { return ''; }
	$up = wp_upload_dir( null, false );
	if ( ! empty( $up['error'] ) ) { return ''; }
	$dir  = trailingslashit( $up['basedir'] ) . '1ab-speed/yt';
	$file = $dir . '/' . $id . '.jpg';
	$url  = trailingslashit( $up['baseurl'] ) . '1ab-speed/yt/' . $id . '.jpg';
	if ( is_file( $file ) && filesize( $file ) > 1000 ) { return set_url_scheme( $url ); }
	if ( get_transient( 'abspeed_ytf_' . $id ) ) { return ''; }
	if ( ! isset( $GLOBALS['abspeed_yt_fetches'] ) ) { $GLOBALS['abspeed_yt_fetches'] = 0; }
	if ( ! isset( $GLOBALS['abspeed_yt_t0'] ) ) { $GLOBALS['abspeed_yt_t0'] = microtime( true ); }
	if ( $GLOBALS['abspeed_yt_fetches'] >= 12 || microtime( true ) - $GLOBALS['abspeed_yt_t0'] > 6 ) { return ''; }
	$GLOBALS['abspeed_yt_fetches']++;
	if ( ! wp_mkdir_p( $dir ) ) { set_transient( 'abspeed_ytf_' . $id, 1, DAY_IN_SECONDS ); return ''; }
	if ( ! is_file( $dir . '/index.html' ) ) { @file_put_contents( $dir . '/index.html', '' ); }
	$body = '';
	foreach ( array( 'hqdefault', 'mqdefault' ) as $size ) {
		$r = wp_remote_get( 'https://i.ytimg.com/vi/' . $id . '/' . $size . '.jpg', array( 'timeout' => 3, 'redirection' => 2 ) );
		if ( ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) === 200 ) {
			$b = wp_remote_retrieve_body( $r );
			if ( strlen( $b ) > 1000 && substr( $b, 0, 3 ) === "\xFF\xD8\xFF" ) { $body = $b; break; }
		}
	}
	if ( $body === '' ) { set_transient( 'abspeed_ytf_' . $id, 1, DAY_IN_SECONDS ); return ''; }
	$tmp = $file . '.tmp' . wp_rand( 1000, 9999 );
	if ( @file_put_contents( $tmp, $body ) === false || ! @rename( $tmp, $file ) ) { @unlink( $tmp ); set_transient( 'abspeed_ytf_' . $id, 1, DAY_IN_SECONDS ); return ''; }
	return set_url_scheme( $url );
}

/**
 * Scharfe Fassung des Vorschaubilds (maxresdefault 1280 px, sonst sddefault 640 px) lokal ablegen.
 * Gibt array( Adresse, Breite ) zurück oder null. Gleiche Grenzen je Seitenaufruf wie oben; Fehlschläge 1 Tag gemerkt.
 */
function abspeed_yt_local_hd( $id ) {
	if ( ! preg_match( '/^[A-Za-z0-9_-]{6,15}$/', $id ) ) { return null; }
	$up = wp_upload_dir( null, false );
	if ( ! empty( $up['error'] ) ) { return null; }
	$dir  = trailingslashit( $up['basedir'] ) . '1ab-speed/yt';
	$url  = trailingslashit( $up['baseurl'] ) . '1ab-speed/yt/';
	$have = array( 1280 => $id . '-1280.jpg', 640 => $id . '-640.jpg' );
	foreach ( $have as $w => $n ) { if ( is_file( $dir . '/' . $n ) && filesize( $dir . '/' . $n ) > 1000 ) { return array( set_url_scheme( $url . $n ), $w ); } }
	if ( get_transient( 'abspeed_ythd_' . $id ) ) { return null; }
	if ( ! wp_mkdir_p( $dir ) ) { return null; }
	if ( ! isset( $GLOBALS['abspeed_yt_fetches'] ) ) { $GLOBALS['abspeed_yt_fetches'] = 0; }
	if ( ! isset( $GLOBALS['abspeed_yt_t0'] ) ) { $GLOBALS['abspeed_yt_t0'] = microtime( true ); }
	if ( $GLOBALS['abspeed_yt_fetches'] >= 12 || microtime( true ) - $GLOBALS['abspeed_yt_t0'] > 6 ) { return null; }
	$GLOBALS['abspeed_yt_fetches']++;
	foreach ( array( 1280 => 'maxresdefault', 640 => 'sddefault' ) as $w => $size ) {
		$r = wp_remote_get( 'https://i.ytimg.com/vi/' . $id . '/' . $size . '.jpg', array( 'timeout' => 3, 'redirection' => 2 ) );
		if ( is_wp_error( $r ) || (int) wp_remote_retrieve_response_code( $r ) !== 200 ) { continue; }
		$b = wp_remote_retrieve_body( $r );
		if ( strlen( $b ) <= 1000 || substr( $b, 0, 3 ) !== "\xFF\xD8\xFF" ) { continue; }
		$tmp = $dir . '/' . $have[ $w ] . '.tmp' . wp_rand( 1000, 9999 );
		if ( @file_put_contents( $tmp, $b ) !== false && @rename( $tmp, $dir . '/' . $have[ $w ] ) ) { return array( set_url_scheme( $url . $have[ $w ] ), $w ); }
		@unlink( $tmp );
	}
	set_transient( 'abspeed_ythd_' . $id, 1, DAY_IN_SECONDS );
	return null;
}

/* Facade-CSS + Klick-Skript nur wenn nötig (klein, inline) */
add_action( 'wp_footer', 'abspeed_footer', 99 );
function abspeed_footer() {
	if ( ! empty( $GLOBALS['abspeed_lziframe'] ) ) {
		echo '<script>(function(){var l=document.querySelectorAll("iframe[data-abs-src]");function go(f){var s=f.getAttribute("data-abs-src");if(s){f.removeAttribute("data-abs-src");f.src=s;}}if(!("IntersectionObserver" in window)){for(var i=0;i<l.length;i++)go(l[i]);return;}var o=new IntersectionObserver(function(e){for(var i=0;i<e.length;i++){if(e[i].isIntersecting){o.unobserve(e[i].target);go(e[i].target);}}},{rootMargin:"400px 0px"});for(var j=0;j<l.length;j++)o.observe(l[j]);})();</script>';
	}
	if ( ! empty( $GLOBALS['abspeed_audio'] ) ) {
		echo '<style>.abspeed-ton{display:block;position:relative;width:100%;margin:1em auto;min-height:70px;background:var(--th-flaeche-2,#eef4f9);border:1px solid var(--th-linie,#cfdde9);border-radius:10px;overflow:hidden}.abspeed-ton button{display:flex;align-items:center;justify-content:center;gap:14px;width:100%;height:100%;padding:8px 14px;border:0;background:none;color:var(--th-text,#1f2a24);font:inherit;text-align:left;cursor:pointer}.abspeed-ton button:focus-visible{outline:3px solid currentColor;outline-offset:-4px}.abspeed-ton-i{flex:none;width:44px;height:44px;border-radius:50%;background:var(--th-leit,#1e73be);position:relative}.abspeed-ton-i::before{content:"";position:absolute;left:17px;top:13px;border-style:solid;border-width:9px 0 9px 14px;border-color:transparent transparent transparent #fff}.abspeed-ton-t{font-weight:600;line-height:1.3}.abspeed-ton-t small{display:block;font-weight:400;font-size:.8em;color:var(--th-text-leise,#5a6b7b)}.abspeed-ton iframe{position:absolute;inset:0;width:100%;height:100%;border:0}</style>';
		echo '<script>document.addEventListener("click",function(ev){var b=ev.target.closest&&ev.target.closest(".abspeed-ton button");if(!b)return;var e=b.parentNode,f=document.createElement("iframe");f.src=e.getAttribute("data-embed");f.title=e.getAttribute("data-title");f.allow="autoplay;fullscreen";f.setAttribute("scrolling","no");e.replaceChild(f,b);});</script>';
	}
	if ( empty( $GLOBALS['abspeed_facade'] ) ) { return; }
	echo '<style>.abspeed-fc{position:relative;width:100%;max-width:100%;background:#111 center/cover no-repeat;cursor:pointer;overflow:hidden;border-radius:6px}.abspeed-fc iframe{position:absolute;inset:0;width:100%;height:100%;border:0}.abspeed-fc .abspeed-yt-img{position:absolute!important;inset:0;width:100%!important;height:100%!important;max-width:none!important;margin:0!important;object-fit:cover;border-radius:0;box-shadow:none;pointer-events:none}.abspeed-play{position:absolute;inset:0;margin:auto;width:68px;height:48px;border:0;padding:0;background:none;cursor:pointer}.abspeed-fc:hover path:first-child{fill:#f00;fill-opacity:1}</style>';
	echo '<script>(function(){function go(b){var e=b.closest(".abspeed-fc");if(!e||e.querySelector("iframe"))return;var f=document.createElement("iframe");f.src=e.getAttribute("data-embed");f.title=e.getAttribute("data-title")||"Video";f.allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture;fullscreen";f.setAttribute("allowfullscreen","");e.appendChild(f);var p=e.querySelector(".abspeed-play");if(p)p.remove();}document.addEventListener("click",function(ev){var t=ev.target.closest&&ev.target.closest(".abspeed-fc");if(t)go(t);});})();</script>';
}

/* ---------- Admin ---------- */
add_action( 'admin_menu', function () {
	/* Ein Hauptmenü „1AB Speed“ (direkt unter „Affiliate Help“) mit Untermenüs Speed, Sicherung, Updates */
	add_menu_page( '1AB Speed & Care', '1AB Speed &amp; Care', 'manage_options', 'abspeed', 'abspeed_page', 'dashicons-performance', '58.5' );
	add_submenu_page( 'abspeed', 'Speed', 'Speed', 'manage_options', 'abspeed', 'abspeed_page' );
	add_submenu_page( 'abspeed', 'Updates', 'Updates', 'manage_options', 'abspeed-updates', function () { $_GET['tab'] = 'updates'; abspeed_page(); } );
} );
add_action( 'admin_init', function () {
	register_setting( 'abspeed', 'abspeed_options', array( 'sanitize_callback' => 'abspeed_sanitize' ) );
} );
function abspeed_sanitize( $in ) {
	$out = array();
	foreach ( array( 'images', 'skip_first', 'iframes', 'youtube', 'audio_klick', 'yt_local', 'yt_thumb', 'video', 'dims', 'emojis', 'page', 'avatars', 'bg', 'css_file', 'jq_migrate', 'testmode', 'preload', 'spec', 'xmlrpc', 'embeds', 'head_clean', 'heartbeat', 'vgw_css', 'srcset_fix' ) as $k ) { $out[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
	/* Bild-Einstellungen (Reiter Bilder): fehlen sie im Formular, bleiben die gespeicherten Werte */
	$old = get_option( 'abspeed_options', array() );
	if ( function_exists( 'abspeed_img_sanitize' ) ) { $out = array_merge( $out, abspeed_img_sanitize( $in, $old ) ); }
	elseif ( is_array( $old ) ) { foreach ( array( 'webp', 'webp_old', 'avif', 'picture', 'png_webp', 'srcset_old', 'extra_sizes', 'extra_widths', 'max_px', 'img_q', 'avif_q', 'shrink_px' ) as $k ) { if ( array_key_exists( $k, $old ) ) { $out[ $k ] = $old[ $k ]; } } }
	foreach ( array( 'exclude', 'exclude_src', 'css_skip', 'jq_need' ) as $k ) { $out[ $k ] = isset( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : ''; }
	$out['exclude_urls'] = isset( $in['exclude_urls'] ) ? sanitize_textarea_field( $in['exclude_urls'] ) : '';
	delete_transient( 'abspeed_css_test' );
	delete_transient( 'abspeed_report' );
	delete_transient( 'abspeed_webp_ok' );
	delete_transient( 'abspeed_avif_ok' );
	/* WebP für vorhandene Bilder eingeschaltet: zuerst prüfen, ob der Server .webp-Dateien richtig ausliefert */
	if ( ! empty( $out['webp_old'] ) && function_exists( 'abspeed_webp_selftest' ) && empty( $GLOBALS['abspeed_webp_tested'] ) ) { $GLOBALS['abspeed_webp_tested'] = 1; abspeed_webp_selftest(); }
	return $out;
}

function abspeed_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$has_dash = function_exists( 'abdash_render' );
	$tab = $has_dash ? 'dashboard' : 'settings';
	if ( isset( $_GET['tab'] ) && in_array( $_GET['tab'], array( 'settings', 'images', 'report', 'updates', 'cleanup', 'warm', 'cost' ), true ) ) { $tab = $_GET['tab']; }
	if ( $tab === 'cleanup' && ! function_exists( 'abdb_render' ) ) { $tab = 'settings'; }
	if ( $tab === 'warm' && ! function_exists( 'abwarm_render' ) ) { $tab = 'settings'; }
	if ( $tab === 'cost' && ! function_exists( 'abcost_render' ) ) { $tab = 'settings'; }
	if ( $tab === 'images' && ! function_exists( 'abspeed_images_page' ) ) { $tab = 'settings'; }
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
	echo '<div class="wrap"><h1>1AB Speed &amp; Care <small>v' . esc_html( ABSPEED_VER ) . '</small></h1><h2 class="nav-tab-wrapper">';
	if ( $has_dash ) { echo '<a class="nav-tab ' . ( $tab === 'dashboard' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed' ) ) . '">Übersicht</a>'; }
	echo '<a class="nav-tab ' . ( $tab === 'settings' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=settings' ) ) . '">Einstellungen</a>';
	if ( function_exists( 'abspeed_images_page' ) ) { echo '<a class="nav-tab ' . ( $tab === 'images' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=images' ) ) . '">Bilder</a>'; }
	echo '<a class="nav-tab ' . ( $tab === 'report' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=report' ) ) . '">Auswertung</a>';
	echo '<a class="nav-tab ' . ( $tab === 'updates' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=updates' ) ) . '">Updates</a>';
	if ( function_exists( 'abdb_render' ) ) { echo '<a class="nav-tab ' . ( $tab === 'cleanup' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=cleanup' ) ) . '">Aufräumen</a>'; }
	if ( function_exists( 'abwarm_render' ) ) { echo '<a class="nav-tab ' . ( $tab === 'warm' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=warm' ) ) . '">Aufwärmen</a>'; }
	if ( function_exists( 'abcost_render' ) ) { echo '<a class="nav-tab ' . ( $tab === 'cost' ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=cost' ) ) . '">Rechenaufwand</a>'; }
	echo '</h2>';
	abspeed_update_box();
	if ( defined( 'ABSPEED_OFF' ) && ABSPEED_OFF ) { echo '<div class="notice notice-warning"><p>Notaus aktiv (ABSPEED_OFF in wp-config.php). Das Plugin verändert nichts.</p></div>'; }
	if ( $tab === 'dashboard' ) { abdash_render(); } elseif ( $tab === 'cleanup' ) { abdb_render(); } elseif ( $tab === 'warm' ) { abwarm_render(); } elseif ( $tab === 'cost' ) { abcost_render(); } elseif ( $tab === 'images' ) { abspeed_images_page(); } elseif ( $tab === 'report' ) { abspeed_report_page(); } elseif ( $tab === 'updates' ) { abspeed_updates_page(); } else { abspeed_settings_page(); }
	echo '</div>';
}

function abspeed_settings_page() {
	$rows = array(
		'images'     => 'Bilder: verzögert laden (loading=lazy)',
		'skip_first' => 'Erstes Bild im Beitrag sofort laden (schnellere Hauptbild-Anzeige)',
		'iframes'    => 'Andere Iframes (Karten, Audio, …) verzögert laden',
		'youtube'    => 'YouTube/Vimeo erst nach Klick laden (youtube-nocookie, spart viel Ladezeit)',
		'audio_klick' => 'Tierstimmen und Medien von xeno-canto und Wikimedia Commons erst nach Klick laden (vorher keine Verbindung dorthin)',
		'yt_local'   => 'YouTube-Vorschaubild über die eigene Seite zeigen (wird einmal vom Server geholt und gespeichert; Besucher verbinden sich nicht mit Google)',
		'yt_thumb'   => 'Falls kein eigenes Vorschaubild da ist: direkt von YouTube laden (verbindet beim Seitenaufruf mit Google)',
		'video'      => 'Eigene Videos: erst beim Abspielen laden (preload=none)',
		'dims'       => 'Fehlende Breite/Höhe an Mediathek-Bildern ergänzen (damit Lazy Load sauber greift, weniger Layout-Sprung)',
		'emojis'     => 'WordPress-Emoji-Script und -Styles entfernen (ersetzt das Plugin „Disable Emojis“; normale Emojis im Text bleiben sichtbar)',
		'page'       => 'Ganze Seite: auch Bilder/Iframes außerhalb des Beitrags verzögern (Widgets, Ähnliche Beiträge, Theme; Kopfbereich mit Logo bleibt sofort)',
		'avatars'    => 'Gravatare (Kommentarbilder) verzögern',
		'bg'         => 'Hintergrundbilder (style="background-image:url(…)") erst laden, wenn sie fast sichtbar sind',
		'css_file'   => 'CSS aus dem Seitenkopf in eine Datei auslagern (Zusätzliches CSS + Theme-Inline-CSS; HTML wird kleiner, Browser speichert die Datei)',
		'jq_migrate' => 'jQuery Migrate nur laden, wenn ein Skript es braucht (Frontend)',
	);
	echo '<form method="post" action="options.php">';
	settings_fields( 'abspeed' );
	echo '<table class="form-table">';
	foreach ( $rows as $k => $label ) {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="checkbox" name="abspeed_options[' . esc_attr( $k ) . ']" value="1" ' . checked( 1, (int) abspeed_opt( $k ), false ) . '></td></tr>';
	}
	echo '<tr><th>Ausschluss-Klassen (Leerzeichen getrennt)</th><td><input type="text" class="regular-text" name="abspeed_options[exclude]" value="' . esc_attr( abspeed_opt( 'exclude' ) ) . '"><p class="description">Bilder mit <code>data-no-lazy</code> oder <code>data-skip-lazy</code> werden ebenfalls nie verzögert.</p></td></tr>';
	echo '<tr><th>Ausschluss nach Dateiname/Adresse (Leerzeichen getrennt)</th><td><input type="text" class="regular-text" name="abspeed_options[exclude_src]" value="' . esc_attr( abspeed_opt( 'exclude_src' ) ) . '" placeholder="logo.png /banner/"></td></tr>';
	echo '<tr><th>Seiten, auf denen 1AB Speed &amp; Care nichts verändert (Teil der Adresse, eine pro Zeile)</th><td><textarea class="regular-text" rows="3" name="abspeed_options[exclude_urls]" placeholder="/kontakt/">' . esc_textarea( abspeed_opt( 'exclude_urls' ) ) . '</textarea></td></tr>';
	echo '<tr><th>CSS: diese Style-Handles inline lassen</th><td><input type="text" class="regular-text" name="abspeed_options[css_skip]" value="' . esc_attr( abspeed_opt( 'css_skip' ) ) . '" placeholder="global-styles"><p class="description">Nur nötig, wenn nach dem Auslagern etwas anders aussieht (Handle steht in der Tabelle unten).</p></td></tr>';
	echo '<tr><th>Skripte, die jQuery Migrate brauchen (Handles)</th><td><input type="text" class="regular-text" name="abspeed_options[jq_need]" value="' . esc_attr( abspeed_opt( 'jq_need' ) ) . '"><p class="description">Nur wenn nach dem Einschalten etwas nicht mehr geht (Fehler in der Browser-Konsole mit „jQuery.fn…“).</p></td></tr>';
	echo '</table>';
	/* Neu in 0.8 */
	$rows2 = array(
		'testmode'   => '<strong>Testmodus:</strong> die mit ⚗ markierten Funktionen wirken nur für angemeldete Admins (Besucher sehen alles wie vorher). Zum Prüfen oben in der Admin-Leiste „1AB Speed &amp; Care“ → Vergleich.',
		'preload'    => '⚗ Hauptbild im Seitenkopf vorladen (genau das Bild mit hoher Priorität, mit seinen Größen; nichts wird doppelt geladen)',
		'spec'       => '⚗ Links beim Draufzeigen vorab laden (WordPress 6.8+, nur Seite holen, ohne JavaScript – zählt in der Statistik nicht mit)',
		'embeds'     => '⚗ Eigene Beiträge nicht mehr als Einbettung für fremde Seiten anbieten (spart wp-embed.js; YouTube & Co. im Beitrag gehen weiter)',
		'vgw_css'    => '⚗ VG-Wort-METIS: Editor-Stylesheet (vgw-metis-sidebar.css) nicht für Besucher laden (Zählmarke bleibt)',
		'srcset_fix' => 'Bilder: Größen ohne Datei aus dem srcset entfernen (verhindert fehlende Bilder auf Retina/Handy, z. B. bei Dateinamen mit doppeltem Punkt)',
		'xmlrpc'     => 'XML-RPC abschalten (Schutz vor Angriffen; nur nötig für Jetpack oder die alte WordPress-App)',
		'head_clean' => 'Überflüssige Zeilen im Seitenkopf entfernen (RSD, wlwmanifest, Shortlink, WordPress-Versionsnummer)',
		'heartbeat'  => 'WordPress-Heartbeat auf 60 Sekunden verlangsamen (weniger Serverlast, Autospeichern bleibt)',
	);
	echo '<h2>Neu in 0.8</h2><table class="form-table">';
	foreach ( $rows2 as $k => $label ) {
		echo '<tr><th>' . wp_kses( $label, array( 'strong' => array(), 'em' => array() ) ) . '</th><td><input type="checkbox" name="abspeed_options[' . esc_attr( $k ) . ']" value="1" ' . checked( 1, (int) abspeed_opt( $k ), false ) . '></td></tr>';
	}
	echo '<tr><th>Bilder (WebP, AVIF, Höchstgröße, Originale verkleinern)</th><td>Alle Bild-Einstellungen stehen jetzt im Reiter <a href="' . esc_url( admin_url( 'admin.php?page=abspeed&tab=images' ) ) . '">Bilder</a>.</td></tr>';
	echo '</table>';
	submit_button();
	echo '</form>';
	if ( abspeed_a3_active() ) { echo '<p><strong>Hinweis:</strong> a3 Lazy Load ist noch aktiv. Bilder, Iframes und Hintergründe überlässt 1AB Speed &amp; Care solange a3 (kein doppeltes Verzögern); YouTube-Klickvorschau und Hauptbild-Priorität arbeiten zusätzlich. a3 Lazy Load kann jetzt deaktiviert werden – danach übernimmt 1AB Speed &amp; Care automatisch.</p>'; }
	if ( function_exists( 'abspeed_css_admin_box' ) ) { abspeed_css_admin_box(); }
	echo '<p>Notaus: <code>define(\'ABSPEED_OFF\', true);</code> in wp-config.php.</p>';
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
	if ( $seen ) { $r[] = abspeed_check( 'Plugins mit Tempo-Einfluss', 'info', implode( ', ', $seen ), 'SiteGround Optimizer nach Umzug zu DreamHost entfernen; Contextual Related Posts belastet die Datenbank.' ); }
	// Startseite abrufen
	$t0 = microtime( true );
	$res = wp_remote_get( home_url( '/' ), array( 'timeout' => 15, 'redirection' => 3, 'headers' => array( 'Accept-Encoding' => 'gzip, br', 'Cache-Control' => 'no-cache' ), 'user-agent' => '1AB-Speed-Report' ) );
	$dt = round( ( microtime( true ) - $t0 ) * 1000 );
	if ( is_wp_error( $res ) ) {
		$r[] = abspeed_check( 'Startseite abrufen', 'warn', $res->get_error_message() );
		if ( function_exists( 'abspeed_image_report' ) ) { $r = array_merge( $r, abspeed_image_report( '' ) ); }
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
	$head = stristr( $body, '</head>', true );
	$inl  = 0;
	if ( $head !== false && preg_match_all( '#<style\b[^>]*>(.*?)</style>#is', $head, $sm ) ) { foreach ( $sm[1] as $x ) { $inl += strlen( $x ); } }
	$r[] = abspeed_check( 'CSS inline im Seitenkopf', $inl < 30000 ? 'ok' : 'warn', size_format( $inl ), $inl >= 30000 ? ( abspeed_opt( 'css_file' ) ? 'Teile bleiben inline (relative Adressen, zu viele Fassungen oder unbekannte Quelle) – siehe Einstellungen.' : 'In den Einstellungen „CSS aus dem Seitenkopf in eine Datei auslagern“ einschalten.' ) : '' );
	$jqm = (bool) preg_match( '#jquery-migrate(\.min)?\.js#i', $body );
	$r[] = abspeed_check( 'jQuery Migrate', $jqm ? 'info' : 'ok', $jqm ? 'geladen' : 'nicht geladen', $jqm ? 'Wird meist nicht gebraucht: Einstellung „jQuery Migrate nur laden, wenn ein Skript es braucht“ testen.' : '' );
	$r[] = abspeed_check( 'Stylesheets (extern geladen)', $css <= 8 ? 'ok' : 'warn', (string) $css, $css > 8 ? 'Zusammenfassen/Plugins entfernen, die eigene CSS laden.' : '' );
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
	if ( function_exists( 'abspeed_image_report' ) ) { $r = array_merge( $r, abspeed_image_report( $body ) ); }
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
	echo '1AB Speed &amp; Care Version <strong>' . esc_html( ABSPEED_VER ) . '</strong>' . ( $neu ? ' – <strong>neu: ' . esc_html( $neu ) . '</strong>' : ' – aktuell' ) . ' <button class="button ' . ( $neu ? 'button-primary' : '' ) . '" name="abspeed_install_now" value="1">Jetzt aktualisieren</button>';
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

if ( file_exists( __DIR__ . '/modules/monitor.php' ) ) { require_once __DIR__ . '/modules/monitor.php'; }
/* Modul Übersicht (Messwerte und Verlauf; nur lesend) und Aufräumen (Datenbank-Scan; löscht nur einzeln auf Klick, gesperrt ohne frische Sicherung) */
foreach ( array( 'dashboard', 'dbscan' ) as $abspeed_m ) {
	if ( file_exists( __DIR__ . '/modules/' . $abspeed_m . '.php' ) ) { require_once __DIR__ . '/modules/' . $abspeed_m . '.php'; }
}
unset( $abspeed_m );

/* Module: Lazy-Load-Ergänzungen (a3-Ersatz), Inline-CSS als Datei, jQuery Migrate bei Bedarf */
foreach ( array( 'aufwaermen', 'rechenaufwand', 'testmodus', 'lazy-extra', 'css-file', 'jquery-migrate', 'schlank', 'bilder', 'bildgroessen', 'bilder-admin' ) as $abspeed_m ) {
	if ( file_exists( __DIR__ . '/modules/' . $abspeed_m . '.php' ) ) { require_once __DIR__ . '/modules/' . $abspeed_m . '.php'; }
}
unset( $abspeed_m );

/* Modul Sicherung/Wiederherstellung (eigene Datei, legt Untermenü „Sicherung“ an) */
if ( file_exists( __DIR__ . '/modules/backup.php' ) ) { require_once __DIR__ . '/modules/backup.php'; }

/* Modul Speicher-Verbund (Webseiten mit gemeinsamem Hosting-Speicher; legt Untermenü „Speicher (alle Seiten)“ an) */
if ( file_exists( __DIR__ . '/modules/verbund.php' ) ) { require_once __DIR__ . '/modules/verbund.php'; }

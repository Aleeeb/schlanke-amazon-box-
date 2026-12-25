<?php
/**
 * Tierhilfe – Nachtmodus: eigene Farben der Seite und eigenes Logo. Die Gestaltung liegt in css/nacht.css
 * (Teil der gebündelten Datei, also ohne zusätzliche Anfrage).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eigene Nachtfarben als CSS-Variablen, nur wenn im Customizer gesetzt.
 */
function tierhilfe_nacht_farben() {
	if ( ! tierhilfe_wert( 'nachtmodus' ) ) {
		return;
	}
	// Fuß etwas dunkler als am Tag.
	$css = '--th-nacht-fuss:color-mix(in srgb,' . tierhilfe_wert( 'farbe_fuss' ) . ' 62%,#000);';
	foreach ( array( 'link', 'knopf' ) as $teil ) {
		$farbe = tierhilfe_wert( 'nacht_' . $teil );
		if ( $farbe ) {
			$css .= '--th-nacht-' . $teil . ':' . $farbe . ';';
		}
	}
	wp_add_inline_style( 'tierhilfe', ':root{' . $css . '}' );
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_nacht_farben', 25 );

/**
 * Schalter Automatisch / Hell / Dunkel im Kopf (nur wenn der Nachtmodus an ist).
 * Ohne JavaScript bleibt der Knopf versteckt, die Seite folgt dann dem Gerät.
 */
function tierhilfe_modus_knopf() {
	if ( ! tierhilfe_wert( 'nachtmodus' ) ) {
		return;
	}
	$texte = array(
		'auto'   => __( 'Display: automatic (device setting)', 'tierhilfe' ),
		'hell'   => __( 'Display: light', 'tierhilfe' ),
		'dunkel' => __( 'Display: dark', 'tierhilfe' ),
	);
	$sym = array(
		'auto'   => '<circle cx="12" cy="12" r="8.5"/><path d="M12 3.5v17" /><path d="M12 3.5a8.5 8.5 0 0 1 0 17z" fill="currentColor"/>',
		'hell'   => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.2M12 19.3v2.2M2.5 12h2.2M19.3 12h2.2M5.3 5.3l1.6 1.6M17.1 17.1l1.6 1.6M5.3 18.7l1.6-1.6M17.1 6.9l1.6-1.6"/>',
		'dunkel' => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
	);
	echo '<button type="button" class="th-modus-knopf" data-modus="auto" hidden aria-label="' . esc_attr( $texte['auto'] ) . '" title="' . esc_attr( $texte['auto'] ) . '" data-texte="' . esc_attr( wp_json_encode( $texte ) ) . '">';
	foreach ( $sym as $name => $pfad ) {
		echo '<svg class="th-symbol th-modus-symbol th-modus-symbol--' . esc_attr( $name ) . '" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $pfad . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- feste Pfade oben.
	}
	echo '</button>';
}

/**
 * Wählt Hell oder Dunkel von Hand: schreibt die Medienbedingungen der Stylesheets um
 * (prefers-color-scheme), merkt sich die Wahl im Browser (localStorage "th-modus").
 * Läuft im Kopf direkt nach den Stilen, damit nichts aufblitzt.
 */
function tierhilfe_modus_skript() {
	if ( ! tierhilfe_wert( 'nachtmodus' ) ) {
		return;
	}
	$js = <<<'JS'
(function(){var K='th-modus',R=/\(\s*prefers-color-scheme\s*:\s*(dark|light)\s*\)/g,O=new WeakMap(),d=document,Z='(min-width:100000px)',A='(min-width:0px)';
function get(){try{var v=localStorage.getItem(K);return v==='hell'||v==='dunkel'?v:'auto'}catch(e){return'auto'}}
function mt(m,v){return v==='auto'?m:m.replace(R,function(a,w){return(v==='dunkel')===(w==='dark')?A:Z})}
function walk(rs,v){for(var i=0;i<rs.length;i++){var x=rs[i];if(x.media&&x.media.mediaText!==undefined){var o=O.get(x);if(o===undefined){o=x.media.mediaText;O.set(x,o)}if(o.indexOf('prefers-color-scheme')>-1){var n=mt(o,v);if(x.media.mediaText!==n)x.media.mediaText=n}}if(x.cssRules&&x.cssRules.length)walk(x.cssRules,v)}}
function an(v){var i,s,r;for(i=0;i<d.styleSheets.length;i++){s=d.styleSheets[i];try{r=s.cssRules}catch(e){continue}if(r)walk(r,v)}
var q=d.querySelectorAll('source[media*="prefers-color-scheme"],source[data-o]');for(i=0;i<q.length;i++){var e=q[i];if(!e.hasAttribute('data-o'))e.setAttribute('data-o',e.getAttribute('media'));e.setAttribute('media',mt(e.getAttribute('data-o'),v))}
var b=d.querySelector('.th-modus-knopf');if(b){var t;try{t=JSON.parse(b.getAttribute('data-texte'))}catch(e){t=null}b.setAttribute('data-modus',v);b.hidden=false;if(t&&t[v]){b.setAttribute('aria-label',t[v]);b.setAttribute('title',t[v])}}
d.documentElement.setAttribute('data-th-modus',v)}
function run(){an(get())}
run();d.addEventListener('DOMContentLoaded',run);window.addEventListener('load',run);
d.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('.th-modus-knopf');if(!b)return;var c=get(),n=c==='auto'?'hell':(c==='hell'?'dunkel':'auto');try{if(n==='auto')localStorage.removeItem(K);else localStorage.setItem(K,n)}catch(x){}an(n)});
})();
JS;
	echo '<script id="th-modus">' . $js . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fester Text.
}
add_action( 'wp_head', 'tierhilfe_modus_skript', 100 );

/**
 * Logo für den Nachtmodus als <picture>: Der Browser lädt nur eines der beiden Bilder.
 *
 * @param string $html Ausgabe von get_custom_logo().
 * @return string
 */
function tierhilfe_nacht_logo( $html ) {
	$bild = tierhilfe_wert( 'nachtmodus' ) ? tierhilfe_wert( 'nacht_logo' ) : 0;
	$url  = $bild ? wp_get_attachment_image_url( $bild, 'full' ) : '';
	if ( ! $url ) {
		return $html;
	}
	$quelle = '<source media="(prefers-color-scheme: dark)" srcset="' . esc_url( $url ) . '">';
	return (string) preg_replace_callback(
		'/<img\b[^>]*>/',
		function ( $treffer ) use ( $quelle ) {
			return '<picture>' . $quelle . $treffer[0] . '</picture>';
		},
		$html,
		1
	);
}
add_filter( 'get_custom_logo', 'tierhilfe_nacht_logo' );

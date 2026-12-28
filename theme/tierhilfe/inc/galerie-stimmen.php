<?php
/**
 * Tierhilfe – Daumen hoch in Fotogalerien (div.abg mit Vergrößerungen div.abg-gross).
 *
 * Besucher können ein Foto mit „Daumen hoch“ bewerten; Fotos mit Daumen rücken in der Galerie nach vorn.
 * Angemeldete mit Recht zum Bearbeiten sehen zusätzlich „Nach vorn“ und „Ausblenden“ je Foto.
 * Gespeichert wird je Seite ein Eintrag (Feld _th_gal): Zähler je Foto, Liste „vorn“, Liste „aus“.
 * Keine Personendaten, keine Kennung, kein Cookie; ein Besucher merkt sich seine Daumen nur im eigenen Browser.
 * Das Skript (galerie/th-galerie.js) steht nur auf Seiten mit Galerie direkt in der Seite: keine zusätzliche Anfrage.
 * Die Reihenfolge kommt als Zahl-Liste mit der Seite; die Seite selbst bleibt unverändert (ohne Skript: alte Reihenfolge).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hat diese Seite eine Galerie mit Vergrößerungen?
 */
function tierhilfe_gal_noetig() {
	static $noetig = null;
	if ( null === $noetig ) {
		$beitrag = is_singular() ? get_post() : null;
		$noetig  = $beitrag && false !== strpos( $beitrag->post_content, 'abg-gross' ) && apply_filters( 'tierhilfe_galerie_stimmen', true );
	}
	return $noetig;
}

/**
 * Gespeicherte Werte einer Seite: array( 'd' => Schlüssel => Zahl, 'v' => Liste, 'w' => Liste ).
 *
 * @param int $id Seiten-ID.
 * @return array
 */
function tierhilfe_gal_daten( $id ) {
	$d = get_post_meta( $id, '_th_gal', true );
	$d = is_array( $d ) ? $d : array();
	return array(
		'd' => isset( $d['d'] ) && is_array( $d['d'] ) ? array_map( 'absint', $d['d'] ) : array(),
		'v' => isset( $d['v'] ) && is_array( $d['v'] ) ? array_values( array_map( 'strval', $d['v'] ) ) : array(),
		'w' => isset( $d['w'] ) && is_array( $d['w'] ) ? array_values( array_map( 'strval', $d['w'] ) ) : array(),
	);
}

/**
 * Wert speichern; leere Einträge fallen weg.
 *
 * @param int   $id Seiten-ID.
 * @param array $d  Werte.
 */
function tierhilfe_gal_speichern( $id, $d ) {
	$d['d'] = array_filter( $d['d'] );
	update_post_meta( $id, '_th_gal', $d );
}

/**
 * Ist das ein Foto-Schlüssel, der auf dieser Seite vorkommt?
 *
 * @param int    $id  Seiten-ID.
 * @param string $key Schlüssel (Dateiname ohne Endung).
 * @return bool
 */
function tierhilfe_gal_gueltig( $id, $key ) {
	$beitrag = get_post( $id );
	return $beitrag && 'publish' === $beitrag->post_status && preg_match( '/^[a-z0-9_-]{3,90}$/', $key ) && false !== strpos( $beitrag->post_content, '/' . $key . '.' );
}

/**
 * Wege der Schnittstelle: Daumen (alle), Sortierung (nur wer die Seite bearbeiten darf).
 */
function tierhilfe_gal_wege() {
	$args = array(
		'p' => array(
			'required'          => true,
			'sanitize_callback' => 'absint',
		),
		'k' => array(
			'required'          => true,
			'sanitize_callback' => 'sanitize_key',
		),
	);
	register_rest_route(
		'th/v1',
		'/daumen',
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'args'                => $args,
			'callback'            => 'tierhilfe_gal_daumen',
		)
	);
	register_rest_route(
		'th/v1',
		'/sortierung',
		array(
			'methods'             => 'POST',
			'permission_callback' => function ( $anfrage ) {
				return current_user_can( 'edit_post', absint( $anfrage['p'] ) );
			},
			'args'                => $args + array(
				'a' => array(
					'required'          => true,
					'validate_callback' => function ( $wert ) {
						return in_array( $wert, array( 'vorn', 'aus', 'normal' ), true );
					},
				),
			),
			'callback'            => 'tierhilfe_gal_sortierung',
		)
	);
}
add_action( 'rest_api_init', 'tierhilfe_gal_wege' );

/**
 * Ein Daumen. Bremse: höchstens 20 je Seite und Minute, damit niemand die Zahlen aufbläht.
 *
 * @param WP_REST_Request $anfrage Anfrage.
 * @return WP_REST_Response|WP_Error
 */
function tierhilfe_gal_daumen( $anfrage ) {
	$id  = (int) $anfrage['p'];
	$key = (string) $anfrage['k'];
	if ( ! tierhilfe_gal_gueltig( $id, $key ) ) {
		return new WP_Error( 'th_ungueltig', 'Unbekanntes Foto.', array( 'status' => 404 ) );
	}
	$bremse = 'th_gal_b_' . $id;
	$anzahl = (int) get_transient( $bremse );
	if ( $anzahl >= 20 ) {
		return new WP_Error( 'th_zu_viele', 'Bitte später noch einmal.', array( 'status' => 429 ) );
	}
	set_transient( $bremse, $anzahl + 1, MINUTE_IN_SECONDS );
	$d               = tierhilfe_gal_daten( $id );
	$d['d'][ $key ]  = ( isset( $d['d'][ $key ] ) ? $d['d'][ $key ] : 0 ) + 1;
	tierhilfe_gal_speichern( $id, $d );
	return rest_ensure_response( array( 'n' => $d['d'][ $key ] ) );
}

/**
 * Nach vorn, ausblenden oder zurück in den Normalzustand. Danach Cloudflare leeren, damit Besucher es bald sehen.
 *
 * @param WP_REST_Request $anfrage Anfrage.
 * @return WP_REST_Response|WP_Error
 */
function tierhilfe_gal_sortierung( $anfrage ) {
	$id  = (int) $anfrage['p'];
	$key = (string) $anfrage['k'];
	if ( ! tierhilfe_gal_gueltig( $id, $key ) ) {
		return new WP_Error( 'th_ungueltig', 'Unbekanntes Foto.', array( 'status' => 404 ) );
	}
	$d      = tierhilfe_gal_daten( $id );
	$d['v'] = array_values( array_diff( $d['v'], array( $key ) ) );
	$d['w'] = array_values( array_diff( $d['w'], array( $key ) ) );
	if ( 'vorn' === $anfrage['a'] ) {
		array_unshift( $d['v'], $key );
	} elseif ( 'aus' === $anfrage['a'] ) {
		$d['w'][] = $key;
	}
	tierhilfe_gal_speichern( $id, $d );
	if ( function_exists( 'tierhilfe_cf_vormerken' ) ) {
		tierhilfe_cf_vormerken( array( get_permalink( $id ) ) );
	}
	return rest_ensure_response( array( 'ok' => true ) );
}

/**
 * Skript und Werte ans Ende der Seite.
 */
function tierhilfe_gal_js() {
	if ( ! tierhilfe_gal_noetig() ) {
		return;
	}
	$id    = get_the_ID();
	$d     = tierhilfe_gal_daten( $id );
	$stern = $d['d'];
	arsort( $stern, SORT_NUMERIC );
	$werte = array(
		'p' => $id,
		'u' => esc_url_raw( rest_url( 'th/v1/' ) ),
		'o' => $d['v'],
		'n' => $stern,
		'w' => $d['w'],
		't' => array(
			__( 'Like this photo', 'tierhilfe' ),
			__( 'To front', 'tierhilfe' ),
			__( 'Hide', 'tierhilfe' ),
			__( 'Show again', 'tierhilfe' ),
			__( 'Saved', 'tierhilfe' ),
		),
	);
	if ( current_user_can( 'edit_post', $id ) ) {
		$werte['a'] = wp_create_nonce( 'wp_rest' );
	}
	$datei = get_template_directory() . '/galerie/th-galerie.js';
	$js    = is_readable( $datei ) ? trim( (string) preg_replace( '#^/\*!.*?\*/#s', '', (string) file_get_contents( $datei ) ) ) : '';
	wp_print_inline_script_tag( 'window.thGal=' . wp_json_encode( $werte ) . ';' . $js, array( 'id' => 'th-galerie' ) );
}
add_action( 'wp_footer', 'tierhilfe_gal_js', 31 );

/**
 * Hat diese Seite oben eine Fotoreihe (div.abg-top)? Sie wird zur Wischreihe: ein Foto ganz, vom nächsten ein Stück.
 */
function tierhilfe_wischen_noetig() {
	static $noetig = null;
	if ( null === $noetig ) {
		$beitrag = is_singular() ? get_post() : null;
		$noetig  = $beitrag && ( false !== strpos( $beitrag->post_content, 'abg-top' ) || false !== strpos( $beitrag->post_content, 'abg-c"' ) ) && apply_filters( 'tierhilfe_foto_wischen', true );
	}
	return $noetig;
}

/**
 * Gestaltung der Wischreihe in den Kopf, damit sie von Anfang an richtig steht (überstimmt die Gitter-Angabe in der Seite).
 */
function tierhilfe_wischen_css() {
	if ( ! tierhilfe_wischen_noetig() ) {
		return;
	}
	echo '<style id="th-wischen">.abg .abg-top{display:flex;gap:12px;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:thin;overscroll-behavior-x:contain;margin:1em 0 1.6em;padding-bottom:6px}.abg .abg-top>.abg-i{flex:0 0 84%;scroll-snap-align:start}@media(min-width:700px){.abg .abg-top>.abg-i{flex-basis:62%}}.th-wi{position:relative}.th-wi__p{position:absolute;top:calc(50% - 20px);width:40px;height:40px;padding:0;border:0;border-radius:50%;background:rgba(0,0,0,.6);color:#fff;font-size:26px;line-height:1;cursor:pointer;z-index:2}.th-wi__z{left:8px}.th-wi__v{right:8px}@media(hover:none){.th-wi__p{display:none}}.abg .abg-klein .abg-c{display:none}.abg .abg-i .abg-c{right:8px;bottom:8px;width:22px;height:22px;max-width:22px;padding:0;font-size:0;line-height:22px;text-align:center;background:rgba(0,0,0,.4);border-radius:11px}.abg .abg-c::before{content:"\\00a9";font-size:12px}@media(hover:hover){.abg .abg-i:hover .abg-c{width:auto;max-width:92%;height:auto;padding:2px 8px;font-size:11px;line-height:1.35;background:rgba(0,0,0,.62)}.abg .abg-i:hover .abg-c::before{content:none}}</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
}
add_action( 'wp_head', 'tierhilfe_wischen_css', 30 );

/**
 * Pfeile für Maus und Tastatur; am Handy wischt man.
 */
function tierhilfe_wischen_js() {
	if ( ! tierhilfe_wischen_noetig() ) {
		return;
	}
	$texte = wp_json_encode( array( __( 'Previous photo', 'tierhilfe' ), __( 'Next photo', 'tierhilfe' ) ) );
	$js    = '(function(T){document.querySelectorAll(".abg .abg-top").forEach(function(t){if(t.children.length<2)return;var w=document.createElement("div");w.className="th-wi";t.parentNode.insertBefore(w,t);w.appendChild(t);function b(c,l,d){var e=document.createElement("button");e.type="button";e.className="th-wi__p th-wi__"+c;e.setAttribute("aria-label",l);e.textContent=d>0?"\u203a":"\u2039";e.onclick=function(){t.scrollBy({left:d*t.clientWidth*.8,behavior:"smooth"})};w.appendChild(e);return e}var z=b("z",T[0],-1),v=b("v",T[1],1);function up(){z.hidden=t.scrollLeft<4;v.hidden=t.scrollLeft+t.clientWidth>=t.scrollWidth-4}t.addEventListener("scroll",up,{passive:true});up()})})(' . $texte . ');';
	wp_print_inline_script_tag( $js, array( 'id' => 'th-wischen' ) );
}
add_action( 'wp_footer', 'tierhilfe_wischen_js', 31 );

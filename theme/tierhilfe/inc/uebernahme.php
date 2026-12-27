<?php
/**
 * Tierhilfe – Aufgaben, die früher einzelne Code-Snippets je Website erledigt haben (ab beta.167).
 *
 * 1. Weiterlesen-Karten schweben beim Scrollen einmal herein (Schalter „weiterlesen_bewegung“).
 * 2. Kommentarformular über den Kommentaren (Schalter „kommentarform_oben“).
 * 3. Knöpfe in der Leitfarbe statt im festen Grün (Schalter „knopf_leitfarbe“), z. B. Rattenhilfe in Rot.
 * 4. Reste der alten Kopf- und Fußgestaltung dreier Websites (css/altstil-*.css), auf wirksame Regeln gekürzt.
 *
 * Alles verträgt sich mit noch laufenden alten Snippets.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'body_class',
	static function ( $klassen ) {
		if ( tierhilfe_wert( 'kommentarform_oben' ) ) {
			$klassen[] = 'th-form-oben';
		}
		if ( tierhilfe_wert( 'knopf_leitfarbe' ) ) {
			$klassen[] = 'th-knopf-leit';
		}
		return $klassen;
	}
);

/** Reste der alten Gestaltung: an derselben Stelle im Kopf wie früher das Snippet, damit die Reihenfolge gleich bleibt. */
add_action(
	'wp_head',
	static function () {
		$dateien = array( 'schneckenhilfe.de' => array( 'fusskarte', 'schnecke' ), 'federhilfe.de' => array( 'fusskarte' ), 'zeckenhilfe.de' => array( 'fusskarte' ) );
		$host    = tierhilfe_host();
		if ( ! isset( $dateien[ $host ] ) ) {
			return;
		}
		$css = '';
		foreach ( $dateien[ $host ] as $name ) {
			$pfad = get_template_directory() . '/css/altstil-' . $name . '.css';
			$css .= is_readable( $pfad ) ? preg_replace( '~/\*.*?\*/\s*~s', '', (string) file_get_contents( $pfad ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		echo '<style id="th-altstil">' . str_replace( "\n", '', $css ) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- eigene Dateien.
	},
	100
);

/** Weiterlesen-Karten schweben einmal herein. Ohne JavaScript und bei „Bewegung reduzieren“ sind sie einfach da. */
add_action(
	'wp_footer',
	static function () {
		$an = tierhilfe_bausteine();
		if ( empty( $an['weiterlesen'] ) || ! tierhilfe_wert( 'weiterlesen_bewegung' ) ) {
			return;
		}
		?>
<style>.th-ein-aus{opacity:0;translate:0 56px}.th-ein-an{opacity:1;translate:0 0;transition:opacity .8s ease var(--th-ein,0s),translate .8s cubic-bezier(.2,.8,.2,1) var(--th-ein,0s)}@media print{.th-ein-aus{opacity:1;translate:none}}</style>
<script>
(function(){function s(){if(!window.IntersectionObserver||matchMedia("(prefers-reduced-motion:reduce)").matches)return;
if([].some.call(document.scripts,function(x){return x.textContent.indexOf('"bw-'+'aus"')>-1}))return;
var a=[].slice.call(document.querySelectorAll("aside.ab1wl li"));if(!a.length)return;
var o=new IntersectionObserver(function(e){var n=0;e.forEach(function(x){if(!x.isIntersecting)return;var l=x.target;o.unobserve(l);l.style.setProperty("--th-ein",(n++*.18)+"s");l.classList.remove("th-ein-aus");l.classList.add("th-ein-an")})},{rootMargin:"0px 0px -8% 0px"});
a.forEach(function(l){var r=l.getBoundingClientRect();if(r.height&&r.top<innerHeight)return;l.classList.add("th-ein-aus");o.observe(l)})}
if(document.readyState==="complete")s();else addEventListener("load",s)})();
</script>
		<?php
	},
	90
);

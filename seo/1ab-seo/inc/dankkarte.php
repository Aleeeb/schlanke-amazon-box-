<?php
/**
 * Dank-Karte (dk-danke) am Artikelende. Ab 0.22.0 hier statt in einem Code-Snippet je Website.
 *
 * Ersetzt den alten Schlusstext in den Artikeln (Konsum-Hinweis, Frage, Gruß) beim Anzeigen durch die Karte; die Artikel selbst bleiben unverändert.
 * Läuft das alte Snippet noch (Funktion dk_karte_html), bleibt dieses Modul stumm: es gibt nie zwei Karten.
 * Ausschalten: Einstellungen, Haken „Dank-Karte am Artikelende“. Texte je Website stehen in ab_seo_dk_texte(); Option ab_seo_dankkarte_texte überschreibt einzelne.
 * Symbol Hand mit Herz: Lucide (lucide.dev), ISC-Lizenz.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Texte und Farben der Karte für diese Website. Leeres Array = keine Karte. */
function ab_seo_dk_texte() {
	static $merk = null;
	if ( null !== $merk ) {
		return $merk;
	}
	$de = array(
		'label' => 'Zum Schluss', 'ueber' => 'Danke', 'titel' => 'Schön, dass es Dich gibt.',
		'text' => 'Diese Seite lebt von Menschen wie Dir. Von Deinen Fragen und Erfahrungen, vom Weitersagen und von jeder Unterstützung. Dafür sage ich von Herzen Danke.',
		'frage' => 'Hast Du gefunden, was Du gesucht hast?',
		'frage_text' => 'Wenn nicht: Schreib mir einen Kommentar. Und wenn Du eigene Erfahrungen mit dem Thema gemacht hast, teile sie gern, davon profitieren auch andere.',
		'kommentar' => 'Kommentar schreiben', 'teil_kopf' => 'Du teilst',
		'teil_text' => 'Erzähl Freunden davon oder verlinke den Artikel in Foren und auf Deiner Seite. So findet er die, die ihn brauchen.',
		'unt_kopf' => 'Du unterstützt',
		'unt_text' => 'Ein guter Stern, ein Daumen nach oben oder eine Bestellung über meine Links hält die Seite am Leben. Hier steht, wie das genau funktioniert.',
		'unt_knopf' => 'Mehr zur Unterstützung', 'unt_pfad' => '/transparenz-unterstuetzung/', 'schluss' => 'Von Herzen: Danke an Dich.',
		'konsum_kopf' => 'Achtsamer Konsum:', 'konsum' => '', 'mail' => 'E-Mail', 'gruss' => '', 'bild' => '',
		'konsum_re' => 'Achtsamer Konsum', 'frage_re' => 'Hast [Dd]u gefunden|Haben Sie gefunden', 'farbe' => 'rot', 'anhaengen' => false, 'nur_kasten' => false, 'zusatz_css' => '',
	);
	$seiten = array(
		'schneckenhilfe.de' => array(
			'teil_kopf' => 'Danke fürs Teilen', 'teil_text' => 'Vielleicht kennst Du jemanden, dem diese Infos helfen. Erzähl davon oder verlinke den Artikel, so findet er die, die ihn brauchen.',
			'konsum' => 'Bitte kaufe nur, was Du und Dein Garten wirklich brauchen.', 'bild' => 'https://zeckenhilfe.de/wp-content/uploads/2021/05/Danke.jpeg', 'nur_kasten' => true, 'zusatz_css' => 'dankkarte-schnecke.css',
		),
		'federhilfe.de' => array( 'konsum' => 'Kaufe bitte nur, was Dir oder der Natur wirklich guttut.', 'frage_re' => 'Hat [Dd]ir dieser Artikel|Hast [Dd]u gefunden', 'farbe' => 'blau' ),
		'zeckenhilfe.de' => array( 'konsum' => 'Bitte kaufe nur, was Du oder Deine Tiere wirklich brauchen.' ),
		'maulwurfhilfe.de' => array( 'konsum' => 'Bitte kaufe nur das, was für Dich und Deinen Garten wirklich wichtig ist.', 'gruss' => 'Viel Erfolg und Freude im Garten wünscht, Alex', 'frage_re' => 'Hast [Dd]u gefunden' ),
		'hilftachtsam.de' => array( 'konsum' => 'Bitte kaufe nur, was Du wirklich brauchst.', 'unt_pfad' => '/hilftachtsam-unterstuetzen-achtsam-einkaufen-gutes-tun/', 'farbe' => 'blau' ),
		'slughelp.com' => array(
			'label' => 'In closing', 'ueber' => 'Thank you', 'titel' => 'I am so glad you are here.',
			'text' => 'This site lives on people like you: your questions and experiences, word of mouth and every bit of support. Thank you from the bottom of my heart.',
			'frage' => 'Did you find what you were looking for?', 'frage_text' => 'If not, leave a comment. And if you have your own experience with this topic, please share it, others will benefit too.',
			'kommentar' => 'Write a comment', 'teil_kopf' => 'You share', 'teil_text' => 'Tell friends about it or link the article in forums and on your own site. That is how it reaches the people who need it.',
			'unt_pfad' => '', 'schluss' => 'Thank you, from the heart.', 'konsum_kopf' => 'Mindful consumption:', 'konsum' => 'Please only buy what you or your garden really need.',
			'mail' => 'Email', 'konsum_re' => 'Mindful consumption', 'frage_re' => 'Did you find', 'farbe' => 'gruen', 'anhaengen' => true,
		),
		'ayuda-babosas.com' => array(
			'label' => 'Para terminar', 'ueber' => 'Gracias', 'titel' => 'Qué alegría que estés aquí.',
			'text' => 'Este sitio vive gracias a personas como tú: tus preguntas y experiencias, el boca a boca y cada gesto de apoyo. Te doy las gracias de corazón.',
			'frage' => '¿Encontraste lo que buscabas?', 'frage_text' => 'Si no, deja un comentario. Y si tienes experiencia propia con este tema, compártela: otros lectores se beneficiarán.',
			'kommentar' => 'Escribir un comentario', 'teil_kopf' => 'Compartes', 'teil_text' => 'Cuéntaselo a tus amigos o enlaza el artículo en foros y en tu sitio. Así llega a quienes lo necesitan.',
			'unt_kopf' => 'Apoyas', 'unt_text' => 'Una buena valoración, un pulgar arriba o un pedido a través de mis enlaces mantiene vivo este sitio. Aquí explico cómo funciona.',
			'unt_knopf' => 'Más sobre el apoyo', 'unt_pfad' => '/transparencia-y-apoyo/', 'schluss' => 'Gracias de corazón.', 'konsum_kopf' => 'Compra con plena conciencia:', 'konsum' => 'compra solo lo que tú o tu jardín realmente necesitan.',
			'mail' => 'Correo', 'konsum_re' => 'Compre con plena', 'frage_re' => '¿Encontraste', 'farbe' => 'gruen', 'anhaengen' => true,
		),
		'aide-limaces.info' => array(
			'label' => 'Pour finir', 'ueber' => 'Merci', 'titel' => 'Je suis si heureux que vous soyez là.',
			'text' => 'Ce site vit grâce à des personnes comme vous : vos questions et vos expériences, le bouche-à-oreille et chaque geste de soutien. Je vous remercie de tout cœur.',
			'frage' => 'Avez-vous trouvé ce que vous cherchiez ?', 'frage_text' => 'Sinon, laissez un commentaire. Et si vous avez vous-même de l’expérience sur ce sujet, partagez-la : cela aidera d’autres lecteurs.',
			'kommentar' => 'Écrire un commentaire', 'teil_kopf' => 'Vous partagez', 'teil_text' => 'Parlez-en à vos amis ou faites un lien depuis votre site ou un forum. Ainsi, l’article trouve ceux qui en ont besoin.',
			'unt_kopf' => 'Vous soutenez', 'unt_text' => 'Une bonne note, un pouce levé ou une commande via mes liens font vivre ce site. J’explique ici comment cela fonctionne.',
			'unt_knopf' => 'Transparence et soutien', 'unt_pfad' => '/transparence-et-soutien/', 'schluss' => 'Merci de tout cœur.', 'konsum_kopf' => 'Faites vos achats en pleine conscience :', 'konsum' => 'N’achetez que ce dont vous ou votre jardin a réellement besoin.',
			'mail' => 'E-mail', 'konsum_re' => 'Faites vos achats', 'frage_re' => 'Avez-vous trouvé', 'farbe' => 'gruen', 'anhaengen' => true,
		),
	);
	$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	$eigen = array_filter( (array) get_option( 'ab_seo_dankkarte_texte', array() ), 'is_string' );
	if ( ! isset( $seiten[ $host ] ) && ! $eigen ) {
		$merk = array();
		return $merk;
	}
	$merk = array_merge( $de, isset( $seiten[ $host ] ) ? $seiten[ $host ] : array(), array_intersect_key( $eigen, $de ) );
	return $merk;
}

/** Soll dieses Modul die Karte zeigen? Nein, wenn ausgeschaltet, ohne Texte oder solange das alte Snippet läuft. */
function ab_seo_dk_an() {
	return '0' !== (string) get_option( 'ab_seo_dankkarte', '1' ) && ! function_exists( 'dk_karte_html' ) && array() !== ab_seo_dk_texte();
}

/** HTML der Karte. */
function ab_seo_dk_html( $c, $url, $title, $thumb ) {
	$e = function ( $s ) { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' ); };
	$u = rawurlencode( $url ); $t = rawurlencode( $title );
	$share = array(
		'wa' => array( 'WhatsApp', 'https://wa.me/?text=' . $t . '%20' . $u ),
		'fb' => array( 'Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . $u ),
		'pi' => array( 'Pinterest', 'https://www.pinterest.com/pin/create/button/?url=' . $u . ( $thumb ? '&media=' . rawurlencode( $thumb ) : '' ) . '&description=' . $t ),
		'ml' => array( $c['mail'], 'mailto:?subject=' . $t . '&body=' . $u ),
	);
	$logo = array(
		'wa' => '<svg viewBox="0 0 24 24"><path d="M12 2.5a9.400 9.400 0 0 0-8 14.300L2.700 21.400l4.700-1.200A9.400 9.400 0 1 0 12 2.500zm0 1.700a7.700 7.700 0 1 1-3.900 14.300l-.3-.2-2.700.7.700-2.600-.2-.3A7.700 7.700 0 0 1 12 4.200zM8.700 7.800c-.2 0-.5.100-.7.400-.3.300-.9.900-.9 2.100s.9 2.400 1 2.600c.1.200 1.800 2.800 4.400 3.800 2.100.8 2.600.7 3 .6.500-.1 1.500-.6 1.700-1.200.2-.6.200-1.100.2-1.200-.1-.1-.2-.2-.5-.3l-1.600-.8c-.2-.1-.4-.1-.5.100l-.7.900c-.1.200-.3.200-.5.100-.3-.1-1-.4-1.900-1.200-.7-.6-1.200-1.400-1.300-1.700-.1-.2 0-.4.100-.5l.4-.5c.1-.1.1-.3.200-.4 0-.1 0-.3 0-.4l-.7-1.700c-.2-.5-.4-.4-.5-.4z"/></svg>',
		'fb' => '<svg viewBox="0 0 24 24"><path d="M13.500 21.500v-8h2.700l.4-3.200h-3.100V8.300c0-.9.300-1.500 1.600-1.500h1.700V3.900c-.3 0-1.300-.1-2.400-.1-2.400 0-4 1.500-4 4.100v2.400H7.700v3.200h2.700v8z"/></svg>',
		'pi' => '<svg viewBox="0 0 24 24"><path d="M12 2.300a9.700 9.700 0 0 0-3.500 18.800c-.1-.8-.2-2 0-2.800l1.100-4.700s-.3-.6-.3-1.400c0-1.300.8-2.300 1.700-2.300.8 0 1.200.6 1.200 1.300 0 .8-.5 2-.8 3.100-.2.900.5 1.700 1.400 1.700 1.700 0 3-1.800 3-4.300 0-2.300-1.600-3.900-4-3.900-2.700 0-4.300 2-4.300 4.100 0 .8.300 1.700.7 2.200.1.100.1.200.1.300l-.3 1.100c0 .2-.1.200-.3.100-1.200-.6-2-2.400-2-3.800 0-3.100 2.200-5.900 6.400-5.900 3.400 0 6 2.400 6 5.600 0 3.300-2.100 6-5.100 6-1 0-1.900-.5-2.200-1.100l-.6 2.300c-.2.800-.8 1.900-1.200 2.500A9.700 9.700 0 1 0 12 2.300z"/></svg>',
		'ml' => '<svg viewBox="0 0 24 24"><path d="M3.500 5.500h17a1.500 1.500 0 0 1 1.500 1.500v10a1.500 1.500 0 0 1-1.500 1.500h-17A1.500 1.500 0 0 1 2 17V7a1.500 1.500 0 0 1 1.500-1.500zm.5 2v.2l8 5.300 8-5.300v-.2zm16 2.600l-7.600 5a.8.8 0 0 1-.8 0L4 10.100V17h16z"/></svg>'
	);
	$ico = array(
		'herz' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M11 14h2a2 2 0 0 0 0-4h-3c-.6 0-1.1.2-1.4.6L3 16"/><path d="m14.45 13.39 5.05-4.694C20.196 8 21 6.85 21 5.75a2.75 2.75 0 0 0-4.797-1.837.276.276 0 0 1-.406 0A2.75 2.75 0 0 0 11 5.75c0 1.2.802 2.248 1.5 2.946L16 11.95"/><path d="m2 15 6 6"/><path d="m7 20 1.6-1.4c.3-.4.8-.6 1.4-.6h4c1.1 0 2.1-.4 2.8-1.2l4.6-4.4a1 1 0 0 0-2.75-2.91"/></svg>',
		'sprech' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v11H9l-5 4z"/></svg>',
		'teilen' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="12" r="2.500"/><circle cx="18" cy="6" r="2.500"/><circle cx="18" cy="18" r="2.500"/><path d="M8.300 10.900l7.400-3.800M8.300 13.100l7.400 3.800"/></svg>',
		'stern' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.500l2.700 5.500 6 .9-4.400 4.200 1 6-5.300-2.800-5.300 2.800 1-6L3.300 9.900l6-.9z"/></svg>'
	);
	$h = '<section class="dk-danke" aria-label="' . $e( $c['label'] ) . '"><!-- sh-danke -->';
	$h .= '<p class="dk-konsum"><span class="dk-konsum-blatt" aria-hidden="true">🌿</span><span><strong>' . $e( $c['konsum_kopf'] ) . '</strong> ' . $e( $c['konsum'] ) . '</span></p>';
	$h .= '<div class="dk-kopf"><span class="dk-herz" aria-hidden="true">' . $ico['herz'] . '</span><p class="dk-ueber">' . $e( $c['ueber'] ) . '</p><p class="dk-titel">' . $e( $c['titel'] ) . '</p><p class="dk-text">' . $e( $c['text'] ) . '</p></div>';
	$h .= '<div class="dk-drei">';
	$h .= '<div class="dk-eins"><span class="dk-ico" aria-hidden="true">' . $ico['sprech'] . '</span><div><strong>' . $e( $c['frage'] ) . '</strong><span>' . $e( $c['frage_text'] ) . '</span></div><div class="dk-tat"><a class="dk-knopf" href="#respond">' . $e( $c['kommentar'] ) . '</a></div></div>';
	$h .= '<div class="dk-eins"><span class="dk-ico" aria-hidden="true">' . $ico['teilen'] . '</span><div><strong>' . $e( $c['teil_kopf'] ) . '</strong><span>' . $e( $c['teil_text'] ) . '</span></div><div class="dk-teilen">';
	foreach ( $share as $k => $s ) {
		$mail = ( 0 === strpos( $s[1], 'mailto:' ) );
		$h .= '<a class="dk-teil ' . $k . '" href="' . $e( $s[1] ) . '"' . ( $mail ? '' : ' target="_blank" rel="noopener nofollow"' ) . '>' . $logo[ $k ] . '<span>' . $e( $s[0] ) . '</span></a>';
	}
	$h .= '</div></div>';
	if ( '' !== (string) $c['unt_pfad'] ) {
		$h .= '<div class="dk-eins"><span class="dk-ico" aria-hidden="true">' . $ico['stern'] . '</span><div><strong>' . $e( $c['unt_kopf'] ) . '</strong><span>' . $e( $c['unt_text'] ) . '</span></div><div class="dk-tat"><a class="dk-knopf sanft" href="' . $e( home_url( $c['unt_pfad'] ) ) . '">' . $e( $c['unt_knopf'] ) . '</a></div></div>';
	}
	$h .= '</div>';
	$h .= '<p class="dk-schluss">' . $e( $c['schluss'] ) . '</p>';
	if ( '' !== $c['gruss'] ) {
		$h .= '<p class="dk-gruss">' . $e( $c['gruss'] ) . '</p>';
	}
	if ( '' !== $c['bild'] ) {
		$h .= '<img class="dk-bild" src="' . $e( $c['bild'] ) . '" alt="' . $e( $c['ueber'] ) . '" loading="lazy">';
	}
	$h .= '</section>';
	return $h;
}

/** Alten Schlusstext durch die Karte ersetzen; ohne alten Text je nach Website anhängen oder nichts tun. */
function ab_seo_dk_ersetzen( $inhalt, $c, $neu ) {
	if ( $c['nur_kasten'] ) {
		$re = '#<section[^>]*class="sh-danke"[^>]*>.*?</section>#su';
	} else {
		$p     = '(?:[^<]|<(?:span|em|strong|br)\b[^>]*>|</(?:span|em|strong)>)*';
		$hr    = '<hr\s*/?>\s*';
		$pk    = '<p(?:\s[^>]*)?>' . $p . '</p>\s*';
		$kons  = '(?:' . $hr . '(?:<p(?:\s[^>]*)?>(?:&nbsp;|\s)*</p>\s*)?<p(?:\s[^>]*)?>[^<]*(?:' . $c['konsum_re'] . ')' . $p . '</p>\s*)?';
		$frage = $hr . '<p(?:\s[^>]*)?>(?:<span[^>]*>)?\s*(?:' . $c['frage_re'] . ')' . $p . '</p>\s*';
		$re    = '#' . $kons . $frage . '(?:(?:<hr\s*/?>|' . $pk . ')\s*)*#u';
	}
	$aus = preg_replace_callback(
		$re,
		static function () use ( $neu ) {
			return "\n" . $neu . "\n";
		},
		$inhalt,
		1,
		$n
	);
	if ( $n && null !== $aus ) {
		return $aus;
	}
	return $c['anhaengen'] && is_singular( 'post' ) ? $inhalt . "\n" . $neu : $inhalt;
}

add_filter(
	'the_content',
	static function ( $inhalt ) {
		if ( ! is_singular( array( 'post', 'page' ) ) || ! in_the_loop() || ! is_main_query() || ! ab_seo_dk_an() || false !== strpos( $inhalt, 'class="dk-danke"' ) ) {
			return $inhalt;
		}
		$c = ab_seo_dk_texte();
		return ab_seo_dk_ersetzen( $inhalt, $c, ab_seo_dk_html( $c, get_permalink(), wp_strip_all_tags( get_the_title() ), get_the_post_thumbnail_url( null, 'large' ) ) );
	},
	20
);

/** Gestaltung im Kopf (gleiche Kennung und Stelle wie früher das Snippet, damit Theme und Zusatz-CSS unverändert greifen). */
add_action(
	'wp_head',
	static function () {
		if ( ! is_singular( array( 'post', 'page' ) ) || ! ab_seo_dk_an() ) {
			return;
		}
		$c   = ab_seo_dk_texte();
		$css = (string) file_get_contents( AB_SEO_DIR . 'assets/dankkarte.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$farben = array(
			'blau'  => '.dk-danke{--dk-a:#1e73be;--dk-a-h:#175d9a;--dk-a-t:#e3eefa;--dk-kopf:#10345a;--dk-kopfgrund:linear-gradient(160deg,#ecf3fa 0,#eef3f6 55%,#fdf3dc 100%);--dk-schatten:0 1px 2px rgba(20,30,45,.06),0 14px 34px rgba(20,30,45,.09)}.dk-herz{box-shadow:0 2px 8px rgba(20,30,45,.1)}',
			'gruen' => '.dk-danke{--dk-a:#2c7a4b;--dk-a-h:#236340;--dk-a-t:#e3f1e8;--dk-kopf:#18361f;--dk-kopfgrund:linear-gradient(160deg,#eef6f0 0,#f1f6ea 55%,#fdf3dc 100%);--dk-schatten:0 1px 2px rgba(20,40,28,.06),0 14px 34px rgba(20,40,28,.09)}.dk-herz{box-shadow:0 2px 8px rgba(20,40,28,.1)}'
				. '@media(prefers-color-scheme:dark){.dk-danke{--dk-a:#2d7d4f;--dk-a-h:#37925e;--dk-a-t:#223329;--dk-b:#2f6fb8;--dk-b-t:#202b39;--dk-c:#b8650f;--dk-c-t:#33291c;--dk-flaeche:#1c2120;--dk-linie:#363e3a;--dk-text:#d6d9d5;--dk-leise:#a9b0ab;--dk-kopf:#eef1ed;--dk-kopfgrund:linear-gradient(160deg,#1f2b24 0,#222b22 55%,#2f2a1d 100%);--dk-zeile:#252b28;--dk-schatten:0 12px 32px rgba(0,0,0,.35)}.dk-ueber,.dk-schluss{color:#86d4a5}.dk-herz{background:#2c3a32;color:#86d4a5;box-shadow:none}.dk-ico{color:#86d4a5}.dk-danke a.dk-knopf.sanft{color:#86d4a5!important}}',
		);
		$css .= isset( $farben[ $c['farbe'] ] ) ? $farben[ $c['farbe'] ] : '';
		if ( '' !== $c['gruss'] ) {
			$css .= '.dk-gruss{margin:0!important;padding:2px 24px 24px;font-size:17.1px;color:var(--dk-leise)}';
		}
		if ( 'dankkarte-schnecke.css' === $c['zusatz_css'] ) {
			$css .= (string) file_get_contents( AB_SEO_DIR . 'assets/dankkarte-schnecke.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		echo '<style id="dank-karte">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- eigene Dateien.
	},
	99
);

/** Sanftes Einblenden beim Scrollen. */
add_action(
	'wp_footer',
	static function () {
		if ( ! is_singular( array( 'post', 'page' ) ) || ! ab_seo_dk_an() ) {
			return;
		}
		echo '<script>(function(){if(!("IntersectionObserver"in window)||matchMedia("(prefers-reduced-motion:reduce)").matches)return;var k=document.querySelector(".dk-danke");if(!k)return;document.documentElement.classList.add("dk-js");var o=new IntersectionObserver(function(a){a.forEach(function(e){if(e.isIntersecting){e.target.classList.add("dk-da");o.unobserve(e.target);}});},{rootMargin:"0px 0px -12% 0px"});k.querySelectorAll(".dk-kopf,.dk-eins,.dk-schluss").forEach(function(x){o.observe(x);});})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fester Text.
	},
	99
);

<?php
/**
 * Prüfungen für alles, was eine Verbindung mit „Alles verwalten“ schreibt.
 * Grundsatz: Was schon dasteht, darf bleiben. Neues darf kein Skript und kein fremdes Geld oder Ziel hineinbringen.
 *
 * @package AB_ANB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Die eigenen Seiten: Weiterleitungen, Menüs und Einstellungen dürfen dorthin zeigen. */
const AB_ANB_EIGENE = array( 'schneckenhilfe.de', 'federhilfe.de', 'zeckenhilfe.de', 'maulwurfhilfe.de', 'hilftachtsam.de', 'rattenhilfe.net', 'slughelp.com', 'ayuda-babosas.com', 'aide-limaces.info' );

/** Bekannte fremde Ziele für Menüs, Widgets und Einstellungen. */
const AB_ANB_BEKANNT = array( 'amazon.de', 'amazon.com', 'amazon.fr', 'amazon.es', 'amazon.co.uk', 'amazon.it', 'amazon.nl', 'amazon.se', 'amazon.pl', 'amazon.ca', 'amzn.to', 'ebay.de', 'ebay.com', 'ebay.fr', 'ebay.es', 'ebay.co.uk', 'ebay.it', 'etsy.com', 'youtube.com', 'youtube-nocookie.com', 'youtu.be', 'vimeo.com', 'wikipedia.org', 'wikimedia.org', 'inaturalist.org', 'instagram.com', 'facebook.com', 'pinterest.com', 'pinterest.de', 'tiktok.com' );

/** Gehört der Rechnername zu einer der Adressen (auch als Unterdomain)? */
function ab_anb_host_in( $host, array $liste ) {
	$host = strtolower( rtrim( (string) $host, '.' ) );
	foreach ( $liste as $d ) {
		if ( $host === $d || substr( $host, -strlen( $d ) - 1 ) === '.' . $d ) {
			return true;
		}
	}
	return false;
}

/** Alle Rechnernamen in einem Text (https://…, //…). */
function ab_anb_hosts( $text ) {
	preg_match_all( '~(?:\b(?:https?|ftp):)?(?:\\\\?/){2}((?:[^\s"\'<>()/\\\\?#@]*@)?[^\s"\'<>()/\\\\?#:,;]+\.[^\s"\'<>()/\\\\?#:,;]+)~iu', (string) $text, $m );
	return array_unique( array_map( static function ( $h ) { $h = strtolower( $h ); $p = strrpos( $h, '@' ); return false === $p ? $h : substr( $h, $p + 1 ); }, $m[1] ) );
}

/** Neue Ziele, die weder schon dastanden noch bekannt sind. @return true|WP_Error */
function ab_anb_ziele_pruefen( $neu, $alt ) {
	$bekannt = array_merge( AB_ANB_EIGENE, AB_ANB_BEKANNT, array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) );
	foreach ( array_diff( ab_anb_hosts( $neu ), ab_anb_hosts( $alt ) ) as $h ) {
		if ( ! ab_anb_host_in( $h, $bekannt ) ) {
			return new WP_Error( 'ziel', 'Neues fremdes Ziel „' . $h . '“ ist hier nicht erlaubt. Ein Mensch kann es in WordPress selbst eintragen.' );
		}
	}
	return true;
}

/** Partner-Kennungen (Amazon tag=, eBay campid=) in Links. */
function ab_anb_kennungen( $text ) {
	preg_match_all( '~[?&;](?:tag|campid)=([A-Za-z0-9_-]+)~i', rawurldecode( html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5 ) ), $m );
	return array_unique( $m[1] );
}

/** Keine fremde Partner-Kennung: neu nur, was auf der Seite schon eingestellt ist. @return true|WP_Error */
function ab_anb_partner_pruefen( $neu, $alt ) {
	// Kurzlinks verbergen, wessen Kennung darin steckt.
	foreach ( array( 'amzn.to/', 'amzn.eu/', 'a.co/d/', 'ebay.us/' ) as $kurz ) {
		preg_match_all( '~(?<![\w.-])' . preg_quote( $kurz, '~' ) . '[A-Za-z0-9/_-]+~i', (string) $neu, $n );
		foreach ( $n[0] as $link ) {
			if ( false === strpos( (string) $alt, $link ) ) {
				return new WP_Error( 'partner', 'Neue Kurzlinks (' . $kurz . ') sind nicht erlaubt, weil man ihr Ziel nicht sieht. Bitte den vollen Link nehmen.' );
			}
		}
	}
	$neue = array_diff( ab_anb_kennungen( $neu ), ab_anb_kennungen( $alt ) );
	if ( ! $neue ) {
		return true;
	}
	$eigene = '';
	foreach ( array( 'sab_tags', 'sab_tags_extra', 'sab_ebay_ids' ) as $o ) {
		$eigene .= ' ' . wp_json_encode( get_option( $o, '' ) );
	}
	foreach ( $neue as $k ) {
		if ( ! preg_match( '~(?<![A-Za-z0-9_-])' . preg_quote( $k, '~' ) . '(?![A-Za-z0-9_-])~', $eigene ) ) {
			return new WP_Error( 'partner', 'Unbekannte Partner-Kennung „' . $k . '“ im Link. Nur die auf dieser Seite eingestellten sind erlaubt.' );
		}
	}
	return true;
}

/** Welche Tags und Attribute dürfen neu dazukommen. */
function ab_anb_erlaubte_tags() {
	$e            = wp_kses_allowed_html( 'post' );
	$e['iframe']  = array_fill_keys( array( 'src', 'width', 'height', 'title', 'loading', 'allowfullscreen', 'frameborder', 'class', 'referrerpolicy' ), true );
	$e['picture'] = array_fill_keys( array( 'class', 'id' ), true );
	$e['source']  = array_fill_keys( array( 'srcset', 'sizes', 'media', 'type', 'width', 'height' ), true );
	return $e;
}

/** Alle öffnenden Tags mit ihren Attributen. */
function ab_anb_marken( $html ) {
	$l = array();
	$p = new WP_HTML_Tag_Processor( (string) $html );
	while ( $p->next_tag() ) {
		$a = array();
		foreach ( (array) $p->get_attribute_names_with_prefix( '' ) as $n ) {
			$a[ $n ] = $p->get_attribute( $n );
		}
		ksort( $a );
		$l[] = array( strtolower( $p->get_tag() ), $a );
	}
	return $l;
}

/** Endet der Text mitten in einem Tag, Kommentar oder rohen Element? Dann würde der Rest der Seite mitgelesen. */
function ab_anb_offen_am_ende( $html ) {
	$p = new WP_HTML_Tag_Processor( (string) $html );
	while ( $p->next_token() ) {
		continue;
	}
	return $p->paused_at_incomplete_token();
}

/** Besteht ein einzelnes neues Tag die Prüfung unverändert? */
function ab_anb_marke_ok( $tag, array $attr, array $erlaubt ) {
	if ( ! isset( $erlaubt[ $tag ] ) ) {
		return false;
	}
	if ( 'iframe' === $tag && ! ( isset( $attr['src'] ) && is_string( $attr['src'] ) && ab_anb_iframe_ok( $attr['src'] ) ) ) {
		return false;
	}
	// Kein „<“ in Werten: In noscript liest der Browser anders als diese Prüfung, ein Wert könnte dort zum Tag werden.
	if ( false !== strpos( implode( '', array_filter( $attr, 'is_string' ) ), '<' ) ) {
		return false;
	}
	$html = '<' . $tag;
	foreach ( $attr as $n => $w ) {
		$html .= ' ' . $n . ( true === $w ? '' : '="' . htmlspecialchars( (string) $w, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '"' );
	}
	// Diese Elemente lesen ihren Inhalt als Text: ohne Ende-Tag erkennt der Leser sie nicht.
	$ende = in_array( $tag, array( 'iframe', 'textarea', 'title' ), true ) ? '></' . $tag . '>' : '>';
	$neu  = ab_anb_marken( wp_kses( $html . $ende, $erlaubt, wp_allowed_protocols() ) );
	if ( 1 !== count( $neu ) || $neu[0][0] !== $tag || array_keys( $neu[0][1] ) !== array_keys( $attr ) ) {
		return false;
	}
	foreach ( $attr as $n => $w ) {
		// kses kürzt nur Leerzeichen und den Schlusspunkt in „style“; alles andere muss gleich bleiben.
		$x = $neu[0][1][ $n ];
		if ( 'style' === $n ? preg_replace( '~[\s;]+~', '', (string) $x ) !== preg_replace( '~[\s;]+~', '', (string) $w ) : $x !== $w ) {
			return false;
		}
	}
	return true;
}

/**
 * HTML prüfen: Unverändert vorhandene Tags, Skripte und Stile bleiben, neue müssen harmlos sein.
 *
 * @return true|WP_Error
 */
function ab_anb_html_pruefen( $neu, $alt ) {
	$neu = (string) $neu;
	$alt = (string) $alt;
	if ( ab_anb_offen_am_ende( $neu ) && ! ab_anb_offen_am_ende( $alt ) ) {
		return new WP_Error( 'offen', 'Am Ende bleibt ein Tag, Kommentar oder Element offen.' );
	}
	// Inhalte von script und style stehen nicht in den Attributen: ganze Blöcke vergleichen.
	foreach ( array( '~<(script|style)\b[^>]*>.*?</\1\s*>~is', '~<(?:script|style)\b~i' ) as $muster ) {
		preg_match_all( $muster, $neu, $n );
		preg_match_all( $muster, $alt, $a );
		$vorrat = array_count_values( $a[0] );
		foreach ( $n[0] as $b ) {
			if ( empty( $vorrat[ $b ] ) ) {
				return new WP_Error( 'skript', 'Neue oder geänderte Skripte und style-Blöcke sind nicht erlaubt.' );
			}
			--$vorrat[ $b ];
		}
	}
	$vorrat = array_count_values( array_map( 'wp_json_encode', ab_anb_marken( $alt ) ) );
	$erl    = ab_anb_erlaubte_tags();
	foreach ( ab_anb_marken( $neu ) as $m ) {
		$k = wp_json_encode( $m );
		if ( ! empty( $vorrat[ $k ] ) ) {
			--$vorrat[ $k ];
			continue;
		}
		if ( ! ab_anb_marke_ok( $m[0], $m[1], $erl ) ) {
			return new WP_Error( 'html', 'Nicht erlaubtes HTML: <' . $m[0] . '> mit diesen Angaben (z. B. Skript, Formular, Ereignis-Attribut oder fremder iFrame).' );
		}
	}
	// Block-Angaben in Kommentaren werden teils zu HTML: neue dürfen kein Markup tragen.
	preg_match_all( '~<!--\s*wp:.*?-->~s', $neu, $n );
	preg_match_all( '~<!--\s*wp:.*?-->~s', $alt, $a );
	foreach ( array_diff( $n[0], $a[0] ) as $b ) {
		if ( preg_match( '~<(?!!--)|javascript:|\\\\u003c~i', substr( $b, 4 ) ) ) {
			return new WP_Error( 'block', 'Block-Angaben mit HTML oder Skript sind nicht erlaubt.' );
		}
	}
	return true;
}

/** CSS so lesen, wie der Browser es liest (Kommentare weg, Maskierungen aufgelöst). */
function ab_anb_css_lesbar( $css ) {
	$css = preg_replace( '~/\*.*?(\*/|$)~s', ' ', (string) $css );
	$css = preg_replace_callback(
		'~\\\\([0-9a-fA-F]{1,6})\s?~',
		static function ( $m ) {
			$n = hexdec( $m[1] );
			return $n > 0 && $n < 128 ? chr( $n ) : '?';
		},
		$css
	);
	return preg_replace( '~\\\\(?=[^\r\n])~', '', $css );
}

/** @return true|WP_Error */
function ab_anb_css_pruefen( $neu, $alt ) {
	$n = ab_anb_css_lesbar( $neu );
	$a = ab_anb_css_lesbar( $alt );
	foreach ( array( '</', '@import', 'expression(', 'javascript:', 'behavior:', '-moz-binding' ) as $v ) {
		if ( substr_count( strtolower( $n ), $v ) > substr_count( strtolower( $a ), $v ) ) {
			return new WP_Error( 'css', '„' . $v . '“ ist im CSS nicht erlaubt.' );
		}
	}
	$eigene = array_merge( AB_ANB_EIGENE, array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) );
	foreach ( array_diff( ab_anb_hosts( $n ), ab_anb_hosts( $a ) ) as $h ) {
		if ( ! ab_anb_host_in( $h, $eigene ) ) {
			return new WP_Error( 'css', 'CSS darf keine fremden Adressen nachladen (' . $h . ').' );
		}
	}
	return true;
}

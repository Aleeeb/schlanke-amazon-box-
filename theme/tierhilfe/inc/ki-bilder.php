<?php
/**
 * Tierhilfe – Kennzeichnung „AI“ an mit KI erzeugten Bildern: kleine, dezente Marke unten rechts im Bild.
 *
 * Festlegen: Mediathek → Bild → Haken „Mit KI erzeugt“. Dazu kommt je Website eine feste Liste aus der Zeit der Code-Snippets
 * (Dateinamen und Bildnummern, tierhilfe_ki_altbestand()). Läuft das alte Snippet noch, wird nichts doppelt gekennzeichnet.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bestand aus den alten Snippets: ids = Bildnummern, namen = Dateinamen ohne Größe und Endung, anfang = Dateinamen, die nur so beginnen.
 *
 * @return array{ids:int[],namen:string[],anfang:string[]}
 */
function tierhilfe_ki_altbestand() {
	$leer  = array( 'ids' => array(), 'namen' => array(), 'anfang' => array() );
	$liste = array(
		'schneckenhilfe.de' => array( 'namen' => array( 'Schnegel-frisst-Gruenbelag' ) ),
		'federhilfe.de'     => array(
			'ids'    => array( 4522, 4748, 4752, 4999 ),
			'anfang' => array( 'Katzengranulat-im-Test', 'Katzenabwehr-KAtzengranulat-Test', 'ratte-vogelfutter', 'Sprache-der-Voegel' ),
		),
		'maulwurfhilfe.de'  => array(
			'ids'    => array( 17718, 18003, 18004, 18005 ),
			'anfang' => array( 'maulwurfshuegel-rasen-detail', 'rasen-reparatur-maulwurfshuegel', 'maulwurfgitter-rasenanlage', 'Maulwurf-haelt-sich-die-Ohren-zu' ),
		),
		'hilftachtsam.de'   => array(
			'namen' => array(
				'rad-der-lehre-im-hirschpark', 'jeta-hain-versammlungsplatz', 'moench-geht-allein', 'lehre-der-vorfahren', 'offenes-buch-der-lehre',
				'licht-der-lehre-weitergeben', 'lotusteich-freude', 'korb-mit-fruechten', 'fuenf-hindernisse', 'grube-mit-gluehenden-kohlen',
				'mangobaeume-am-fluss', 'reichtum-der-welt-und-der-lehre', 'waldeinsiedelei-sitzkreis', 'schale-mit-wasser', 'studium-des-dharma',
				'vier-arten-der-nahrung-opferschalen', 'edler-achtfacher-pfad', 'achtsames-atmen', 'vollmondnacht-sitzkreis', 'pfad-zum-nirvana',
				'wahrheit-sagen', 'speise-in-der-wueste', 'schlange-und-buch', 'vier-arten-der-nahrung-kreis', 'vier-elemente', 'fuenf-skandhas-mandalas',
				'freude-und-leichtigkeit', 'body-scan', 'nahrungsformen', 'arten-der-nahrung', 'fuenf-daseinsgruppen', 'zeichenlosigkeit',
				'01-jeta-hain-einfuehrung', '02-arittha-im-gespraech', '03-schlange-unachtsam-greifen', '04-spiegel-des-verstehens',
				'05-buddha-lehrt-moench-und-einsiedler', '06-arittha-wird-zum-buddha-gerufen', '0cfd4dd4-b5ba-4aa4-8c52-a4704c6c0fc8', 'Anuradha-Sutra-Sutta',
				'Buddha-Dharma-Rechte-Anschauung', 'Buddha-Licht', 'Buddha-Moenche-und-Weissgekleidete', 'Buddha-Statue-Nachthimmel-Milchstrasse',
				'Buddha-Sutra-Vier-Elde-Wahrheiten-', 'Buddha-auf-einer-weissen-Wolke', 'Buddha-belehrt-Moench-und-Einsiedler', 'Buddha-belehrt-die-Menschen',
				'Buddha-belehrt-nonnen-und-moenche-im-Jeta-Hain', 'Buddha-lehrt-Moenche', 'Buddha-lehrt-Moenche-und-setzt-das-Rad-der-Lehre-in-Bewegung',
				'Buddha-lehrt-das-Dharma', 'Buddha-lehrt-die-drei-Dharma-Siegel', 'Buddha-lehrt-die-vier-Arten-der-Nahrung',
				'Buddha-lehrt-ueber-das-achtsame-Ein-und-Ausatmen-Anapanasati', 'Buddha-lehrt-weissgekleidete-laien', 'Buddha-lernt-die-Lehre-der-Vorfahren',
				'Buddha-mit-Yin-Yang-Symbol', 'Buddha-mit-abhaengigem-Entstehen-symbolisch', 'Buddha-und-das-Sutra-vom-Rad-der-Lehre',
				'Buddha-und-die-Weissgekleideten', 'Buddha-unterrichtet-Schueler-ueber-das-bewusste-Atmen', 'Buddha-unterrichtet-bei-Vollmond',
				'Buddha-unterrichtet-in-einer-Vollmondnacht', 'Buddha-vor-weisser-Wolke', 'Buddhas-Lehre-erstes-Sutra', 'Buddhas-erste-Lehrrede',
				'Buddhas-erste-Lehrrede-Dharma-Wheel', 'Buddhistischer-Tempel-im-Wald', 'Das-Rad-der-Lehre-des-Buddha-wurde-in-Gang-gesetzt',
				'Einsiedler-und-Moenche', 'Familie-geht-durch-die-Wueste', 'Gluecklich-im-gegenwaertigen-Moment-verweilen',
				'Koenig-faellt-ein-Urteil-ueber-Verbrecher', 'Mann-in-Grube-mit-brennenden-Kohlen', 'Meditation-in-Achtsamkeit-und-Harmonie',
				'Mensch-denkt-nach-ueber-die-Zukunft', 'Mensch-denkt-zuviel-nach', 'Mensch-meditiert-im-hier-und-jetzt',
				'Mensch-studiert-in-Achtsamkeit-und-Harmonie', 'Menschen-nuetzen-und-beschuetzen-sich-gegenseitig',
				'Metidation-am-Waldrand-mit-Blick-auf-die-Wolken', 'Moench-an-Flussufer-spricht-mit-Goettin-ueber-Jugend', 'Moench-geht-allein-im-Wald',
				'Moench-loest-seine-fesseln', 'Moench-meditiert-allein', 'Moench-steht-am-Fluss', 'Moench-uebt-Gehmeditation-an-einem-Fluss',
				'Moenche-studieren-das-Dharma', 'Nahrungsformen-Buddhismus', 'Samsara-Kreislauf-des-Lebens', 'Shariputra-belehrt-Moenche-und-Nonnen',
				'Sutra-ueber-die-Lehre-des-Buddha', 'Verschiedene-Arten-der-Nahrung', 'am-grossen-baum-sind-zwei-aeste-abgebrochen', 'anuradha-sutta',
				'anuradha-und-die-asketen', 'avalokita', 'buddha-belehrt-moenche-und-nonnen-in-vesali', 'buddha-im-bambuswald',
				'buddha-im-schatten-der-mangobaeume', 'buddha-mit-jungem-moench', 'buddha-spricht-mit-thera-dem-aelteren', 'das-leben-beschuetzen',
				'der-bessere-Weg-eine-Schlange-zu-fangen', 'der-edle-achtfache-pfad', 'der-elde-achtfache-pfad', 'der-weg-der-erleuchtung',
				'die-vier-elemente-bei-der-meditation-erkennen', 'die-wahrheit-sagen', 'die-zuflucht-und-insel-im-selbst-finden',
				'drei-tore-der-befreiung-dharma-siegel', 'e083d25d-57aa-43e9-9c38-3b417d34d9ae', 'ein-moench-auf-dem-pfad-zum-nirvana',
				'ein-toepfer-macht-eine-schale-im-tempel', 'erwachter-geist-in-der-meditation', 'frau-ueberquert-einen-fluss-mit-einem-floss',
				'goettin-im-Bambuswald', 'goettin-spricht-mit-moench-ueber-die-jugend', 'in-den-spiegel-des-verstehens-blicken',
				'insel-und-zuflucht-in-sich-selbst', 'jugend-glueck-01-goettin-erscheint-am-fluss', 'jugend-glueck-02-gespraech-am-fluss',
				'jugend-glueck-03-dharma-erklaerung', 'jugend-glueck-04-weg-zum-bambuswald', 'jugend-glueck-05-buddha-lehrt',
				'kuh-mit-insekten-auf-der-haut-an-lehmmauer', 'leichenfeld-mit-einer-ansammlung-von-knochen', 'mann-faengt-schlange-mit-gabelstock',
				'mann-studiert-das-dharma-und-wird-von-schlange-gebissen', 'meditation-am-see-unter-einem-baum-in-den-bergen',
				'meditation-an-einem-see-mit-spiegel', 'meditation-der-grossen-liebe', 'meditation-der-liebe', 'meditation-ueber-das-bewusste-ein-und-ausatmen',
				'meditation-ueber-die-5-skandhas', 'meditation-ueber-die-fuenf-hondernisse-im-geist', 'meditation-ueber-die-fuenf-skandhas',
				'meditation-ueber-die-sinnesobjekte', 'meditation-ueber-freude-und-leichtigkeit',
				'mensch-meditiert-ueber-das-entstehen-und-vergehen-des-geistes', 'mensch-meditiert-ueber-den-koerper-und-die-gefuehle',
				'mensch-meditiert-ueber-seinen-koerper-bodyscan', 'mensch-meditiert-und-spiegelt-sich-im-see', 'mensch-meditiert-unter-einem-baum',
				'menschen-mit-weissen-gewaendern-stromeintritt', 'moench-betrachet-sich-selbst-im-spiegel',
				'moench-gibt-magisches-objekt-an-Menschen-ueber-einen-Bildschirm', 'moench-meditiert-am-meer', 'moench-meditiert-auf-marktplatz-und-leuchtet',
				'moench-meditiert-im-wald', 'moench-meditiert-ueber-zeichenlosigkeit-als-dharma-siegel', 'moench-und-goettin-erscheint-am-flussufer',
				'moench-und-goettin-im-bambuswald', 'moenche-machen-friedenszeichen-und-lachen', 'moenche-mit-fruechten-laecheln',
				'prozess-des-alterns-und-sterbens-des-koerpers', 'prozess-des-entstehen-und-vergehen-des-koerpers', 'reichtuemer-der-welt',
				'sack-mit-vielen-verschiedenen-getreidesorten-und-samen', 'samatabhadra', 'sich-selbst-eine-insel-und-zuflucht-sein',
				'sinnesbegierden-mit-fackel-und-schlange', 'stupa-der-achtsamkeit-mit-vier-tuermen-', 'tempel-der-achtsamkeit',
				'vater-und-mutter-essen-in-der-wueste', 'vier-arten-von-nahrung', 'wesen-die-licht-bringen', 'zen-moench-in-frieden',
				'zen-moench-meditiert-im-wald-unter-einem-Baum',
			),
		),
	);
	$host = tierhilfe_host();
	return isset( $liste[ $host ] ) ? array_merge( $leer, $liste[ $host ] ) : $leer;
}

/**
 * Ist dieses Bild (img-Tag, dazu die Bildnummer, falls bekannt) mit KI erzeugt?
 *
 * @param string $tag img-Tag.
 * @param int    $id  Bildnummer oder 0.
 * @return bool
 */
function tierhilfe_ki_bild( $tag, $id = 0 ) {
	static $ids = null, $muster = '';
	if ( null === $ids ) {
		$alt = tierhilfe_ki_altbestand();
		$ids = array_fill_keys( array_merge( $alt['ids'], array_map( 'intval', (array) get_option( 'tierhilfe_ki_bilder', array() ) ) ), true );
		foreach ( array_map( 'intval', (array) get_option( 'tierhilfe_ki_nicht', array() ) ) as $nicht ) {
			$ids[ $nicht ] = false; // In der Mediathek ausdrücklich abgewählt.
		}
		$q = static function ( $f ) {
			return preg_quote( $f, '#' );
		};
		$t = array();
		if ( $alt['namen'] ) {
			$t[] = '(?:' . implode( '|', array_map( $q, $alt['namen'] ) ) . ')(?:-scaled)?(?:-\d+x\d+)?\.(?:jpe?g|png|webp|avif)';
		}
		if ( $alt['anfang'] ) {
			$t[] = '(?:' . implode( '|', array_map( $q, $alt['anfang'] ) ) . ')';
		}
		$muster = $t ? '#/(?:' . implode( '|', $t ) . ')#i' : '';
	}
	if ( ! $id && preg_match( '/\bwp-image-(\d+)\b/', $tag, $m ) ) {
		$id = (int) $m[1];
	}
	if ( $id && isset( $ids[ $id ] ) ) {
		return $ids[ $id ];
	}
	return '' !== $muster && (bool) preg_match( $muster, $tag );
}

/**
 * Marke um ein Bild legen; schon gekennzeichnete bleiben, wie sie sind.
 *
 * @param string $img img-Tag.
 * @return string
 */
function tierhilfe_ki_marke( $img ) {
	return '<span class="sab-ki sab-ki-c">' . $img . '</span>';
}

add_filter(
	'wp_get_attachment_image',
	static function ( $html, $id ) {
		return is_admin() || false !== strpos( $html, 'sab-ki' ) || ! tierhilfe_ki_bild( $html, (int) $id ) ? $html : tierhilfe_ki_marke( $html );
	},
	20,
	2
);

add_filter(
	'the_content',
	static function ( $inhalt ) {
		if ( is_admin() || is_feed() || false === strpos( $inhalt, '<img' ) ) {
			return $inhalt;
		}
		$neu = preg_replace_callback(
			'/(<span class="sab-ki[^"]*">)?<img\b[^>]*>/i',
			static function ( $m ) {
				return ! empty( $m[1] ) || ! tierhilfe_ki_bild( $m[0] ) ? $m[0] : tierhilfe_ki_marke( $m[0] );
			},
			$inhalt
		);
		return is_string( $neu ) ? $neu : $inhalt;
	},
	21 // Direkt nach dem alten Snippet (20), vor 1AB Speed.
);

/** Haken in der Mediathek. */
add_filter(
	'attachment_fields_to_edit',
	static function ( $felder, $bild ) {
		if ( 0 === strpos( (string) $bild->post_mime_type, 'image/' ) ) {
			$an = tierhilfe_ki_bild( (string) wp_get_attachment_url( $bild->ID ), $bild->ID );
			$felder['th_ki'] = array(
				'label' => __( 'Made with AI', 'tierhilfe' ),
				'input' => 'html',
				'html'  => '<input type="hidden" name="attachments[' . (int) $bild->ID . '][th_ki]" value="0"><label><input type="checkbox" name="attachments[' . (int) $bild->ID . '][th_ki]" value="1"' . checked( $an, true, false ) . '> ' . esc_html__( 'Show a small “AI” mark on the image', 'tierhilfe' ) . '</label>',
			);
		}
		return $felder;
	},
	10,
	2
);
add_filter(
	'attachment_fields_to_save',
	static function ( $post, $werte ) {
		if ( isset( $werte['th_ki'] ) ) {
			$id = (int) $post['ID'];
			$ja = '1' === (string) $werte['th_ki'];
			foreach ( array( 'tierhilfe_ki_bilder' => $ja, 'tierhilfe_ki_nicht' => ! $ja && tierhilfe_ki_bild( (string) wp_get_attachment_url( $id ), $id ) ) as $option => $rein ) {
				$liste = array_diff( array_map( 'intval', (array) get_option( $option, array() ) ), array( $id ) );
				if ( $rein ) {
					$liste[] = $id;
				}
				update_option( $option, array_values( $liste ) );
			}
		}
		return $post;
	},
	10,
	2
);

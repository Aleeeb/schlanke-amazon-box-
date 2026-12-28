<?php
/**
 * Profil der Seite: Sprache, Texte, Organisationen, Social-Profile.
 * Deutsch für de_*, sonst Englisch. Einzelne Werte lassen sich über den Filter „ab_seo_profil“ ändern.
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ist die Seite deutsch?
 *
 * @return bool
 */
function ab_seo_ist_deutsch() {
	return 0 === strpos( (string) get_locale(), 'de' );
}

/**
 * Vorlage Rattenhilfe (Deutsch) / Rathelp (Englisch): die ursprünglichen festen Werte.
 *
 * @param bool $de Deutsch.
 * @return array
 */
function ab_seo_profil_vorlage_rattenhilfe( $de ) {
	if ( $de ) {
		$profil = array(
			'sprache'      => 'de',
			'locale'       => 'de_DE',
			'name'         => 'Rattenhilfe',
			'slogan'       => 'Friedliche Wege mit Nagetieren',
			'beschreibung' => 'Friedlich mit Ratten und Mäusen leben: vorbeugen, vergrämen, verstehen – ohne Gift und Gewalt, mit Respekt für Tiere und Natur.',
			'autor'        => 'Alexander Böckmann',
			'autor_text'   => 'Alexander Böckmann betreibt Rattenhilfe und sammelt hier geprüftes Wissen für ein friedliches Miteinander mit Ratten und Mäusen. Sein Ziel: Gewalt und Gift vermeiden, Vorbeugung und Vergrämung stärken, natürliche Gegenspieler ansiedeln und die Artenvielfalt fördern.',
			'autor_seite'  => 'ueber-mich',
			'schwester'    => 'https://rathelp.net/',
			'schwester_name' => 'rathelp.net (English)',
			'youtube'      => 'https://www.youtube.com/channel/UCAHVc_3hxDldWlGPcwMRs1g',
			'youtube_name' => 'Rattenhilfe auf YouTube',
			'affiliate_tag' => 'rattenhilfe-21',
			'amazon_url'   => 'https://www.amazon.de/?tag=rattenhilfe-21',
			'amazon_text'  => 'Über Amazon unterstützen',
			'ebay_url'     => 'https://www.ebay.de/?mkcid=1&mkrid=707-53477-19255-0&siteid=77&campid=5339273684&toolid=11800&mkevt=1',
			'ebay_text'    => 'Über eBay unterstützen',
			'affiliate_titel' => 'Unterstützung – ganz unkompliziert',
			'affiliate_text'  => 'Einige Links auf dieser Seite sind Affiliate-Links, unter anderem zu Amazon und eBay. Wenn Du darüber bestellst, erhalte ich eine kleine Provision – für Dich bleibt der Preis gleich. Rattenhilfe steht für achtsamen Konsum und möglichst regionale Lösungen. Doch nicht alles ist immer vor Ort verfügbar. Wenn Du ohnehin bei Amazon oder eBay bestellst, kannst Du über diese Links ganz nebenbei diese unabhängigen Inhalte unterstützen.',
			'affiliate_nach'  => 'Nur, wenn Du ohnehin bestellst, und für Dich kostet es nichts extra.',
			'affiliate_lesezeichen' => 'Speichere Dir die Links gern als Lesezeichen. So kannst Du Rattenhilfe auch beim nächsten Mal unterstützen, ohne Mehrkosten.',
			'affiliate_pflicht' => 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.',
			'natur_titel'  => 'Natur und Tiere unterstützen',
			'natur_text'   => 'Diese Organisationen setzen sich für Arten, Lebensräume und Tiere ein. Jede Hilfe zählt.',
			'mitglied'     => 'Mitglied werden',
			'spenden'      => 'Spenden',
			'unterstuetzen' => 'Unterstützen',
			'orgs'         => array(
				'nabu'  => array( 'NABU', 'Naturschutzbund Deutschland', 'https://www.nabu.de/spenden-und-mitmachen/mitglied-werden/index.html', 'https://www.nabu.de/spenden-und-mitmachen/spenden/index.html', '2021/12/NABU-Logo.jpg' ),
				'bund'  => array( 'BUND', 'Bund für Umwelt und Naturschutz', 'https://mitglied.bund.net/', 'https://spenden.bund.net/', '2022/11/320px-BUND-Logo.svg_.png' ),
				'seashepherd' => array( 'Sea Shepherd', 'Schutz der Meere', '', 'https://www.seashepherdglobal.org/get-involved/donate/', '2025/04/sea-shepherd-logo.png' ),
				'animalrebellion' => array( 'Animal Rebellion', 'Für Tiere und eine pflanzliche Zukunft', '', 'https://opencollective.com/animal_rebellion_germany', '2021/12/Animal-Rebellion-Logo-300x120.jpg' ),
				'oceanrebellion' => array( 'Ocean Rebellion', 'Für lebendige Meere', '', 'https://oceanrebellion.earth/support-us/', '2023/04/ocean-rebellion-logo.jpg' ),
			),
			'fuss_titel'   => 'Wofür Rattenhilfe steht',
			'fuss_werte'   => array( 'Friedliche Lösungen statt Gift und Fallen', 'Vorbeugen und Vergrämen', 'Natürliche Gegenspieler fördern', 'Geprüftes Wissen mit Quellen' ),
			'fuss_ueber'   => 'Über Rattenhilfe',
			'fuss_slogan'  => 'Friedlich · getestet · tierfreundlich',
			'fuss_text'    => 'Für Ratten, Mäuse und alle, die mit ihnen leben.',
			'fuss_unterstuetzen' => 'Unterstützen',
			'menue_start'  => 'Start',
			'menue_mehr'   => 'Mehr',
			'menue_alle'   => 'Alle Artikel',
			'menue_alle_kat' => 'Alle Artikel dieser Kategorie',
			'menue_ueber'  => 'Über mich',
			'dank_konsum'  => 'Achtsamer Konsum: Kaufe bitte nur, was Dir oder der Natur wirklich guttut.',
			'dank_frage'   => 'Hat Dir dieser Artikel weitergeholfen?',
			'dank_text'    => 'Wenn etwas fehlt oder Du eine Frage hast, schreib gern einen kurzen Kommentar. Jede Rückmeldung hilft, den Artikel zu ergänzen.',
			'dank_knopf'   => 'Kommentar schreiben',
			'dank_teilen'  => 'Teile diesen Artikel gern mit Deinen Freunden und verlinke ihn auf Deiner Webseite, in Foren oder in den sozialen Netzen. Vielen Dank für Deine Unterstützung!',
			'dank_schluss' => 'Schön, dass es Dich gibt!',
			'artikel_seite' => 'artikel',
		);
	} else {
		$profil = array(
			'sprache'      => 'en',
			'locale'       => 'en_US',
			'name'         => 'Rathelp',
			'slogan'       => 'Peaceful ways with rodents',
			'beschreibung' => 'Living peacefully with rats and mice: prevent, deter, understand – without poison or violence, with respect for animals and nature.',
			'autor'        => 'Alexander Böckmann',
			'autor_text'   => 'Alexander Böckmann runs Rathelp and collects checked knowledge for living peacefully with rats and mice. His aim: avoid violence and poison, strengthen prevention and deterrence, settle natural predators and promote biodiversity.',
			'autor_seite'  => 'about',
			'schwester'    => 'https://rattenhilfe.net/',
			'schwester_name' => 'rattenhilfe.net (Deutsch)',
			'youtube'      => 'https://www.youtube.com/channel/UCqcoqsifo9bj7Q8LG-WzcFA',
			'youtube_name' => 'Rathelp on YouTube',
			'affiliate_tag' => '',
			'amazon_url'   => 'https://www.amazon.com/',
			'amazon_text'  => 'Shop on Amazon',
			'ebay_url'     => '',
			'ebay_text'    => '',
			'affiliate_titel' => 'Support – quite simply',
			'affiliate_text'  => 'Some links on this page are affiliate links, including links to Amazon. If you shop through them, I receive a small commission – the price stays the same for you. Rathelp stands for mindful consumption and local solutions wherever possible. But not everything is always available nearby. If you are ordering from Amazon anyway, these links let you support this independent content along the way. Feel free to bookmark them and use them as your starting point for shopping – that way you support Rathelp lastingly, at no extra cost and without extra consumption.',
			'affiliate_nach'  => 'Same price for you – part of it goes to nature conservation instead of to Amazon. Knowing that you are here makes me happy. Thank you for your trust and your mindful use of nature and resources.',
			'affiliate_pflicht' => 'As an Amazon Associate I earn from qualifying purchases.',
			'natur_titel'  => 'Support nature and animals',
			'natur_text'   => 'These organisations work for species, habitats and animals. Every bit of help counts.',
			'mitglied'     => 'Become a member',
			'spenden'      => 'Donate',
			'unterstuetzen' => 'Support',
			'orgs'         => array(
				'seashepherd' => array( 'Sea Shepherd', 'Protecting the oceans', '', 'https://www.seashepherdglobal.org/get-involved/donate/', '2025/04/sea-shepherd-logo.png' ),
				'animalrebellion' => array( 'Animal Rebellion', 'For animals and a plant-based future', '', 'https://opencollective.com/animal_rebellion_germany', '2021/12/Animal-Rebellion-Logo-300x120.jpg' ),
				'oceanrebellion' => array( 'Ocean Rebellion', 'For living oceans', '', 'https://oceanrebellion.earth/support-us/', '2023/04/ocean-rebellion-logo.jpg' ),
			),
			'fuss_titel'   => 'What Rathelp stands for',
			'fuss_werte'   => array( 'Peaceful solutions instead of poison and traps', 'Prevention and deterrence', 'Promoting natural predators', 'Checked knowledge with sources' ),
			'fuss_ueber'   => 'About Rathelp',
			'fuss_slogan'  => 'Peaceful · tested · animal-friendly',
			'fuss_text'    => 'For rats, mice and everyone who lives with them.',
			'fuss_unterstuetzen' => 'Support',
			'menue_start'  => 'Home',
			'menue_mehr'   => 'More',
			'menue_alle'   => 'All articles',
			'menue_alle_kat' => 'All articles in this category',
			'menue_ueber'  => 'About me',
			'dank_konsum'  => 'Mindful consumption: please only buy what is truly good for you or for nature.',
			'dank_frage'   => 'Did this article help you?',
			'dank_text'    => 'If something is missing or you have a question, feel free to leave a short comment. Every reply helps to improve the article.',
			'dank_knopf'   => 'Write a comment',
			'dank_teilen'  => 'Feel free to share this article with your friends and link to it on your website, in forums or on social media. Thank you for your support!',
			'dank_schluss' => 'Glad you are here!',
			'artikel_seite' => 'articles',
		);
	}
	$profil['schwester_sprache'] = $de ? 'en' : 'de';
	return $profil;
}


/**
 * Sprache der Seite als Kürzel (de, en, es, fr …).
 *
 * @return string
 */
function ab_seo_sprache() {
	return strtolower( substr( (string) get_locale(), 0, 2 ) );
}

/**
 * Text in der Sprache der Seite (de, en, es, fr; sonst Englisch).
 *
 * @param array $t Sprache => Text.
 * @return string
 */
function ab_seo_tx( $t ) {
	$sp = ab_seo_sprache();
	return isset( $t[ $sp ] ) ? $t[ $sp ] : ( isset( $t['en'] ) ? $t['en'] : (string) reset( $t ) );
}

/**
 * Trennzeichen zwischen Seitentitel und Name der Website (ab 0.14.0).
 * Reihenfolge: eigener Eintrag im Profil, dann Wert aus dem Yoast-Umzug, sonst „|“.
 *
 * @return string
 */
function ab_seo_trenner() {
	$own = (array) get_option( 'ab_seo_profil', array() );
	if ( isset( $own['trenner'] ) && '' !== trim( (string) $own['trenner'] ) ) {
		return trim( (string) $own['trenner'] );
	}
	$alt = trim( (string) get_option( 'ab_seo_trenner', '' ) );
	return '' !== $alt ? $alt : '|';
}

/**
 * Neutrale Vorlage für jede andere Seite: nimmt, was WordPress schon weiß (Name, Untertitel, Autor),
 * und lässt alles Persönliche leer, bis es im Reiter „Profil“ eingetragen ist.
 *
 * @return array
 */
function ab_seo_profil_vorlage_neutral() {
	$sp   = ab_seo_sprache();
	$name = wp_strip_all_tags( (string) get_bloginfo( 'name' ) );
	$desc = wp_strip_all_tags( (string) get_bloginfo( 'description' ) );
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => array( 'display_name' ) ) );
	$autor  = $admins ? $admins[0]->display_name : '';
	$t = array(
		'de' => array( 'Unterstützung – ganz unkompliziert', 'Natur und Tiere unterstützen', 'Diese Organisationen setzen sich für Arten, Lebensräume und Tiere ein. Jede Hilfe zählt.', 'Mitglied werden', 'Spenden', 'Unterstützen', 'Start', 'Mehr', 'Alle Artikel', 'Alle Artikel dieser Kategorie', 'Über mich', 'ueber-mich', 'artikel', 'Wofür ' . $name . ' steht', 'Über ' . $name, 'Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.' ),
		'es' => array( 'Apoyo – muy sencillo', 'Apoyar la naturaleza y los animales', 'Estas organizaciones trabajan por las especies, los hábitats y los animales. Toda ayuda cuenta.', 'Hazte socio', 'Donar', 'Apoyar', 'Inicio', 'Más', 'Todos los artículos', 'Todos los artículos de esta categoría', 'Sobre mí', 'sobre-mi', 'articulos', 'Lo que defiende ' . $name, 'Sobre ' . $name, 'Como Afiliado de Amazon, obtengo ingresos por las compras adscritas que cumplen los requisitos aplicables.' ),
		'fr' => array( 'Soutien – tout simplement', 'Soutenir la nature et les animaux', 'Ces organisations agissent pour les espèces, les habitats et les animaux. Chaque aide compte.', 'Devenir membre', 'Faire un don', 'Soutenir', 'Accueil', 'Plus', 'Tous les articles', 'Tous les articles de cette catégorie', 'À propos', 'a-propos', 'articles', 'Ce que défend ' . $name, 'À propos de ' . $name, 'En tant que Partenaire Amazon, je réalise un bénéfice sur les achats remplissant les conditions requises.' ),
		'en' => array( 'Support – quite simply', 'Support nature and animals', 'These organisations work for species, habitats and animals. Every bit of help counts.', 'Become a member', 'Donate', 'Support', 'Home', 'More', 'All articles', 'All articles in this category', 'About me', 'about', 'articles', 'What ' . $name . ' stands for', 'About ' . $name, 'As an Amazon Associate I earn from qualifying purchases.' ),
	);
	$w = isset( $t[ $sp ] ) ? $t[ $sp ] : $t['en'];
	return array(
		'sprache'        => $sp,
		'locale'         => (string) get_locale(),
		'name'           => $name,
		'slogan'         => $desc,
		'beschreibung'   => $desc,
		'autor'          => $autor,
		'autor_text'     => '',
		'autor_seite'    => $w[11],
		'schwester'      => '',
		'schwester_name' => '',
		'schwester_sprache' => '',
		'youtube'        => '',
		'youtube_name'   => '',
		'affiliate_tag'  => '',
		'amazon_url'     => '',
		'amazon_text'    => '',
		'ebay_url'       => '',
		'ebay_text'      => '',
		'affiliate_titel' => $w[0],
		'affiliate_text' => '',
		'affiliate_nach' => '',
		'affiliate_lesezeichen' => '',
		'affiliate_pflicht' => $w[15],
		'natur_titel'    => $w[1],
		'natur_text'     => $w[2],
		'mitglied'       => $w[3],
		'spenden'        => $w[4],
		'unterstuetzen'  => $w[5],
		'orgs'           => array(),
		'fuss_titel'     => $w[13],
		'fuss_werte'     => array(),
		'fuss_ueber'     => $w[14],
		'fuss_slogan'    => '',
		'fuss_text'      => '',
		'fuss_unterstuetzen' => $w[5],
		'menue_start'    => $w[6],
		'menue_mehr'     => $w[7],
		'menue_alle'     => $w[8],
		'menue_alle_kat' => $w[9],
		'menue_ueber'    => $w[10],
		'artikel_seite'  => $w[12],
		'dank_konsum'    => '',
		'dank_frage'     => '',
		'dank_text'      => '',
		'dank_knopf'     => '',
		'dank_teilen'    => '',
		'dank_schluss'   => '',
	);
}

/**
 * Nutzt diese Seite die feste Vorlage Rattenhilfe/Rathelp?
 *
 * @return bool
 */
function ab_seo_profil_ist_rattenhilfe() {
	$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	return in_array( $host, array( 'rattenhilfe.net', 'rathelp.net' ), true );
}

/**
 * Felder des Profils für den Reiter „Profil“: Schlüssel => array( Beschriftung, Art, Gruppe, Hilfe ).
 * Arten: text, textarea, url, zeilen (Liste, eine Zeile je Eintrag), orgs.
 *
 * @return array
 */
function ab_seo_profil_felder_def() {
	return array(
		'name'              => array( 'Name der Website', 'text', 'Website', 'Erscheint im Schema, in der Teilen-Vorschau, in der llms.txt und im Titel.' ),
		'slogan'            => array( 'Untertitel / Slogan', 'text', 'Website', '' ),
		'beschreibung'      => array( 'Beschreibung der Website', 'textarea', 'Website', 'Beschreibung der Startseite für Google, Teilen und KI-Suchen (110 bis 160 Zeichen).' ),
		'trenner'           => array( 'Trennzeichen im Seitentitel', 'text', 'Website', 'Zwischen Seitentitel und Name, z. B. | oder – oder -. Leer = |.' ),
		'autor'             => array( 'Autor (Name)', 'text', 'Autor', 'Ersatz, wenn im Benutzerprofil kein Name steht.' ),
		'autor_text'        => array( 'Autor (Kurztext für die Autorenbox)', 'textarea', 'Autor', 'Ersatz, wenn im Benutzerprofil keine Biografie steht.' ),
		'autor_seite'       => array( 'Adresse der Seite „Über mich“ (Slug)', 'text', 'Autor', 'z. B. ueber-mich' ),
		'schwester'         => array( 'Schwesterseite (andere Sprache)', 'url', 'Verbindungen', 'Leer, wenn es keine gibt.' ),
		'schwester_name'    => array( 'Name der Schwesterseite', 'text', 'Verbindungen', 'z. B. slughelp.com (English)' ),
		'schwester_sprache' => array( 'Sprache der Schwesterseite (Kürzel)', 'text', 'Verbindungen', 'z. B. en, de, es, fr' ),
		'youtube'           => array( 'YouTube-Kanal', 'url', 'Verbindungen', '' ),
		'youtube_name'      => array( 'Name des YouTube-Kanals', 'text', 'Verbindungen', '' ),
		'affiliate_tag'     => array( 'Amazon-Partner-ID', 'text', 'Unterstützung', 'z. B. meineseite-21' ),
		'amazon_url'        => array( 'Amazon-Adresse', 'url', 'Unterstützung', 'Leer = Amazon-Startseite mit Partner-ID.' ),
		'amazon_text'       => array( 'Text Amazon-Knopf', 'text', 'Unterstützung', '' ),
		'ebay_url'          => array( 'eBay-Adresse (mit Partner-Parametern)', 'url', 'Unterstützung', '' ),
		'ebay_text'         => array( 'Text eBay-Knopf', 'text', 'Unterstützung', '' ),
		'affiliate_titel'   => array( 'Überschrift Unterstützung', 'text', 'Unterstützung', '' ),
		'affiliate_text'    => array( 'Text Unterstützung / Affiliate-Hinweis', 'textarea', 'Unterstützung', '' ),
		'affiliate_nach'    => array( 'Satz unter den Knöpfen', 'text', 'Unterstützung', '' ),
		'affiliate_lesezeichen' => array( 'Lesezeichen-Hinweis (mit Stern)', 'text', 'Unterstützung', '' ),
		'affiliate_pflicht' => array( 'Pflichthinweis Amazon', 'text', 'Unterstützung', '' ),
		'natur_titel'       => array( 'Überschrift Naturschutz-Kasten', 'text', 'Naturschutz', '' ),
		'natur_text'        => array( 'Text Naturschutz-Kasten', 'textarea', 'Naturschutz', '' ),
		'orgs'              => array( 'Organisationen', 'orgs', 'Naturschutz', 'Eine Zeile je Organisation: Kürzel | Name | Kurztext | Adresse „Mitglied werden“ | Adresse „Spenden“ | Logo (Nummer aus der Mediathek). Leere Teile dürfen bleiben, z. B. ohne Mitglied-Adresse.' ),
		'mitglied'          => array( 'Knopf „Mitglied werden“', 'text', 'Naturschutz', '' ),
		'spenden'           => array( 'Knopf „Spenden“', 'text', 'Naturschutz', '' ),
		'unterstuetzen'     => array( 'Knopf „Unterstützen“', 'text', 'Naturschutz', '' ),
		'fuss_titel'        => array( 'Fußzeile: Überschrift Werte', 'text', 'Fußzeile', '' ),
		'fuss_werte'        => array( 'Fußzeile: Werte', 'zeilen', 'Fußzeile', 'Eine Zeile je Wert.' ),
		'fuss_slogan'       => array( 'Fußzeile: Slogan', 'text', 'Fußzeile', '' ),
		'fuss_text'         => array( 'Fußzeile: Satz darunter', 'text', 'Fußzeile', '' ),
		'fuss_ueber'        => array( 'Fußzeile: Überschrift „Über …“', 'text', 'Fußzeile', '' ),
		'fuss_unterstuetzen' => array( 'Fußzeile: Überschrift Unterstützen', 'text', 'Fußzeile', '' ),
		'menue_start'       => array( 'Menü: Start', 'text', 'Menüs', '' ),
		'menue_mehr'        => array( 'Menü: Mehr', 'text', 'Menüs', '' ),
		'menue_alle'        => array( 'Menü: Alle Artikel', 'text', 'Menüs', '' ),
		'menue_alle_kat'    => array( 'Menü: Alle Artikel dieser Kategorie', 'text', 'Menüs', '' ),
		'menue_ueber'       => array( 'Menü: Über mich', 'text', 'Menüs', '' ),
		'artikel_seite'     => array( 'Adresse der Übersicht „Alle Artikel“ (Slug)', 'text', 'Menüs', '' ),
		'dank_konsum'       => array( 'Schlusskarte: Zeile oben', 'text', 'Schlusskarte', 'Der Teil vor dem ersten Doppelpunkt wird fett. Leer = Zeile weglassen.' ),
		'dank_frage'        => array( 'Schlusskarte: Frage', 'text', 'Schlusskarte', 'Leer = keine Schlusskarte. Die Karte steht in jedem Artikel nach der Autorenbox und vor den Kommentaren.' ),
		'dank_text'         => array( 'Schlusskarte: Text unter der Frage', 'textarea', 'Schlusskarte', '' ),
		'dank_knopf'        => array( 'Schlusskarte: Knopf zum Kommentar', 'text', 'Schlusskarte', 'Erscheint nur, wenn Kommentare offen sind.' ),
		'dank_teilen'       => array( 'Schlusskarte: Bitte ums Teilen', 'textarea', 'Schlusskarte', 'Darunter stehen Knöpfe für WhatsApp, Facebook, Pinterest und E-Mail. Leer = ohne Teilen-Teil.' ),
		'dank_schluss'      => array( 'Schlusskarte: letzter Satz', 'text', 'Schlusskarte', '' ),
	);
}

/**
 * Organisationen aus Textzeilen lesen.
 *
 * @param string $text Zeilen.
 * @return array Kürzel => array( Name, Kurztext, Mitglied, Spende, Logo )
 */
function ab_seo_profil_orgs_lesen( $text ) {
	$orgs = array();
	foreach ( preg_split( '/\R/', (string) $text ) as $z ) {
		$t = array_map( 'trim', explode( '|', $z ) );
		if ( count( $t ) < 2 || '' === $t[0] || '' === $t[1] ) {
			continue;
		}
		$t = array_pad( $t, 6, '' );
		$orgs[ sanitize_key( $t[0] ) ] = array( $t[1], $t[2], esc_url_raw( $t[3] ), esc_url_raw( $t[4] ), $t[5] );
	}
	return $orgs;
}

/**
 * Organisationen als Textzeilen.
 *
 * @param array $orgs Organisationen.
 * @return string
 */
function ab_seo_profil_orgs_text( $orgs ) {
	$z = array();
	foreach ( (array) $orgs as $k => $o ) {
		$o   = array_pad( array_values( (array) $o ), 5, '' );
		$z[] = implode( ' | ', array( $k, $o[0], $o[1], $o[2], $o[3], $o[4] ) );
	}
	return implode( "\n", $z );
}

/**
 * Grundwerte (Vorlage), bevor die eigenen Einträge darübergelegt werden.
 *
 * @return array
 */
function ab_seo_profil_vorlage() {
	return ab_seo_profil_ist_rattenhilfe() ? ab_seo_profil_vorlage_rattenhilfe( ab_seo_ist_deutsch() ) : ab_seo_profil_vorlage_neutral();
}

/**
 * Das Profil der Seite: Vorlage, dann ältere Einzeloptionen, dann die Einträge aus dem Reiter „Profil“.
 *
 * @return array
 */
function ab_seo_profil() {
	static $profil = null;
	if ( null !== $profil ) {
		return $profil;
	}
	$de     = ab_seo_ist_deutsch();
	$host   = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$profil = ab_seo_profil_vorlage();
	$profil['host'] = $host;
	// Ältere Einzeloptionen (bis 0.10) und Werte aus dem Yoast-Umzug.
	$opt = array(
		'ab_seo_amazon_text'    => 'amazon_text',
		'ab_seo_ebay_text'      => 'ebay_text',
		'ab_seo_ebay_url'       => 'ebay_url',
		'ab_seo_affiliate_nach' => 'affiliate_nach',
		'ab_seo_name'           => 'name',
		'ab_seo_beschreibung'   => 'beschreibung',
		'ab_seo_amazon_tag'     => 'affiliate_tag',
	);
	foreach ( $opt as $option => $schluessel ) {
		$wert = trim( (string) get_option( $option, '' ) );
		if ( '' !== $wert ) {
			$profil[ $schluessel ] = $wert;
		}
	}
	// Eigene Einträge aus dem Reiter „Profil“ (ab 0.11.0). Leere Felder = Vorlage.
	foreach ( (array) get_option( 'ab_seo_profil', array() ) as $k => $v ) {
		if ( is_array( $v ) ? ! empty( $v ) : '' !== trim( (string) $v ) ) {
			$profil[ $k ] = $v;
		}
	}
	if ( '' !== $profil['affiliate_tag'] && ( '' === $profil['amazon_url'] || preg_match( '~^https://www\.amazon\.[a-z.]+/?(\?tag=.*)?$~', $profil['amazon_url'] ) ) ) {
		$tld = array( 'de' => 'de', 'es' => 'es', 'fr' => 'fr', 'it' => 'it' );
		$sp  = isset( $profil['sprache'] ) ? $profil['sprache'] : 'en';
		$profil['amazon_url'] = 'https://www.amazon.' . ( isset( $tld[ $sp ] ) ? $tld[ $sp ] : 'com' ) . '/?tag=' . rawurlencode( $profil['affiliate_tag'] );
	}
	if ( empty( $profil['schwester_sprache'] ) && ! empty( $profil['schwester'] ) ) {
		$profil['schwester_sprache'] = $de ? 'en' : 'de';
	}
	$profil = apply_filters( 'ab_seo_profil', $profil );
	return $profil;
}

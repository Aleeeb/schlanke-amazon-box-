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
 * Das Profil der Seite.
 *
 * @return array
 */
function ab_seo_profil() {
	static $profil = null;
	if ( null !== $profil ) {
		return $profil;
	}
	$de = ab_seo_ist_deutsch();
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$host = preg_replace( '/^www\./', '', $host );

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
			'amazon_text'  => 'Amazon-Link zur Unterstützung',
			'ebay_url'     => 'https://www.ebay.de/?mkcid=1&mkrid=707-53477-19255-0&siteid=77&campid=5339273684&toolid=11800&mkevt=1',
			'ebay_text'    => 'eBay-Link zur Unterstützung',
			'affiliate_titel' => 'Unterstützung – ganz unkompliziert',
			'affiliate_text'  => 'Einige Links auf dieser Seite sind Affiliate-Links, unter anderem zu Amazon und eBay. Wenn Du darüber einkaufst, erhalte ich eine kleine Provision – für Dich bleibt der Preis gleich. Rattenhilfe steht für achtsamen Konsum und möglichst regionale Lösungen. Doch nicht alles ist immer vor Ort verfügbar. Wenn Du ohnehin bei Amazon oder eBay bestellst, kannst Du über diese Links ganz nebenbei diese unabhängigen Inhalte unterstützen. Speichere Dir die Links gern als Lesezeichen und nutze sie als Startpunkt für Deine Einkäufe – so stärkst Du Rattenhilfe dauerhaft, ohne Mehrkosten und ohne zusätzlichen Konsum.',
			'affiliate_nach'  => 'Nur, wenn Du ohnehin bestellst, und für Dich kostet es nichts extra',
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
			'artikel_seite' => 'articles',
		);
	}
	$profil['host'] = $host;
	// Einstellungen im Admin (1AB SEO & Social) gehen vor den festen Werten; leer = Standard. So überschreibt ein Update nichts.
	$opt = array(
		'ab_seo_amazon_text'  => 'amazon_text',
		'ab_seo_ebay_text'    => 'ebay_text',
		'ab_seo_ebay_url'     => 'ebay_url',
		'ab_seo_affiliate_nach' => 'affiliate_nach',
		'ab_seo_name'           => 'name', // 0.10.0: z. B. aus dem Yoast-Umzug.
		'ab_seo_beschreibung'   => 'beschreibung',
	);
	foreach ( $opt as $option => $schluessel ) {
		$wert = trim( (string) get_option( $option, '' ) );
		if ( '' !== $wert ) {
			$profil[ $schluessel ] = $wert;
		}
	}
	$tag = trim( (string) get_option( 'ab_seo_amazon_tag', '' ) );
	if ( '' !== $tag ) {
		$profil['affiliate_tag'] = $tag;
	}
	if ( '' !== $profil['affiliate_tag'] && false !== strpos( $profil['amazon_url'], 'amazon.' ) ) {
		$profil['amazon_url'] = 'https://' . ( $de ? 'www.amazon.de' : 'www.amazon.com' ) . '/?tag=' . rawurlencode( $profil['affiliate_tag'] );
	}
	$profil = apply_filters( 'ab_seo_profil', $profil );
	return $profil;
}

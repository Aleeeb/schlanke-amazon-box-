<?php
/**
 * Einrichtung: Menüs, Logo, Favicon, Seitenleiste und Fußzeile.
 * Läuft bei der Aktivierung und über Einstellungen → 1AB SEO („Einrichtung erneut anwenden“).
 *
 * @package AB_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datei aus dem Plugin in die Mediathek übernehmen.
 *
 * @param string $datei Dateiname unter assets/img.
 * @param string $titel Titel.
 * @return int Anhang-ID oder 0.
 */
function ab_seo_bild_uebernehmen( $datei, $titel ) {
	$quelle = AB_SEO_DIR . 'assets/img/' . $datei;
	if ( ! file_exists( $quelle ) ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( $datei );
	if ( ! $tmp || ! copy( $quelle, $tmp ) ) {
		return 0;
	}
	$id = media_handle_sideload( array( 'name' => $datei, 'tmp_name' => $tmp ), 0, $titel );
	if ( is_wp_error( $id ) ) {
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return 0;
	}
	update_post_meta( $id, '_wp_attachment_image_alt', $titel );
	return (int) $id;
}

/**
 * Logos der Organisationen von federhilfe.de in die eigene Mediathek holen.
 */
function ab_seo_org_logos() {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$ids = (array) get_option( 'ab_seo_logos', array() );
	foreach ( ab_seo_profil()['orgs'] as $key => $o ) {
		if ( empty( $o[4] ) || ( ! empty( $ids[ $key ] ) && get_post( $ids[ $key ] ) ) ) {
			continue;
		}
		$tmp = download_url( 'https://federhilfe.de/wp-content/uploads/' . $o[4], 30 );
		if ( is_wp_error( $tmp ) ) {
			continue;
		}
		$id = media_handle_sideload( array( 'name' => 'logo-' . $key . '-' . basename( $o[4] ), 'tmp_name' => $tmp ), 0, $o[0] . ' Logo' );
		if ( is_wp_error( $id ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			continue;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $o[0] );
		$ids[ $key ] = (int) $id;
	}
	update_option( 'ab_seo_logos', $ids );
}

/**
 * Seite per Pfad suchen (mit Alternativen).
 *
 * @param array $pfade Mögliche Pfade.
 * @return int ID oder 0.
 */
function ab_seo_seite( $pfade ) {
	foreach ( (array) $pfade as $pfad ) {
		$s = get_page_by_path( $pfad );
		if ( $s ) {
			return (int) $s->ID;
		}
	}
	return 0;
}

/**
 * Menü neu aufbauen.
 *
 * @param string $name  Menüname.
 * @param array  $punkte Liste von Punkten: array(type, object, id/ url, title, eltern-index).
 * @return int Menü-ID.
 */
function ab_seo_menue_bauen( $name, $punkte ) {
	$alt = wp_get_nav_menu_object( $name );
	if ( $alt ) {
		wp_delete_nav_menu( $alt->term_id );
	}
	$menue = wp_create_nav_menu( $name );
	if ( is_wp_error( $menue ) ) {
		return 0;
	}
	$ids = array();
	foreach ( $punkte as $i => $pt ) {
		$daten = array(
			'menu-item-title'     => $pt['title'],
			'menu-item-status'    => 'publish',
			'menu-item-parent-id' => isset( $pt['eltern'] ) ? (int) $ids[ $pt['eltern'] ] : 0,
		);
		if ( 'custom' === $pt['type'] ) {
			$daten['menu-item-type'] = 'custom';
			$daten['menu-item-url']  = $pt['url'];
		} else {
			$daten['menu-item-type']      = $pt['type'];
			$daten['menu-item-object']    = $pt['object'];
			$daten['menu-item-object-id'] = $pt['id'];
		}
		$ids[ $i ] = (int) wp_update_nav_menu_item( $menue, 0, $daten );
	}
	return (int) $menue;
}

/**
 * Hauptmenü und Fußmenü anlegen.
 */
function ab_seo_menues() {
	$p       = ab_seo_profil();
	$de      = ab_seo_ist_deutsch();
	$punkte  = array( array( 'type' => 'custom', 'url' => home_url( '/' ), 'title' => $p['menue_start'] ) );
	$eltern  = get_page_by_path( $p['artikel_seite'] );
	$gruppen = $de
		? array(
			array( 'Vorbeugen', array( 'praevention' ) ),
			array( 'Methoden', array( 'methoden' ) ),
			array( 'Natürliche Feinde', array( 'natuerliche-feinde' ) ),
			array( 'Arten', array( 'arten' ) ),
			array( 'Wissen', array( 'biologie' ) ),
			array( 'Mythen', array( 'mythen' ) ),
			array( $p['menue_mehr'], array( 'gift', 'lebensweise', 'randthemen', 'tierwohl', 'grundlagen', 'praxis', 'hausmittel' ) ),
		)
		: array(
			array( 'Prevention', array( 'praevention', 'prevention' ) ),
			array( 'Methods', array( 'methoden', 'methods' ) ),
			array( 'Natural predators', array( 'natuerliche-feinde', 'natural-predators' ) ),
			array( 'Species', array( 'arten', 'species' ) ),
			array( 'Knowledge', array( 'biologie', 'biology' ) ),
			array( 'Myths', array( 'mythen', 'myths' ) ),
			array( $p['menue_mehr'], array( 'gift', 'poison', 'lebensweise', 'lifestyle', 'randthemen', 'tierwohl', 'animal-welfare', 'grundlagen', 'basics', 'praxis', 'practice', 'hausmittel', 'home-remedies' ) ),
		);
	foreach ( $gruppen as $g ) {
		$kopf = count( $punkte );
		$terme = array();
		foreach ( $g[1] as $slug ) {
			$t = get_category_by_slug( $slug );
			if ( $t ) {
				$terme[] = $t;
			}
		}
		if ( ! $terme ) {
			continue;
		}
		$punkte[] = array( 'type' => 'taxonomy', 'object' => 'category', 'id' => $terme[0]->term_id, 'title' => $g[0] );
		$je = count( $terme ) > 1 ? 3 : 9;
		foreach ( $terme as $t ) {
			if ( count( $terme ) > 1 ) {
				$punkte[] = array( 'type' => 'taxonomy', 'object' => 'category', 'id' => $t->term_id, 'title' => $t->name, 'eltern' => $kopf );
			}
			$args = array( 'post_type' => 'page', 'posts_per_page' => $je, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids', 'category__in' => array( $t->term_id ) );
			if ( $eltern ) {
				$args['post_parent'] = $eltern->ID;
			}
			if ( count( $terme ) > 1 ) {
				continue; // Sammelmenü: nur Kategorien, damit es übersichtlich bleibt.
			}
			foreach ( get_posts( $args ) as $id ) {
				$punkte[] = array( 'type' => 'post_type', 'object' => 'page', 'id' => $id, 'title' => get_the_title( $id ), 'eltern' => $kopf );
			}
			$punkte[] = array( 'type' => 'taxonomy', 'object' => 'category', 'id' => $t->term_id, 'title' => $p['menue_alle_kat'] . ' →', 'eltern' => $kopf );
		}
	}
	$ueber = ab_seo_seite( array( $p['autor_seite'], 'ueber-mich', 'about', 'about-me' ) );
	if ( $ueber ) {
		$punkte[] = array( 'type' => 'post_type', 'object' => 'page', 'id' => $ueber, 'title' => $p['menue_ueber'] );
	}
	$haupt = ab_seo_menue_bauen( $de ? 'Hauptmenü' : 'Main menu', $punkte );

	$fuss = array( array( 'type' => 'custom', 'url' => home_url( '/' ), 'title' => $p['menue_start'] ) );
	$fuss_seiten = $de
		? array( array( 'Kontakt', array( 'kontakt' ) ), array( 'Datenschutz', array( 'datenschutz', 'datenschutzerklaerung' ) ), array( 'Impressum', array( 'impressum' ) ) )
		: array( array( 'Contact', array( 'contact', 'kontakt' ) ), array( 'Privacy policy', array( 'privacy-policy', 'privacy', 'datenschutz' ) ), array( 'Legal notice', array( 'legal-notice', 'imprint', 'impressum' ) ) );
	foreach ( $fuss_seiten as $f ) {
		$id = ab_seo_seite( $f[1] );
		if ( $id ) {
			$fuss[] = array( 'type' => 'post_type', 'object' => 'page', 'id' => $id, 'title' => $f[0] );
		}
	}
	$fussmenue = ab_seo_menue_bauen( $de ? 'Fußzeile' : 'Footer', $fuss );

	// Zusatzmenü für Fußzeilenspalte „Über uns“.
	$info = array();
	$info_seiten = $de
		? array( array( 'Über mich', array( 'ueber-mich' ) ), array( 'Bildnachweise', array( 'bildnachweise' ) ), array( 'Quellen und Methodik', array( 'quellen-und-methodik', 'methodik' ) ), array( 'Hinweise zur Nutzung', array( 'hinweise-zur-nutzung', 'haftungsausschluss' ) ) )
		: array( array( 'About me', array( 'about', 'about-me' ) ), array( 'Image credits', array( 'image-credits', 'bildnachweise' ) ), array( 'Sources and methods', array( 'sources-and-methods', 'methodology' ) ), array( 'Notes on use', array( 'notes-on-use', 'disclaimer' ) ) );
	foreach ( $info_seiten as $f ) {
		$id = ab_seo_seite( $f[1] );
		if ( $id ) {
			$info[] = array( 'type' => 'post_type', 'object' => 'page', 'id' => $id, 'title' => $f[0] );
		}
	}
	$infomenue = $info ? ab_seo_menue_bauen( $de ? 'Fußzeile Über uns' : 'Footer About', $info ) : 0;

	$orte = get_theme_mod( 'nav_menu_locations', array() );
	if ( $haupt ) {
		$orte['primary'] = $haupt;
	}
	if ( $fussmenue ) {
		$orte['footer'] = $fussmenue;
	}
	set_theme_mod( 'nav_menu_locations', $orte );
	return (int) $infomenue;
}

/**
 * Logo und Seitenkennung (Favicon) setzen.
 */
function ab_seo_logo() {
	$p = ab_seo_profil();
	if ( ! get_theme_mod( 'custom_logo' ) ) {
		$id = ab_seo_bild_uebernehmen( 'logo.png', $p['name'] . ' – ' . $p['slogan'] );
		if ( $id ) {
			set_theme_mod( 'custom_logo', $id );
		}
	}
	if ( ! get_option( 'site_icon' ) ) {
		$id = ab_seo_bild_uebernehmen( 'site-icon.png', $p['name'] . ' Icon' );
		if ( $id ) {
			update_option( 'site_icon', $id );
		}
	}
	if ( 'Just another WordPress site' === get_option( 'blogdescription' ) ) {
		update_option( 'blogdescription', $p['slogan'] );
	}
}

/**
 * Widgets in Seitenleiste und Fußzeile setzen.
 *
 * @param int $infomenue ID des Fußzeilen-Info-Menüs.
 */
function ab_seo_widgets_setzen( $infomenue ) {
	$p   = ab_seo_profil();
	$de  = ab_seo_ist_deutsch();
	$sb  = get_option( 'sidebars_widgets', array() );
	$neu = array();

	$opt = function ( $basis, $daten ) use ( &$neu ) {
		$o = array( 2 => $daten, '_multiwidget' => 1 );
		update_option( 'widget_' . $basis, $o );
		return $basis . '-2';
	};

	$sb['sidebar-1']  = array( $opt( 'ab_affiliate', array( 'titel' => '' ) ) );
	$sidebar_natur    = $opt( 'ab_natur', array( 'titel' => '', 'nur' => '' ) );
	$sb['sidebar-1'][] = $sidebar_natur;

	$werte = '<ul>';
	foreach ( $p['fuss_werte'] as $w ) {
		$werte .= '<li>' . esc_html( $w ) . '</li>';
	}
	$werte .= '</ul><p><strong>' . esc_html( $p['fuss_slogan'] ) . '</strong></p><p>' . esc_html( $p['fuss_text'] ) . '</p>';
	update_option( 'widget_custom_html', array( 2 => array( 'title' => $p['fuss_titel'], 'content' => $werte ), '_multiwidget' => 1 ) );
	$sb['footer-1'] = array( 'custom_html-2' );

	if ( $infomenue ) {
		update_option( 'widget_nav_menu', array( 2 => array( 'title' => $p['fuss_ueber'], 'nav_menu' => $infomenue ), '_multiwidget' => 1 ) );
		$sb['footer-2'] = array( 'nav_menu-2' );
	}
	update_option( 'widget_ab_natur', array(
		2 => array( 'titel' => '', 'nur' => '' ),
		3 => array( 'titel' => $p['natur_titel'], 'nur' => implode( ',', array_slice( array_keys( $p['orgs'] ), 0, 2 ) ) ),
		'_multiwidget' => 1,
	) );
	$sb['footer-3'] = array( 'ab_natur-3' );
	update_option( 'widget_ab_social', array( 2 => array( 'titel' => $p['fuss_unterstuetzen'] ), '_multiwidget' => 1 ) );
	$sb['footer-4'] = array( 'ab_social-2' );

	update_option( 'sidebars_widgets', $sb );
}

/**
 * Alles einrichten.
 */
function ab_seo_einrichten() {
	ab_seo_logo();
	ab_seo_org_logos();
	$info = ab_seo_menues();
	ab_seo_widgets_setzen( $info );
	update_option( 'ab_seo_eingerichtet', AB_SEO_VERSION );
}

/**
 * Aktivierung.
 */
function ab_seo_aktivierung() {
	if ( ! get_option( 'ab_seo_eingerichtet' ) ) {
		ab_seo_einrichten();
	}
	flush_rewrite_rules();
}

/**
 * Einstellungsseite mit Schalter „Einrichtung erneut anwenden“ und Social-Profilen.
 */
add_action(
	'admin_menu',
	function () {
		// 0.7.0: Hauptmenü „1AB SEO“ in der Reihe der 1AB-Menüs (Affiliate 58, Statistik/Speed 58.5, Spamschutz 58.6); Ampel ist ein Reiter darin.
		add_menu_page( '1AB SEO & Social', '1AB SEO', 'manage_options', 'ab-seo', 'ab_seo_haupt', 'dashicons-search', '58.7' );
	}
);

/**
 * Reiter-Leiste (Einstellungen / SEO-Ampel).
 *
 * @param string $aktiv 'einstellungen' oder 'ampel'.
 */
function ab_seo_reiter( $aktiv ) {
	$r = array(
		'einstellungen' => 'Einstellungen',
		'ampel'         => 'SEO-Ampel und GEO-Check',
		'links'         => 'Interne Links',
		'kannibal'      => 'Kannibalisierung',
	);
	echo '<h2 class="nav-tab-wrapper" style="margin-bottom:12px">';
	foreach ( $r as $k => $t ) {
		echo '<a class="nav-tab' . ( $k === $aktiv ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=ab-seo&tab=' . $k ) ) . '">' . esc_html( $t ) . '</a>';
	}
	echo '</h2>';
}

/**
 * Hauptseite: wählt den Reiter.
 */
function ab_seo_haupt() {
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'einstellungen'; // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'ampel' === $tab && function_exists( 'ab_seo_ampel_seite' ) ) {
		ab_seo_ampel_seite();
	} elseif ( 'kannibal' === $tab && function_exists( 'ab_seo_kb_seite' ) ) {
		ab_seo_kb_seite();
	} elseif ( 'links' === $tab && function_exists( 'ab_seo_links_seite' ) ) {
		ab_seo_links_seite();
	} else {
		ab_seo_einstellungen();
	}
}
add_action(
	'admin_init',
	function () {
		register_setting( 'ab_seo', 'ab_seo_social', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
		register_setting( 'ab_seo', 'ab_seo_og_bild', array( 'sanitize_callback' => 'absint' ) );
		register_setting( 'ab_seo', 'ab_seo_amazon_text', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ab_seo', 'ab_seo_ebay_text', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ab_seo', 'ab_seo_amazon_tag', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ab_seo', 'ab_seo_ebay_url', array( 'sanitize_callback' => 'esc_url_raw' ) );
		register_setting( 'ab_seo', 'ab_seo_affiliate_nach', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	}
);

function ab_seo_einstellungen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['ab_seo_sb'] ) && check_admin_referer( 'ab_seo_sb', '_wpnonce_sb' ) && function_exists( 'ab_seo_seitenleiste_setzen' ) ) {
		echo '<div class="notice notice-success"><p>' . esc_html( ab_seo_seitenleiste_setzen() ) . '</p></div>';
	}
	if ( isset( $_POST['ab_seo_robots'] ) && check_admin_referer( 'ab_seo_robots' ) ) {
		echo '<div class="notice notice-info"><p>' . esc_html( ab_seo_robots_sichern() ) . '</p></div>';
	}
	if ( ab_seo_robots_dateien() ) {
		echo '<div class="notice notice-warning"><p>Im Hauptordner liegt eine echte <code>robots.txt</code>. Sie verdeckt die von WordPress (mit Sitemap-Zeile). <form method="post" style="display:inline">';
		wp_nonce_field( 'ab_seo_robots' );
		echo '<button class="button" name="ab_seo_robots" value="1">Alte robots.txt sichern und ersetzen</button></form></p></div>';
	}
	if ( isset( $_POST['ab_seo_neu'] ) && check_admin_referer( 'ab_seo_neu' ) ) {
		ab_seo_einrichten();
		echo '<div class="notice notice-success"><p>Einrichtung angewendet: Menüs, Logo, Seitenleiste, Fußzeile.</p></div>';
	}
	echo '<div class="wrap"><h1>1AB SEO &amp; Social</h1>';
	ab_seo_reiter( 'einstellungen' );
	echo '<p class="description">Pfad: ' . esc_html( ABSPATH ) . ' · Dokumentenstamm: ' . esc_html( isset( $_SERVER['DOCUMENT_ROOT'] ) ? wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) : '?' ) . '</p>'; // phpcs:ignore WordPress.Security
	echo '<form method="post" action="options.php">';
	settings_fields( 'ab_seo' );
	echo '<h2>Weitere Social-Profile</h2><p>Eine Adresse je Zeile im Format <code>Name|https://…</code>. Sie erscheinen im Widget „Social links“ und im Schema (sameAs).</p>';
	echo '<textarea name="ab_seo_social" rows="6" class="large-text code">' . esc_textarea( (string) get_option( 'ab_seo_social', '' ) ) . '</textarea>';
	echo '<h2>Standardbild zum Teilen</h2><p>Nummer eines Bildes aus der Mediathek. Es erscheint bei Facebook, WhatsApp und in der Suche, wenn eine Seite kein Beitragsbild hat. Leer = Logo.</p>';
	echo '<input type="number" min="0" name="ab_seo_og_bild" value="' . esc_attr( (string) get_option( 'ab_seo_og_bild', '' ) ) . '" class="regular-text">';
	$p = ab_seo_profil();
	echo '<h2>Affiliate-Knöpfe (Seitenleiste und Fuß)</h2><p>Leer lassen = Standardwert des Plugins. Was hier steht, bleibt bei Updates erhalten.</p><table class="form-table"><tbody>';
	$felder = array(
		'ab_seo_amazon_text'    => array( 'Text Amazon-Knopf', $p['amazon_text'] ),
		'ab_seo_ebay_text'      => array( 'Text eBay-Knopf', $p['ebay_text'] ),
		'ab_seo_amazon_tag'     => array( 'Amazon-Partner-ID', $p['affiliate_tag'] ),
		'ab_seo_ebay_url'       => array( 'eBay-Adresse (mit Partner-Parametern)', $p['ebay_url'] ),
		'ab_seo_affiliate_nach' => array( 'Satz unter den Knöpfen', $p['affiliate_nach'] ),
	);
	foreach ( $felder as $name => $f ) {
		echo '<tr><th><label for="' . esc_attr( $name ) . '">' . esc_html( $f[0] ) . '</label></th><td><input type="text" class="large-text" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) get_option( $name, '' ) ) . '" placeholder="' . esc_attr( $f[1] ) . '"></td></tr>';
	}
	echo '</tbody></table>';
	do_action( 'ab_seo_einstellungen_felder' ); // 0.5.0: z. B. Weiterleitungen (inc/weiterleitungen.php).
	submit_button();
	echo '</form><hr><h2>Prüfen</h2><p><a href="' . esc_url( home_url( '/wp-sitemap.xml' ) ) . '" target="_blank" rel="noopener">Sitemap</a> · <a href="' . esc_url( home_url( '/llms.txt' ) ) . '" target="_blank" rel="noopener">llms.txt</a> · <a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">robots.txt</a></p><hr><form method="post">';
	wp_nonce_field( 'ab_seo_neu' );
	echo '<h2>Seitenleiste</h2><p>Baut die Seitenleiste neu auf: Suche, Themenlisten (Soforthilfe, Methoden, Arten, Helfer, Mythen, Verhalten, Gesundheit), zwei Produkt-Widgets mit Rotation, Hinweis und Naturschutz. Die Fußzeile bleibt unberührt.</p>';
	echo '<p><button class="button button-primary" name="ab_seo_sb" value="1" formaction="">Seitenleiste einrichten</button></p>';
	echo '<input type="hidden" name="_wpnonce_sb" value="' . esc_attr( wp_create_nonce( 'ab_seo_sb' ) ) . '">';
	echo '<h2>Einrichtung</h2><p>Baut Hauptmenü, Fußmenü, Logo, Seitenleiste und Fußzeilen-Widgets neu auf (überschreibt die Widgets dieser Bereiche; danach „Seitenleiste einrichten“ erneut drücken).</p>';
	echo '<p><button class="button button-secondary" name="ab_seo_neu" value="1">Einrichtung erneut anwenden</button></p></form></div>';
}

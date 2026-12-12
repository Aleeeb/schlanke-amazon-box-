<?php
// Testdaten für das Theme Tierhilfe (nur Testumgebung).
$_SERVER['HTTP_HOST'] = 'localhost:8099';
require '/root/wp/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
switch_theme( 'tierhilfe' );
update_option( 'WPLANG', 'de_DE' );
update_option( 'blogdescription', 'Sanfte Hilfe gegen Schnecken im Garten' );
update_option( 'thread_comments', 1 );
$ids = array();
foreach ( array( 1, 2, 3, 4 ) as $n ) {
	$tmp = wp_tempnam(); copy( "/root/bilder/bild$n.jpg", $tmp );
	$id = media_handle_sideload( array( 'name' => "garten-$n.jpg", 'tmp_name' => $tmp ), 0, "Gartenbild $n" );
	$ids[ $n ] = $id;
}
$inhalt = file_get_contents( '/root/test/beispiel-inhalt.html' );
$inhalt = str_replace( '[bild]', '<!-- wp:image {"id":' . $ids[1] . ',"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="' . wp_get_attachment_image_url( $ids[1], 'large' ) . '" alt="Beet mit Salat" class="wp-image-' . $ids[1] . '"/><figcaption class="wp-element-caption">Ein Beet mit Schneckenzaun</figcaption></figure><!-- /wp:image -->', $inhalt );
foreach ( $ids as $n => $id ) { $inhalt = str_replace( "[bild{$n}url]", wp_get_attachment_image_url( $id, 'medium' ), $inhalt ); }
$kat = array();
foreach ( array( 'Schneckenabwehr', 'Natürliche Helfer', 'Hochbeet', 'Ratgeber' ) as $k ) { $kat[] = wp_insert_term( $k, 'category' )['term_id']; }
$titel = array( 'Schnecken sanft vertreiben: 12 Wege ohne Gift', 'Igel im Garten willkommen heißen', 'Hochbeet schneckensicher bauen', 'Laufenten als natürliche Helfer', 'Kaffeesatz gegen Schnecken: Mythos oder Hilfe?', 'Kupferband richtig anbringen', 'Schneckenzaun im Test', 'Welche Pflanzen Schnecken meiden' );
$erster = 0;
foreach ( $titel as $i => $t ) {
	$p = wp_insert_post( array( 'post_title' => $t, 'post_status' => 'publish', 'post_content' => 0 === $i ? $inhalt : '<!-- wp:paragraph --><p>' . str_repeat( 'Ein kurzer Beispieltext über sanfte Wege im Garten. ', 8 ) . '</p><!-- /wp:paragraph -->', 'post_category' => array( $kat[ $i % 4 ] ), 'post_date' => gmdate( 'Y-m-d H:i:s', time() - $i * 86400 ) ) );
	set_post_thumbnail( $p, $ids[ ( $i % 4 ) + 1 ] );
	if ( 0 === $i ) { $erster = $p; }
}
$c1 = wp_insert_comment( array( 'comment_post_ID' => $erster, 'comment_author' => 'Gabi', 'comment_content' => 'Danke für die Tipps! Das Kupferband hat bei mir gut funktioniert.', 'comment_approved' => 1 ) );
wp_insert_comment( array( 'comment_post_ID' => $erster, 'comment_author' => 'Alexander', 'comment_content' => 'Schön zu hören, Gabi!', 'comment_parent' => $c1, 'comment_approved' => 1 ) );
$seiten = array();
foreach ( array( 'Über uns', 'Kontakt', 'Impressum', 'Datenschutz' ) as $t ) { $seiten[ $t ] = wp_insert_post( array( 'post_title' => $t, 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '<!-- wp:paragraph --><p>Beispieltext für die Seite ' . $t . '.</p><!-- /wp:paragraph -->' ) ); }
$lw = wp_insert_post( array( 'post_title' => 'Blöcke-Startseite', 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '<!-- wp:html --><div class="mh-hero"><h1>Maulwurfhilfe – Schütze Deinen Garten</h1><p>Sanft und ohne Fallen.</p><p><a class="mh-btn" href="#">Tier sicher bestimmen</a></p></div><!-- /wp:html --><!-- wp:paragraph --><p>Inhalt unter dem Hero.</p><!-- /wp:paragraph -->' ) );
update_post_meta( $lw, '_wp_page_template', 'page-templates/leinwand.php' );
// Menüs.
$m = wp_create_nav_menu( 'Hauptmenü' );
$add = function ( $menu, $titel, $url, $eltern = 0 ) { return wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => $titel, 'menu-item-url' => $url, 'menu-item-status' => 'publish', 'menu-item-parent-id' => $eltern ) ); };
$add( $m, 'Start', home_url( '/' ) );
$a = $add( $m, 'Schneckenabwehr', home_url( '/?cat=' . $kat[0] ) );
$add( $m, 'Schneckenzaun', home_url( '/?p=' . $erster ), $a ); $add( $m, 'Kupferband', home_url( '/?p=' . $erster ), $a ); $add( $m, 'Pflanzen, die Schnecken meiden', home_url( '/?p=' . $erster ), $a );
$b = $add( $m, 'Natürliche Helfer', home_url( '/?cat=' . $kat[1] ) );
$add( $m, 'Igel', home_url( '/?p=' . $erster ), $b ); $add( $m, 'Laufenten', home_url( '/?p=' . $erster ), $b );
$add( $m, 'Ratgeber', home_url( '/?cat=' . $kat[3] ) );
$add( $m, 'Über uns', get_permalink( $seiten['Über uns'] ) );
$add( $m, 'Kontakt', get_permalink( $seiten['Kontakt'] ) );
$f = wp_create_nav_menu( 'Footer' );
foreach ( array( 'Über uns', 'Kontakt', 'Impressum', 'Datenschutz' ) as $t ) { $add( $f, $t, get_permalink( $seiten[ $t ] ) ); }
set_theme_mod( 'nav_menu_locations', array( 'primary' => $m, 'footer' => $f ) );
// Widgets.
update_option( 'widget_search', array( 2 => array( 'title' => '' ), '_multiwidget' => 1 ) );
update_option( 'widget_recent-posts', array( 2 => array( 'title' => 'Neu im Blog', 'number' => 5 ), 3 => array( 'title' => 'Neueste Ratgeber', 'number' => 4 ), '_multiwidget' => 1 ) );
update_option( 'widget_categories', array( 2 => array( 'title' => 'Themen', 'count' => 0 ), '_multiwidget' => 1 ) );
update_option( 'widget_nav_menu', array( 2 => array( 'title' => 'Mehr erfahren', 'nav_menu' => $f ), '_multiwidget' => 1 ) );
update_option( 'widget_custom_html', array(
	2 => array( 'title' => '', 'content' => '<div class="sh-danke th-dank"><h3 class="th-dank__titel">Danke, dass du hilfst</h3><p>Unterstütze uns ohne Mehrkosten über diese Links.</p><div class="wp-block-buttons"><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#">Bei Amazon einkaufen</a></div></div></div>' ),
	3 => array( 'title' => 'Über uns', 'content' => '<p>Wir zeigen sanfte Wege im Garten, ohne Gift und ohne Tierleid.</p>' ),
	4 => array( 'title' => 'Mitglied werden', 'content' => '<p>Gemeinsam für mehr Tierschutz im Garten.</p><p><a class="th-knopf" href="#">Jetzt mitmachen</a></p>' ),
	'_multiwidget' => 1 ) );
update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'search-2', 'categories-2', 'recent-posts-2', 'custom_html-2' ), 'th-mitlaufend' => array( 'custom_html-4' ), 'footer-1' => array( 'custom_html-3' ), 'footer-2' => array( 'nav_menu-2' ), 'footer-3' => array( 'recent-posts-3' ), 'array_version' => 3 ) );
// Theme-Einstellungen.
set_theme_mod( 'th_hero_bild', $ids[1] );
set_theme_mod( 'th_hero_titel', 'Schnecken sanft vom Beet fernhalten' );
set_theme_mod( 'th_hero_text', 'Ohne Gift, ohne Tierleid: Wege, die wirklich helfen und den Garten lebendig lassen.' );
set_theme_mod( 'th_hero_knopf1_text', 'Welche Methode passt zu dir?' );
set_theme_mod( 'th_hero_knopf1_url', home_url( '/?p=' . $erster ) );
set_theme_mod( 'th_hero_knopf2_text', 'Alle Ratgeber' );
set_theme_mod( 'th_hero_knopf2_url', home_url( '/?cat=' . $kat[3] ) );
set_theme_mod( 'th_kopf_knopf_text', 'Spenden' );
set_theme_mod( 'th_kopf_knopf_url', get_permalink( $seiten['Über uns'] ) );
echo "erster=$erster leinwand=$lw\n";

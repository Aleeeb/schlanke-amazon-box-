<?php
// Tierhilfe – Prototyp 0.2.0
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'after_setup_theme', function () {
	load_theme_textdomain( 'tierhilfe', get_template_directory() . '/languages' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'custom-logo', array( 'height' => 96, 'width' => 320, 'flex-width' => true, 'flex-height' => true ) );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'align-wide' );
	register_nav_menus( array(
		'haupt'  => __( 'Hauptmenü', 'tierhilfe' ),
		'footer' => __( 'Footer-Menü', 'tierhilfe' ),
	) );
} );

add_action( 'widgets_init', function () {
	register_sidebar( array(
		'name'          => __( 'Seitenleiste', 'tierhilfe' ),
		'id'            => 'seitenleiste',
		'before_widget' => '<section id="%1$s" class="widget %2$s">',
		'after_widget'  => '</section>',
		'before_title'  => '<h2 class="widget-title">',
		'after_title'   => '</h2>',
	) );
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'tierhilfe', get_stylesheet_uri(), array(), wp_get_theme()->get( 'Version' ) );
	$farbe = get_theme_mod( 'tierhilfe_farbe', '#2f6b4f' );
	wp_add_inline_style( 'tierhilfe', ':root{--farbe:' . esc_attr( $farbe ) . '}' );
} );

// Leitfarbe pro Seite im Customizer
add_action( 'customize_register', function ( $c ) {
	$c->add_section( 'tierhilfe', array( 'title' => __( 'Tierhilfe', 'tierhilfe' ) ) );
	$c->add_setting( 'tierhilfe_farbe', array( 'default' => '#2f6b4f', 'sanitize_callback' => 'sanitize_hex_color' ) );
	$c->add_control( new WP_Customize_Color_Control( $c, 'tierhilfe_farbe', array(
		'label' => __( 'Leitfarbe', 'tierhilfe' ), 'section' => 'tierhilfe',
	) ) );
} );

// Unnötiges Laden vermeiden
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'wp_head', 'wp_generator' );

// Feste Texte ohne Sprachdateien (de/es/en/fr), Fallback Englisch
function tierhilfe_t( $key ) {
	static $t = array(
		'menu'    => array( 'de' => 'Menü', 'es' => 'Menú', 'en' => 'Menu', 'fr' => 'Menu' ),
		'skip'    => array( 'de' => 'Zum Inhalt springen', 'es' => 'Saltar al contenido', 'en' => 'Skip to content', 'fr' => 'Aller au contenu' ),
		'comments'=> array( 'de' => 'Kommentare', 'es' => 'Comentarios', 'en' => 'Comments', 'fr' => 'Commentaires' ),
		'more'    => array( 'de' => 'Weiterlesen', 'es' => 'Leer más', 'en' => 'Read more', 'fr' => 'Lire la suite' ),
		'latest'  => array( 'de' => 'Neueste Ratgeber', 'es' => 'Últimas guías', 'en' => 'Latest guides', 'fr' => 'Derniers guides' ),
		'notfound'=> array( 'de' => 'Seite nicht gefunden', 'es' => 'Página no encontrada', 'en' => 'Page not found', 'fr' => 'Page introuvable' ),
		'kicker'  => array( 'de' => 'Sanft und wirksam', 'es' => 'Suave y eficaz', 'en' => 'Gentle and effective', 'fr' => 'Doux et efficace' ),
		'cta'     => array( 'de' => 'Methoden entdecken', 'es' => 'Descubrir los métodos', 'en' => 'Discover the methods', 'fr' => 'Découvrir les méthodes' ),
		'footer_links' => array( 'de' => 'Rechtliches', 'es' => 'Información', 'en' => 'Information', 'fr' => 'Informations' ),
		'footer_support' => array( 'de' => 'Unterstützen', 'es' => 'Apoyar', 'en' => 'Support', 'fr' => 'Soutenir' ),
		'footer_note' => array( 'de' => 'Einige Links sind Partnerlinks. Für dich ändert sich nichts am Preis.', 'es' => 'Algunos enlaces son de afiliados. Para ti no cambia el precio.', 'en' => 'Some links are affiliate links. The price stays the same for you.', 'fr' => 'Certains liens sont affiliés. Le prix reste le même pour vous.' ),
		'popular' => array( 'de' => 'Beliebte Ratgeber', 'es' => 'Guías populares', 'en' => 'Popular guides', 'fr' => 'Guides populaires' ),
		'cats' => array( 'de' => 'Ratgeber', 'es' => 'Guías', 'en' => 'Guides', 'fr' => 'Guides' ),
		'recent' => array( 'de' => 'Neu im Blog', 'es' => 'Novedades', 'en' => 'Latest', 'fr' => 'Nouveautés' ),
		'tip' => array( 'de' => 'Tipp des Tages', 'es' => 'Consejo del día', 'en' => 'Tip of the day', 'fr' => 'Astuce du jour' ),
		'support_t' => array( 'de' => 'Unterstützen, ganz einfach', 'es' => 'Apoyar, de forma sencilla', 'en' => 'Support us, simply', 'fr' => 'Soutenir, simplement' ),
		'amazon' => array( 'de' => 'Bei Amazon einkaufen', 'es' => 'Comprar en Amazon', 'en' => 'Shop on Amazon', 'fr' => 'Acheter sur Amazon' ),
		'ebay' => array( 'de' => 'Bei eBay einkaufen', 'es' => 'Comprar en eBay', 'en' => 'Shop on eBay', 'fr' => 'Acheter sur eBay' ),
		'search' => array( 'de' => 'Suchen', 'es' => 'Buscar', 'en' => 'Search', 'fr' => 'Rechercher' ),
		'top' => array( 'de' => 'Nach oben', 'es' => 'Subir', 'en' => 'Back to top', 'fr' => 'Haut de page' ),
		'chips'   => array( 'de' => 'Ohne Gift|Ohne Tierleid|Wirksam', 'es' => 'Sin veneno|Sin crueldad|Eficaz', 'en' => 'No poison|No cruelty|Effective', 'fr' => 'Sans poison|Sans cruauté|Efficace' ),
	);
	$l = substr( determine_locale(), 0, 2 );
	if ( ! isset( $t[ $key ] ) ) { return ''; }
	return $t[ $key ][ $l ] ?? $t[ $key ]['en'];
}

// Hero-Einstellungen
add_action( 'customize_register', function ( $c ) {
	$felder = array(
		'hero_kicker' => array( 'Kleine Zeile über der Überschrift', 'sanitize_text_field' ),
		'hero_titel'  => array( 'Überschrift (Wort in *Sternen* wird hervorgehoben)', 'sanitize_text_field' ),
		'hero_text'   => array( 'Untertitel', 'sanitize_text_field' ),
		'hero_knopf'  => array( 'Knopf-Text', 'sanitize_text_field' ),
		'hero_link'   => array( 'Knopf-Link (z. B. #ratgeber)', 'esc_url_raw' ),
		'amazon_url'  => array( 'Amazon-Partnerlink (Startseite/Seitenleiste/Footer)', 'esc_url_raw' ),
		'ebay_url'    => array( 'eBay-Partnerlink', 'esc_url_raw' ),
		'hero_stil'   => array( 'Header-Stil: leer = ruhig, "mutig" = groß und kräftig', 'sanitize_text_field' ),
		'hero_bild'   => array( 'Hintergrundbild-URL (optional, sonst nur Farbverlauf)', 'esc_url_raw' ),
	);
	foreach ( $felder as $id => $d ) {
		$c->add_setting( 'tierhilfe_' . $id, array( 'default' => '', 'sanitize_callback' => $d[1] ) );
		$c->add_control( 'tierhilfe_' . $id, array( 'label' => $d[0], 'section' => 'tierhilfe', 'type' => 'text' ) );
	}
	$c->add_setting( 'tierhilfe_farbe2', array( 'default' => '#3f9a6b', 'sanitize_callback' => 'sanitize_hex_color' ) );
	$c->add_control( new WP_Customize_Color_Control( $c, 'tierhilfe_farbe2', array( 'label' => 'Zweitfarbe', 'section' => 'tierhilfe' ) ) );
	$c->add_setting( 'tierhilfe_akzent', array( 'default' => '#f2b84b', 'sanitize_callback' => 'sanitize_hex_color' ) );
	$c->add_control( new WP_Customize_Color_Control( $c, 'tierhilfe_akzent', array( 'label' => 'Akzentfarbe (Knöpfe)', 'section' => 'tierhilfe' ) ) );
} );

function tierhilfe_opt( $name, $fallback ) {
	$v = get_theme_mod( 'tierhilfe_' . $name, '' );
	return '' !== $v ? $v : $fallback;
}

// Zusätzliche Farben
add_action( 'wp_enqueue_scripts', function () {
	wp_add_inline_style( 'tierhilfe', ':root{--farbe2:' . esc_attr( tierhilfe_opt( 'farbe2', '#3f9a6b' ) ) . ';--akzent:' . esc_attr( tierhilfe_opt( 'akzent', '#f2b84b' ) ) . '}' );
}, 20 );

// Seitenleiste: zwei Plätze für Tests (A/B) plus fester Bereich
add_action( 'widgets_init', function () {
	foreach ( array( 'seitenleiste-a' => 'Seitenleiste Variante A (alle sehen das, außer B-Besucher)', 'seitenleiste-b' => 'Seitenleiste Variante B (nur Hälfte der Besucher)', 'seitenleiste-fest' => 'Seitenleiste fest (klebt beim Scrollen)' ) as $id => $n ) {
		register_sidebar( array( 'name' => $n, 'id' => $id, 'before_widget' => '<section id="%1$s" class="widget %2$s">', 'after_widget' => '</section>', 'before_title' => '<h2 class="widget-title">', 'after_title' => '</h2>' ) );
	}
} );

// A/B-Zuordnung: ein Mini-Skript im Kopf, kein Cookie, nur localStorage (Cache-sicher).
// ?ab=a oder ?ab=b erzwingt eine Variante zum Ansehen.
add_action( 'wp_head', function () {
	echo '<script>try{var d=document.documentElement,p=location.search.match(/[?&]ab=([ab])/),v=p?p[1]:localStorage.th_ab;if(!v){v=Math.random()<.5?"a":"b"}localStorage.th_ab=v;d.className+=" ab-"+v}catch(e){}</script>' . "\n";
}, 1 );

add_action( 'widgets_init', function () {
	register_sidebar( array( 'name' => 'Footer rechts', 'id' => 'footer-spalte', 'before_widget' => '<div class="widget">', 'after_widget' => '</div>', 'before_title' => '<h2>', 'after_title' => '</h2>' ) );
} );

add_filter( 'body_class', function ( $c ) { return $c; } );

add_action( 'customize_register', function ( $c ) {
	$c->add_setting( 'tierhilfe_tipps', array( 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ) );
	$c->add_control( 'tierhilfe_tipps', array( 'label' => 'Tipps des Tages (ein Tipp pro Zeile, wechselt täglich)', 'section' => 'tierhilfe', 'type' => 'textarea' ) );
	$c->add_setting( 'tierhilfe_dank', array( 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ) );
	$c->add_control( 'tierhilfe_dank', array( 'label' => 'Text der Dank-Karte (leer = nur Titel und Knöpfe)', 'section' => 'tierhilfe', 'type' => 'textarea' ) );
} );

// Dank-Karte, Tipp des Tages, Kategorien, Neueste (zwischengespeichert, kaum Last)
function tierhilfe_dank_karte() {
	$a = tierhilfe_opt( 'amazon_url', '' );
	$e = tierhilfe_opt( 'ebay_url', '' );
	if ( ! $a && ! $e ) { return; }
	echo '<section class="widget"><div class="dank"><p class="dank-titel">' . esc_html( tierhilfe_t( 'support_t' ) ) . '</p>';
	$t = tierhilfe_opt( 'dank', '' );
	if ( $t ) { echo '<p>' . esc_html( $t ) . '</p>'; }
	echo '<p class="uh-btns">';
	if ( $a ) { echo '<a href="' . esc_url( $a ) . '" target="_blank" rel="noopener nofollow sponsored">' . esc_html( tierhilfe_t( 'amazon' ) ) . '</a>'; }
	if ( $e ) { echo '<a href="' . esc_url( $e ) . '" target="_blank" rel="noopener nofollow sponsored">' . esc_html( tierhilfe_t( 'ebay' ) ) . '</a>'; }
	echo '</p><p class="uh-note">' . esc_html( tierhilfe_t( 'footer_note' ) ) . '</p></div></section>';
}

function tierhilfe_tipp_des_tages() {
	$zeilen = array_values( array_filter( array_map( 'trim', explode( "\n", tierhilfe_opt( 'tipps', '' ) ) ) ) );
	if ( ! $zeilen ) { return; }
	$tipp = $zeilen[ (int) wp_date( 'z' ) % count( $zeilen ) ];
	echo '<section class="widget tipp"><span class="test-marke">' . esc_html( tierhilfe_t( 'tip' ) ) . '</span><p style="margin:.3rem 0 0">' . esc_html( $tipp ) . '</p></section>';
}

function tierhilfe_kategorien( $n = 8 ) {
	$cats = get_transient( 'tierhilfe_cats' );
	if ( false === $cats ) {
		$cats = get_categories( array( 'orderby' => 'count', 'order' => 'DESC', 'number' => 12, 'hide_empty' => true ) );
		$cats = array_values( array_filter( $cats, function ( $c ) { return 1 !== (int) $c->term_id && 'uncategorized' !== $c->slug; } ) );
		set_transient( 'tierhilfe_cats', $cats, 12 * HOUR_IN_SECONDS );
	}
	return array_slice( $cats, 0, $n );
}

function tierhilfe_neueste( $n = 5 ) {
	$ids = get_transient( 'tierhilfe_neu' );
	if ( false === $ids ) {
		$ids = get_posts( array( 'numberposts' => 8, 'fields' => 'ids', 'no_found_rows' => true, 'ignore_sticky_posts' => true ) );
		set_transient( 'tierhilfe_neu', $ids, 6 * HOUR_IN_SECONDS );
	}
	return array_slice( $ids, 0, $n );
}
add_action( 'save_post', function () { delete_transient( 'tierhilfe_neu' ); delete_transient( 'tierhilfe_cats' ); } );

<?php
/**
 * Tierhilfe – Seitenleiste mitwachsen lassen (Option „leiste_wachsen“).
 *
 * Aufgabe: Ist ein Artikel länger als die Seitenleiste, füllt js/th-leiste.js sie unten mit weiteren Artikelempfehlungen
 * und zusätzlichen Produktplätzen (1AB Affiliate Help, insgesamt höchstens 5, nie doppelt). Der Vorrat
 * an Artikeln kommt mit der Seite (template-Element, keine zusätzliche Abfrage, Bilder laden erst beim Näherkommen).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gilt das Mitwachsen auf dieser Ansicht?
 *
 * @return bool
 */
function tierhilfe_leiste_waechst() {
	return tierhilfe_wert( 'leiste_wachsen' ) && is_singular() && ! is_front_page() && is_active_sidebar( 'sidebar-1' );
}

/**
 * Skript und Gestaltung.
 */
function tierhilfe_leiste_dateien() {
	if ( ! tierhilfe_leiste_waechst() ) {
		return;
	}
	wp_enqueue_script(
		'tierhilfe-leiste',
		get_template_directory_uri() . '/js/th-leiste.js',
		array(),
		tierhilfe_version(),
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
	wp_add_inline_style( 'tierhilfe', '.th-mini{display:flex;gap:.8rem;align-items:center;margin:.75rem 0 0;color:inherit;text-decoration:none;font-weight:600;font-size:.93rem;line-height:1.35}.th-mini img{flex:none;width:84px;height:64px;object-fit:cover;border-radius:10px}.th-mini:hover{color:var(--th-leit)}' );
}
add_action( 'wp_enqueue_scripts', 'tierhilfe_leiste_dateien', 30 );

/**
 * Vorrat an Empfehlungen: bei Seiten die Geschwisterseiten, bei Beiträgen die Beiträge.
 */
function tierhilfe_leiste_vorrat() {
	if ( ! tierhilfe_leiste_waechst() ) {
		return;
	}
	$id     = get_queried_object_id();
	$seite  = 'page' === get_post_type( $id );
	$eltern = $seite ? wp_get_post_parent_id( $id ) : 0;
	if ( $seite && ! $eltern ) {
		return;
	}
	$abfrage = array(
		'post_type'      => get_post_type( $id ),
		'post_status'    => 'publish',
		'posts_per_page' => 120,
		'post__not_in'   => array( $id ),
		'orderby'        => 'title',
		'order'          => 'ASC',
		'has_password'   => false,
		'no_found_rows'  => true,
	);
	if ( $seite ) {
		$abfrage['post_parent'] = $eltern;
	}
	$treffer = get_posts( $abfrage );
	if ( ! $treffer ) {
		return;
	}
	// Je Artikel eine andere, aber gleichbleibende Mischung (verträgt sich mit dem Seiten-Cache).
	usort(
		$treffer,
		function ( $a, $b ) use ( $id ) {
			return strcmp( md5( $id . '-' . $a->ID ), md5( $id . '-' . $b->ID ) );
		}
	);
	$titel = array(
		__( 'Recommended articles', 'tierhilfe' ),
		__( 'This also helps', 'tierhilfe' ),
		__( 'Good to know', 'tierhilfe' ),
		__( 'Not read yet?', 'tierhilfe' ),
		__( 'Browse around', 'tierhilfe' ),
		__( 'Also worth reading', 'tierhilfe' ),
		__( 'More discoveries', 'tierhilfe' ),
		__( 'For later', 'tierhilfe' ),
		__( 'Keep reading', 'tierhilfe' ),
	);
	echo '<template id="th-leiste-vorrat" data-titel="' . esc_attr( implode( '|', $titel ) ) . '">';
	foreach ( array_slice( $treffer, 0, 110 ) as $eintrag ) {
		echo '<a class="th-mini" href="' . esc_url( get_permalink( $eintrag ) ) . '">';
		if ( has_post_thumbnail( $eintrag ) ) {
			echo get_the_post_thumbnail(
				$eintrag,
				'thumbnail',
				array(
					'alt'     => '',
					'loading' => 'lazy',
					'sizes'   => '84px',
				)
			);
		}
		echo '<span>' . esc_html( get_the_title( $eintrag ) ) . '</span></a>';
	}
	echo '</template>';
}
add_action( 'wp_footer', 'tierhilfe_leiste_vorrat', 5 );

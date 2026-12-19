// Hilftachtsam: Beitragsbild oben auf den Termin-Seiten anzeigen (2026-12-20)
// Rueckweg: Snippet deaktivieren.
add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'page' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$ids = array( 3569, 3579, 3600, 3626, 3704, 4384, 4662 );
	$id  = get_the_ID();
	if ( ! in_array( $id, $ids, true ) ) {
		return $content;
	}
	$thumb = get_post_thumbnail_id( $id );
	if ( ! $thumb || false !== strpos( $content, 'wp-image-' . $thumb . ' ' ) ) {
		return $content;
	}
	$img = wp_get_attachment_image( $thumb, 'large', false, array(
		'class'         => 'hk-termin-titelbild',
		'loading'       => 'eager',
		'fetchpriority' => 'high',
		'sizes'         => '(max-width: 800px) 100vw, 800px',
	) );
	return $img ? '<figure class="hk-termin-titel">' . $img . '</figure>' . $content : $content;
}, 5 );
add_action( 'wp_head', function () {
	echo '<style>.hk-termin-titel{margin:0 0 1.5em}.hk-termin-titel img{width:100%;height:auto;max-height:420px;object-fit:cover;border-radius:6px;display:block}</style>';
} );

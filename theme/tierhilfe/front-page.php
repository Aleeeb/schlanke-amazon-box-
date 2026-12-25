<?php
/**
 * Tierhilfe – Startseite.
 *
 * Aufgabe: Customizer > Tierhilfe > Startseite, „Startseite“:
 * - seite: die statische Startseite genau so wie heute (mit ihrer Seitenvorlage, z. B. Leere Leinwand).
 * - theme: Hero (optional mit Video), Inhalt der statischen Seite (falls vorhanden),
 *          neueste Beiträge als Karten und „So hilfst du“ in drei Schritten.
 * - auto:  statische Seite, wenn eine eingestellt ist, sonst Theme-Startseite.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tierhilfe_modus    = tierhilfe_wert( 'start_modus' );
$tierhilfe_statisch = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) > 0;
if ( 'auto' === $tierhilfe_modus ) {
	$tierhilfe_modus = $tierhilfe_statisch ? 'seite' : 'theme';
}

if ( 'seite' === $tierhilfe_modus && $tierhilfe_statisch ) {
	$tierhilfe_vorlage = get_page_template_slug( (int) get_option( 'page_on_front' ) );
	if ( $tierhilfe_vorlage && locate_template( $tierhilfe_vorlage ) ) {
		locate_template( $tierhilfe_vorlage, true, false );
		return;
	}
	get_header();
	?>
	<div class="th-rahmen th-breit">
		<div class="th-spalte"><?php get_template_part( 'template-parts/seite' ); ?></div>
	</div>
	<?php
	get_footer();
	return;
}

if ( 'seite' === $tierhilfe_modus || is_paged() ) {
	// Keine statische Seite eingestellt oder Seite 2 ff. der Beitragsliste: Liste wie gewohnt.
	locate_template( 'index.php', true, false );
	return;
}

get_header();
if ( tierhilfe_wert( 'hero_an' ) ) {
	get_template_part( 'template-parts/hero' );
}
?>
<div class="th-start th-breit">
	<?php if ( $tierhilfe_statisch ) : ?>
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<div class="th-inhalt entry-content th-start__inhalt"><?php the_content(); ?></div>
			<?php tierhilfe_autorenbox(); ?>
		<?php endwhile; ?>
	<?php endif; ?>

	<?php
	if ( tierhilfe_wert( 'start_kacheln' ) ) :
		$tierhilfe_ids   = array_filter( wp_parse_id_list( (string) tierhilfe_wert( 'start_karten_ids' ) ) );
		$tierhilfe_wahl  = array(
			'posts_per_page'      => 6,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);
		if ( $tierhilfe_ids ) {
			// Von Hand gewählte Artikel und Seiten in der angegebenen Reihenfolge.
			$tierhilfe_wahl['post_type']      = array( 'post', 'page' );
			$tierhilfe_wahl['post__in']       = $tierhilfe_ids;
			$tierhilfe_wahl['orderby']        = 'post__in';
			$tierhilfe_wahl['posts_per_page'] = count( $tierhilfe_ids );
		}
		$tierhilfe_neu = new WP_Query( $tierhilfe_wahl );
		if ( $tierhilfe_neu->have_posts() ) :
			?>
			<section class="th-abschnitt" aria-labelledby="th-neu-titel">
				<h2 class="th-abschnitt__titel" id="th-neu-titel"><?php echo esc_html( tierhilfe_text( 'start_karten_titel', __( 'Latest guides', 'tierhilfe' ) ) ); ?></h2>
				<div class="th-karten">
					<?php
					$tierhilfe_nr = 2; // Unter dem Hero: Bilder dürfen verzögert laden.
					while ( $tierhilfe_neu->have_posts() ) :
						$tierhilfe_neu->the_post();
						get_template_part( 'template-parts/karte', null, array( 'nr' => $tierhilfe_nr++ ) );
					endwhile;
					wp_reset_postdata();
					?>
				</div>
			</section>
			<?php
		endif;
	endif;

	if ( tierhilfe_wert( 'start_schritte' ) ) :
		$tierhilfe_schritte = array(
			array( tierhilfe_text( 'schritt1_titel', __( 'Understand', 'tierhilfe' ) ), tierhilfe_text( 'schritt1_text', __( 'Find out which animal you are dealing with and what it needs.', 'tierhilfe' ) ) ),
			array( tierhilfe_text( 'schritt2_titel', __( 'Protect gently', 'tierhilfe' ) ), tierhilfe_text( 'schritt2_text', __( 'Choose methods that work without poison and without cruelty.', 'tierhilfe' ) ) ),
			array( tierhilfe_text( 'schritt3_titel', __( 'Share', 'tierhilfe' ) ), tierhilfe_text( 'schritt3_text', __( 'Tell others what helped you, so more gardens become friendly places.', 'tierhilfe' ) ) ),
		);
		?>
		<section class="th-abschnitt th-schritte-bereich" aria-labelledby="th-schritte-titel">
			<h2 class="th-abschnitt__titel" id="th-schritte-titel"><?php esc_html_e( 'How you can help', 'tierhilfe' ); ?></h2>
			<ol class="th-schritte">
				<?php foreach ( $tierhilfe_schritte as $tierhilfe_schritt ) : ?>
					<li class="th-schritt">
						<h3 class="th-schritt__titel"><?php echo esc_html( $tierhilfe_schritt[0] ); ?></h3>
						<p><?php echo esc_html( $tierhilfe_schritt[1] ); ?></p>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
	<?php endif; ?>
</div>
<?php
get_footer();

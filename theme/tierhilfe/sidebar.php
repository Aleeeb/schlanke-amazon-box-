<?php
/**
 * Tierhilfe – Seitenleiste.
 *
 * Aufgabe: Widget-Bereich „sidebar-1“, darunter „th-mitlaufend“ (bleibt beim Scrollen stehen).
 * Ersatz ohne Widgets: Suche und die neuesten Beiträge, damit die Spalte nie leer ist.
 * Position und Handy-Verhalten kommen als Körper-Klassen (inc/einrichtung.php).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<aside class="th-seitenleiste" aria-label="<?php esc_attr_e( 'Sidebar', 'tierhilfe' ); ?>">
	<?php if ( is_active_sidebar( 'sidebar-1' ) ) : ?>
		<?php dynamic_sidebar( 'sidebar-1' ); ?>
	<?php elseif ( ! is_active_sidebar( 'th-mitlaufend' ) ) : ?>
		<section class="widget th-widget widget_search"><?php get_search_form(); ?></section>
		<?php
		the_widget(
			'WP_Widget_Recent_Posts',
			array(
				'title'  => __( 'Latest posts', 'tierhilfe' ),
				'number' => 5,
			),
			array(
				'before_widget' => '<section class="widget th-widget widget_recent_entries">',
				'after_widget'  => '</section>',
				'before_title'  => '<h2 class="widget-title th-widget__titel">',
				'after_title'   => '</h2>',
			)
		);
		?>
	<?php endif; ?>
	<?php if ( is_active_sidebar( 'th-mitlaufend' ) ) : ?>
		<div class="th-seitenleiste__fest<?php echo tierhilfe_wert( 'sl_mitlaufend' ) ? ' ist-mitlaufend' : ''; ?>">
			<?php dynamic_sidebar( 'th-mitlaufend' ); ?>
		</div>
	<?php endif; ?>
	<?php tierhilfe_beliebte_artikel(); ?>
</aside>



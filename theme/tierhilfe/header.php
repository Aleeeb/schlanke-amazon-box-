<?php
/**
 * Tierhilfe – Kopf jeder Seite.
 *
 * Aufgabe: HTML-Kopf, Sprunglink, Logo, Hauptmenü (2 Ebenen), optional Suche und Knopf.
 * Handy: Menü-Knopf öffnet eine ausfahrbare Leiste (js/th-start.js); ohne JavaScript steht das Menü offen da.
 * Öffnet <main id="th-inhalt">, das footer.php schließt.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$tierhilfe_knopf_text = tierhilfe_text( 'kopf_knopf_text' );
$tierhilfe_knopf_url  = tierhilfe_wert( 'kopf_knopf_url' );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="th-sprunglink" href="#th-inhalt"><?php esc_html_e( 'Skip to content', 'tierhilfe' ); ?></a>
<header class="th-kopf" id="th-kopf">
	<div class="th-kopf__innen th-breit">
		<div class="th-marke"><?php tierhilfe_logo(); ?></div>
		<?php tierhilfe_modus_knopf(); ?>
		<?php tierhilfe_dritter_knopf(); ?>
		<button type="button" class="th-menue-knopf" aria-expanded="false" aria-controls="th-navigation">
			<?php tierhilfe_symbol( 'menue' ); ?>
			<span><?php esc_html_e( 'Menu', 'tierhilfe' ); ?></span>
		</button>
		<nav class="th-nav" id="th-navigation" aria-label="<?php esc_attr_e( 'Main menu', 'tierhilfe' ); ?>">
			<?php tierhilfe_hauptmenue(); ?>
			<?php if ( tierhilfe_wert( 'kopf_suche' ) ) : ?>
				<div class="th-kopf__suche"><?php get_search_form(); ?></div>
			<?php endif; ?>
			<?php if ( '' !== $tierhilfe_knopf_text && '' !== $tierhilfe_knopf_url ) : ?>
				<a class="th-knopf th-kopf__knopf" href="<?php echo esc_url( $tierhilfe_knopf_url ); ?>"><?php echo esc_html( $tierhilfe_knopf_text ); ?></a>
			<?php endif; ?>
		</nav>
	</div>
</header>
<main id="th-inhalt" class="th-haupt">

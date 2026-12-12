<?php
/**
 * Tierhilfe – Suchformular.
 *
 * Aufgabe: Suchfeld mit unsichtbarer Beschriftung und Knopf (Tippfläche 44 px), für Kopf, Seitenleiste und 404.
 * Eindeutige IDs, weil das Formular mehrmals auf einer Seite stehen kann.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$tierhilfe_id = wp_unique_id( 'th-suche-' );
?>
<form role="search" method="get" class="th-suche search-form" action="<?php echo esc_url( home_url( '/' ) ); ?>">
	<label class="screen-reader-text" for="<?php echo esc_attr( $tierhilfe_id ); ?>"><?php esc_html_e( 'Search for:', 'tierhilfe' ); ?></label>
	<input type="search" id="<?php echo esc_attr( $tierhilfe_id ); ?>" class="th-suche__feld search-field" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php esc_attr_e( 'Search …', 'tierhilfe' ); ?>">
	<button type="submit" class="th-suche__knopf search-submit">
		<?php tierhilfe_symbol( 'suche' ); ?>
		<span class="screen-reader-text"><?php esc_html_e( 'Search', 'tierhilfe' ); ?></span>
	</button>
</form>

<?php
/**
 * Tierhilfe – Seite (Standard-Vorlage).
 *
 * Aufgabe: Titel als H1, Inhalt in der Lesespalte, Kommentare falls offen.
 * Seitenleiste nach Einstellung „Seiten“. Weitere Vorlagen: page-templates/.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();
tierhilfe_rahmen_auf();
?>
<div class="th-spalte">
	<?php get_template_part( 'template-parts/seite' ); ?>
</div>
<?php
tierhilfe_rahmen_zu();
get_footer();

<?php
/**
 * Tierhilfe – Anzeige-Feld für den Export im Customizer.
 *
 * Aufgabe: zeigt alle Einstellungen als JSON (nur lesen) und einen Knopf „Herunterladen“.
 * Der Download entsteht im Browser (js/th-customizer-steuerung.js), ohne Anfrage an den Server.
 * Wird nur im Customizer geladen (inc/customizer.php).
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export-Feld.
 */
class Tierhilfe_Export_Control extends WP_Customize_Control {

	/**
	 * Steuerelement-Typ.
	 *
	 * @var string
	 */
	public $type = 'tierhilfe-export';

	/**
	 * Ausgabe des Feldes.
	 */
	public function render_content() {
		$json = wp_json_encode( tierhilfe_export_daten(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		?>
		<span class="customize-control-title"><?php echo esc_html( $this->label ); ?></span>
		<span class="description customize-control-description"><?php echo esc_html( $this->description ); ?></span>
		<textarea class="th-export-text" rows="10" readonly style="width:100%;font-family:monospace;font-size:12px"><?php echo esc_textarea( (string) $json ); ?></textarea>
		<p><button type="button" class="button th-export-laden"><?php esc_html_e( 'Download as file', 'tierhilfe' ); ?></button></p>
		<?php
	}
}

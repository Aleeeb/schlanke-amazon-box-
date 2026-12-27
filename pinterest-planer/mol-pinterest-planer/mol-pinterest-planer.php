<?php
/**
 * Plugin Name: MindOfLove Pinterest-Planer
 * Description: Erzeugt aus einem Etsy-Export (Angebote-CSV) eine fertige Pinterest-Bulk-CSV mit Terminverteilung und Textbausteinen. Liest nur, ändert nichts bei Etsy oder Pinterest.
 * Version: 0.1.0
 * Author: Alexander Böckmann
 * Text Domain: mol-pinterest-planer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/core.php';

add_action( 'admin_menu', function () {
	add_submenu_page( 'tools.php', 'Pinterest-Planer', 'Pinterest-Planer', 'manage_options', 'mol-pinterest-planer', 'molp_render_page' );
} );

function molp_get_opts_from_post() {
	$tpl = isset( $_POST['templates'] ) ? preg_split( '/\R{2,}/', trim( wp_unslash( $_POST['templates'] ) ) ) : array();
	$tpl = array_values( array_filter( array_map( 'trim', $tpl ) ) );
	return array(
		'board'              => sanitize_text_field( wp_unslash( $_POST['board'] ?? '' ) ),
		'shop_url'           => esc_url_raw( wp_unslash( $_POST['shop_url'] ?? '' ) ),
		'per_day'            => max( 1, min( 15, (int) ( $_POST['per_day'] ?? 6 ) ) ),
		'start'              => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $_POST['start'] ?? '' ) ? $_POST['start'] : gmdate( 'Y-m-d', time() + 86400 ),
		'hour'               => max( 0, min( 23, (int) ( $_POST['hour'] ?? 9 ) ) ),
		'max'                => max( 1, min( 200, (int) ( $_POST['max'] ?? 200 ) ) ),
		'images_per_listing' => max( 1, min( 5, (int) ( $_POST['images_per_listing'] ?? 1 ) ) ),
		'templates'          => $tpl,
	);
}

function molp_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$key    = 'molp_rows_' . get_current_user_id();
	$pins   = array();
	$error  = '';
	$action = '';
	if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
		check_admin_referer( 'molp_run' );
		$action = isset( $_POST['download'] ) ? 'download' : 'preview';
		$rows   = null;
		if ( ! empty( $_FILES['etsy_csv']['tmp_name'] ) && is_uploaded_file( $_FILES['etsy_csv']['tmp_name'] ) ) {
			$res = molp_parse_csv_file( $_FILES['etsy_csv']['tmp_name'] );
			if ( $res['error'] ) {
				$error = $res['error'];
			} else {
				$rows = $res['rows'];
				set_transient( $key, $rows, HOUR_IN_SECONDS );
			}
		} else {
			$rows = get_transient( $key );
			if ( ! $rows ) {
				$error = 'Bitte die Etsy-Export-CSV hochladen.';
			}
		}
		if ( ! $error && $rows ) {
			$opts = molp_get_opts_from_post();
			$pins = molp_build_pins( $rows, $opts );
			if ( $action === 'download' ) {
				nocache_headers();
				header( 'Content-Type: text/csv; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="pinterest-bulk-' . gmdate( 'Y-m-d' ) . '.csv"' );
				echo molp_pins_to_csv( $pins ); // phpcs:ignore
				exit;
			}
		}
	}
	$tpl_default = implode( "\n\n", molp_default_templates() );
	?>
	<div class="wrap">
		<h1>Pinterest-Planer</h1>
		<p>Etsy-Export hochladen (Etsy: Shop-Manager → Einstellungen → Optionen → Daten herunterladen → Angebote). Das Plugin liest nur und ändert nichts bei Etsy oder Pinterest. Die fertige CSV importierst du bei Pinterest unter Einstellungen → Inhalte importieren.</p>
		<?php if ( $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
		<form method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'molp_run' ); ?>
			<table class="form-table">
				<tr><th>Etsy-Export (CSV)</th><td><input type="file" name="etsy_csv" accept=".csv"></td></tr>
				<tr><th>Pinterest-Pinnwand</th><td><input type="text" class="regular-text" name="board" value="<?php echo esc_attr( $_POST['board'] ?? 'Thich Nhat Hanh Calligraphy & more' ); ?>"> <em>genau wie bei Pinterest geschrieben</em></td></tr>
				<tr><th>Shop-Link (Ersatz)</th><td><input type="url" class="regular-text" name="shop_url" value="<?php echo esc_attr( $_POST['shop_url'] ?? '' ); ?>" placeholder="https://www.etsy.com/shop/…"></td></tr>
				<tr><th>Pins pro Tag</th><td><input type="number" min="1" max="15" name="per_day" value="<?php echo (int) ( $_POST['per_day'] ?? 6 ); ?>"></td></tr>
				<tr><th>Start (Datum / Uhrzeit)</th><td><input type="date" name="start" value="<?php echo esc_attr( $_POST['start'] ?? gmdate( 'Y-m-d', time() + 86400 ) ); ?>"> ab <input type="number" min="0" max="23" name="hour" value="<?php echo (int) ( $_POST['hour'] ?? 9 ); ?>"> Uhr, verteilt über 10 Stunden</td></tr>
				<tr><th>Max. Pins</th><td><input type="number" min="1" max="200" name="max" value="<?php echo (int) ( $_POST['max'] ?? 60 ); ?>"> (Pinterest-Limit: 200 je Upload)</td></tr>
				<tr><th>Bilder je Angebot</th><td><input type="number" min="1" max="5" name="images_per_listing" value="<?php echo (int) ( $_POST['images_per_listing'] ?? 1 ); ?>"></td></tr>
				<tr><th>Textbausteine</th><td><textarea name="templates" rows="9" class="large-text"><?php echo esc_textarea( isset( $_POST['templates'] ) ? wp_unslash( $_POST['templates'] ) : $tpl_default ); ?></textarea><p class="description">Bausteine durch Leerzeile trennen, {title} wird durch den Titel ersetzt. Reihum verwendet. Pin-Titel werden automatisch ohne den Namen Thich Nhat Hanh gebaut.</p></td></tr>
			</table>
			<p><button class="button button-primary" name="preview" value="1">Vorschau</button> <button class="button" name="download" value="1">CSV herunterladen</button></p>
		</form>
		<?php if ( $pins ) : ?>
			<h2><?php echo count( $pins ); ?> Pins</h2>
			<table class="widefat striped"><thead><tr><th>Datum</th><th>Titel</th><th>Beschreibung</th><th>Hinweis</th></tr></thead><tbody>
			<?php foreach ( $pins as $p ) : ?>
				<tr><td><?php echo esc_html( $p['Publish date'] ); ?></td><td><?php echo esc_html( $p['Title'] ); ?></td><td><?php echo esc_html( $p['Description'] ); ?></td><td><?php echo esc_html( $p['_warn'] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>
	</div>
	<?php
}

<?php
/**
 * Tierhilfe – Zusätzliches CSS des vorigen Themes nicht stillschweigend verlieren.
 *
 * Aufgabe: WordPress speichert „Zusätzliches CSS“ je Theme. Wechselt man zu Tierhilfe, ist das CSS des alten Themes damit
 * nicht mehr aktiv, und Seiten sehen stellenweise falsch aus (ungestaltete Blöcke, riesige Symbole). Dieser Teil merkt sich
 * beim Aktivieren, ob das vorige Theme solches CSS hatte, und zeigt im Backend einen Hinweis mit zwei Knöpfen:
 * „In Tierhilfe übernehmen“ (hängt das alte CSS an das Zusätzliche CSS von Tierhilfe an) und „Hinweis ausblenden“.
 * Es geschieht nichts von selbst, es wird nichts gelöscht; das alte CSS bleibt beim alten Theme. Nur Backend, nur für
 * Benutzer mit dem Recht „Themes bearbeiten“. Hat Tierhilfe schon eigenes Zusätzliches CSS, kommt kein Hinweis.
 *
 * @package Tierhilfe
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Beim Aktivieren merken, ob das vorige Theme Zusätzliches CSS hatte.
 *
 * @param string         $alter_name  Name des vorigen Themes.
 * @param WP_Theme|mixed $altes_theme Vorheriges Theme (WordPress übergibt das Objekt).
 */
function tierhilfe_altes_css_merken( $alter_name, $altes_theme = null ) {
	if ( ! $altes_theme instanceof WP_Theme ) {
		return;
	}
	$ordner = $altes_theme->get_stylesheet();
	if ( get_stylesheet() === $ordner ) {
		return;
	}
	$css = (string) wp_get_custom_css( $ordner );
	if ( '' === trim( $css ) ) {
		delete_option( 'tierhilfe_altes_css' );
		return;
	}
	update_option(
		'tierhilfe_altes_css',
		array(
			'ordner' => $ordner,
			'name'   => wp_strip_all_tags( (string) $alter_name ),
			'bytes'  => strlen( $css ),
		),
		false
	);
}
add_action( 'after_switch_theme', 'tierhilfe_altes_css_merken', 10, 2 );

/**
 * Gemerkte Angaben, solange der Hinweis noch gebraucht wird.
 *
 * @return array{ordner:string,name:string,bytes:int}|null
 */
function tierhilfe_altes_css_daten() {
	$daten = get_option( 'tierhilfe_altes_css', array() );
	if ( ! is_array( $daten ) || empty( $daten['ordner'] ) ) {
		return null;
	}
	// Erledigt, wenn Tierhilfe eigenes Zusätzliches CSS hat oder das alte Theme keins mehr hat.
	if ( '' !== trim( (string) wp_get_custom_css( get_stylesheet() ) ) || '' === trim( (string) wp_get_custom_css( (string) $daten['ordner'] ) ) ) {
		delete_option( 'tierhilfe_altes_css' );
		return null;
	}
	return array(
		'ordner' => (string) $daten['ordner'],
		'name'   => isset( $daten['name'] ) ? (string) $daten['name'] : (string) $daten['ordner'],
		'bytes'  => isset( $daten['bytes'] ) ? (int) $daten['bytes'] : 0,
	);
}

/**
 * Hinweis im Backend.
 */
function tierhilfe_altes_css_hinweis() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	$daten = tierhilfe_altes_css_daten();
	if ( null === $daten ) {
		return;
	}
	$uebernehmen = wp_nonce_url( admin_url( 'admin-post.php?action=tierhilfe_altes_css_uebernehmen' ), 'tierhilfe_altes_css' );
	$ausblenden  = wp_nonce_url( admin_url( 'admin-post.php?action=tierhilfe_altes_css_ausblenden' ), 'tierhilfe_altes_css' );
	/* translators: 1: name of the previous theme, 2: size of its Additional CSS in KB. */
	$text = __( 'Speed and Light: the previous theme “%1$s” had Additional CSS (%2$s KB). WordPress saves it per theme, so it is no longer active. Pages can look wrong in places (for example unstyled blocks or oversized icons).', 'tierhilfe' );
	?>
	<div class="notice notice-warning">
		<p><?php echo esc_html( sprintf( $text, $daten['name'], number_format_i18n( $daten['bytes'] / 1024, 1 ) ) ); ?></p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( $uebernehmen ); ?>"><?php esc_html_e( 'Copy it into Speed and Light', 'tierhilfe' ); ?></a>
			<a class="button" href="<?php echo esc_url( $ausblenden ); ?>"><?php esc_html_e( 'Hide this notice', 'tierhilfe' ); ?></a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'tierhilfe_altes_css_hinweis' );

/**
 * Gemeinsame Prüfung für beide Knöpfe: Nonce und Recht.
 */
function tierhilfe_altes_css_pruefen() {
	check_admin_referer( 'tierhilfe_altes_css' );
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'tierhilfe' ), '', array( 'response' => 403 ) );
	}
}

/**
 * Knopf „In Tierhilfe übernehmen“: altes CSS an das Zusätzliche CSS von Tierhilfe anhängen und zur Kontrolle öffnen.
 */
function tierhilfe_altes_css_uebernehmen() {
	tierhilfe_altes_css_pruefen();
	$daten = tierhilfe_altes_css_daten();
	if ( null !== $daten ) {
		$alt   = (string) wp_get_custom_css( $daten['ordner'] );
		$jetzt = (string) wp_get_custom_css( get_stylesheet() );
		$kopf  = '/* Copied from theme ' . str_replace( array( '/*', '*/' ), '', $daten['name'] ) . ' */';
		$neu   = '' === trim( $jetzt ) ? $kopf . "\n" . $alt : $jetzt . "\n\n" . $kopf . "\n" . $alt;
		$ok    = wp_update_custom_css_post( $neu, array( 'stylesheet' => get_stylesheet() ) );
		if ( is_wp_error( $ok ) ) {
			wp_die( esc_html__( 'The CSS could not be copied.', 'tierhilfe' ) . ' ' . esc_html( $ok->get_error_message() ), '', array( 'back_link' => true ) );
		}
		delete_option( 'tierhilfe_altes_css' );
	}
	wp_safe_redirect( admin_url( 'customize.php?autofocus[section]=custom_css' ) );
	exit;
}
add_action( 'admin_post_tierhilfe_altes_css_uebernehmen', 'tierhilfe_altes_css_uebernehmen' );

/**
 * Knopf „Hinweis ausblenden“: Merkzettel löschen (das alte CSS bleibt beim alten Theme).
 */
function tierhilfe_altes_css_ausblenden() {
	tierhilfe_altes_css_pruefen();
	delete_option( 'tierhilfe_altes_css' );
	$zurueck = wp_get_referer();
	wp_safe_redirect( $zurueck ? $zurueck : admin_url() );
	exit;
}
add_action( 'admin_post_tierhilfe_altes_css_ausblenden', 'tierhilfe_altes_css_ausblenden' );

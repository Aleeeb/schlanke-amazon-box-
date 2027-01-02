<?php
/**
 * Plugin Name: 1AB Forschernetz
 * Description: Interaktive Forschungskarte (Gruppen, Forschende, Studien) per Shortcode [forschernetz gruppe="maulwurf"]. Lädt Skripte und Daten erst nach Klick.
 * Version: 0.8.0
 * Author: 1AB
 * License: GPL-2.0-or-later
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'ABFN_VERSION', '0.8.0' );
define( 'ABFN_UPDATE_URL', 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/forschernetz/update.json' );

// Daten liegen im Uploads-Ordner, damit Plugin-Updates sie nicht überschreiben.
function abfn_data_dir() { $u = wp_upload_dir(); return trailingslashit( $u['basedir'] ) . '1ab-forschernetz/'; }
function abfn_data_url() { $u = wp_upload_dir(); return trailingslashit( $u['baseurl'] ) . '1ab-forschernetz/'; }
function abfn_copy( $from, $to ) {
	if ( ! is_dir( $to ) ) { wp_mkdir_p( $to ); }
	foreach ( scandir( $from ) as $f ) {
		if ( '.' === $f || '..' === $f ) { continue; }
		is_dir( $from . $f ) ? abfn_copy( $from . $f . '/', $to . $f . '/' ) : copy( $from . $f, $to . $f );
	}
}
// Mitgelieferte Daten (ZIP mit data/ und private/) einmal je Version in den Uploads-Ordner übernehmen.
add_action( 'init', function () {
	$root = plugin_dir_path( __FILE__ );
	if ( ! is_dir( $root . 'data' ) ) { return; }
	$dst = abfn_data_dir();
	$mark = $dst . '.seed';
	$sig = ABFN_VERSION . '-' . filemtime( $root . 'data' );
	if ( is_file( $mark ) && trim( file_get_contents( $mark ) ) === $sig ) { return; }
	foreach ( array( 'data', 'private' ) as $d ) { if ( is_dir( $root . $d ) ) { abfn_copy( $root . $d . '/', $dst . $d . '/' ); } }
	file_put_contents( $dst . 'private/.htaccess', "Require all denied\nDeny from all\n" );
	file_put_contents( $dst . 'private/index.php', "<?php // Ruhe\n" );
	file_put_contents( $mark, $sig );
}, 1 );

add_shortcode( 'forschernetz', function ( $atts ) {
	$a = shortcode_atts( array( 'gruppe' => 'maulwurf', 'titel' => '', 'sprache' => 'de' ), $atts, 'forschernetz' );
	$sprache = in_array( $a['sprache'], array( 'de', 'en', 'es', 'fr' ), true ) ? $a['sprache'] : 'de';
	$tx = array(
		'de' => array( 'Forschungskarte', 'Gruppen, Forschende und Studien als Netz:', array( 'Kreis antippen: die Gruppe öffnet sich.', 'Person antippen: ihre Studien erscheinen.', 'Studie antippen: Zusammenfassung und Link.' ), 'Die Karte lädt erst nach dem Antippen des Knopfes.', 'Karte öffnen', 'Lade …' ),
		'en' => array( 'Research map', 'Groups, researchers and studies as a network:', array( 'Tap a circle: the group opens.', 'Tap a person: their studies appear.', 'Tap a study: summary and link.' ), 'The map only loads after you tap the button.', 'Open map', 'Loading …' ),
		'es' => array( 'Mapa de investigación', 'Grupos, investigadores y estudios como red:', array( 'Pulsa un círculo: se abre el grupo.', 'Pulsa una persona: aparecen sus estudios.', 'Pulsa un estudio: resumen y enlace.' ), 'El mapa solo se carga al pulsar el botón.', 'Abrir mapa', 'Cargando …' ),
		'fr' => array( 'Carte de la recherche', 'Groupes, chercheurs et études sous forme de réseau :', array( 'Touchez un cercle : le groupe s’ouvre.', 'Touchez une personne : ses études apparaissent.', 'Touchez une étude : résumé et lien.' ), 'La carte ne se charge qu’après avoir touché le bouton.', 'Ouvrir la carte', 'Chargement …' ),
	);
	$s = $tx[ $sprache ];
	if ( '' === $a['titel'] ) { $a['titel'] = $s[0]; }
	$gruppe = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $a['gruppe'] ) );
	$dir = abfn_data_dir() . 'data/' . $gruppe . '/uebersicht.json';
	if ( ! file_exists( $dir ) ) { return ''; }
	// Nur auf Seiten mit dem Shortcode wird die kleine Stildatei eingebunden.
	wp_enqueue_style( 'abfn', plugins_url( 'assets/forschernetz.css', __FILE__ ), array(), ABFN_VERSION );
	static $n = 0; $n++;
	$id = 'abfn-' . $n;
	$base = abfn_data_url() . 'data/' . $gruppe . '/';
	$dv = file_exists( abfn_data_dir() . '.seed' ) ? filemtime( abfn_data_dir() . '.seed' ) : 0;
	$js = array( plugins_url( 'assets/d3.min.js', __FILE__ ) . '?ver=7.8.5', plugins_url( 'assets/app.js', __FILE__ ) . '?ver=' . ABFN_VERSION );
	ob_start();
	?>
<div class="fn-root" id="<?php echo esc_attr( $id ); ?>" data-base="<?php echo esc_url( $base ); ?>" data-lang="<?php echo esc_attr( $sprache ); ?>" data-g="<?php echo esc_attr( $gruppe ); ?>" data-v="<?php echo esc_attr( $dv ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
<div class="fn-start"><p><strong><?php echo esc_html( $a['titel'] ); ?></strong></p><p><?php echo esc_html( $s[1] ); ?></p><ol><?php foreach ( $s[2] as $z ) { echo '<li>' . esc_html( $z ) . '</li>'; } ?></ol><p style="font-size:13px"><?php echo esc_html( $s[3] ); ?></p><button type="button" class="fn-go"><?php echo esc_html( $s[4] ); ?></button></div>
</div>
<script>
(function(){var r=document.getElementById(<?php echo wp_json_encode( $id ); ?>),s=<?php echo wp_json_encode( $js ); ?>;
function load(i,cb){var t=document.createElement('script');t.src=s[i];t.onload=cb;document.head.appendChild(t);}
r.querySelector('.fn-go').addEventListener('click',function(){this.disabled=true;this.textContent=<?php echo wp_json_encode( $s[5] ); ?>;
load(0,function(){load(1,function(){ForscherNetz(r,r.getAttribute('data-base'));});});});})();
</script>
	<?php
	return ob_get_clean();
} );

// Vollständige Daten (auch tötende/gewaltsame Methoden) nur für angemeldete Nutzer.
add_action( 'wp_ajax_abfn_data', function () {
	$g = isset( $_GET['g'] ) ? preg_replace( '/[^a-z0-9_-]/', '', strtolower( wp_unslash( $_GET['g'] ) ) ) : '';
	$f = isset( $_GET['f'] ) ? wp_unslash( $_GET['f'] ) : '';
	if ( ! current_user_can( 'read' ) || ! preg_match( '/^(uebersicht|namen|forscher-\d+|studien-\d+)\.json$/', $f ) ) { status_header( 403 ); exit; }
	$p = abfn_data_dir() . 'private/' . $g . '/' . $f . '.php';
	if ( ! is_file( $p ) ) { status_header( 404 ); exit; }
	nocache_headers();
	header( 'Cache-Control: private, no-store, max-age=0' );
	header( 'Content-Type: application/json; charset=utf-8' );
	$raw = file_get_contents( $p );
	echo substr( $raw, strpos( $raw, "\n" ) + 1 );
	exit;
} );

// Update aus dem Repo (update.json mit Version, ZIP-Adresse und Prüfsumme), auch automatisch.
function abfn_remote() {
	$r = get_site_transient( 'abfn_remote' );
	if ( false === $r ) {
		$resp = wp_remote_get( ABFN_UPDATE_URL, array( 'timeout' => 10 ) );
		$r = ( ! is_wp_error( $resp ) && 200 === wp_remote_retrieve_response_code( $resp ) ) ? json_decode( wp_remote_retrieve_body( $resp ), true ) : array();
		set_site_transient( 'abfn_remote', is_array( $r ) ? $r : array(), 6 * HOUR_IN_SECONDS );
	}
	return is_array( $r ) ? $r : array();
}
add_filter( 'pre_set_site_transient_update_plugins', function ( $t ) {
	if ( ! is_object( $t ) ) { return $t; }
	$r = abfn_remote();
	$slug = plugin_basename( __FILE__ );
	if ( ! empty( $r['version'] ) && ! empty( $r['zip'] ) && version_compare( $r['version'], ABFN_VERSION, '>' ) ) {
		$t->response[ $slug ] = (object) array( 'slug' => '1ab-forschernetz', 'plugin' => $slug, 'new_version' => $r['version'], 'package' => $r['zip'], 'url' => 'https://github.com/Aleeeb/schlanke-amazon-box-' );
	}
	return $t;
} );
add_filter( 'upgrader_pre_download', function ( $ok, $package ) {
	$r = abfn_remote();
	if ( empty( $r['zip'] ) || $package !== $r['zip'] ) { return $ok; }
	$tmp = download_url( $package );
	if ( is_wp_error( $tmp ) ) { return $tmp; }
	if ( empty( $r['sha256'] ) || ! hash_equals( strtolower( $r['sha256'] ), hash_file( 'sha256', $tmp ) ) ) { @unlink( $tmp ); return new WP_Error( 'abfn_sha', 'Prüfsumme des Forschernetz-Updates stimmt nicht.' ); }
	return $tmp;
}, 10, 2 );
add_filter( 'auto_update_plugin', function ( $u, $item ) {
	return ( isset( $item->plugin ) && plugin_basename( __FILE__ ) === $item->plugin ) ? true : $u;
}, 10, 2 );

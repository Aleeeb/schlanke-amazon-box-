<?php
// Test: Ersatz für WPSEO_Options liest Yoast-Optionen (Neve-Absturz ohne Yoast).
define( 'ABSPATH', __DIR__ );
$GLOBALS['opt'] = array( 'wpseo_titles' => array( 'breadcrumbs-enable' => true, 'separator' => 'sc-dash' ), 'wpseo' => array( 'enable_xml_sitemap' => true ) );
function get_option( $n ) { return $GLOBALS['opt'][ $n ] ?? false; }
require __DIR__ . '/../1ab-seo/inc/wpseo-options-ersatz.php';
$ok = true;
$ok = $ok && WPSEO_Options::get( 'breadcrumbs-enable', false ) === true;
$ok = $ok && WPSEO_Options::get( 'enable_xml_sitemap' ) === true;
$ok = $ok && WPSEO_Options::get( 'gibtsnicht', 'x' ) === 'x';
$ok = $ok && WPSEO_Options::set() === false;
$GLOBALS['opt'] = array();
$ok = $ok && WPSEO_Options::get( 'breadcrumbs-enable', false ) === false;
echo $ok ? "OK\n" : "FEHLER\n"; exit( $ok ? 0 : 1 );

<?php
$_SERVER['HTTP_HOST'] = 'localhost:8099';
require '/root/wp/wp-load.php';
foreach ( array( 'th_farbe_leit','th_radius','th_lesebreite','th_sl_beitrag','th_fuss_spalten','th_kopf_knopf_url','th_kopf_knopf_text','th_hero_titel','th_schrift_text','th_fuss_copyright','th_farbpaket','th_hero_bild','th_schrift_eigen','th_schrift_titel','th_hero_video_webm','th_hero_bild_handy','th_hero_ausrichtung','th_bausteine_immer','th_hero_video_handy' ) as $k ) { remove_theme_mod( $k ); }
// Export -> Import auf "andere Seite" simulieren.
$export = tierhilfe_export_daten();
echo 'Export: ', strlen( wp_json_encode( $export ) ), " Bytes, Werte ", count( $export['werte'] ), ", Einstellungen ", count( $export['einstellungen'] ), "\n";
$daten = $export; $daten['seite'] = 'andere.de';
$daten['einstellungen']['farbpaket'] = 'feder'; $daten['werte']['farbe_leit'] = '#155a96'; $daten['werte']['radius'] = 500; $daten['einstellungen']['sl_seite'] = '<b>'; $daten['einstellungen']['hero_bild'] = 999; $daten['werte']['unbekannt'] = 'x';
$n = tierhilfe_import_anwenden( $daten );
echo "Import übernommen: $n; leit=", tierhilfe_wert('farbe_leit'), " radius=", tierhilfe_wert('radius'), " sl_seite=", tierhilfe_wert('sl_seite'), " hero_bild=", tierhilfe_wert('hero_bild'), " paket=", tierhilfe_wert('farbpaket'), "\n";
echo 'Import-Prüfung ungültig: "', tierhilfe_import_pruefen( '{kaputt' ), '" / gültig: ', strlen( tierhilfe_import_pruefen( wp_json_encode( $export ) ) ) > 0 ? 'ja' : 'nein', "\n";
// zurück auf Schnecke
tierhilfe_import_anwenden( $export );
echo "zurück: ", tierhilfe_wert('farbe_leit'), "\n";
// Zusätzliches CSS
wp_update_custom_css_post( '.mein-test{color:red}' );
$ort = tierhilfe_zusatz_css_ort();
echo 'Zusatz-Datei: ', file_exists( $ort['pfad'] ) ? 'da (' . filesize( $ort['pfad'] ) . ' B)' : 'FEHLT', ' Option: ', get_option( 'tierhilfe_zusatz_css' ), "\n";

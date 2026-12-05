<?php
// Offline-Test 0.66.1: Weiterlesen-Box und Popup auch auf Seiten mit Kategorie (federhilfe.de legt Artikel als Seiten an).
// php tests-wl/test-weiterlesen-seiten-0661.php [Pfad zu weiterlesen-modul.php]
define('ABSPATH', __DIR__ . '/');
function add_action(...$a){} function add_filter(...$a){} function add_shortcode(...$a){} function register_activation_hook(...$a){}
function apply_filters($n, $v) { return $v; }
$GLOBALS['seiten_kat'] = true;   // Website hat Kategorien für Seiten freigeschaltet
$GLOBALS['typ'] = array(1 => 'post', 2 => 'page', 3 => 'page', 4 => 'page', 5 => 'page', 6 => 'attachment');
$GLOBALS['kat'] = array(1 => array(5), 2 => array(5), 3 => array(), 4 => array(5), 5 => array(6));
$GLOBALS['opt'] = array('page_on_front' => 4, 'page_for_posts' => 0);
function is_object_in_taxonomy($t, $tax) { return $t === 'post' || ($t === 'page' && $GLOBALS['seiten_kat']); }
function get_post_type($id) { return $GLOBALS['typ'][$id] ?? false; }
function wp_get_post_categories($id) { return $GLOBALS['kat'][$id] ?? array(); }
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; }
require $argv[1] ?? dirname(__DIR__) . '/statistik/src/mini-statistik/weiterlesen-modul.php';
$f = 0; function ok($c, $m) { global $f; echo ($c ? 'OK   ' : 'FEHLT ') . $m . "\n"; if (!$c) $f++; }

ok(AB1_Weiterlesen::artikel_typen() === array('post', 'page'), 'Seiten mit Kategorien: Beiträge und Seiten gelten als Artikeltypen');
ok(AB1_Weiterlesen::ist_artikel(1), 'Beitrag ist Artikel');
ok(AB1_Weiterlesen::ist_artikel(2) && AB1_Weiterlesen::ist_artikel(5), 'Seite mit Kategorie ist Artikel (Federhilfe)');
ok(!AB1_Weiterlesen::ist_artikel(3), 'Seite ohne Kategorie (Impressum, Kontakt) ist kein Artikel');
ok(!AB1_Weiterlesen::ist_artikel(4), 'Startseite ist kein Artikel, auch mit Kategorie');
ok(!AB1_Weiterlesen::ist_artikel(6) && !AB1_Weiterlesen::ist_artikel(0) && !AB1_Weiterlesen::ist_artikel(99), 'Anhang, 0 und unbekannte ID sind keine Artikel');

$GLOBALS['seiten_kat'] = false;   // übliche Website: Seiten haben keine Kategorien
ok(AB1_Weiterlesen::artikel_typen() === array('post'), 'Ohne Kategorien für Seiten: nur Beiträge (wie bisher)');
ok(AB1_Weiterlesen::ist_artikel(1) && !AB1_Weiterlesen::ist_artikel(2), 'Ohne Kategorien für Seiten: Seiten bleiben ausgeschlossen');

$src = file_get_contents($argv[1] ?? dirname(__DIR__) . '/statistik/src/mini-statistik/weiterlesen-modul.php');
ok(strpos($src, "is_singular('post')") === false, "kein festes is_singular('post') mehr in Box und Popup");
ok(strpos($src, "!== 'post'") === false, "keine feste Beitragsprüfung mehr bei Vorschlägen und Top 3");
echo $f ? "\n$f Fehler\n" : "\nAlles bestanden\n"; exit($f ? 1 : 0);

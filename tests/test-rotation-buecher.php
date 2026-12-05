<?php
// Offline-Test 0.95.0: Bücher-Widget der Seitenleiste konkurriert mit der Rotation. php tests/test-rotation-buecher.php
require dirname(__DIR__) . '/tests-wl/lib/wp-stubs.php';
function get_post_field(...$a) { return ''; } function is_singular() { return false; } function get_the_ID() { return 1; }
function get_site_option($k, $d = false) { return $d; } function get_site_transient($k) { return false; } function set_site_transient(...$a) {}
function wp_remote_get(...$a) { return []; } function is_wp_error($x) { return false; }
function shortcode_atts($d, $a) { return array_merge($d, array_intersect_key((array)$a, $d)); }
foreach (['wp_upload_dir' => fn() => ['basedir' => sys_get_temp_dir(), 'baseurl' => 'https://x.test/up'], 'get_locale' => fn() => 'de_DE', 'determine_locale' => fn() => 'de_DE'] as $n => $f) { if (!function_exists($n)) { eval('function ' . $n . '(...$a){ return $GLOBALS["fx"]["' . $n . '"](...$a); }'); $GLOBALS['fx'][$n] = $f; } }
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Firefox/130';
require getenv('AH') ?: dirname(__DIR__) . '/1ab-affiliate-help.php';
// Produktdaten und Bilder für alle ASINs außer B0773LBPHB (dem fehlt das Bild wie live auf maulwurfhilfe.de)
@mkdir(sys_get_temp_dir() . '/sab', 0777, true);
foreach (['3440179621', '3967470628', '3440176053', 'B08X4D544M', 'B0H4RLMHHL', 'B0773LBPHB', 'B0B51KHZBK'] as $as) {
    $GLOBALS['tr']['sab_de_' . $as] = ['ts' => time(), 'titel' => $as === 'B0B51KHZBK' ? 'SPEEDPLANT Karbid 1 kg, Körnung 15-25 mm, 2 x 500 g Metalldosen' : 'Produkt ' . $as, 'bild' => $as === 'B0773LBPHB' ? '' : 'https://m.media-amazon.com/' . $as . '.jpg', 'bilder' => [], 'preis' => '9,99 €', 'lieferbar' => 1, 'verfuegbar' => 1, 'link' => 'https://www.amazon.de/dp/' . $as];
    $f = sys_get_temp_dir() . '/sab/de-' . $as . '.jpg'; if ($as === 'B0773LBPHB') { @unlink($f); } else { file_put_contents($f, 'x'); }
}
$set = function ($k, $v) { $p = new ReflectionProperty('SAB', $k); $p->setAccessible(true); $p->setValue(null, $v); };
$neu = function () use ($set) { $set('rot_fertig', false); $set('in_leiste', false); };

ok(SAB::VERSION === '0.95.0', 'Version 0.95.0');
ok(in_array(['SAB', 'leiste_an'], $GLOBALS['hooks']['dynamic_sidebar_before'] ?? [], true), 'Hook Seitenleiste vorhanden');
$buch = ['typ' => 'buch', 'asin' => '3440179621', 'marke' => 'Buchtipp', 'titel' => 'Klein & wild', 'text' => 'Kleine Gärten', 'alt_text' => 'oder bei Thalia', 'alt_url' => 'https://thalia.test/x'];

// 1) Rotation nie eingerichtet: Buch bleibt wie bisher
ok(!SAB::rot_buecher_an(), 'ohne Rotation-Einstellung: aus');
$neu(); SAB::leiste_an(); $h = SAB::sc_widget($buch); SAB::leiste_aus();
ok(strpos($h, 'sab-rot') === false && strpos($h, 'Klein &amp; wild') !== false, 'ohne Rotation: Buch-Widget unverändert');

// 2) Rotation eingerichtet: Bücher (A/B/C aus Widget-Test) + feste Plätze in EINER Rotation
$GLOBALS['opt']['sab_rot_fest'] = [['asin' => 'B08X4D544M', 'gew' => 3, 'pos' => 1], ['asin' => 'B0H4RLMHHL', 'gew' => 3, 'pos' => 2]];
$GLOBALS['opt']['sab_rot_top'] = 0;
$GLOBALS['opt']['sab_ab'] = ['ab12cd34' => ['an' => 1, 'w' => 1, 'a' => ['3440179621'], 'b' => ['3967470628'], 'c' => ['3440176053'], 'wf' => ['marke' => 'Buchtipp', 'titel' => 'Pflegeleicht'], 'wfc' => ['marke' => 'Buchtipp']]];
ok(SAB::rot_buecher_an(), 'Rotation eingerichtet: automatisch an');
$neu(); SAB::leiste_an(); $h = SAB::sc_widget($buch); $h2 = SAB::sc_widget(['typ' => 'rotation']); SAB::leiste_aus();
preg_match_all('#data-v="([A-J])"#', $h, $m); $v = array_unique($m[1]);
echo "  Plätze: " . implode(',', $v) . "\n";
preg_match('#\}\)\(\d+,(\{[^}]*\})\);#', $h, $w); echo "  Gewichte: " . ($w[1] ?? '?') . "\n";
ok(strpos($h, 'data-sab-rot=') !== false, 'Bücher-Widget wird zur Rotation');
ok(substr_count($h, 'class="sab-rot-ep"') === 1, 'Crawler sehen genau EIN Produkt im HTML');
ok(strpos($h, '3440179621') !== false && strpos($h, '3967470628') !== false && strpos($h, '3440176053') !== false, 'alle drei Bücher dabei');
ok(strpos($h, 'B08X4D544M') !== false && strpos($h, 'B0H4RLMHHL') !== false, 'feste Rotationsplätze dabei');
ok(strpos($h, 'thalia.test') !== false || get_option('sab_widget_alt') !== '1', 'Thalia-Link bleibt (wenn eingeschaltet)');
ok(($w[1] ?? '') === '{"A":1,"B":1,"C":1,"D":3,"E":3}', 'Gewichte: Bücher 1, feste Plätze 3');
ok(strpos($h, 'sab-ab-e') === false, 'kein separater Bücher-Test mehr');
ok($h2 === '', 'zweites Rotations-Widget bleibt leer (nichts doppelt)');

// 3) Im Artikel (nicht Seitenleiste): Buch unverändert
$neu(); $h = SAB::sc_widget($buch);
ok(strpos($h, 'data-sab-rot=') === false, 'außerhalb der Seitenleiste keine Rotation');

// 4) Ausgeschaltet + Gewicht
$GLOBALS['opt']['sab_rot_buecher'] = '0';
$neu(); SAB::leiste_an(); $h = SAB::sc_widget($buch); SAB::leiste_aus();
ok(strpos($h, 'data-sab-rot=') === false && strpos($h, 'sab-ab-e') !== false, 'Schalter aus: Bücher-Test wie bisher');
$GLOBALS['opt']['sab_rot_buecher'] = '1'; $GLOBALS['opt']['sab_rot_buch_gew'] = 4;
$neu(); SAB::leiste_an(); $h = SAB::sc_widget($buch); SAB::leiste_aus();
preg_match('#\}\)\(\d+,(\{[^}]*\})\);#', $h, $w);
ok(($w[1] ?? '') === '{"A":4,"B":4,"C":4,"D":3,"E":3}', 'Bücher-Gewicht einstellbar');

// 5) Produkt ohne Bild kommt nicht in die Rotation; Kurzname ohne Bezug zum Amazon-Titel wird ersetzt
$GLOBALS['opt']['sab_rot_fest'][] = ['asin' => 'B0773LBPHB', 'gew' => 3, 'pos' => 3];
$GLOBALS['opt']['sab_produkte'] = "B0B51KHZBK | Große feste Steine | Körnung 15–25 mm";
$neu(); SAB::leiste_an(); $h = SAB::sc_widget($buch); SAB::leiste_aus();
ok(strpos($h, 'B0773LBPHB') === false && strpos($h, 'B08X4D544M') !== false, 'Produkt ohne Bild fehlt, die anderen bleiben');
ok(SAB::widget_titel('B0B51KHZBK', 'de') === 'Karbid | Körnung 15–25 mm' || !isset(SAB::produkte()['B0B51KHZBK']), 'Kurzname „Große feste Steine“ wird in der Seitenleiste zu „Karbid | Körnung 15–25 mm“ (' . SAB::widget_titel('B0B51KHZBK', 'de') . ')');

// 6) Gesperrtes Produkt kommt nicht in die Rotation
$GLOBALS['opt']['sab_rot_sperre'] = ['B0H4RLMHHL'];
$neu(); SAB::leiste_an(); $h = SAB::sc_widget($buch); SAB::leiste_aus();
ok(strpos($h, 'B0H4RLMHHL') === false, 'gesperrtes Produkt fehlt');
ende();

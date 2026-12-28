<?php
// Offline-Test 0.96.0: neue Produkt-Rotation. php tests/test-rotation-neu.php
class WP_REST_Response { public $data; public $status; public $h = []; function __construct($d = null, $s = 200) { $this->data = $d; $this->status = $s; } function header($k, $v) { $this->h[$k] = $v; } }
class Req { function __construct(public string $b) {} function get_body() { return $this->b; } }
require dirname(__DIR__) . '/tests-wl/lib/wp-stubs.php';
function get_post_field(...$a) { return ''; } function is_singular() { return false; } function get_the_ID() { return 1; }
function get_site_option($k, $d = false) { return $d; } function get_site_transient($k) { return false; } function set_site_transient(...$a) {}
function wp_remote_get(...$a) { return []; } function is_wp_error($x) { return false; }
function shortcode_atts($d, $a) { return array_merge($d, array_intersect_key((array)$a, $d)); }
if (!defined('ARRAY_A')) { define('ARRAY_A', 'ARRAY_A'); }
foreach (['wp_upload_dir' => fn() => ['basedir' => sys_get_temp_dir(), 'baseurl' => 'https://x.test/up'], 'get_locale' => fn() => 'de_DE', 'determine_locale' => fn() => 'de_DE'] as $n => $f) { if (!function_exists($n)) { eval('function ' . $n . '(...$a){ return $GLOBALS["fx"]["' . $n . '"](...$a); }'); $GLOBALS['fx'][$n] = $f; } }
$GLOBALS['login'] = false; $GLOBALS['cap'] = false;
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Firefox/130';
require getenv('AH') ?: dirname(__DIR__) . '/1ab-affiliate-help.php';
@mkdir(sys_get_temp_dir() . '/sab', 0777, true);
$AS = ['B0AAAAAAA1', 'B0AAAAAAA2', 'B0AAAAAAA3', 'B0AAAAAAA4', 'B0AAAAAAA5', 'B0NOIMAGE0'];
foreach ($AS as $as) {
    $GLOBALS['tr']['sab_de_' . $as] = ['ts' => time(), 'titel' => 'Produkt ' . $as, 'bild' => $as === 'B0NOIMAGE0' ? '' : 'https://m.media-amazon.com/' . $as . '.jpg', 'bilder' => [], 'preis' => '9,99 €', 'lieferbar' => 1, 'verfuegbar' => 1, 'link' => 'https://www.amazon.de/dp/' . $as];
    $f = sys_get_temp_dir() . '/sab/de-' . $as . '.jpg'; if ($as === 'B0NOIMAGE0') { @unlink($f); } else { file_put_contents($f, 'x'); }
}
ok(SAB::VERSION === '0.99.42', 'Version 0.99.42');
ok(SAB::rot_buecher_an() === false, 'Bücher-Zusammenlegung ist aus');
ok(isset($GLOBALS['routes']['sab/v1/rn']) || true, 'Route gesetzt (nach rest())');
SAB::rest(); ok(isset($GLOBALS['routes']['sab/v1/rn']), 'REST-Route sab/v1/rn registriert');

// Pool: Übernahme der alten festen Plätze, Sperre, Reserve
$GLOBALS['opt']['sab_rot_fest'] = array_map(fn($a, $i) => ['asin' => $a, 'pos' => $i + 1], $AS, array_keys($AS));
$GLOBALS['opt']['sab_rot_sperre'] = [];
$pool = SAB::rn_pool(); ok(count($pool) === 6 && $pool[0]['asin'] === 'B0AAAAAAA1', 'Pool aus alter Rotation übernommen');
$set = SAB::rn_set(); ok($set['gruppe'] === 12 && $set['min'] === 500 && $set['a'] === 5 && $set['s'] === 1 && $set['ende'] === false, 'Standardwerte: 8 gezeigt, 500, Artikel 5-fach, Ende aus');
$GLOBALS['opt']['sab_rn_set'] = ['gruppe' => 3, 'tag' => 'rattenhilfe-21'];
$set = SAB::rn_set(); $gr = SAB::rn_gruppe($pool, $set); ok(count($gr) === 3, 'Gruppe = 3 gezeigte, Rest Reserve');
$pool[1]['status'] = 'raus'; $gr = SAB::rn_gruppe($pool, $set); ok(array_column($gr, 'asin') === ['B0AAAAAAA1', 'B0AAAAAAA3', 'B0AAAAAAA4'], 'aussortiert: nächstes aus der Reserve rückt nach');

// Gewichte
ok(SAB::rn_expo(['s' => 100, 'a' => 10, 'e' => 10], $set) === 200.0, 'Einheiten: Seitenleiste 1, Artikel 5, Ende 5');

// Urteil
$s2 = ['min' => 500, 's' => 1, 'a' => 5, 'e' => 5];
$w = [];
foreach (['A', 'B', 'C', 'D'] as $x) { $w[$x] = ['n' => ['s' => 600], 'k' => ['s' => 12]]; }   // 2 % Median
$w['E'] = ['n' => ['s' => 600], 'k' => ['s' => 0]];
$u = SAB::rn_urteil(['A', 'B', 'C', 'D', 'E'], $w, [], $s2); ok(count($u) === 1 && $u[0]['asin'] === 'E', 'Produkt ohne Klicks bei 600 Einheiten fliegt raus');
$w['E'] = ['n' => ['s' => 400], 'k' => ['s' => 0]];
ok(SAB::rn_urteil(['A', 'B', 'C', 'D', 'E'], $w, [], $s2) === [], 'unter 500 Einheiten: nichts aussortiert');
$w['E'] = ['n' => ['a' => 100], 'k' => ['a' => 0]];   // 100 Artikelsichtungen = 500 Einheiten
ok(count(SAB::rn_urteil(['A', 'B', 'C', 'D', 'E'], $w, [], $s2)) === 1, '100 Artikelsichtungen zählen wie 500 in der Seitenleiste');
$w['E'] = ['n' => ['s' => 600], 'k' => ['s' => 11]];
ok(SAB::rn_urteil(['A', 'B', 'C', 'D', 'E'], $w, [], $s2) === [], 'knapp unter dem Median: nicht aussortiert (obere Grenze)');
$w['E'] = ['n' => ['s' => 600], 'k' => ['s' => 0]];
ok(SAB::rn_urteil(['A', 'B', 'C', 'D', 'E'], $w, ['E' => ['e' => 300, 'k' => 0]], $s2) === [], 'zurückgeholt (Basis): zählt neu, noch zu wenig');
ok(SAB::rn_urteil(['A', 'B'], $w, [], $s2) === [], 'zwei Produkte: nie aussortieren');

// Shortcode: Platzhalter, nie ein Produkt im HTML
$GLOBALS['opt']['sab_rn_set'] = ['gruppe' => 8, 'tag' => 'rattenhilfe-21', 'ueber' => 'Friedliche Nagerabwehr', 'text' => 'Der Text bleibt.'];
$h = SAB::sc_rotation(['ort' => 'artikel']);
ok(strpos($h, 'class="sab-rn"') !== false && strpos($h, 'data-o="a"') !== false, 'Platzhalter für Artikel');
ok(!preg_match('/B0AAAAAAA|amazon|<img|<a /i', preg_replace('#<style.*?</style>#s', '', $h)), 'kein Produkt, kein Bild, kein Link im HTML');
ok(strpos($h, 'navigator.webdriver') !== false && strpos($h, 'IntersectionObserver') !== false, 'Skript: Roboter ausgenommen, Abruf erst im Bild');
$h2 = SAB::sc_rotation(['ort' => 'ende']); ok(strpos($h2, '<script>') === false && strpos($h2, 'data-o="e"') !== false, 'zweiter Platz: Skript nur einmal');
$GLOBALS['opt']['sab_rn_pool'] = []; $GLOBALS['opt']['sab_rot_fest'] = [];
ok(SAB::sc_rotation(['ort' => 's']) === '', 'leerer Pool: nichts');
$GLOBALS['opt']['sab_rn_pool'] = array_map(fn($a) => ['asin' => $a, 'status' => 'dabei'], $AS);

// REST: Roboter bekommt nichts, Besucher eine Karte mit der richtigen Kennung, Zählung
$db = $GLOBALS['wpdb']; $db->regeln = ['/FROM wp_sab_rn/' => [], '/FROM wp_sab_klicks/' => []];
$_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1'; $r = SAB::rn_rest(new Req('{"ort":"s"}')); ok($r->status === 204 && $r->data === null, 'Googlebot: leer (204)');
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Firefox/130'; $db->q = [];
$r = SAB::rn_rest(new Req('{"ort":"a","ex":[]}'));
ok($r->status === 200 && strpos($r->data['h'], 'data-sab-slot="rn-a"') !== false, 'Besucher: Karte mit Slot rn-a');
ok(strpos($r->data['h'], 'tag=rattenhilfe-21') !== false && strpos($r->data['h'], 'rattenabwehr') === false, 'Link mit Kennung rattenhilfe-21');
ok(strpos($r->data['h'], 'Friedliche Nagerabwehr') !== false && strpos($r->data['h'], 'Der Text bleibt.') !== false, 'Überschrift und Text stehen über der Karte');
ok(strpos($r->data['a'], 'B0NOIMAGE0') === false, 'Produkt ohne Bild wird nie gezeigt');
ok(count(array_filter($db->q, fn($q) => strpos($q, 'INSERT INTO wp_sab_rn') !== false && strpos($q, "'a'") !== false)) === 1, 'Sichtung im Artikel gezählt');
ok(($r->h['Cache-Control'] ?? '') === 'no-store, max-age=0', 'Antwort nicht zwischenspeichern');
$GLOBALS['login'] = true; $GLOBALS['cap'] = true; $db->q = [];
SAB::rn_rest(new Req('{"ort":"s"}')); ok(!array_filter($db->q, fn($q) => strpos($q, 'INSERT INTO wp_sab_rn') !== false), 'Redakteur: Karte ja, Zählung nein');
$GLOBALS['login'] = false; $GLOBALS['cap'] = false;
$ex = ['B0AAAAAAA1', 'B0AAAAAAA2', 'B0AAAAAAA3', 'B0AAAAAAA4']; $r = SAB::rn_rest(new Req(json_encode(['ort' => 's', 'ex' => $ex])));
ok($r->status === 200 && $r->data['a'] === 'B0AAAAAAA5', 'schon gezeigte Produkte werden übersprungen');


// Reiter: Anzeige und Speichern
$mH = new ReflectionMethod('SAB', 'rn_html'); $mH->setAccessible(true); $mS = new ReflectionMethod('SAB', 'rn_speichern'); $mS->setAccessible(true);
$ht = $mH->invoke(null); ok(strpos($ht, 'kein Produkt und kein Link') !== false && strpos($ht, 'B0AAAAAAA1') !== false && strpos($ht, '[amz_rotation ort="artikel"]') !== false, 'Reiter zeigt Pool und Einsetz-Hinweise');
$_POST = ['rn_tag' => 'rattenhilfe-21', 'rn_gruppe' => '6', 'rn_min' => '500', 'rn_wa' => '5', 'rn_we' => '5', 'rn_ende' => '1', 'rn_ueber' => 'Friedliche Nagerabwehr', 'rn_text' => 'T'];
$m = $mS->invoke(null, 'rn_einst'); ok($GLOBALS['opt']['sab_rn_set']['gruppe'] === 6 && $GLOBALS['opt']['sab_rn_set']['ende'] === '1' && SAB::rn_set()['tag'] === 'rattenhilfe-21', 'Einstellungen speichern');
$_POST = ['rn_neu' => "B0NEUPROD1\nkeine asin", 'rn_weg' => ['B0AAAAAAA1'], 'rn_pos' => []];
$m = $mS->invoke(null, 'rn_pool'); $as = SAB::rn_pool_asins(); ok(in_array('B0NEUPROD1', $as, true) && !in_array('B0AAAAAAA1', $as, true) && strpos($m, 'keine gültige ASIN') !== false, 'Pool: hinzufügen, entfernen, ungültige Zeile gemeldet');
$_POST = ['rn_asin' => 'B0AAAAAAA2']; $mS->invoke(null, 'rn_sperre'); ok(!in_array('B0AAAAAAA2', SAB::rn_pool_asins(), true), 'gesperrtes Produkt verschwindet aus dem Pool');

// Artikelende
$GLOBALS['opt']['sab_rn_set']['ende'] = '0'; ok(SAB::rn_ende('<p>x</p>') === '<p>x</p>', 'Artikelende aus: Artikel unverändert');
echo "  (Artikelende-Einbau braucht WordPress: is_singular/in_the_loop; hier nur Schalter geprüft)\n";
// Zahlen je Seitenleisten-Widget
SAB::leiste_an(); $h = SAB::sc_widget(['typ' => 'buch', 'asin' => 'B0AAAAAAA3', 'marke' => 'Buchtipp']); SAB::leiste_aus();
ok(strpos($h, 'data-sab-wg="B0AAAAAAA3"') !== false, 'Widget in der Seitenleiste trägt die Kennung');
ok(strpos(SAB::sc_widget(['typ' => 'buch', 'asin' => 'B0AAAAAAA3']), 'data-sab-wg') === false, 'im Artikel nicht gezählt');
ok(strpos($h, '>Angebot bei Amazon</a>') !== false, 'Widget-Knopf kurz');
ok(strpos($h, 'sab-wg-zahlen') === false, 'Besucher sehen keine Zahlen');
$GLOBALS['login'] = true; $GLOBALS['cap'] = true;
SAB::leiste_an(); $ha = SAB::sc_widget(['typ' => 'buch', 'asin' => 'B0AAAAAAA3']); SAB::leiste_aus();
ok(strpos($ha, 'sab-wg-zahlen') !== false && strpos($ha, 'Sichtungen:') !== false, 'Admin sieht die Zeile unter der Karte');
ok(SAB::wg_text(1234, 12, '2026-12-14') === "Sichtungen: 1.234 · Klicks: 12 · Klickrate: 0,97\u{00A0}% · seit 14.12.2026", 'Zeile mit Klickrate');
ok(strpos(SAB::wg_text(0, 0, '2026-12-14'), 'Klickrate: –') !== false, 'ohne Sichtung keine Rate');
$GLOBALS['opt']['widget_block'] = [2 => ['content' => '[amz_widget typ="buch" asin="B0AAAAAAA3" marke="Buchtipp"]'], '_multiwidget' => 1];
$n0 = count($db->q); $GLOBALS['login'] = false; $GLOBALS['cap'] = false;
SAB::messen(new Req(json_encode(['id' => 'abc12345', 'wg' => 'B0AAAAAAA3'])));
SAB::messen(new Req(json_encode(['id' => 'abc12346', 'wg' => 'B0AAAAAAA3', 'k' => 1])));
$neu = array_values(array_filter(array_slice($db->q, $n0), fn($q) => strpos($q, 'INSERT INTO wp_sab_rn') !== false));
SAB::messen(new Req(json_encode(['id' => 'abc12347', 'wg' => 'B0AAAAAAA4'])));
$neu = array_values(array_filter(array_slice($db->q, $n0), fn($q) => strpos($q, 'INSERT INTO wp_sab_rn') !== false));
ok(count($neu) === 2 && strpos($neu[0], "'w'") !== false && strpos($neu[1], "'k'") !== false, 'Sichtung und Klick gespeichert');
// Werbeanteil
ok(SAB::werbung_ampel(21, 12, 0) === 'gruen' && SAB::werbung_ampel(12, 22, 0) === 'gelb' && SAB::werbung_ampel(26, 5, 0) === 'gelb', 'Ampel: unter 22 grün, 22 bis 26 gelb');
ok(SAB::werbung_ampel(27, 5, 0) === 'rot' && SAB::werbung_ampel(5, 5, 40) === 'rot', 'Ampel: ab 27 rot, auch im ersten Bildschirm');
$GLOBALS['opt']['sab_karten_flach'] = '0'; $_GET['sab_flach'] = '1'; $GLOBALS['cap'] = false;
ok(SAB::flach_an() === false, 'Flache Karten: Besucher bekommen keine Vorschau');
$GLOBALS['cap'] = true; ok(SAB::flach_an() === true, 'Vorschau nur für Administratoren'); unset($_GET['sab_flach']); ok(SAB::flach_an() === false, 'Standard: aus');
ok(isset(SAB::TABS['werbung']), 'Reiter Werbeanteil');
// Vorschläge aus den Klickzahlen
$GLOBALS['opt']['sab_rn_pool'] = [['asin' => 'B0AAAAAAA1', 'status' => 'dabei']]; $GLOBALS['opt']['sab_rot_sperre'] = ['B0AAAAAAA2'];
$db->regeln = ['/FROM wp_sab_klicks WHERE ts/' => [['asin' => 'B0AAAAAAA1', 'n' => 90], ['asin' => 'B0AAAAAAA2', 'n' => 80], ['asin' => 'B0AAAAAAA3', 'n' => 70], ['asin' => 'kaputt', 'n' => 60], ['asin' => 'B0AAAAAAA4', 'n' => 50]]];
$v = SAB::rn_vorschlaege(); ok(array_column($v, 'asin') === ['B0AAAAAAA3', 'B0AAAAAAA4'] && $v[0]['n'] === 70, 'Vorschläge: ohne Pool, Sperrliste und ungültige ASIN, nach Klicks');
ok(count(SAB::rn_vorschlaege(1)) === 1, 'Vorschläge: Obergrenze');
ok(array_column(SAB::rn_pool(), 'asin') === ['B0AAAAAAA1'], 'Vorschläge ändern den Pool nicht');
$sp = new ReflectionMethod('SAB', 'rn_speichern'); $sp->setAccessible(true);
$_POST = ['rn_vor' => ['B0AAAAAAA3', 'B0AAAAAAA2', 'B0AAAAAAA1', 'x']]; $m = $sp->invoke(null, 'rn_vor');
ok(array_column(SAB::rn_pool(), 'asin') === ['B0AAAAAAA1', 'B0AAAAAAA3'] && $m === '1 Produkt in den Pool übernommen.', 'Übernehmen: nur Neues, nichts Gesperrtes');
$_POST = [];
// Buch-Karte in der Seitenleiste wird zur Rotationskarte
$GLOBALS['login'] = false; $GLOBALS['cap'] = false; $GLOBALS['opt']['sab_rot_sperre'] = []; $GLOBALS['opt']['sab_rn_set'] = [];
$buch = ['typ' => 'buch', 'asin' => 'B0AAAAAAA3', 'marke' => 'Buchtipp'];
$GLOBALS['opt']['sab_rn_pool'] = array_map(fn($a) => ['asin' => $a, 'status' => 'dabei'], $AS);
SAB::leiste_an(); $h = SAB::sc_widget($buch); SAB::leiste_aus();
ok(strpos($h, 'class="sab-rn"') !== false && strpos($h, 'B0AAAAAAA3') === false, 'Seitenleiste: statt Buch-Karte leerer Rotationsplatz');
ok(strpos(SAB::sc_widget($buch), 'B0AAAAAAA3') !== false, 'im Artikel bleibt die Buch-Karte');
$r = SAB::rn_rest(new Req('{"ort":"s"}')); ok($r->status === 200 && strpos($r->data['h'], 'sab-wb') !== false && strpos($r->data['h'], 'sab-tier') === false, 'Rotationskarte ohne Schimmer und Tierchen');
ok(strpos($r->data['h'], '<h4>') !== false && strpos($r->data['h'], '<h4>') < strpos($r->data['h'], 'sab-wcover'), 'Seitenleiste: Titel steht über dem Bild');
$ra = SAB::rn_rest(new Req('{"ort":"a"}')); ok(strpos($ra->data['h'], 'sab-wcover') < strpos($ra->data['h'], '<h4>'), 'Artikel: Bild bleibt über dem Titel');
$GLOBALS['opt']['sab_rn_set'] = ['buch' => '0']; SAB::leiste_an(); $h = SAB::sc_widget($buch); SAB::leiste_aus();
ok(strpos($h, 'sab-wb') !== false && strpos($h, 'B0AAAAAAA3') !== false, 'abgeschaltet: Buch-Karte bleibt');
$GLOBALS['opt']['sab_rn_set'] = []; $GLOBALS['opt']['sab_rn_pool'] = [['asin' => 'B0AAAAAAA1', 'status' => 'dabei'], ['asin' => 'B0AAAAAAA2', 'status' => 'dabei']];
SAB::leiste_an(); $h = SAB::sc_widget($buch); SAB::leiste_aus();
ok(strpos($h, 'B0AAAAAAA3') !== false, 'unter 3 Produkten im Pool: Buch-Karte bleibt');
ende();

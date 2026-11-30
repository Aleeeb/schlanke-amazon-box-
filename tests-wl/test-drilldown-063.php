<?php
// Offline-Test Drill-down und Backend 0.63: php tests-wl/test-drilldown-063.php [Pfad zu mini-statistik.php]
// Ohne Angabe wird der Quellcode unter statistik/src/mini-statistik/ geprüft.
define('ABSPATH', __DIR__ . '/');
if (!defined('ARRAY_A')) define('ARRAY_A', 'ARRAY_A');
$GLOBALS['opt'] = []; $GLOBALS['admin'] = true; $GLOBALS['um'] = [];
function add_action(...$a) {} function add_filter(...$a) {} function add_shortcode(...$a) {} function register_activation_hook(...$a) {}
function apply_filters($n, $v, ...$a) { return $v; } function plugin_basename($f) { return 'mini-statistik/mini-statistik.php'; }
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; } function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function wp_parse_args($a, $d) { return array_merge($d, (array)$a); }
function get_transient($k) { return false; } function set_transient(...$a) {}
function esc_url($u) { return htmlspecialchars($u); } function esc_html($t) { return htmlspecialchars((string)$t); } function esc_attr($t) { return htmlspecialchars((string)$t); }
function esc_sql($s) { return addslashes($s); } function wp_json_encode($d) { return json_encode($d); }
function sanitize_key($k) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string)$k)); }
function sanitize_text_field($s) { return trim(strip_tags((string)$s)); } function wp_unslash($s) { return $s; }
function current_user_can($c) { return $GLOBALS['admin']; } function get_current_user_id() { return 1; } function get_user_meta($u, $k, $s = false) { return $GLOBALS['um'][$k] ?? ''; }
function admin_url($p = '') { return 'https://x.test/wp-admin/' . $p; } function home_url($p = '') { return 'https://x.test' . $p; }
function add_query_arg($a, $u, $u3 = null) { if (!is_array($a)) { $a = [$a => $u]; $u = (string)$u3; } $q = []; foreach ($a as $k => $v) if ($v !== null && $v !== false) $q[] = $k . '=' . $v; return $u . (strpos($u, '?') === false ? '?' : '&') . implode('&', $q); } // wie WordPress: Werte werden nicht kodiert
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function number_format_i18n($n, $d = 0) { return number_format((float)$n, $d, ',', '.'); }
function date_i18n($f, $t = null) { return date($f, $t ?? time()); } function wp_date($f, $t = null) { return date($f, $t ?? time()); }
function selected($a, $b, $e = true) { return $a == $b ? ' selected' : ''; } function wp_nonce_field(...$a) { return ''; }
function wp_strip_all_tags($s) { return strip_tags($s); } function is_admin() { return true; }
class FakeDB { public $prefix = 'wp_'; public $log = []; public $rows = []; public $vars = [];
    function prepare($q, ...$a) { if (count($a) === 1 && is_array($a[0])) $a = $a[0]; foreach ($a as $x) { $q = preg_replace('/%[sd]/', is_int($x) ? (string)$x : "'" . addslashes((string)$x) . "'", $q, 1); } return $q; }
    function query($q) { $this->log[] = $q; return 1; }
    function get_results($q, $o = null) { $this->log[] = $q; foreach ($this->rows as $m => $r) if (strpos($q, $m) !== false) return array_map(function ($x) use ($o) { return $o === ARRAY_A ? $x : (object)$x; }, $r); return []; }
    function get_var($q) { $this->log[] = $q; foreach ($this->vars as $m => $v) if (strpos($q, $m) !== false) return $v; return 0; }
    function get_row($q) { $this->log[] = $q; return (object)['s' => 300, 'g' => 62.4]; }
    function get_col($q) { $this->log[] = $q; return []; } }
$GLOBALS['wpdb'] = new FakeDB;
require $argv[1] ?? dirname(__DIR__) . '/statistik/src/mini-statistik/mini-statistik.php';
$f = 0; function ok($c, $m) { global $f; echo ($c ? 'OK   ' : 'FEHLT ') . $m . "\n"; if (!$c) $f++; }

ok(Mini_Statistik::VERSION === '0.63.0' && strpos(file_get_contents((new ReflectionClass('Mini_Statistik'))->getFileName()), 'Version: 0.63.0') !== false, 'Version 0.63.0 in Kopfzeile und Konstante');
ok(isset(Mini_Statistik::TAB_NAMES['h']) && Mini_Statistik::TAB_NAMES['h'] === 'Heatmap', 'Neuer Reiter „Heatmap“ (lässt sich in den Einstellungen ausblenden)');
ok(class_exists('MS_Drill') && class_exists('MS_Heatmap'), 'Module geladen: Drill-down und Heatmap getrennt in eigenen Dateien');

// Werte prüfen: nur saubere Werte kommen in die Einzelheiten
ok(MS_Drill::wert('produkt', 'b0abc12345') === 'B0ABC12345' && MS_Drill::wert('produkt', "x' OR 1=1") === '', 'Produkt: nur Buchstaben und Ziffern');
ok(MS_Drill::wert('land', 'de') === 'DE' && MS_Drill::wert('land', 'DEU') === '', 'Land: zwei Buchstaben');
ok(MS_Drill::wert('quelle', 'Google.com') === 'google.com' && MS_Drill::wert('quelle', 'direkt / unbekannt') === 'direkt' && MS_Drill::wert('quelle', '') === 'direkt' && MS_Drill::wert('quelle', 'a b') === '', 'Herkunft: Host oder „direkt“');
ok(MS_Drill::wert('seite', 'beispiel.de/kaffee/') === 'beispiel.de/kaffee/' && MS_Drill::wert('seite', '/a"><script>') === '/ascript' && MS_Drill::wert('heat', 'kein-pfad') === '', 'Seite: Zeichen für HTML werden entfernt, Heatmap braucht /Pfad');
$_GET = ['ms_d' => 'seite', 'ms_v' => 'beispiel.de/k%C3%A4fer/']; ok(MS_Drill::anfrage() === ['seite', 'beispiel.de/k%C3%A4fer/'], 'Anfrage: Prozent-Zeichen im Pfad bleiben erhalten (Umlaute)');
$_GET = ['ms_d' => 'boese', 'ms_v' => 'x']; ok(MS_Drill::anfrage() === null, 'Anfrage: unbekannte Art wird ignoriert');

// Links behalten Zeitraum und Seite
ok(MS_Drill::url('seite', 'a.de/x/') === '' && MS_Drill::knopf('seite', 'a.de/x/') === '', 'Ohne laufende Auswertung keine Drill-Links');
MS_Drill::kontext('https://x.test/wp-admin/admin.php?page=mini-statistik', ['tage' => 7, 'von' => null, 'seite' => 'a.de', 'bots' => null]);
$u = MS_Drill::url('seite', 'a.de/x y/');
ok(strpos($u, 'tage=7') !== false && strpos($u, 'seite=a.de') !== false && strpos($u, 'ms_d=seite') !== false && strpos($u, 'ms_v=a.de%2Fxy%2F') !== false && strpos($u, 'bots') === false, 'Drill-Link: Zeitraum und Seite bleiben, Wert ist kodiert (' . $u . ')');
ok(MS_Drill::zurueck_url() === 'https://x.test/wp-admin/admin.php?page=mini-statistik&tage=7&seite=a.de', 'Zurück-Link führt zur Übersicht mit demselben Zeitraum');
$pc = Mini_Statistik::pg_cell('a.de/kaffee/');
ok(strpos($pc, 'class="ms-dk"') !== false && strpos($pc, 'ms_d=seite') !== false && strpos($pc, '<details class="ms-pg">') !== false, 'Seitenname: ganze Adresse wie bisher, dazu Knopf „›“ in die Einzelheiten');
ob_start(); Mini_Statistik::bars('Herkunft', [['google.com', 5, MS_Drill::url('quelle', 'google.com')], ['ohne', 2]]); $bh = ob_get_clean();
ok(substr_count($bh, 'class="ms-dl"') === 1 && strpos($bh, 'ms_d=quelle') !== false, 'Balken: Zeilen mit Ziel führen in die Einzelheiten, andere bleiben Text');

// Bedingungen: alles über prepare, Pure ohne Besucher-Zuordnung
global $wpdb;
$b = MS_Drill::bedingungen('seite', 'a.de/x/', '1=1', false);
ok($b['v'] === "site = 'a.de' AND path = '/x/'" && $b['k'] === $b['v'], 'Seite: Aufrufe, Zeit und Klicks derselben Seite');
$b = MS_Drill::bedingungen('quelle', "evil'.de", '1=1', false);
ok(strpos($b['v'], "ref = 'evil\\'.de'") !== false && strpos($b['k'], '(site, day, visitor) IN') !== false, 'Herkunft: Klicks über dieselben Besucher am selben Tag, Wert maskiert');
$b = MS_Drill::bedingungen('land', 'DE', '1=1', true);
ok($b['v'] === "cc = 'DE'" && $b['k'] === null && $b['z'] === null, 'Pure: Land ohne Zuordnung von Klicks und Zeit (braucht Besucherkennung)');
$b = MS_Drill::bedingungen('produkt', 'B0ABC12345', '1=1', false);
ok($b['k'] === "item = 'B0ABC12345'" && strpos($b['v'], "kind='click' AND item = 'B0ABC12345'") !== false, 'Produkt: Klicks auf das Produkt, Aufrufe der Seiten, auf denen es steht');

// Ansicht Seite
$wpdb->vars = ["COUNT(*) FROM wp_mini_statistik WHERE kind='view'" => 40, 'SELECT COUNT(*) FROM (SELECT DISTINCT day, visitor' => 25];
$heute = gmdate('Y-m-d');
$wpdb->rows = [
    "SELECT target, item, pn, label, via, COUNT(*) n" => [['target' => 'amazon.de', 'item' => 'B0ABC12345', 'pn' => 'Kupferband', 'label' => 'Zum Angebot', 'via' => 'img', 'n' => 3], ['target' => 'example.org', 'item' => '', 'pn' => '', 'label' => 'Mehr', 'via' => 'txt', 'n' => 1]],
    "SELECT day, COUNT(*) n" => [['day' => $heute, 'n' => 40]],
    "SELECT day, target, COUNT(*) n" => [['day' => $heute, 'target' => 'amazon.de', 'n' => 3]],
    "SELECT ref a" => [['a' => 'google.com', 'n' => 30], ['a' => '', 'n' => 10]],
    "SELECT cc, COUNT(*) n" => [['cc' => 'DE', 'n' => 35]],
    "SELECT device a" => [['a' => 'mobil', 'n' => 28]],
    "SELECT site, path, COUNT(*) n" => [['site' => 'a.de', 'path' => '/x/', 'n' => 12]],
];
$ctx = ['t' => 'wp_mini_statistik', 'w' => "day >= '2026-11-24' AND day <= '2026-11-30'", 'from' => gmdate('Y-m-d', time() - 6 * 86400), 'to' => $heute, 'days' => 7, 'pure' => false, 'remote' => null];
$h = MS_Drill::ansicht('seite', 'a.de/x/', $ctx);
ok(strpos($h, '← Zurück zur Übersicht') !== false && strpos($h, 'data-ms-zurueck') !== false && strpos($h, 'history.back()') !== false, 'Einzelheiten: Zurück (mit Browser-Verlauf, sonst Übersicht)');
ok(strpos($h, '<b>40</b><span>Aufrufe') !== false && strpos($h, '<b>25</b><span>Besucher') !== false && strpos($h, '<b>4</b><span>Klicks auf externe Links') !== false && strpos($h, '10,0 %') !== false, 'Einzelheiten Seite: Aufrufe, Besucher, Klicks, Klicks je 100 Aufrufe');
ok(strpos($h, 'Verlauf') !== false && strpos($h, '<rect class="ms-bar-v"') !== false && strpos($h, 'class="ms-vk"') !== false && substr_count($h, '<text') >= 7, 'Einzelheiten: Zeitverlauf mit Aufrufen und Klicks je Tag');
ok(strpos($h, 'ms_d=quelle&amp;ms_v=google.com') !== false && strpos($h, 'ms_v=direkt') !== false && strpos($h, 'ms_d=land&amp;ms_v=DE') !== false, 'Einzelheiten: Herkunft und Land führen weiter in deren Einzelheiten');
ok(strpos($h, 'ms_d=produkt&amp;ms_v=B0ABC12345') !== false && strpos($h, 'Kupferband') !== false && strpos($h, 'example.org') !== false, 'Einzelheiten: Klicks mit Weg zum Produkt');
ok(strpos($h, 'Heatmap öffnen') === false, 'Fremde Website: kein Heatmap-Link (Heatmap liegt auf der jeweiligen Website)');
ok(strpos($h, 'Tage</b>') !== false || strpos($h, 'ms-chip ms-on">7 Tage') !== false, 'Einzelheiten: Zeitraum wählbar, aktueller markiert');
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub']; $GLOBALS['wpdb']->rows['SELECT ref a'] = [];
// eigene Website: Heatmap-Link
$hx = MS_Drill::ansicht('seite', 'x.test/x/', $ctx);
ok(strpos($hx, 'Heatmap öffnen') !== false && strpos($hx, 'ms_d=heat&amp;ms_v=%2Fx%2F') !== false, 'Eigene Website: Link zur Heatmap der Seite');
// Ansicht Land in Pure
$hp = MS_Drill::ansicht('land', 'DE', ['pure' => true] + $ctx);
ok(strpos($hp, 'entfällt in Pure') !== false && strpos($hp, '<b>25</b><span>Besucher') === false && strpos($hp, 'Welche Seiten werden aufgerufen?') !== false, 'Pure: Besucher und Klicks dieser Besucher grau, Seiten bleiben');
// Ansicht Produkt
$hq = MS_Drill::ansicht('produkt', 'B0ABC12345', $ctx);
ok(strpos($hq, 'amazon.de/dp/B0ABC12345') !== false && strpos($hq, 'Auf welchen Seiten wird es geklickt?') !== false && strpos($hq, 'Linktexte') !== false, 'Einzelheiten Produkt: Link zu Amazon, Seiten, Linktexte');
ok(!preg_match('#class="ms-dl" href="[^"]*ms_d=produkt#', $hq), 'Einzelheiten Produkt: kein Drill-Link auf sich selbst');

// Sortierung aus 0.62.1 bleibt (Einheiten und Datum), jetzt auch in den Einzelheiten
$sj = Mini_Statistik::sortier_js();
ok(strpos($sj, 'kb:1024,mb:1048576') !== false && strpos($sj, 'ms:.001') !== false && strpos($sj, 'Date.UTC') !== false && strpos($sj, 'localeCompare(q,"de")') !== false, 'Sortierung: Einheiten (KB/MB, ms/s) und Datum wie in 0.62.1');
$src = file_get_contents((new ReflectionClass('Mini_Statistik'))->getFileName()) . file_get_contents((new ReflectionClass('MS_Drill'))->getFileName());
ok(substr_count($src, '$sortjs = self::sortier_js();') === 1, 'Übersicht nutzt dieselbe Sortierung');
ok(!preg_match('#<(script|link)[^>]+(src|href)=["\']https?://#i', $src), 'Backend lädt kein externes JavaScript oder CSS');
ok(strpos($src, "'ms_d', 'ms_v', 'hm'") !== false && strpos($src, "\$q['hm'] = '1'") !== false && strpos($src, "<!--MS_HEAT-->") !== false, 'Sende-Seiten: Einzelheiten rechnet die Zentrale, Heatmap kommt von der Seite selbst');

// report(): mit ms_d nur die Einzelheiten, Zeitraum bleibt
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub', 'def_days' => 30];
$_GET = ['tage' => '30', 'ms_d' => 'quelle', 'ms_v' => 'google.com'];
ob_start(); Mini_Statistik::report(); $r = ob_get_clean();
ok(strpos($r, 'Auswertung › Herkunft') !== false && strpos($r, 'Google') !== false && strpos($r, 'ms-tabs') === false && strpos($r, 'Zum Sortieren klicken') !== false, 'Auswertung mit ms_d: Einzelheiten statt Reiter, mit Sortierung');
ok(strpos($r, 'page=mini-statistik&amp;tage=30"') !== false, 'Auswertung mit ms_d: Zurück behält den Zeitraum');
$_GET = ['ms_d' => 'heat', 'ms_v' => '/x/'];
$wpdb->rows = ['GROUP BY typ, px, py' => [['typ' => 'v', 'px' => 0, 'py' => 0, 'n' => 3, 's' => 0]]];
ob_start(); Mini_Statistik::report(); $r = ob_get_clean();
ok(strpos($r, 'Auswertung › Heatmap') !== false && strpos($r, 'Wie weit wird gelesen?') !== false, 'Auswertung mit ms_d=heat: Heatmap-Einzelheiten der Seite');
$_GET = [];
echo $f ? "\n$f Fehler\n" : "\nAlles bestanden\n"; exit($f ? 1 : 0);

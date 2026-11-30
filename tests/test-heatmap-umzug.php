<?php
// Offline-Test Heatmap-Umzug (1AB Affiliate Help 0.94.0 + 1AB-Test-Statistik 0.63.0): php tests/test-heatmap-umzug.php
// Prüft: ohne neue Statistik bleibt in Affiliate Help alles wie bisher; mit neuer Statistik erfasst und zeigt nur noch die Statistik,
// in dieselbe Tabelle, mit denselben Zählern, ohne doppelte Erfassung.
define('SAB_SYNC', 1); define('ABSPATH', dirname(__DIR__) . '/');
const MB_IN_BYTES = 1048576; const DAY_IN_SECONDS = 86400; const HOUR_IN_SECONDS = 3600; const MINUTE_IN_SECONDS = 60;
if (!defined('ARRAY_A')) define('ARRAY_A', 'ARRAY_A');
$GLOBALS['opt'] = []; $GLOBALS['tr'] = []; $GLOBALS['admin'] = false; $GLOBALS['loggedin'] = false; $GLOBALS['uebernehmen'] = true;
function add_shortcode(...$a) {} function add_action(...$a) {} function add_filter(...$a) {} function register_activation_hook(...$a) {}
function apply_filters($n, $v, ...$a) { return $n === 'ms_heatmap_uebernehmen' ? $GLOBALS['uebernehmen'] : $v; }
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['tr'][$k] ?? false; }
function set_transient($k, $v, $t) { $GLOBALS['tr'][$k] = $v; }
function esc_url($u) { return htmlspecialchars($u); } function esc_html($t) { return htmlspecialchars((string)$t); } function esc_attr($t) { return htmlspecialchars((string)$t); } function esc_url_raw($u) { return $u; }
function wp_json_encode($d) { return json_encode($d); }
function current_user_can($c) { return $GLOBALS['admin']; } function is_user_logged_in() { return $GLOBALS['loggedin']; } function is_admin() { return false; }
function rest_url($p) { return 'https://x.test/wp-json/' . $p; } function home_url($p = '') { return 'https://x.test' . $p; } function admin_url($p = '') { return 'https://x.test/wp-admin/' . $p; }
function add_query_arg($a, $b = '', $c = null) { if (!is_array($a)) { $a = [$a => $b]; $b = $c ?? '/seite/'; } return $b . (strpos($b, '?') === false ? '?' : '&') . http_build_query($a); }
function remove_query_arg($k, $u = '') { return '/seite/'; }
function wp_create_nonce($a) { return 'n'; } function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function is_singular() { return false; } function get_post_field(...$a) { return ''; }
function dbDelta($q) { $GLOBALS['dbdelta'][] = $q; }
function plugin_basename($f) { return "1ab-affiliate-help/1ab-affiliate-help.php"; } function wp_next_scheduled($x) { return true; } function add_menu_page(...$a) {} function add_submenu_page(...$a) {}
class FakeDB { public $prefix = 'wp_'; public $log = []; public $rows = [];
    function prepare($q, ...$a) { foreach ($a as $x) { $q = preg_replace('/%[sd]/', is_int($x) ? (string)$x : "'" . $x . "'", $q, 1); } return $q; }
    function query($q) { $this->log[] = $q; return 1; } function get_charset_collate() { return ''; }
    function get_results($q, $o = null) { $this->log[] = $q; foreach ($this->rows as $m => $r) if (strpos($q, $m) !== false) return $r; return []; } }
$GLOBALS['wpdb'] = new FakeDB;
require dirname(__DIR__) . '/1ab-affiliate-help.php';
$fail = 0; function ok($c, $n) { global $fail; echo ($c ? 'OK   ' : 'FEHLER ') . $n . "\n"; if (!$c) $fail++; }
$gen = new ReflectionProperty('SAB', 'genutzt'); $gen->setAccessible(true); $gen->setValue(null, true);
$skript = function () { ob_start(); SAB::messskript(); return ob_get_clean(); };
$leiste = function () { $b = new class { public $n = []; public function add_node($a) { $this->n[$a['id']] = $a; } public function get_node($id) { return $this->n[$id] ?? null; } }; SAB::leisten_symbol($b); return $b; };
$overlay = function () { $GLOBALS['loggedin'] = true; $GLOBALS['admin'] = true; $_GET['sab_heat'] = '1'; ob_start(); SAB::heat_overlay(); $o = ob_get_clean(); unset($_GET['sab_heat']); $GLOBALS['loggedin'] = false; $GLOBALS['admin'] = false; return $o; };

// 1) Neue Statistik nicht aktiv (Klasse fehlt): alles wie bisher
ok(!SAB::heat_bei_statistik(), 'Ohne Statistik 0.63: Affiliate Help behält die Heatmap');
$s1 = $skript();
ok(strpos($s1, 'hm:1,pfad') !== false && strpos($s1, 'setInterval') !== false, 'Ohne Statistik 0.63: Heatmap-Erfassung im Messskript');
$GLOBALS['admin'] = true; $b1 = $leiste(); $GLOBALS['admin'] = false;
ok(isset($b1->n['sab-heat']), 'Ohne Statistik 0.63: Eintrag „Heatmap dieser Seite zeigen“ in der oberen Leiste');
ok(strpos(str_replace('\\/', '/', $overlay()), 'sab/v1/heat') !== false, 'Ohne Statistik 0.63: Heatmap-Ansicht von Affiliate Help');
$GLOBALS['wpdb']->log = [];
SAB::heat_speichern(['hm' => 1, 'pfad' => '/zaun/', 'dev' => 'm', 'f' => 1, 'r' => 2, 'z' => [1 => 7], 'k' => [[3, 4]]]);
$q_alt = $GLOBALS['wpdb']->log[0] ?? '';

// 2) Neue Statistik aktiv: Statistik übernimmt
require dirname(__DIR__) . '/statistik/src/mini-statistik/heatmap-modul.php';
ok(SAB::heat_bei_statistik(), 'Mit Statistik 0.63: Affiliate Help erkennt die Übernahme');
$s2 = $skript();
ok(strpos($s2, 'hm:1,pfad') === false && strpos($s2, 'setInterval') === false && strpos($s2, 'sendBeacon') !== false, 'Mit Statistik 0.63: Messskript ohne Heatmap, Klickmessung bleibt');
$GLOBALS['admin'] = true; $b2 = $leiste(); $GLOBALS['admin'] = false;
ok(!isset($b2->n['sab-heat']) && isset($b2->n['sab-leiste']), 'Mit Statistik 0.63: kein Heatmap-Eintrag von Affiliate Help in der Leiste');
ok($overlay() === '', 'Mit Statistik 0.63: keine Heatmap-Ansicht von Affiliate Help (auch nicht mit ?sab_heat=1)');
$h = MS_Heatmap::skript_html('https://x.test/?rest_route=/mini-statistik/v1/heat');
ok(strpos($h, 'hm:1,pfad') === false && strpos($h, '"hm:"+"1,pfad"') !== false && strpos($h, 'alt()') !== false, 'Statistik-Skript erkennt das alte Skript (Seite aus dem Cache) und zählt dann nicht doppelt');
ok(strpos($h, 'cookie') === false && strpos($h, 'localStorage.setItem') === false && strpos($h, 'doNotTrack') !== false, 'Statistik-Skript: kein Cookie, nichts im Browser gespeichert, „Do Not Track“ beachtet');
$GLOBALS['wpdb']->log = []; $GLOBALS['opt']['ms_heat_db'] = '1';
MS_Heatmap::speichern(['pfad' => '/zaun/', 'dev' => 'm', 'f' => 1, 'r' => 2, 'z' => [1 => 7], 'k' => [[3, 4]]]);
$q_neu = $GLOBALS['wpdb']->log[0] ?? '';
ok($q_neu !== '' && $q_neu === $q_alt, 'Gleiche Tabelle, gleiche Zähler: Statistik schreibt genau wie Affiliate Help (' . $q_neu . ')');
ok(strpos($q_neu, 'wp_sab_heat') !== false, 'Bisherige Heatmap-Daten bleiben lesbar (Tabelle wp_sab_heat)');
$GLOBALS['wpdb']->log = [];
MS_Heatmap::speichern(['pfad' => 'javascript:alert(1)', 'f' => 1]); MS_Heatmap::speichern(['pfad' => '/a/', 'z' => [99 => 5], 'k' => [[1]]]);
ok(!$GLOBALS['wpdb']->log, 'Statistik: ungültige Adressen und Werte außerhalb des Rasters werden verworfen');
$GLOBALS['opt']['sab_heat'] = '0'; MS_Heatmap::speichern(['pfad' => '/a/', 'f' => 1]); ok(!$GLOBALS['wpdb']->log, 'Statistik: gemeinsamer Schalter sab_heat = 0 schaltet aus'); unset($GLOBALS['opt']['sab_heat']);
// REST: Redaktion und Roboter werden nicht gemessen, keine IP wird gelesen
$req = new class { public $b = ''; function get_body() { return $this->b; } };
$req->b = json_encode(['pfad' => '/a/', 'f' => 1, 'r' => 0]);
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1'; MS_Heatmap::messen($req); ok(!$GLOBALS['wpdb']->log, 'Statistik: Roboter werden nicht gemessen');
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0'; $GLOBALS['loggedin'] = true; $GLOBALS['admin'] = true; MS_Heatmap::messen($req); ok(!$GLOBALS['wpdb']->log, 'Statistik: angemeldete Redaktion wird nicht gemessen'); $GLOBALS['loggedin'] = false; $GLOBALS['admin'] = false;
MS_Heatmap::messen($req); ok(count($GLOBALS['wpdb']->log) >= 1 && strpos(implode(' ', $GLOBALS['wpdb']->log), '203.0.113.9') === false, 'Statistik: Besucher wird gezählt, ohne IP');
$src = file_get_contents(dirname(__DIR__) . '/statistik/src/mini-statistik/heatmap-modul.php');
ok(strpos($src, 'REMOTE_ADDR') === false && strpos($src, 'setcookie') === false && strpos($src, 'FORWARDED') === false, 'Heatmap-Modul liest keine IP und setzt kein Cookie');
// Lesen: dieselbe Auswertung wie bisher
$GLOBALS['wpdb']->rows = ['GROUP BY typ, px, py' => [['typ' => 'v', 'px' => 0, 'py' => 0, 'n' => 10, 's' => 0], ['typ' => 'r', 'px' => 0, 'py' => 0, 'n' => 10, 's' => 0], ['typ' => 'r', 'px' => 0, 'py' => 1, 'n' => 5, 's' => 0], ['typ' => 'z', 'px' => 0, 'py' => 0, 'n' => 9, 's' => 45], ['typ' => 'k', 'px' => 3, 'py' => 4, 'n' => 2, 's' => 0]],
    'GROUP BY tag' => [['tag' => gmdate('Y-m-d'), 'n' => 10]]];
$d = MS_Heatmap::lesen('/zaun/');
ok($d['v'] === 10 && $d['r'][0] === 1.0 && $d['r'][1] === 0.5 && $d['z'][0] === 4.5 && $d['k'] === [[3, 4, 2]] && $d['t'][gmdate('Y-m-d')] === 10, 'Statistik liest die Zähler wie bisher (Aufrufe, Lesetiefe, Zeit, Klicks, Verlauf)');
$GLOBALS['wpdb']->rows = ["GROUP BY pfad, typ" => [['pfad' => '/zaun/', 'typ' => 'v', 'n' => 10, 's' => 0], ['pfad' => '/zaun/', 'typ' => 'r', 'n' => 40, 's' => 0], ['pfad' => '/zaun/', 'typ' => 'z', 'n' => 9, 's' => 300], ['pfad' => '/zaun/', 'typ' => 'k', 'n' => 3, 's' => 0], ['pfad' => '/leer/', 'typ' => 'k', 'n' => 1, 's' => 0]]];
$sl = MS_Heatmap::seiten();
ok(array_keys($sl) === ['/zaun/'] && $sl['/zaun/']['tiefe'] === 20 && $sl['/zaun/']['sek'] == 30 && $sl['/zaun/']['k'] === 3, 'Heatmap-Liste: Aufrufe, Ø Lesetiefe, Ø Zeit, Klicks je Seite');
$r = MS_Heatmap::reiter();
ok(strpos($r, 'ms_d=heat') !== false && (strpos($r, '%252Fzaun%252F') !== false || strpos($r, 'ms_v=%2Fzaun%2F') !== false), 'Heatmap-Reiter: jede Seite führt in die Einzelheiten');
$GLOBALS['wpdb']->rows = ['GROUP BY typ, px, py' => [['typ' => 'v', 'px' => 0, 'py' => 0, 'n' => 10, 's' => 0], ['typ' => 'k', 'px' => 3, 'py' => 4, 'n' => 2, 's' => 0]], 'GROUP BY tag' => [['tag' => gmdate('Y-m-d'), 'n' => 10]]];
$dt = MS_Heatmap::detail('/zaun/', 'm', 'https://x.test/zurueck');
ok(strpos($dt, '← Zurück') !== false && strpos($dt, 'https://x.test/zurueck') !== false && strpos($dt, '<circle') !== false && strpos($dt, 'ms-chip ms-on">Handy') !== false && strpos($dt, 'ms_heat=1') !== false, 'Heatmap-Einzelheiten: Zurück, Geräteauswahl, Klickkarte, Link zur Ansicht auf der Seite');
// Obere Leiste der Statistik: ein Eintrag unter „Statistik“
$GLOBALS['admin'] = true; $bb = new class { public $n = []; public function add_node($a) { $this->n[$a['id']] = $a; } public function get_node($id) { return $this->n[$id] ?? null; } };
$bb->add_node(['id' => 'ms-statistik']); MS_Heatmap::leiste($bb); $GLOBALS['admin'] = false;
ok(($bb->n['ms-heat']['parent'] ?? '') === 'ms-statistik' && strpos($bb->n['ms-heat']['href'], 'ms_heat=1') !== false, 'Statistik: „Heatmap dieser Seite zeigen“ in der oberen Leiste');

// 3) Rückweg: Statistik aktiv, aber Übernahme per Filter abgeschaltet → Affiliate Help wie bisher
$GLOBALS['uebernehmen'] = false;
ok(!SAB::heat_bei_statistik() && strpos($skript(), 'hm:1,pfad') !== false, 'Filter ms_heatmap_uebernehmen = false: Affiliate Help erfasst wieder selbst');
echo $fail ? "\n$fail FEHLER\n" : "\nAlles bestanden\n"; exit($fail ? 1 : 0);

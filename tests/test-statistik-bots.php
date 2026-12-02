<?php
// Offline-Test (ohne WordPress, mit SQLite als Datenbank-Attrappe): php tests/test-statistik-bots.php [Pfad/zu/mini-statistik.php]  (ohne Pfad: statistik/mini-statistik.zip)
// Prüft: Live-Karte zählt nur Menschen, unbestätigte Aufrufe (< 60 s) werden getrennt gezählt, Wellen-Erkennung der Liste „Verdächtige Besuche“.
define('ABSPATH', sys_get_temp_dir() . '/'); define('ARRAY_A', 'ARRAY_A'); define('OBJECT', 'OBJECT');
const DAY_IN_SECONDS = 86400; const HOUR_IN_SECONDS = 3600;
$GLOBALS['opt'] = []; $GLOBALS['fails'] = 0; $GLOBALS['n'] = 0;
function add_action(...$a) {} function add_filter(...$a) {} function add_shortcode(...$a) {} function register_activation_hook(...$a) {} function register_deactivation_hook(...$a) {}
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; } function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function get_transient($k) { return false; } function set_transient($k, $v, $t) {} function delete_transient($k) {}
function plugin_basename($f) { return 'mini-statistik/mini-statistik.php'; } function esc_html($t) { return htmlspecialchars((string)$t); } function esc_attr($t) { return htmlspecialchars((string)$t); } function esc_url($u) { return $u; }
function wp_date($f, $t = null) { return gmdate($f, $t ?? time()); } function number_format_i18n($n, $d = 0) { return number_format($n, $d, ',', '.'); }
function wp_json_encode($d) { return json_encode($d); } function home_url($p = '') { return 'https://x.test' . $p; } function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function get_user_meta($u, $k, $s = false) { return false; } function get_current_user_id() { return 1; } function current_user_can($c) { return true; }
function wp_strip_all_tags($s) { return strip_tags($s); } function plugins_url($p = '', $f = '') { return 'https://x.test/p/' . $p; } function plugin_dir_path($f) { return dirname($f) . '/'; } function plugin_dir_url($f) { return 'https://x.test/p/'; }
function admin_url($p = '') { return 'https://x.test/wp-admin/' . $p; } function trailingslashit($s) { return rtrim($s, '/') . '/'; } function wp_next_scheduled($x) { return true; }
function wp_parse_args($a, $d = []) { return array_merge($d, (array)$a); } function __($t, $d = null) { return $t; } function is_admin() { return false; } function wp_get_environment_type() { return 'production'; }

// $wpdb-Attrappe auf SQLite: prepare() wie WordPress, kleine Anpassungen für MySQL-Eigenheiten
class FakeDb {
    public $prefix = 'wp_'; public $pdo; public $insert_id = 0;
    function __construct() { $this->pdo = new PDO('sqlite::memory:'); $this->pdo->sqliteCreateFunction('GREATEST', fn(...$a) => max($a), -1);
        $this->pdo->exec("CREATE TABLE wp_mini_statistik (id INTEGER PRIMARY KEY AUTOINCREMENT, day TEXT, ts TEXT, kind TEXT, site TEXT, path TEXT, visitor TEXT, via TEXT DEFAULT '', hum INTEGER DEFAULT 0, cc TEXT DEFAULT '', device TEXT DEFAULT '', lg TEXT DEFAULT '', br TEXT DEFAULT '', os TEXT DEFAULT '', ref TEXT DEFAULT '', target TEXT DEFAULT '', label TEXT DEFAULT '', item TEXT DEFAULT '', pn TEXT DEFAULT '', hr TEXT DEFAULT '', secs INTEGER DEFAULT 0, bs INTEGER DEFAULT 0)"); }
    function prepare($q, ...$a) { if (count($a) === 1 && is_array($a[0])) $a = $a[0]; $i = 0; return preg_replace_callback('/%[sd]/', function ($m) use (&$i, $a) { $v = $a[$i++]; return $m[0] === '%d' ? (int)$v : $this->pdo->quote((string)$v); }, $q); }
    function get_var($q) { $r = $this->pdo->query($q); if (!$r) { fwrite(STDERR, "SQL-Fehler: $q\n"); return null; } $x = $r->fetch(PDO::FETCH_NUM); return $x ? $x[0] : null; }
    function get_results($q, $o = OBJECT) { $r = $this->pdo->query($q); if (!$r) { fwrite(STDERR, "SQL-Fehler: $q\n"); return []; } $rows = $r->fetchAll(PDO::FETCH_ASSOC); return $o === ARRAY_A ? $rows : array_map(fn($x) => (object)$x, $rows); }
    function get_col($q) { return array_map(fn($x) => array_values($x)[0], $this->get_results($q, ARRAY_A)); }
    function query($q) { return $this->pdo->exec($q); }
    function insert($t, $d) { $c = implode(',', array_keys($d)); $p = implode(',', array_fill(0, count($d), '?')); $s = $this->pdo->prepare("INSERT INTO $t ($c) VALUES ($p)"); $s->execute(array_values($d)); $this->insert_id = (int)$this->pdo->lastInsertId(); return 1; }
}
$wpdb = new FakeDb(); $GLOBALS['wpdb'] = $wpdb;
function ok($c, $m) { $GLOBALS['n']++; if (!$c) { $GLOBALS['fails']++; echo "FEHLER: $m\n"; } }

if (isset($argv[1])) $src = $argv[1];
else { $dir = sys_get_temp_dir() . '/ms-test-' . getmypid(); mkdir($dir); $z = new ZipArchive(); $z->open(dirname(__DIR__) . '/statistik/mini-statistik.zip'); $z->extractTo($dir); $src = $dir . '/mini-statistik/mini-statistik.php'; }
require $src;
$t = Mini_Statistik::table();
$now = time();
function row($site, $secAgo, $vis, $o = []) { global $wpdb; $ts = gmdate('Y-m-d H:i:s', time() - $secAgo);
    $wpdb->insert('wp_mini_statistik', $o + ['day' => gmdate('Y-m-d', time() - $secAgo), 'ts' => $ts, 'kind' => 'view', 'site' => $site, 'path' => '/', 'visitor' => $vis, 'cc' => 'DE', 'device' => 'desktop', 'lg' => 'de', 'br' => 'Chrome', 'os' => 'Windows']); }

// 0) Die Seite sendet das Bewegungssignal schon seit Wochen (davor wird nicht unterschieden)
$wpdb->insert('wp_mini_statistik', ['day' => gmdate('Y-m-d', time() - 864000), 'ts' => gmdate('Y-m-d H:i:s', time() - 864000), 'kind' => 'human', 'site' => 'zeckenhilfe.de', 'path' => '/', 'visitor' => 'alt', 'hum' => 1]);
// 1) Echter Mensch: Aufruf + Bewegungssignal -> zählt
row('zeckenhilfe.de', 300, 'mensch1', ['hum' => 1, 'path' => '/zecke-entfernen/']);
$wpdb->insert('wp_mini_statistik', ['day' => gmdate('Y-m-d'), 'ts' => gmdate('Y-m-d H:i:s', time() - 295), 'kind' => 'human', 'site' => 'zeckenhilfe.de', 'path' => '/zecke-entfernen/', 'visitor' => 'mensch1', 'hum' => 1]);
// 2) Neuer Aufruf (20 s alt), noch ohne Signal -> unbestätigt
row('zeckenhilfe.de', 20, 'neu1', ['path' => '/zeckenkarte/']);
// 3) Nachtwelle: 30 Aufrufe aus China, Tablet, en, nur 3 Seiten, ohne Bewegung, 05:05-05:20 (alle älter als 60 s)
$pp = ['/', '/kontakt/', '/transparenz/'];
for ($i = 0; $i < 30; $i++) row('zeckenhilfe.de', 1800 - $i * 30, 'bot' . $i, ['cc' => 'CN', 'device' => 'tablet', 'lg' => 'en', 'br' => 'Safari', 'os' => 'macOS', 'path' => $pp[$i % 3]]);
// 4) einzelner stiller Besucher (kein Muster)
row('zeckenhilfe.de', 900, 'still1', ['cc' => 'DE', 'path' => '/impressum/']);
// 5) Aufruf als automatisiert gemeldet (via=bot), frisch: sofort Roboter, nicht „unbestätigt“
row('zeckenhilfe.de', 10, 'auto1', ['via' => 'bot']);
// 6) Seite, die nie ein Bewegungssignal gesendet hat, soll wie bisher zählen
$wpdb->query("DELETE FROM wp_mini_statistik WHERE 0");

$d = Mini_Statistik::live_data('', 60, false, false);
ok($d['now'] === 1, 'jetzt: nur der echte Mensch zählt (' . $d['now'] . ')');
ok(count($d['sites']) === 1 && (int)$d['sites'][0]['n'] === 1, 'Seitenzähler: 1 Besucher');
$cc = array_column($d['countries'], 'n', 'cc');
ok(!isset($cc['CN']) && ($cc['DE'] ?? 0) === 1, 'Länderchips: China taucht nicht auf');
ok($d['pending'] === 1, 'unbestätigt: 1 neuer Aufruf (' . $d['pending'] . ')');
ok($d['gh'] === 32, 'ohne Bewegung: 30 Welle + 1 still + 1 automatisiert = 32 (' . $d['gh'] . ')');
$vsum = array_sum(array_column($d['buckets'], 'v'));
ok($vsum === 1, 'Balken zählen nur Menschen (' . $vsum . ')');
ok(count(array_filter($d['last'], fn($r) => $r['kind'] === 'view')) === 1, 'Liste ohne Roboter: nur 1 Aufruf');
$d2 = Mini_Statistik::live_data('', 60, false, true);
$gsum = 0; foreach ($d2['buckets'] as $b) $gsum += $b['r']['ohne Bewegung']['n'] ?? 0;
ok($gsum === 32, 'mit „Roboter anzeigen“: graue Gruppe im Verlauf (' . $gsum . ')');
ok(($d2['rcol']->{'ohne Bewegung'} ?? '') === '#8c8f94', 'graue Farbe');
$gr = array_filter($d2['last'], fn($r) => ($r['label'] ?? '') === 'ohne Bewegung');
ok(count($gr) >= 1 && count(array_filter($gr, fn($r) => strpos($r['target'], 'China') !== false)) >= 20, 'Liste mit Roboter: Eintrag „ohne Bewegung“ nennt das Land');
// Pure: wie bisher alle Aufrufe
$dp = Mini_Statistik::live_data('', 60, true, false);
ok($dp['now'] === 34 && $dp['pending'] === 0 && $dp['gh'] === 0, 'Pure-Ansicht unverändert: alle Aufrufe (' . $dp['now'] . ')');
// 60-Sekunden-Frist: nach Ablauf wird aus „unbestätigt“ „ohne Bewegung“
$wpdb->query("UPDATE wp_mini_statistik SET ts='" . gmdate('Y-m-d H:i:s', time() - 70) . "' WHERE visitor='neu1'");
$d3 = Mini_Statistik::live_data('', 60, false, false);
ok($d3['pending'] === 0 && $d3['gh'] === 33, 'nach 70 s: nicht mehr unbestätigt, sondern ohne Bewegung (' . $d3['pending'] . '/' . $d3['gh'] . ')');
// Spätes Bewegungssignal: Aufruf wird zum Menschen (hit() trägt hum=1 nach)
$wpdb->query("UPDATE wp_mini_statistik SET hum=1 WHERE visitor='neu1'");
$d4 = Mini_Statistik::live_data('', 60, false, false);
ok($d4['now'] === 2 && $d4['gh'] === 32, 'nachgetragenes Signal: zählt als Mensch (' . $d4['now'] . ')');

// Verdächtige Besuche
$h = Mini_Statistik::suspect_card("site='zeckenhilfe.de' AND day >= '" . gmdate('Y-m-d', time() - 86400) . "'");
ok(strpos($h, 'Verdächtige Besuche') !== false, 'Karte „Verdächtige Besuche“ erscheint');
ok(strpos($h, 'China') !== false && strpos($h, 'Welle: 30 Aufrufe') !== false, 'Welle mit 30 Aufrufen aus China erkannt');
ok(strpos($h, 'nur 3 Seiten') !== false && strpos($h, 'kein Verweis') !== false, 'Gründe: wenige Seiten, kein Verweis');
ok(strpos($h, 'Startseite') !== false || strpos($h, '/kontakt/') !== false || strpos($h, 'Kontakt') !== false, 'die drei Seiten werden genannt');
ok(strpos($h, 'impressum') === false, 'einzelner stiller Besucher steht nicht in der Liste');
ok(strpos($h, 'Welle: 1 ') === false, 'keine Welle mit einem Aufruf');
// zwei getrennte Wellen (Pause > 15 Min.)
$rows = []; foreach ([0, 30, 60, 3000, 3030, 3060, 3090] as $k => $s) $rows[] = (object)['ts' => gmdate('Y-m-d H:i:s', 1000000 + $s), 'site' => 'a.de', 'path' => '/' . ($k % 2), 'cc' => 'CN', 'device' => 'tablet', 'lg' => 'en', 'br' => 'Safari', 'os' => 'macOS', 'via' => '', 'ref' => ''];
$wv = Mini_Statistik::suspect_waves($rows);
ok(count($wv) === 2 && $wv[0]['n'] === 3 && $wv[1]['n'] === 4, 'Pause über 15 Minuten trennt Wellen');
// verschiedene Merkmale = verschiedene Gruppen
$rows[3]->cc = 'US'; $wv = Mini_Statistik::suspect_waves($rows);
ok(count($wv) === 3, 'anderes Land = andere Gruppe');
// kleine Gruppe mit Verweis: nur „keine Bewegung“, bleibt unter Score 2
$few = Mini_Statistik::suspect_run([(object)['ts' => '2026-12-02 05:00:00', 'site' => 'a.de', 'path' => '/a', 'cc' => 'DE', 'device' => 'mobil', 'lg' => 'de', 'br' => 'Chrome', 'os' => 'Android', 'via' => '', 'ref' => 'google.com']]);
ok($few['score'] === 1, 'einzelner Aufruf mit Verweis: nur 1 Grund');

echo $GLOBALS['fails'] ? "{$GLOBALS['fails']} von {$GLOBALS['n']} Prüfungen fehlgeschlagen\n" : "Alles bestanden ({$GLOBALS['n']} Prüfungen)\n";
exit($GLOBALS['fails'] ? 1 : 0);

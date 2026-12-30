<?php
// Test „Do Not Track“ (0.67.21), braucht MariaDB/MySQL: php tests/test-statistik-dnt.php [Pfad/zu/mini-statistik.php]
// Umgebung: MS_TEST_DSN (Standard mysql:host=127.0.0.1;dbname=t), MS_TEST_USER (root), MS_TEST_PASS ('')
// Prüft: Zählskript-Zweig für „Do Not Track“, anonyme Tagessummen (nichts außer Tag, Seite, Ziel, Anzahl), Roboter und Fremdschlüssel werden nicht gezählt,
// Obergrenze der Zeilen, Auswertungskarte mit Anteil, nichts landet in der Haupttabelle.
define('ABSPATH', sys_get_temp_dir() . '/ms-dnt-wp/'); define('ARRAY_A', 'ARRAY_A'); define('OBJECT', 'OBJECT');
@mkdir(ABSPATH . 'wp-admin/includes', 0777, true); file_put_contents(ABSPATH . 'wp-admin/includes/upgrade.php', '<?php');
const DAY_IN_SECONDS = 86400; const HOUR_IN_SECONDS = 3600;
$GLOBALS['opt'] = []; $GLOBALS['fails'] = 0; $GLOBALS['n'] = 0;
function add_action(...$a) {} function add_filter(...$a) {} function add_shortcode(...$a) {} function register_activation_hook(...$a) {} function register_deactivation_hook(...$a) {}
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; } function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function get_transient($k) { return false; } function set_transient($k, $v, $t) {} function delete_transient($k) {}
function plugin_basename($f) { return 'mini-statistik/mini-statistik.php'; } function esc_html($t) { return htmlspecialchars((string)$t); } function esc_attr($t) { return htmlspecialchars((string)$t); } function esc_url($u) { return $u; } function esc_sql($s) { return addslashes($s); }
function wp_date($f, $t = null) { return gmdate($f, $t ?? time()); } function number_format_i18n($n, $d = 0) { return number_format($n, $d, ',', '.'); }
function wp_json_encode($d) { return json_encode($d); } function home_url($p = '') { return 'https://x.test' . $p; } function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function get_user_meta($u, $k, $s = false) { return false; } function get_current_user_id() { return 1; } function current_user_can($c) { return true; }
function wp_strip_all_tags($s) { return strip_tags($s); } function plugins_url($p = '', $f = '') { return 'https://x.test/p/' . $p; } function plugin_dir_path($f) { return dirname($f) . '/'; } function plugin_dir_url($f) { return 'https://x.test/p/'; }
function admin_url($p = '') { return 'https://x.test/wp-admin/' . $p; } function trailingslashit($s) { return rtrim($s, '/') . '/'; } function wp_next_scheduled($x) { return true; }
function wp_parse_args($a, $d = []) { return array_merge($d, (array)$a); } function __($t, $d = null) { return $t; } function is_admin() { return false; } function wp_get_environment_type() { return 'production'; }
function is_user_logged_in() { return false; } function wp_validate_auth_cookie($c = '', $s = '') { return false; }
function dbDelta($sql) { $GLOBALS['wpdb']->pdo->exec($sql); }
class WP_REST_Response { function __construct(public $d = null, public $s = 200) {} }
class WP_REST_Request { function __construct(private $b) {} function get_body() { return $this->b; } }

class FakeDb {
    public $prefix = 'wp_'; public $pdo; public $insert_id = 0;
    function __construct() { $this->pdo = new PDO(getenv('MS_TEST_DSN') ?: 'mysql:host=127.0.0.1;dbname=t;charset=utf8mb4', getenv('MS_TEST_USER') ?: 'root', getenv('MS_TEST_PASS') ?: ''); $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT); foreach (['mini_statistik', 'mini_statistik_dnt'] as $x) $this->pdo->exec("DROP TABLE IF EXISTS wp_$x"); }
    function get_charset_collate() { return 'DEFAULT CHARSET=utf8mb4'; }
    function prepare($q, ...$a) { if (count($a) === 1 && is_array($a[0])) $a = $a[0]; $i = 0; return preg_replace_callback('/%[sd]/', function ($m) use (&$i, $a) { $v = $a[$i++]; return $m[0] === '%d' ? (int)$v : $this->pdo->quote((string)$v); }, $q); }
    function get_var($q) { $r = $this->pdo->query($q); if (!$r) { fwrite(STDERR, "SQL-Fehler: $q\n" . json_encode($this->pdo->errorInfo()) . "\n"); return null; } $x = $r->fetch(PDO::FETCH_NUM); return $x ? $x[0] : null; }
    function get_results($q, $o = OBJECT) { $r = $this->pdo->query($q); if (!$r) { fwrite(STDERR, "SQL-Fehler: $q\n" . json_encode($this->pdo->errorInfo()) . "\n"); return []; } $rows = $r->fetchAll(PDO::FETCH_ASSOC); return $o === ARRAY_A ? $rows : array_map(fn($x) => (object)$x, $rows); }
    function get_col($q) { return array_map(fn($x) => array_values($x)[0], $this->get_results($q, ARRAY_A)); }
    function query($q) { $r = $this->pdo->exec($q); if ($r === false) fwrite(STDERR, "SQL-Fehler: $q\n" . json_encode($this->pdo->errorInfo()) . "\n"); return $r; }
    function insert($t, $d) { $c = implode(',', array_keys($d)); $p = implode(',', array_fill(0, count($d), '?')); $s = $this->pdo->prepare("INSERT INTO $t ($c) VALUES ($p)"); $s->execute(array_values($d)); $this->insert_id = (int)$this->pdo->lastInsertId(); return 1; }
}
$wpdb = new FakeDb(); $GLOBALS['wpdb'] = $wpdb;
function ok($c, $m) { $GLOBALS['n']++; if (!$c) { $GLOBALS['fails']++; echo "FEHLER: $m\n"; } }

if (isset($argv[1])) $src = $argv[1]; else $src = dirname(__DIR__) . '/statistik/src/mini-statistik/mini-statistik.php';
$php = file_get_contents($src);
// Tabellen anlegen wie in activate(): nur die beiden Tabellen aus dem Quelltext holen
preg_match_all('/dbDelta\("(CREATE TABLE \$(?:t|dn|dl) \(.*?\) \{\$wpdb->get_charset_collate\(\)\};)"\);/s', $php, $m);
ok(count($m[1]) === 3, 'drei CREATE-Anweisungen gefunden (' . count($m[1]) . ')');
require $src;
foreach ($m[1] as $sql) { $sql = str_replace(['$t', '$dn', '$dl', '{$wpdb->get_charset_collate()}'], ['wp_mini_statistik', 'wp_mini_statistik_dnt', 'wp_mini_statistik_dntlive', 'DEFAULT CHARSET=utf8mb4'], $sql); $wpdb->pdo->exec($sql); }
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub', 'sites' => "zeckenhilfe.de|KEY1\nschneckenhilfe.de|KEY2", 'keep_days' => 30];
$o = Mini_Statistik::opts(); ok($o['mode'] === 'hub' && Mini_Statistik::stores($o), 'Test läuft als Zentrale');
$t = Mini_Statistik::table(); $d = Mini_Statistik::table_dnt();
function hit($arr, $ua = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0') { $_SERVER['HTTP_USER_AGENT'] = $ua; $_SERVER['REMOTE_ADDR'] = '203.0.113.9'; return Mini_Statistik::hit(new WP_REST_Request(json_encode($arr))); }
$V = ['t' => 'n', 's' => 'zeckenhilfe.de', 'k' => 'KEY1'];

// 1) Aufrufe zählen als Summe
hit($V + ['p' => '/zecke-entfernen/']); hit($V + ['p' => '/zecke-entfernen/']); hit($V + ['p' => '/']);
ok((int)$wpdb->get_var("SELECT SUM(n) FROM $d WHERE kind='v'") === 3, '3 Aufrufe gezählt');
ok((int)$wpdb->get_var("SELECT COUNT(*) FROM $d WHERE kind='v'") === 2, 'zwei Zeilen (zwei Seiten), gleiche Seite wird addiert');
ok((int)$wpdb->get_var("SELECT n FROM $d WHERE path='/zecke-entfernen/'") === 2, 'gleiche Seite zweimal = n 2');
// 2) Query-String fliegt raus, Klicks mit Produktnummer
hit($V + ['p' => '/zecke-entfernen/?x=1&email=a@b.de#frag']);
ok((int)$wpdb->get_var("SELECT n FROM $d WHERE path='/zecke-entfernen/'") === 3, 'Query-String und Anker werden abgeschnitten');
hit(['t' => 'nc', 's' => 'zeckenhilfe.de', 'k' => 'KEY1', 'p' => '/zecke-entfernen/', 'to' => 'www.amazon.de', 'i' => 'B012345678']);
hit(['t' => 'nc', 's' => 'zeckenhilfe.de', 'k' => 'KEY1', 'p' => '/zecke-entfernen/', 'to' => 'www.ebay.de', 'i' => '123456789012']);
hit(['t' => 'nc', 's' => 'zeckenhilfe.de', 'k' => 'KEY1', 'p' => '/', 'to' => 'nabu.de', 'i' => '']);
hit(['t' => 'nc', 's' => 'zeckenhilfe.de', 'k' => 'KEY1', 'p' => '/', 'to' => '']);
ok((int)$wpdb->get_var("SELECT SUM(n) FROM $d WHERE kind='c'") === 3, '3 Klicks (leeres Ziel zählt nicht)');
ok($wpdb->get_var("SELECT item FROM $d WHERE target='amazon.de'") === 'B012345678', 'Amazon-Produktnummer, www entfernt');
// 3) Nichts Persönliches in der Tabelle: nur diese Spalten, nichts in der Haupttabelle
$cols = $wpdb->get_col("SHOW COLUMNS FROM $d");
ok($cols === ['id', 'day', 'k', 'kind', 'site', 'path', 'target', 'item', 'n'], 'Spalten: nur Tag, Seite, Ziel, Anzahl (' . implode(',', $cols) . ')');
ok((int)$wpdb->get_var("SELECT COUNT(*) FROM $t") === 0, 'Haupttabelle bleibt leer');
$dump = json_encode($wpdb->get_results("SELECT * FROM $d", ARRAY_A));
ok(strpos($dump, '203.0.113') === false && stripos($dump, 'Firefox') === false && strpos($dump, 'a@b.de') === false, 'weder IP noch User-Agent noch Query in den Daten');
// 4) Roboter, falscher Schlüssel, fremde Seite, ungültiger Typ
$s0 = (int)$wpdb->get_var("SELECT SUM(n) FROM $d");
hit($V + ['p' => '/'], 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
hit(['t' => 'n', 's' => 'zeckenhilfe.de', 'k' => 'falsch', 'p' => '/']);
hit(['t' => 'n', 's' => 'fremd.de', 'k' => 'KEY1', 'p' => '/']);
ok((int)$wpdb->get_var("SELECT SUM(n) FROM $d") === $s0, 'Roboter, falscher Schlüssel und fremde Seite zählen nicht');
// 5) Obergrenze: viele verschiedene Pfade landen in einer Sammelzeile
for ($i = 0; $i < Mini_Statistik::DNT_MAX_ZEILEN + 20; $i++) hit(['t' => 'n', 's' => 'schneckenhilfe.de', 'k' => 'KEY2', 'p' => '/x' . $i . '/']);
$z = (int)$wpdb->get_var("SELECT COUNT(*) FROM $d WHERE site='schneckenhilfe.de'");
ok($z === Mini_Statistik::DNT_MAX_ZEILEN + 1, 'Obergrenze: ' . $z . ' Zeilen (Sammelzeile)');
ok((int)$wpdb->get_var("SELECT n FROM $d WHERE path='(weitere)'") === 20, 'Sammelzeile zählt den Rest (20)');
// 6) Karte: Anteil
$wd = $wpdb->prepare('day >= %s AND day <= %s', gmdate('Y-m-d'), gmdate('Y-m-d')) . $wpdb->prepare(' AND site = %s', 'zeckenhilfe.de');
$html = Mini_Statistik::dnt_card($wd, 7, 1); // 4 Aufrufe von DNT, 7 normale; 2 Amazon/eBay-Klicks von DNT, 1 normaler
ok(strpos($html, '36,4 %') !== false, 'Anteil Aufrufe 4 von 11 = 36,4 % (' . preg_replace('/\s+/', ' ', strip_tags($html)) . ')');
ok(strpos($html, '66,7 %') !== false, 'Anteil Klicks 2 von 3 = 66,7 %');
$leer = Mini_Statistik::dnt_card($wpdb->prepare('day >= %s AND day <= %s', '2000-01-01', '2000-01-02'), 5, 0);
ok(strpos($leer, 'Noch keine') !== false, 'ohne Daten: Hinweis statt Zahlen');
// 7) Aufräumen löscht alte Zeilen
$wpdb->query("INSERT INTO $d (day, k, kind, site, n) VALUES ('2020-01-01', 'alt', 'v', 'zeckenhilfe.de', 5)");
Mini_Statistik::cleanup();
ok((int)$wpdb->get_var("SELECT COUNT(*) FROM $d WHERE day='2020-01-01'") === 0, 'Aufräumen löscht alte Do-Not-Track-Zeilen');
// 7b) Echtzeit (0.67.22): anonyme Einträge, nur Herkunftsdomain, ohne Kennung; 48 Std.
$L = Mini_Statistik::table_dntlive();
$wpdb->query("DELETE FROM $L");
hit($V + ['p' => '/zecke-entfernen/?x=1', 'r' => 'https://www.google.com/search?q=zecke&email=a@b.de']);
hit($V + ['p' => '/', 'r' => 'https://zeckenhilfe.de/']);
hit(['t' => 'nc', 's' => 'zeckenhilfe.de', 'k' => 'KEY1', 'p' => '/', 'to' => 'www.amazon.de', 'i' => 'B012345678']);
$lc = $wpdb->get_col("SHOW COLUMNS FROM $L");
ok($lc === ['id', 'ts', 'kind', 'site', 'path', 'ref', 'target', 'item'], 'Echtzeit-Tabelle: nur Minute, Seite, Herkunft, Ziel (' . implode(',', $lc) . ')');
ok($wpdb->get_var("SELECT ref FROM $L WHERE path='/zecke-entfernen/'") === 'google.com', 'Herkunft nur als Domain, ohne Query');
ok($wpdb->get_var("SELECT ref FROM $L WHERE path='/' AND kind='v'") === '', 'eigene Seite ist keine Herkunft');
ok(preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:00$/', (string)$wpdb->get_var("SELECT ts FROM $L LIMIT 1")) === 1, 'Zeit nur auf die Minute genau');
$dump = json_encode($wpdb->get_results("SELECT * FROM $L", ARRAY_A));
ok(strpos($dump, '203.0.113') === false && stripos($dump, 'Firefox') === false && strpos($dump, 'a@b.de') === false && strpos($dump, 'q=zecke') === false, 'Echtzeit: weder IP noch User-Agent noch Query');
$ld = Mini_Statistik::live_data('zeckenhilfe.de', 30);
$dl = array_values(array_filter($ld['last'], fn($r) => !empty($r['dnt'])));
ok(count($dl) === 3, 'Echtzeit zeigt 3 Do-Not-Track-Zeilen (' . count($dl) . ')');
ok(($ld['dn'] ?? 0) === 2, 'Do-Not-Track-Aufrufe in 30 Min.: 2');
$kl = array_values(array_filter($dl, fn($r) => $r['kind'] === 'click'));
ok(count($kl) === 1 && $kl[0]['partner'] === 'Amazon' && strpos($kl[0]['href'], 'B012345678') !== false && $kl[0]['u'] === '' && $kl[0]['uc'] === 0, 'Klick mit Amazon-Link, ohne Besucherbuchstabe');
$bd = array_sum(array_map(fn($b) => $b['d'] ?? 0, $ld['buckets'])); ok($bd === 2, 'Verlauf: 2 graue Aufrufe');
$wpdb->query("INSERT INTO $L (ts, kind, site) VALUES ('2020-01-01 00:00:00', 'v', 'zeckenhilfe.de')");
Mini_Statistik::cleanup();
ok((int)$wpdb->get_var("SELECT COUNT(*) FROM $L WHERE ts < '2021-01-01'") === 0, 'Aufräumen löscht alte Echtzeit-Einträge');
// 8) Zählskript: DNT-Zweig vorhanden, ohne Speicher, ohne Cookie
ok(strpos($php, 'navigator.doNotTrack==="1"||window.doNotTrack==="1"){') !== false, 'Skript hat den Do-Not-Track-Zweig');
preg_match('/Do Not Track \(0\.67\.21\).*?return;\}/s', $php, $sk); $dn = $sk[0] ?? '';
ok($dn !== '' && !preg_match('/localStorage|sessionStorage|document\.cookie|indexedDB|screen\.|userAgent|Intl\./', $dn), 'DNT-Zweig im Skript nutzt weder Speicher noch Gerätemerkmale noch Herkunft');
echo "\n" . $GLOBALS['n'] . " Prüfungen, " . $GLOBALS['fails'] . " Fehler\n"; exit($GLOBALS['fails'] ? 1 : 0);

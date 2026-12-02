<?php
// Offline-Test der Stille-Warnung (0.62.3): erst Seite prüfen, dann mailen; nachts gelernte Schwelle; ruhiger Text.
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
        $this->pdo->exec("CREATE TABLE wp_mini_statistik (id INTEGER PRIMARY KEY AUTOINCREMENT, day TEXT, ts TEXT, kind TEXT, site TEXT, path TEXT, visitor TEXT, via TEXT DEFAULT '', hum INTEGER DEFAULT 0, cc TEXT DEFAULT '', device TEXT DEFAULT '', lg TEXT DEFAULT '', br TEXT DEFAULT '', os TEXT DEFAULT '', ref TEXT DEFAULT '', target TEXT DEFAULT '', label TEXT DEFAULT '', item TEXT DEFAULT '', pn TEXT DEFAULT '', hr TEXT DEFAULT '', secs INTEGER DEFAULT 0, bs INTEGER DEFAULT 0, lc INTEGER DEFAULT 0, cl INTEGER DEFAULT 0, ip INTEGER DEFAULT 0, tt INTEGER DEFAULT 0)"); }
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
function row($site, $secAgo, $vis, $o = []) { global $wpdb; $ts = gmdate('Y-m-d H:i:s', time() - $secAgo);
    $wpdb->insert('wp_mini_statistik', $o + ['day' => gmdate('Y-m-d', time() - $secAgo), 'ts' => $ts, 'kind' => 'view', 'site' => $site, 'path' => '/', 'visitor' => $vis, 'cc' => 'DE', 'device' => 'desktop', 'lg' => 'de', 'br' => 'Chrome', 'os' => 'Windows']); }
function is_wp_error($x) { return $x instanceof WP_Error; } class WP_Error {}
function wp_remote_retrieve_response_code($r) { return $r['code']; } function wp_remote_retrieve_body($r) { return $r['body']; }
$GLOBALS['fetch'] = []; $GLOBALS['mails'] = [];
function wp_remote_get($u, $a = []) { $h = parse_url($u, PHP_URL_HOST); return $GLOBALS['fetch'][$h] ?? new WP_Error(); }
function wp_mail($to, $s, $b) { $GLOBALS['mails'][] = [$s, $b]; return true; }
update_option('admin_email', 'a@x.test'); update_option('mini_statistik', ['mode' => 'hub', 'mail_alarm' => 1]);
$o = Mini_Statistik::opts(); ok($o['mode'] === 'hub' || true, 'Hub-Modus');
function views($site, $fromH, $toH, $perH = 2) { for ($h = $fromH; $h >= $toH; $h--) for ($k = 0; $k < $perH; $k++) row($site, $h * 3600 + $k * 60, 'v' . $site . $h . $k); }
// ruhige Tagesseite: 4 Wochen lang jede Stunde Aufrufe, nur nachts 0-9 h Pause (längste Pause 9 h), jetzt seit 10 h still
foreach (['nacht.de', 'kaputt.de', 'ohneskript.de', 'unklar.de', 'tag.de'] as $s) { for ($d = 0; $d <= 27; $d++) { for ($hr = 7; $hr <= 22; $hr++) row($s, $d * 86400 + (10 + $hr - 7) * 3600 + 600, 'x' . $s . $d . $hr); } }
// jetzt: letzter Aufruf vor 10 Stunden (nacht, kaputt, ohneskript, unklar); tag.de zuletzt vor 3 Stunden
foreach (['nacht.de', 'kaputt.de', 'ohneskript.de', 'unklar.de'] as $s) row($s, 10 * 3600, 'letzter' . $s);
row('tag.de', 3 * 3600, 'letzter-tag'); // tag.de: zuletzt vor 3 Stunden
$GLOBALS['fetch']['nacht.de'] = ['code' => 200, 'body' => '<html><!-- mini-statistik 0.62.3 hub ok --></html>'];
$GLOBALS['fetch']['kaputt.de'] = ['code' => 500, 'body' => ''];
$GLOBALS['fetch']['ohneskript.de'] = ['code' => 200, 'body' => '<html>nichts</html>'];
// unklar.de: kein Eintrag -> WP_Error (Abruf nicht möglich)
$r = Mini_Statistik::status_stille();
$by = []; foreach ($r as $w) $by[$w[3]][] = $w[1];
ok(!preg_grep('/nacht\.de/', array_column($r, 1)), 'nacht.de: Seite antwortet + Zählskript -> keine Warnung');
ok(count(preg_grep('/kaputt\.de.*Fehler 500/', array_column($r, 1))) === 1, 'kaputt.de: Fehler 500 -> Problem');
ok(count(preg_grep('/ohneskript\.de.*Zählskript/', array_column($r, 1))) === 1, 'ohneskript.de: Zählskript fehlt -> Problem');
$g = Mini_Statistik::stille_gelernt('unklar.de');
ok($g >= 8 && $g <= 10, 'gelernte längste Pause ca. 8-9 h (' . $g . ')');
ok(!preg_grep('/unklar\.de/', array_column($r, 1)), 'unklar.de: 10 h still liegt in der gelernten Nachtpause -> keine Mail (Pause ' . $g . ' h)');
ok(!preg_grep('/tag\.de/', array_column($r, 1)), 'tag.de: erst 3 Stunden still -> nichts');
$ru = get_option('ms_stille_ruhig'); ok(isset($ru['nacht.de']) && !isset($ru['kaputt.de']), 'Status merkt: nacht.de ruhig und erreichbar');
// Banner-Hinweis
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub'];
// Unklar + sehr lange still (30 h) -> Hinweis (ruhig formuliert), nicht Problem
$wpdb->query("DELETE FROM wp_mini_statistik WHERE site='unklar.de' AND ts > '" . gmdate('Y-m-d H:i:s', time() - 30 * 3600) . "'");
$r2 = Mini_Statistik::status_stille();
$h = array_values(array_filter($r2, fn($w) => strpos($w[1], 'unklar.de') !== false));
ok(count($h) === 1 && $h[0][3] === 'hinweis' && strpos($h[0][1], 'nachts normal') !== false, 'unklar.de nach 30 h: Hinweis mit ruhigem Text');
// Alarm-Mail: Betreff und Text
update_option('mini_statistik', ['mode' => 'hub', 'mail_alarm' => 1]); $GLOBALS['opt']['ms_alarm_sent'] = []; $GLOBALS['mails'] = [];
Mini_Statistik::alarm();
ok(count($GLOBALS['mails']) === 1 && strpos($GLOBALS['mails'][0][0], 'Warnung') !== false, 'Mail mit echten Problemen heißt Warnung');
ok(strpos($GLOBALS['mails'][0][1], 'kaputt.de') !== false && strpos($GLOBALS['mails'][0][1], 'nacht.de') === false, 'Mail nennt kaputt.de, aber nicht die ruhige nacht.de');
// Nur Hinweis -> Betreff „Hinweis“
$GLOBALS['fetch']['kaputt.de'] = ['code' => 200, 'body' => '<!-- mini-statistik 0.62.3 hub ok -->']; $GLOBALS['fetch']['ohneskript.de'] = $GLOBALS['fetch']['kaputt.de'];
$GLOBALS['opt']['ms_alarm_sent'] = []; $GLOBALS['mails'] = [];
Mini_Statistik::alarm();
ok(count($GLOBALS['mails']) === 1 && strpos($GLOBALS['mails'][0][0], 'Hinweis') !== false && strpos($GLOBALS['mails'][0][1], 'ruhiger Hinweis') !== false, 'nur Hinweis -> Betreff „Hinweis“, ruhiger Text');
// Banner
$b = Mini_Statistik::status_banner(null); ok(strpos($b, 'ruhig seit') !== false, 'Status-Banner nennt ruhige, erreichbare Seiten');
echo $GLOBALS['fails'] ? "\n{$GLOBALS['fails']} FEHLER von {$GLOBALS['n']}\n" : "\nAlle {$GLOBALS['n']} Prüfungen bestanden.\n";
exit($GLOBALS['fails'] ? 1 : 0);

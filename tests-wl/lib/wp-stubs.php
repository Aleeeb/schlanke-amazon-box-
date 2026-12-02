<?php
// Kleine WordPress-Attrappe für Offline-Tests der 1AB-Test-Statistik (ab 0.63). Wird von tests-wl/*.php eingebunden.
if (!defined('ABSPATH')) define('ABSPATH', sys_get_temp_dir() . '/ms-test/');
@mkdir(ABSPATH . 'wp-admin/includes', 0777, true); if (!is_file(ABSPATH . 'wp-admin/includes/upgrade.php')) file_put_contents(ABSPATH . 'wp-admin/includes/upgrade.php', "<?php\n");
if (!defined('DAY_IN_SECONDS')) { define('DAY_IN_SECONDS', 86400); define('HOUR_IN_SECONDS', 3600); define('MINUTE_IN_SECONDS', 60); }
if (!defined('ARRAY_A')) define('ARRAY_A', 'ARRAY_A');
$GLOBALS['opt'] = $GLOBALS['opt'] ?? []; $GLOBALS['tr'] = []; $GLOBALS['hooks'] = []; $GLOBALS['cap'] = false; $GLOBALS['login'] = false; $GLOBALS['routes'] = [];
function add_action($h, $f, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][] = $f; }
function add_filter($h, $f, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][] = $f; }
function apply_filters($h, $v, ...$a) { return array_key_exists($h, $GLOBALS['filter'] ?? []) ? $GLOBALS['filter'][$h] : $v; } // Test kann Filter vorgeben: $GLOBALS['filter'][name] = Wert
function add_shortcode(...$a) {} function register_activation_hook(...$a) {}
function plugin_basename($f) { return basename(dirname($f)) . '/' . basename($f); }
function plugin_dir_path($f) { return dirname($f) . '/'; } function plugin_dir_url($f) { return 'https://x.test/wp-content/plugins/' . basename(dirname($f)) . '/'; }
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['tr'][$k] ?? false; }
function set_transient($k, $v, $t = 0) { $GLOBALS['tr'][$k] = $v; return true; }
function delete_transient($k) { unset($GLOBALS['tr'][$k]); }
function wp_parse_args($a, $d) { return array_merge($d, (array)$a); }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function home_url($p = '') { return 'https://x.test' . $p; }
function trailingslashit($s) { return rtrim((string)$s, '/') . '/'; }
function admin_url($p = '') { return 'https://x.test/wp-admin/' . $p; }
function rest_url($p = '') { return 'https://x.test/wp-json/' . $p; }
function esc_url($u) { return htmlspecialchars((string)$u, ENT_QUOTES); } function esc_url_raw($u) { return (string)$u; }
function esc_html($t) { return htmlspecialchars((string)$t, ENT_QUOTES); } function esc_attr($t) { return htmlspecialchars((string)$t, ENT_QUOTES); }
function esc_sql($s) { return addslashes((string)$s); }
function wp_json_encode($d) { return json_encode($d); }
function wp_strip_all_tags($s) { return strip_tags((string)$s); }
function sanitize_key($k) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$k)); }
function sanitize_text_field($s) { return trim(strip_tags((string)$s)); }
function wp_unslash($s) { return $s; }
function number_format_i18n($n, $d = 0) { return number_format((float)$n, $d, ',', '.'); }
function current_user_can($c) { return $GLOBALS['cap']; }
function is_user_logged_in() { return $GLOBALS['login']; }
function is_admin() { return false; } function is_preview() { return false; } function is_customize_preview() { return false; } function is_404() { return false; } function is_search() { return false; }
function wp_create_nonce($a) { return 'nonce'; }
function add_query_arg($a, $u = '', $u3 = null) { if (!is_array($a)) { $a = [$a => $u]; $u = (string)$u3; } $q = []; foreach ($a as $k => $v) if ($v !== null) $q[] = $k . '=' . $v; return $u . (strpos($u, '?') === false ? '?' : '&') . implode('&', $q); }
function remove_query_arg($k, $u = '') { return '/ohne'; }
function wp_next_scheduled($x) { return true; } function wp_schedule_event(...$a) {}
function register_rest_route($ns, $r, $a) { $GLOBALS['routes'][$ns . $r] = $a; }
function get_current_user_id() { return 1; } function get_user_meta(...$a) { return ''; }
function wp_date($f, $t = null) { return gmdate($f, $t ?? time()); }
function wp_nonce_field(...$a) { return ''; }
function dbDelta($sql) { $GLOBALS['dbdelta'][] = $sql; }
if (!class_exists('WP_REST_Response')) { class WP_REST_Response { public $data; public $status; function __construct($d = null, $s = 200) { $this->data = $d; $this->status = $s; } } }
// Datenbank-Attrappe: merkt sich Abfragen, Antworten über Regeln [Muster => Ergebnis]
class MS_FakeDB {
    public $prefix = 'wp_'; public $q = []; public $regeln = [];
    function prepare($q, ...$a) { if (count($a) === 1 && is_array($a[0])) $a = $a[0]; foreach ($a as $x) { $q = preg_replace('/%[sd]/', is_int($x) ? (string)$x : "'" . addslashes((string)$x) . "'", $q, 1); } return $q; }
    function esc_like($s) { return addcslashes((string)$s, '_%\\'); }
    function treffer($q) { $this->q[] = $q; foreach ($this->regeln as $m => $r) if (preg_match($m, $q)) return $r; return null; }
    function query($q) { $this->treffer($q); return 1; }
    function get_results($q, $o = null) { $r = $this->treffer($q) ?? []; return $o === ARRAY_A ? array_map(function ($x) { return (array)$x; }, $r) : array_map(function ($x) { return (object)$x; }, $r); }
    function get_col($q) { return (array)($this->treffer($q) ?? []); }
    function get_var($q) { $r = $this->treffer($q); return is_array($r) ? reset($r) : $r; }
    function get_row($q) { $r = $this->treffer($q); return $r === null ? null : (object)$r; }
    function insert($t, $d) { $this->q[] = 'INSERT ' . $t . ' ' . json_encode($d); return 1; }
    function get_charset_collate() { return ''; }
}
$GLOBALS['wpdb'] = new MS_FakeDB();
$GLOBALS['fehler'] = 0;
function ok($c, $m) { echo ($c ? 'OK    ' : 'FEHLER ') . $m . "\n"; if (!$c) $GLOBALS['fehler']++; }
function ende() { echo $GLOBALS['fehler'] ? "\n" . $GLOBALS['fehler'] . " FEHLER\n" : "\nAlles bestanden\n"; exit($GLOBALS['fehler'] ? 1 : 0); }

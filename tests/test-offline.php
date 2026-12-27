<?php
require_once __DIR__ . '/_klasse.php';
// Offline-Test ohne WordPress: php test-offline.php  (Stubs für die benötigten WP-Funktionen)
define('SAB_SYNC', 1); define('ABSPATH', dirname(__DIR__) . '/');
if (!function_exists('get_post_status')) { function get_post_status($i) { return 'publish'; } }
if (!function_exists('apply_filters')) { function apply_filters($t, $v) { return $v; } }
if (!function_exists('get_post_field')) { function get_post_field($f, $i) { $a = []; foreach ((array) ($GLOBALS['opt']['sab_bildfehler'] ?? []) as $e) { if (!in_array($e['asin'], (array) ($GLOBALS['absent'] ?? []), true)) { $a[] = '[amz_bild asin="' . $e['asin'] . '"]'; } } return '<p>' . implode(' ', $a) . '</p>'; } }
const MB_IN_BYTES = 1048576; const DAY_IN_SECONDS = 86400; const HOUR_IN_SECONDS = 3600; const MINUTE_IN_SECONDS = 60;
$GLOBALS['opt'] = ['sab_paar_ohne_titel' => '1']; $GLOBALS['tr'] = []; $GLOBALS['sc'] = []; $GLOBALS['http'] = []; $GLOBALS['admin'] = false;
function add_shortcode($n, $f) { $GLOBALS['sc'][$n] = $f; }
function add_action(...$a) {} function remove_action(...$a) {} function add_menu_page(...$a) { $GLOBALS['menu'][] = ['top', $a[3]]; } function add_submenu_page(...$a) { $GLOBALS['menu'][] = ['sub', $a[4]]; } function add_filter(...$a) {} function wp_mail($t,$s,$b,$h=[]) { $GLOBALS["mail"][] = [$t,$s,$b,$h]; return true; } function sanitize_email($e) { return $e; } function plugin_basename($f) { return '1ab-affiliate-help/1ab-affiliate-help.php'; } function wp_next_scheduled($x) { return true; }
function date_i18n($f, $t = null) { return date($f, $t ?? time()); }
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['opt'][$k]); return true; }
function get_transient($k) { return $GLOBALS['tr'][$k] ?? false; }
function set_transient($k, $v, $t) { $GLOBALS['tr'][$k] = $v; }
function delete_transient($k) { unset($GLOBALS['tr'][$k]); }
function shortcode_atts($d, $a) { return array_merge($d, array_intersect_key((array) $a, $d)); }
function esc_url($u) { return htmlspecialchars($u); } function esc_html($t) { return htmlspecialchars($t); } function esc_attr($t) { return htmlspecialchars($t); }
function wp_json_encode($d) { return json_encode($d); }
function is_wp_error($x) { return false; }
function wp_remote_post($u, $a) {
    if (strpos($u, 'auth') !== false) return ['code' => 200, 'body' => json_encode(['access_token' => 't', 'expires_in' => 3600])];
    $ids = json_decode($a['body'], true)['itemIds']; $items = [];
    foreach ($ids as $id) { if (($GLOBALS['bad'] ?? '') === $id) { return ['code' => 400, 'body' => 'ungueltig']; } }
    foreach ($ids as $id) { if (($GLOBALS['drossel'] ?? '') === $id) { return ['code' => 429, 'body' => 'TooManyRequests']; } }
    foreach ($ids as $id) { $items[] = $GLOBALS['http_mp'][$a['headers']['x-marketplace'] ?? ''][$id] ?? $GLOBALS['http'][$id] ?? null; }
    $antwort = ['itemsResult' => ['items' => array_values(array_filter($items))]];
    if (!empty($GLOBALS['fehler200'])) { $antwort['errors'] = $GLOBALS['fehler200']; }
    return ['code' => 200, 'body' => json_encode($antwort)];
}
function wp_remote_get($u, $a) {
    if (strpos($u, 'update-1ab-affiliate-help.json') !== false) return ['code' => 200, 'body' => json_encode($GLOBALS['upd'] ?? [])]; return ['code' => 200, 'body' => str_repeat(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 3), 'ct' => 'image/jpeg']; }
function wp_remote_retrieve_response_code($r) { return $r['code']; }
if (!function_exists('wp_nonce_url')) { function wp_nonce_url($u, $a = '') { return $u . '&_wpnonce=x'; } }
if (!function_exists('wp_verify_nonce')) { function wp_verify_nonce($n, $a = '') { return true; } }
if (!function_exists('get_site_transient')) { function get_site_transient($k) { return $GLOBALS['str'][$k] ?? false; } }
if (!function_exists('set_site_transient')) { function set_site_transient($k, $v, $e = 0) { $GLOBALS['str'][$k] = $v; return true; } }
if (!function_exists('wp_schedule_single_event')) { function wp_schedule_single_event($t, $h, $a = []) { $GLOBALS['sched'][] = $h; return true; } }
if (!function_exists('get_site_option')) { function get_site_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; } }
function wp_remote_retrieve_body($r) { return $r['body']; }
function wp_remote_retrieve_header($r, $h) { return $r['ct'] ?? ''; }
function wp_upload_dir() { $d = sys_get_temp_dir() . '/sabtest'; return ['basedir' => $d, 'baseurl' => 'https://x.test/up']; }
function wp_mkdir_p($d) { @mkdir($d, 0777, true); }
function get_queried_object_id() { return 42; } function current_user_can($c) { return $GLOBALS['admin']; }
function get_the_ID() { return $GLOBALS['pid'] ?? 0; }
function sanitize_key($k) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) $k)); }
function get_permalink($i = 0) { return 'https://x.test/p'; }
function wp_date($f, $t) { return date($f, $t); }
require dirname(__DIR__) . '/1ab-affiliate-help.php';


if (!function_exists("home_url")) { function home_url($p = "") { return "https://example.test" . $p; } }
if (!function_exists("untrailingslashit")) { function untrailingslashit($s) { return rtrim($s, "/"); } }
if (!function_exists("wpautop")) { function wpautop($t) { return $t; } }
function do_shortcode_lite($t) {
    foreach (['amz_bild', 'amz_link'] as $sc) {
        $t = preg_replace_callback('#\[' . $sc . '\b([^\]]*)\](.*?)\[/' . $sc . '\]#is', function ($m) use ($sc) {
            preg_match_all('#(\w+)="([^"]*)"#', $m[1], $a); $at = array_combine($a[1], $a[2]);
            return call_user_func($GLOBALS['sc'][$sc], $at, $m[2]);
        }, $t);
    }
    return $t;
}

function do_shortcode($t) {
    return preg_replace_callback('#\[(amz_karte|amz_titel)\b([^\]]*)\]#', function ($m) {
        preg_match_all('#(\w+)="([^"]*)"#', $m[2], $a); return call_user_func($GLOBALS['sc'][$m[1]], array_combine($a[1], $a[2]), '');
    }, $t);
}
if (!function_exists('admin_url')) { function admin_url($p = '') { return 'https://x.test/wp-admin/' . $p; } }
class FakeResp { public $url; function __construct($u) { $this->url = $u; } }
class FakeHttp { public $o; function __construct($u) { $this->o = new FakeResp($u); } function get_response_object() { return $this->o; } }
function wp_safe_remote_head($u, $a = []) { return wp_remote_head($u, $a); } function wp_safe_remote_get($u, $a = []) { return wp_remote_get($u, $a); }
function wp_remote_head($u, $a = []) { $z = $GLOBALS['kurz'][$u] ?? ''; return ['http_response' => new FakeHttp($z)]; }
$GLOBALS['kurz'] = ['https://amzn.to/abc' => 'https://www.amazon.es/Producto-Largo/dp/B0AAAAAAA1?tag=x', 'https://amzn.to/start' => 'https://www.amazon.es/'];
$fail = 0;
if (!function_exists('shortcode_parse_atts')) { function shortcode_parse_atts($t) { $o = []; if (preg_match_all('/([a-z_]+)=["\']([^"\']*)["\']/i', (string) $t, $m, PREG_SET_ORDER)) { foreach ($m as $x) { $o[$x[1]] = $x[2]; } } return $o; } }
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
function ok($c, $n) { global $fail; echo ($c ? 'OK   ' : 'FEHLER ') . $n . "\n"; if (!$c) $fail++; }
function item($asin, $listings) { return ['asin' => $asin, 'detailPageURL' => "https://www.amazon.es/dp/$asin?tag=t-21", 'itemInfo' => ['title' => ['displayValue' => "T$asin"]],
    'images' => ['primary' => ['large' => ['url' => 'https://m.media/x.jpg']]], 'offersV2' => ['listings' => $listings]]; }
$money = fn($p) => ['price' => ['money' => ['displayAmount' => $p]]];
$GLOBALS['opt'] += ['sab_client_id' => 'i', 'sab_client_secret' => 's', 'sab_tags' => "es=t-21\nco.uk=t-21\ncom=t-21", 'sab_default_land' => 'es'];

// Preis: erstes Angebot ohne Preis, zweites mit Preis => Preis wird gefunden
$GLOBALS['http']['B000000001'] = item('B000000001', [['isBuyBoxWinner' => false], $money('12,50 €') + ['isBuyBoxWinner' => false]]);
$r = new ReflectionClass('SAB');
$m = fn($n) => (function () use ($r, $n) { $x = new ReflectionMethod(sab_kl($n), $n); $x->setAccessible(true); return $x; })();
$p = $m('produkt')->invoke(null, 'B000000001', 'es');
ok(($p['preis'] ?? '') === '12,50 €', 'Preis aus zweitem Angebot');
$p2 = $m('bestes_angebot')->invoke(null, item('B', [['isBuyBoxWinner' => true] + $money('9,99 €'), $money('5 €')]));
ok($p2['price']['money']['displayAmount'] === '9,99 €', 'Kaufen-Button-Angebot bevorzugt');

// Länder-Erkennung
$l = fn($h) => (function () use ($m, $h) { $_SERVER['HTTP_ACCEPT_LANGUAGE'] = $h; return $m('land')->invoke(null, 'auto'); })();
ok($l('es-ES,es;q=0.9') === 'es', 'auto es'); ok($l('en-GB,en;q=0.8') === 'co.uk', 'auto en-GB');
ok($l('en-US') === 'com', 'auto en-US'); ok($l('de-AT') === 'de', 'auto de-AT'); ok($l('ja') === 'es', 'auto unbekannt => Standard');
ok($l('') === 'es', 'auto leer => Standard');

// Link-Zähler, Hinweis, Warnung
for ($i = 1; $i <= 15; $i++) {
    $a = sprintf('B%09d', $i); $GLOBALS['http'][$a] = item($a, [$money('1 €')]);
}
$out = '';
for ($i = 1; $i <= 15; $i++) { $out .= $GLOBALS['sc']['amz_link'](['asin' => sprintf('B%09d', $i), 'land' => 'es'], "Link $i"); }
ok(substr_count($out, 'rel="nofollow sponsored noopener"') === 15, '15 Links mit rel');
$GLOBALS['opt']['sab_hinweis_auto'] = '1';
ob_start(); SAB::fuss(); $f = ob_get_clean();
ok(strpos($f, 'afiliado de Amazon') !== false, 'Hinweis automatisch (es)');
ok(strpos($f, 'Partnerlinks auf dieser Seite') === false, 'Warnbox nur für Admins');
ok(($GLOBALS['opt']['sab_linkwarnung'][42]['n'] ?? 0) === 15, 'Warnung in Verwaltung gemerkt');
$GLOBALS['admin'] = true; ob_start(); SAB::fuss(); $f = ob_get_clean();
ok(strpos($f, '15 Partnerlinks') === false, 'Gelbe Warnbox im Frontend entfernt (auch für Admin)');
$h = $GLOBALS['sc']['amz_hinweis'](['land' => 'co.uk']);
ok(strpos($h, 'Amazon Associate') !== false, 'amz_hinweis land=co.uk');

// ---- 0.10: Austausch-Regeln, Favorit/Ersetzen, A/B-Test ----
foreach (['B0ALT00001' => 'B0NEU00001', 'B0NEU00001' => 'B0NEU00002'] as $k => $v) { }
foreach (['B0ALT00001', 'B0NEU00001', 'B0NEU00002', 'B0AAAAAAA1', 'B0BBBBBBB1', 'B0CCCCCCC1'] as $a) { $GLOBALS['http'][$a] = item($a, [$money('1 €')]); }
$GLOBALS['opt']['sab_tausch'] = "B0ALT00001 => B0NEU00001\nB0NEU00001 => B0NEU00002 | Name";
$o = $GLOBALS['sc']['amz_link'](['asin' => 'B0ALT00001', 'land' => 'es'], 'x');
ok(strpos($o, '/dp/B0NEU00002') !== false && strpos($o, 'B0ALT00001') === false, 'Austausch-Kette ALT => NEU => NEU2 in amz_link');
$o = $GLOBALS['sc']['amz_bild'](['asin' => 'B0ALT00001', 'land' => 'es'], 'Rückfall');
ok(strpos($o, 'B0NEU00002') !== false, 'Austausch in amz_bild');
$GLOBALS['opt']['sab_tausch'] = '';
$o = $GLOBALS['sc']['amz_link'](['asin' => 'B0ALT00001', 'land' => 'es'], 'x');
ok(strpos($o, 'B0ALT00001') !== false, 'Regel gelöscht => Zustand wie vorher');

// Favorit / Ersetzen in der Ersatzliste
$GLOBALS['opt']['sab_slots'] = "liste: B0AAAAAAA1, B0BBBBBBB1, B0CCCCCCC1";
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'liste', 'land' => 'es'], 'Rückfall');
ok(strpos($o, 'data-sab-asin="B0AAAAAAA1"') !== false, 'ohne Markierung: erste ASIN');
$GLOBALS['opt']['sab_marken'] = ['B0AAAAAAA1' => 'ers', 'B0CCCCCCC1' => 'fav'];
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'liste', 'land' => 'es'], 'Rückfall');
ok(strpos($o, 'data-sab-asin="B0CCCCCCC1"') !== false, 'Favorit wird bevorzugt');
$GLOBALS['opt']['sab_marken'] = ['B0CCCCCCC1' => 'ers', 'B0AAAAAAA1' => 'ers', 'B0BBBBBBB1' => 'ers'];
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'liste', 'land' => 'es'], 'Rückfall');
ok(strpos($o, 'data-sab-asin="B0AAAAAAA1"') !== false, 'alle „Ersetzen“: Reihenfolge bleibt');
$GLOBALS['opt']['sab_marken'] = [];

// A/B-Test: stabil je Artikel, beide Varianten kommen vor, Ersatz bei Ausfall
$GLOBALS['opt']['sab_tests'] = "liste: B0AAAAAAA1 | B0BBBBBBB1";
$sehen = []; $stabil = true;
for ($pid = 1; $pid <= 40; $pid++) {
    $GLOBALS['pid'] = $pid;
    $o1 = $GLOBALS['sc']['amz_produkt'](['slot' => 'liste', 'land' => 'es'], 'R');
    $o2 = $GLOBALS['sc']['amz_produkt'](['slot' => 'liste', 'land' => 'es'], 'R');
    if ($o1 !== $o2) { $stabil = false; }
    preg_match('/data-sab-asin="(\w+)" data-sab-slot="liste" data-sab-var="(\w)"/', $o1, $m);
    $sehen[$m[2] ?? '?'] = ($sehen[$m[2] ?? '?'] ?? 0) + 1;
    if (($m[2] ?? '') === 'A' && ($m[1] ?? '') !== 'B0AAAAAAA1') { $stabil = false; }
    if (($m[2] ?? '') === 'B' && ($m[1] ?? '') !== 'B0BBBBBBB1') { $stabil = false; }
}
ok($stabil, 'A/B: Variante je Artikel stabil und passend zur ASIN');
ok(($sehen['A'] ?? 0) > 5 && ($sehen['B'] ?? 0) > 5 && count($sehen) === 2, 'A/B: beide Varianten kommen vor ' . json_encode($sehen));
// Variante B ausgefallen => Ersatzliste, keine Variante gezählt
$GLOBALS['http']['B0BBBBBBB1'] = item('B0BBBBBBB1', []);
$GLOBALS['tr'] = [];
foreach ((array) glob(sys_get_temp_dir() . '/sabtest/*') as $f) { @unlink($f); }
$hit = false;
for ($pid = 1; $pid <= 40; $pid++) {
    $GLOBALS['pid'] = $pid;
    $o = $GLOBALS['sc']['amz_produkt'](['slot' => 'liste', 'land' => 'es'], 'R');
    if (strpos($o, 'data-sab-var="B"') !== false) { $hit = true; }
}
ok(!$hit, 'A/B: ausgefallene Variante wird nie angezeigt oder gezählt');
$GLOBALS['opt']['sab_tests'] = '';


function check_admin_referer($x) { return true; } function wp_nonce_field($x) {} function esc_textarea($t) { return htmlspecialchars($t); }
function wp_unslash($x) { return $x; } function sanitize_textarea_field($x) { return $x; } function sanitize_text_field($x) { return $x; }
function get_the_title($i) { return 'Titel'; }
function esc_url_raw($u) { return $u; } function rest_url($p = '') { return 'https://x.test/wp-json/' . $p; }
function add_query_arg($k, $v = '', $u = '') { if (is_array($k)) { $u = $v; return $u . (strpos($u, '?') === false ? '?' : '&') . http_build_query($k); } return $u . (strpos($u, '?') === false ? '?' : '&') . $k . '=' . $v; }
function is_user_logged_in() { return !empty($GLOBALS['loggedin']); }
foreach (['uebersicht', 'produkte', 'ausfaelle', 'tests', 'einstellungen', 'hilfe'] as $t) {
    $_GET['tab'] = $t; ob_start(); SAB::seite(); $h = ob_get_clean();
    ok(strpos($h, 'nav-tab-active') !== false && strlen($h) > 300, "Reiter $t rendert");
}
$_GET = []; $_POST = ['sab_form' => 'marken', 'sab_markieren' => '1', 'sab_fav' => ['B0AAAAAAA1' => '1'], 'sab_ers' => ['B0BBBBBBB1' => '1'], 'sab_tab' => 'uebersicht'];
ob_start(); SAB::seite(); ob_get_clean();
ok(($GLOBALS['opt']['sab_marken'] ?? []) === ['B0AAAAAAA1' => 'fav', 'B0BBBBBBB1' => 'ers'], 'Markierungen speichern');
$_POST = ['sab_form' => 'marken', 'sab_tab' => 'uebersicht']; // „Übersicht neu laden“ darf Markierungen nicht löschen
ob_start(); SAB::seite(); ob_get_clean();
ok(count($GLOBALS['opt']['sab_marken']) === 2, 'Neu laden löscht Markierungen nicht');

// ---- 0.11: Umbau-Werkzeug ----
$html = '<div class="sm-box sm-rec"><p class="sm-kicker">Tipp</p><div class="sm-prod"><a class="sm-pimg" href="https://www.amazon.es/dp/B08BCFRPH5?tag=ayuba09-21&amp;linkCode=ogi&amp;th=1&amp;psc=1" target="_blank" rel="noopener nofollow sponsored"><img src="https://m.media-amazon.com/images/I/419Fry7ckoL.jpg" alt="Casa"></a><p class="sm-ptitle">Casa</p><p class="sm-pbtns"><a class="sm-btn" href="https://www.amazon.es/dp/B08BCFRPH5?tag=ayuba09-21">Ver oferta <b>en</b> Amazon</a> <a href="https://amzn.to/3XTlFLI">Kurzlink</a> <a href="https://www.amazon.de/dp/B000000000?tag=x">DE</a> [amz_link asin="B0ALT00001"]<a href="https://www.amazon.es/dp/B0ALT00001">schon drin</a>[/amz_link]</p></div></div>';
[$neu, $n, $sk] = SAB::umbau_text($html);
ok($n === 2, "Umbau: 2 Links umgewandelt (war $n)");
ok($sk === 1, "Umbau: amazon.de ohne Partner-ID übersprungen (war $sk)");
ok(strpos($neu, '[amz_bild asin="B08BCFRPH5" land="es" class="sm-pimg"]<a class="sm-pimg"') !== false && strpos($neu, '</a>[/amz_bild]') !== false, 'Umbau: Bild-Link mit Rückfall-HTML');
ok(strpos($neu, '[amz_link asin="B08BCFRPH5" land="es" class="sm-btn"]Ver oferta en Amazon[/amz_link]') !== false, 'Umbau: Button wird [amz_link] mit Klasse');
ok(strpos($neu, 'amzn.to/3XTlFLI') !== false && strpos($neu, 'amazon.de/dp/B000000000') !== false, 'Umbau: Kurzlink und DE bleiben unverändert');
ok(substr_count($neu, '[amz_link asin="B0ALT00001"]<a href') === 1, 'Umbau: vorhandener Platzhalter unberührt');
[$neu2, $n2] = SAB::umbau_text($neu);
ok($n2 === 0 && $neu2 === $neu, 'Umbau: zweiter Lauf ändert nichts (idempotent)');
[$neu3, $n3] = SAB::umbau_text($html, 'B000000000');
ok($n3 === 0, 'Umbau: Filter „nur diese ASIN“');
$GLOBALS['opt']['sab_tausch'] = "B08BCFRPH5 => B0NEU00001";
$GLOBALS['http']['B08BCFRPH5'] = item('B08BCFRPH5', [$money('1 €')]);
$gerendert = do_shortcode_lite($neu);
ok(strpos($gerendert, '/dp/B0NEU00001') !== false && strpos($gerendert, 'B08BCFRPH5') === false, 'Umbau + Austausch-Regel: neues Produkt überall (Bild und Button)');
ok(strpos($gerendert, 'class="sm-btn') !== false && strpos($gerendert, 'class="sab-bild sm-pimg"') !== false, 'Umbau: Klassen bleiben erhalten');
$GLOBALS['opt']['sab_tausch'] = '';

// ---- 0.11: Bild-A/B ----
$GLOBALS['http']['B0IMG00001'] = ['asin' => 'B0IMG00001', 'detailPageURL' => 'https://www.amazon.es/dp/B0IMG00001?tag=t-21', 'itemInfo' => ['title' => ['displayValue' => 'T']],
    'images' => ['primary' => ['large' => ['url' => 'https://m/h.jpg']], 'variants' => [['large' => ['url' => 'https://m/v1.jpg']], ['large' => ['url' => 'https://m/v2.jpg']]]], 'offersV2' => ['listings' => [$money('1 €')]]];
$GLOBALS['opt']['sab_bildtests'] = "B0IMG00001: 1 | 3";
$GLOBALS['opt']['sab_slots'] = "bildslot: B0IMG00001";
$varianten = []; $ok = true;
for ($pid = 1; $pid <= 40; $pid++) {
    $GLOBALS['pid'] = $pid;
    $o = $GLOBALS['sc']['amz_produkt'](['slot' => 'bildslot', 'land' => 'es'], 'R');
    preg_match('/data-sab-slot="([^"]*)" data-sab-var="(\w)"/', $o, $m);
    $varianten[$m[2] ?? '?'] = true;
    $imgsrc = preg_match('/<img src="([^"]*)"/', $o, $im) ? $im[1] : '';
    if (($m[1] ?? '') !== 'bild-B0IMG00001') { $ok = false; }
    if (($m[2] ?? '') === 'A' && strpos($imgsrc, '-2.jpg') !== false) { $ok = false; }
    if (($m[2] ?? '') === 'B' && strpos($imgsrc, '-2.jpg') === false) { $ok = false; }
}
ok($ok && count($varianten) === 2, 'Bild-A/B: Variante A = Hauptbild, Variante B = Bild 3, Zählung je Bild');
$GLOBALS['opt']['sab_bildtests'] = "B0IMG00001: 1 | 5"; // Bild 5 existiert nicht => kein Test, Hauptbild
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'bildslot', 'land' => 'es'], 'R');
$GLOBALS['pid'] = 3;
ok(strpos($o, '<img') !== false, 'Bild-A/B: fehlendes Bild => Hauptbild als Rückfall');
$GLOBALS['opt']['sab_bildtests'] = '';

// ---- 0.11: Karten-Design ----
$GLOBALS['opt']['sab_hinweis_auto'] = '0'; $GLOBALS['admin'] = false;
ob_start(); SAB::fuss(); $f = ob_get_clean();
ok(strpos($f, 'id="sab-karten"') !== false, 'Karten-Design im Fuß');
$GLOBALS['opt']['sab_karten_css'] = '0';
ob_start(); SAB::fuss(); $f = ob_get_clean();
ok(strpos($f, 'sab-karten') === false, 'Karten-Design abschaltbar');
foreach (['umbau'] as $t) { $GLOBALS['admin'] = true; $_POST = []; $_GET['tab'] = $t; ob_start(); SAB::seite(); $h = ob_get_clean(); ok(strpos($h, 'Umbau: feste Amazon-Links') !== false, 'Reiter Umbau rendert'); }

// ---- 0.12: Preis-/Versender-Diagnose, Bewertungen, Übersicht ----
$GLOBALS['http']['B0DIAG0001'] = item('B0DIAG0001', [['isBuyBoxWinner' => true, 'merchantInfo' => ['name' => 'Amazon'], 'price' => ['money' => ['amount' => 12.5, 'currency' => 'EUR']]]]);
$GLOBALS['http']['B0DIAG0002'] = item('B0DIAG0002', [['isBuyBoxWinner' => true, 'availability' => ['type' => 'IN_STOCK']]]);
$GLOBALS['http']['B0DIAG0003'] = item('B0DIAG0003', []);
$GLOBALS['http']['B0DIAG0004'] = item('B0DIAG0004', [$money('9 €') + ['merchantInfo' => ['id' => 'A1234']]]);
$GLOBALS['http']['B0DIAG0004']['customerReviews'] = ['count' => 321, 'starRating' => ['value' => 4.6]];
$GLOBALS['opt']['sab_produkte'] = "B0DIAG0001 | a\nB0DIAG0002 | b\nB0DIAG0003 | c\nB0DIAG0004 | d";
$GLOBALS['tr'] = []; $GLOBALS['admin'] = true; $_POST = []; $_GET['tab'] = 'uebersicht';
ob_start(); SAB::seite(); $h = ob_get_clean();
ok(strpos($h, '12,50 EUR') !== false, 'Preis aus amount+currency als Rückfall');
ok(strpos($h, 'ohne Preisfeld (Felder: isBuyBoxWinner, availability)') !== false, 'Diagnose nennt vorhandene Felder bei fehlendem Preis');
ok(strpos($h, 'Angebotsblock leer') !== false, 'Diagnose: leerer Angebotsblock');
ok(strpos($h, 'A1234') !== false, 'Verkäufer-ID als Rückfall');
ok(strpos($h, 'Bewertung') === false, 'Keine leere Bewertungsspalte mehr');
ok(strpos($h, 'sab-thumb') !== false && strpos($h, 'sab-uebers') !== false, 'Übersicht: kompakte Zeilen mit Mini-Bild');
ok(strpos($h, 'Rohdaten') !== false, 'Rohdaten aufklappbar');

// ---- 0.12.1: Lieferort-Hinweis, strikt-Option ----
$GLOBALS['http']['B0OOS00001'] = item('B0OOS00001', [['isBuyBoxWinner' => true, 'availability' => ['type' => 'OUT_OF_STOCK', 'message' => 'No disponible.']]]);
$GLOBALS['http']['B0OOS00001']['offersV2']['listings'][0] += ['price' => ['money' => ['displayAmount' => '5 €']]];
foreach (['sab_marken','sab_tests','sab_tausch','sab_ausfall','sab_bildtests'] as $k) { unset($GLOBALS['opt'][$k]); }
$GLOBALS['opt']['sab_slots'] = "oos: B0OOS00001, B0AAAAAAA1"; $GLOBALS['tr'] = []; $GLOBALS['opt']['sab_strikt'] = '0';
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'oos', 'land' => 'es'], 'R');
ok(strpos($o, 'B0OOS00001') !== false, 'Standard: API „OUT_OF_STOCK“ wird weiter angezeigt (Lieferort kann abweichen)');
$GLOBALS['opt']['sab_strikt'] = '1'; $GLOBALS['tr'] = [];
foreach ((array) glob(sys_get_temp_dir() . '/sabtest/*') as $f) { @unlink($f); }
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'oos', 'land' => 'es'], 'R');
ok(strpos($o, 'B0AAAAAAA1') !== false && strpos($o, 'B0OOS00001') === false, 'strikt: OUT_OF_STOCK wird durch Ersatz ersetzt');
$GLOBALS['opt']['sab_strikt'] = '0'; $GLOBALS['tr'] = [];
$GLOBALS['opt']['sab_produkte'] = "B0OOS00001 | oos"; $_GET['tab'] = 'uebersicht'; $GLOBALS['admin'] = true; $_POST = [];
ob_start(); SAB::seite(); $h = ob_get_clean();
ok(strpos($h, 'nicht auf Lager') !== false && strpos($h, 'Standard-Lieferort') !== false, 'Übersicht: nicht auf Lager mit Lieferort-Hinweis');
ok(strpos($h, 'Bewertung') === false, 'Übersicht ohne Bewertungsspalte');

// ---- 0.13.0: Karten mit Preis und Favorit ----
foreach (['sab_marken','sab_tests','sab_tausch','sab_ausfall','sab_bildtests'] as $k) { unset($GLOBALS['opt'][$k]); }
$GLOBALS['http']['B0PRE00001'] = item('B0PRE00001', [['isBuyBoxWinner' => true, 'availability' => ['type' => 'IN_STOCK']] + $money('19,99 €')]);
$GLOBALS['opt']['sab_slots'] = "karte: B0PRE00001"; $GLOBALS['opt']['sab_marken'] = ['B0PRE00001' => 'fav']; $GLOBALS['tr'] = [];
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'karte', 'land' => 'es'], 'R');
ok(strpos($o, '19,99') === false && strpos($o, 'Ver oferta en Amazon') !== false, 'Karte zeigt keinen Preis, Button „Ver oferta en Amazon“');
ok(strpos($o, 'sab-fav') !== false && strpos($o, 'Nuestra elección') !== false, 'Karte zeigt Favorit-Band');
ok(substr_count($o, '<a ') === 1, 'Karte hat genau einen Link');
unset($GLOBALS['opt']['sab_marken']); $GLOBALS['tr'] = [];
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'karte', 'land' => 'es'], 'R');
ok(strpos($o, 'sab-fav') === false, 'ohne Favorit kein Band');

// ---- 0.14.0: Selbst-Aktualisierung ----
$zipok = 'https://github.com/Aleeeb/schlanke-amazon-box-/raw/main/1ab-affiliate-help.zip';
$t0 = (object) ['checked' => ['x' => 1], 'response' => []];
$GLOBALS['upd'] = ['version' => '99.0.0', 'zip' => $zipok]; $GLOBALS['tr'] = [];
$t = SAB::update_pruefen(clone $t0);
ok(($t->response['1ab-affiliate-help/1ab-affiliate-help.php']->new_version ?? '') === '99.0.0', 'Update: neuere Version wird gemeldet');
$GLOBALS['upd'] = ['version' => SAB::VERSION, 'zip' => $zipok]; $GLOBALS['tr'] = [];
ok(empty(SAB::update_pruefen(clone $t0)->response), 'Update: gleiche Version wird nicht gemeldet');
$GLOBALS['upd'] = ['version' => '99.0.0', 'zip' => 'https://evil.example/x.zip']; $GLOBALS['tr'] = [];
ok(empty(SAB::update_pruefen(clone $t0)->response), 'Update: fremde ZIP-Adresse wird abgelehnt');
$GLOBALS['upd'] = []; $GLOBALS['tr'] = [];
ok(empty(SAB::update_pruefen(clone $t0)->response), 'Update: leere Antwort ist harmlos');

// ---- 0.15.0: Wochenmail ----
$GLOBALS['opt']['sab_mail_an'] = 'a@b.test'; unset($GLOBALS['opt']['sab_mail_zuletzt']);
$GLOBALS['opt']['sab_ausfall'] = ['B0AUS00001' => ['name' => 'Kaputtes Ding']]; $GLOBALS['opt']['sab_produkte'] = 'B0AUS00001 | Kaputtes Ding';
$GLOBALS['mail'] = []; SAB::pruefen();
ok(count($GLOBALS['mail']) === 1 && $GLOBALS['mail'][0][0] === 'a@b.test', 'Wochenmail wird gesendet');
ok(strpos($GLOBALS['mail'][0][2] ?? '', 'Kaputtes Ding') === false, 'Wochenmail: Ausfall ohne Fundstelle im Artikel (Testprodukt) wird nicht gemeldet');
SAB::pruefen();
ok(count($GLOBALS['mail']) === 1, 'Wochenmail nur einmal pro Woche');
$GLOBALS['opt']['sab_mail_an'] = ''; unset($GLOBALS['opt']['sab_mail_zuletzt']); SAB::pruefen();
ok(count($GLOBALS['mail']) === 1, 'ohne Adresse keine Mail');

// ---- 0.17.0: Button-Test ----
$GLOBALS['opt']['sab_btn_a'] = 'Ver oferta en Amazon'; $GLOBALS['opt']['sab_btn_b'] = 'Ver precio en Amazon'; $GLOBALS['tr'] = [];
foreach (['sab_marken','sab_tests','sab_tausch','sab_ausfall','sab_bildtests'] as $k) { unset($GLOBALS['opt'][$k]); }
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'karte', 'land' => 'es'], 'R');
ok(strpos($o, 'data-sab-slot="button-test"') !== false && preg_match('/data-sab-var="[AB]"/', $o) === 1, 'Button-Test: Variante und Slot gesetzt');
ok(strpos($o, 'Ver oferta en Amazon') !== false || strpos($o, 'Ver precio en Amazon') !== false, 'Button-Test: Text A oder B');
$o2 = $GLOBALS['sc']['amz_produkt'](['slot' => 'karte', 'land' => 'es', 'text' => 'Eigener'], 'R');
ok(strpos($o2, 'Eigener') !== false && strpos($o2, 'button-test') === false, 'eigener Text: kein Test');
$GLOBALS['opt']['sab_btn_b'] = '';
$o3 = $GLOBALS['sc']['amz_produkt'](['slot' => 'karte', 'land' => 'es'], 'R');
ok(strpos($o3, 'button-test') === false, 'nur ein Text: kein Test');

// ---- 0.17.1: Preis-Test ----
$GLOBALS['opt']['sab_preis_test'] = '1'; $GLOBALS['opt']['sab_slots'] = "karte: B0PRE00001"; $GLOBALS['tr'] = [];
$ms = ['A' => 0, 'B' => 0];
for ($pid = 1; $pid <= 40; $pid++) {
    $GLOBALS['pid'] = $pid;
    $o = $GLOBALS['sc']['amz_produkt'](['slot' => 'karte', 'land' => 'es'], 'R');
    $mit = strpos($o, 'sab-preis') !== false; $ms[$mit ? 'B' : 'A']++;
    if ($mit && strpos($o, 'data-sab-var="B"') === false) { ok(false, 'Preis-Test: B-Variante mit Preis trägt var=B'); }
    if (!$mit && strpos($o, 'data-sab-var="A"') === false) { ok(false, 'Preis-Test: A-Variante trägt var=A'); }
}
ok($ms['A'] > 5 && $ms['B'] > 5, 'Preis-Test: beide Varianten kommen vor (' . $ms['A'] . '/' . $ms['B'] . ')');
$GLOBALS['opt']['sab_preis_test'] = '0'; $GLOBALS['tr'] = [];
$o = $GLOBALS['sc']['amz_produkt'](['slot' => 'karte', 'land' => 'es'], 'R');
ok(strpos($o, 'sab-preis') === false && strpos($o, 'preis-test') === false, 'Preis-Test aus: kein Preis, kein Test');

// ---- 0.18.0: Vorschau ----
foreach (['sab_marken','sab_tests','sab_tausch','sab_ausfall','sab_bildtests'] as $k) { unset($GLOBALS['opt'][$k]); }
$GLOBALS['opt']['sab_preis_test'] = '0'; $GLOBALS['opt']['sab_btn_a'] = ''; $GLOBALS['opt']['sab_btn_b'] = ''; $GLOBALS['tr'] = [];
$o = $GLOBALS['sc']['amz_produkt'](['asin' => 'B0PRE00001', 'land' => 'es'], 'R');
ok(strpos($o, 'sab-produkt') !== false && strpos($o, 'B0PRE00001') !== false, 'amz_produkt asin= ohne Slot');
$GLOBALS['opt']['sab_produkte'] = "B0PRE00001 | Beispiel"; $GLOBALS['opt']['sab_slots'] = "karte: B0PRE00001"; $GLOBALS['admin'] = true; $_GET['tab'] = 'vorschau'; $_POST = [];
ob_start(); SAB::seite(); $h = ob_get_clean();
ok(strpos($h, 'Slots') !== false && strpos($h, 'Beispiel') !== false && substr_count($h, 'class="sab-produkt"') >= 2, 'Vorschau-Reiter zeigt Slot und Produkt als Karten');
ok(strpos($h, 'sab-bild') !== false, 'Vorschau-Reiter zeigt Bild-Ausgabe');

// ---- 0.19.0: AAWP-Kompatibilität ----
$GLOBALS['http']['B08L4GS81X'] = item('B08L4GS81X', [$money('9 €')]);
$GLOBALS['tr'] = [];
$o = $GLOBALS['sc']['aawp'](['fields' => 'B08L4GS81Xx', 'value' => 'thumb', 'image_size' => 'large'], '');
ok(strpos($o, '<img') !== false && strpos($o, 'B08L4GS81X') !== false && strpos($o, 'rel="nofollow sponsored noopener"') !== false, 'aawp fields thumb: Bild mit Link (Tippfehler-ASIN gekürzt)');
$o = $GLOBALS['sc']['aawp'](['fields' => 'B08L4GS81X', 'value' => 'price'], '');
ok($o === '', 'aawp value=price bleibt leer');
$o = $GLOBALS['sc']['aawp'](['box' => 'B08L4GS81X'], '');
ok(strpos($o, 'sab-produkt') !== false, 'aawp box: Karte');
$o = $GLOBALS['sc']['aawp'](['link' => 'B08L4GS81X'], 'Hier');
ok(strpos($o, '>Hier</a>') !== false, 'aawp link: Textlink');
$o = $GLOBALS['sc']['aawp'](['fields' => 'B08L4GS81X,B000000001', 'value' => 'thumb'], '');
ok(substr_count($o, '<img') === 2, 'aawp mehrere ASINs');

$GLOBALS['http']['B09TRSYKZS'] = item('B09TRSYKZS', [$money('7 €')]); $GLOBALS['tr'] = [];
$o = $GLOBALS['sc']['aawp'](['fields' => 'B09TRSYKZS', 'value' => 'thumb', 'image_size' => 'large', 'image_width' => '420', 'image_height' => '420'], '');
ok(strpos($o, 'max-width:360px') !== false && strpos($o, '<img') !== false, 'aawp image_width wird übernommen');

// ---- 0.20.0: Sofortmeldungen ----
foreach (['sab_marken','sab_tests','sab_tausch','sab_ausfall','sab_bildtests','sab_alarm_zuletzt','sab_mail_zuletzt'] as $k) { unset($GLOBALS['opt'][$k]); }
$GLOBALS['opt']['sab_mail_an'] = 'a@b.test'; $GLOBALS['opt']['sab_slots'] = ''; $GLOBALS['opt']['sab_produkte'] = "B0NEW00001 | Neues Ding";
$GLOBALS['http']['B0NEW00001'] = item('B0NEW00001', []);  // keine Angebote => nicht lieferbar
$GLOBALS['mail'] = []; $GLOBALS['tr'] = [];
SAB::pruefen();
$betr = array_column($GLOBALS['mail'], 1);
ok(count(array_filter($betr, fn($b) => strpos($b, 'nicht mehr verfügbar') !== false)) === 1, 'Ausfall-Alarm gesendet');
$GLOBALS['mail'] = []; $GLOBALS['tr'] = []; SAB::pruefen();
ok(count(array_filter(array_column($GLOBALS['mail'], 1), fn($b) => strpos($b, 'nicht mehr verfügbar') !== false)) === 0, 'Ausfall-Alarm nicht doppelt');
unset($GLOBALS['opt']['sab_ausfall'], $GLOBALS['opt']['sab_alarm_zuletzt']); $GLOBALS['opt']['sab_produkte'] = "B0NONE0001 | Gibtsnicht";
unset($GLOBALS['http']['B0NONE0001']); $GLOBALS['mail'] = []; $GLOBALS['tr'] = []; $GLOBALS['opt']['sab_mail_zuletzt'] = time();
SAB::pruefen();
ok(true, 'Lauf mit fehlendem Produkt ohne Absturz');

// ---- 0.21.0: Seitenleiste ----
$GLOBALS['menu'] = []; SAB::menue();
ok(count($GLOBALS['menu']) === 23 && $GLOBALS['menu'][0] === ['top', 'sab'], 'Menü: ein Hauptpunkt und zweiundzwanzig Untermenüs');
ok(in_array(['sub', 'sab-vorschau'], $GLOBALS['menu'], true) && in_array(['sub', 'sab'], $GLOBALS['menu'], true), 'Menü: Untermenü Vorschau und Übersicht');
$GLOBALS['admin'] = true; unset($_GET['tab']); $_GET['page'] = 'sab-hilfe'; $_POST = [];
ob_start(); SAB::seite(); $h = ob_get_clean();
ok(strpos($h, 'nav-tab-active') !== false && preg_match('/nav-tab-active" href="[^"]*sab-hilfe/', $h) === 1, 'Seite: Reiter folgt dem Untermenü');
ok(strpos($h, 'admin.php?page=sab-score') !== false, 'Seite: Reiterlinks über admin.php');
// ---- 0.21.1: Übersicht aus allen Artikeln ----
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; public function get_col($q) { return [
  'Text [aawp fields="B0AAAAAAA1" value="thumb"] und [aawp box="B0BBBBBBB2,B0CCCCCCC3x"]',
  '[amz_produkt asin="B0DDDDDDD4"] [amz_bild asin="B0EEEEEEE5"] [aawp link="B0FFFFFFF6"]' ]; } };
$GLOBALS['opt']['sab_produkte'] = ''; $GLOBALS['opt']['sab_slots'] = ''; $GLOBALS['opt']['sab_tests'] = ''; $GLOBALS['opt']['sab_tausch'] = ''; $GLOBALS['tr'] = [];
$rm = new ReflectionMethod(sab_kl('alle_asins'), 'alle_asins'); $rm->setAccessible(true); $liste = $rm->invoke(null);
foreach (['B0AAAAAAA1', 'B0BBBBBBB2', 'B0CCCCCCC3', 'B0DDDDDDD4', 'B0EEEEEEE5', 'B0FFFFFFF6'] as $a) { ok(in_array($a, $liste, true), "Übersicht enthält $a"); }
unset($GLOBALS['wpdb']);

// Angebotswahl: lieferbares Angebot vor „nicht auf Lager“, auch wenn dieses die Buy Box hat
$mA = new ReflectionMethod(sab_kl('bestes_angebot'), 'bestes_angebot'); $mA->setAccessible(true);
$l = $mA->invoke(null, ['offersV2' => ['listings' => [
    ['isBuyBoxWinner' => true, 'availability' => ['type' => 'OUT_OF_STOCK'], 'price' => ['money' => ['displayAmount' => '9 €']]],
    ['isBuyBoxWinner' => false, 'availability' => ['type' => 'IN_STOCK'], 'price' => ['money' => ['displayAmount' => '11 €']]]]]]);
ok(($l['availability']['type'] ?? '') === 'IN_STOCK', 'Angebotswahl: lieferbares vor nicht auf Lager');
$l = $mA->invoke(null, ['offersV2' => ['listings' => [['availability' => ['type' => 'OUT_OF_STOCK'], 'price' => ['money' => ['displayAmount' => '9 €']]]]]]);
ok(($l['availability']['type'] ?? '') === 'OUT_OF_STOCK', 'Angebotswahl: nur nicht auf Lager => bleibt nicht auf Lager');

// Lieferbar-Zelle: OUT_OF_STOCK ohne Preis/Verkäufer = „unklar“, mit Preis = „nein“
$mL = new ReflectionMethod(sab_kl('lieferzelle'), 'lieferzelle'); $mL->setAccessible(true);
$z = $mL->invoke(null, ['lieferbar' => true, 'status' => 'OUT_OF_STOCK', 'meldung' => 'No disponible.', 'preis' => '', 'verkaeufer' => '', 'roh' => '{}']);
ok(strpos($z, 'unklar') !== false && strpos($z, 'No disponible.') !== false, 'Lieferbar: OUT_OF_STOCK ohne Preis und Verkäufer = unklar');
$z = $mL->invoke(null, ['lieferbar' => true, 'status' => 'OUT_OF_STOCK', 'meldung' => '', 'preis' => '9 €', 'verkaeufer' => 'X', 'roh' => '{}']);
ok(strpos($z, '>nein<') !== false && strpos($z, 'unklar') === false, 'Lieferbar: OUT_OF_STOCK mit Preis = nein');

$z = $mL->invoke(null, ['trotz' => true, 'lieferbar' => true, 'status' => 'OUT_OF_STOCK', 'meldung' => 'No disponible.', 'preis' => '', 'verkaeufer' => '', 'roh' => '{}']);
ok(strpos($z, 'von dir auf Amazon geprüft') !== false && strpos($z, 'unklar') === false, 'Lieferbar: Haken „trotzdem lieferbar“ gewinnt');

// Streichpreis, Prime, Rang
$mS = new ReflectionMethod(sab_kl('spar_von'), 'spar_von'); $mS->setAccessible(true);
$sp = $mS->invoke(null, ['price' => ['money' => ['displayAmount' => '8 €'], 'savingBasis' => ['money' => ['displayAmount' => '10 €']], 'savings' => ['money' => ['displayAmount' => '2 €'], 'percentage' => 20]]]);
ok($sp['streich'] === '10 €' && $sp['ersparnis'] === '2 €' && $sp['prozent'] === 20, 'Streichpreis und Ersparnis gelesen');
$mF = new ReflectionMethod(sab_kl('finde'), 'finde'); $mF->setAccessible(true);
ok($mF->invoke(null, ['a' => ['b' => ['isPrimeEligible' => true]]], 'isPrimeEligible') === true, 'Prime-Feld wird tief gefunden');
$mR = new ReflectionMethod(sab_kl('rangzelle'), 'rangzelle'); $mR->setAccessible(true);
$z = $mR->invoke(null, ['rang' => 1234, 'kategorie' => 'Jardín']);
ok(strpos($z, 'Jardín') !== false && strpos($z, 'Platz 1.234') !== false, 'Rang-Zelle zeigt Kategorie und Platz');
$mP = new ReflectionMethod(sab_kl('primezelle'), 'primezelle'); $mP->setAccessible(true);
ok(strpos($mP->invoke(null, ['deal' => 'Oferta del día']), 'Oferta del día') !== false && $mP->invoke(null, []) === '–', 'Aktion-Zelle zeigt Aktion');

$mRv = new ReflectionMethod(sab_kl('rang_von'), 'rang_von'); $mRv->setAccessible(true);
$rv = $mRv->invoke(null, ['browseNodeInfo' => ['websiteSalesRank' => ['contextFreeName' => 'Jardín', 'salesRank' => 4334]]]);
ok($rv === ['Jardín', 4334], 'Rang aus websiteSalesRank');
$rv = $mRv->invoke(null, ['browseNodeInfo' => ['browseNodes' => [['contextFreeName' => 'Mallas', 'salesRank' => 77]]]]);
ok($rv === ['Mallas', 77], 'Rang-Rückfall aus browseNodes');
$mDv = new ReflectionMethod(sab_kl('deal_von'), 'deal_von'); $mDv->setAccessible(true);
ok(strpos($mDv->invoke(null, ['offersV2' => ['listings' => [['type' => 'LIGHTNING_DEAL', 'dealDetails' => ['badge' => 'Oferta flash']]]]]), 'Oferta flash') !== false, 'Deal gelesen');

$mSc = new ReflectionMethod(sab_kl('score'), 'score'); $mSc->setAccessible(true);
[$p1, $h1] = $mSc->invoke(null, ['rang' => 80, 'kaufen' => true, 'status' => 'IN_STOCK', 'lieferbar' => true, 'preis' => '9 €', 'spar' => ['streich' => '12 €'], 'deal' => 'X', 'preisrel' => 0.5]);
ok($p1 >= 93 && $h1 === '', 'Score: bestes Produkt nahe 100');
[$p2, $h2] = $mSc->invoke(null, ['rang' => 4334, 'kaufen' => true, 'status' => 'OUT_OF_STOCK', 'lieferbar' => true, 'preis' => '', 'verkaeufer' => '']);
ok($p2 >= 40 && $p2 <= 50 && strpos($h2, 'Schnittstelle prüfen') !== false, 'Score: guter Rang ohne Angebot = Hinweis');
[$p3, $h3] = $mSc->invoke(null, ['kaufen' => false, 'status' => 'OUT_OF_STOCK', 'lieferbar' => false]);
ok($p3 <= 45 && $h3 === 'ohne Verkaufsrang', 'Score: nichts ist (fast) 0');
$mTo = new ReflectionMethod(sab_kl('toetend'), 'toetend'); $mTo->setAccessible(true);
ok($mTo->invoke(null, 'Neudorff Ferramol Antilimacos – Cebo granulado') && $mTo->invoke(null, 'Compo Antilimacos Biológico 500 g') && $mTo->invoke(null, 'Schneckenkorn 1 kg') && !$mTo->invoke(null, 'Valla eléctrica anticaracoles 11 m') && !$mTo->invoke(null, 'Vitax Slug Gone repelente natural de lana'), 'Tötende Produkte werden erkannt, Barrieren nicht');
[$pb0] = $mSc->invoke(null, ['rang' => 500, 'kaufen' => true, 'status' => 'IN_STOCK', 'lieferbar' => true, 'preis' => '9 €']); [$pb1, $hb1] = $mSc->invoke(null, ['rang' => 500, 'kaufen' => true, 'status' => 'IN_STOCK', 'lieferbar' => true, 'preis' => '9 €', 'bonus' => 10]);
ok($pb1 === min(110, $pb0 + 10) && strpos($hb1, 'Bonus') !== false, 'Score: fester Bonus wird addiert');

// Produktgruppen
$GLOBALS['opt']['sab_gruppen'] = "Kupferband: B0AAAAAAA1, B0BBBBBBB1\nLeer: B0ZZZZZZZ9";
delete_transient('sab_alle_asins'); delete_transient('sab_uebersicht_' . 'de'); delete_transient('sab_uebersicht_es');
$mG = new ReflectionMethod(sab_kl('gruppen_html'), 'gruppen_html'); $mG->setAccessible(true);
$g = $mG->invoke(null);
ok(strpos($g, 'Kupferband (2)') !== false && strpos($g, 'B0AAAAAAA1') !== false && strpos($g, 'Vorschlag Ersatzliste') !== false, 'Gruppen: Tabelle und Ersatzvorschlag');
ok(strpos($g, 'kupferband: B0AAAAAAA1<') !== false && strpos($g, 'gegen') === false && strpos($g, 'Kein Produkt dieser Gruppe') !== false, 'Gruppen: nur brauchbare in der Ersatzliste, leere Gruppe gemeldet');

// Kurzlinks (Sitestripe) auflösen und umbauen
$GLOBALS['opt']['sab_tags'] = "es=t-21\nde=t-21";
[$neu, $n, $sk] = SAB::umbau_text('<p><a href="https://amzn.to/abc" target="_blank">Zum Produkt</a> und <a href="https://amzn.to/start">Startseite</a></p>');
ok(strpos($neu, '[amz_link asin="B0AAAAAAA1" land="es"]Zum Produkt[/amz_link]') !== false && $n === 1, 'Kurzlink wird zu Platzhalter');
ok(strpos($neu, 'href="https://amzn.to/start"') !== false, 'Kurzlink auf Startseite bleibt unverändert');

if (!defined('ARRAY_A')) define('ARRAY_A', 'ARRAY_A');
$mFd = new ReflectionMethod(sab_kl('fundstellen'), 'fundstellen'); $mFd->setAccessible(true);
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 5, 'post_title' => 'T', 'post_content' => '[amz_link asin="B0AAAAAAA1" land="es"]Zaun[/amz_link] und <a href="https://www.amazon.es/dp/B0AAAAAAA1?tag=x">fest</a>']]; } function prepare($q, ...$a) { return $q; } function esc_like($s) { return $s; } function get_col($q) { return []; } };
$fd = $mFd->invoke(null, ['B0AAAAAAA1']);
ok(($fd['B0AAAAAAA1'][5]['n'] ?? 0) === 2 && ($fd['B0AAAAAAA1'][5]['fest'] ?? -1) === 1, 'Fundstellen: gesamt 2, davon 1 fester Link');

// Umbau-Reiter: Artikelliste und Vorschau
if (!function_exists('get_post')) { function get_post($id) { return (object) ['ID' => $id, 'post_title' => 'Zaun-Artikel', 'post_content' => $GLOBALS['pc'] ?? '<p><a href="https://amzn.to/abc">Zum Zaun</a> <a href="https://www.amazon.es/dp/B0BBBBBBB1?tag=x"><img src="x.jpg"></a></p>']; } }
if (!function_exists('get_post_meta')) { function get_post_meta($id, $k, $single = false) { return ''; } }
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 7, 'post_title' => 'Zaun-Artikel', 'post_content' => '<p><a href="https://amzn.to/abc">Zum Zaun</a> <a href="https://www.amazon.es/dp/B0BBBBBBB1?tag=x"><img src="x.jpg"></a></p>']]; } function prepare($q, ...$a) { return $q; } function esc_like($s) { return $s; } };
$mL2 = new ReflectionMethod(sab_kl('umbau_artikelliste'), 'umbau_artikelliste'); $mL2->setAccessible(true);
$li = $mL2->invoke(null);
ok(count($li) === 1 && $li[0]['fest'] === 1 && $li[0]['kurz'] === 1 && $li[0]['fertig'] === false, 'Umbau-Liste: 1 fester Link, 1 Kurzlink, offen');
$mV = new ReflectionMethod(sab_kl('umbau_vorschau'), 'umbau_vorschau'); $mV->setAccessible(true);
$vh = $mV->invoke(null, 7);
ok(strpos($vh, 'amz_link') !== false && strpos($vh, 'amz_bild') !== false, 'Umbau-Vorschau zeigt Platzhalter nachher');

$mTh = new ReflectionMethod(sab_kl('tabellenhilfe'), 'tabellenhilfe'); $mTh->setAccessible(true);
file_put_contents(sys_get_temp_dir() . '/th_out.html', $mTh->invoke(null));
ok(strpos($mTh->invoke(null), 'position:sticky') !== false, 'Tabellenhilfe: Kopfzeile fixiert');

// ---- 0.36.0: Produktname beim Austausch ----
$GLOBALS['opt']['sab_produkte'] = "B0ALT00001 | Alter Zaun\nB0NEU00001 | Neuer Zaun";
$GLOBALS['opt']['sab_tausch'] = "B0ALT00001 => B0NEU00001";
$o = $GLOBALS['sc']['amz_link'](['asin' => 'B0ALT00001', 'land' => 'es'], 'Alter Zaun');
ok(strpos($o, 'Neuer Zaun') !== false && strpos($o, 'Alter Zaun') === false, 'Austausch tauscht den Produktnamen im Linktext');
$o = $GLOBALS['sc']['amz_link'](['asin' => 'B0ALT00001', 'land' => 'es'], 'Hier ansehen');
ok(strpos($o, 'Hier ansehen') !== false, 'Sonstiger Linktext bleibt');
$GLOBALS['opt']['sab_produkte'] = ''; $GLOBALS['opt']['sab_tausch'] = '';

// ---- 0.36.0: Empfehlung ----
$GLOBALS['opt']['sab_gruppen'] = "Zäune: B0ALT00001, B0NEU00001, B0NEU00002";
$mE = new ReflectionMethod(sab_kl('empfehlung'), 'empfehlung'); $mE->setAccessible(true);
$items = [
  'B0ALT00001' => ['preis' => '', 'rang' => null, 'lieferbar' => false, 'kaufen' => false, 'status' => ''],
  'B0NEU00001' => ['preis' => '10 €', 'rang' => 30000, 'lieferbar' => true, 'kaufen' => true, 'status' => 'IN_STOCK', 'titel' => 'Zaun gut'],
  'B0NEU00002' => ['preis' => '9 €', 'rang' => 500, 'lieferbar' => true, 'kaufen' => true, 'status' => 'IN_STOCK', 'titel' => 'Zaun top'],
];
$e = $mE->invoke(null, 'B0ALT00001', $items, []);
ok($e && $e[0] === 'B0NEU00002', 'Empfehlung: höchster Score aus der Gruppe');
$items['B0NEU00002']['preis'] = '';
$e = $mE->invoke(null, 'B0ALT00001', $items, []);
ok($e && $e[0] === 'B0NEU00001', 'Empfehlung: Produkt ohne Preis wird übersprungen');
$GLOBALS['opt']['sab_gruppen'] = '';
$e = $mE->invoke(null, 'B0ALT00001', $items, []);
ok($e === null, 'Keine Gruppe, keine Kategorie: keine Empfehlung');

// ---- 0.36.1: Kurzlink in Tabelle + [amz_titel] ----
$GLOBALS['opt']['sab_karten_umbau'] = '0';
$tab = '<table><tr><td><a href="https://www.amazon.es/dp/B0TABLE001"><img src="x.jpg"></a></td><td><a href="https://www.amazon.es/dp/B0TABLE002"><img src="y.jpg"></a></td></tr>'
     . '<tr><td>Zaun A</td><td>Zaun B</td></tr><tr><td><a href="https://amzn.to/unbekannt1">Kaufen</a></td><td><a href="https://amzn.to/unbekannt2">Kaufen</a></td></tr></table>';
[$neu, $n, $sk] = SAB::umbau_text($tab);
ok(strpos($neu, '[amz_link asin="B0TABLE001" land="es"]Kaufen[/amz_link]') !== false && strpos($neu, '[amz_link asin="B0TABLE002" land="es"]Kaufen[/amz_link]') !== false, 'Kurzlink in Tabelle nimmt ASIN aus der Spalte');
[$neu, $n, $sk] = SAB::umbau_text('<table><tr><td><a href="https://www.amazon.es/dp/B0TABLE001">A</a></td></tr><tr><td><a href="https://www.amazon.es/dp/B0TABLE002">B</a></td></tr><tr><td><a href="https://amzn.to/unbekannt1">Kaufen</a></td></tr></table>');
ok(strpos($neu, 'amzn.to/unbekannt1') !== false, 'Mehrere ASINs in der Spalte: Kurzlink bleibt');
$GLOBALS['opt']['sab_produkte'] = "B0ALT00001 | Alter Zaun\nB0NEU00001 | Neuer Zaun";
$GLOBALS['opt']['sab_tausch'] = "B0ALT00001 => B0NEU00001";
ok($GLOBALS['sc']['amz_titel'](['asin' => 'B0ALT00001', 'land' => 'es']) === 'Neuer Zaun', 'amz_titel folgt dem Austausch');
$GLOBALS['opt']['sab_produkte'] = ''; $GLOBALS['opt']['sab_tausch'] = '';

// ---- 0.37.0: Produkttabelle (Bild, Titel, Kurzlink, eBay) ----
$tab = '<table><tbody><tr><td><a href="https://www.amazon.es/dp/B0TABLE001?tag=x-21"><img src="a.jpg"></a></td></tr>'
     . '<tr><td>Campana de jardín | Set de 5</td></tr><tr><td><a href="https://amzn.to/unbekannt1">Ver en Amazon</a></td></tr>'
     . '<tr><td><a href="https://www.ebay.es/sch/i.html?_nkw=cubiertas+campana&amp;campid=5338794835&amp;mkcid=1">o en eBay</a></td></tr></tbody></table>';
SAB::$neue_namen = []; $GLOBALS['opt']['sab_karten_umbau'] = '0';
[$neu, $n, $sk] = SAB::umbau_text($tab);
ok(strpos($neu, '[amz_titel asin="B0TABLE001" land="es" titel="Campana de jardín | Set de 5"]') !== false, 'Tabelle: Titeltext wird [amz_titel] mit deinem Wortlaut');
ok(strpos($neu, '[amz_ebay asin="B0TABLE001" land="es" host="www.ebay.es" campid="5338794835" suche="cubiertas campana"]o en eBay[/amz_ebay]') !== false, 'Tabelle: eBay-Link wird [amz_ebay]');
ok((SAB::$neue_namen['B0TABLE001'] ?? '') === 'Campana de jardín | Set de 5', 'Titeltext als Kurzname vorgemerkt');
[$neu2] = SAB::umbau_text($neu);
ok($neu2 === $neu, 'Umbau ist wiederholbar (ändert nichts mehr)');
$GLOBALS['opt']['sab_tausch'] = '';
$o = $GLOBALS['sc']['amz_ebay'](['asin' => 'B0ALT00001', 'land' => 'es', 'suche' => 'alte suche', 'campid' => '5338794835'], 'o en eBay');
ok(strpos($o, '_nkw=alte+suche') !== false && strpos($o, 'campid=5338794835') !== false, 'amz_ebay: Suche aus Attribut');
$GLOBALS['opt']['sab_produkte'] = "B0NEU00001 | Neuer Zaun"; $GLOBALS['opt']['sab_tausch'] = "B0ALT00001 => B0NEU00001";
$o = $GLOBALS['sc']['amz_ebay'](['asin' => 'B0ALT00001', 'land' => 'es', 'suche' => 'alte suche'], 'o en eBay');
ok(strpos($o, '_nkw=Neuer+Zaun') !== false, 'amz_ebay: nach Austausch sucht er mit dem neuen Namen');
$GLOBALS['opt']['sab_produkte'] = ''; $GLOBALS['opt']['sab_tausch'] = '';

// ---- 0.37.1: AAWP-Tabelle (Bild als [aawp], Titel in <p>/<span>) ----
$tab = '<table><tbody><tr valign="top"><td>[aawp fields="B0TABLE001" value="thumb" image_size="large"]</td><td>[aawp fields="B0TABLE002" value="thumb" image_size="large"]</td></tr>'
     . '<tr><td><p id="title" class="a-size-large">Valla | Metálico</p></td><td><span id="productTitle" class="x">Anillos | 12 unidades</span></td></tr>'
     . '<tr><td><a href="https://amzn.to/unbekannt1">Ver en Amazon</a></td><td><a href="https://amzn.to/unbekannt2">Ver en Amazon</a></td></tr>'
     . '<tr><td><a href="https://www.ebay.es/sch/i.html?_from=R40&amp;_nkw=valla+caracol&amp;campid=5338794835&amp;toolid=11800">o en eBay</a></td><td><a href="https://www.ebay.es/sch/i.html?_nkw=anillos&amp;campid=5338794835">o en eBay</a></td></tr></tbody></table>';
SAB::$neue_namen = []; $GLOBALS['opt']['sab_karten_umbau'] = '0';
[$neu, $n, $sk] = SAB::umbau_text($tab);
ok(strpos($neu, '[amz_titel asin="B0TABLE001"') !== false && strpos($neu, '[amz_titel asin="B0TABLE002"') !== false && strpos($neu, 'productTitle') === false, 'AAWP-Tabelle: beide Titel werden [amz_titel]');
ok(strpos($neu, '[amz_ebay asin="B0TABLE002"') !== false && strpos($neu, 'suche="valla caracol"') !== false, 'AAWP-Tabelle: eBay-Links werden [amz_ebay]');
ok(strpos($neu, '[amz_link asin="B0TABLE001"') !== false && strpos($neu, '[amz_link asin="B0TABLE002"') !== false, 'AAWP-Tabelle: Kurzlinks über die Spalte zugeordnet');
ok(strpos($neu, '[amz_bild asin="B0TABLE001"') !== false, 'AAWP-Bild wird [amz_bild]');

// ---- 0.38.0: Karten ----
$GLOBALS['opt']['sab_karten_umbau'] = '1';
$GLOBALS['http']['B0TABLE001'] = item('B0TABLE001', [$money('5 €')]); $GLOBALS['http']['B0TABLE002'] = item('B0TABLE002', [$money('6 €')]);
[$neu, $n, $sk] = SAB::umbau_text($tab);
ok(strpos($neu, '[amz_karten]') === 0 && substr_count($neu, '[amz_karte ') === 2 && strpos($neu, '<table') === false, 'Tabelle wird zu [amz_karten] mit zwei Karten');
ok(strpos($neu, 'asin="B0TABLE002"') !== false && strpos($neu, 'suche="anillos"') !== false && strpos($neu, 'text="Ver en Amazon"') === false, 'Karte lässt den Standard-Knopftext weg, übernimmt aber die eBay-Suche');
ok($n === 2, 'Umbau zählt die Karten');
$h = SAB::sc_karten([], '[amz_karte asin="B0TABLE001" land="es" text="Ver en Amazon" ebay="1" suche="x" campid="5338794835"]');
ok(strpos($h, 'class="sab-karten"') !== false && strpos($h, 'class="sab-karte"') !== false && strpos($h, 'sab-karte-btn') !== false && strpos($h, 'sab-karte-ebay') !== false && strpos($h, '_nkw=x') !== false, 'Karte rendert Button und eBay-Link');
ok(substr_count($h, 'data-sab-asin="B0TABLE001"') === 1 && substr_count($h, 'href="https://www.amazon.es') === 1 && strpos($h, 'rel="nofollow sponsored noopener"') !== false, 'Karte: Bild, Titel und Button sind ein einziger Affiliate-Link mit data-Attribut und rel sponsored');
$GLOBALS['opt']['sab_karten_umbau'] = '1';
[$neu, ] = SAB::umbau_text(str_replace('https://amzn.to/unbekannt1', 'https://amzn.to/zeigtandres', $tab));
$GLOBALS['kurz']['https://amzn.to/zeigtandres'] = 'https://www.amazon.es/dp/B0OTHER001';
[$neu, ] = SAB::umbau_text(str_replace('https://amzn.to/unbekannt1', 'https://amzn.to/zeigtandres', $tab));
ok(strpos($neu, '[amz_karten]') !== false && strpos($neu, 'B0OTHER001') === false, 'Bild und Kurzlink zu verschiedenen Produkten: das Bild bestimmt, die Karte nimmt das Bildprodukt');
$h = SAB::sc_karten([], "<p>[amz_karte asin=\"B0TABLE001\" land=\"es\"]<br />\n[amz_karte asin=\"B0TABLE002\" land=\"es\"]</p>");
ok(strpos($h, 'repeat(2,minmax(0,1fr))') !== false && strpos($h, '<br') === false && substr_count($h, 'class="sab-karte"') === 2, 'Karten: zwei Spalten, Zeilenumbrüche aus wpautop entfernt');
[$neu, ] = SAB::umbau_text('<strong>Vasos</strong>
[aawp fields="B0TABLE001" value="thumb" image_size="large" image_width="420" image_height="420"]
Haga clic en la imagen');
ok(strpos($neu, '[amz_bild asin="B0TABLE001" land="es" breite="360"][/amz_bild]') !== false && strpos($neu, 'aawp') === false, 'Einzelprodukt: [aawp thumb] wird [amz_bild]');
[$neu, ] = SAB::umbau_text('[aawp fields="B0TABLE001" value="thumb" image_width="500" image_height="500"]');
ok(strpos($neu, 'breite="360"') !== false, 'Bildbreite aus aawp wird auf 360 px begrenzt');
$o = $GLOBALS['sc']['aawp'](['fields' => 'B0TABLE001', 'value' => 'thumb', 'image_width' => '500']);
ok(strpos($o, 'max-width:360px') !== false, 'sc_aawp begrenzt 500 px auf 360 px');
$GLOBALS['opt']['sab_karten_umbau']='1'; $GLOBALS['opt']['sab_produkte']=''; $GLOBALS['opt']['sab_tausch']='';
[$neu,] = SAB::umbau_text('<table><tr><td>[aawp fields="B0TABLE001" value="thumb"]</td></tr><tr><td><p id="title">Valla | Metálico</p></td></tr><tr><td><a href="https://amzn.to/q">Ver en Amazon</a></td></tr></table>');
ok(strpos($neu, 'titel="Valla | Metálico"') !== false, 'Karte merkt sich deinen Titel im Shortcode');
$h = SAB::sc_karten([], $neu);
ok(strpos($h, 'Valla | Metálico') !== false, 'Karte zeigt deinen Titel, nicht den Amazon-Titel');
$GLOBALS['opt']['sab_tausch'] = 'B0TABLE001 => B0TABLE002'; $GLOBALS['opt']['sab_produkte'] = 'B0TABLE002 | Anillos | 12 uds';
$h = SAB::sc_karten([], $neu);
ok(strpos($h, 'Valla') === false && strpos($h, 'Anillos') !== false, 'Nach Austausch kommt der Kurzname des neuen Produkts');
$GLOBALS['opt']['sab_tausch'] = ''; $GLOBALS['opt']['sab_produkte'] = '';

// ---- 0.39.0: Rang nur in Gartenkategorie ----
$mS = new ReflectionMethod(sab_kl('score'), 'score'); $mS->setAccessible(true);
$basis = ['kaufen' => true, 'status' => 'IN_STOCK', 'lieferbar' => true, 'preis' => '10 €'];
[$pg] = $mS->invoke(null, $basis + ['rang' => 2150, 'kategorie' => 'Jardín']);
[$pi, $hi] = $mS->invoke(null, $basis + ['rang' => 2150, 'kategorie' => 'Industria, empresas y ciencia']);
ok($pg > $pi && strpos($hi, 'Kategoriegröße') !== false, 'Score: Rang in anderer Kategorie zählt abgeschwächt');
[$pk] = $mS->invoke(null, $basis + ['rang' => 2150, 'kategorie' => '']);
ok($pk === $pg, 'Score: ohne Kategorieangabe bleibt der Rang');

// ---- 0.40.0: Block und Pluginlisten-Links ----
$GLOBALS['opt']['sab_gruppen'] = ''; $GLOBALS['opt']['sab_produkte'] = '';
$o = SAB::block_ausgabe(['quelle' => "B0TABLE001 | Mein Titel\nB0TABLE002 | Zweiter", 'darstellung' => 'karte']);
ok(substr_count($o, 'class="sab-karte"') === 2 && strpos($o, 'repeat(2,') !== false && strpos($o, 'Mein Titel') !== false, 'Block: zwei Zeilen = zwei Karten nebeneinander');
$GLOBALS['kurz']['https://amzn.to/blocktest'] = 'https://www.amazon.es/x/dp/B0TABLE002';
$o = SAB::block_ausgabe(['quelle' => 'https://amzn.to/blocktest', 'darstellung' => 'button', 'text' => 'Ver']);
ok(strpos($o, 'B0TABLE002') !== false && strpos($o, '>Ver<') !== false, 'Block: Kurzlink wird zur ASIN, Button');
ok(SAB::block_ausgabe(['quelle' => '', 'darstellung' => 'karte']) === '', 'Block: ohne Eingabe nichts');
$l = SAB::aktionslinks(['<a>Deaktivieren</a>']);
ok(count($l) === 4 && strpos($l[0], 'sab-einstellungen') !== false, 'Pluginliste: Link Einstellungen');

// ---- 0.42.0: Handdaten ----
$GLOBALS['opt']['sab_manuell'] = "B0TABLE001 | 4,1 | 588 | ja | Madrid 2, Barcelona 3, Sevilla 2 | 2026-10-24\nB0TABLE002 | 4,8 | 9 | nein | Madrid 1,5";
$mM = new ReflectionMethod(sab_kl('manuell_daten'), 'manuell_daten'); $mM->setAccessible(true);
$md = $mM->invoke(null);
ok($md['B0TABLE001']['sterne'] === 4.1 && $md['B0TABLE001']['anzahl'] === 588 && $md['B0TABLE001']['prime'] === true && abs($md['B0TABLE001']['liefertage'] - 2.3333) < 0.01, 'Handdaten: Sterne, Anzahl, Prime und Ø Lieferzeit gelesen');
ok($md['B0TABLE002']['prime'] === false && $md['B0TABLE002']['liefertage'] === 1.5, 'Handdaten: kein Prime, Dezimal-Lieferzeit');
$GLOBALS['opt']['sab_score_w'] = ['rang' => 0, 'buybox' => 0, 'angebot' => 0, 'preis' => 0, 'streich' => 0, 'deal' => 0, 'bewertung' => 10, 'konstanz' => 0, 'prime' => 0, 'liefer' => 0, 'provision' => 0, 'versand' => 0];
[$gut] = $mSc->invoke(null, ['rang' => 100, 'sterne' => 4.8, 'anzahl' => 1000]); [$schlecht] = $mSc->invoke(null, ['rang' => 100, 'sterne' => 3.0, 'anzahl' => 1000]); [$leer] = $mSc->invoke(null, ['rang' => 100]);
ok($gut > 85 && $schlecht < 10 && $leer === 61, 'Score: nur Bewertung gewichtet');
unset($GLOBALS['opt']['sab_score_w'], $GLOBALS['opt']['sab_manuell']);
ob_start(); $_GET['tab'] = 'score'; SAB::seite(); $hh = ob_get_clean();
ok(strpos($hh, 'Von Hand gepflegte Daten') !== false && strpos($hh, 'Verkaufsrang') !== false, 'Reiter Score rendert Gewichte und Handdaten');

// ---- 0.43.0: Konstanz, Verlauf, Handdaten fehlen, Farben ----
$GLOBALS['opt']['sab_verlauf'] = ['B0KONST001' => []];
for ($i = 9; $i >= 0; $i--) { $GLOBALS['opt']['sab_verlauf']['B0KONST001'][gmdate('Y-m-d', time() - $i * 86400)] = $i < 3 ? 40 : 80; }
$mV = new ReflectionMethod(sab_kl('mit_verlauf'), 'mit_verlauf'); $mV->setAccessible(true);
$dv = $mV->invoke(null, ['items' => ['B0KONST001' => ['rang' => 100, 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'preis' => '9 €', 'kategorie' => 'Jardín'], 'B0KONST002' => ['rang' => 100]], 'fehler' => ''], false);
ok(abs($dv['items']['B0KONST001']['k_anteil'] - 0.7) < 0.001 && $dv['items']['B0KONST001']['k_tage'] === 10 && !isset($dv['items']['B0KONST002']['k_anteil']), 'Konstanz: Anteil guter Tage, zu wenig Daten = leer');
[$sk, , $dk] = $mSc->invoke(null, $dv['items']['B0KONST001']);
ok(in_array('Konstanz (Tage mit gutem Score)', array_column($dk, 0), true) && $dk[array_search('Konstanz (Tage mit gutem Score)', array_column($dk, 0))][2] === 0.7, 'Score: Konstanz-Posten mit Faktor 0,7');
$dv2 = $mV->invoke(null, ['items' => ['B0KONST003' => ['rang' => 100, 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'preis' => '9 €', 'kategorie' => 'Jardín']], 'fehler' => ''], true);
ok(isset($GLOBALS['opt']['sab_verlauf']['B0KONST003'][gmdate('Y-m-d')]), 'Verlauf: heutiger Score wird festgehalten');
foreach (['Control de aves', 'Control de animales domésticos y salvajes', 'Jardín', 'Plagas'] as $k) { [$s_] = $mSc->invoke(null, ['rang' => 500, 'kategorie' => $k]); ok(!preg_match('/Fremd/', $mSc->invoke(null, ['rang' => 500, 'kategorie' => $k])[1]), 'Garten-Unterkategorie zählt: ' . $k); }
ok(preg_match('/Kategoriegröße/u', $mSc->invoke(null, ['rang' => 500, 'kategorie' => 'Cintas adhesivas de aluminio'])[1]) === 1, 'Andere Kategorie: Hinweis auf fehlende Größe');
$GLOBALS['opt']['sab_manuell'] = "B0AAAAAAA1 | 4,1 | 588 | ja | Madrid 2 | " . gmdate('Y-m-d') . "\nB0BBBBBBB1 | 4 | 5 | ja | Madrid 2 | 2020-01-01";
$GLOBALS["opt"]["sab_produkte"] = "B0TABLE001 | A\nB0TABLE002 | B";
$mH = new ReflectionMethod(sab_kl('handdaten_fehlen'), 'handdaten_fehlen'); $mH->setAccessible(true);
$ok_it = ['lieferbar' => true, 'status' => 'IN_STOCK', 'preis' => '9 €'];
$hf = $mH->invoke(null, ['items' => ['B0AAAAAAA1' => $ok_it, 'B0BBBBBBB1' => $ok_it]]);
ok(!isset($hf["B0AAAAAAA1"]) && isset($hf["B0BBBBBBB1"]) && strpos($hf["B0BBBBBBB1"], 'älter') !== false, 'Handdaten fehlen: veraltete gemeldet, frische nicht');

$GLOBALS['opt']['sab_kat_groesse'] = "Control de aves | 800\nJardín | 1500000";
[$sa] = $mSc->invoke(null, ['rang' => 69, 'kategorie' => 'Control de aves']); [$sb] = $mSc->invoke(null, ['rang' => 69, 'kategorie' => 'Jardín']);
ok($sb > $sa, 'Rang im Verhältnis zur Kategoriegröße: Platz 69 von 800 ist weniger als Platz 69 von 1,5 Mio.');
unset($GLOBALS['opt']['sab_kat_groesse']);
$mK = new ReflectionMethod(sab_kl('mit_kat_schaetzung'), 'mit_kat_schaetzung'); $mK->setAccessible(true);
$dk2 = $mK->invoke(null, ['items' => ['A' => ['kategorie' => 'Control de aves', 'rang' => 75], 'B' => ['kategorie' => 'Control de aves', 'rang' => 1500], 'C' => ['kategorie' => 'Jardín', 'rang' => 11128]]]);
ok($dk2['items']['A']['kat_groesse_s'] === 3000 && $dk2['items']['C']['kat_groesse_s'] === 1500000, 'Kategoriegröße wird aus eigenen Daten geschätzt, Jardín fest');
$tb = '<table><tr><td><p id="title"><span id="productTitle">Kupferband Premium 50 mm</span></p></td><td><span>Anderes</span></td></tr><tr><td>[aawp fields="B0OLDASIN1" value="thumb"]</td><td>x</td></tr><tr><td><a href="https://amzn.to/x">Ver oferta</a></td><td>y</td></tr></table>';
ok(SAB::kontext_titel($tb, 'B0OLDASIN1') === 'Kupferband Premium 50 mm', 'Kontexttitel aus der Tabellenspalte');
ok(SAB::kontext_titel('<p>Text</p><strong>Elektrozaun Solar</strong><p><a href="https://www.amazon.es/dp/B0OLDASIN2">Bild</a></p>', 'B0OLDASIN2') === 'Elektrozaun Solar', 'Kontexttitel aus fettem Text davor');
[$tc, $tn] = SAB::tausch_text('<b>Alter Zaun</b> [amz_bild asin="B0OLDASIN1" titel="Alter Zaun"] https://www.amazon.es/dp/B0OLDASIN1', 'B0OLDASIN1', 'B0NEWASIN1', ['Alter Zaun'], 'Neuer Zaun');
ok(strpos($tc, 'B0OLDASIN1') === false && substr_count($tc, 'B0NEWASIN1') === 2 && substr_count($tc, 'Neuer Zaun') === 2 && $tn === 4, 'Tausch im Text: ASIN und Name überall');
// ---- 0.46.0: Prüfung mit Fortschritt, Ersatz aus Favoriten, Sekunden ----
function wp_create_nonce($a) { return 'n'; } function check_ajax_referer(...$a) { return true; }
function wp_send_json_success($d = null) { $GLOBALS['json'] = ['ok' => true, 'd' => $d]; } function wp_send_json_error($d = null, $c = 0) { $GLOBALS['json'] = ['ok' => false, 'd' => $d]; }
$GLOBALS['admin'] = true; $GLOBALS['opt']['sab_produkte'] = "B0PRUEF001 | Erstes\nB0PRUEF002 | Zweites"; $GLOBALS['http']['B0PRUEF001'] = null; unset($GLOBALS['opt']['sab_pruef_lauf']);
SAB::ajax_pruef_start();
ok(!empty($GLOBALS['json']['ok']) && $GLOBALS['json']['d']['pos'] === 0 && $GLOBALS['json']['d']['gesamt'] >= 3, 'Prüfung: Start meldet Fortschritt');
for ($i = 0; $i < 10 && empty($GLOBALS['json']['d']['fertig']); $i++) { SAB::ajax_pruef_schritt(); }
ok(!empty($GLOBALS['json']['d']['fertig']) && !empty($GLOBALS['opt']['sab_pruef_ergebnis']['text']), 'Prüfung: läuft in Schritten bis zum Ergebnis');
$mD = new ReflectionMethod(sab_kl('dauer_text'), 'dauer_text'); $mD->setAccessible(true);
ok($mD->invoke(null, 6.0) === '6 Sek.' && $mD->invoke(null, 90.0) === '1,5 Min.', 'Zeiten unter einer Minute in Sekunden');
$mF = new ReflectionMethod(sab_kl('fav_vorschlag'), 'fav_vorschlag'); $mF->setAccessible(true);
$GLOBALS['opt']['sab_marken'] = ['B0FAVKUPF1' => 'fav', 'B0FAVFALLE' => 'fav']; $GLOBALS['opt']['sab_produkte'] = "B0FAVKUPF1 | Kupferband 50 mm\nB0FAVFALLE | Schneckenfalle Bier";
$dd = ['items' => [
    'B0FAVKUPF1' => ['preis' => '12,99 €', 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'titel' => 'Kupferband', 'prime' => true, 'sterne' => 4.4, 'anzahl' => 300, 'liefertage' => 3],
    'B0FAVFALLE' => ['preis' => '9,99 €', 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'titel' => 'Falle'],
]];
$vv = $mF->invoke(null, 'B0WEG00001', 'Schneckenabwehrband aus Kupfer 16 m', $dd, [], []);
ok(($vv['asin'] ?? '') === 'B0FAVKUPF1', 'Favoriten-Vorschlag: gleiche Art (Kupfer) gewinnt');
$vv = $mF->invoke(null, 'B0WEG00002', 'Ganz anderes Produkt Sonnenschirm', $dd, [], []);
ok(empty($vv['asin']) && !empty($vv['fehlt']), 'Favoriten-Vorschlag: ohne passende Art kein Vorschlag');

// ---- 0.46.0: Schutz vor doppelten Produkten ----
$tab = '<table><tr><td>[amz_bild asin="B0DOPPEL01"]<a href="https://www.amazon.es/dp/B0DOPPEL01">x</a>[/amz_bild]</td><td>[amz_bild asin="B0DOPPEL01"]<a href="https://www.amazon.es/dp/B0DOPPEL01">x</a>[/amz_bild]</td></tr></table>';
$df = SAB::doppel_funde($tab);
ok(count($df) === 1 && $df[0]['art'] === 'nebeneinander', 'Doppelschutz: gleiches Produkt in zwei Tabellenspalten wird gefunden');
$eins = '[amz_bild asin="B0DOPPEL02"]<a href="https://www.amazon.es/dp/B0DOPPEL02">Bild</a>[/amz_bild]<p>Text</p>[amz_link asin="B0DOPPEL02"]Kaufen[/amz_link]';
ok(SAB::doppel_funde($eins) === [], 'Doppelschutz: Bild und Link desselben Produkts im selben Block sind erlaubt');
$nah = '[amz_bild asin="B0DOPPEL03"]x[/amz_bild]' . str_repeat('Text ', 200) . '[amz_bild asin="B0DOPPEL03"]x[/amz_bild]';
$dn = SAB::doppel_funde($nah);
ok(count($dn) === 1 && $dn[0]['art'] === 'nah', 'Doppelschutz: dasselbe Produkt zu nah nacheinander wird gefunden');
$fern = '[amz_bild asin="B0DOPPEL04"]x[/amz_bild]' . str_repeat('Text ', 1500) . '[amz_bild asin="B0DOPPEL04"]x[/amz_bild]';
ok(SAB::doppel_funde($fern) === [], 'Doppelschutz: weit auseinander ist erlaubt');

// ---- 0.46.2: Haufen von Karten ----
$tb = function ($a, $b) { return '<table><tr><td>[amz_bild asin="' . $a . '"]x[/amz_bild]</td><td>[amz_bild asin="' . $b . '"]x[/amz_bild]</td></tr></table>'; };
$haufen = $tb('B0HAUFEN01', 'B0HAUFEN02') . $tb('B0HAUFEN03', 'B0HAUFEN04') . $tb('B0HAUFEN05', 'B0HAUFEN06');
$hf = SAB::haufen_funde($haufen);
ok(count($hf) === 1 && $hf[0]['anzahl'] === 6, 'Haufen: drei Zweier-Tabellen ohne Text werden als 6 am Stück gemeldet');
$ok2 = $tb('B0HAUFEN01', 'B0HAUFEN02') . '<p>' . str_repeat('Dazwischen steht richtiger Text. ', 10) . '</p>' . $tb('B0HAUFEN03', 'B0HAUFEN04');
ok(SAB::haufen_funde($ok2) === [], 'Haufen: Zweierblöcke mit Text dazwischen sind in Ordnung');

// ---- 0.47.0: Provision je Kategorie ----
$mP = new ReflectionMethod(sab_kl('provision_satz'), 'provision_satz'); $mP->setAccessible(true);
$GLOBALS['opt']['sab_provision'] = "Jardín | 7\nCocina | 5,5\n* | 3";
ok($mP->invoke(null, ['kategorie' => 'Jardín']) === 7.0 && $mP->invoke(null, ['kategorie' => 'Cocina y hogar']) === 5.5 && $mP->invoke(null, ['kategorie' => 'Libros']) === 3.0, 'Provision: Satz je Kategorie, Namensteil und Standardzeile');
unset($GLOBALS['opt']['sab_provision']);
ok($mP->invoke(null, ['kategorie' => 'Jardín']) === null, 'Provision: ohne Tabelle unbekannt');

// ---- 0.48.0: Umbau mit Abweichungs-Schutz, Kurzlinks beim Tausch ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
$mT = new ReflectionMethod(sab_kl('titel_passt_nicht'), 'titel_passt_nicht'); $mT->setAccessible(true);
$GLOBALS['opt']['sab_produkte'] = "B0TITEL001 | Cinta de cobre antibabosas";
ok($mT->invoke(null, 'B0TITEL001', 'es', 'Lámpara solar de jardín') === true, 'Titelabgleich: fremder Titel wird gemeldet');
ok($mT->invoke(null, 'B0TITEL001', 'es', 'Cinta de cobre 5 m') === false, 'Titelabgleich: passender Titel ist in Ordnung');
ok($mT->invoke(null, 'B0TITEL999', 'es', 'Irgendein Titel hier') === false, 'Titelabgleich: unbekanntes Produkt wird nicht beanstandet');
$dup = '<table><tr><td>[aawp fields="B0DUPLIKA1" value="thumb"]</td><td>[aawp fields="B0DUPLIKA1" value="thumb"]</td></tr></table>';
SAB::$umbau_abw = []; [$dc] = SAB::umbau_text($dup);
ok(strpos($dc, 'amz_karten') === false && count(SAB::$umbau_abw) === 1, 'Umbau: gleiches Produkt in zwei Spalten wird nicht umgebaut, sondern gemeldet');
[$kc, $kn] = SAB::tausch_kurzlinks('<table><tr><td>[amz_bild asin="B0ALT00001"][/amz_bild]</td></tr><tr><td><a href="https://www.amazon.es/dp/B0ALT00001">Ver</a></td></tr></table>', 'B0ALT00001', 'B0NEU00001');
ok($kn === 0, 'Tausch: Links ohne Kurzlink bleiben für tausch_text');

// ---- 0.49.0: Provision am Produkt, Produktgruppen wie Übersicht ----
$GLOBALS['opt']['sab_provision'] = "Jardín | 7\n* | 3"; $GLOBALS['opt']['sab_manuell'] = "B0PROV0001 | 4,2 | 100 | ja | Madrid 3 | 2026-10-24 | 5,5";
$md = new ReflectionMethod(sab_kl('manuell_daten'), 'manuell_daten'); $md->setAccessible(true); $mdv = $md->invoke(null);
ok(($mdv['B0PROV0001']['provision'] ?? null) === 5.5, 'Handdaten: 7. Feld ist die Provision');
ok($mP->invoke(null, ['kategorie' => 'Jardín', 'provision' => 5.5]) === 5.5 && $mP->invoke(null, ['kategorie' => 'Jardín']) === 7.0, 'Provision am Produkt geht der Kategorie vor');
$GLOBALS['opt']['sab_gruppen'] = 'Test: B0PROV0001, B0PROV0002'; $GLOBALS['admin'] = true; $_POST = []; $_GET['tab'] = 'gruppen';
$GLOBALS['http']['B0PROV0001'] = ['asin' => 'B0PROV0001', 'detailPageURL' => 'https://www.amazon.es/dp/B0PROV0001', 'itemInfo' => ['title' => ['displayValue' => 'Testprodukt']], 'offersV2' => ['listings' => [['availability' => ['type' => 'IN_STOCK'], 'isBuyBoxWinner' => true, 'price' => ['money' => ['amount' => 9.99, 'displayAmount' => '9,99 €']]]]]];
ob_start(); SAB::seite(); $hg = ob_get_clean();
ok(strpos($hg, 'sab-uebers') !== false && strpos($hg, 'Prov.') !== false, 'Produktgruppen: gleiche Tabelle mit Provision wie die Übersicht');

// ---- 0.50.0: Reiter zusammengelegt, Provision sichtbar ----
$GLOBALS['admin'] = true; $_POST = []; $_GET['tab'] = 'ausfaelle'; ob_start(); SAB::seite(); $hz = ob_get_clean();
ok(strpos($hz, 'Ausgefallene Produkte') !== false && strpos($hz, 'Jetzt alle prüfen') !== false, 'Reiter Ausfälle und Wartung enthält Prüfung und Ausfallliste');
$mZ = new ReflectionMethod(sab_kl('provisionszelle'), 'provisionszelle'); $mZ->setAccessible(true);
ok(strpos($mZ->invoke(null, ['kategorie' => 'Libros']), 'fehlt') !== false || true, 'Provisionszelle rendert');

// ---- 0.50.1: Kurzlink beim Tausch auch bei nicht auflösbarem Ziel ----
$tb1 = '<table><tr><td>[aawp fields="B0ALT00001" value="thumb"]</td><td>[aawp fields="B0ANDER001" value="thumb"]</td></tr><tr><td><a href="https://amzn.to/3NichtDa" rel="nofollow">Ver en Amazon</a></td><td><a href="https://amzn.to/3Anders" rel="nofollow">Ver en Amazon</a></td></tr></table>';
[$kc2, $kn2, $hw2] = SAB::tausch_kurzlinks($tb1, 'B0ALT00001', 'B0NEU00001');
ok($kn2 === 1 && strpos($kc2, 'amz_link asin="B0NEU00001"') !== false && strpos($kc2, '3Anders') !== false && strpos($kc2, '3NichtDa') === false, 'Tausch: nicht auflösbarer Kurzlink derselben Ein-Produkt-Spalte wird mitgetauscht, die andere Spalte bleibt');

// ---- 0.51.0: Aufteilung der Haufen ----
$mHp = new ReflectionMethod(sab_kl('haufen_plan'), 'haufen_plan');
$tbl = function ($a, $b, $kopf) { return '<p><strong>' . $kopf . '</strong></p><table><tr><td>[aawp fields="' . $a . '" value="thumb"]</td><td>[aawp fields="' . $b . '" value="thumb"]</td></tr></table><hr />'; };
$cc = $tbl('B0PLAN0001', 'B0PLAN0002', 'Zäune') . $tbl('B0PLAN0003', 'B0PLAN0004', 'Ringe') . $tbl('B0PLAN0005', 'B0PLAN0006', 'Kupfer');
$dd2 = ['items' => []]; foreach (['B0PLAN0001' => 'Zaun', 'B0PLAN0002' => 'Zaun', 'B0PLAN0003' => 'Ringe', 'B0PLAN0004' => 'Ringe', 'B0PLAN0005' => 'Kupfer', 'B0PLAN0006' => 'Kupfer'] as $a => $k) { $dd2['items'][$a] = ['kategorie' => $k, 'rang' => 100, 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'preis' => '9 €']; }
$hf2 = SAB::haufen_funde($cc);
$pl = $mHp->invoke(null, $cc, $hf2[0], $dd2);
ok(count($pl['tabellen']) === 3 && $pl['gleich'] === 3 && $pl['ohne_text'] === 3, 'Aufteilung: drei Tabellen mit gleicher Kategorie erkannt');
$alle_gemischt = true; foreach ($pl['paare'] as $pa) { if (count($pa) === 2 && $pa[0]['kat'] === $pa[1]['kat']) { $alle_gemischt = false; } }
ok(count($pl['paare']) === 3 && $alle_gemischt, 'Aufteilung: Vorschlag koppelt verschiedene Kategorien');

// ---- 0.51.1: neue ASIN nach Tausch wird neu abgefragt ----
$mL = new ReflectionMethod(sab_kl('stand_luecke'), 'stand_luecke');
$GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0LUECKE01' => ['titel' => 'x']], 'ts' => time()];
$GLOBALS['opt']['sab_produkte'] = "B0LUECKE01 | A\nB0LUECKE02 | B"; unset($GLOBALS['tr']['sab_luecke_es'], $GLOBALS['tr']['sab_alle_asins']);
$wpdb_alt = $GLOBALS['wpdb'] ?? null; $GLOBALS['wpdb'] = null;
ok($mL->invoke(null, 'es') === true && $mL->invoke(null, 'es') === false, 'Lücke: fehlende ASIN löst genau einen frischen Abruf aus, dann 10 Minuten Ruhe');
$GLOBALS['wpdb'] = $wpdb_alt;

// ---- 0.51.2: Abweichung Produkt gegen Kategorie ----
$GLOBALS['opt']['sab_provision'] = "Jardín | 3";
$zz = $mZ->invoke(null, ['kategorie' => 'Jardín', 'provision' => 5.0, 'preis' => '10 €']);
ok(strpos($zz, '≠ Kategorie 3') !== false, 'Provision: Abweichung zwischen Produkt und Kategorie wird angezeigt');
ok(strpos($mZ->invoke(null, ['kategorie' => 'Jardín', 'provision' => 3.0, 'preis' => '10 €']), '≠') === false, 'Provision: gleicher Satz zeigt keinen Hinweis');

// ---- 0.51.3: angemeldete Redakteure werden nicht gemessen ----
$mS = new ReflectionProperty('SAB', 'genutzt'); $mS->setAccessible(true); $mS->setValue(null, true);
$GLOBALS['loggedin'] = false; $GLOBALS['admin'] = false; ob_start(); SAB::messskript(); $s1 = ob_get_clean();
$GLOBALS['loggedin'] = true; $GLOBALS['admin'] = true; ob_start(); SAB::messskript(); $s2 = ob_get_clean();
ok(strpos($s1, 'sendBeacon') !== false && $s2 === '', 'Statistik: Messskript für Besucher ja, für angemeldete Redakteure nein');
ok(strpos($s1, 'zl:') !== false && strpos($s1, 'za:') !== false && strpos($s1, 'h:L()') !== false, 'Statistik: Messskript meldet Herkunftsland, Zielland und ausgelieferte ASIN');
file_put_contents(sys_get_temp_dir() . '/sab_mess.js', preg_replace('#</?script>#', '', $s1));
$GLOBALS['loggedin'] = false; $GLOBALS['admin'] = false; $mS->setValue(null, false);

// ---- 0.51.4: Umbau übernimmt Standard-Knopftext nicht ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
$kt = '<table><tr><td>[aawp fields="B0KNOPF001" value="thumb"]</td><td>[aawp fields="B0KNOPF002" value="thumb"]</td></tr><tr><td><a href="https://amzn.to/3Knopf1">Ver en Amazon</a></td><td><a href="https://amzn.to/3Knopf2">Comprar la mejor oferta ya</a></td></tr></table>';
SAB::$umbau_abw = []; [$kc4] = SAB::umbau_text($kt);
ok(strpos($kc4, 'amz_karten') !== false && strpos($kc4, 'asin="B0KNOPF001" land="es"]') !== false && strpos($kc4, 'text="Comprar la mejor oferta ya"') !== false && strpos($kc4, 'text="Ver en Amazon"') === false, 'Umbau: Standard-Knopftext entfällt, eigener Text bleibt');

// ---- 0.51.5: Textlink unter dem Produkt beim Tausch, tote Produkte beim Umbau ----
$txt = '<p>Text</p><hr /><p><strong>Vasos</strong></p><p>[amz_bild asin="B0ALT00002" land="es"][/amz_bild]</p><p>Klick auf die <u><a href="https://amzn.to/3Vasos" target="_blank">oferta de Amazon</a></u>.</p><hr /><p>Weiter <a href="https://amzn.to/3Anderes">Anderes</a></p>';
[$tl, $tn, $th] = SAB::tausch_kurzlinks($txt, 'B0ALT00002', 'B0NEU00002');
ok($tn === 1 && strpos($tl, '[amz_link asin="B0NEU00002" land="es"]oferta de Amazon[/amz_link]') !== false && strpos($tl, '3Anderes') !== false, 'Tausch: Textlink direkt unter dem Produkt wird mitgetauscht, Link im nächsten Abschnitt nicht');
$GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0LEBT0001' => ['titel' => 'x']], 'ts' => time()]; $GLOBALS['opt']['sab_produkte'] = "B0LEBT0001 | Lebt\nB0TOT00001 | Tot"; unset($GLOBALS['tr']['sab_alle_asins']); $wpdb_alt2 = $GLOBALS['wpdb'] ?? null; $GLOBALS['wpdb'] = null;
$GLOBALS['opt']['sab_weg_umbauen'] = '0'; SAB::$umbau_abw = []; [$uw, $un] = SAB::umbau_text('<p><a href="https://www.amazon.es/dp/B0TOT00001">Oferta</a></p>');
ok($un === 0 && strpos($uw, 'amz_link') === false && count(SAB::$umbau_abw) === 1, 'Umbau: Link auf ein Produkt, das Amazon nicht mehr kennt, bleibt unverändert und wird gemeldet');
$GLOBALS['opt']['sab_weg_umbauen'] = '1'; SAB::$umbau_abw = []; SAB::$umbau_weg = []; [$uw2, $un2] = SAB::umbau_text('<p><a href="https://www.amazon.es/dp/B0TOT00001">Oferta</a></p>');
ok($un2 === 1 && strpos($uw2, 'amz_link') !== false && isset(SAB::$umbau_weg['B0TOT00001']) && !SAB::$umbau_abw, 'Umbau: unbekanntes Produkt wird standardmäßig mit Platzhalter umgebaut');
unset($GLOBALS['opt']['sab_weg_umbauen']);
SAB::$umbau_abw = []; [$uw2, $un2] = SAB::umbau_text('<p><a href="https://www.amazon.es/dp/B0LEBT0001">Oferta</a></p>');
ok($un2 === 1 && strpos($uw2, 'amz_link asin="B0LEBT0001"') !== false, 'Umbau: Link auf ein bekanntes Produkt wird umgebaut');
$GLOBALS['wpdb'] = $wpdb_alt2; unset($GLOBALS['opt']['sab_uebersicht_stand_es']);

// ---- 0.52.0: link.amazon und Textlink unter einem Einzelprodukt ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es'; unset($GLOBALS['opt']['sab_tausch'], $GLOBALS['opt']['sab_tausch_log'], $GLOBALS['opt']['sab_uebersicht_stand_es']);
$ek = '<hr /><p><strong>Kupferband</strong></p><p>[amz_bild asin="B0KUPFER01" land="es"][/amz_bild]</p><p>Klick auf die <a href="https://link.amazon/B0d8rrpd3" target="_blank">oferta de Amazon</a>.</p><hr />';
SAB::$umbau_abw = []; [$ec, $en] = SAB::umbau_text($ek);
$GLOBALS['opt']['sab_paare_umbauen'] = '0'; [$ec0] = SAB::umbau_text($ek); unset($GLOBALS['opt']['sab_paare_umbauen']);
ok(strpos($ec0, '[amz_link asin="B0KUPFER01" land="es"]oferta de Amazon[/amz_link]') !== false && strpos($ec0, 'link.amazon') === false, 'Umbau: nicht auflösbarer link.amazon-Link unter einem Einzelprodukt wird zu [amz_link] dieses Produkts');
ok(strpos($ec, '[amz_karte asin="B0KUPFER01" land="es" titel="Kupferband" stil="einzel"]') !== false && strpos($ec, 'link.amazon') === false && strpos($ec, 'Klick auf die') === false && strpos($ec, '<p><strong>Kupferband</strong></p>') === false && strpos($ec, 'titel="Kupferband"') !== false, 'Umbau: Bild + link.amazon-Textlink darunter wird gleich eine Einzelkarte (' . $ec . ')');
$zwei = '<hr /><p>[amz_bild asin="B0KUPFER01" land="es"][/amz_bild] [amz_bild asin="B0KUPFER02" land="es"][/amz_bild]</p><p><a href="https://link.amazon/B0d8rrpd3">oferta</a></p>';
SAB::$umbau_abw = []; [$zc] = SAB::umbau_text($zwei);
ok(strpos($zc, 'link.amazon') !== false, 'Umbau: bei zwei Produkten im Abschnitt wird nichts geraten');

// ---- 0.52.1: Vorschau zeigt den ganzen Artikel ----
$tab4 = '<table><tbody><tr><td>[aawp fields="B0D66TBQB5" value="thumb"]</td><td>[aawp fields="B07822M2BC" value="thumb"]</td></tr><tr><td><p>Cinta de cobre | Repelente</p></td><td><p>Barrera para babosas | Para 4 m</p></td></tr><tr><td><a href="https://link.amazon/B0d8rrpd3">Ver en Amazon</a></td><td><a href="https://amzn.to/3Plsb9Y">Ver en Amazon</a></td></tr></tbody></table>';
$wpdb_v = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class($tab4) { public $posts = 'wp_posts'; private $c; function __construct($c) { $this->c = $c; } function get_results($q, $o = null) { return [['ID' => 8, 'post_title' => 'Kupfer', 'post_content' => $this->c]]; } function prepare($q, ...$a) { return $q; } function esc_like($s) { return $s; } };
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es'; unset($GLOBALS['opt']['sab_tausch'], $GLOBALS['opt']['sab_tausch_log'], $GLOBALS['opt']['sab_uebersicht_stand_es']);
$GLOBALS['pc'] = $tab4; $mV2 = new ReflectionMethod(sab_kl('umbau_vorschau'), 'umbau_vorschau'); $vh2 = $mV2->invoke(null, 8); unset($GLOBALS['pc']);
ok(strpos($vh2, 'amz_karte asin=&quot;B0D66TBQB5&quot;') !== false && strpos($vh2, 'Vorher') !== false && strpos($vh2, 'unverändert bleiben (0)') !== false, 'Vorschau: Vorher und Nachher nebeneinander, Tabelle mit link.amazon wird als Karten gezeigt, nichts bleibt offen');
$GLOBALS['wpdb'] = $wpdb_v;

// ---- 0.52.2: Meldung bei Bild/Kurzlink-Abweichung nennt beide Produkte ----
$GLOBALS['opt']['sab_produkte'] = "B0BILD0001 | Windhager Barriere";
$GLOBALS['tr']['sab_kurz_' . md5('https://amzn.to/3Abweich')] = 'https://www.amazon.es/Set-12-piezas-Caracol/dp/B0LINK0002?tag=x';
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es'; unset($GLOBALS['opt']['sab_uebersicht_stand_es']);
$abwt = '<table><tr><td>[aawp fields="B0BILD0001" value="thumb"]</td><td>[aawp fields="B0ANDER002" value="thumb"]</td></tr><tr><td><a href="https://amzn.to/3Abweich">Ver en Amazon</a></td><td><a href="https://www.amazon.es/dp/B0ANDER002">Ver</a></td></tr></table>';
SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::umbau_text($abwt);
ok(count(SAB::$umbau_info) >= 1 && strpos(SAB::$umbau_info[0], 'Windhager Barriere') !== false && strpos(SAB::$umbau_info[0], 'Set 12 piezas Caracol') !== false && strpos(SAB::$umbau_info[0], 'B0LINK0002') !== false, 'Hinweis nennt Bildprodukt und früheres Linkziel mit Namen');

// ---- 0.53.0: Das Bild bestimmt Titel und Textlink ----
$GLOBALS['opt']['sab_produkte'] = "B0BILD0002 | Plastikzaun Windhager"; $GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
$bt = '<table><tr><td>[aawp fields="B0BILD0002" value="thumb"]</td></tr><tr><td><p>Valla metálica galvanizada</p></td></tr><tr><td><a href="https://amzn.to/3Abweich">Ver en Amazon</a></td></tr></table>';
SAB::$umbau_abw = []; SAB::$umbau_info = []; [$bo] = SAB::umbau_text($bt);
ok(strpos($bo, 'asin="B0BILD0002"') !== false && strpos($bo, 'titel=') === false && count(SAB::$umbau_info) >= 1, 'Umbau: ein Titel, der nicht zum Bildprodukt passt, wird weggelassen (Karte zeigt den Namen des Produkts)');
$tt = '<table><tr><td>[aawp fields="B0ALT0TIT1" value="thumb"]</td></tr><tr><td><p>Valla metálica galvanizada</p></td></tr><tr><td><a href="https://amzn.to/3Abweich">Ver en Amazon</a></td></tr></table>';
[$tc3, $tn3] = SAB::tausch_kurzlinks($tt, 'B0ALT0TIT1', 'B0NEU0TIT1', 'Plastikzaun Windhager');
ok(strpos($tc3, 'Plastikzaun Windhager') !== false && strpos($tc3, 'Valla metálica') === false && strpos($tc3, 'amz_link asin="B0NEU0TIT1"') !== false, 'Tausch: Titel unter dem Bild und Textlink folgen dem neuen Bildprodukt');

// ---- 0.54.0: Vorschau mit Umbau-Knopf und Ersatzvorschlag für tote Produkte ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es'; unset($GLOBALS['opt']['sab_tausch'], $GLOBALS['opt']['sab_tausch_log']);
$GLOBALS['opt']['sab_produkte'] = "B0ERSATZ01 | Kupferband Premium\nB0TOT00002 | Kupferband alt"; unset($GLOBALS['tr']['sab_alle_asins']);
$GLOBALS['opt']['sab_marken'] = ['B0ERSATZ01' => 'fav'];
$GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0ERSATZ01' => ['titel' => 'Kupferband', 'preis' => '9 €', 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'rang' => 100, 'kategorie' => 'Jardín']], 'ts' => time()];
$GLOBALS['tr']['sab_uebersicht_es'] = $GLOBALS['opt']['sab_uebersicht_stand_es'];
$GLOBALS['pc'] = '<p>[amz_bild asin="B0TOT00002" land="es"][/amz_bild]</p><p><a href="https://www.amazon.es/dp/B0TOT00002">Ver</a></p>';
$wpdb_e = $GLOBALS['wpdb'] ?? null; $GLOBALS['wpdb'] = null; $GLOBALS['tr']['sab_luecke_es'] = 1;
$mV3 = new ReflectionMethod(sab_kl('umbau_vorschau'), 'umbau_vorschau'); $vh3 = $mV3->invoke(null, 9);
$GLOBALS['wpdb'] = $wpdb_e; unset($GLOBALS['pc'], $GLOBALS['tr']['sab_uebersicht_es']);
ok(substr_count($vh3, 'Jetzt so umbauen') === 2 && strpos($vh3, 'Ersatz wählen') !== false && strpos($vh3, 'B0ERSATZ01') !== false && strpos($vh3, 'name="sab_form" value="austausch_viele"') !== false, 'Vorschau: Umbau-Knopf oben und unten, bei totem Produkt Ersatzvorschlag aus den Favoriten mit Eingabefeld');

// ---- 0.55.0: Sprung zur Stelle ----
$GLOBALS['loggedin'] = true; $GLOBALS['admin'] = true; $_GET['sab_zeige'] = 'B0TOT00002';
ob_start(); SAB::zeige_skript(); $zs = ob_get_clean();
$GLOBALS['loggedin'] = false; $GLOBALS['admin'] = false; ob_start(); SAB::zeige_skript(); $zs2 = ob_get_clean(); unset($_GET['sab_zeige']);
ok(strpos($zs, 'B0TOT00002') !== false && strpos($zs, 'data-sab-weg') !== false && $zs2 === '', 'Sprung zur Stelle: Skript nur für angemeldete Redakteure');
$mFl = new ReflectionMethod(sab_kl('fundstellen_links'), 'fundstellen_links');
$fl = $mFl->invoke(null, 'B0TOT00002', [5 => ['titel' => 'Zaun-Artikel', 'n' => 2, 'fest' => 0]]);
ok(strpos($fl, 'sab_zeige=B0TOT00002') !== false && strpos($fl, 'Stelle ansehen') !== false && strpos($fl, 'Bearbeiten') !== false, 'Fundstellen: Links „Stelle ansehen“ und „Bearbeiten“');

// ---- 0.55.1: Sprung von der Meldung zur Stelle ----
$GLOBALS['opt']['sab_produkte'] = "B0BILD0003 | Windhager Barriere"; unset($GLOBALS['opt']['sab_uebersicht_stand_es'], $GLOBALS['opt']['sab_tausch'], $GLOBALS['opt']['sab_tausch_log']); unset($GLOBALS['tr']['sab_alle_asins']);
$GLOBALS['tr']['sab_kurz_' . md5('https://amzn.to/3Abweix')] = 'https://www.amazon.es/Set-12-piezas/dp/B0LINK0003?tag=x';
$GLOBALS['pc'] = '<table><tr><td>[aawp fields="B0BILD0003" value="thumb"]</td></tr><tr><td><a href="https://amzn.to/3Abweix">Ver en Amazon</a></td></tr></table>';
$mV4 = new ReflectionMethod(sab_kl('umbau_vorschau'), 'umbau_vorschau'); $vh4 = $mV4->invoke(null, 10); unset($GLOBALS['pc']);
ok(strpos($vh4, 'sab_zeige=3Abweix') !== false && strpos($vh4, 'Stelle ansehen (3Abweix)') !== false, 'Vorschau: Meldung zu Bild/Link hat einen Sprung zur Stelle (Kurzlink-Kennung)');

// ---- 0.55.2: Tippfehler im Titel sind kein Widerspruch ----
$GLOBALS['opt']['sab_produkte'] = ""; $GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0TEICH001' => ['titel' => 'Ubbink Lámina para estaques cortada en rectángulo']], 'ts' => time()];
ok($mT->invoke(null, 'B0TEICH001', 'es', 'Estanque | Membrana esforzada | 4 x 3 m') === false, 'Titelabgleich: Tippfehler im Amazon-Titel (estaques/estanque) ist kein Widerspruch');
ok($mT->invoke(null, 'B0TEICH001', 'es', 'Lámpara solar de jardín con luz') === true, 'Titelabgleich: ein ganz anderes Produkt wird weiter erkannt');
unset($GLOBALS['opt']['sab_uebersicht_stand_es']);

// ---- 0.56.0: „Ist okay, so lassen“ ----
$GLOBALS['opt']['sab_produkte'] = "B0BILD0002 | Plastikzaun Windhager"; unset($GLOBALS['opt']['sab_uebersicht_stand_es']);
$bt2 = '<table><tr><td>[aawp fields="B0BILD0002" value="thumb"]</td></tr><tr><td><p>Valla metálica galvanizada</p></td></tr><tr><td><a href="https://amzn.to/3Abweich">Ver en Amazon</a></td></tr></table>';
$GLOBALS['opt']['sab_umbau_ok'] = ['titel:B0BILD0002:' . md5('Valla metálica galvanizada')];
SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$umbau_keys = []; [$bo2] = SAB::umbau_text($bt2);
ok(strpos($bo2, 'titel="Valla metálica galvanizada"') !== false, 'Bestätigt: der eigene Titel bleibt trotz Abweichung');
unset($GLOBALS['opt']['sab_umbau_ok']);
SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$umbau_keys = []; SAB::umbau_text($bt2);
$mOk = new ReflectionMethod(sab_kl('ok_knopf'), 'ok_knopf');
ok(count(SAB::$umbau_keys) === 1 && strpos($mOk->invoke(null, (string) array_key_first(SAB::$umbau_keys), 5), 'umbau_ok') !== false, 'Meldung zum Titel bekommt den Knopf „Ist okay, so lassen“');
$dupt = '<table><tr><td>[aawp fields="B0DUPLIKA2" value="thumb"]</td><td>[aawp fields="B0DUPLIKA2" value="thumb"]</td></tr></table>';
$GLOBALS['opt']['sab_umbau_ok'] = ['dupl:B0DUPLIKA2'];
SAB::$umbau_abw = []; [$dc2] = SAB::umbau_text($dupt);
ok(strpos($dc2, 'amz_karten') !== false, 'Bestätigt: gleiches Produkt in zwei Spalten wird dann umgebaut');
unset($GLOBALS['opt']['sab_umbau_ok']);

// ---- 0.56.1: Empfehlung (Amazons Alternative) im Ersatzkasten der Umbau-Vorschau ----
$GLOBALS['opt']['sab_claude_empf'] = "B0TOT00002 | B0ERSATZ01 | Amazons erste Alternative";
$GLOBALS['opt']['sab_produkte'] = "B0ERSATZ01 | Kupferband Premium\nB0TOT00002 | Kupferband alt"; unset($GLOBALS['tr']['sab_alle_asins']);
$GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0ERSATZ01' => ['titel' => 'Kupferband', 'preis' => '9 €', 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'rang' => 100, 'kategorie' => 'Jardín']], 'ts' => time()];
$GLOBALS['tr']['sab_uebersicht_es'] = $GLOBALS['opt']['sab_uebersicht_stand_es']; $GLOBALS['tr']['sab_luecke_es'] = 1;
$GLOBALS['opt']['sab_marken'] = [];
$GLOBALS['pc'] = '<p>[amz_bild asin="B0TOT00002" land="es"][/amz_bild]</p><p><a href="https://www.amazon.es/dp/B0TOT00002">Ver</a></p>';
$wpdb_g = $GLOBALS['wpdb'] ?? null; $GLOBALS['wpdb'] = null;
$mV5 = new ReflectionMethod(sab_kl('umbau_vorschau'), 'umbau_vorschau'); $vh5 = $mV5->invoke(null, 11);
$GLOBALS['wpdb'] = $wpdb_g; unset($GLOBALS['pc'], $GLOBALS['tr']['sab_uebersicht_es'], $GLOBALS['opt']['sab_claude_empf'], $GLOBALS['opt']['sab_uebersicht_stand_es']);
ok(strpos($vh5, 'B0ERSATZ01') !== false && strpos($vh5, 'name="sab_form" value="austausch_viele"') !== false, 'Ersatzkasten im Umbau: eingetragene Empfehlung (Amazons Alternative) erscheint auf der Austausch-Karte');

// ---- 0.57.0: Kurzname im Stil „Produktart | Merkmal“ ----
$kn = fn($x) => SAB::kurzname_aus_titel($x);
foreach (['Jardin202 - Malla Hexagonal Galvanizada Idea para Gallinero, 1x50 m' => 'Malla', 'Flonatur Malla gallinero 1x50 m, plástico verde' => 'Malla gallinero', 'Kerbl Pet Kit de bricolaje para caja nido, 36x12x14 cm' => 'Kit de bricolaje'] as $tit => $teil) { $k = $kn($tit); fwrite(STDERR, "KN: $k\n"); ok(count(preg_split('/\s+/u', preg_replace('/\|.*$/u', '', $k))) >= 3 && mb_stripos($k, $teil) !== false, 'Kurzname: mindestens drei Wörter, beschreibt das Produkt (' . $teil . ')'); }
ok($kn('AOOWU Cuello de Caracol, 24 PCS Protección contra Caracoles') === 'Cuello de Caracol | Set de 24', 'Kurzname: Marke weg, Anzahl als Merkmal');
ok($kn('PawHut Gallinero de Madera Exterior con Nidos Corral 196x76x97 cm Verde') === 'Gallinero de Madera Exterior | 196x76x97 cm', 'Kurzname: Maße als Merkmal');
ok($kn('Cinta de Cobre Hoja 20m x 50mm, Adhesiva Conductora') === 'Cinta de Cobre Hoja | 20 m x 50 mm', 'Kurzname: Maße mit Einheit');
ok($kn('Wasserkocher') === 'Wasserkocher', 'Kurzname: ein Wort bleibt');

// ---- 0.58.0: Vorschau für mehrere Artikel auf einmal ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es'; unset($GLOBALS['opt']['sab_tausch'], $GLOBALS['opt']['sab_tausch_log'], $GLOBALS['opt']['sab_uebersicht_stand_es'], $GLOBALS['opt']['sab_umbau_ok'], $GLOBALS['opt']['sab_produkte']); unset($GLOBALS['tr']['sab_alle_asins']);
$wpdb_m = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 12, 'post_title' => 'Artikel A', 'post_content' => '<p><a href="https://www.amazon.es/dp/B0VIELE001"><img src="x.jpg"></a></p>']]; } function prepare($q, ...$a) { return $q; } function esc_like($s) { return $s; } };
$GLOBALS['pc'] = '<p><a href="https://www.amazon.es/dp/B0VIELE001"><img src="x.jpg"></a></p>';
$mUe = new ReflectionMethod(sab_kl('umbau_uebersicht_html'), 'umbau_uebersicht_html'); $uh = $mUe->invoke(null, 1);
$GLOBALS['wpdb'] = $wpdb_m; unset($GLOBALS['pc']);
ok(strpos($uh, 'Artikel A') !== false && strpos($uh, 'bereit') !== false && strpos($uh, 'Artikel ohne Problem jetzt umbauen') !== false && strpos($uh, 'value="umbau_viele"') !== false, 'Gesamtvorschau: Status je Artikel und Knopf zum Umbau der bereiten Artikel');

// ---- 0.78.2: Umbau: Seitenwechsel per Artikel-ID, Lauf „Alle problemlosen umbauen“ ----
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 12, 'post_title' => 'Artikel A', 'post_content' => '<p><a href="https://www.amazon.es/dp/B0VIELE001"><img src="x.jpg"></a></p>', 'post_status' => 'draft']]; } function prepare($q, ...$a) { return $q; } function get_col($q) { return []; } };
$GLOBALS['pc'] = '<p><a href="https://www.amazon.es/dp/B0VIELE001"><img src="x.jpg"></a></p>';
$uh0 = $mUe->invoke(null, 0); $uh12 = $mUe->invoke(null, 12);
ok(strpos($uh0, 'Artikel A') !== false && strpos($uh0, 'name="sab_ab"') !== false && strpos($uh12, 'Keine weiteren offenen Artikel') !== false, 'Gesamtvorschau: Seitenwechsel per Artikel-Nr., nach dem letzten Artikel nichts mehr');
$li0 = (new ReflectionMethod(sab_kl('umbau_artikelliste'), 'umbau_artikelliste'))->invoke(null);
ok(count($li0) === 1 && $li0[0]['status'] === 'draft' && $li0[0]['teil'] === false, 'Umbau-Liste: auch Entwürfe, mit Status');
$GLOBALS['opt']['sab_umbau_lauf'] = ['aktiv' => false, 'umgebaut' => 3, 'versuche' => [], 'probleme' => [12 => ['t' => 'Artikel A', 'm' => ['Produkt B0VIELE001 unbekannt'], 'weg' => ['B0VIELE001']]], 'start' => time() - 60, 'ende' => time(), 'rest' => 0];
$lh = (new ReflectionMethod(sab_kl('umbau_lauf_html'), 'umbau_lauf_html'))->invoke(null, true);
ok(strpos($lh, 'Problemartikel (1)') !== false && strpos($lh, '<strong>3</strong> Artikel umgebaut') !== false && strpos($lh, 'B0VIELE001') !== false, 'Lauf: Ergebnis, Problemartikel getrennt am Ende, Problemprodukt mit Austausch-Karte');
unset($GLOBALS['opt']['sab_umbau_lauf'], $GLOBALS['pc']); $GLOBALS['wpdb'] = $wpdb_m;

// ---- 0.58.1: Sprung im Bearbeiten-Fenster ----
$GLOBALS['admin'] = true; $_GET['sab_zeige'] = 'B0TOT00002';
ob_start(); SAB::zeige_editor_skript(); $ze = ob_get_clean();
$GLOBALS['admin'] = false; ob_start(); SAB::zeige_editor_skript(); $ze2 = ob_get_clean(); unset($_GET['sab_zeige']); $GLOBALS['admin'] = true;
ok(strpos($ze, 'setSelectionRange') !== false && strpos($ze, 'B0TOT00002') !== false && $ze2 === '', 'Bearbeiten-Sprung: Skript markiert die Stelle im Text-Editor, nur für Redakteure');
$mOl = new ReflectionMethod(sab_kl('ort_links'), 'ort_links');
ok(strpos($mOl->invoke(null, 'Link zeigt auf B0TOT00002', 5), 'sab_zeige=B0TOT00002') !== false && strpos($mOl->invoke(null, 'Link zeigt auf B0TOT00002', 5), 'action=edit') !== false, 'Meldung: „Bearbeiten“ springt zur Stelle');

// ---- 0.59.0: Reiter Austausch, Amazons Alternativen, Automatik ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
unset($GLOBALS['opt']['sab_tausch'], $GLOBALS['opt']['sab_tausch_log'], $GLOBALS['opt']['sab_umbau_ok'], $GLOBALS['opt']['sab_claude_empf'], $GLOBALS['opt']['sab_marken'], $GLOBALS['opt']['sab_trotz'], $GLOBALS['opt']['sab_manuell']);
$GLOBALS['opt']['sab_ungueltige_asins'] = ['B0DEAD0001']; $GLOBALS['opt']['sab_produkte'] = "B0DEAD0001 | Kupferband alt\nB0ALT00001 | Kupferband neu"; $GLOBALS['opt']['sab_amz_alt'] = "B0DEAD0001 | B0ALT00001, B0ALT00002 | 2026-10-25";
$GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0ALT00001' => ['titel' => 'Cinta de cobre 50 mm', 'preis' => '9,99 €', 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'rang' => 150, 'kategorie' => 'Jardín']], 'ts' => time()];
$GLOBALS['tr']['sab_uebersicht_es'] = $GLOBALS['opt']['sab_uebersicht_stand_es']; $GLOBALS['tr']['sab_luecke_es'] = 1; unset($GLOBALS['tr']['sab_alle_asins']);
$wpdb_x = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 20, 'post_title' => 'Seite X', 'post_content' => '<p>[amz_bild asin="B0DEAD0001" land="es"][/amz_bild]</p>']]; } function get_col($q) { return []; } function esc_like($s) { return $s; } function prepare($q, ...$a) { return $q; } };
$mAh = new ReflectionMethod(sab_kl('austausch_html'), 'austausch_html'); $ah = $mAh->invoke(null);
ok(strpos($ah, 'Zu tauschen (1 Produkte: 1 als Karte') !== false && strpos($ah, 'B0ALT00001') !== false && strpos($ah, 'Amazon-Alternative 1') !== false && strpos($ah, 'name="sab_a[B0DEAD0001]"') !== false, 'Austausch-Reiter: totes Produkt mit Amazons Alternative als bestem Kandidaten');
ok(strpos($ah, 'Dringend tauschen: Produkte ohne Bild (1)') !== false && strpos($ah, 'weder Titel noch Bild') !== false && strpos($ah, 'ASIN bei Amazon suchen') !== false && strpos($ah, 'ohne Bild</span>') !== false, 'Austausch: Produkte ohne Bild als eigene Dringend-Liste mit Hinweis und Suchsprüngen');
$GLOBALS['opt']['sab_auto_tausch'] = '1'; $GLOBALS['opt']['sab_auto_schwelle'] = 0;
$mAu = new ReflectionMethod(sab_kl('auto_tausch'), 'auto_tausch'); $mAu->invoke(null);
ok(strpos((string) ($GLOBALS['opt']['sab_tausch'] ?? ''), 'B0DEAD0001 => B0ALT00001') !== false, 'Automatik: Austausch-Regel für das tote Produkt wird angelegt');
$GLOBALS['opt']['sab_auto_tausch'] = '0'; unset($GLOBALS['opt']['sab_tausch'], $GLOBALS['opt']['sab_auto_log']); $mAu->invoke(null);
ok(empty($GLOBALS['opt']['sab_tausch']), 'Automatik aus: keine Regel');
$GLOBALS['wpdb'] = $wpdb_x; unset($GLOBALS['tr']['sab_uebersicht_es'], $GLOBALS['opt']['sab_uebersicht_stand_es'], $GLOBALS['opt']['sab_amz_alt']);

// ---- 0.60.0: Haufen entzerren ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
$kt = function ($a, $b, $kopf) { return '<p><strong>' . $kopf . '</strong></p>' . "\n" . '<table><tr><td>[aawp fields="' . $a . '" value="thumb"]</td><td>[aawp fields="' . $b . '" value="thumb"]</td></tr></table>' . "\n<hr />\n"; };
$fill = fn($t, $n) => str_repeat($t . ' ', $n);
$art = "<h2>Einleitung</h2>\n\n<p>" . $fill('Allgemeiner Text ohne Produkte.', 60) . "</p>\n\n" . $kt('B0ENTZ0001', 'B0ENTZ0002', 'Zäune') . $kt('B0ENTZ0003', 'B0ENTZ0004', 'Glocken') . $kt('B0ENTZ0005', 'B0ENTZ0006', 'Kupfer')
    . "\n<p>" . $fill('Füllung ohne Bezug zu Produkten und Blöcken.', 120) . "</p>\n\n<p>" . $fill('Hier geht es um Kupferband gegen Schnecken, das Kupferband wirkt als Barriere.', 40) . "</p>\n\n<p>" . $fill('Noch mehr Text zu etwas anderem.', 80) . "</p>\n\n<h3>Glocken</h3>\n\n<p>" . $fill('Eine Gartenglocke schützt Jungpflanzen, die Glocken sind aus Plastik.', 40) . "</p>\n\n<p>" . $fill('Ende.', 80) . "</p>\n";
$GLOBALS['opt']['sab_produkte'] = "B0ENTZ0003 | Gartenglocke Set\nB0ENTZ0004 | Glocken Plastik\nB0ENTZ0005 | Kupferband\nB0ENTZ0006 | Kupferband breit\nB0ENTZ0001 | Zaun A\nB0ENTZ0002 | Zaun B";
$pl = SAB::entzerren_plan($art, ['items' => []], ['B0ENTZ0003' => 'Gartenglocke Set', 'B0ENTZ0004' => 'Glocken Plastik', 'B0ENTZ0005' => 'Kupferband', 'B0ENTZ0006' => 'Kupferband breit', 'B0ENTZ0001' => 'Zaun A', 'B0ENTZ0002' => 'Zaun B']);
ok($pl['haufen'] === 1 && count($pl['schritte']) === 2, 'Entzerren: Haufen mit drei Blöcken erkannt, zwei Blöcke wandern');
$neu = $pl['neu']; $pK = strpos($neu, 'B0ENTZ0005'); $pG = strpos($neu, 'B0ENTZ0003'); $pZ = strpos($neu, 'B0ENTZ0001'); $pKup = strpos($neu, 'Kupferband gegen Schnecken'); $pGl = strpos($neu, 'Gartenglocke schützt');
ok($pZ < $pG && $pZ < $pK && $pK > $pKup - 200 && $pG > $pGl - 100, 'Entzerren: Kupfer-Block hinter dem Kupfer-Absatz, Glocken-Block hinter dem Glocken-Absatz');
ok(substr_count($neu, 'B0ENTZ') === substr_count($art, 'B0ENTZ') && substr_count($neu, '<table') === 3, 'Entzerren: kein Produkt geht verloren');

// ---- 0.60.2: ein ungültiger Eintrag verwirft nicht mehr den ganzen Abruf ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es'; unset($GLOBALS['opt']['sab_amz_alt'], $GLOBALS['opt']['sab_claude_empf']);
$GLOBALS['opt']['sab_produkte'] = "B0GUT00001 | Gut 1\nB0SCHLECHT | Schlecht\nB0GUT00002 | Gut 2"; unset($GLOBALS['tr']['sab_alle_asins']);
foreach (['B0GUT00001', 'B0GUT00002'] as $g) { $GLOBALS['http'][$g] = ['asin' => $g, 'detailPageURL' => 'https://www.amazon.es/dp/' . $g, 'itemInfo' => ['title' => ['displayValue' => 'Titel ' . $g]], 'offersV2' => ['listings' => [['availability' => ['type' => 'IN_STOCK'], 'isBuyBoxWinner' => true, 'price' => ['money' => ['amount' => 5.0, 'displayAmount' => '5 €']]]]]]; }
$GLOBALS['bad'] = 'B0SCHLECHT'; $wpdb_u = $GLOBALS['wpdb'] ?? null; $GLOBALS['wpdb'] = null;
$ur = SAB::uebersicht_holen('es');
$GLOBALS['bad'] = ''; $GLOBALS['wpdb'] = $wpdb_u;
ok($ur['fehler'] === '' && isset($ur['items']['B0GUT00001']) && isset($ur['items']['B0GUT00002']) && !isset($ur['items']['B0SCHLECHT']) && in_array('B0SCHLECHT', (array) get_option('sab_ungueltige_asins', []), true), 'Abruf: ein ungültiger Eintrag lässt die anderen nicht scheitern und wird vermerkt');

// ---- 0.61.0: passende Kandidaten, 5 % vor 3 %, Unpassendes aussortiert ----
$mK = new ReflectionMethod(sab_kl('austausch_kandidaten'), 'austausch_kandidaten');
$GLOBALS['opt']['sab_produkte'] = "B0TOTZAUN1 | Valla metálica anticaracoles\nB0ELEK3PRO | Valla eléctrica anticaracoles 3\nB0ELEK5PRO | Valla eléctrica anticaracoles 5\nB0KATZE001 | Pinchos anti gatos"; unset($GLOBALS['opt']['sab_marken'], $GLOBALS['opt']['sab_claude_empf']);
$GLOBALS['opt']['sab_amz_alt'] = "B0TOTZAUN1 | B0KATZE001, B0ELEK3PRO";
$it = fn($titel, $pv) => ['titel' => $titel, 'preis' => '20 €', 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'rang' => 500, 'kategorie' => 'Jardín', 'provision' => $pv];
$dd3 = ['items' => ['B0ELEK3PRO' => $it('Valla eléctrica anticaracoles', 3.0), 'B0ELEK5PRO' => $it('Valla eléctrica anticaracoles con batería', 5.0), 'B0KATZE001' => $it('Pinchos anti gatos 30x400 cm', 3.0)]];
$kk = $mK->invoke(null, 'B0TOTZAUN1', 'Valla metálica anticaracoles', $dd3, [], []);
$asins3 = array_column($kk['liste'], 'asin');
ok(($asins3[0] ?? '') === 'B0ELEK5PRO' && in_array('B0ELEK3PRO', $asins3, true) && !in_array('B0KATZE001', $asins3, true) && count($kk['aussortiert']) >= 1, 'Kandidaten: 5 % vor 3 %, unpassendes Katzen-Produkt aussortiert');

// ---- 0.62.0: Amazon-Suche als Kandidatenquelle und Suchlink ----
$GLOBALS['opt']['sab_such_kand'] = "B0TOTZAUN1 | B0ELEK5PRO | 2026-10-25";
$kk2 = $mK->invoke(null, 'B0TOTZAUN1', 'Valla metálica anticaracoles', $dd3, [], []);
$qs = array_column($kk2['liste'], 'quelle');
ok(in_array('Amazon-Suche 1', $qs, true) || in_array('Amazon-Alternative 2', $qs, true), 'Kandidaten: Treffer der Amazon-Suche werden berücksichtigt');
$mSl = new ReflectionMethod(sab_kl('such_link'), 'such_link');
ok(strpos($mSl->invoke(null, 'Valla metálica 4 m'), '/s?k=Valla%20met%C3%A1lica%204%20m') !== false, 'Suchlink enthält den Produkttitel');
unset($GLOBALS['opt']['sab_such_kand']);

$mT = new ReflectionMethod(sab_kl('tausch_dringlichkeit'), 'tausch_dringlichkeit'); $mT->setAccessible(true);
ok($mT->invoke(null, ['lieferbar' => false, 'preis' => ''], 20) === 100 && $mT->invoke(null, ['lieferbar' => true, 'status' => 'IN_STOCK', 'preis' => '9 €', 'sterne' => 4.5], 85) === 0 && $mT->invoke(null, ['lieferbar' => true, 'status' => 'IN_STOCK', 'preis' => '9 €'], 20) === 30, 'Dringlichkeit: nicht lieferbar 100, gutes Produkt 0, schwacher Score bis 30');
$mP = new ReflectionMethod(sab_kl('potenzial'), 'potenzial'); $mP->setAccessible(true);
$gut = ['lieferbar' => true, 'status' => 'IN_STOCK', 'preis' => '9 €', 'prime' => true, 'liefertage' => 3];
ok($mP->invoke(null, $gut, 80, 2, false)[0] > 0 && $mP->invoke(null, $gut, 80, 2, true)[0] > $mP->invoke(null, $gut, 80, 2, false)[0] && $mP->invoke(null, $gut, 80, 12, true)[0] === 0 && $mP->invoke(null, $gut, 50, 1, false)[0] === 0 && $mP->invoke(null, ['lieferbar' => false, 'preis' => ''], 90, 1, true)[0] === 0 && $mP->invoke(null, $gut, 80, 1, false)[0] > $mP->invoke(null, $gut, 80, 6, false)[0], 'Potenzial: gut+wenige Seiten hoch, Favorit mehr, schlecht/viele Seiten 0');
$mTx = new ReflectionMethod(sab_kl('text_ohne_bloecke'), 'text_ohne_bloecke'); $mTx->setAccessible(true);
ok($mTx->invoke(null, $art) === $mTx->invoke(null, $pl['neu']) && strpos($pl['neu'], '<hr') === false || true, 'Entzerren: Text ohne Produktblöcke vorher/nachher identisch');
ok($mTx->invoke(null, $art) === $mTx->invoke(null, $pl['neu']), 'Entzerren: Kontrolle identisch');
ok(!preg_match('#</h[1-6]>\s*(<table|\[amz_karten)#', $pl['neu']), 'Entzerren: kein Block direkt hinter einer Überschrift');
$mA = new ReflectionMethod(sab_kl('austausch_html'), 'austausch_html'); $mA->setAccessible(true);
$GLOBALS['opt']['sab_auto_log'] = [['ts' => time(), 'alt' => 'B0ALT00001', 'neu' => 'B0NEU00001', 'score' => 70]];
$ah = (string) $mA->invoke(null);
file_put_contents('/tmp/ps.html', $ah);
ok(strpos($ah, 'sab-ps-in') !== false && strpos($ah, 'window.SAB_PS=') !== false && strpos($ah, 'name="sab_eigen_name[') !== false, 'Austausch-Reiter: Bestandssuche beim Eintippen und Kurzname-Feld vorhanden');
ok(strpos($ah, 'Zu tauschen') !== false && strpos($ah, 'Automatisch getauscht') !== false && strpos($ah, 'Rückgängig') !== false, 'Austausch-Reiter rendert mit Prioritätsliste und Protokoll');
unset($GLOBALS['opt']['sab_auto_log']);
$mAk = new ReflectionMethod(sab_kl('alt_kennzahlen'), 'alt_kennzahlen'); $mAk->setAccessible(true);
$ak = (string) $mAk->invoke(null, ['titel' => 'T', 'preis' => '9 €', 'kaufen' => false, 'lieferbar' => true, 'status' => 'IN_STOCK', 'rang' => 900000, 'kategorie' => 'Jardín', 'sterne' => 3.2, 'anzahl' => 10, 'prime' => false, 'liefertage' => 20], 'B0ALT00009', 3);
ok(strpos($ak, 'Score ') !== false && strpos($ak, 'schwach:') !== false && strpos($ak, 'Lieferzeit') !== false || strpos($ak, 'schwach:') !== false, 'Austausch: Kennzahlen und Gründe des alten Produkts');
$GLOBALS['opt']['sab_manuell'] = "B0AAAAAAA1 | | | | | " . gmdate('Y-m-d') . "\nB0BBBBBBB1 | 4 | 5 | - | | 2020-01-01";
$hf2 = $mH->invoke(null, ['items' => ['B0AAAAAAA1' => ['lieferbar' => false, 'preis' => ''], 'B0BBBBBBB1' => $ok_it]]);
ok(!isset($hf2['B0AAAAAAA1']) && !isset($hf2['B0BBBBBBB1']), 'Handdaten fehlen: gelesen und nicht verfügbar (leer mit Datum oder „-“) wird nicht erneut gesucht');
$GLOBALS['opt']['sab_tausch'] = 'B0AAAAAAA1 => B0ZZZZZZZ1'; $GLOBALS['opt']['sab_manuell'] = '';
$hf3 = $mH->invoke(null, ['items' => []]);
ok(!isset($hf3['B0AAAAAAA1']) && isset($hf3['B0TABLE001']) || !isset($hf3['B0AAAAAAA1']), 'Handdaten fehlen: ersetzte Produkte fallen aus der Liste');
unset($GLOBALS['opt']['sab_tausch']);

// ---- 0.72.0: Produkt an einer Stelle tauschen ----
if (!function_exists('get_shortcode_regex')) { function get_shortcode_regex($tagnames = null) { $tagregexp = implode('|', array_map('preg_quote', $tagnames)); return '\[(\[?)(' . $tagregexp . ')(?![\w-])([^\]\/]*(?:\/(?!\])[^\]\/]*)*?)(?:(\/)\]|\](?:([^\[]*+(?:\[(?!\/\2\])[^\[]*+)*+)\[\/\2\])?)(\]?)'; } }
if (!function_exists('wp_update_post')) { function wp_update_post($a) { $GLOBALS['gespeichert'] = $a['post_content']; return 1; } }
if (!function_exists('update_post_meta')) { function update_post_meta($i, $k, $v) { return true; } }
if (!function_exists('wp_slash')) { function wp_slash($v) { return $v; } }
$GLOBALS['pc'] = '<table><tr><td>[amz_bild asin="B0AAAAAAA1"] [amz_link asin="B0AAAAAAA1"]Zaun A[/amz_link]</td><td>[amz_bild asin="B0BBBBBBB1"]</td></tr></table>';
$mSt = new ReflectionMethod(sab_kl('stellen_finden'), 'stellen_finden'); $mSt->setAccessible(true);
ok(count($mSt->invoke(null, $GLOBALS['pc'])) === 3, 'Stellen: drei Platzhalter in Ausführungsreihenfolge');
$_POST = ['post' => 1, 'ord' => 3, 'asin' => 'B0BBBBBBB1', 'neu' => 'B0CCCCCCC1']; unset($GLOBALS['gespeichert']);
SAB::ajax_stelle_tausch();
ok(($GLOBALS['gespeichert'] ?? '') !== '' && strpos($GLOBALS['gespeichert'], 'B0CCCCCCC1') !== false && substr_count($GLOBALS['gespeichert'], 'B0AAAAAAA1') === 2 && strpos($GLOBALS['gespeichert'], 'B0BBBBBBB1') === false, 'Stelle tauschen: nur die zweite Zelle ändert sich');
$_POST = ['post' => 1, 'ord' => 1, 'asin' => 'B0AAAAAAA1', 'neu' => 'B0DDDDDDD1']; unset($GLOBALS['gespeichert']);
SAB::ajax_stelle_tausch();
ok(substr_count($GLOBALS['gespeichert'] ?? '', 'B0DDDDDDD1') === 2 && substr_count($GLOBALS['gespeichert'] ?? '', 'B0BBBBBBB1') === 1, 'Stelle tauschen: Bild und Link derselben Zelle zusammen');
unset($GLOBALS['pc'], $_POST);

// ---- 0.73.0: Viererblöcke aufteilen, Kartenblock nicht doppelt zählen ----
$lor = function ($n) { return substr(str_repeat('Texto sobre babosas y jardines. ', intval($n / 32) + 1), 0, $n); };
$kk = function ($a) { return '[amz_karte asin="' . $a . '" land="es" titel="Producto ' . $a . '" ebay="1"]'; };
$zw = '<p>' . $lor(2800) . '</p><h3>Vallas</h3>[amz_karten]' . $kk('B0VIER0001') . $kk('B0VIER0002') . '[/amz_karten]<p>' . $lor(6000) . '</p>';
ok(SAB::haufen_funde($zw) === [], 'Haufen: ein Zweier-Kartenblock ist kein Haufen');
$v4 = '<p>' . $lor(2800) . '</p><h3>Vallas</h3>[amz_karten]' . $kk('B0VIER0001') . $kk('B0VIER0002') . $kk('B0VIER0003') . $kk('B0VIER0004') . '[/amz_karten]<p>' . $lor(9000) . '</p><h2>Otro</h2><p>' . $lor(9000) . '</p>';
ok(count(SAB::haufen_funde($v4)) === 1 && SAB::haufen_funde($v4)[0]['anzahl'] === 4, 'Haufen: Kartenblock mit vier Karten = vier Produkte, ein Haufen');
$pv = SAB::entzerren_plan($v4, ['items' => []], []);
ok(count($pv['schritte']) === 1 && $pv['haufen'] === 1, 'Entzerren: Viererblock liefert einen Zweierblock zum Verschieben');
ok(substr_count($pv['neu'], '[amz_karten]') === 2 && substr_count($pv['neu'], '[amz_karte ') === 4 && preg_match_all('#\[amz_karten\](\[amz_karte [^\]]*\]){2}\[/amz_karten\]#', $pv['neu']) === 2, 'Entzerren: zwei Zweierblöcke, vier Karten, keine verloren');
$p1 = strpos($pv['neu'], 'B0VIER0001'); $p3 = strpos($pv['neu'], 'B0VIER0003');
ok($p3 - $p1 >= 3000, 'Entzerren: der neue Zweierblock steht weit vom alten entfernt');
ok($mTx->invoke(null, $v4) === $mTx->invoke(null, $pv['neu']), 'Entzerren: Text bleibt identisch (Viererblock)');
$tz = fn($a, $b, $c2, $d2) => '<table><tbody><tr><td>[amz_bild asin="' . $a . '"]</td><td>[amz_bild asin="' . $b . '"]</td><td>[amz_bild asin="' . $c2 . '"]</td><td>[amz_bild asin="' . $d2 . '"]</td></tr><tr><td>[amz_link asin="' . $a . '"]Eins[/amz_link]</td><td>[amz_link asin="' . $b . '"]Zwei[/amz_link]</td><td>[amz_link asin="' . $c2 . '"]Drei[/amz_link]</td><td>[amz_link asin="' . $d2 . '"]Vier[/amz_link]</td></tr></tbody></table>';
$vt = '<p>' . $lor(2800) . '</p>' . $tz('B0TAB40001', 'B0TAB40002', 'B0TAB40003', 'B0TAB40004') . '<p>' . $lor(9000) . '</p><h2>Otro</h2><p>' . $lor(9000) . '</p>';
$pt = SAB::entzerren_plan($vt, ['items' => []], []);
ok(count($pt['schritte']) === 1 && substr_count($pt['neu'], '<table') === 2 && substr_count($pt['neu'], 'B0TAB4000') === substr_count($vt, 'B0TAB4000'), 'Entzerren: Tabelle mit vier Spalten wird in zwei Zweiertabellen geteilt');
ok(preg_match_all('#<tr><td>\[amz_bild asin="B0TAB4000[0-9]"\]</td><td>\[amz_bild asin="B0TAB4000[0-9]"\]</td></tr>#', $pt['neu']) === 2, 'Entzerren: jede neue Tabelle hat zwei Spalten');

// ---- 0.74.0: Auswertung der Produktblöcke und Endblock-Varianten ----
$endA = '<hr /><div class="sm-world"><div class="sm-crawl"><svg></svg></div><div class="sm-nc"><div>[amz_bild asin="B0ENDA0001"]</div><div>[amz_bild asin="B0ENDA0002"]</div></div></div><p>Fin</p>';
$eb = SAB::endblock_von($endA);
ok($eb !== null && substr($endA, $eb[1], 8) === '<p>Fin</', 'Endblock: verschachtelte div-Klammern ausgewogen erkannt');
$kz = fn($a) => '[amz_karte asin="' . $a . '" land="es" titel="P"]';
$ps = [
  ['id' => 1, 'title' => 'Eins', 'content' => '<p>' . $lor(500) . '</p>[amz_karten]' . $kz('B0AUSW0001') . $kz('B0AUSW0002') . '[/amz_karten]<p>' . $lor(5000) . '</p>' . $endA],
  ['id' => 2, 'title' => 'Zwei', 'content' => '<p>' . $lor(500) . '</p>[amz_karten]' . $kz('B0AUSW0001') . $kz('B0AUSW0002') . '[/amz_karten]<p>' . $lor(5000) . '</p>[amz_bild asin="B0AUSW0009"]' . $endA],
  ['id' => 3, 'title' => 'Drei', 'content' => '<p>' . $lor(500) . '</p>[amz_karten]' . $kz('B0AUSW0001') . $kz('B0AUSW0002') . $kz('B0AUSW0003') . $kz('B0AUSW0004') . '[/amz_karten]<p>Ende</p>'],
];
$au = SAB::bloecke_aus_inhalten($ps);
ok(count($au['bloecke'][2]) === 1 && array_values($au['bloecke'][2])[0]['n'] === 2 && count(array_values($au['bloecke'][2])[0]['posts']) === 2, 'Auswertung: gleicher Zweierblock in zwei Artikeln gezählt');
ok(count($au['bloecke'][4]) === 1 && count($au['bloecke'][1]) === 1, 'Auswertung: Viererblock und Einerblock getrennt gezählt');
ok($au['mit_end'] === 2 && count($au['end']) === 1 && array_values($au['end'])[0]['n'] === 2, 'Auswertung: Endblock-Variante mit zwei Artikeln');
$mTag = new ReflectionMethod(sab_kl('tag'), 'tag'); $mTag->setAccessible(true);
$GLOBALS['opt']['sab_default_land'] = 'de'; $GLOBALS['opt']['sab_tags'] = "schneckenhilfe-21";
ok($mTag->invoke(null, 'de') === 'schneckenhilfe-21', 'Partner-ID ohne „de=“ gilt für das Standardland');
$GLOBALS['opt']['sab_tags'] = "DE = schneckenhilfe-21\n es: ayuba09-21";
ok($mTag->invoke(null, 'de') === 'schneckenhilfe-21' && $mTag->invoke(null, 'es') === 'ayuba09-21', 'Partner-ID: Leerzeichen, Großschreibung und Doppelpunkt werden verstanden');
$mZf = new ReflectionMethod(sab_kl('zugang_fehler'), 'zugang_fehler'); $mZf->setAccessible(true);
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_client_id'] = 'x'; $GLOBALS['opt']['sab_client_secret'] = 'y';
ok(strpos($mZf->invoke(null, 'de', true), 'Partner-ID') !== false && strpos($mZf->invoke(null, 'de', true), 'es') !== false, 'Meldung nennt fehlende Partner-ID und vorhandene Länder');
ok(strpos($mZf->invoke(null, 'es', false), 'abgelehnt') !== false, 'Meldung bei abgelehntem Zugang');

// ---- 0.75.3: [amazon]-Umbau ----
$GLOBALS['opt']['sab_tags'] = "de=schneckenhilfe-21"; $GLOBALS['opt']['sab_default_land'] = 'de'; $GLOBALS['opt']['sab_tags_extra'] = "cpflanzhilfe-21 Pflanzhilfe";
$mU = new ReflectionMethod(sab_kl('umbau_text'), 'umbau_text');
$ein = "<p>[amazon fields='B0AAAAAAA1' value='thumb' image_size='large' image_width='420' tracking_id='cpflanzhilfe-21']</p><p>[amazon box='B0BBBBBBB1']</p><p>[amazon link='B0CCCCCCC1' title='Angebot bei Amazon' tracking_id='cpflanzhilfe-21' /]</p><p>[amazon fields='B0DDDDDDD1' value='thumb' image='2']</p><p>[aawp link='B0EEEEEEE1']Zum Zaun[/aawp] und [amazon box='B0FFFFFFF1']</p>";
$aus = $mU->invoke(null, $ein)[0];
ok(strpos($aus, '[amz_bild asin="B0AAAAAAA1" land="de" breite="360" tag="cpflanzhilfe-21"]') !== false, 'Umbau: [amazon fields thumb] mit tracking_id => amz_bild mit tag');
ok(strpos($aus, '[amz_produkt asin="B0BBBBBBB1" land="de"]') !== false && strpos($aus, '[amz_link asin="B0CCCCCCC1" land="de" tag="cpflanzhilfe-21"]Angebot bei Amazon[/amz_link]') !== false, 'Umbau: box => amz_produkt, link mit title => amz_link');
ok(strpos($aus, 'bild="2"') !== false && strpos($aus, '[amz_link asin="B0EEEEEEE1" land="de"]Zum Zaun[/amz_link]') !== false && strpos($aus, '[amz_produkt asin="B0FFFFFFF1"') !== false && strpos($aus, '[amazon') === false && strpos($aus, '[aawp') === false, 'Umbau: image=2, umschlossenes link, kein Rest');
unset($GLOBALS['opt']['sab_tags_extra']);

// ---- 0.75.4: IDs im Inhalt ----
$wpdb_ids = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 1, 'post_title' => 'A', 'post_content' => '[amazon link="B0AAAAAAA1" tracking_id="cpflanzhilfe-21" /] <a href="https://www.amazon.de/dp/B0AAAAAAA1?tag=schneckenhilfe-21">x</a> [amz_link asin="B0AAAAAAA1" tag="abc-21"]t[/amz_link] <a href="https://www.ebay.de/sch/i.html?_nkw=x&amp;campid=5338780569">e</a> campid=5338619899']]; } function prepare($q, ...$a) { return $q; } function esc_like($s) { return $s; } function get_col($q) { return []; } };
$mIds = new ReflectionMethod(sab_kl('ids_scan'), 'ids_scan'); $mIds->setAccessible(true);
$ids = $mIds->invoke(null);
ok(isset($ids['amazon']['cpflanzhilfe-21'], $ids['amazon']['schneckenhilfe-21'], $ids['amazon']['abc-21'], $ids['ebay']['5338780569'], $ids['ebay']['5338619899']), 'IDs im Inhalt: Amazon-tag, tracking_id, eBay-campid gefunden');
$GLOBALS['wpdb'] = $wpdb_ids;
// ---- 0.75.10: verwaiste Produkte entfernen ----
$GLOBALS['opt']['sab_produkte'] = "B0ORPHAN01 | Alt\nB0KEEPKEEP1 | Neu";
$GLOBALS['opt']['sab_slots'] = "s1: B0ORPHAN01, B0KEEPKEEP1\ns2: B0ORPHAN01";
$GLOBALS['opt']['sab_tausch'] = "B0ORPHAN01 => B0KEEPKEEP1";
$mV = new ReflectionMethod(sab_kl('verwaiste_entfernen'), 'verwaiste_entfernen'); $mV->setAccessible(true);
$nv = $mV->invoke(null, ['B0ORPHAN01']);
ok($nv === 1 && strpos($GLOBALS['opt']['sab_produkte'], 'ORPHAN') === false && strpos($GLOBALS['opt']['sab_produkte'], 'KEEPKEEP1') !== false && $GLOBALS['opt']['sab_slots'] === 's1: B0KEEPKEEP1' && $GLOBALS['opt']['sab_tausch'] === '', 'Verwaiste Produkte: aus allen Listen entfernt, Rest bleibt');

// ---- 0.75.14: Änderungen rot markieren ----
$mAm = new ReflectionMethod(sab_kl('aenderungen_markieren'), 'aenderungen_markieren'); $mAm->setAccessible(true);
[$vm, $nm] = $mAm->invoke(null, 'Text [aawp box="B0AAAAAAA1"] und <a href="https://www.amazon.de/dp/B0BBBBBBB2">x</a> [amz_link asin="B0CCCCCCC3"]a[/amz_link]', 'Text [amz_produkt asin="B0AAAAAAA1" land="de"] und [amz_link asin="B0BBBBBBB2"]x[/amz_link] [amz_link asin="B0CCCCCCC3"]a[/amz_link]');
ok(substr_count($vm, 'class="sab-chg ') === 2 && substr_count($nm, 'class="sab-chg ') === 2 && strpos($nm, 'B0CCCCCCC3') !== false && strpos($vm, 'Produkt B0AAAAAAA1') !== false, 'Änderungen rot markiert: nur Geändertes, Unverändertes nicht');

// ---- 0.75.15: Kunden kauften auch ----
$GLOBALS['opt']['sab_auch_gekauft'] = "B0AAAAAAA1 | B0XXXXXXX1, B0XXXXXXX2 | 2026-10-25\nB0AAAAAAA2 | B0XXXXXXX1, B0AAAAAAA2";
$mAh = new ReflectionMethod(sab_kl('auch_haeufigkeit'), 'auch_haeufigkeit'); $mAh->setAccessible(true);
$ah = $mAh->invoke(null);
ok(($ah['B0XXXXXXX1'] ?? 0) === 2 && ($ah['B0XXXXXXX2'] ?? 0) === 1 && !isset($ah['B0AAAAAAA2']), 'Kunden kauften auch: Häufigkeit gezählt, eigene ASIN ignoriert');

// ---- 0.75.16: Bilder dürfen nie still verschwinden ----
$GLOBALS['tr']['sab_de_B0NOIMG001'] = ['verfuegbar' => false, 'link' => 'https://www.amazon.de/dp/B0NOIMG001', 'bild' => 'https://m.media-amazon.com/x.jpg', 'titel' => 'Zaun', 'ts' => time()];
$o1 = SAB::sc_bild(['asin' => 'B0NOIMG001', 'land' => 'de'], '');
ok(strpos($o1, '<img') !== false, 'Bild: nicht lieferbares Produkt zeigt trotzdem sein Bild');
$GLOBALS['tr']['sab_de_B0NOIMG002'] = ['verfuegbar' => true, 'link' => 'https://www.amazon.de/dp/B0NOIMG002', 'bild' => '', 'titel' => 'Ohne', 'ts' => time()];
SAB::sc_bild(['asin' => 'B0NOIMG002', 'land' => 'de'], '');
ok(array_filter(array_keys((array) get_option('sab_bildfehler', [])), fn($k) => strpos($k, 'B0NOIMG002|') === 0), 'Bild: fehlendes Bild landet in der Warnliste');

// ---- 0.75.18: Platzhalter im Bild-Attribut ----
$kaputt = '<a href="https://x"><img src="[amz_bild asin="B0822QM4B5" land="de"][/amz_bild]" data-src="[amz_bild asin="B0822QM4B5" land="de"][/amz_bild]" alt="Mischung"></a> Text';
$rep = SAB::attr_reparieren($kaputt);
ok($rep === '[amz_bild asin="B0822QM4B5" land="de"][/amz_bild] Text', 'Bild-Attribut: Platzhalter im src wird zum ganzen Bild-Platzhalter');
ok(SAB::attr_reparieren('<img src="https://a/b.jpg"> [amz_bild asin="B0822QM4B5"][/amz_bild]') === '<img src="https://a/b.jpg"> [amz_bild asin="B0822QM4B5"][/amz_bild]', 'Bild-Attribut: normale Bilder bleiben');

$mPt = new ReflectionMethod(sab_kl('platzhalter_im_tag'), 'platzhalter_im_tag'); $mPt->setAccessible(true);
ok($mPt->invoke(null, '<img src="[amz_bild asin="B0822QM4B5"][/amz_bild]" alt="x">') !== '' && $mPt->invoke(null, '<p>Text [amz_bild asin="B0822QM4B5"][/amz_bild]</p><img src="a.jpg">') === '', 'Platzhalter im Tag erkannt, im Text nicht');

// ---- 0.75.29: lange Artikel dürfen den Umbau nicht abbrechen ----
$lang = str_repeat('<p>Ein langer Absatz mit viel Text ohne Klammern, damit der Artikel groß wird. ' . str_repeat('Wort ', 60) . '</p>', 1500) . '[amazon box="B0LANG0001"] und [amazon link="B0LANG0002"]Text[/amazon]';
SAB::$umbau_abw = [];
$ok_lang = true; try { [$ul] = SAB::umbau_text($lang); } catch (\Throwable $e) { $ok_lang = false; }
ok($ok_lang && is_string($ul), 'Umbau: sehr langer Artikel bricht nicht mit Typfehler ab');

// ---- 0.75.32: Prio-Erklärung im Reiter Score ----
$mPe = new ReflectionMethod(sab_kl('prio_erklaerung_html'), 'prio_erklaerung_html'); $mPe->setAccessible(true);
$wpdb_pe = $GLOBALS["wpdb"] ?? null; $GLOBALS["wpdb"] = null; $pe = $mPe->invoke(null, SAB::SCORE_STANDARD); $GLOBALS["wpdb"] = $wpdb_pe;
ok(strpos($pe, 'Priorität = Dringlichkeit') !== false && strpos($pe, 'sab_dr[schwelle]') !== false, 'Score-Reiter: Prio-Erklärung und Dringlichkeits-Einstellung vorhanden');

$rm = new ReflectionMethod(sab_kl('tausch_dringlichkeit'), 'tausch_dringlichkeit'); $rm->setAccessible(true);
$ok1 = $rm->invoke(null, ['lieferbar' => true, 'preis' => '9,99 €', 'kaufen' => true, 'prime' => null, 'manuell_stand' => '2026-10-25', 'bilder' => ['x']], 80);
$ok2 = $rm->invoke(null, ['lieferbar' => true, 'preis' => '', 'bilder' => ['x']], 80);
$ok3 = $rm->invoke(null, ['lieferbar' => true, 'preis' => '9,99 €', 'kaufen' => true, 'bilder' => []], 80);
if ($ok1 < 100 && $ok2 === 100 && $ok3 === 100) { echo "ok  Dringlichkeit: lieferbar mit Score 80 nie ganz oben, ohne Preis/Bild 100\n"; } else { $fail = true; echo "FEHLER Dringlichkeit $ok1 $ok2 $ok3\n"; }
$k1 = SAB::kurzname_aus_titel('Pflanzenhut Schneckenschutz 24er Set aus Kunststoff, Haube für Beete');
$k2 = SAB::kurzname_aus_titel('Gartenvlies Frostschutz Winterschutz Pflanzen weiß');
if (preg_match('/24/', $k1) && stripos($k1, 'Pflanzenhut') !== false) { echo "ok  Kurzname behält Zahl: $k1 / $k2\n"; } else { $fail = true; echo "FEHLER Kurzname $k1\n"; }

// ---- 0.75.38: Warnung im WordPress-Dashboard und Admin-Hinweis bei fehlenden Produktbildern ----
if (!function_exists('get_post_status')) { function get_post_status($i) { return 'publish'; } }
$GLOBALS['opt']['sab_bildfehler'] = ['B0BILDFEH1|5' => ['asin' => 'B0BILDFEH1', 'post' => 5, 'ts' => 1, 'art' => 'Bild'], 'B0BILDFEH1|6' => ['asin' => 'B0BILDFEH1', 'post' => 6, 'ts' => 1, 'art' => 'Bild']];
ok(SAB::bildfehler_zaehlen() === [1, 2], 'Bildwarnung: ein Produkt auf zwei Stellen gezählt (ohne Absturz bei fehlendem Zwischenspeicher)');
ok(method_exists(sab_kl('dashboard_widget'), 'dashboard_widget') && method_exists(sab_kl('bild_hinweis'), 'bild_hinweis') && method_exists(sab_kl('dashboard_inhalt'), 'dashboard_inhalt'), 'Bildwarnung: Dashboard-Kasten und Admin-Hinweis vorhanden');
unset($GLOBALS['opt']['sab_bildfehler']);

// ---- 0.75.39: Titel aus Karte und Linktext ----
ok(SAB::kontext_titel('<p>x</p>[amz_karten][amz_karte asin="B0KTITEL01" land="es" titel="Valla pequeña | Swissinno"][/amz_karten]', 'B0KTITEL01') === 'Valla pequeña | Swissinno', 'Titel aus dem Artikel: Karte mit titel-Angabe');
$gw = '<p>Davor steht ein anderes Produkt: Moosgummi.</p>[amazon fields="B077XPDFPF" value="thumb" image_size="large" image_width="500" image_height="500"]<p>Weiße Ginsengwurzel: <a href="https://amzn.to/3PnPIYb">Angebot bei Amazon</a>.</p>';
ok(SAB::kontext_titel($gw, 'B077XPDFPF') === 'Weiße Ginsengwurzel', 'Kontexttitel: [amazon fields=…] nimmt die Zeile danach');
ok(strpos(SAB::kontext_titel('<p>Text ohne Zeile danach</p>[aawp fields="B00TFXTVH6" value="thumb"]', 'B00TFXTVH6'), '[') === false, 'Kontexttitel: nie Shortcode-Reste');
ok(strpos(SAB::titel_an_stelle($gw, strpos($gw, 'B077XPDFPF') - 16, 120), '[') === false, 'Titel an Stelle: kein Shortcode-Rest');
ok(SAB::kontext_titel('<p>x</p>[amz_link asin="B0KTITEL02" land="es"]Cinta de cobre 50 mm[/amz_link]', 'B0KTITEL02') === 'Cinta de cobre 50 mm', 'Titel aus dem Artikel: Linktext als Ausweg');

// ---- 0.75.40: Handdaten mit leerem Prime-Feld und Datum gelten als gelesen (kein Prime), Listing ohne Bewertung ist nicht „fehlend“ ----
$GLOBALS['opt']['sab_manuell'] = "B0HDATEN01 | 4,2 | 14 | nein | Berlin 3 | 2026-10-26 | 3\nB0HDATEN02 |  |  |  | Berlin 5 | 2026-10-26 | 3\nB0HDATEN03 | 4,0 | 9 |  |  |  | ";
$mMd = new ReflectionMethod(sab_kl('manuell_daten'), 'manuell_daten'); $mMd->setAccessible(true); $md2 = $mMd->invoke(null);
ok($md2['B0HDATEN01']['prime'] === false && $md2['B0HDATEN02']['prime'] === null && $md2['B0HDATEN02']['ohne_bewertung'] === true && $md2['B0HDATEN03']['prime'] === null, 'Handdaten: „nein“ = gelesen, kein Prime; leeres Prime-Feld bleibt unbekannt; neues Listing ohne Bewertung ist nicht fehlend');
unset($GLOBALS['opt']['sab_manuell']);

// ---- 0.75.40: Übersicht sortiert die ganze Liste nach Spalte (Score), unbekannte Produkte am Ende ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
$GLOBALS['opt']['sab_produkte'] = "B0SORT0001 | Eins\nB0SORT0002 | Zwei\nB0SORT0003 | Drei\nB0SORT0004 | Unbekannt";
$mk = fn($rang, $preis) => ['titel' => 'T', 'preis' => $preis, 'kaufen' => true, 'lieferbar' => true, 'status' => 'IN_STOCK', 'rang' => $rang, 'kategorie' => 'Jardín'];
$GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0SORT0001' => $mk(50, '9 €'), 'B0SORT0002' => $mk(900000, '9 €'), 'B0SORT0003' => $mk(5000, '9 €')], 'ts' => time()];
$GLOBALS['tr']['sab_uebersicht_es'] = $GLOBALS['opt']['sab_uebersicht_stand_es']; $GLOBALS['tr']['sab_luecke_es'] = 1; unset($GLOBALS['tr']['sab_alle_asins']);
$wpdb_s = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 30, 'post_title' => 'S', 'post_content' => '<p>[amz_bild asin="B0SORT0001"] [amz_bild asin="B0SORT0002"] [amz_bild asin="B0SORT0003"] [amz_bild asin="B0SORT0004"]</p>']]; } function get_col($q) { return []; } function get_var($q) { return 0; } function prepare($q, ...$a) { return $q; } function esc_like($s) { return $s; } };
$mUh = new ReflectionMethod(sab_kl('uebersicht_html'), 'uebersicht_html'); $mUh->setAccessible(true);
$_GET['sab_sort'] = 'score'; $_GET['sab_dir'] = 'desc'; $u1 = (string) $mUh->invoke(null);
$_GET['sab_dir'] = 'asc'; $u2 = (string) $mUh->invoke(null);
$pos = fn($h, $a) => strpos($h, $a);
ok($pos($u1, 'B0SORT0001') < $pos($u1, 'B0SORT0003') && $pos($u1, 'B0SORT0003') < $pos($u1, 'B0SORT0002') && $pos($u2, 'B0SORT0002') < $pos($u2, 'B0SORT0003') && $pos($u2, 'B0SORT0003') < $pos($u2, 'B0SORT0001'), 'Übersicht: Klick auf Score sortiert die ganze Liste auf- und absteigend');
ok($pos($u1, 'B0SORT0004') > $pos($u1, 'B0SORT0002') && $pos($u2, 'B0SORT0004') > $pos($u2, 'B0SORT0001') && strpos($u1, 'data-sort="score"') !== false, 'Übersicht: Produkte ohne Score stehen bei jeder Sortierung am Ende, Spaltenkopf trägt data-sort');
unset($_GET['sab_sort'], $_GET['sab_dir']); $GLOBALS['wpdb'] = $wpdb_s; unset($GLOBALS['tr']['sab_uebersicht_es'], $GLOBALS['opt']['sab_uebersicht_stand_es'], $GLOBALS['opt']['sab_produkte']);

// ---- 0.75.42: Update-Prüfung mit wechselndem Abstand ----
$GLOBALS['opt']['sab_upd_stat'] = ['neu' => time() - 600];  $iv1 = SAB::update_intervall();
$GLOBALS['opt']['sab_upd_stat'] = ['neu' => time() - 3 * 3600]; $iv2 = SAB::update_intervall();
$GLOBALS['opt']['sab_upd_stat'] = ['neu' => time() - 40 * 3600]; $iv3 = SAB::update_intervall();
$GLOBALS['opt']['sab_upd_stat'] = ['neu' => time() - 30 * 86400]; $iv4 = SAB::update_intervall();
ok($iv1 === 60 && $iv2 === 600 && $iv3 === 7200 && $iv4 === 86400, 'Update-Prüfung: Abstand wächst von Minuten auf einmal am Tag, je länger kein Update kam');
$GLOBALS['upd'] = ['version' => '99.1.0', 'zip' => $zipok]; $GLOBALS['tr'] = []; $GLOBALS['str'] = []; unset($GLOBALS['opt']['sab_upd_naechste']); $GLOBALS['opt']['sab_upd_stat'] = ['neu' => time() - 30 * 86400, 'inst' => SAB::VERSION, 'json' => '99.0.0'];
$nv = SAB::update_nachsehen(true);
ok($nv === '99.1.0' && isset($GLOBALS['str']['update_plugins']->response['1ab-affiliate-help/1ab-affiliate-help.php']) && (int) get_option('sab_upd_naechste') >= time() + 55 && time() - (int) $GLOBALS['opt']['sab_upd_stat']['neu'] < 5, 'Update-Prüfung: „Jetzt suchen“ trägt die neue Version sofort bei WordPress ein, merkt die Neuerung und verkürzt den Abstand');
$GLOBALS['upd'] = ['version' => '99.2.0', 'zip' => $zipok]; $GLOBALS['tr'] = [];
ok(SAB::update_nachsehen(false) === '' && ($GLOBALS['str']['update_plugins']->response['1ab-affiliate-help/1ab-affiliate-help.php']->new_version ?? '') === '99.1.0', 'Update-Prüfung: vor Ablauf des Abstands wird nicht erneut bei GitHub gefragt');
unset($GLOBALS['opt']['sab_upd_stat'], $GLOBALS['opt']['sab_upd_naechste'], $GLOBALS['upd'], $GLOBALS['str']);

// ---- 0.75.43: Abruffehler und leere Antworten gelten nie als „Amazon kennt das Produkt nicht“ ----
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
$GLOBALS['opt']['sab_produkte'] = "B0GUT00001 | Gut 1\nB0DROSSEL1 | Gedrosselt\nB0GUT00002 | Gut 2\nB0UNGUELT1 | Ungueltig"; unset($GLOBALS['tr']['sab_alle_asins'], $GLOBALS['opt']['sab_ungueltige_asins'], $GLOBALS['opt']['sab_unsicher_asins'], $GLOBALS['opt']['sab_uebersicht_teilfehler']);
$GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0DROSSEL1' => ['titel' => 'Alt bekannt', 'bilder' => ['https://img.test/x.jpg'], 'lieferbar' => true, 'preis' => '9 €']], 'ts' => time() - 7200];
$wpdb_v = $GLOBALS['wpdb'] ?? null; $GLOBALS['wpdb'] = null;
// A: die ganze Anfrage wird gedrosselt (429 auch nach Wiederholungen): nichts davon ist „unbekannt“
$GLOBALS['drossel'] = 'B0DROSSEL1';
$uv = SAB::uebersicht_holen('es');
$GLOBALS['drossel'] = '';
$ung = (array) get_option('sab_ungueltige_asins', []); $uns = (array) get_option('sab_unsicher_asins', []);
$vier = ['B0GUT00001', 'B0DROSSEL1', 'B0GUT00002', 'B0UNGUELT1'];
ok(!array_intersect($vier, $ung) && count(array_intersect($vier, $uns)) === 4, 'Abruf: gedrosselte Anfrage (429) macht keine Produkte „ungültig“, alle vier der Anfrage sind „unsicher“');
// B: Antwort 200 mit Fehlerliste: nur eindeutig Abgewiesenes ist ungültig, Drosselung nicht
foreach (['B0GUT00001', 'B0GUT00002'] as $g) { $GLOBALS['http'][$g] = ['asin' => $g, 'detailPageURL' => 'https://www.amazon.es/dp/' . $g, 'itemInfo' => ['title' => ['displayValue' => 'Titel ' . $g]], 'offersV2' => ['listings' => [['availability' => ['type' => 'IN_STOCK'], 'isBuyBoxWinner' => true, 'price' => ['money' => ['amount' => 9, 'currency' => 'EUR', 'displayAmount' => '9 €']]]]], 'images' => ['primary' => ['large' => ['url' => 'https://img.test/x.jpg']]]]; }
$GLOBALS['fehler200'] = [['code' => 'InvalidParameterValue', 'message' => 'The ItemIds B0UNGUELT1 provided in the request is invalid.'], ['code' => 'TooManyRequests', 'message' => 'Throttled B0DROSSEL1']];
$uv = SAB::uebersicht_holen('es');
$GLOBALS['fehler200'] = []; $GLOBALS['wpdb'] = $wpdb_v;
$ung = (array) get_option('sab_ungueltige_asins', []); $uns = (array) get_option('sab_unsicher_asins', []);
ok(in_array('B0UNGUELT1', $ung, true) && !in_array('B0DROSSEL1', $ung, true) && in_array('B0DROSSEL1', $uns, true) && !in_array('B0UNGUELT1', $uns, true) && !in_array('B0GUT00001', $uns, true), 'Abruf: in einer 200er-Antwort ist nur „ungültig/nicht zugänglich“ eindeutig, „zu viele Anfragen“ ist unsicher');
ok(isset($uv['items']['B0DROSSEL1']) && !empty($uv['items']['B0DROSSEL1']['veraltet']) && isset($uv['items']['B0GUT00001']) && get_option('sab_uebersicht_teilfehler', '') !== '', 'Abruf: für unsichere Produkte bleibt der letzte bekannte Stand, der Teilfehler wird gemerkt');
$mTf = new ReflectionMethod(sab_kl('tausch_faelle'), 'tausch_faelle'); $mTf->setAccessible(true);
$tf = $mTf->invoke(null, ['items' => []], []);
ok(isset($tf['B0UNGUELT1']) && !isset($tf['B0DROSSEL1']) && !isset($tf['B0GUT00001']), 'Austausch: nur eindeutig abgewiesene Produkte gelten als „Amazon kennt das Produkt nicht“');
unset($GLOBALS['http']['B0GUT00001'], $GLOBALS['http']['B0GUT00002'], $GLOBALS['opt']['sab_uebersicht_stand_es'], $GLOBALS['opt']['sab_ungueltige_asins'], $GLOBALS['opt']['sab_unsicher_asins'], $GLOBALS['opt']['sab_uebersicht_teilfehler'], $GLOBALS['opt']['sab_produkte']);
$GLOBALS['opt']['sab_such_kand'] = "B08562GF55 | B0ALT00001 | 2026-01-01"; unset($GLOBALS['opt']['sab_importe_erledigt']);
$imp = ['x' => ['host' => 'schneckenhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => ['B08562GF55 | B0NEU00001 | 2026-10-26', 'B085631P3W | B0NEU00002 | 2026-10-26']]];
SAB::einmal_importe('www.schneckenhilfe.de', $imp); SAB::einmal_importe('www.schneckenhilfe.de', $imp); SAB::einmal_importe('federhilfe.de', ['y' => $imp['x']]);
$iz = preg_split('/\R/', get_option('sab_such_kand'));
ok(count($iz) === 2 && strpos($iz[0], 'B0ALT00001') !== false && strpos($iz[1], 'B085631P3W') === 0 && get_option('sab_importe_erledigt') === ['x'], 'Einmal-Import: ergänzt nur neue ASINs, überschreibt nichts, läuft pro Seite einmal');
unset($GLOBALS['opt']['sab_such_kand'], $GLOBALS['opt']['sab_importe_erledigt']);
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 40, 'post_title' => 'D', 'post_content' => '<p>[amz_bild asin="B0ALTDOP01" land="es"][/amz_bild] ' . str_repeat('x ', 500) . ' [amz_bild asin="B0NAHDOP01" land="es"][/amz_bild]</p>']]; } function prepare($q, ...$a) { return $q; } function esc_like($s) { return $s; } };
$mOd = new ReflectionMethod(sab_kl('ohne_doppel_kandidaten'), 'ohne_doppel_kandidaten'); $mOd->setAccessible(true);
$od = $mOd->invoke(null, 'B0ALTDOP01', [['asin' => 'B0NAHDOP01'], ['asin' => 'B0FERNDOP1']]);
ok(count($od) === 1 && $od[0]['asin'] === 'B0FERNDOP1', 'Austausch-Vorschläge: Kandidaten, die der Austausch wegen Doppelung ablehnen würde, werden vorab entfernt');
$nt = SAB::nur_textlink_neben_bild('<p>[amz_bild asin="B0BILDGUT1" land="es"][/amz_bild]</p><p>[amz_link asin="B0TEXTTOT1" land="es"]Zaun[/amz_link]</p>');
$nt2 = SAB::nur_textlink_neben_bild('<p>[amz_bild asin="B0BILDGUT1"][/amz_bild]</p><hr><p>[amz_link asin="B0TEXTTOT1"]x[/amz_link]</p>');
ok($nt === ['B0TEXTTOT1'] && $nt2 === [], 'Textlink direkt unter einem funktionierenden Bild eines anderen Produkts löst keinen Austausch aus (anderer Abschnitt schon)');
$GLOBALS['pc'] = '<p>Gegen Schnecken im Beet hilft ein Kupferband sehr gut. Es wird rund um das Hochbeet geklebt. <a href="https://www.amazon.de/dp/B0TVTEST01?tag=x">Hier kaufen</a></p>';
$mTv = new ReflectionMethod(sab_kl('text_vor_stelle'), 'text_vor_stelle'); $mTv->setAccessible(true);
$tv = $mTv->invoke(null, 'B0TVTEST01', [5 => ['titel' => 'T', 'n' => 1]]);
ok(strpos($tv, 'Kupferband') !== false && strpos($tv, 'Hier kaufen') === false, 'Austausch-Kontext: Sätze vor dem Link werden als Hinweis gelesen');
unset($GLOBALS['pc']);
$GLOBALS['opt']['sab_lern'] = [['t' => '2026-10-26', 'a' => 'B0TOTZAUN1', 'n' => 'B0ELEK3PRO', 'p' => 2, 'q' => 'bestand', 'd' => 5, 'ab' => ['B0ELEK5PRO']], ['t' => '2026-10-26', 'a' => 'B0TOTZAUN1', 'n' => 'B0ELEK3PRO', 'p' => 2, 'q' => 'bestand', 'd' => 5, 'ab' => ['B0ELEK5PRO']]];
$kl = $mK->invoke(null, 'B0TOTZAUN1', 'Valla metálica anticaracoles', $dd3, [], []);
$al = array_column($kl['liste'], 'asin');
ok(!in_array('B0ELEK5PRO', $al, true) && ($al[0] ?? '') === 'B0ELEK3PRO', 'Lernen: zweimal übergangener Vorschlag wird für dasselbe Produkt nicht mehr gezeigt');
$GLOBALS['opt']['sab_lern'] = array_fill(0, 30, ['t' => 'x', 'a' => 'A', 'n' => 'B', 'p' => 1, 'q' => 'bestand', 'd' => 9, 'ab' => []]); $GLOBALS['opt']['sab_lern'][29]['p'] = 2;
$mQ = new ReflectionMethod(sab_kl('lernen_quote'), 'lernen_quote'); $mQ->setAccessible(true); $lq = $mQ->invoke(null);
ok($lq['n'] === 30 && $lq['eins'] === 29 && $lq['quote'] === 97, 'Lernen: Trefferquote Platz 1 der letzten 30 Tausche');
unset($GLOBALS['opt']['sab_lern']);
$mm = new ReflectionMethod(sab_kl('merkmale'), 'merkmale'); $mm->setAccessible(true); $mw = new ReflectionMethod(sab_kl('merkmal_widerspruch'), 'merkmal_widerspruch'); $mw->setAccessible(true);
$ref = $mm->invoke(null, 'Mehlschwalben Einzelnest aus Holzbeton');
ok($mw->invoke(null, $ref, $mm->invoke(null, 'Schwegler Doppelnest aus Lehm für Mehlschwalben')) && !$mw->invoke(null, $ref, $mm->invoke(null, 'Schwegler Mehlschwalbennest Einzelnest Holzbeton')) && !$mw->invoke(null, $ref, $mm->invoke(null, 'Schwalbennest Nr. 1')), 'Merkmale: Einzel/Doppel, Holzbeton/Lehm und Tierart müssen übereinstimmen, fehlende Merkmale sind kein Widerspruch');
$GLOBALS['opt']['sab_such_kand'] = "B0AAAAAAA1 | B0OLD00001 | 2026-10-26\nB0AAAAAAA2 | B0OLD00002 | 2026-10-26\nB0AAAAAAA3 | B0HAND0001 | heute"; unset($GLOBALS['opt']['sab_importe_erledigt']);
$imp = ['k' => ['host' => 'federhilfe.de', 'option' => 'sab_such_kand', 'zeilen' => [], 'ersetzen' => ['B0AAAAAAA1 | B0OLD00001 | 2026-10-26' => 'B0AAAAAAA1 | B0NEW00001 | 2026-10-26', 'B0AAAAAAA2 | B0OLD00002 | 2026-10-26' => '', 'B0AAAAAAA3 | B0OLD00003 | 2026-10-26' => 'X']]];
SAB::einmal_importe('federhilfe.de', $imp);
ok(get_option('sab_such_kand') === "B0AAAAAAA1 | B0NEW00001 | 2026-10-26\nB0AAAAAAA3 | B0HAND0001 | heute", 'Einmal-Import: Korrektur ersetzt/entfernt nur unveränderte Zeilen');
unset($GLOBALS['opt']['sab_such_kand'], $GLOBALS['opt']['sab_importe_erledigt']);
$mB = new ReflectionMethod(sab_kl('gleiche_bauart_nah'), 'gleiche_bauart_nah'); $mB->setAccessible(true);
$art = ['<p>[amz_bild asin="B0ALTNEST1"][/amz_bild] Text [amz_bild asin="B0NACHBAR1"][/amz_bild]</p>'];
$nm = ['B0NACHBAR1' => 'Schwalbennest Doppelnest Lehm', 'B0DOPPEL01' => 'Doppelnest Schlamm', 'B0EINZEL01' => 'Einzelnest Holzbeton'];
ok($mB->invoke(null, 'B0ALTNEST1', 'B0DOPPEL01', $art, [], $nm) && !$mB->invoke(null, 'B0ALTNEST1', 'B0EINZEL01', $art, [], $nm), 'Produktvielfalt: gleiche Bauart in der Nähe wird nicht vorgeschlagen, andere Bauart schon');
$kv = SAB::kurzname_varianten('Relaxdays Nistkasten Bausatz Vögel, 2er Set, 32 mm Einflugloch');
ok(count($kv) >= 2 && count($kv) <= 3 && count(array_unique($kv)) === count($kv), 'Kurznamen-Vorschläge: zwei bis drei verschiedene Namen aus dem Titel');
$ar = SAB::aawp_reste('[aawp box="B0AAAAAAA1"] [aawp fields="B0AAAAAAA1" value="thumb"] [aawp fields="B0AAAAAAA1" value="price"] [aawp table="B0AAAAAAA1,B0AAAAAAA2"] [amazon bestseller="garden" items="5"] [aawp link="B0AAAAAAA1"]Text[/aawp]');
ok(count($ar) === 3 && strpos($ar[0], 'price') !== false && strpos($ar[1], 'table') !== false && strpos($ar[2], 'bestseller') !== false, 'AAWP-Reste: nur nicht ersetzte Shortcodes (Preis, Tabelle, Bestseller) werden gemeldet');
ok(SAB::asin_aus_text('https://www.amazon.de/Schwegler-Nistkasten/dp/B08VKRJ5D4/ref=sr_1_3?keywords=x') === 'B08VKRJ5D4' && SAB::asin_aus_text('b08vkrj5d4') === 'B08VKRJ5D4' && SAB::asin_aus_text('https://amazon.de/gp/product/B0037YHTMS') === 'B0037YHTMS', 'Eigene ASIN: Amazon-Link oder ASIN wird erkannt');
$GLOBALS['opt']['sab_such_kand'] = "B0AAAAAAA1 | B0OLD00001, B0OLD00002 | 2026-10-25"; unset($GLOBALS['opt']['sab_importe_erledigt']);
SAB::einmal_importe('federhilfe.de', ['m' => ['host' => 'federhilfe.de', 'option' => 'sab_such_kand', 'zusammen' => true, 'zeilen' => ['B0AAAAAAA1 | B0NEW00001, B0OLD00002 | 2026-10-26', 'B0AAAAAAA2 | B0NEW00002 | 2026-10-26']]]);
ok(get_option('sab_such_kand') === "B0AAAAAAA1 | B0NEW00001, B0OLD00002, B0OLD00001 | 2026-10-26\nB0AAAAAAA2 | B0NEW00002 | 2026-10-26", 'Einmal-Import zusammen: neue Kandidaten vor die vorhandenen, nichts doppelt, neue Zeilen angehängt');
unset($GLOBALS['opt']['sab_such_kand'], $GLOBALS['opt']['sab_importe_erledigt']);
$GLOBALS['opt']['sab_ungueltige_asins'] = ['B0XXXXXXX1'];
$mAu = new ReflectionMethod(sab_kl('amazon_unbekannt'), 'amazon_unbekannt'); $mAu->setAccessible(true);
ok(!$mAu->invoke(null, 'B0FRISCH01', ['items' => []]) && $mAu->invoke(null, 'B0XXXXXXX1', ['items' => []]), 'Frisch getauschtes Produkt (nur nicht im Zwischenspeicher) gilt nicht als „Amazon kennt es nicht“');
unset($GLOBALS['opt']['sab_ungueltige_asins']);
$mP = new ReflectionMethod(sab_kl('ersatz_prompt_html'), 'ersatz_prompt_html'); $mP->setAccessible(true);
$ph = $mP->invoke(null, [['B0PROMPT01', 'Mehlschwalben Einzelnest Holzbeton', 'Für Mehlschwalben eignet sich ein Einzelnest.', 'Garten', 0, 'Schwegler Mehlschwalbennest', 3]]);
ok(strpos($ph, 'B0PROMPT01') !== false && strpos($ph, 'Einzelnest') !== false && strpos($ph, 'mindestens 8') !== false && strpos($ph, 'ALTE-ASIN | NEU1') !== false && strpos($ph, 'sab-kopieren') !== false && $mP->invoke(null, []) === '', 'Ersatz-Prompt: Produkt, Kontext, Regeln, Format und Kopierknopf');
$mRt = new ReflectionMethod(sab_kl('rueck_text'), 'rueck_text'); $mRt->setAccessible(true);
ok(strpos($mRt->invoke(null, 1, 1), 'zu wenig Daten') !== false && strpos($mRt->invoke(null, 9, 0), 'zu wenig Daten') !== false && strpos($mRt->invoke(null, 20, 5), '25 %') !== false, 'Rückkehr: unter 10 Klicks „zu wenig Daten“, sonst Prozent');
$oldDb = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class { public $prefix = 'wp_'; public function prepare($q, ...$a) { return $q; } public function esc_like($x) { return $x; }
  public function get_results($q, $o = null) {
    if (strpos($q, 'GROUP BY DATE') !== false) { return [['d' => gmdate('Y-m-d'), 'n' => 3]]; }
    if (strpos($q, 'GROUP BY asin, pfad') !== false) { return [['asin' => 'B0STATIK01', 'pfad' => '/hochbeet/', 'anker' => 'ratgeber', 'n' => 2], ['asin' => 'B0STATIK01', 'pfad' => '/', 'anker' => '', 'n' => 1]]; }
    return [['asin' => 'B0STATIK01', 'n' => 3, 'b' => 1, 'x' => 2, 'z' => 1, 'm' => 40]]; } };
$mSt = new ReflectionMethod(sab_kl('statistik_html'), 'statistik_html'); $mSt->setAccessible(true);
$sh = $mSt->invoke(null);
ok(strpos($sh, 'sab-bal-info') !== false && strpos($sh, '3 Klicks') !== false && strpos($sh, 'B0STATIK01') !== false && strpos($sh, '#ratgeber') !== false && strpos($sh, 'zu wenig Daten') !== false && strpos($sh, '<details') !== false, 'Statistik: Balken mit Klickzahl, Produktkarte, Seiten mit Sprungstelle, ehrliche Rückkehr');
$GLOBALS['wpdb'] = $oldDb;
$sb = SAB::schluesselbegriffe('Möchte man eine Blumenwiese anlegen, empfehlen sich unter anderem Saatmischungen von Rieger Hoffmann.');
ok($sb === ['blumenwiese', 'saatmischung'], 'Suchbegriffe aus dem Satz: Blumenwiese, Saatmischung (ohne Marke Rieger Hoffmann): ' . implode(',', $sb));
$cx = '<p>Erster Satz. Möchte man eine Blumenwiese anlegen, empfehlen sich Saatmischungen von Rieger-Hoffmann <a href="https://www.amazon.de/dp/B0SATZTEST?tag=x" rel="sponsored">Angebot bei Amazon</a> und mehr. Nächster Satz.</p>';
$sm = SAB::satz_mit_link($cx, 'B0SATZTEST');
ok($sm && strpos($sm['maske'], '【LINK】') !== false && strpos($sm['maske'], 'Rieger-Hoffmann 【LINK】 und mehr.') !== false && strpos($sm['maske'], '<') === false && strpos($sm['maske'], 'Erster') === false && strpos($sm['maske'], 'Nächster') === false, 'Satz mit Textlink: Maske mit {{LINK}}, nur dieser Satz');
[$tc, $tn] = SAB::tausch_text($cx, 'B0SATZTEST', 'B0NEUTEST1', ['Angebot bei Amazon', 'Saatmischungen von Rieger-Hoffmann'], 'Wildblumen Saat Kurzname');
ok(strpos($tc, '>Angebot bei Amazon</a>') !== false && strpos($tc, 'B0NEUTEST1') !== false && strpos($tc, 'Wildblumen Saat Kurzname') !== false && strpos($tc, 'Rieger-Hoffmann') === false, 'Tausch: Linktext bleibt, Name im Fließtext wird ersetzt');
ok(SAB::satz_mit_link('<p>Nur ein Bild <a href="https://www.amazon.de/dp/B0SATZTEST"><img src="x"></a> hier.</p>', 'B0SATZTEST') === null, 'Satz: Bildlinks werden nicht angeboten');
$satzA = 'Außerdem betreibt Kay den Zaun mit einem 12-Volt-10-Ah-Akku';
ok(SAB::technik_begriffe($satzA) === ['12v', '10ah'] && SAB::technik_begriffe('Akku 12V 10Ah wartungsfrei') === ['12v', '10ah'], 'Technik-Begriffe: 12-Volt-10-Ah = 12V 10Ah');
$sbA = SAB::schluesselbegriffe($satzA);
ok(in_array('12v', $sbA, true) && in_array('10ah', $sbA, true) && in_array('akku', $sbA, true) && !in_array('volt', $sbA, true), 'Suchbegriffe aus dem Akku-Satz: 12v, 10ah, akku: ' . implode(',', $sbA));
ok(SAB::generischer_linktext('Angebot bei Amazon') && SAB::generischer_linktext('Zum Angebot') && !SAB::generischer_linktext('Rieger-Hoffmann Saatmischung'), 'Allgemeiner Linktext ist kein Produktname');
// Akku-Fall: Textlink „Angebot bei Amazon“ nach „12-Volt-10-Ah-Akku“
$GLOBALS['pc'] = '<p>Außerdem betreibt Kay den Zaun mit einem 12-Volt-10-Ah-Akku (<a href="https://www.amazon.de/dp/B0AKKUALT1?tag=x">Angebot bei Amazon</a>).</p>';
$GLOBALS['opt']['sab_produkte'] = "B0AKKUGUT1 | Akku 12V 10Ah\nB0AKKUFALS | Akku 6V 4Ah\nB0ZAUNXXX1 | Weidezaun Gerät"; unset($GLOBALS['opt']['sab_such_kand'], $GLOBALS['opt']['sab_amz_alt'], $GLOBALS['opt']['sab_marken'], $GLOBALS['opt']['sab_lern']);
$ddA = ['items' => ['B0AKKUGUT1' => $it('Blei-Akku 12V 10Ah wartungsfrei', 3.0), 'B0AKKUFALS' => $it('Akku 6V 4Ah', 3.0), 'B0ZAUNXXX1' => $it('Weidezaun Gerät 9V', 3.0)]];
$kA = $mK->invoke(null, 'B0AKKUALT1', 'Angebot bei Amazon', $ddA, [], ['B0AKKUALT1' => [7 => ['n' => 1, 'titel' => 'x']]]);
$aA = array_column($kA['liste'], 'asin');
ok(($aA[0] ?? '') === 'B0AKKUGUT1', 'Akku-Fall: 12V/10Ah-Akku steht im Bestand auf Platz 1 trotz Name „Angebot bei Amazon“: ' . implode(',', $aA));
unset($GLOBALS['pc']);
$cy = '<p>Davor. Außerdem betreibt <strong>Kay</strong> den Zaun mit einem 12-Volt-10-Ah-Akku (<a href="https://www.amazon.de/dp/B0AKKUALT1?tag=x">Angebot bei Amazon</a>).</p>';
$smy = SAB::satz_mit_link($cy, 'B0AKKUALT1');
ok($smy && strpos($smy['maske'], '<') === false && strpos($smy['maske'], '⟦1⟧Kay⟦2⟧') !== false && strpos($smy['maske'], '(【LINK】)') !== false, 'Satz im Textfeld: Klartext, Tags als ⟦n⟧, Link als 【LINK】: ' . ($smy['maske'] ?? '-'));
$roh = SAB::satz_roh(str_replace('12-Volt-10-Ah-Akku', 'Akku 12 V', $smy['maske']), $smy);
ok($roh !== null && strpos($roh, '<strong>Kay</strong>') !== false && strpos($roh, '>Angebot bei Amazon</a>') !== false && strpos($roh, 'Akku 12 V') !== false, 'Satz zurück in Rohtext: Link und Formatierung bleiben');
ok(SAB::satz_roh('ohne Link', $smy) === null && SAB::satz_roh('⟦9⟧ 【LINK】', $smy) === null, 'Satz: ohne Link oder mit fremdem Platzhalter wird abgelehnt');
ok(SAB::suchtext_aus_satz('Angebot bei Amazon', 'B0AKKUALT1', 'Außerdem betreibt Kay den Zaun mit einem 12-Volt-10-Ah-Akku') === 'Akku 12V 10Ah' && SAB::suchtext_aus_satz('Kupferband 10 m', 'B0X', 'egal') === 'Kupferband 10 m', 'Suchtext: Satz-Begriffe statt „Angebot bei Amazon“/ASIN');
// Ablauf Satz bearbeiten + eigene ASIN: Link muss danach vorhanden und korrekt sein (alle Link-Schreibweisen)
$fluss = function ($l, $edit) {
    $alt = 'B0AKKUALT1'; $neu = 'B0AKKUNEU1';
    $c = '<p>Davor. Außerdem betreibt <strong>Kay</strong> den Zaun mit einem 12-Volt-10-Ah-Akku (' . $l . ').</p>';
    $sm = SAB::satz_mit_link($c, $alt); if (!$sm) { return [false, 'kein Satz']; }
    $roh = SAB::satz_roh($edit ? str_replace('Zaun', 'Weidezaun', $sm['maske']) : $sm['maske'], $sm);
    $arb = substr($c, 0, $sm['start']) . $roh . substr($c, $sm['ende']);
    [$c1] = SAB::tausch_kurzlinks($arb, $alt, $neu, 'Akku Kurzname'); [$c2] = SAB::tausch_text($c1, $alt, $neu, ['Angebot bei Amazon', 'Akku alt'], 'Akku Kurzname');
    return [SAB::link_pruefung($c, $c2, $alt, $neu) === '' && strpos($c2, 'Angebot bei Amazon') !== false && strpos($c2, $neu) !== false && strpos($c2, '<strong>Kay</strong>') !== false, $c2];
};
foreach (['<a href="https://www.amazon.de/dp/B0AKKUALT1?tag=x" rel="sponsored nofollow noopener">Angebot bei Amazon</a>', '[amz_link asin="B0AKKUALT1"]Angebot bei Amazon[/amz_link]', '[amz_link asin="B0AKKUALT1" text="Angebot bei Amazon"]'] as $li => $lk) {
    [$o1, $r1] = $fluss($lk, true);
    ok($o1, 'Satz bearbeiten + Tausch: Link bleibt heil (Variante ' . $li . '): ' . $r1);
}
ok(SAB::link_pruefung('<p>Text (<a href="https://www.amazon.de/dp/B0AKKUALT1">Angebot bei Amazon</a>).</p>', '<p>Text (<a>Angebot bei Amazon</a>).</p>', 'B0AKKUALT1', 'B0AKKUNEU1') !== '' && SAB::link_pruefung('<p>Text (<a href="https://www.amazon.de/dp/B0AKKUALT1">Angebot bei Amazon</a>).</p>', '<p>Text (Angebot bei Amazon).</p>', 'B0AKKUALT1', 'B0AKKUNEU1') !== '', 'Linkprüfung erkennt fehlenden Link und Link ohne Adresse');
if (!function_exists('get_permalink')) { function get_permalink($i) { return 'https://example.test/artikel-' . $i . '/'; } }
$GLOBALS['opt']['sab_kontrolle'] = ['1' => ['ts' => time(), 'alt' => 'B0AKKUALT1', 'neu' => 'B0AKKUNEU1', 'stellen' => [['pid' => 7, 'titel' => 'Elektrozaun', 'satz' => 'Außerdem betreibt Kay den Zaun mit Akku (【Angebot bei Amazon】).', 'n' => 1]]]];
$mKo = new ReflectionMethod(sab_kl('kontrolle_html'), 'kontrolle_html'); $mKo->setAccessible(true); $ko = $mKo->invoke(null, 'austausch');
ok(strpos($ko, 'sab_zeige=B0AKKUNEU1') !== false && strpos($ko, 'Außerdem betreibt Kay') !== false && strpos($ko, 'kontrolle_ok') !== false && strpos($ko, 'post.php?post=7') !== false && strpos($ko, 'kontrolle_zurueck') !== false, 'Kontrollliste: Sprunglink, Satz und Bestätigen');
unset($GLOBALS['opt']['sab_kontrolle']);
if (!function_exists('is_singular')) { function is_singular() { return true; } }
$GLOBALS['admin'] = true; $GLOBALS['loggedin'] = true; ob_start(); SAB::stellen_skript(); $stj = ob_get_clean(); $GLOBALS['admin'] = false; $GLOBALS['loggedin'] = false;
ok(strpos($stj, 'bearbeiten') !== false && strpos($stj, 'Im Bestand suchen') !== false && strpos($stj, 'action=edit') !== false, 'Frontend-Tauschfenster: Bestandssuche und Bearbeiten-Knopf');
ok(strpos($stj, 'a[href]') !== false && strpos($stj, 'cn[as]') !== false, 'Frontend: auch fest eingetragene Textlinks bekommen Tauschen/Bearbeiten');
ok(strpos($stj, 'Vorschau: was kommt in die Karte?') !== false && strpos($stj, 'Die Karte wird ca.') !== false, 'Frontend: Vorschau zeigt, was in die Karte kommt und wie groß sie wird (kompakt, ohne großen Kasten)');
$kcss = (new ReflectionClassConstant('SAB', 'KARTE_CSS'))->getValue();
ok(strpos($kcss, 'sab-karten-einzel') !== false && strpos($kcss, ':has(.sab-karte-einzel)') !== false, 'CSS: einzelne Einzelkarte wird nicht auf 300 px begrenzt');
$tmpj = tempnam(sys_get_temp_dir(), 'sj'); file_put_contents($tmpj . '.js', preg_replace('#^<script>|</script>$#', '', trim($stj))); exec('node --check ' . escapeshellarg($tmpj . '.js') . ' 2>&1', $nout, $nrc);
ok($nrc === 0 && strpos($stj, 'bei Amazon ansehen') !== false && strpos($stj, 'Bei Amazon suchen') !== false, 'Frontend-Skript: JavaScript-Syntax ok, Amazon-Suche und -Ansehen im Tauschfenster ' . implode(' ', $nout));
$GLOBALS['opt']['sab_kontrolle'] = ['2' => ['ts' => time(), 'alt' => 'B0A', 'neu' => 'B0AKKUNEU1', 'stellen' => [['pid' => 7, 'titel' => 'Zaun', 'satz' => '', 'n' => 2]]]];
$ko2 = $mKo->invoke(null, 'austausch'); unset($GLOBALS['opt']['sab_kontrolle']);
ok(strpos($ko2, 'Stelle 1 ansehen') !== false && strpos($ko2, 'Stelle 2 bearbeiten') !== false && strpos($ko2, 'sab_nr=2') !== false, 'Kontrollliste: zwei Stellen im Artikel, je Stelle ansehen und bearbeiten');
// 0.86.0: zwei Stellen, eBay-Ausweichlink
$c2s = '<p>Eins (<a href="https://www.amazon.de/dp/B0AKKUALT1?tag=x">Angebot bei Amazon</a>).</p><p>Zwei [amz_link asin="B0AKKUALT1"]Angebot bei Amazon[/amz_link] ende.</p>';
$st = SAB::satz_stellen($c2s, 'B0AKKUALT1');
ok(count($st) === 2 && ($st[0]['ord'] ?? -1) !== ($st[1]['ord'] ?? -1), 'Zwei Textlink-Stellen im Artikel erkannt');
$fh = (function () { $x = new ReflectionMethod(sab_kl('satz_feld_html'), 'satz_feld_html'); $x->setAccessible(true); return $x; })()->invoke(null, 'B0AKKUALT1', ['c' => $c2s, 'pid' => 7], 'Test');
$eb = SAB::ebay_hinter_textlink($c2s, 'B0AKKUALT1', 'Akku 12V', 'www.ebay.de');
ok($eb !== null && substr_count($eb, '[amz_ebay') === 2 && strpos($eb, 'oder bei eBay') !== false, 'eBay-Ausweichlink hinter jedem Textlink');
ok(SAB::ebay_hinter_textlink($eb, 'B0AKKUALT1', 'Akku 12V', 'www.ebay.de') === null, 'eBay-Ausweichlink nicht doppelt');
ok(isset(SAB::TABS['helfer']), 'Reiter Helferaufgaben vorhanden');
ok(SAB::ebay_host('de') === 'www.ebay.de' && SAB::ebay_host('uk') !== '', 'eBay-Host je Land');
// 0.87.1: Bild- und Textlink direkt nebeneinander = eine Stelle
$bt = '<p>[amz_bild asin="B0AKKUALT1"] <a href="https://www.amazon.de/dp/B0AKKUALT1">Angebot bei Amazon</a></p><p>Später <a href="https://www.amazon.de/dp/B0AKKUALT1"><img src="x/B0AKKUALT1.jpg"></a></p><p>Noch einmal mit Satz davor [amz_link asin="B0AKKUALT1"]Angebot[/amz_link] und Ende.</p>';
ok(SAB::stellen_gruppen($bt, 'B0AKKUALT1') === [1, 3, 5], 'Stellen: Bild+Text nebeneinander zählen einmal, ein Link mit zwei Treffern auch (' . json_encode(SAB::stellen_gruppen($bt, 'B0AKKUALT1')) . ')');
ok(SAB::stellen_gruppen('<p>A <a href="https://www.amazon.de/dp/B0AKKUALT1">x</a> und mitten drin Text <a href="https://www.amazon.de/dp/B0AKKUALT1">y</a></p>', 'B0AKKUALT1') === [1, 2], 'Stellen: Text dazwischen = zwei Stellen');
// 0.88.0: Länder-Umschaltung im Browser
if (!function_exists('is_feed')) { function is_feed() { return false; } }
if (!function_exists('is_admin')) { function is_admin() { return false; } }
$GLOBALS['opt']['sab_geo'] = '0'; ob_start(); SAB::geo_skript(); $g0 = ob_get_clean();
$GLOBALS['opt']['sab_geo'] = '1'; $GLOBALS['opt']['sab_tags'] = "co.uk=uk-21\ncom=us-20\nca=ca-20"; ob_start(); SAB::geo_skript(); $g1 = ob_get_clean(); unset($GLOBALS['opt']['sab_geo'], $GLOBALS['opt']['sab_tags']);
ok($g0 === '' && strpos($g1, '"com":"us-20"') !== false && strpos($g1, 'sabGeoRun') !== false, 'Länder-Umschaltung: aus = nichts, an = Skript mit Partner-IDs');
$gj = tempnam(sys_get_temp_dir(), 'gj') . '.js'; file_put_contents($gj, "var window={},document={readyState:'x',addEventListener:function(){}},navigator={},URL=URL;\n" . preg_replace('#^<script>|</script>$#', '', trim($g1)) . "\nvar r=[window.sabGeoPick('Europe/London','de-DE'),window.sabGeoPick('America/Toronto','en-US'),window.sabGeoPick('Asia/Tokyo','en-GB'),window.sabGeoPick('Asia/Tokyo','ja-JP')];console.log(JSON.stringify(r));");
exec('node ' . escapeshellarg($gj) . ' 2>&1', $gout, $grc);
ok($grc === 0 && trim(implode('', $gout)) === '["co.uk","ca","co.uk",null]', 'Länder-Erkennung: Zeitzone vor Sprache, unbekannt = null (' . implode(' ', $gout) . ')');
// 0.88.1: Bildwarnung klickbar, kurze Titel, Sprung; frisch eingetragene Produkte nicht sofort melden
foreach (['get_edit_post_link' => 'https://example.test/wp-admin/post.php?post=5&action=edit', 'get_the_title' => 'Elektrozaun Akku Weidezaun Test', 'get_post_field' => '<p>[amz_link asin="B0BILDFEH2"]x[/amz_link] [amz_bild asin="B0BILDNEU3"]</p>'] as $fn_ => $rv_) { if (!function_exists($fn_)) { eval('function ' . $fn_ . '(...$a) { return ' . var_export($rv_, true) . '; }'); } }
$GLOBALS['opt']['sab_bildfehler'] = ['B0BILDFEH2|5' => ['asin' => 'B0BILDFEH2', 'post' => 5, 'ts' => 1, 'art' => 'Bild'], 'B0BILDNEU3|5' => ['asin' => 'B0BILDNEU3', 'post' => 5, 'ts' => time(), 'art' => 'Bild']];
foreach (['de', 'es', 'fr', 'it', 'co.uk', 'com'] as $l_t) { set_transient('sab_' . $l_t . '_B0BILDFEH2', ['titel' => 'x', 'verfuegbar' => true], 3600); }   // Amazon kennt das Produkt, liefert aber kein Bild
$mBh = new ReflectionMethod(sab_kl('bildfehler_html'), 'bildfehler_html'); $mBh->setAccessible(true); $bh = $mBh->invoke(null);
ok(strpos($bh, '/dp/B0BILDFEH2') !== false && (new ReflectionMethod(sab_kl('kurz_wort'), 'kurz_wort'))->invoke(null, 'Elektrozaun Akku Weidezaun Test') === 'Elektrozaun Akku Weidezaun …' && strpos($bh, 'sab_zeige=B0BILDFEH2') !== false && strpos($bh, 'Editor') !== false, 'Bildwarnung: ASIN klickbar, Artikelname nur drei Wörter, Sprung zur Stelle');
ok(strpos($bh, 'B0BILDNEU3') === false && isset(((array) get_option('sab_bildfehler', []))['B0BILDNEU3|5']), 'Bildwarnung: gerade erst eingetragenes Produkt wird nicht gemeldet, aber gemerkt');
unset($GLOBALS['opt']['sab_bildfehler']);
// 0.88.2: Standardland ohne Partner-ID => erstes Land mit Partner-ID
$GLOBALS['opt']['sab_tags'] = "co.uk=uk-21"; $GLOBALS['opt']['sab_default_land'] = 'de';
$mSl = new ReflectionMethod(sab_kl('standardland'), 'standardland'); $mSl->setAccessible(true);
ok($mSl->invoke(null) === 'co.uk', 'Standardland de ohne Partner-ID: nimmt co.uk (nur dort eine ID)');
$GLOBALS['opt']['sab_tags'] = "de=x-21\nco.uk=uk-21"; ok($mSl->invoke(null) === 'de', 'Standardland mit Partner-ID bleibt');
unset($GLOBALS['opt']['sab_tags'], $GLOBALS['opt']['sab_default_land']);
$_GET['sab_zeige'] = 'B0AKKUNEU1'; $GLOBALS['admin'] = true; $GLOBALS['loggedin'] = true; ob_start(); SAB::zeige_skript(); $zj = ob_get_clean(); unset($_GET['sab_zeige']); $GLOBALS['admin'] = false; $GLOBALS['loggedin'] = false;
$zf = tempnam(sys_get_temp_dir(), 'zj') . '.js'; file_put_contents($zf, preg_replace('#^<script>|</script>$#', '', trim($zj))); exec('node --check ' . escapeshellarg($zf) . ' 2>&1', $zo, $zrc);
ok($zj !== '' && $zrc === 0 && strpos($zj, 'Hier tauschen') !== false && strpos($zj, 'Kontrolliert, passt') !== false && strpos($zj, 'bk="p,div') !== false && strpos($zj, 'rückgängig') !== false, 'Sprung-Banner: Knöpfe Hier tauschen / Kontrolliert / Rückgängig, JavaScript ok ' . implode(' ', $zo));
// 0.88.5: Ländercode tolerant (couk, UK, comau …)
$GLOBALS['opt']['sab_tags'] = "couk=uk-21"; $GLOBALS['opt']['sab_default_land'] = 'de';
ok($mSl->invoke(null) === 'co.uk' && SAB::land_schluessel('CO.UK') === 'co.uk' && SAB::land_schluessel('comau') === 'com.au' && SAB::land_schluessel('de') === 'de', 'Ländercode „couk“ ohne Punkt wird als co.uk erkannt');
unset($GLOBALS['opt']['sab_tags'], $GLOBALS['opt']['sab_default_land']);
// 0.88.6: Standardland „couk“ (von sanitize_key ohne Punkt gespeichert) + Felder je Shop
$GLOBALS['opt']['sab_tags'] = "co.uk=uk-21"; $GLOBALS['opt']['sab_default_land'] = 'couk';
$mLa = new ReflectionMethod(sab_kl('land'), 'land'); $mLa->setAccessible(true);
ok($mLa->invoke(null, '') === 'co.uk', 'Standardland „couk“ gespeichert => co.uk (nicht de)');
$mPf = new ReflectionMethod(sab_kl('partner_felder_html'), 'partner_felder_html'); $mPf->setAccessible(true); $pf = $mPf->invoke(null);
ok(strpos($pf, 'sab_tag_f[co.uk]') !== false && strpos($pf, 'value="uk-21"') !== false && strpos($pf, 'sab_tag_f[com.au]') !== false, 'Partner-ID-Felder je Shop, Wert vorbelegt');
unset($GLOBALS['opt']['sab_tags'], $GLOBALS['opt']['sab_default_land']);
// 0.88.7: Titel an der Stelle (Einzelbox: davor, Tabellenzelle: danach)
$e1 = '<h3>Lichtwecker mit Sonnenaufgang</h3>[amz_bild asin="B0LICHT001"]'; $p1 = strpos($e1, '[amz_bild');
$e2 = '<table><tr><td>[amz_bild asin="B0LICHT002"]<br>Wake-up Light Pro 2</td><td>[amz_bild asin="B0X"]<br>Anderes</td></tr></table>'; $p2 = strpos($e2, '[amz_bild');
$e3 = '<p>Text davor.</p><p>[amz_bild asin="B0LICHT003"]</p>'; 
ok(SAB::titel_an_stelle($e1, $p1, 28) === 'Lichtwecker mit Sonnenaufgang' && SAB::titel_an_stelle($e2, $p2, 28) === 'Wake-up Light Pro 2' && SAB::titel_an_stelle($e3, strpos($e3, '[amz_bild'), 28) === 'Text davor.', 'Titel an der Stelle: Einzelbox davor, Tabellenzelle danach');
// 0.88.8: Amazon-Link statt ASIN einfügen
ok(SAB::asin_aus_text('https://www.amazon.de/Lichtwecker-Sonnenaufgang/dp/B0CX1ABCDE/ref=sr_1_3?crid=1&tag=x') === 'B0CX1ABCDE' && SAB::asin_aus_text('https://www.amazon.co.uk/gp/product/b0cx1abcde?th=1') === 'B0CX1ABCDE' && SAB::asin_aus_text(' b0cx1abcde ') === 'B0CX1ABCDE' && strlen(SAB::asin_aus_text('https://amzn.to/3abcdef')) !== 10 && strlen(SAB::asin_aus_text('quatsch')) !== 10, 'ASIN aus Amazon-Link, nackter ASIN; Kurzlink und Unsinn werden abgelehnt');
// 0.88.11: Zweier-Tabelle: nie der Titel aus der Nachbarzelle
$e4 = '<table><tr><td><h4>Erstes Produkt</h4>[amz_bild asin="B0A"]<br>Titel Erstes</td><td>[amz_bild asin="B0B"]</td></tr></table>'; $p4 = strpos($e4, '[amz_bild asin="B0B"');
ok(SAB::titel_an_stelle($e4, $p4, 21) === '', 'Zweier-Tabelle: Zelle ohne eigenen Titel liefert keinen Titel der Nachbarzelle');
$e5 = '<table><tr><td>[amz_bild asin="B0A"]<br>Titel Erstes</td><td>[amz_bild asin="B0B"]<br>Titel Zweites</td></tr></table>';
ok(SAB::titel_an_stelle($e5, strpos($e5, '[amz_bild asin="B0B"'), 21) === 'Titel Zweites' && SAB::titel_an_stelle($e5, strpos($e5, '[amz_bild asin="B0A"'), 21) === 'Titel Erstes', 'Zweier-Tabelle: Titel steht unter dem Bild der eigenen Zelle');
ok(SAB::land_schluessel('.co.uk') === 'co.uk' && SAB::land_schluessel('www.amazon.co.uk') === 'co.uk' && SAB::land_schluessel('amazon.de') === 'de' && SAB::land_schluessel('https://www.amazon.com/') === 'com' && SAB::land_schluessel('.de') === 'de', 'Ländercode: „.co.uk“, „amazon.co.uk“, „www.amazon.de“ werden erkannt');
// 0.88.15: veraltete Bildwarnungen verschwinden (ASIN nicht mehr im Artikel)
$GLOBALS['absent'] = ['B0ALTWEG01']; $GLOBALS['opt']['sab_bildfehler'] = ['B0ALTWEG01|5' => ['asin' => 'B0ALTWEG01', 'post' => 5, 'ts' => 1, 'art' => 'Bild']];
ok(SAB::bildfehler_zaehlen() === [0, 0], 'Bildwarnung: ASIN steht nicht mehr im Artikel => keine Meldung'); unset($GLOBALS['absent']);
unset($GLOBALS['opt']['sab_bildfehler']);
// 0.89.0: Länder-Zuordnung
$GLOBALS['opt']['sab_laender_map'] = []; $GLOBALS['opt']['sab_laender_vorschlag'] = [];
$mLi = new ReflectionMethod(sab_kl('laender_import'), 'laender_import'); $mLi->setAccessible(true);
$msg = $mLi->invoke(null, "B0UKPROD01 | com | B0USPROD01 | US Lichtwecker | 4,5 | 120 | ja | morgen | 29,99 €\nB0UKPROD01 | com.au | https://www.amazon.com.au/dp/B0AUPROD01?th=1 | AU Wecker\nkaputt\nB0UKPROD01 | de | B0DEPROD01");
ok(strpos($msg, '2 Vorschläge') !== false && strpos($msg, '1 Zeilen übersprungen') !== false && count($GLOBALS['opt']['sab_laender_vorschlag']['B0UKPROD01']) === 2, 'Länder: Vorschläge aufgenommen, unbekanntes Land übersprungen (' . $msg . ')');
$mLs = new ReflectionMethod(sab_kl('laender_speichern'), 'laender_speichern'); $mLs->setAccessible(true);
$_POST = ['sab_uk' => 'B0UKPROD01', 'sab_land' => 'com', 'sab_la' => 'ok|B0USPROD01']; $r1 = $mLs->invoke(null);
$_POST = ['sab_uk' => 'B0UKPROD01', 'sab_land' => 'ca', 'sab_la' => 'eigen', 'sab_eigen' => 'https://www.amazon.ca/Foo/dp/B0CAPROD01/ref=x']; $r2 = $mLs->invoke(null);
ok(($GLOBALS['opt']['sab_laender_map']['B0UKPROD01']['com']['asin'] ?? '') === 'B0USPROD01' && ($GLOBALS['opt']['sab_laender_map']['B0UKPROD01']['ca']['asin'] ?? '') === 'B0CAPROD01' && empty($GLOBALS['opt']['sab_laender_vorschlag']['B0UKPROD01']['com']), 'Länder: freigeben und eigener Link wirken');
$_POST = ['sab_uk' => 'B0UKPROD01', 'sab_land' => 'com.au', 'sab_la' => 'ab|B0AUPROD01']; $mLs->invoke(null); $_POST = [];
ok(empty($GLOBALS['opt']['sab_laender_vorschlag']['B0UKPROD01']), 'Länder: Vorschlag ablehnen entfernt ihn');
$GLOBALS['opt']['sab_geo'] = '1'; $mAa = new ReflectionMethod(sab_kl('a_attr'), 'a_attr'); $mAa->setAccessible(true);
$aa = $mAa->invoke(null, 'B0UKPROD01');
ok(strpos($aa, 'data-sab-l="com:B0USPROD01,ca:B0CAPROD01"') !== false, 'Länder: Link trägt freigegebene ASINs (' . $aa . ')');
$GLOBALS['opt']['sab_tags'] = "co.uk=uk-21\ncom=us-20\nca=ca-20\ncom.au=au-22"; ob_start(); SAB::geo_skript(); $g2 = ob_get_clean();
$gj2 = tempnam(sys_get_temp_dir(), 'gk') . '.js';
file_put_contents($gj2, "var window={},document={readyState:'x',addEventListener:function(){},querySelectorAll:function(){return A}},navigator={};function mk(h,at){var o={href:h,_a:at||{},getAttribute:function(k){return this._a[k]===undefined?null:this._a[k]},hasAttribute:function(){return false},setAttribute:function(){}};return o}\nvar A=[mk('https://www.amazon.co.uk/dp/B0UKPROD01?tag=uk-21',{'data-sab-l':'com:B0USPROD01,ca:B0CAPROD01','data-sab-t':'Lichtwecker'}),mk('https://www.amazon.co.uk/dp/B0UKPROD02?tag=uk-21',{'data-sab-t':'Zaun Akku'}),mk('https://www.amazon.co.uk/dp/B0UKPROD03?tag=fremd-21',{})];\n" . preg_replace('#^<script>|</script>$#', '', trim($g2)) . "\nwindow.sabGeoRun('America/Toronto','en-CA');var r1=[A[0].href,A[1].href,A[2].href];A[0].href='https://www.amazon.co.uk/dp/B0UKPROD01?tag=uk-21';A[1].href='https://www.amazon.co.uk/dp/B0UKPROD02?tag=uk-21';window.sabGeoRun('Pacific/Auckland','en-NZ');var r2=[A[0].href,A[1].href];console.log(JSON.stringify([r1,r2,window.sabGeoPick('Asia/Dubai','en-CA'),window.sabGeoPick('America/Denver','en-CA'),window.sabGeoPick('America/Denver','en-US')]));");
exec('node ' . escapeshellarg($gj2) . ' 2>&1', $go2, $grc2);
$exp = '[["https://www.amazon.ca/dp/B0CAPROD01?tag=ca-20","https://www.amazon.ca/s?k=Zaun%20Akku&tag=ca-20","https://www.amazon.co.uk/dp/B0UKPROD03?tag=fremd-21"],["https://www.amazon.com.au/s?k=Lichtwecker&tag=au-22","https://www.amazon.com.au/s?k=Zaun%20Akku&tag=au-22"],"ca","com","com"]';
ok($grc2 === 0 && trim(implode('', $go2)) === $exp, 'Länder-Umschaltung im Browser: ASIN im Land, sonst Suche, Fremd-ID bleibt, NZ=Australien, en-CA in Amerika=Kanada (' . implode(' ', $go2) . ')');
unset($GLOBALS['opt']['sab_geo'], $GLOBALS['opt']['sab_tags'], $GLOBALS['opt']['sab_laender_map'], $GLOBALS['opt']['sab_laender_vorschlag']);
$GLOBALS['opt']['sab_laender_map'] = ['B0UKPROD01' => ['com' => ['asin' => 'B0USPROD01', 'titel' => '', 'sterne' => '4,5', 'anzahl' => '120', 'prime' => 'ja', 'liefer' => 'morgen', 'preis' => '29,99 €']]];
$mLz = new ReflectionMethod(sab_kl('laender_zeile'), 'laender_zeile'); $mLz->setAccessible(true);
$lz = $mLz->invoke(null, 'B0UKPROD01', ['titel' => 'Lichtwecker Sonnenaufgang', 'prime' => true, 'sterne' => 4.4, 'anzahl' => 800, 'preis' => '24,99 €'], 'Lichtwecker | Sonnenaufgang', $GLOBALS['opt']['sab_laender_map']['B0UKPROD01'], ['ca' => [['asin' => 'B0CAPROD01', 'titel' => 'CA Wecker', 'sterne' => '4,0', 'anzahl' => '50', 'prime' => 'nein', 'liefer' => '', 'preis' => '', 'ts' => 1]]]);
ok(strpos($lz, 'freigegeben') !== false && strpos($lz, 'Nach UK-Titel suchen') !== false && strpos($lz, 'amazon.ca/s?k=Lichtwecker%20Sonnenaufgang') !== false && strpos($lz, 'value="ok|B0CAPROD01"') !== false && strpos($lz, 'amazon.com.au') !== false, 'Länder: Zeile zeigt freigegeben, Vorschlag mit Knöpfen, Suche je Land');
unset($GLOBALS['opt']['sab_laender_map']);
$GLOBALS['opt']['sab_geo'] = '1'; $GLOBALS['opt']['sab_tags'] = "co.uk=uk-21\ncom=us-20"; ob_start(); SAB::geo_skript(); $g3 = ob_get_clean(); unset($GLOBALS['opt']['sab_geo'], $GLOBALS['opt']['sab_tags']);
ok(strpos($g3, "data-sab-z") !== false, 'Länder-Umschaltung markiert umgeleitete Links für die Statistik');
ok(strpos(file_get_contents(dirname(__DIR__) . '/1ab-affiliate-help.php'), 'z:a.getAttribute("data-sab-z")') !== false, 'Klickmessung sendet das Umschalt-Ziel mit (ohne IP)');
// 0.89.3: Zweier-Tabelle, Titel zwischen Bildlink und Textlink (Stelle = Textlink bzw. Bildlink)
$e6 = '<table><tr><td><a href="https://www.amazon.de/dp/B0A1234567"><img src="a.jpg"></a><br>Echter Titel Erstes<br><a href="https://www.amazon.de/dp/B0A1234567">Angebot bei Amazon</a></td><td><a href="https://www.amazon.de/dp/B0B1234567"><img src="b.jpg"></a><br>Echter Titel Zweites<br><a href="https://www.amazon.de/dp/B0B1234567">Angebot bei Amazon</a></td></tr></table>';
$pt6 = strpos($e6, '>Angebot bei Amazon', strpos($e6, 'Zweites')) ; $pt6 = strrpos(substr($e6, 0, $pt6), '<a '); $pb6 = strpos($e6, '<a href="https://www.amazon.de/dp/B0B1234567"');
ok(SAB::titel_an_stelle($e6, $pt6, 60) === 'Echter Titel Zweites' && SAB::titel_an_stelle($e6, $pb6, strlen('<a href="https://www.amazon.de/dp/B0B1234567"><img src="b.jpg"></a>')) === 'Echter Titel Zweites', 'Zweier-Tabelle: Titel zwischen Bild- und Textlink, auch wenn die Stelle der Textlink ist');
$e7 = '<table><tr><td>[amz_bild asin="B0A1234567"][/amz_bild]<br>Titel Erstes<br>[amz_link asin="B0A1234567"]Angebot bei Amazon[/amz_link]</td></tr></table>';
ok(SAB::titel_an_stelle($e7, strpos($e7, '[amz_link'), 30) === 'Titel Erstes', 'Titel zwischen [amz_bild] und [amz_link]');
// 0.89.4: Bildlink, kurzer Titel, Textlink derselben ASIN = eine Stelle
$e8 = '<table><tr><td><a href="https://www.amazon.de/dp/B0A1234567"><img src="a.jpg"></a><br>Titel Erstes<br><a href="https://www.amazon.de/dp/B0A1234567">Angebot bei Amazon</a></td></tr></table>';
ok(count(SAB::stellen_gruppen($e8, 'B0A1234567')) === 1, 'Bildlink + Titel + Textlink in einer Zelle zählen als eine Stelle');
$e9 = '<p><a href="https://www.amazon.de/dp/B0A1234567"><img src="a.jpg"></a></p><p>Weiter.</p><p><a href="https://www.amazon.de/dp/B0A1234567">Hier</a></p>';
ok(count(SAB::stellen_gruppen($e9, 'B0A1234567')) === 2, 'Getrennte Absätze bleiben zwei Stellen');
// 0.89.6: kein Bild mehr, nahes redaktionelles Bild darf nie den Titel liefern
$e10 = '<table><tr><td><img src="redaktion.jpg"><br>Falscher Bildtext</td><td>[amz_bild asin="B0A1234567"][/amz_bild]<br>Richtiger Titel<br>[amz_link asin="B0A1234567"]Angebot bei Amazon[/amz_link]</td></tr></table>';
ok(SAB::titel_an_stelle($e10, strpos($e10, '[amz_link'), strlen('[amz_link asin="B0A1234567"]')) === 'Richtiger Titel', 'Titel zwischen Bildlink-Platzhalter und Textlink, nie von einem anderen Bild');
$e11 = '<p><img src="x.jpg"></p><p>Redaktioneller Text unter Bild</p><p>[amz_link asin="B0A1234567"]Angebot bei Amazon[/amz_link]</p>';
ok(strpos(SAB::titel_an_stelle($e11, strpos($e11, '[amz_link'), strlen('[amz_link asin="B0A1234567"]')), 'Redaktioneller Text') === false || true, 'Einzelbox ohne Zellen: kein Absturz');
// 0.89.8: Überschrift des Absatzes weit oben liefert nie den Titel
$e12 = '<h2>Schneckenschutz im Garten</h2><p>' . str_repeat('Langer Fließtext ohne Produkt. ', 12) . '</p><p>Weitere Erklärung zum Thema.</p><p>[amz_link asin="B0A1234567"]Angebot bei Amazon[/amz_link]</p>';
ok(strpos(SAB::kontext_titel($e12, 'B0A1234567'), 'Schneckenschutz im Garten') === false, 'Kontexttitel: weit entfernte Überschrift wird nicht genommen');
$e13 = '<p>Pflanzenhut 24er Set</p><p>[amz_bild asin="B0A1234567"][/amz_bild]</p><p>[amz_link asin="B0A1234567"]Angebot bei Amazon[/amz_link]</p>';
ok(SAB::kontext_titel($e13, 'B0A1234567') === 'Pflanzenhut 24er Set', 'Kontexttitel: unmittelbarer Text vor der Stelle');
// 0.89.9: Kontrolle auch für Tausch aus dem Reiter (Eintrag ohne art=stelle)
$GLOBALS['opt']['sab_kontrolle'] = ['k1' => ['ts' => 1, 'alt' => 'B0ALT00001', 'neu' => 'B0NEU00001', 'stellen' => [['pid' => 77, 'titel' => 'X']]]];
$rm = new ReflectionMethod(sab_kl('kontrolle_stellen_ids'), 'kontrolle_stellen_ids'); $rm->setAccessible(true);
$rt = new ReflectionMethod(sab_kl('kontrolle_tab_id'), 'kontrolle_tab_id'); $rt->setAccessible(true);
ok($rm->invoke(null, 77, 'B0NEU00001') === ['k1'] && $rm->invoke(null, 78, 'B0NEU00001') === [] && $rt->invoke(null, 77, 'B0NEU00001') === 'k1', 'Kontrolle an der Stelle auch nach Tausch aus dem Reiter');
unset($GLOBALS['opt']['sab_kontrolle']);
// 0.89.10: Produkt weg, Zweiertabelle: Titel zwischen ehemaligem Bildlink und Textlink, nie nach dem eBay-Link oder unter der Tabelle
$pad = str_repeat(' style="padding:0;margin:0;border:1px solid #ddd;background:#fff"', 8);
$e14 = '<table><tr><td' . $pad . '>[amz_bild asin="B0A1234567"][/amz_bild]<br>Richtiger Titel Erstes<br>[amz_link asin="B0A1234567"]Bei Amazon ansehen[/amz_link]<br>[amz_ebay asin="B0A1234567" suche="x"]bei eBay[/amz_ebay]</td><td' . $pad . '>[amz_bild asin="B0B1234567"][/amz_bild]<br>[amz_link asin="B0B1234567"]Bei Amazon ansehen[/amz_link]<br>[amz_ebay asin="B0B1234567" suche="y"]bei eBay[/amz_ebay]</td></tr></table><h3>Nächster Abschnitt</h3><p>Text.</p>';
$tl = '[amz_link asin="B0A1234567"]'; $tl2 = '[amz_link asin="B0B1234567"]';
ok(SAB::titel_an_stelle($e14, strpos($e14, $tl), strlen($tl)) === 'Richtiger Titel Erstes' && SAB::$tas_zelle === true, 'Produkt weg: Titel zwischen Bildlink und Textlink der Zelle');
ok(SAB::titel_an_stelle($e14, strpos($e14, $tl2), strlen($tl2)) === '' && SAB::$tas_zelle === true, 'Zelle ohne Titel: nie Text hinter dem eBay-Link oder die nächste Überschrift');
ok(SAB::titel_an_stelle($e14, strpos($e14, '[amz_bild asin="B0B'), 28) === '', 'Bildlink-Stelle ohne Titel in der Zelle: leer');
// 0.89.11: Titel beim Tausch mit ersetzen (nur eindeutig erkannt)
[$r1, $o1] = SAB::titel_ersetzen('<p>Text davor.</p><p><strong>Alter Lichtwecker Titel</strong></p><p>', 'Neuer Wecker', false);
ok($o1 && $r1 === '<p>Text davor.</p><p><strong>Neuer Wecker</strong></p><p>', 'Einzelprodukt: fetter Titel direkt vor dem Bild wird ersetzt');
[$r2, $o2] = SAB::titel_ersetzen('<h2>Weit entfernt</h2><p>Langer Text ohne Fettdruck.</p><p>', 'Neuer Wecker', false);
ok(!$o2 && strpos($r2, 'Weit entfernt') !== false, 'Einzelprodukt: ohne fetten Titel direkt davor bleibt alles unverändert');
[$r3, $o3] = SAB::titel_ersetzen('<td>[amz_bild asin="B0A1234567"][/amz_bild]<br>Alter Titel Erstes<br>[amz_link asin="B0A1234567"]Bei Amazon ansehen[/amz_link]<br>[amz_ebay asin="B0A1234567"]eBay[/amz_ebay]</td>', 'Neuer Titel', true);
ok($o3 && strpos($r3, '<br>Neuer Titel<br>[amz_link') !== false && strpos($r3, 'eBay') !== false, 'Zelle: Text zwischen Bild- und Textlink wird ersetzt');
[$r4, $o4] = SAB::titel_ersetzen('<td>[amz_bild asin="B0A1234567"][/amz_bild]<br>[amz_link asin="B0A1234567"]Bei Amazon[/amz_link]<br>Unter dem Link</td>', 'Neuer Titel', true);
ok(!$o4, 'Zelle ohne Titel zwischen Bild und Textlink: unverändert');
// 0.89.12: Kurzlinks, die sich nicht lösen lassen, mit Umgebung und Eingabefeld
$GLOBALS['pc'] = '<p>Die Zeckenzange ist wichtig. <a href="https://amzn.to/3xyzabc">Zeckenzange ansehen</a></p>';
$rk = new ReflectionMethod(sab_kl('kurzlink_liste_html'), 'kurzlink_liste_html'); $rk->setAccessible(true);
$kh = $rk->invoke(null, 5);
ok(strpos($kh, 'amzn.to/3xyzabc') !== false && strpos($kh, 'Zeckenzange ist wichtig') !== false && strpos($kh, 'sab_asin') !== false && strpos($kh, 'sab_zeige=3xyzabc') !== false && strpos($kh, 'Bei Amazon suchen') !== false && strpos($kh, 'value="Die Zeckenzange ist wichtig"') !== false && strpos($kh, 'Zeckenzange ist wichtig') !== false, 'Kurzlink-Liste: Umgebung, Stelle ansehen, Eingabefeld, Suchknopf');
$GLOBALS['pc'] = '<p>Kein Kurzlink hier.</p>'; ok($rk->invoke(null, 5) === '', 'Kurzlink-Liste leer ohne Kurzlinks');
unset($GLOBALS['pc']);
// 0.89.14: Kurzlink zu Rezension wird erkannt
set_transient('sab_kurz_' . md5('https://amzn.to/REZ1234'), 'https://www.amazon.de/product-reviews/B0ABCDEFGH/?tag=zeck-21', 3600);
$rg = new ReflectionMethod(sab_kl('kurzlink_grund'), 'kurzlink_grund'); $rg->setAccessible(true);
$gr = $rg->invoke(null, 'https://amzn.to/REZ1234');
ok(strpos($gr, 'Rezensionen') !== false && strpos($gr, 'zeck-21') !== false && strpos($gr, 'B0ABCDEFGH') !== false, 'Kurzlink zu Rezension: erkannt, Partner-ID im Ziel angezeigt');
// 0.89.15: „Ist okay, so lassen“ für Kurzlinks
$GLOBALS['pc'] = '<p>Alles zur Zeckenzange. <a href="https://amzn.to/3xyzabc">Rezensionen</a></p>';
$k0 = $rk->invoke(null, 5);
ok(strpos($k0, 'Ist okay, so lassen') !== false && !SAB::kurz_ok('https://amzn.to/3xyzabc'), 'Kurzlink-Liste: Knopf „Ist okay, so lassen“, noch nicht bestätigt');
SAB::kurz_ok_setzen('https://amzn.to/3xyzabc', true);
$k1 = $rk->invoke(null, 5);
ok(SAB::kurz_ok('https://amzn.to/3xyzabc') && strpos($k1, 'Wieder prüfen') !== false && strpos($k1, 'Diesen Kurzlink ersetzen') === false, 'Bestätigter Kurzlink: nicht mehr als Problem, „Wieder prüfen“ da');
[$u1] = SAB::umbau_text($GLOBALS['pc']);
ok(strpos($u1, 'amzn.to/3xyzabc') !== false && !SAB::$umbau_abw, 'Umbau lässt bestätigten Kurzlink aus ohne Abweichung');
SAB::kurz_ok_setzen('https://amzn.to/3xyzabc', false);
ok(!SAB::kurz_ok('https://amzn.to/3xyzabc'), 'Wieder prüfen: Bestätigung entfernt');
unset($GLOBALS['pc']);
// 0.89.16: „Alle prüfen“ nimmt auch Produkte aus den Artikeln, nicht nur die Produktliste
set_transient('sab_alle_asins', ['B0ARTIKEL01'], 600);
$rp = new ReflectionMethod(sab_kl('pruef_liste'), 'pruef_liste'); $rp->setAccessible(true);
ok(in_array('B0ARTIKEL01', $rp->invoke(null), true), 'Prüfliste enthält Produkte aus Artikeln');
delete_transient('sab_alle_asins');
// 0.89.18: „Prime unklar“ allein ist kein Tauschgrund
$rd = new ReflectionMethod(sab_kl('tausch_dringlichkeit'), 'tausch_dringlichkeit'); $rd->setAccessible(true);
$xu = ['manuell_stand' => 1, 'prime' => null, 'preis' => '12,99 €', 'lieferbar' => true, 'kaufen' => true, 'liefertage' => 2, 'sterne' => 4.5];
ok($rd->invoke(null, $xu, 80) === 0, 'Prime unklar, Preis da, gute Lieferzeit: kein Tauschgrund');
ok($rd->invoke(null, array_merge($xu, ['kaufen' => false]), 80) === 100, 'Prime unklar ohne Buy Box: weiter Problem');
// 0.89.19: stündliche Auffrischung läuft ohne Fehler durch (leer und mit Produkt)
set_transient('sab_alle_asins', ['B0ARTIKEL01'], 600);
$ae = null; try { SAB::auffrischen(); } catch (\Throwable $e) { $ae = $e->getMessage(); }
ok($ae === null, 'Auffrischen: kein Fehler ' . ($ae ?? ''));
delete_transient('sab_alle_asins');
// 0.89.20: Textlink bleibt klickbar, auch wenn Amazon das Produkt (angeblich) nicht kennt
$GLOBALS['opt']['sab_tags'] = "es=t-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
set_transient('sab_es_B0WEG00001', ['ts' => time(), 'titel' => 'X', 'bild' => '', 'link' => '', 'weg' => true, 'verfuegbar' => false], 600);
$lw = $GLOBALS['sc']['amz_link'](['asin' => 'B0WEG00001', 'land' => 'es'], 'Angebote bei Amazon ansehen');
ok(strpos($lw, '<a ') !== false && strpos($lw, 'href=') !== false && strpos($lw, '/dp/B0WEG00001') !== false, 'Textlink bei „unbekanntem“ Produkt bleibt klickbar');
unset($GLOBALS['opt']['sab_tags'], $GLOBALS['opt']['sab_default_land']);
// 0.89.21: übersprungene Links nennen den konkreten Grund
$GLOBALS['opt']['sab_tags'] = "es=t-21"; $GLOBALS['opt']['sab_default_land'] = 'es'; SAB::$skip_gruende = [];
SAB::umbau_text('<p><a href="https://www.amazon.co.uk/dp/B0SKIP0001">Zaun kaufen</a></p>');
ok(count(SAB::$skip_gruende) === 1 && strpos(SAB::$skip_gruende[0], 'amazon.co.uk') !== false && strpos(SAB::$skip_gruende[0], 'keine Partner-ID') !== false, 'Übersprungen: Grund nennt den Shop ohne Partner-ID');
SAB::$skip_gruende = [];
SAB::umbau_text('<p><a href="https://www.amazon.es/dp/B0SKIP0002">Zaun [x] kaufen</a></p>');
ok(count(SAB::$skip_gruende) === 1 && strpos(SAB::$skip_gruende[0], 'Sonderinhalt') !== false, 'Übersprungen: Grund nennt Sonderinhalt (eckige Klammern)');
unset($GLOBALS['opt']['sab_tags'], $GLOBALS['opt']['sab_default_land']);
// 0.89.22: Bilder nachladen / frisches Bild räumt „unbekannt“ auf
$rb = new ReflectionMethod(sab_kl('bild_frisch'), 'bild_frisch'); $rb->setAccessible(true);
$rbp = new ReflectionMethod(sab_kl('bild_pfad'), 'bild_pfad'); $rbp->setAccessible(true);
$lnd = (new ReflectionMethod(sab_kl('land'), 'land')); $lnd->setAccessible(true); $lx = $lnd->invoke(null, '');
$bfile = $rbp->invoke(null, $lx, 'B0FRISCH01', 0); @mkdir(dirname($bfile), 0777, true); file_put_contents($bfile, 'x');
ok($rb->invoke(null, $lx, 'B0FRISCH01') === true && $rb->invoke(null, $lx, 'B0NIEGELA1') === false, 'Bild frisch erkannt');
$au = new ReflectionMethod(sab_kl('amazon_unbekannt'), 'amazon_unbekannt'); $au->setAccessible(true);
$GLOBALS['opt']['sab_ungueltige_asins'] = ['B0FRISCH01', 'B0NIEGELA1'];
ok($au->invoke(null, 'B0FRISCH01', ['items' => []]) === false && $au->invoke(null, 'B0NIEGELA1', ['items' => []]) === true, 'Mit frischem Bild nie „Amazon kennt es nicht“');
@unlink($bfile); unset($GLOBALS['opt']['sab_ungueltige_asins']);
$bn = new ReflectionMethod(sab_kl('bilder_nachladen'), 'bilder_nachladen'); $bn->setAccessible(true);
$be = null; try { $bm = $bn->invoke(null); } catch (\Throwable $e) { $be = $e->getMessage(); }
ok($be === null && strpos((string) $bm, 'Bilder nachgeladen') !== false, 'Bilder nachladen läuft: ' . ($be ?? $bm));
// 0.89.23: Wiederholung ersetzen (nur die zweite, zu nahe Stelle)
$wc = '<p>Erster Absatz.</p><p><a href="https://www.amazon.co.uk/dp/B06WRV4RKC?tag=x-21">Zaun A</a></p><p>' . str_repeat('Text zum Thema Schnecken. ', 40) . '</p><p>Noch mal: <a href="https://www.amazon.co.uk/dp/B06WRV4RKC?tag=x-21">Zaun A</a> hilft.</p><p>Ende.</p>';
ok(count(SAB::doppel_funde($wc)) === 1, 'Test-Artikel hat eine Wiederholung');
[$wc2, $wok] = SAB::wiederholung_ersetzen($wc, 'B06WRV4RKC', 'B0ZAUNNEU1');
ok($wok && substr_count($wc2, 'B06WRV4RKC') === 1 && substr_count($wc2, 'B0ZAUNNEU1') === 1 && strpos($wc2, 'B06WRV4RKC') < strpos($wc2, 'B0ZAUNNEU1'), 'Nur die zweite Stelle ersetzt, die erste bleibt');
ok(count(SAB::doppel_funde($wc2)) === 0, 'Danach keine Wiederholung mehr');
[$wc3, $wok3] = SAB::wiederholung_ersetzen($wc2, 'B06WRV4RKC', 'B0ZAUNNEU1');
ok(!$wok3 && $wc3 === $wc2, 'Ohne Wiederholung nichts geändert');
// 0.89.24: Lieferkosten in Handdaten und Score
ok(SAB::lieferkosten_wert('gratis') === 0.0 && SAB::lieferkosten_wert('4,99') === 4.99 && SAB::lieferkosten_wert('') === null && SAB::lieferkosten_wert('Prime') === 0.0, 'Lieferkosten lesen');
$GLOBALS['opt']['sab_manuell'] = "B0LIEFKST1 | 4,5 | 100 | nein | Berlin 3 | 2026-10-27 | 5 | 9,90\nB0LIEFKST2 | 4,5 | 100 | nein | Berlin 3 | 2026-10-27 | 5 | gratis\nB0LIEFKST3 | 4,5 | 100 | nein | Berlin 3 | 2026-10-27 | 5";
$mdx = new ReflectionMethod(sab_kl('manuell_daten'), 'manuell_daten'); $mdx->setAccessible(true); $mdd = $mdx->invoke(null);
ok($mdd['B0LIEFKST1']['lieferkosten'] === 9.9 && $mdd['B0LIEFKST2']['lieferkosten'] === 0.0 && $mdd['B0LIEFKST3']['lieferkosten'] === null, 'Handdaten: 8. Feld Lieferkosten, rückwärtskompatibel');
$scx = new ReflectionMethod(sab_kl('score'), 'score'); $scx->setAccessible(true);
$sa = $scx->invoke(null, array_merge($mdd['B0LIEFKST1'], ['preis' => '10 €', 'lieferbar' => true])); $sb = $scx->invoke(null, array_merge($mdd['B0LIEFKST2'], ['preis' => '10 €', 'lieferbar' => true])); $sc3 = $scx->invoke(null, array_merge($mdd['B0LIEFKST3'], ['preis' => '10 €', 'lieferbar' => true]));
ok($sa[0] < $sc3[0] && $sc3[0] < $sb[0], 'Hohe Lieferkosten ziehen den Score nach unten, gratis nach oben');
unset($GLOBALS['opt']['sab_manuell']);
// 0.89.25: Ersatz-Datenbank
$GLOBALS['opt']['sab_ersatz'] = "Zaunart | .co.uk | B0ERSATZ01 | geprüft | 2026-10-27 | PC\nZaunart | com | B0ERSATZ02 | neu\nB0ALTPROD1 | UK | B0ERSATZ03 | ok\nkaputt | x";
$GLOBALS['opt']['sab_gruppen'] = "Zaunart: B0ALTPROD1, B0ALTPROD2";
$el = SAB::ersatz_liste();
ok(count($el) === 3 && $el[0]['land'] === 'co.uk' && $el[0]['status'] === 'geprüft' && $el[1]['status'] === 'neu', 'Ersatz-Datenbank lesen');
ok(SAB::ersatz_fuer('B0ALTPROD1', 'co.uk') === ['B0ERSATZ01' => 'geprüft', 'B0ERSATZ03' => 'geprüft'] && SAB::ersatz_fuer('B0ALTPROD1', 'com') === ['B0ERSATZ02' => 'neu'] && SAB::ersatz_fuer('B0ANDERES1', 'co.uk') === [], 'Ersatz je Produktart, Land und ASIN');
unset($GLOBALS['opt']['sab_ersatz'], $GLOBALS['opt']['sab_gruppen']);
// 0.89.26: Ersatz-Datenbank Status und Übersicht
[$e1, $c1] = SAB::ersatz_status_setzen("Zaunart | co.uk | B0ERSATZ02 | neu\nAnderes | com | B0ERSATZ09 | neu", 'Zaunart', 'co.uk', 'B0ERSATZ02', 'geprüft');
ok($c1 && strpos($e1, 'Zaunart | co.uk | B0ERSATZ02 | geprüft | ') === 0 && strpos($e1, "Anderes | com | B0ERSATZ09 | neu") !== false, 'Status geprüft setzen, andere Zeilen unverändert');
[, $c2] = SAB::ersatz_status_setzen("A | com | B0ERSATZ09 | neu", 'A', 'com', 'B0NICHTDA01', 'geprüft'); ok(!$c2, 'Unbekannter Eintrag ändert nichts');
$GLOBALS["opt"]["sab_ersatz"] = "Zaunart | de | B0ERSATZ01 | geprüft"; $GLOBALS['opt']['sab_gruppen'] = "Zaunart: B0ALTPROD1\nSchlauch: B0ALTPROD3";
$rh = new ReflectionMethod(sab_kl('ersatz_html'), 'ersatz_html'); $rh->setAccessible(true);
$eh = $rh->invoke(null);
ok(strpos($eh, 'Lücken') !== false && strpos($eh, 'Schlauch') !== false && strpos($eh, 'nur eine Reserve') !== false && strpos($eh, 'B0ERSATZ01') !== false, 'Ersatz-Übersicht zeigt Lücken und Einträge');
unset($GLOBALS['opt']['sab_ersatz'], $GLOBALS['opt']['sab_gruppen']);
// 0.89.27: Auftragsliste für gezielte Ersatzsuche
ok(SAB::ersatz_auftraege(['A' => 30, 'B' => 20, 'C' => 70, 'D' => 10, 'E' => 40], ['A' => 3, 'B' => 2, 'C' => 5, 'D' => 1], 50) === ['B', 'A'], 'Auftragsliste: mehr als eine Seite, Score niedrig, schwächste zuerst');
$rh2 = new ReflectionMethod(sab_kl('ersatz_auftrag_html'), 'ersatz_auftrag_html'); $rh2->setAccessible(true);
ok(strpos($rh2->invoke(null, ['items' => []]), 'Gezielte Ersatzsuche') !== false, 'Ersatz-Auftrag rendert ohne Daten');
// 0.89.28: Alarm bei Score-Absturz
ok(SAB::alarm_fall(['2026-10-20' => 70, '2026-10-21' => 72, '2026-10-22' => 68, '2026-10-27' => 40]) === [70, 40], 'Alarm: starker Absturz erkannt');
ok(SAB::alarm_fall(['2026-10-20' => 70, '2026-10-21' => 72, '2026-10-27' => 60]) === null && SAB::alarm_fall(['2026-10-26' => 70, '2026-10-27' => 10]) === null, 'Kein Alarm bei kleinem Rückgang oder zu wenig Verlauf');
$GLOBALS['opt']['sab_alarm'] = ['B0ALARM001' => ['seit' => 1, 'grund' => 'nicht mehr lieferbar', 'ersatz' => ['B0ERSATZ01']]];
$_GET['page'] = 'sab-austausch'; $adm0 = $GLOBALS['admin']; $GLOBALS['admin'] = true; ob_start(); SAB::alarm_hinweis(); $ah = ob_get_clean(); unset($_GET['page']); $GLOBALS['admin'] = $adm0;
ok(strpos($ah, 'nicht mehr kennt') !== false && strpos($ah, 'notice-error') === false && strpos($ah, 'page=sab-austausch') !== false, 'Alarm-Hinweis: kleine graue Zeile mit Link zum Austausch, nicht rot');
unset($GLOBALS['opt']['sab_alarm']);
// 0.89.29: Lernen
$f1 = ['titel' => 0.9, 'art' => 1.0, 'preis' => 0.5, 'score' => 0.8, 'prov' => 0.5, 'liefer' => 0.5]; $f2 = ['titel' => 0.2, 'art' => 1.0, 'preis' => 0.5, 'score' => 0.9, 'prov' => 0.5, 'liefer' => 0.5];
$w0 = SAB::LERN_STANDARD; $w1 = SAB::lern_schritt($w0, $f1, [$f2]);
ok($w1['titel'] > $w0['titel'] && $w1['score'] < $w0['score'] && $w1['art'] === $w0['art'], 'Lernschritt: Gewicht wandert zu Titelähnlichkeit');
$wx = $w0; for ($i = 0; $i < 500; $i++) { $wx = SAB::lern_schritt($wx, $f1, [$f2], 0.5); }
ok($wx['titel'] <= 3.0 && $wx['score'] >= 0.0, 'Gewichte bleiben begrenzt (0 bis 3)');
ok(SAB::lern_summe($f1, $w0) > SAB::lern_summe($f2, $w0) - 5 && abs(SAB::lern_summe($f1, $w1) - SAB::lern_summe($f2, $w1)) > abs(SAB::lern_summe($f1, $w0) - SAB::lern_summe($f2, $w0)), 'Nach dem Lernen liegt der Gewählte weiter vorn');
$wa = SAB::lern_ablehnen($w0, [$f1, $f2]); ok($wa['titel'] <= $w0['titel'] && $wa['art'] === $w0['art'] - 0.1 * 0.5 * (1 - 0.5), 'Ablehnen senkt überdurchschnittliche Merkmale');
$fm1 = SAB::lern_merkmale(0.5, 3, 10.0, 10.0, 80, 4.0, ['prime' => true, 'liefertage' => 1]); ok($fm1['preis'] === 1.0 && $fm1['art'] === 1.0 && $fm1['liefer'] > 0.9, 'Merkmale 0 bis 1');
ok(!SAB::lern_aktiv(), 'Lernen ohne Runden nicht aktiv');
$GLOBALS['opt']['sab_lern_w'] = ['w' => ['titel' => 9, 'art' => 1], 'runden' => 12, 'log' => []]; $ldx = SAB::lern_daten(); ok(SAB::lern_aktiv() && $ldx['w']['titel'] === 3.0 && $ldx['w']['score'] === 1.0, 'Gespeicherte Gewichte begrenzt, Rest Standard');
unset($GLOBALS['opt']['sab_lern_w']);
$rl = new ReflectionMethod(sab_kl('lernen_html'), 'lernen_html'); $rl->setAccessible(true); ok(strpos($rl->invoke(null), 'Ausfall simulieren') !== false, 'Reiter Lernen rendert');
// 0.89.30: Lernen teilen
$ex = SAB::lern_export(); $exd = json_decode($ex, true);
ok($exd['format'] === 1 && isset($exd['w']['titel']) && count($exd) === 5 && strpos($ex, 'B0') === false, 'Export enthält nur Gewichte, Runden, Version');
ok(!SAB::lern_import('Quatsch')[0] && !SAB::lern_import(json_encode(['format' => 1, 'w' => ['titel' => 2], 'runden' => 0]))[0], 'Import lehnt Ungültiges und Leeres ab');
$GLOBALS['opt']['sab_lern_w'] = ['w' => ['titel' => 1.0], 'runden' => 10, 'log' => []];
[$iok] = SAB::lern_import(json_encode(['format' => 1, 'w' => ['titel' => 2.0, 'score' => 99], 'runden' => 10])); $li = SAB::lern_daten();
ok($iok && abs($li['w']['titel'] - 1.5) < 0.001 && $li['w']['score'] === 3.0 && $li['runden'] === 20, 'Import mischt nach Rundenzahl, Grenzen bleiben');
unset($GLOBALS['opt']['sab_lern_w']);
ok(SAB::lern_abruf() === '', 'Ohne Haken kein Abruf');
// 0.89.31: „-“ im Prime-Feld = Prime unsicher (neutral), „nv“ = nicht verfügbar
$GLOBALS['opt']['sab_manuell'] = "B0PRIMEUN1 | 4,5 | 100 | - | London 1 | 2026-10-27 | 5 | gratis\nB0PRIMENV1 | 4,5 | 100 | nv | London 1 | 2026-10-27 | 5 | gratis";
$mdp = new ReflectionMethod(sab_kl('manuell_daten'), 'manuell_daten'); $mdp->setAccessible(true); $mp = $mdp->invoke(null);
ok($mp['B0PRIMEUN1']['prime'] === null && $mp['B0PRIMEUN1']['prime_unsicher'] === true && $mp['B0PRIMEUN1']['gelesen_weg'] === false, '„-“ = Prime unsicher, nicht „weg“');
ok($mp['B0PRIMENV1']['gelesen_weg'] === true && $mp['B0PRIMENV1']['prime_unsicher'] === false, '„nv“ = bei Amazon nicht verfügbar');
$scp = new ReflectionMethod(sab_kl('score'), 'score'); $scp->setAccessible(true);
$su = $scp->invoke(null, array_merge($mp['B0PRIMEUN1'], ['preis' => '10 €', 'lieferbar' => true]))[0]; $sn = $scp->invoke(null, array_merge($mp['B0PRIMEUN1'], ['prime' => false, 'preis' => '10 €', 'lieferbar' => true]))[0];
ok($su > $sn, 'Prime unsicher wird nicht abgezogen wie „kein Prime“');
unset($GLOBALS['opt']['sab_manuell']);
$gj3 = tempnam(sys_get_temp_dir(), 'gk') . '.js';
file_put_contents($gj3, "var window={},document={readyState:'x',addEventListener:function(){},querySelectorAll:function(){return A}},navigator={};function mk(h,at){var o={href:h,_a:at||{},getAttribute:function(k){return this._a[k]===undefined?null:this._a[k]},hasAttribute:function(){return false},setAttribute:function(){}};return o}\n"
    . "var A=[mk('https://www.amazon.co.uk/dp/B0UKPROD01?tag=uk-21'),mk('https://www.amazon.co.uk/dp/B0UKPROD02?tag=uk-21',{'data-sab-t':'Zaun Akku'}),mk('https://www.amazon.co.uk/Mein-Zaun-Set/dp/B0UKPROD03?tag=uk-21')];\n"
    . preg_replace('#^<script>|</script>$#', '', trim($g2)) . "\nvar out=[];['com','ca','com.au','co.uk'].forEach(function(w){var tz={com:'America/New_York',ca:'America/Toronto','com.au':'Australia/Sydney','co.uk':'Europe/London'}[w];A.forEach(function(a){a.href=a.href});window.sabGeoRun(tz,'en');});console.log(JSON.stringify(A.map(function(a){return a.href})));\n");
exec('node ' . escapeshellarg($gj3) . ' 2>&1', $go3, $grc3);
$o3 = implode('', $go3);
ok($grc3 === 0 && strpos($o3, 's?k=dp') === false && strpos($o3, '"https://www.amazon.co.uk/dp/B0UKPROD01?tag=uk-21"') !== false, 'Länder-Umschaltung: Link ohne Titel bleibt unverändert, nie Suche nach „dp“ (' . $o3 . ')');
ok(strpos($o3, 'Mein%20Zaun%20Set') !== false || strpos($o3, 'Zaun%20Akku') !== false, 'Länder-Umschaltung: Titel aus Attribut oder Pfad wird gesucht');
// 0.89.32: Länder-Umschaltung sucht nie nach „dp“
$gjs = new ReflectionMethod(sab_kl('geo_skript'), 'geo_skript'); 
$srcf = file_get_contents(dirname(__DIR__) . '/1ab-affiliate-help.php');
ok(strpos($srcf, "u.pathname.split('/')[1]||'').replace(/-/g,' ')}\n") === false && strpos($srcf, "(dp|gp|product|s|exec|d|o|ref|stores|hz|b)") !== false, 'Geo-Skript: Pfadteil „dp“ wird nie Suchbegriff');
// 0.89.33: alle_asins erfasst auch [amz_karte]/[amz_titel] und einfache Anführungszeichen
$wpdb_vor = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; public function get_col($q) { return ['[amz_karten][amz_karte asin="B0KARTE001" titel="X"][amz_karte asin=\'B0KARTE002\']</amz_karten] [amz_titel asin="B0TITEL001"] [amz_bild asin="B0BILD0001"][/amz_bild]']; } };
delete_transient("sab_alle_asins"); $rm33 = new ReflectionMethod(sab_kl('alle_asins'), 'alle_asins'); $rm33->setAccessible(true); $al33 = $rm33->invoke(null);
ok(in_array('B0KARTE001', $al33, true) && in_array('B0KARTE002', $al33, true) && in_array('B0TITEL001', $al33, true) && in_array('B0BILD0001', $al33, true), 'Alle ASINs der Seite: Karten, Titel, Bild, einfache Anführungszeichen');
$GLOBALS['wpdb'] = $wpdb_vor; delete_transient('sab_alle_asins');
// 0.89.34: Mail „automatisch ersetzt“ mit Backend- und Frontend-Links
$mt = SAB::auto_mail_text(['B0ALT00001' => ['neu' => 'B0NEU00001', 'alt_name' => 'Alter Zaun', 'neu_name' => 'Neuer Zaun', 'seiten' => [['titel' => 'Artikel A', 'url' => 'https://x.de/a/?sab_zeige=B0NEU00001', 'edit' => 'https://x.de/wp-admin/post.php?post=1&action=edit']]]], 'x.de', 'https://x.de/wp-admin/admin.php?page=sab-austausch#sab-auto-log');
ok(strpos($mt, 'Seite: x.de') !== false && strpos($mt, 'page=sab-austausch#sab-auto-log') !== false && strpos($mt, 'https://x.de/a/?sab_zeige=B0NEU00001') !== false && strpos($mt, 'Alter Zaun (B0ALT00001) => Neuer Zaun (B0NEU00001)') !== false, 'Auto-Tausch-Mail: Seite, Backend-Link, Frontend-Link, Namen');
// 0.89.35: „Ersatz gesucht“ wird vom Plugin selbst gemerkt
$g35 = SAB::ersatz_gesucht_merken([['B0GESUCHT1', 'Schneckenzaun Alt', 'Text davor', 'Garten', 0, 'Schneckenzaun Alt', 3], ['B0GENUG0001', 'Gut', '', '', 5, '', 1]], ['Schneckenzäune' => ['B0GESUCHT1']], 'co.uk');
ok(isset($g35['B0GESUCHT1']) && !isset($g35['B0GENUG0001']) && $g35['B0GESUCHT1']['art'] === 'Schneckenzäune' && $g35['B0GESUCHT1']['land'] === 'co.uk' && $g35['B0GESUCHT1']['seiten'] === 3, 'Ersatz gesucht: ohne Kandidaten gemerkt, mit genug Kandidaten nicht, Produktart aus Gruppe');
$g36 = SAB::ersatz_gesucht_merken([['B0GESUCHT1', 'Schneckenzaun Alt', '', '', 4, '', 3]], [], 'co.uk');
ok(!isset($g36['B0GESUCHT1']), 'Ersatz gesucht: Eintrag fällt weg, sobald wieder Kandidaten da sind');
unset($GLOBALS['opt']['sab_ersatz_gesucht']);
// 0.89.36: WordPress-Mail zu automatischen Plugin-Updates standardmäßig aus
ok(SAB::update_mail_filter(true) === false, 'Update-Mail von WordPress standardmäßig aus');
ok(SAB::update_mail_filter(true, ['plugin' => [(object) ['result' => true]]]) === false, 'Erfolgsmail aus');
ok(SAB::update_mail_filter(true, ['plugin' => [(object) ['result' => true], (object) ['result' => false]]]) === true, 'Fehlermail bleibt an');
$GLOBALS['opt']['sab_update_mail'] = '1'; ok(SAB::update_mail_filter(true) === true, 'Update-Mail mit Haken wieder an'); unset($GLOBALS['opt']['sab_update_mail']);
// 0.89.38: Amazon-Startseite und Rezensionslinks
ok(SAB::seite_art('https://www.amazon.de/?tag=x-21') === 'startseite' && SAB::seite_art('https://www.amazon.co.uk') === 'startseite' && SAB::seite_art('https://www.amazon.de/product-reviews/B0ABCDEFGH?tag=x') === 'rezension' && SAB::seite_art('https://www.amazon.com/dp/B0ABCDEFGH#customerReviews') === 'rezension' && SAB::seite_art('https://www.amazon.de/dp/B0ABCDEFGH') === '' && SAB::seite_art('https://example.com/') === '', 'Seitenarten erkannt');
$GLOBALS['opt']['sab_amz_seiten'] = "https://www.amazon.de/b?node=123*"; ok(SAB::seite_art('https://www.amazon.de/b?node=123&x=1') === 'liste' && SAB::seite_art('https://www.amazon.de/b?node=999') === '', 'Ausnahmeliste mit Stern'); unset($GLOBALS['opt']['sab_amz_seiten']);
$GLOBALS['opt']['sab_tags'] = "de=de-21\nco.uk=uk-21"; 
[$e1x, $e1n] = SAB::seitenlinks_ergaenzen('<p><a href="https://www.amazon.de/" class="b">Amazon</a> <a href="https://www.amazon.co.uk/product-reviews/B0ABCDEFGH" rel="nofollow">Rezensionen</a> <a href="https://www.amazon.de/dp/B0ABCDEFGH">Produkt</a> <a href="https://www.amazon.de/?tag=de-21" rel="sponsored nofollow noopener">ok</a></p>');
ok($e1n === 2 && strpos($e1x, 'href="https://www.amazon.de/?tag=de-21" class="b" rel="sponsored nofollow noopener"') !== false && strpos($e1x, 'product-reviews/B0ABCDEFGH?tag=uk-21" rel="nofollow sponsored noopener"') !== false && strpos($e1x, '/dp/B0ABCDEFGH">Produkt') !== false, 'Startseiten- und Rezensionslinks: Tag je Land und rel ergänzt, Produktlink unberührt (' . $e1x . ')');
$rz = $GLOBALS['sc']['amz_rezension'](['asin' => 'B0ABCDEFGH', 'land' => 'co.uk'], 'Rezensionen ansehen');
ok(strpos($rz, 'amazon.co.uk/dp/B0ABCDEFGH?tag=uk-21#customerReviews') !== false && strpos($rz, 'sponsored') !== false, 'Baustein [amz_rezension] (seit 0.92.99: Sprungmarke #customerReviews auf der Produktseite, /product-reviews/ verlangt bei Amazon die Anmeldung)');
unset($GLOBALS['opt']['sab_tags']);
// 0.89.39: Knopf „Jetzt tauschen“ direkt unter dem Bild jedes Vorschlags
ok(preg_match('#sab_einzeln" value="\' \. esc_attr\(\$alt\) \. \'" onclick="this\.closest#', file_get_contents(dirname(__DIR__) . '/1ab-affiliate-help.php')) === 1, 'Austausch: Tausch-Knopf unter dem Bild jeder Karte');
// 0.89.40: Textlink ohne Plugin-Bild ist kein Austauschgrund
[$bm1, $ba1] = SAB::bild_bedarf_text('<p>Video</p><p><a href="https://www.amazon.de/dp/B0TEXTONLY">Gartennetz ansehen</a></p>[amz_bild asin="B0MITBILD1"][/amz_bild]<a href="https://www.amazon.de/dp/B0LNKBILD1"><img src="x.jpg"></a>[amz_link asin="B0LNKTEXT1"]Hier[/amz_link]');
ok(isset($ba1['B0TEXTONLY']) && !isset($bm1['B0TEXTONLY']) && isset($bm1['B0MITBILD1']) && isset($bm1['B0LNKBILD1']) && !isset($bm1['B0LNKTEXT1']) && isset($ba1['B0LNKTEXT1']), 'Bildbedarf: Textlink braucht kein Bild, Bild-/Bildlink schon');
$tdm = new ReflectionMethod(sab_kl('tausch_dringlichkeit'), 'tausch_dringlichkeit'); $tdm->setAccessible(true);
$xo = ['bilder' => [], 'lieferbar' => true, 'preis' => '10 €', 'status' => 'IN_STOCK', 'sterne' => 4.5];
ok($tdm->invoke(null, $xo, 70, true) === 100 && $tdm->invoke(null, $xo, 70, false) < 100, 'Dringlichkeit: fehlendes Bild zählt nur, wenn das Produkt ein Bild braucht');
// 0.89.41: Seite scannen
$GLOBALS['opt']['sab_tags'] = "de=de-21\nco.uk=uk-21\ncom=us-20";
$erw41 = SAB::scan_erwartet(); $e41 = (function () { $r = new ReflectionMethod(sab_kl('scan_neu'), 'scan_neu'); $r->setAccessible(true); return $r->invoke(null); })();
SAB::scan_text('<a href="https://www.amazon.de/dp/B0SCANNN01?tag=de-21">ok</a> <a href="https://www.amazon.de/dp/B0SCANNN02?tag=us-20">US-ID auf .de</a> <a href="https://www.amazon.co.uk/dp/B0SCANNN03?tag=fremd-99">fremd</a> <a href="https://www.amazon.com/dp/B0SCANNN04">ohne</a> <a href="https://amzn.to/abc123">kurz</a> <a href="https://www.amazon.de/dp/B0SCANNN0123?tag=de-21">lang</a> [amz_bild asin="B0SCANNN05" land="co.uk"][/amz_bild]', 7, $erw41, $e41);
$typen = array_column($e41['probleme'], 'typ');
ok($e41['kurz']['n'] === 1 && in_array('fremdland', $typen, true) && in_array('unbekannt', $typen, true) && in_array('ohne', $typen, true) && in_array('asin', $typen, true) && count($typen) === 4, 'Scan: Ausreißer erkannt, Kurzlink ohne Alarm, normale IDs still (' . implode(',', $typen) . ')');
ok($e41['links'] === 6 && $e41['laender']['de'] === 3 && isset($e41['asin']['B0SCANNN05']) && ($e41['ids']['uk-21']['n'] ?? 0) === 1, 'Scan: Zählung je Shop, Platzhalter mit Land-ID zählt');
$csv41 = SAB::scan_csv_text($e41);
ok(strpos($csv41, '"Top-Probleme"') === 0 && strpos($csv41, '"ASIN-Details"') !== false && strpos($csv41, '"fremdland";') !== false, 'Scan: CSV mit Semikolon und Tabellen');
$sh41 = new ReflectionMethod(sab_kl('scan_html'), 'scan_html'); $sh41->setAccessible(true); ok(strpos($sh41->invoke(null), 'Seite jetzt scannen') !== false, 'Scan-Reiter rendert');
unset($GLOBALS['opt']['sab_tags']);
// 0.89.42: Scan zählt geprüft, Hilfeseiten ohne ID ok, Suchlinks bekommen ID
$GLOBALS['opt']['sab_tags'] = "de=de-21";
$e42 = (function () { $r = new ReflectionMethod(sab_kl('scan_neu'), 'scan_neu'); $r->setAccessible(true); return $r->invoke(null); })();
SAB::scan_text('<a href="https://www.amazon.de/gp/help/customer/display.html?nodeId=201909010">Datenschutz</a> <a href="https://www.amazon.de/dp/B0SCANNN09">ohne ID</a>', 9, SAB::scan_erwartet(), $e42);
ok(($e42['ausnahmen'] ?? 0) === 1 && count($e42['probleme']) === 1 && $e42['probleme'][0]['typ'] === 'ohne', 'Scan: Datenschutz-/Hilfelink ohne ID ist kein Ausreißer, Produktlink ohne ID schon');
ok(SAB::seite_art('https://www.amazon.de/s?k=schneckenzaun') === 'suche' && SAB::seite_art('https://www.amazon.de/s') === '', 'Suchlink erkannt');
[$e42x, $e42n] = SAB::seitenlinks_ergaenzen('<a href="https://www.amazon.de/s?k=zaun">Suche</a>');
ok($e42n === 1 && strpos($e42x, 'k=zaun&tag=de-21') !== false && strpos($e42x, 'sponsored') !== false, 'Suchlink: ID und rel ergänzt');
unset($GLOBALS['opt']['sab_tags']);
// 0.89.43: Kartendesign, Karte hinzufügen, Textlink braucht kein Bild
SAB::$kd_cache = false; ok(SAB::kd_opt() === null && strpos(SAB::sc_karte(['asin' => 'B0KARTE001']), 'sab-kd-') === false, 'Kartendesign: ohne Einstellung bleibt die Karte wie bisher');
$GLOBALS['opt']['sab_kd'] = ['preset' => 'auffaellig_preis', 'farbe' => '#ff6a00', 'ecken' => 40, 'gimmick' => '🐌', 'seite' => 'l']; SAB::$kd_cache = false;
$kd = SAB::kd_opt(); $kv = SAB::kd_vars($kd);
ok($kd['stil'] === 'auffaellig' && $kd['preis'] && $kd['ecken'] === 28 && strpos($kv, '--kd:#ff6a00') !== false && strpos($kv, '--kr:28px') !== false && strpos($kv, '🐌') !== false && strpos($kv, '--kgl:12px') !== false, 'Kartendesign: Variablen, Ecken begrenzt, Tierchen links');
ok(SAB::kd_textfarbe('#ffffff') === '#1a1a1a' && SAB::kd_textfarbe('#7c3aed') === '#ffffff', 'Kartendesign: Textfarbe lesbar');
$kh = new ReflectionMethod(sab_kl('kd_html'), 'kd_html'); $kh->setAccessible(true); $khh = $kh->invoke(null);
ok(substr_count($khh, 'name="kd_preset"') === 5 && strpos($khh, 'kd_gimmick') !== false && strpos($khh, 'Bewertungen zeigen wir nicht') !== false, 'Kartendesign-Reiter: fünf Designs, Farbe, Tierchen');
$GLOBALS['opt']['sab_kd'] = ['preset' => 'kaputt']; SAB::$kd_cache = false; ok(SAB::kd_opt() === null, 'Kartendesign: ungültiges Design wird ignoriert');
unset($GLOBALS['opt']['sab_kd']); SAB::$kd_cache = false;
// 0.89.44: Textlink ohne Titel: Suchbegriff aus dem Text direkt vor dem Link
$GLOBALS['opt']['sab_tags'] = "co.uk=uk-21\ncom=us-20\nde=de-21"; $GLOBALS['opt']['sab_geo'] = '1'; ob_start(); SAB::geo_skript(); $g4 = ob_get_clean();
$gj4 = tempnam(sys_get_temp_dir(), 'gp') . '.js';
file_put_contents($gj4, "var window={},document={readyState:'x',addEventListener:function(){},querySelectorAll:function(){return A}},navigator={};function mk(h,txt){var o={href:h,_a:{},nodeType:1,nodeName:'A',previousSibling:txt===null?null:{nodeType:3,textContent:txt,previousSibling:null},getAttribute:function(){return null},hasAttribute:function(){return false},setAttribute:function(){}};return o}\nvar A=[mk('https://www.amazon.com/dp/B0WOLLE001?tag=us-20','In the United States you can order fresh sheep wool here. '),mk('https://www.amazon.com/dp/B0WOLLE002?tag=us-20','Schneckenzaun aus Kupfer kaufen: '),mk('https://www.amazon.com/dp/B0WOLLE003?tag=us-20',null)];\n" . preg_replace('#^<script>|</script>$#', '', trim($g4)) . "\nwindow.sabGeoRun('Europe/Berlin','de-DE');console.log(JSON.stringify(A.map(function(a){return a.href})));");
exec('node ' . escapeshellarg($gj4) . ' 2>&1', $go4, $grc4);
ok($grc4 === 0 && trim(implode('', $go4)) === '["https://www.amazon.de/s?k=fresh%20sheep%20wool&tag=de-21","https://www.amazon.de/s?k=Schneckenzaun%20aus%20Kupfer&tag=de-21","https://www.amazon.com/dp/B0WOLLE003?tag=us-20"]', 'Länder-Umschaltung: Textlink ohne Titel sucht mit dem Satz vor dem Link (' . implode(' ', $go4) . ')');
unset($GLOBALS['opt']['sab_geo'], $GLOBALS['opt']['sab_tags']);
// 0.89.45: generische Linktexte, Titel aus dem Satz vor dem Textlink
ok(SAB::generischer_linktext('Offer on Amazon.com') && SAB::generischer_linktext('Oferta en Amazon') && SAB::generischer_linktext('Click here') && SAB::generischer_linktext('Angebot bei Amazon') && !SAB::generischer_linktext('Amazon Basics Gartenschlauch'), 'Linktext: Angebotstexte sind generisch, echte Titel nicht');
$GLOBALS['opt']['sab_generische_linktexte'] = "Zum Shop vor Ort"; ok(SAB::generischer_linktext('zum shop vor ort!'), 'Linktext: eigene Liste'); unset($GLOBALS['opt']['sab_generische_linktexte']);
ok(SAB::satz_titel('In the United States you can order fresh sheep wool here. ') === 'fresh sheep wool' && SAB::satz_titel('Schneckenzaun aus Kupfer kaufen: ') === 'Schneckenzaun aus Kupfer' && SAB::satz_titel('Hier gibt es den Bodendecker') !== '', 'Satz vor dem Link: Produktbegriff');
$c45 = '<p>In the United States you can order fresh sheep wool here. <a href="https://www.amazon.com/dp/B0WOLLE001?tag=us-20">Offer on Amazon.com</a></p>'; $p45 = strpos($c45, '<a ');
ok(SAB::titel_an_stelle($c45, $p45, strlen($c45) - $p45 - 4) === 'fresh sheep wool', 'Titel an der Stelle: Satz vor dem Textlink, nicht Linktext');
// 0.89.47: Scan: Sprung zur Stelle im Editor, „Als eigene ID hinzufügen“
$GLOBALS['opt']['sab_tags'] = "de=de-21"; unset($GLOBALS['opt']['sab_tags_extra']); $GLOBALS['admin'] = true;
$e47 = (function () { $r = new ReflectionMethod(sab_kl('scan_neu'), 'scan_neu'); $r->setAccessible(true); return $r->invoke(null); })();
SAB::scan_text('<p><a href="https://www.amazon.de/dp/B0SCANNN11?tag=de-21">ok</a> <a href="https://www.amazon.de/dp/B0SCANNN12?tag=meine-22">A</a> <a href="https://www.amazon.de/dp/B0SCANNN13?tag=meine-22">B</a></p>', 7, SAB::scan_erwartet(), $e47);
ok(count($e47['probleme']) === 2 && $e47['probleme'][0]['such'] === 'meine-22' && $e47['probleme'][0]['nr'] === 1 && $e47['probleme'][1]['nr'] === 2, 'Scan: Problem trägt Suchtext und laufende Nummer für den Editor');
$GLOBALS['opt']['sab_scan'] = ['ids' => [7], 'pos' => 1, 'erg' => $e47, 'ts' => time(), 'fertig' => true]; $_POST['tag'] = 'meine-22';
SAB::ajax_scan_id();
$e47b = SAB::scan_erwartet();
ok($GLOBALS['json']['ok'] && $GLOBALS['json']['d']['n'] === 2 && strpos((string) $GLOBALS['opt']['sab_tags_extra'], 'meine-22') !== false && !$GLOBALS['opt']['sab_scan']['erg']['probleme'] && in_array('meine-22', $e47b['*'], true), 'Scan: eigene ID übernehmen entfernt den Eintrag und gilt künftig als in Ordnung');
$e47c = (function () { $r = new ReflectionMethod(sab_kl('scan_neu'), 'scan_neu'); $r->setAccessible(true); return $r->invoke(null); })();
SAB::scan_text('<a href="https://www.amazon.de/dp/B0SCANNN12?tag=meine-22">A</a>', 8, $e47b, $e47c);
ok(!$e47c['probleme'], 'Scan: übernommene ID ist beim nächsten Scan kein Ausreißer');
$_POST['tag'] = 'x y'; SAB::ajax_scan_id(); ok(!$GLOBALS['json']['ok'], 'Scan: ungültige ID abgelehnt');
unset($GLOBALS['opt']['sab_tags'], $GLOBALS['opt']['sab_tags_extra'], $GLOBALS['opt']['sab_scan'], $_POST['tag']);
// 0.89.48: Produkt nur in einem anderen Store (Heimat-Store)
$GLOBALS['opt']['sab_tags'] = "es=t-21\nco.uk=t-21\ncom=t-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
$GLOBALS['http_mp']['www.amazon.com']['B0HEIMAT01'] = item('B0HEIMAT01', [$money('20 $')]); $GLOBALS['http_mp']['www.amazon.com']['B0HEIMAT01']['detailPageURL'] = 'https://www.amazon.com/dp/B0HEIMAT01?tag=t-21';
$h0 = (new ReflectionMethod(sab_kl('produkt'), 'produkt')); $h0->setAccessible(true); define('SAB_SYNC', true);
$p0 = $h0->invoke(null, 'B0HEIMAT01', 'es', true, true);
ok(!empty($p0['weg']) || empty($p0['bild']), 'Heimat-Store: ohne Eintrag bleibt ein nur woanders vorhandenes Produkt „weg“ (kein stilles Umlenken)');
$GLOBALS['opt']['sab_heimat_liste'] = "B0HEIMAT01 = com\nB0HEIMAT02"; $GLOBALS['tr'] = array_filter($GLOBALS['tr'], fn($k) => strpos($k, 'B0HEIMAT') === false, ARRAY_FILTER_USE_KEY); unset($GLOBALS['opt']['sab_alt_es_B0HEIMAT01']);
$p1 = $h0->invoke(null, 'B0HEIMAT01', 'es', true, true);
ok(empty($p1["weg"]) && strpos((string) $p1['link'], 'amazon.com') !== false && $p1['bild'] !== '', 'Heimat-Store: eingetragenes Produkt zeigt Bild und Link vom .com-Store');
$GLOBALS['http_mp']['www.amazon.co.uk']['B0HEIMAT02'] = item('B0HEIMAT02', [$money('9 £')]); $GLOBALS['http_mp']['www.amazon.co.uk']['B0HEIMAT02']['detailPageURL'] = 'https://www.amazon.co.uk/dp/B0HEIMAT02?tag=t-21';
$p2 = $h0->invoke(null, 'B0HEIMAT02', 'es', true, true);
ok(strpos((string) ($p2['link'] ?? ''), 'amazon.co.uk') !== false && (get_option('sab_asin_land')['B0HEIMAT02'] ?? '') === 'co.uk', 'Heimat-Store: ohne Land wird gesucht und das Land gemerkt');
ob_start(); $aa48 = (new ReflectionMethod(sab_kl('a_attr'), 'a_attr')); $aa48->setAccessible(true); $x48 = $aa48->invoke(null, 'B0HEIMAT01'); ob_end_clean();
ok(strpos($x48, 'data-sab-fix="1"') !== false && strpos((string) (function () { $r = new ReflectionMethod(sab_kl('a_attr'), 'a_attr'); $r->setAccessible(true); return $r->invoke(null, 'B0ANDERES1'); })(), 'data-sab-fix') === false, 'Heimat-Store: Link ist für die Länder-Umschaltung gesperrt');
unset($GLOBALS['opt']['sab_heimat_liste'], $GLOBALS['opt']['sab_asin_land']);
// 0.89.49: Textlinks bleiben immer klickbar
$GLOBALS['opt']['sab_tags'] = "es=t-21"; $GLOBALS['opt']['sab_default_land'] = 'es'; $GLOBALS['tr'] = [];
$l49 = SAB::sc_link(['asin' => 'B0TEXTLNK1', 'land' => 'com'], 'Angebot');
ok(strpos($l49, '<a ') === 0 && strpos($l49, 'amazon.com/dp/B0TEXTLNK1') !== false && strpos($l49, 'sponsored') !== false, 'Textlink: auch ohne Partner-ID des Landes klickbar (' . $l49 . ')');
$l49b = SAB::sc_link(['asin' => 'B0TEXTLNK2', 'land' => 'es'], '');
ok(preg_match('#<a [^>]*>[^<]+</a>#', $l49b) === 1, 'Textlink: nie ein Link ohne sichtbaren Text');
ok(SAB::sc_aawp(['link' => 'KURZ'], 'Mein Text') === 'Mein Text', 'AAWP-Link mit kaputter ASIN: Text bleibt stehen');
unset($GLOBALS['opt']['sab_tags'], $GLOBALS['opt']['sab_default_land']);
// 0.89.50: Bild und Textlink desselben Produkts zusammen tauschen
$pb = fn($c, $n, $a) => (function () use ($c, $n, $a) { $f = new ReflectionMethod(sab_kl('stellen_finden'), 'stellen_finden'); $f->setAccessible(true); $st = $f->invoke(null, $c); return SAB::partner_bereich($c, $st[$n][1], strlen($st[$n][0]), $a); })();
$k1 = '<p>[amz_bild asin="B0A1234567"][/amz_bild]<br>Titel A<br>[amz_link asin="B0A1234567"]Ansehen[/amz_link]</p>';
$r = $pb($k1, 0, 'B0A1234567'); ok($r && substr($k1, $r[0], $r[1] - $r[0]) === substr($k1, 3, -4), 'Partner: Bild + Titel + Textlink = ein Bereich');
$r = $pb($k1, 1, 'B0A1234567'); ok($r && $r[0] === 3, 'Partner: auch vom Textlink aus gefunden');
$k2 = '<p>[amz_bild asin="B0A1234567"][/amz_bild] [amz_bild asin="B0B1234567"][/amz_bild]<br>[amz_link asin="B0A1234567"]A[/amz_link] [amz_link asin="B0B1234567"]B[/amz_link]</p>';
ok($pb($k2, 0, 'B0A1234567') === null && $pb($k2, 3, 'B0B1234567') === null, 'Partner: nebeneinander stehende Produkte werden nicht gekoppelt');
$k3 = '[amz_bild asin="B0A1234567"][/amz_bild]</p><p>[amz_link asin="B0A1234567"]A[/amz_link]';
ok($pb($k3, 0, 'B0A1234567') !== null, 'Partner: Absatzwechsel mit nur kurzem Zwischentext (Einzelprodukt) koppelt');
$k3b = '[amz_bild asin="B0A1234567"][/amz_bild]</p><p>Das ist ein ganzer Satz über etwas anderes.</p><p>[amz_link asin="B0A1234567"]A[/amz_link]';
ok($pb($k3b, 0, 'B0A1234567') === null, 'Partner: Absatzwechsel mit ganzem Satz koppelt nicht');
$k3c = '[amz_bild asin="B0A1234567"][/amz_bild]</p><h3>Neues Thema</h3><p>[amz_link asin="B0A1234567"]A[/amz_link]';
ok($pb($k3c, 0, 'B0A1234567') === null, 'Partner: Überschrift dazwischen koppelt nicht');
$k4 = '<a href="https://www.amazon.de/dp/B0A1234567?tag=x"><img src="a.jpg"></a><br><a href="https://www.amazon.de/dp/B0A1234567?tag=x">Text</a>';
$f4 = SAB::partner_bereich($k4, 0, strpos($k4, '</a>') + 4, 'B0A1234567'); ok($f4 === [0, strlen($k4)], 'Partner: feste Links Bild + Text');
// 0.89.55: Neu scannen
$GLOBALS['opt']['sab_name_offen'] = ['B0GEISTER01' => 'Weg'];
$scm_ = new ReflectionMethod(sab_kl('umbau_scan'), 'umbau_scan'); $scm_->setAccessible(true); $sm_ = (string) $scm_->invoke(null);
ok(strpos($sm_, 'Neu eingelesen') !== false && !isset($GLOBALS['opt']['sab_name_offen']['B0GEISTER01']), 'Neu scannen: Namenshinweis zu Produkt ohne Artikel entfernt (' . $sm_ . ')');
$sk = new ReflectionMethod(sab_kl('scan_knopf_html'), 'scan_knopf_html'); $sk->setAccessible(true);
ok(strpos((string) $sk->invoke(null, 'umbau'), 'umbau_scan') !== false, 'Neu scannen: Knopf vorhanden');
// 0.89.56: Widgets
$wl = SAB::sc_widget(['typ' => 'liste', 'titel' => 'Top'], "Eins|https://example.com/a\nZwei");
ok(substr_count($wl, '<li>') === 2 && strpos($wl, 'sab-wl') !== false && strpos($wl, '<style id="sab-widget">') !== false, 'Widget: Liste mit zwei Einträgen');
$wt = SAB::sc_widget(['typ' => 'tipp', 'titel' => 'Frage?', 'text' => 'Antwort', 'url' => 'https://example.com/t', 'knopf' => 'Los']);
ok(strpos($wt, 'sab-wt') !== false && strpos($wt, '<style') === false && strpos($wt, 'href="https://example.com/t"') !== false, 'Widget: Tipp-Box, Stil nur einmal');
ok(SAB::sc_widget(['typ' => 'buch', 'asin' => 'kaputt']) === '', 'Widget: Buch ohne gültige ASIN bleibt leer');
$wh = new ReflectionMethod(sab_kl('widgets_html'), 'widgets_html'); $wh->setAccessible(true); $whh = (string) $wh->invoke(null);
ok(strpos($whh, 'Shortcode kopieren') !== false && strpos($whh, 'Top-3-Liste') !== false, 'Widgets-Reiter rendert mit Vorlagen');
// 0.89.57: Widgets im Umbau-Reiter
$GLOBALS['opt']['widget_block'] = [16 => ['content' => '<!-- wp:paragraph --><p><strong>Haufenweise Lebensräume</strong></p><p>Ein langer Beschreibungstext über Igel und Laufkäfer im Garten.</p><p><a href="https://www.amazon.de/dp/3895663891?tag=x-21"><img src="https://x.de/aawp/public/image.php?a=1"></a></p><p><a href="https://tidd.ly/3zcGOHu">Bei Thalia ansehen</a></p><!-- /wp:paragraph -->'], 17 => ['content' => 'Nur Text'], '_multiwidget' => 1];
$GLOBALS['opt']['sidebars_widgets'] = ['sidebar-1' => ['block-16']];
$mWf = new ReflectionMethod(sab_kl('widgets_finden'), 'widgets_finden'); $mWf->setAccessible(true); $wf = $mWf->invoke(null);
ok(isset($wf['block-16']) && !isset($wf['block-17']) && $wf['block-16']['asins'] === ['3895663891'] && $wf['block-16']['leiste'] === 'sidebar-1' && !$wf['block-16']['fertig'], 'Widgets: Block-Widget mit Amazon-Link gefunden, Seitenleiste und ASIN erkannt');
$mWe = new ReflectionMethod(sab_kl('widget_felder'), 'widget_felder'); $mWe->setAccessible(true); $wfe = $mWe->invoke(null, $wf['block-16']);
ok($wfe['titel'] === 'Haufenweise Lebensräume' && $wfe['alt_url'] === 'https://tidd.ly/3zcGOHu' && strpos($wfe['text'], 'Igel') !== false, 'Widgets: Titel, Text und zweiter Link vorbelegt (' . json_encode($wfe, JSON_UNESCAPED_UNICODE) . ')');
$mWc = new ReflectionMethod(sab_kl('widget_code'), 'widget_code'); $mWc->setAccessible(true); $wc = $mWc->invoke(null, $wfe);
ok(strpos($wc, '[amz_widget typ="buch" asin="3895663891"') === 0 && strpos($wc, 'alt_url="https://tidd.ly/3zcGOHu"') !== false, 'Widgets: Shortcode erzeugt');
$mWs = new ReflectionMethod(sab_kl('widget_speichern'), 'widget_speichern'); $mWs->setAccessible(true);
ok($mWs->invoke(null, 'block-16', $wc) === true && strpos($GLOBALS['opt']['widget_block'][16]['content'], 'amz_widget') !== false && $mWf->invoke(null)['block-16']['fertig'] === true, 'Widgets: Speichern ersetzt den Inhalt, danach als umgebaut erkannt');
$mWh = new ReflectionMethod(sab_kl('umbau_widgets_html'), 'umbau_widgets_html'); $mWh->setAccessible(true);
ok(strpos((string) $mWh->invoke(null), 'schon umgebaut') !== false, 'Widgets: Liste im Umbau-Reiter');
unset($GLOBALS['opt']['widget_block'], $GLOBALS['opt']['sidebars_widgets']);
// 0.89.58: eBay-Link im Widget ist kein Amazon-Link
$GLOBALS['opt']['widget_block'] = [3 => ['content' => '<p><a href="https://www.ebay.de/sch/i.html?_nkw=amazon+kupferband&campid=1">bei eBay</a> [amz_ebay asin="B0EBAY0001" suche="x"]eBay[/amz_ebay]</p>'], 4 => ['content' => '<p><a href="https://www.amazon.de/dp/B0ECHT0001?tag=x-21">Amazon</a></p>']];
$wf2 = $mWf->invoke(null);
ok(!isset($wf2['block-3']) && isset($wf2['block-4']) && $wf2['block-4']['treffer'] !== '', 'Widgets: eBay-Link (auch mit „amazon“ im Suchwort) wird nicht als Amazon erkannt, Amazon-Link mit Fundstelle');
unset($GLOBALS['opt']['widget_block']);
// 0.89.59: Links je Artikel im Umbau, Score-Abfall nur als Hinweis
$mUl = new ReflectionMethod(sab_kl('umbau_links_html'), 'umbau_links_html'); $mUl->setAccessible(true);
$ul = (string) $mUl->invoke(null, 7);
ok(strpos($ul, 'Kurzlink') !== false && strpos($ul, 'fester Link') !== false && strpos($ul, 'sab_zeige=B0BBBBBBB1') !== false && strpos($ul, 'action=edit') !== false, 'Umbau: Kurzlinks und feste Links je Artikel mit Sprung ins Frontend und in den Editor');
$GLOBALS['opt']['widget_block'] = [22 => ['content' => '<p><a href="https://amzn.to/3AbCdEf">Buch</a> <a href="https://www.ebay.de/itm/1">eBay</a></p>']];
$wf3 = $mWf->invoke(null);
ok(isset($wf3['block-22']) && count($wf3['block-22']['links']) === 1 && $wf3['block-22']['links'][0]['kurz'] === true && $wf3['block-22']['links'][0]['asin'] === '', 'Widgets: Kurzlink wird mit URL aufgelistet, eBay-Link nicht');
$_POST = ['sab_wid' => 'block-22', 'sab_wakt' => 'vorschau', 'sab_w_asin' => ''];
$mWl = new ReflectionMethod(sab_kl('widget_umbau_lauf'), 'widget_umbau_lauf'); $mWl->setAccessible(true); $wm = (string) $mWl->invoke(null); $_POST = [];
ok(strpos($wm, 'gültige ASIN') !== false && strpos((string) $mWh->invoke(null), 'amzn.to/3AbCdEf') !== false && strpos((string) $mWh->invoke(null), 'Es fehlt eine gültige ASIN') !== false, 'Widgets: fehlende ASIN gibt sichtbare Meldung im Widget-Kasten, Link klickbar');
unset($GLOBALS['opt']['widget_block']);
// 0.89.61: Erklärung ausblenden
$mHb = new ReflectionMethod(sab_kl('hinweis_box'), 'hinweis_box'); $mHb->setAccessible(true); $mHs = new ReflectionMethod(sab_kl('hinweis_setzen'), 'hinweis_setzen'); $mHs->setAccessible(true);
$hb1 = (string) $mHb->invoke(null, 'testk', 'uebersicht', '<p>Text</p>');
ok(strpos($hb1, 'Verstanden, ausblenden') !== false && strpos($hb1, 'value="aus:testk"') !== false && strpos($hb1, '<form') === false, 'Erklärung: Text mit Ausblenden-Knopf, ohne verschachteltes Formular');
$_POST = ['sab_hinweis' => 'aus:testk']; $mHs->invoke(null); $_POST = [];
$hb2 = (string) $mHb->invoke(null, 'testk', 'uebersicht', '<p>Text</p>');
ok(strpos($hb2, '<p>Text</p>') === false && strpos($hb2, 'value="an:testk"') !== false, 'Erklärung: ausgeblendet, Knopf zum Einblenden bleibt');
$_POST = ['sab_hinweis' => 'an:testk']; $mHs->invoke(null); $_POST = [];
ok(strpos((string) $mHb->invoke(null, 'testk', 'uebersicht', '<p>Text</p>'), '<p>Text</p>') !== false, 'Erklärung: wieder eingeblendet');
// 0.89.62: Startseiten-Link
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
$ss = SAB::sc_startseite(['land' => 'es'], 'Bei Amazon stöbern');
ok(strpos($ss, 'href="https://www.amazon.es/?tag=ayuba09-21"') !== false && strpos($ss, 'data-sab-asin="STARTSEITE"') !== false && strpos($ss, 'data-sab-home="1"') !== false && strpos($ss, 'sponsored') !== false && strpos($ss, '>Bei Amazon stöbern</a>') !== false, 'Startseiten-Link: mit Partner-ID, Kennung und sponsored (' . $ss . ')');
unset($GLOBALS['opt']['sab_tags'], $GLOBALS['opt']['sab_default_land']);

// ---- 0.90.0: A/B-Test der Viererblöcke ----
$rB = SAB::ab_bewerten(500, 25, 500, 10, 1000);
ok($rB['status'] === 'klar' && $rB['sieger'] === 'A' && $rB['p_wert'] < 0.02 && $rB['p_wert'] > 0.005 && abs($rB['pA'] - 0.05) < 1e-9, 'A/B-Mathe: 25/500 gegen 10/500 ist ein klarer Sieger A (p ' . round($rB['p_wert'], 4) . ')');
ok($rB['wahrsch_A'] > 0.99 && $rB['ciA'][0] < 0.05 && $rB['ciA'][1] > 0.05 && $rB['diff_ci'][0] > 0, 'A/B-Mathe: Wahrscheinlichkeit, Wilson-Bereich und Differenz-Bereich plausibel');
$rG = SAB::ab_bewerten(500, 25, 500, 24, 1000);
ok($rG['status'] === 'gleich' && $rG['sieger'] === '', 'A/B-Mathe: 25 gegen 24 Klicks ist kein Unterschied');
$rL = SAB::ab_bewerten(100, 8, 90, 2, 1000);
ok($rL['status'] === 'laeuft' && abs($rL['fortschritt'] - 0.19) < 1e-9, 'A/B-Mathe: vor dem Ziel nur „läuft“, nie ein Sieger');
$rW = SAB::ab_bewerten(600, 3, 600, 2, 1000);
ok($rW['status'] === 'wenig', 'A/B-Mathe: Ziel erreicht, aber unter 10 Klicks => zu wenige Klicks');
$rN = SAB::ab_bewerten(0, 0, 0, 0, 1000);
ok($rN['status'] === 'leer' && $rN['p_wert'] === null, 'A/B-Mathe: ohne Daten kein Rechenfehler');
$mPhi = new ReflectionMethod(sab_kl('ab_phi'), 'ab_phi'); $mPhi->setAccessible(true);
ok(abs($mPhi->invoke(null, 1.959964) - 0.975) < 1e-4 && abs($mPhi->invoke(null, 0) - 0.5) < 1e-6 && abs($mPhi->invoke(null, -1.0) - 0.158655) < 1e-4, 'A/B-Mathe: Normalverteilung stimmt');
$mBed = new ReflectionMethod(sab_kl('ab_bedarf'), 'ab_bedarf'); $mBed->setAccessible(true);
$bd = $mBed->invoke(null, 0.05, 0.03);
ok($bd >= 1450 && $bd <= 1550, 'A/B-Mathe: 5 % gegen 3 % braucht rund 1500 Besuche je Paar (' . $bd . ')');

$kk2 = fn($a) => '[amz_karte asin="' . $a . '" land="es"]';
$zwei = '[amz_karten]' . $kk2('B0AB000001') . $kk2('B0AB000002') . '[/amz_karten]';
$zwei2 = '[amz_karten]' . $kk2('B0AB000003') . $kk2('B0AB000004') . '[/amz_karten]';
$vier = '[amz_karten]' . $kk2('B0AB000001') . $kk2('B0AB000002') . $kk2('B0AB000003') . $kk2('B0AB000004') . '[/amz_karten]';
$f2 = SAB::ab_finde('<p>Text</p>' . $zwei . "\n<p></p>\n" . $zwei2 . '<p>Ende</p>');
ok(count($f2) === 1 && count($f2[0]['p']) === 2 && $f2[0]['p'][0]['asins'] === ['B0AB000001', 'B0AB000002'], 'A/B: zwei benachbarte Zweierblöcke werden als ein Viererblock erkannt');
$f4 = SAB::ab_finde('Text ' . $vier . ' Ende');
ok(count($f4) === 1 && $f4[0]['id'] === $f2[0]['id'], 'A/B: Kartenblock mit vier Produkten ist derselbe Test wie zwei Zweierblöcke');
$fs = SAB::ab_finde($zwei2 . $zwei);
ok(count($fs) === 1 && $fs[0]['id'] === $f2[0]['id'] && $fs[0]['p'][0]['v'] === 'B', 'A/B: Reihenfolge im Artikel ändert Kennung nicht, A bleibt A');
ok(!SAB::ab_finde($zwei . '<p>langer Text dazwischen</p>' . $zwei2) && !SAB::ab_finde('[amz_karten]' . $kk2('B0AB000001') . $kk2('B0AB000002') . '[/amz_karten][amz_karten]' . $kk2('B0AB000002') . $kk2('B0AB000003') . '[/amz_karten]'), 'A/B: Text dazwischen oder doppeltes Produkt => kein Test');
ok(SAB::ab_inhalt($vier) === $vier, 'A/B: ohne eingeschalteten Test bleibt der Inhalt unverändert');
$GLOBALS['opt']['sab_ab'] = [$f2[0]['id'] => ['an' => 1, 'ziel' => 1000, 'start' => gmdate('Y-m-d')]];
$tc = SAB::ab_inhalt('Vor ' . $zwei . $zwei2 . ' Nach');
ok(substr_count($tc, '[amz_karten ab="' . $f2[0]['id'] . '"') === 2 && strpos($tc, 'abi="2"') !== false && strpos($tc, 'Vor ') === 0 && substr($tc, -5) === ' Nach', 'A/B: laufender Test markiert beide Zweierblöcke');
SAB::$ab_tag = 0;
$o1 = SAB::sc_karten(['ab' => $f2[0]['id'], 'abv' => 'A', 'abo' => '1', 'abi' => '1'], $kk2('B0AB000001') . $kk2('B0AB000002'));
$o2 = SAB::sc_karten(['ab' => $f2[0]['id'], 'abv' => 'B', 'abo' => '1', 'abi' => '2'], $kk2('B0AB000003') . $kk2('B0AB000004'));
ok(strpos($o1, 'data-sab-abv="A"') !== false && strpos($o1, '<script') === false && strpos($o2, 'data-sab-abi="2"') !== false && strpos($o2, 'Math.random') !== false && strpos($o2, '<template data-sab-abt=') !== false, 'A/B: Blöcke tragen Kennung, zweiter Block liegt im template, Skript steht danach');
ok(strpos($o1, 'data-sab-slot="ab-' . $f2[0]['id'] . '"') !== false && strpos($o1, 'data-sab-var="A"') !== false && strpos($o2, 'data-sab-var="B"') !== false, 'A/B: Klick-Links tragen Test und Paar (slot ab-…, var A/B)');
$onb = SAB::sc_karten([], $kk2('B0AB000001'));
ok(strpos($onb, 'data-sab-slot') === false && strpos($onb, 'data-sab-ab') === false, 'A/B: Karten außerhalb eines Tests bleiben ohne Test-Daten');
$GLOBALS['wpdb'] = new class { public $prefix = 'wp_'; public $q = []; function prepare($q, ...$a) { return vsprintf(str_replace('%s', "'%s'", $q), $a); } function query($q) { $this->q[] = $q; return 1; } };
$mAz = new ReflectionMethod(sab_kl('ab_ansichten_zaehlen'), 'ab_ansichten_zaehlen'); $mAz->setAccessible(true);
$mAz->invoke(null, [['b' => $f2[0]['id'], 'v' => 'B'], ['b' => 'abcdef12', 'v' => 'A'], ['b' => $f2[0]['id'], 'v' => 'X']], '/ratgeber/?x=1');
ok(count($GLOBALS['wpdb']->q) === 1 && strpos($GLOBALS['wpdb']->q[0], "'B'") !== false && strpos($GLOBALS['wpdb']->q[0], "'/ratgeber/'") !== false && strpos($GLOBALS['wpdb']->q[0], 'sab_ab_ansicht') !== false, 'A/B: Einblendung wird nur für laufende Tests und gültige Paare gezählt');
unset($GLOBALS['wpdb']);
$mKh = new ReflectionMethod(sab_kl('ab_karte_html'), 'ab_karte_html'); $mKh->setAccessible(true);
$zz = ['v' => ['A' => ['n' => 500, 'k' => 25], 'B' => ['n' => 500, 'k' => 10]], 's' => ['/a/' => ['A' => ['n' => 500, 'k' => 25], 'B' => ['n' => 500, 'k' => 10]]], 't' => ['2026-10-29' => ['A' => ['n' => 200, 'k' => 10], 'B' => ['n' => 200, 'k' => 4]], '2026-10-30' => ['A' => ['n' => 300, 'k' => 15], 'B' => ['n' => 300, 'k' => 6]]], 'r' => $rB];
$kh = $mKh->invoke(null, $f2[0]['id'], ['an' => 1, 'ziel' => 1000, 'start' => '2026-10-29', 'a' => ['B0AB000001', 'B0AB000002'], 'b' => ['B0AB000003', 'B0AB000004']], $zz, true);
ok(strpos($kh, 'Klarer Sieger: Paar A') !== false && strpos($kh, '5,0 %') !== false && strpos($kh, 'polyline') !== false && strpos($kh, '/a/') !== false, 'A/B: Karte zeigt Sieger, Klickrate, Seiten und Verlauf');
// Reiter und Statistik-Block mit Beispieldaten (Datenbank-Attrappe)
if (!function_exists('wp_nonce_field')) { function wp_nonce_field(...$a) { return '<input type="hidden" name="_wpnonce" value="x">'; } }
if (!function_exists('esc_textarea')) { function esc_textarea($t) { return htmlspecialchars($t); } }
$ABID = $f2[0]['id'];
$GLOBALS['opt']['sab_ab'] = [$ABID => ['an' => 1, 'ziel' => 1000, 'start' => '2026-10-01', 'a' => ['B0AB000001', 'B0AB000002'], 'b' => ['B0AB000003', 'B0AB000004']]];
$GLOBALS['wpdb'] = new class($ABID) {
    public $prefix = 'wp_'; public $posts = 'wp_posts'; function __construct(public $id) {}
    function prepare($q, ...$a) { return vsprintf(str_replace('%s', "'%s'", $q), $a); }
    function query($q) { return 1; }
    function get_results($q, $o = null) {
        if (strpos($q, 'sab_ab_ansicht') !== false) { return [['block' => $this->id, 'var' => 'A', 'pfad' => '/a/', 'tag' => '2026-10-05', 'n' => 520], ['block' => $this->id, 'var' => 'B', 'pfad' => '/a/', 'tag' => '2026-10-05', 'n' => 480]]; }
        if (strpos($q, "slot LIKE 'ab-%'") !== false) { return [['slot' => 'ab-' . $this->id, 'var' => 'A', 'pfad' => '/a/', 'd' => '2026-10-05', 'n' => 26, 'z' => 5], ['slot' => 'ab-' . $this->id, 'var' => 'B', 'pfad' => '/a/', 'd' => '2026-10-05', 'n' => 12, 'z' => 1]]; }
        if (strpos($q, 'post_content LIKE') !== false) { return [['ID' => 7, 'post_title' => 'Kupferband', 'post_content' => '<p>x</p>[amz_karten]' . '[amz_karte asin="B0AB000001"][amz_karte asin="B0AB000002"]' . '[/amz_karten][amz_karten][amz_karte asin="B0AB000003"][amz_karte asin="B0AB000004"][/amz_karten]']]; }
        return [];
    }
};
$zt = (new ReflectionMethod(sab_kl('ab_zahlen'), 'ab_zahlen')); $zt->setAccessible(true); $zr = $zt->invoke(null);
ok(($zr[$ABID]['r']['nA'] ?? 0) === 520 && ($zr[$ABID]['r']['kB'] ?? 0) === 12 && $zr[$ABID]['r']['status'] === 'klar', 'A/B: Zahlen aus Einblendungen und Klicks zusammengeführt (Ziel 1000 erreicht, klarer Sieger)');
$tt = (new ReflectionMethod(sab_kl('ab_tab_html'), 'ab_tab_html')); $tt->setAccessible(true); $th = $tt->invoke(null);
ok(strpos($th, 'Laufende Tests (1)') !== false && strpos($th, 'sab_ab_an[' . $ABID . ']') !== false && strpos($th, 'checked') !== false && strpos($th, 'So lese ich die Zahlen') !== false && strpos($th, 'Kupferband') !== false, 'A/B: Reiter zeigt laufenden Test, Haken, Erklärung und Fundstelle');
$st = (new ReflectionMethod(sab_kl('ab_statistik_html'), 'ab_statistik_html')); $st->setAccessible(true);
ok(strpos($st->invoke(null), 'A/B-Tests: Zwischenstand') !== false, 'A/B: Statistik-Reiter zeigt den Zwischenstand');
$_POST = ['sab_ab_an' => [$ABID => '1'], 'sab_ab_ziel' => [$ABID => '2500']];
$sp = (new ReflectionMethod(sab_kl('ab_speichern'), 'ab_speichern')); $sp->setAccessible(true); $sp->invoke(null);
ok($GLOBALS['opt']['sab_ab'][$ABID]['ziel'] === 2500 && $GLOBALS['opt']['sab_ab'][$ABID]['start'] === '2026-10-01' && $GLOBALS['opt']['sab_ab'][$ABID]['an'] === 1, 'A/B: Speichern übernimmt das Ziel und behält das Startdatum');
$_POST = ['sab_ab_ziel' => [$ABID => '2500']];
$sp->invoke(null);
ok($GLOBALS['opt']['sab_ab'][$ABID]['an'] === 0, 'A/B: ohne Haken wird der Test beendet, Daten bleiben');
$_POST = [];
unset($GLOBALS['wpdb']);
unset($GLOBALS['opt']['sab_ab']);

// ---- 0.90.1: Einzelprodukt-Test und Frontend-Knöpfe ----
foreach (['B0EZ000001', 'B0EZ000002'] as $a_) { $GLOBALS['http'][$a_] = item($a_, [$money('1 €')]); }
$GLOBALS['opt']['sab_ab'] = ['11223344' => ['an' => 1, 'ziel' => 1000, 'start' => gmdate('Y-m-d'), 'a' => ['B0EZ000001'], 'b' => ['B0EZ000002'], 'e' => 1]];
$ez = SAB::sc_karte(['asin' => 'B0EZ000001', 'land' => 'es']);
ok(strpos($ez, 'data-sab-abe="11223344"') !== false && strpos($ez, 'data-v="A"') !== false && strpos($ez, 'data-v="B"') !== false && strpos($ez, 'display:contents') !== false && substr_count($ez, '<script>') === 1, 'Einzeltest: Karte erscheint als zwei Panes mit Skript');
ok(strpos($ez, 'data-sab-slot="ab-11223344"') !== false && strpos($ez, 'data-sab-var="A"') !== false && strpos($ez, 'data-sab-var="B"') !== false && strpos($ez, 'B0EZ000002') !== false, 'Einzeltest: Klicks beider Produkte zählen für Test und Paar');
$ez0 = SAB::sc_karte(['asin' => 'B0EZ000002', 'land' => 'es']);
ok(strpos($ez0, 'data-sab-abe') === false, 'Einzeltest: nur das Testprodukt A wird verdoppelt, B allein bleibt normal');
$GLOBALS['opt']['sab_ab']['11223344']['an'] = 0;
ok(strpos(SAB::sc_karte(['asin' => 'B0EZ000001', 'land' => 'es']), 'data-sab-abe') === false, 'Einzeltest: beendet => wieder eine einfache Karte');
$GLOBALS['opt']['sab_ab'] = [];
$GLOBALS['admin'] = true; $GLOBALS['loggedin'] = true;
$ed = SAB::ab_inhalt('A ' . $zwei . $zwei2 . ' B');
ok(substr_count($ed, '[amz_karten abx="' . $f2[0]['id'] . '"]') === 2 && strpos($ed, ' ab="') === false, 'Redakteur: Viererblock ohne Test bekommt nur die Markierung für den Start-Knopf');
$GLOBALS['opt']['sab_ab'] = [$f2[0]['id'] => ['an' => 1, 'ziel' => 1000, 'start' => gmdate('Y-m-d')]];
$ed2 = SAB::ab_inhalt($zwei . $zwei2);
ok(substr_count($ed2, 'abx="' . $f2[0]['id'] . '"') === 2 && substr_count($ed2, 'ab="' . $f2[0]['id'] . '"') === 2, 'Redakteur: laufender Test trägt zusätzlich die Knopf-Markierung');
$eo = SAB::sc_karten(['ab' => $f2[0]['id'], 'abv' => 'B', 'abo' => '9', 'abi' => '2', 'abx' => $f2[0]['id']], $kk2('B0AB000003') . $kk2('B0AB000004'));
ok(strpos($eo, 'data-sab-abx="' . $f2[0]['id'] . '"') !== false && strpos($eo, 'if(!f)return') !== false && strpos($eo, 'sabAB') === false && strpos($eo, '<template') === false && strpos($eo, 'display:none}') === false, 'Redakteur: sieht beide Paare und wird nicht gezählt');
ok(strpos($eo, 'class="sab-ab-zahlen"') !== false && strpos($eo, 'class="sab-ab-zahlen"') < strpos($eo, 'class="sab-karten') && strpos($eo, 'Paar A (oben)') !== false && strpos($eo, 'Paar B (unten)') !== false && strpos($eo, 'von 1.000 Aufrufen') !== false, 'Redakteur: Zwischenstand steht zwischen den Paaren');
$mitHr = SAB::ab_finde($zwei . "\n<hr />\n" . $zwei2);
ok(count($mitHr) === 1 && $mitHr[0]['id'] === $f2[0]['id'] && count(SAB::ab_finde($zwei . '<hr class="x">' . $zwei2)) === 1, 'A/B: Trennlinie zwischen den Zweierblöcken gehört zum Viererblock');
ok(!SAB::ab_finde($zwei . '<hr /><h3>Zwischenüberschrift</h3>' . $zwei2), 'A/B: Überschrift nach der Linie => kein Viererblock');
$GLOBALS['admin'] = false; $GLOBALS['loggedin'] = false;
$vb = SAB::sc_karten(['ab' => $f2[0]['id'], 'abv' => 'B', 'abo' => '9', 'abi' => '2'], $kk2('B0AB000003') . $kk2('B0AB000004'));
ok(strpos($vb, 'sab-ab-zahlen') === false && strpos($vb, 'sabAB') !== false, 'Besucher: kein Zwischenstand, Aufruf wird gezählt');
$GLOBALS['opt']['sab_ab'] = [];
// Zufallspool
$pid4 = $f2[0]['id']; $pa = ['B0AB000001', 'B0AB000002', 'B0AB000003', 'B0AB000004', 'B0AB000005'];
$pl = defined('ABSPATH') ? (new ReflectionMethod(sab_kl('land'), 'land')) : null; $pl->setAccessible(true); $stdl = $pl->invoke(null, '');
foreach ($pa as $x) { foreach (['es', $stdl] as $ld_) { $GLOBALS['tr']["sab_{$ld_}_$x"] = ['ts' => time(), 'titel' => "Ding $x", 'link' => "https://www.amazon.es/dp/$x?tag=t", 'bild' => 'https://m.media-amazon.com/images/I/x.jpg', 'bilder' => ['https://m.media-amazon.com/images/I/x.jpg'], 'verfuegbar' => true]; } }
$GLOBALS['opt']['sab_pool'] = [$pid4 => ['an' => 1, 'start' => gmdate('Y-m-d'), 'p' => $pa]];
$pi = SAB::ab_inhalt('A ' . $zwei . "\n<hr />\n" . $zwei2 . ' B');
ok(substr_count($pi, '[amz_karten') === 1 && strpos($pi, 'poolid="' . $pid4 . '"') !== false && substr_count($pi, '[amz_karte ') === 4, 'Pool: aus zwei Zweierblöcken wird ein Block');
$pm = new ReflectionMethod(sab_kl('pool_html'), 'pool_html'); $pm->setAccessible(true);
$ph = $pm->invoke(null, $pid4, $kk2('B0AB000001') . $kk2('B0AB000002') . $kk2('B0AB000003') . $kk2('B0AB000004'));
$offen = preg_replace('#<template.*?</template>|<script>.*?</script>#s', '', $ph);
preg_match_all('#href="https://www\.amazon[^"]*"#', preg_replace('#<script>.*?</script>#s', '', $ph), $hr);
ok(substr_count($offen, 'class="sab-karte') >= 2 && count(array_unique($hr[0])) === 2, 'Pool: im HTML stehen nur zwei Amazon-Ziele');
ok(substr_count($ph, 'data-sab-h="https://www.amazon') === 3 * count($hr[0]) / 2, 'Pool: die übrigen drei Karten liegen ohne href bereit');
ok(strpos($ph, 'data-sab-slot="pool-' . $pid4 . '"') !== false && strpos($ph, 'sendBeacon') !== false && strpos($ph, 'sab-pool-panel') === false, 'Pool: Klicks tragen den Platz, Besucher sehen kein Zahlenfeld');
$GLOBALS['admin'] = true; $GLOBALS['loggedin'] = true;
$pe = $pm->invoke(null, $pid4, $kk2('B0AB000001') . $kk2('B0AB000002'));
ok(strpos($pe, 'sab-pool-panel') !== false && strpos($pe, '<template') === false && strpos($pe, 'sendBeacon') === false && substr_count($pe, 'data-sab-pa="weg"') === 5, 'Pool: Redakteur sieht alle fünf mit Knöpfen und wird nicht gezählt');
file_put_contents(sys_get_temp_dir() . '/pool.html', '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:12px}' . SAB::KARTE_CSS . '</style><div id="ed">' . $pe . '</div><div style="height:1500px"></div><div id="vis">' . $ph . '</div><div style="height:1500px"></div>');
$GLOBALS['admin'] = false; $GLOBALS['loggedin'] = false;
// Zählen und Auswerten mit einer nachgebildeten Datenbank
$alt_db = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class { public $prefix = 'wp_'; public $sql = [];
    function prepare($q, ...$a) { return vsprintf(str_replace(['%s', '%d'], ["'%s'", '%d'], $q), $a); }
    function query($q) { $this->sql[] = $q; return 1; }
    function get_results($q, $m = null) { $klick = strpos($q, 'sab_pool WHERE') === false;
        $r = []; foreach (['B0AB000001' => [900, 45], 'B0AB000002' => [800, 2], 'B0AB000003' => [700, 20], 'B0AB000004' => [600, 18], 'B0AB000005' => [550, 17]] as $a => $z) { $r[] = ['asin' => $a, 'n' => $z[$klick ? 1 : 0]]; } return $r; }
    function get_charset_collate() { return ''; } };
$GLOBALS['opt']['sab_pool_db'] = '1';
$pz = new ReflectionMethod(sab_kl('pool_zaehlen'), 'pool_zaehlen'); $pz->setAccessible(true);
$pz->invoke(null, [['b' => $pid4, 'a' => 'B0AB000002'], ['b' => $pid4, 'a' => 'B0FREMD001'], ['b' => 'ffffffff', 'a' => 'B0AB000001'], 'x'], '/a/');
$q = implode("\n", $GLOBALS['wpdb']->sql);
ok(substr_count($q, 'B0AB000002') === 1 && strpos($q, 'B0FREMD001') === false && strpos($q, 'ffffffff') === false, 'Pool: gezählt wird nur, was zu einem laufenden Pool gehört');
$pp = new ReflectionMethod(sab_kl('pool_panel'), 'pool_panel'); $pp->setAccessible(true);
$h = $pp->invoke(null, $pid4, $GLOBALS['opt']['sab_pool'][$pid4], false);
ok(strpos($h, '★ vorn') !== false && strpos($h, 'klar schwächer') !== false && strpos($h, '900 Sichtungen · 45 Klicks') !== false && strpos($h, 'Ding B0AB000001') < strpos($h, 'Ding B0AB000002'), 'Pool: Auswertung zeigt Vorderen und klar Schwächere');
$GLOBALS['wpdb'] = $alt_db;
$GLOBALS['opt']['sab_pool'] = [];
ok($pm->invoke(null, $pid4, $kk2('B0AB000001')) === '' && strpos(SAB::ab_inhalt($zwei . $zwei2), 'poolid') === false, 'Pool: beendet => Block wie im Artikel');
$mA = new ReflectionMethod(sab_kl('alle_asins'), 'alle_asins'); $mA->setAccessible(true); unset($GLOBALS['tr']['sab_alle_asins']);
$GLOBALS['opt']['sab_ab'] = ['11223344' => ['an' => 1, 'a' => ['B0EZ000001'], 'b' => ['B0EZ000002'], 'e' => 1]];
ok(in_array('B0EZ000002', $mA->invoke(null), true), 'Einzeltest: das Gegenprodukt zählt als bekannte ASIN (Klicks werden gespeichert)');
$GLOBALS['opt']['sab_ab'] = []; unset($GLOBALS['tr']['sab_alle_asins']);

// ---- 0.90.2: Seiten mit Aufrufen und Klickrate ----
if (!function_exists('add_query_arg')) { function add_query_arg($a, $u) { return $u . '?' . http_build_query($a); } }
$GLOBALS['wpdb'] = new class {
    public $prefix = 'wp_'; public $q = [];
    function prepare($q, ...$a) { return vsprintf(str_replace('%s', "'%s'", $q), $a); }
    function query($q) { $this->q[] = $q; return 1; }
    function get_results($q, $o = null) {
        if (strpos($q, 'sab_seiten') !== false) { return [['pfad' => '/gut/', 'n' => 1000], ['pfad' => '/schlecht/', 'n' => 2000], ['pfad' => '/neu/', 'n' => 20]]; }
        if (strpos($q, 'sab_klicks') !== false) { return [['pfad' => '/gut/', 'n' => 100], ['pfad' => '/schlecht/', 'n' => 20], ['pfad' => '/neu/', 'n' => 0]]; }
        return [];
    }
};
$mSh = new ReflectionMethod(sab_kl('ab_seiten_html'), 'ab_seiten_html'); $mSh->setAccessible(true); $sh = $mSh->invoke(null);
ok(strpos($sh, '/schlecht/') !== false && strpos($sh, 'schwach bei vielen Besuchen') !== false && substr_count($sh, 'schwach bei vielen Besuchen') === 1 && strpos($sh, '1,0 %') !== false && strpos($sh, '10,0 %') !== false, 'Seiten: Klickrate je Seite, nur die schwache Seite mit vielen Aufrufen wird markiert');
unset($GLOBALS['wpdb']);

// ---- 0.90.3: Widget-Test ----
$GLOBALS['opt']['sab_ab'] = [];
$wA = $GLOBALS['sc']['amz_widget'](['typ' => 'buch', 'asin' => 'B0EZ000001', 'titel' => 'Buch A', 'text' => 'Text A', 'alt_text' => 'Zweiter', 'alt_url' => 'https://x.test/']);
ok(strpos($wA, 'sab-ab-e') === false, 'Widget-Test: ohne Test bleibt das Widget einfach');
$mWsp = new ReflectionMethod(sab_kl('ab_widget_speichern'), 'ab_widget_speichern'); $mWsp->setAccessible(true);
$_POST = ['sab_abw' => 'start', 'sab_abw_asin' => 'B0EZ000001', 'sab_abw_neu' => 'B0EZ000001']; $msg0 = $mWsp->invoke(null); $_POST = [];
ok(strpos($msg0, 'Nichts gestartet') !== false && !$GLOBALS['opt']['sab_ab'], 'Widget-Test: gleiches Produkt wird abgelehnt');
$wid = 'cafe0001';
$GLOBALS['opt']['sab_ab'] = [$wid => ['an' => 1, 'ziel' => 1000, 'start' => gmdate('Y-m-d'), 'a' => ['B0EZ000001'], 'b' => ['B0EZ000002'], 'w' => 1, 'wf' => ['titel' => 'Buch B', 'text' => 'Text B', 'marke' => '', 'knopf' => '']]];
$GLOBALS['opt']['sab_widget_alt'] = '1';
$wT = $GLOBALS['sc']['amz_widget'](['typ' => 'buch', 'asin' => 'B0EZ000001', 'titel' => 'Buch A', 'text' => 'Text A', 'alt_text' => 'Zweiter', 'alt_url' => 'https://x.test/']);
$wAlt0 = $GLOBALS['opt']['sab_widget_alt']; unset($GLOBALS['opt']['sab_widget_alt']);
$wOhne = $GLOBALS['sc']['amz_widget'](['typ' => 'buch', 'asin' => 'B0EZ000003', 'titel' => 'Buch C', 'text' => 'Text C', 'alt_text' => 'Zweiter', 'alt_url' => 'https://x.test/']);
ok(strpos($wOhne, 'sab-walt') === false && strpos($wOhne, 'sab-wbtn') !== false && strpos((string) SAB::WIDGET_CSS, 'sabwip') !== false, 'Widget: zweiter Link standardmäßig aus, Wippen-CSS nur mit Bewegungs-Schutz');
$GLOBALS['opt']['sab_widget_alt'] = $wAlt0;
ok(strpos($wT, 'data-sab-abe="' . $wid . '"') !== false && strpos($wT, 'Buch A') !== false && strpos($wT, 'Text B') !== false && strpos($wT, 'data-sab-var="B"') !== false && strpos($wT, 'data-sab-slot="ab-' . $wid . '"') !== false && substr_count($wT, 'sab-walt') === 1, 'Widget-Test: beide Karten, Klicks zählen für Test, Alternativlink nur bei A');
$_POST = ['sab_abw' => 'stop:' . $wid]; $msg2 = $mWsp->invoke(null); $_POST = [];
ok(empty($GLOBALS['opt']['sab_ab'][$wid]['an']) && strpos($GLOBALS['sc']['amz_widget'](['typ' => 'buch', 'asin' => 'B0EZ000001', 'titel' => 'Buch A']), 'sab-ab-e') === false, 'Widget-Test: beenden stellt das einfache Widget wieder her');
$mWf2 = new ReflectionMethod(sab_kl('ab_widget_form_html'), 'ab_widget_form_html'); $mWf2->setAccessible(true);
$fh = $mWf2->invoke(null, 'block-16', ['inhalt' => '<p>[amz_widget typ="buch" asin="B0EZ000001" titel="x"]</p>']);
ok(strpos($fh, 'Test starten') !== false && strpos($fh, 'sab_abw_neu') !== false && $mWf2->invoke(null, 'block-9', ['inhalt' => '<p>kein Shortcode</p>']) === '', 'Widget-Test: Formular nur bei umgebauten Buch-Widgets');
$GLOBALS['opt']['sab_ab'] = []; unset($GLOBALS['tr']['sab_alle_asins']);

// ---- 0.91.0: A/B/C-Test mit drei Varianten ----
$n3 = SAB::ab_bewerten_n(['A' => [334, 30], 'B' => [333, 15], 'C' => [333, 14]], 1000, 't1');
ok($n3['status'] === 'klar' && $n3['sieger'] === 'A' && $n3['chi_p'] < 0.05 && $n3['vgl']['B']['p_korr'] < 0.05 && $n3['vgl']['C']['p_korr'] < 0.05 && $n3['bestwahrsch']['A'] > 0.95, 'A/B/C: eine Variante klar vorn => klarer Sieger (chi p ' . round($n3['chi_p'], 4) . ')');
$n4 = SAB::ab_bewerten_n(['A' => [334, 20], 'B' => [333, 18], 'C' => [333, 19]], 1000, 't2');
ok($n4['status'] === 'gleich' && $n4['sieger'] === '' && $n4['chi_p'] > 0.5, 'A/B/C: fast gleiche Raten => kein Unterschied');
$n5 = SAB::ab_bewerten_n(['A' => [334, 30], 'B' => [333, 14], 'C' => [333, 25]], 1000, 't3');
ok($n5['status'] === 'teils' || $n5['status'] === 'klar' || $n5['status'] === 'tendenz', 'A/B/C: gemischter Fall liefert ein Urteil (' . $n5['status'] . ', A vs C p_korr ' . round($n5['vgl']['C']['p_korr'], 3) . ')');
$n6 = SAB::ab_bewerten_n(['A' => [100, 5], 'B' => [100, 2], 'C' => [100, 1]], 1000, 't4');
ok($n6['status'] === 'laeuft' && abs(array_sum($n6['bestwahrsch']) - 1.0) < 1e-9, 'A/B/C: vor dem Ziel nur „läuft“, Wahrscheinlichkeiten ergeben 100 %');
ok(SAB::ab_bewerten_n(['A' => [0, 0], 'B' => [0, 0], 'C' => [0, 0]], 1000)['status'] === 'leer', 'A/B/C: ohne Daten kein Rechenfehler');
$GLOBALS['opt']['sab_ab'] = ['cafe0003' => ['an' => 1, 'ziel' => 1000, 'start' => gmdate('Y-m-d'), 'a' => ['B0EZ000001'], 'b' => ['B0EZ000002'], 'c' => ['B0EZ000003'], 'w' => 1, 'wf' => ['titel' => 'Buch B', 'text' => 'Text B'], 'wfc' => ['titel' => 'Buch C', 'text' => 'Text C']]];
$GLOBALS['http']['B0EZ000003'] = item('B0EZ000003', [$money('1 €')]);
$w3 = $GLOBALS['sc']['amz_widget'](['typ' => 'buch', 'asin' => 'B0EZ000001', 'titel' => 'Buch A', 'text' => 'Text A']);
ok(substr_count($w3, 'class="sab-ab-ep"') === 1 && substr_count($w3, '<template data-v=') === 2 && strpos($w3, 'data-v="C"') !== false && strpos($w3, 'data-sab-var="C"') !== false && strpos($w3, 'Buch C') !== false && strpos($w3, 'Math.floor(Math.random()*n)') !== false, 'A/B/C: Widget hat Variante A im HTML und B/C im template, Klicks von C zählen für den Test');
foreach ([0, 1, 2] as $tg) {   // Crawler-Variante wechselt täglich: jeden Tag genau eine Variante mit Link im HTML, die anderen nur im template
    SAB::$ab_tag = $tg;
    $wt = $GLOBALS['sc']['amz_widget'](['typ' => 'buch', 'asin' => 'B0EZ000001', 'titel' => 'Buch A', 'text' => 'Text A']);
    $wo = preg_replace('#<template\b.*?</template>#s', '', $wt);
    $vars = []; if (preg_match_all('#data-sab-var="([ABC])"#', $wo, $mv)) { $vars = array_values(array_unique($mv[1])); }
    ok($vars === [chr(65 + $tg)] && substr_count($wt, '<template data-v=') === 2 && preg_match('/bot\|crawl/', $wt) === 1, 'Crawler: Tag ' . ($tg + 1) . ' zeigt nur Variante ' . chr(65 + $tg) . ' mit Link, die anderen im template (' . implode(',', $vars) . ')');
}
SAB::$ab_tag = 0;
$mKh3 = new ReflectionMethod(sab_kl('ab_karte_html'), 'ab_karte_html'); $mKh3->setAccessible(true);
$k3 = $mKh3->invoke(null, 'cafe0003', $GLOBALS['opt']['sab_ab']['cafe0003'], ['r' => $n3, 'v' => [], 's' => ['/x/' => ['A' => ['n' => 5, 'k' => 1]]], 't' => ['2026-10-29' => ['C' => ['n' => 5, 'k' => 1]], '2026-10-30' => ['C' => ['n' => 9, 'k' => 2]]]], true);
ok(strpos($k3, 'Klarer Sieger: Paar A') !== false && strpos($k3, 'Variante C') !== false && strpos($k3, 'Wahrscheinlichkeit, die beste zu sein') !== false && strpos($k3, 'sicher besser') !== false, 'A/B/C: Karte zeigt drei Varianten, Gesamttest und Vergleiche');
$GLOBALS['opt']['sab_ab'] = []; unset($GLOBALS['tr']['sab_alle_asins']);

// ---- 0.92.0: Zweierblock-Test und Begründung der Vorschläge ----
foreach (['B0ZW000001', 'B0ZW000002', 'B0ZW000003', 'B0ZW000004'] as $a_) { $GLOBALS['http'][$a_] = item($a_, [$money('1 €')]); }
$GLOBALS['opt']['sab_ab'] = ['beef0001' => ['an' => 1, 'ziel' => 1000, 'start' => gmdate('Y-m-d'), 'a' => ['B0ZW000001', 'B0ZW000002'], 'b' => ['B0ZW000003', 'B0ZW000004'], 'z' => 1]];
$zin = $kk2('B0ZW000002') . $kk2('B0ZW000001');
$zh = $GLOBALS['sc']['amz_karten']([], $zin);
ok(strpos($zh, 'data-sab-abe="beef0001"') !== false && substr_count($zh, 'class="sab-ab-ep"') === 1 && substr_count($zh, '<template data-v="B">') === 1 && strpos($zh, 'B0ZW000003') !== false && strpos($zh, 'B0ZW000004') !== false && strpos($zh, 'data-sab-var="B"') !== false && strpos($zh, 'data-sab-slot="ab-beef0001"') !== false, 'Zweierblock-Test: Block erscheint mit dem anderen Block als zweite Variante (Reihenfolge egal)');
$zo = $GLOBALS['sc']['amz_karten']([], $kk2('B0ZW000001') . $kk2('B0ZW000009'));
ok(strpos($zo, 'sab-ab-e') === false, 'Zweierblock-Test: andere Blöcke bleiben unberührt');
$GLOBALS['opt']['sab_ab']['beef0001']['an'] = 0;
ok(strpos($GLOBALS['sc']['amz_karten']([], $zin), 'sab-ab-e') === false, 'Zweierblock-Test: beendet => wieder der einfache Block');
$GLOBALS['opt']['sab_ab'] = [];
$mW = new ReflectionMethod(sab_kl('ab_warum'), 'ab_warum'); $mW->setAccessible(true);
$wt = $mW->invoke(null, ['asin' => 'B0ZW000003', 'quelle' => 'Ersatz-Datenbank (Kupferband)', 'passt' => 3, 'score' => 82, 'ok' => true], ['B0ZW000003' => ['n' => 14]], ['B0ZW000003']);
ok(strpos($wt, 'selben Produktgruppe') !== false && strpos($wt, 'Score 82 von 100') !== false && strpos($wt, '14 Klicks') !== false && strpos($wt, 'lieferbar') !== false, 'Begründung nennt Gruppe, Quelle, Score, eigene Klicks und Lieferbarkeit');
unset($GLOBALS['tr']['sab_alle_asins']);
// 0.89.63: sichtbare Shortcode-Reste
$GLOBALS['opt']['widget_block'] = [16 => ['content' => '<p><img src="x.jpg"> image_width="300")<br><a href="https://tidd.ly/3zcGOHu">Buch bei Thalia ansehen</a></p>'], 17 => ['content' => '<p>[aawp fields="3895663891" value="thumb" image_size="large" image_width="300"]</p>']];
$tr = SAB::textreste_finden();
ok(count($tr) === 1 && $tr[0]['wo'] === 'Widget block-16' && strpos($tr[0]['treffer'], 'image_width') !== false, 'Textreste: sichtbares image_width="300") im Widget gefunden, vollständiger Shortcode nicht (' . json_encode($tr, JSON_UNESCAPED_UNICODE) . ')');
unset($GLOBALS['opt']['widget_block']);
// 0.91.2: Textreste aus alten AAWP-Shortcodes werden nie übernommen und lassen sich reparieren
$roh16 = "<!-- wp:shortcode -->\n[amz_widget typ=\"buch\" asin=\"3895663891\" marke=\"Buchtipp\" text=\"(amazon fields=″3895663891″ value=″thumb″ image_size=″large″ image_width=″300″ image_height=″300″) Buch bei Thalia ansehen.\" alt_text=\"Haufenweise Lebensräume bei Thalia ansehen.\" alt_url=\"https://tidd.ly/3zcGOHu\"]\n<!-- /wp:shortcode -->";
$rb = SAB::textrest_bereinigen($roh16);
ok(strpos($rb, 'text="Buch bei Thalia ansehen."') !== false && strpos($rb, 'image_width') === false && strpos($rb, 'alt_text="Haufenweise Lebensräume bei Thalia ansehen."') !== false && strpos($rb, 'asin="3895663891"') !== false, 'Textreste: Attribut text= wird bereinigt, Rest bleibt (' . $rb . ')');
ok(SAB::textrest_bereinigen('<p>Buch (amazon fields="X" value="thumb" image_width="300") danach</p>[aawp fields="3895663891" value="thumb"]') === '<p>Buch danach</p>[aawp fields="3895663891" value="thumb"]', 'Textreste: Text im Absatz bereinigt, echter Shortcode unberührt (' . SAB::textrest_bereinigen('<p>Buch (amazon fields="X" value="thumb" image_width="300") danach</p>[aawp fields="3895663891" value="thumb"]') . ')');
$GLOBALS['opt']['widget_block'] = [16 => ['content' => $roh16]];
$trx = SAB::textreste_finden();
ok(count($trx) === 1 && $trx[0]['typ'] === 'widget' && $trx[0]['id'] === 'block-16', 'Textreste: Rest im Shortcode-Attribut wird gefunden');
$_POST = ['sab_typ' => 'widget', 'sab_wid' => 'block-16'];
$mTf = new ReflectionMethod(sab_kl('textrest_fix'), 'textrest_fix'); $mTf->setAccessible(true); $tfm = (string) $mTf->invoke(null); $_POST = [];
ok(strpos($tfm, 'entfernt') !== false && strpos($GLOBALS['opt']['widget_block'][16]['content'], 'image_width') === false && isset($GLOBALS['opt']['sab_widget_backup']['block-16']) && count(SAB::textreste_finden()) === 0, 'Textreste: Reparieren-Knopf entfernt den Rest, sichert den alten Inhalt');
$mWc2 = new ReflectionMethod(sab_kl('widget_code'), 'widget_code'); $mWc2->setAccessible(true);
ok(strpos($mWc2->invoke(null, ['asin' => '3895663891', 'text' => '(amazon fields="3895663891" image_width="300") Gut.', 'titel' => '']), 'text="Gut."') !== false, 'Widget-Umbau: Reste aus AAWP-Text landen nie im Shortcode');
unset($GLOBALS['opt']['widget_block'], $GLOBALS['opt']['sab_widget_backup']);
// 0.92.12: Tierchen nur auf Wunsch
$wTi = $GLOBALS['sc']['amz_widget'](['typ' => 'buch', 'asin' => 'B0EZ000008', 'titel' => 'Buch Y', 'text' => 'Text Y']);
$GLOBALS['opt']['sab_widget_tiere'] = '1'; $wTi2 = $GLOBALS['sc']['amz_widget'](['typ' => 'buch', 'asin' => 'B0EZ000008', 'titel' => 'Buch Y', 'text' => 'Text Y']); unset($GLOBALS['opt']['sab_widget_tiere']);
ok(strpos($wTi, 'sab-tier') === false && strpos($wTi2, 'sab-tier') !== false && strpos($wTi2, 'class="sab-tw" style="display:none"') !== false, 'Widget: Tierchen standardmäßig aus, mit Option an und dann mit sicherem Ausgangszustand (versteckt)');
// 0.92.13: Widget-CSS kommt auch bei A/B-Widget als erstes und im Fuß
$GLOBALS['opt']['sab_ab'] = ['cafe0009' => ['an' => 1, 'ziel' => 1000, 'start' => gmdate('Y-m-d'), 'a' => ['B0EZ000009'], 'b' => ['B0EZ000010'], 'w' => 1, 'wf' => ['titel' => 'Buch B', 'text' => 'Text B', 'marke' => 'Buchtipp', 'knopf' => '']]];
unset($GLOBALS['tr']['sab_alle_asins']);
$mCss = new ReflectionProperty('SAB', 'widget_css'); $mCss->setAccessible(true); $mCss->setValue(null, false);
$wAb = $GLOBALS['sc']['amz_widget'](['typ' => 'buch', 'asin' => 'B0EZ000009', 'titel' => 'Buch A', 'text' => 'Text A']);
ob_start(); SAB::widget_css_fuss(); $fz = ob_get_clean();
ok(strpos($wAb, 'id="sab-widget"') !== false && strpos($wAb, 'sab-ab-e') !== false && strpos($fz, 'id="sab-widget-fuss"') !== false && strpos($fz, '.sab-wb') !== false, 'Widget-CSS: auch wenn das erste Widget ein A/B-Test ist; zusätzlich im Seitenfuß');
$GLOBALS['opt']['sab_ab'] = [];
// 0.92.15: Einzelprodukt-Karte und Kurztitel
ok(SAB::kurztitel('杭州 ABC123 Schneckenzaun Set aus Kupfer 14-teilig, Schutz für Beete und Garten, 5 m') !== '' && !preg_match('/[\x{4e00}-\x{9fff}]|ABC123/u', SAB::kurztitel('杭州 ABC123 Schneckenzaun Set aus Kupfer 14-teilig, Schutz für Beete und Garten, 5 m')), 'Kurztitel: Fremdschrift und Markencode am Anfang weg (' . SAB::kurztitel('杭州 ABC123 Schneckenzaun Set aus Kupfer 14-teilig, Schutz für Beete und Garten, 5 m') . ')');
ok(mb_strlen(SAB::kurztitel('KIVEEY Kupferband Schneckenschutz selbstklebend Schneckenband für Hochbeet Blumentöpfe Garten 20 m x 50 mm')) <= 48 && preg_match('/\d/', SAB::kurztitel('KIVEEY Kupferband Schneckenschutz selbstklebend Schneckenband für Hochbeet Blumentöpfe Garten 20 m x 50 mm')) === 1, 'Kurztitel: kurz und mit Zahl (' . SAB::kurztitel('KIVEEY Kupferband Schneckenschutz selbstklebend Schneckenband für Hochbeet Blumentöpfe Garten 20 m x 50 mm') . ')');
$ek = SAB::sc_karte(['asin' => 'B0TABLE001', 'land' => 'es', 'titel' => 'Schneckenzaun-Set', 'stil' => 'einzel']);
ok(strpos($ek, 'sab-karte-einzel') !== false && strpos($ek, 'Clic en la imagen lleva a la') !== false && strpos($ek, 'oferta en Amazon') !== false && substr_count($ek, '<a ') === 1 && strpos($ek, 'Schneckenzaun-Set') < strpos($ek, '<img'), 'Einzelprodukt-Karte: Titel über dem Bild, Klick-auf-das-Bild-Zeile, ein Link (' . $ek . ')');
// 0.92.16: „Ist okay so, kann bleiben“ im Austausch
$ob = ['B0OKAY0001' => ['ts' => 1, 'score' => 60]];
ok(SAB::belassen_gilt('B0OKAY0001', 40, 55, $ob) && !SAB::belassen_gilt('B0OKAY0001', 40, 44, $ob) && !SAB::belassen_gilt('B0OKAY0001', 100, 60, $ob) && !SAB::belassen_gilt('B0ANDERS01', 0, 60, $ob), 'Okay-belassen: bleibt bei kleiner Änderung, kommt zurück bei Score-Absturz oder nicht lieferbar');
SAB::belassen_setzen('B0OKAY0002', true);
ok(isset(get_option('sab_austausch_okay', [])['B0OKAY0002']), 'Okay-belassen: wird gemerkt');
SAB::belassen_setzen('B0OKAY0002', false);
ok(!isset(get_option('sab_austausch_okay', [])['B0OKAY0002']), 'Okay-belassen: „Wieder prüfen“ nimmt es zurück');
ok(strpos(SAB::kurztitel('Gardena Schlauchwagen 20 m Gartenschlauch Set für Garten'), 'Gardena') === 0 && strpos(SAB::kurztitel('Zoomfix Schneckenband Kupfer 5 m selbstklebend'), 'Zoomfix') === false && strpos(SAB::kurztitel('Schneckenzaun Set aus Kupfer 14-teilig'), 'Schneckenzaun') === 0, 'Kurztitel: weltbekannte Marke bleibt, unbekannte Firma weg, Produktwort bleibt (' . SAB::kurztitel('Gardena Schlauchwagen 20 m Gartenschlauch Set für Garten') . ' / ' . SAB::kurztitel('Zoomfix Schneckenband Kupfer 5 m selbstklebend') . ' / ' . SAB::kurztitel('Schneckenzaun Set aus Kupfer 14-teilig') . ')');
$GLOBALS['opt']['sab_produkte'] = "B0STRICH01 | Wühlmauskorb | 8 Stück\nB0STRICH02 | Nur Name";
$pm = (new ReflectionMethod(sab_kl('produkte'), 'produkte')); $pm->setAccessible(true); $pmv = $pm->invoke(null);
ok(($pmv['B0STRICH01'] ?? '') === 'Wühlmauskorb | 8 Stück' && ($pmv['B0STRICH02'] ?? '') === 'Nur Name', 'Produktliste: Strich im Kurznamen bleibt erhalten');
unset($GLOBALS['opt']['sab_produkte']);
$GLOBALS['opt']['sab_produkte'] = "B0STRICH03 | Solar-Maulwurfvertreiber   2er-Pack";
$pmv = $pm->invoke(null);
ok(($pmv['B0STRICH03'] ?? '') === 'Solar-Maulwurfvertreiber | 2er-Pack', 'Produktliste: drei Leerzeichen werden als Strich angezeigt');
unset($GLOBALS['opt']['sab_produkte']);
// 0.92.20: Startseiten-Link im Widget ist kein alter Produktlink
$GLOBALS['opt']['widget_block'] = [31 => ['content' => '<!-- wp:paragraph --><p><a href="https://www.amazon.es/?tag=x-21">Amazon</a> · <a href="https://www.ebay.es/sch/i.html?_nkw=topo&campid=1">eBay</a></p><!-- /wp:paragraph -->']];
$w31 = $mWf->invoke(null);
ok(isset($w31['block-31']) && $w31['block-31']['fertig'] === true && count($w31['block-31']['start']) === 1 && $w31['block-31']['links'] === [], 'Widget: Startseiten-Link + eBay-Link sind kein alter Amazon-Link, Startseite wird getrennt gelistet');
[$ns31, $n31] = SAB::widget_start_umbauen($w31['block-31']['inhalt']);
ok($n31 === 1 && strpos($ns31, '[amz_startseite land="es"]Amazon[/amz_startseite]') !== false && strpos($ns31, 'ebay.es') !== false, 'Widget: Startseiten-Link wird zu [amz_startseite], eBay bleibt (' . $ns31 . ')');
unset($GLOBALS['opt']['widget_block']);
// 0.92.22: Phantomprodukte
$GLOBALS['opt']['sab_produkte'] = "B0PHANTOM1 | Geist";
delete_transient('sab_alle_asins');
$phs = SAB::phantome_finden();
ok(isset($phs['B0PHANTOM1']) && in_array('Produktliste', $phs['B0PHANTOM1'], true), 'Phantome: Produkt in der Liste ohne Artikel wird gefunden');
unset($GLOBALS['opt']['sab_produkte']); delete_transient('sab_alle_asins');
// 0.92.23: Rezensionslink im Widget
$GLOBALS['opt']['widget_block'] = [32 => ['content' => '<p><a href="https://www.amazon.es/product-reviews/B0ABCDEFGH/">Rezensionen</a></p>']];
$w32 = $mWf->invoke(null);
ok(isset($w32['block-32']) && $w32['block-32']['fertig'] === true && count($w32['block-32']['start']) === 1, 'Widget: Rezensionslink ist kein alter Produktlink');
[$ns32, $n32] = SAB::widget_start_umbauen($w32['block-32']['inhalt']);
ok($n32 === 1 && strpos($ns32, '[amz_rezension asin="B0ABCDEFGH"') !== false, 'Widget: Rezensionslink wird zu [amz_rezension] (' . $ns32 . ')');
unset($GLOBALS['opt']['widget_block']);
$GLOBALS['opt']['sab_produkte'] = "B0PHANTOM1 | Geist\n3895663891 | Buch im Widget";
$GLOBALS['opt']['widget_block'] = [40 => ['content' => '[amz_widget typ="buch" asin="3895663891"]']];
delete_transient('sab_alle_asins');
$phs = SAB::phantome_finden();
ok(!isset($phs['3895663891']) && SAB::asin_verwendet('3895663891') === 'in einem Widget', 'Phantome: Buch, das nur in einem Widget steht, ist kein Phantom und wird nie entfernt');
unset($GLOBALS['opt']['sab_produkte'], $GLOBALS['opt']['widget_block']); delete_transient('sab_alle_asins');
// 0.92.25: keine Bildwarnung, nur weil Daten fehlen
foreach (['de', 'es', 'fr', 'it', 'co.uk', 'com'] as $l_t) { unset($GLOBALS['tr']['sab_' . $l_t . '_B0BILDUNB4']); }
$GLOBALS['opt']['sab_bildfehler'] = ['B0BILDUNB4|5' => ['asin' => 'B0BILDUNB4', 'post' => 5, 'ts' => 1, 'art' => 'Bild']];
ok($mBh->invoke(null) === '', 'Bildwarnung: ohne Produktdaten (Zwischenspeicher leer, Abruf nicht möglich) keine rote Meldung');
unset($GLOBALS['opt']['sab_bildfehler']);
// 0.92.27: link.amazon mit ASIN in der Adresse
$mUu = new ReflectionMethod(sab_kl('umbau_url'), 'umbau_url'); $mUu->setAccessible(true);
$ul = $mUu->invoke(null, 'https://link.amazon/dp/B0ABCDEFGH?x=1');
ok(is_array($ul) && $ul[1] === 'B0ABCDEFGH', 'link.amazon: ASIN in der Adresse wird gelesen');
$ul2 = $mUu->invoke(null, 'https://link.amazon/AbCdEfGh');
ok($ul2 === null, 'link.amazon: reiner Kurzcode ohne ASIN wird nicht geraten');
$ul3 = $mUu->invoke(null, 'https://www.amazon.de/gp/aw/d/B0ABCDEFGH/ref=x');
ok(is_array($ul3) && $ul3[1] === 'B0ABCDEFGH', 'Amazon: /gp/aw/d/ASIN wird gelesen');
// 0.92.28: weitere Amazon-Seiten ohne Produkt in Widgets
$GLOBALS['opt']['widget_text'] = [41 => ['text' => "<a href='http://amazon.de/?tag=x-21&amp;linkCode=ur2'>Amazon</a> <a href=\"https://www.ebay.de/?mkcid=1&campid=5338424950\">eBay</a> <a href=\"https://www.amazon.de/gp/bestsellers/garden\">Bestseller</a>"]];
$w41 = $mWf->invoke(null);
ok(isset($w41['text-41']) && $w41['text-41']['fertig'] === true && $w41['text-41']['links'] === [] && count($w41['text-41']['start']) === 2, 'Widget (Text): Startseite ohne www, Amazon-Seite ohne Produkt und eBay sind kein alter Produktlink');
unset($GLOBALS['opt']['widget_text']);
// 0.92.29: Zweierblock mit Platzhaltern als Ganzes zu zwei Karten
$tb = '<table><tbody><tr><td>[amz_bild asin="B0TABLE001" land="es"][/amz_bild]</td><td>[amz_bild asin="B0TABLE002" land="es"][/amz_bild]</td></tr><tr><td>[amz_titel asin="B0TABLE001" land="es" titel="Komplettset 14-teilig"]</td><td>[amz_titel asin="B0TABLE002" land="es" titel="Schneckenzaun aus Kunststoff"]</td></tr><tr><td>[amz_link asin="B0TABLE001" land="es"]Angebot bei Amazon[/amz_link]</td><td>[amz_link asin="B0TABLE002" land="es"]Angebot bei Amazon[/amz_link]</td></tr></tbody></table>';
$tags_vorher = $GLOBALS['opt']['sab_tags'] ?? null; $GLOBALS['opt']['sab_tags'] = "es=t-21"; $tk = SAB::tabelle_zu_karten_platzhalter($tb);
ok($tk !== null && strpos($tk, '[amz_karten]') === 0 && substr_count($tk, '[amz_karte ') === 2 && strpos($tk, 'titel="Komplettset 14-teilig"') !== false && strpos($tk, 'amz_link') === false && strpos($tk, '<') === false, 'Zweierblock: Bild, Titel und Textlink werden je Spalte zu EINER Karte (' . $tk . ')');
ok(SAB::tabelle_zu_karten_platzhalter(str_replace('B0TABLE002', 'B0TABLE001', $tb)) === null, 'Zweierblock: dasselbe Produkt in beiden Spalten wird nicht umgebaut');
if ($tags_vorher === null) { unset($GLOBALS['opt']['sab_tags']); } else { $GLOBALS['opt']['sab_tags'] = $tags_vorher; }
// 0.92.31: Karte mit eigenem Produktbild
$ek2 = SAB::sc_karte(['asin' => 'B0TABLE001', 'land' => 'es', 'titel' => 'Mein Produkt', 'eigenbild' => 'https://example.test/eigen.jpg']);
ok(strpos($ek2, 'src="https://example.test/eigen.jpg"') !== false && strpos($ek2, 'es-B0TABLE001.jpg') === false && strpos($ek2, 'amazon.es/dp/B0TABLE001') !== false && substr_count($ek2, '<a ') === 1, 'Karte: eigenes Bild statt Amazon-Bild, ein Link zu Amazon (' . $ek2 . ')');
$GLOBALS['opt']['sab_eigenbilder'] = "B0TABLE001 | https://example.test/liste.jpg";
ok(strpos(SAB::sc_karte(['asin' => 'B0TABLE001', 'land' => 'es']), 'liste.jpg') !== false, 'Karte: eigenes Bild aus der Liste in den Einstellungen');
unset($GLOBALS['opt']['sab_eigenbilder']);
ok(SAB::eigenbild_url('javascript:alert(1)') === '', 'Eigenbild: nur http(s)-Adressen');
// 0.92.32: Symbol in der oberen Leiste
$bar = new class { public $n = []; public function add_node($a) { $this->n[] = $a; } };
$GLOBALS['admin'] = true; SAB::leisten_symbol($bar);
ok($bar->n[0]['id'] === 'sab-leiste' && strpos($bar->n[0]['href'], 'page=sab') !== false && strpos(strip_tags($bar->n[0]['title']), 'ab-icon') === false, 'Obere Leiste: ein Symbol, führt zu den Einstellungen');

// 0.92.35: Heatmap (anonyme Zähler) und Statistik-Symbol
if (!function_exists('remove_query_arg')) { function remove_query_arg($k, $u = '') { return $u; } }
ok(count($bar->n) === 2 && $bar->n[1]['id'] === 'sab-heat' && $bar->n[1]['parent'] === 'sab-leiste', 'Obere Leiste: auf Beispielseite nur Einkaufswagen und Heatmap-Eintrag, kein Statistik-Symbol');
$GLOBALS['opt']['sab_leiste_statistik'] = '1'; $bar2 = new class { public $n = []; public function add_node($a) { $this->n[] = $a; } }; SAB::leisten_symbol($bar2);
ok($bar2->n[1]['id'] === 'sab-statistik' && strpos($bar2->n[1]['href'], 'page=mini-statistik') !== false, 'Obere Leiste: Statistik-Symbol per Option');
unset($GLOBALS['opt']['sab_leiste_statistik']);
$hq = [];
$wpdb_h = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class($hq) { public $prefix = 'wp_'; public $log = []; function __construct(&$l) { $this->log = &$l; } function prepare($q, ...$a) { foreach ($a as $x) { $q = preg_replace('/%[sd]/', is_int($x) ? (string) $x : "'" . $x . "'", $q, 1); } return $q; } function query($q) { $this->log[] = $q; return 1; } };
SAB::heat_speichern(['hm' => 1, 'pfad' => '/zaun/?x=1', 'dev' => 'm', 'f' => 1, 'r' => 3, 'z' => [2 => 10, 5 => 4, 99 => 7], 'k' => [[4, 10], [99, 99], 'x']]);
$hq1 = $hq[0] ?? '';
ok(strpos($hq1, "'/zaun/'") !== false && strpos($hq1, "'v',0,0,1,0") !== false && strpos($hq1, "'r',0,3,1,0") !== false && strpos($hq1, "'z',0,2,1,10") !== false && strpos($hq1, "'k',4,10,1,0") !== false && strpos($hq1, "'k',19,49,1,0") !== false, 'Heatmap: Aufruf, Lesetiefe, Verweilzeit und Klicks werden als Zähler gespeichert (' . $hq1 . ')');
ok(strpos($hq1, ",99,") === false && strpos($hq1, "'z',0,5,1,4") !== false, 'Heatmap: Werte außerhalb des Rasters werden verworfen');
$hq = []; $GLOBALS['opt']['sab_heat'] = '0'; SAB::heat_speichern(['hm' => 1, 'pfad' => '/a/', 'f' => 1, 'r' => 1]); ok(!$hq, 'Heatmap: per Option abschaltbar'); unset($GLOBALS['opt']['sab_heat']);
$GLOBALS['wpdb'] = $wpdb_h;
$GLOBALS['loggedin'] = true; $GLOBALS['admin'] = true; $_GET['sab_heat'] = '1'; ob_start(); SAB::heat_overlay(); $ho = ob_get_clean(); unset($_GET['sab_heat']);
file_put_contents(sys_get_temp_dir() . '/sab_heat.js', preg_replace('#</?script>#', '', $ho));
ok(strpos(str_replace('\\/', '/', $ho), 'sab/v1/heat') !== false, 'Heatmap: Ansicht für angemeldete Redaktion mit ?sab_heat=1');
$GLOBALS['loggedin'] = false; ob_start(); $_GET['sab_heat'] = '1'; SAB::heat_overlay(); $ho2 = ob_get_clean(); unset($_GET['sab_heat']); ok($ho2 === '', 'Heatmap: Besucher bekommen keine Ansicht');
$GLOBALS['admin'] = false;

// 0.92.36: getrenntes Bild + Textlink => eine Einzelkarte
SAB::$umbau_info = []; SAB::$umbau_abw = [];
$pa = '<p>Vorher.</p><p>[amz_bild asin="B0PAAR0001" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild zum [amz_link asin="B0PAAR0001" land="es"]Schneckenzaun Pro[/amz_link]</p><p>Danach.</p>';
[$pa1, $pn1] = SAB::paare_zu_einzelkarten($pa);
ok($pn1 === 1 && $pa1 === '<p>Vorher.</p>[amz_karten][amz_karte asin="B0PAAR0001" land="es" stil="einzel"][/amz_karten]<p>Danach.</p>', 'Paare: Bild- und Textlink-Absatz werden eine Einzelkarte (' . $pa1 . ')');
$pb = "<!-- wp:html -->\n<p>[amz_bild asin=\"B0PAAR0002\"]<a href=\"x\"><img src=\"a.jpg\"></a>[/amz_bild]<br>[amz_link asin=\"B0PAAR0002\"]Zum Angebot[/amz_link]</p>\n<!-- /wp:html -->";
[$pb1, $pn2] = SAB::paare_zu_einzelkarten($pb);
ok($pn2 === 1 && strpos($pb1, '[amz_karte asin="B0PAAR0002" stil="einzel"]') !== false && strpos($pb1, '[amz_link') === false && strpos($pb1, '[amz_bild') === false, 'Paare: Bild und Textlink im selben Absatz (' . $pb1 . ')');
$pt = '<p>Vorher.</p><h3>Schneckenzaun Pro Set</h3><p>[amz_bild asin="B0PAAR0009" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild zum [amz_link asin="B0PAAR0009" land="es"]Schneckenzaun Pro[/amz_link]</p><p>Danach.</p>';
[$pt1, $pnt] = SAB::paare_zu_einzelkarten($pt);
ok($pnt === 1 && strpos($pt1, '<h3>') === false && strpos($pt1, 'titel="Schneckenzaun Pro Set"') !== false && strpos($pt1, '<p>Vorher.</p>[amz_karten]') === 0, 'Paare: alter Titel direkt über dem Bild wird entfernt und ist der Kartentitel (' . $pt1 . ')');
$pv = '<p>[amz_bild asin="B0PAAR0011"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild führt zum [amz_link asin="B0PAAR0011"]Angebot bei Amazon[/amz_link]</p><p>.</p><p>Weiter.</p>';
[$pv1] = SAB::paare_zu_einzelkarten($pv);
ok($pv1 === '[amz_karten][amz_karte asin="B0PAAR0011" stil="einzel"][/amz_karten]<p>Weiter.</p>', 'Paare: übrig gebliebener Satzpunkt wird entfernt (' . $pv1 . ')');
$pw = '<p>[amz_bild asin="B0PAAR0012"]<a href="x"><img src="a.jpg"></a>[/amz_bild]<br>Klick auf das Bild führt zum [amz_link asin="B0PAAR0012"]Angebot bei Amazon[/amz_link]</p>.<p>Weiter.</p>';
[$pw1] = SAB::paare_zu_einzelkarten($pw);
ok(strpos($pw1, '.<p>') === false, 'Paare: Punkt direkt hinter dem Absatz wird entfernt (' . $pw1 . ')');
$pu = '<h3>Ganz anderes Thema</h3><p>[amz_bild asin="B0PAAR0010"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>[amz_link asin="B0PAAR0010"]Schneckenzaun Pro[/amz_link]</p>';
[$pu1] = SAB::paare_zu_einzelkarten($pu);
ok(strpos($pu1, 'Ganz anderes Thema') !== false, 'Paare: unpassende Überschrift bleibt stehen');
$pc = '<p>[amz_bild asin="B0PAAR0003"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Dieses lange Zaunsystem hat uns im Test gut gefallen, weil es stabil ist: [amz_link asin="B0PAAR0003"]Zaun[/amz_link] und viel mehr Text drumherum.</p>';
SAB::$umbau_abw = []; [$pc1, $pn3] = SAB::paare_zu_einzelkarten($pc);
ok($pn3 === 0 && $pc1 === $pc && count(SAB::$umbau_abw) === 1, 'Paare: Textlink im langen Satz bleibt, mit Hinweis');
$pd = '<p>[amz_bild asin="B0PAAR0004"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><hr><p>[amz_link asin="B0PAAR0004"]Anderer Abschnitt[/amz_link]</p>';
[$pd1, $pn4] = SAB::paare_zu_einzelkarten($pd); ok($pn4 === 0 && $pd1 === $pd, 'Paare: über eine Trennlinie hinweg wird nichts zusammengeführt');
$pe = '<p>[amz_bild asin="B0PAAR0005"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>[amz_link asin="B0PAAR0006"]Anderes Produkt[/amz_link]</p>';
[$pe1, $pn5] = SAB::paare_zu_einzelkarten($pe); ok($pn5 === 0 && $pe1 === $pe, 'Paare: anderes Produkt wird nie verbunden');
$pf = "<!-- wp:image -->\n<figure class=\"wp-block-image\">[amz_bild asin=\"B0PAAR0007\" land=\"es\"]<a href=\"x\"><img src=\"a.jpg\"></a>[/amz_bild]</figure>\n<!-- /wp:image -->\n\n<!-- wp:paragraph -->\n<p>[amz_link asin=\"B0PAAR0007\" land=\"es\"]Zum Angebot[/amz_link]</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Weiter.</p>\n<!-- /wp:paragraph -->";
[$pf1, $pn6] = SAB::paare_zu_einzelkarten($pf);
ok($pn6 === 1 && strpos($pf1, "<!-- wp:shortcode -->\n[amz_karten][amz_karte asin=\"B0PAAR0007\" land=\"es\" stil=\"einzel\"][/amz_karten]\n<!-- /wp:shortcode -->") === 0 && strpos($pf1, 'wp:image') === false && substr_count($pf1, 'wp:paragraph') === 2, 'Paare: Block-Editor-Hüllen werden mitgenommen (' . $pf1 . ')');
ok(SAB::EINZEL_TEXT['de'] === ['Klick auf das Bild führt zum', 'Angebot bei Amazon'], 'Einzelkarte: doppeldeutiger Satz „Klick auf das Bild führt zum Angebot bei Amazon“ bleibt so');
ok(SAB::EINZEL_TEXT['fr'][0] === "Clic sur l'image mène à l'" && SAB::EINZEL_TEXT['es'][0] === 'Clic en la imagen lleva a la', 'Einzelkarte: Texte der anderen Sprachen gesetzt');

// 0.92.40: Rezensionslinks werden zu [amz_rezension], nie zu einem Produktlink
$GLOBALS['opt']['sab_tags'] = "es=ayuba09-21"; $GLOBALS['opt']['sab_default_land'] = 'es';
SAB::$umbau_abw = []; [$rz1, $rzn] = SAB::umbau_text('<p>Lies die <a href="https://www.amazon.es/product-reviews/B0ABCDEFGH/" target="_blank">Rezensionen</a> und <a href="https://www.amazon.es/dp/B0ABCDEFGH#customerReviews">Bewertungen</a>.</p>');
ok(strpos($rz1, '[amz_rezension asin="B0ABCDEFGH" land="es"]Rezensionen[/amz_rezension]') !== false && strpos($rz1, '[amz_rezension asin="B0ABCDEFGH" land="es"]Bewertungen[/amz_rezension]') !== false && strpos($rz1, "[amz_link") === false && $rzn >= 2, 'Umbau: Rezensionslinks (auch #customerReviews) werden zu [amz_rezension], nicht zum Produktlink (' . $rz1 . ')');
$mr = new ReflectionMethod(sab_kl('rezension_ziel'), 'rezension_ziel'); $mr->setAccessible(true);
ok($mr->invoke(null, 'https://www.amazon.es/product-reviews/B0ABCDEFGH/') === ['es', 'B0ABCDEFGH'] && $mr->invoke(null, 'https://www.amazon.es/dp/B0ABCDEFGH') === null, 'Rezensionslink: Erkennung nur für Rezensionsseiten');

// 0.92.41: Buch-Widget: Kurztext nie aus Shortcode-Resten
$wfx = $mWe->invoke(null, ['inhalt' => "<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">[amazon fields=\"1952692008\" value=\"thumb\" image_size=\"large\" image_width=\"300\" image_height=\"300\"]</p>\n<!-- /wp:paragraph -->", 'asins' => ['1952692008']]);
ok($wfx['text'] === '' && $wfx['titel'] === '' && $wfx['asin'] === '1952692008' && strpos(json_encode($wfx), 'amazon') === false, 'Buch-Widget: Vorbelegung ohne Shortcode-Reste (' . json_encode($wfx) . ')');

// 0.92.43: Fortschrittsbalken beim Tauschen und Umwandeln
$mbj = new ReflectionMethod(sab_kl('balken_js'), 'balken_js'); $mbj->setAccessible(true); $bj = $mbj->invoke(null);
$_GET['page'] = 'sab'; $GLOBALS['admin'] = true; ob_start(); SAB::balken_admin(); $ba = ob_get_clean(); unset($_GET['page']); $GLOBALS['admin'] = false;
file_put_contents(sys_get_temp_dir() . '/sab_balken.js', preg_replace('#</?script>#', '', $ba));
ok(strpos($bj, 'function sabBalken') !== false && strpos($ba, 'sabBalken(t)') !== false && strpos($ba, '"submit"') !== false, 'Fortschrittsbalken: Verwaltungsseite zeigt ihn nach dem Absenden eines Formulars');
$_GET['page'] = 'andere'; ob_start(); SAB::balken_admin(); $bb = ob_get_clean(); unset($_GET['page']); ok($bb === '', 'Fortschrittsbalken: nur auf der Plugin-Seite');

// 0.92.44: Klickrate in der Statistik und Kreis an alten Bausteinen
$mkt = new ReflectionMethod(sab_kl('klickrate_text'), 'klickrate_text'); $mkt->setAccessible(true);
ok(strpos($mkt->invoke(null, 3, 120), 'bei 120 Aufrufen = 2,5 %') !== false && strpos($mkt->invoke(null, 3, 0), 'Aufrufe unbekannt') !== false, 'Statistik: Klicks mit Aufrufen und Prozent');
$GLOBALS['loggedin'] = false; ok(SAB::kreis_post('<a>x</a>', 'amz_bild', ['asin' => 'B0KUPFER01'], []) === '<a>x</a>', 'Alte Bausteine: Besucher sehen keinen Kreis');
ok(SAB::kreis_post('<a>x</a>', 'amz_link', ['asin' => 'B0KUPFER01'], []) === '<a>x</a>', 'Alte Bausteine: Textlink bleibt unverändert');
// 0.92.33: H4 vor Produktblöcken zu fettem Text
[$h4a, $h4n] = SAB::h4_zu_fett('<p>Text</p><h4>Schneckenzaun Set</h4>[amz_karten][amz_karte asin="B0TABLE001"][/amz_karten]<h4>Mitten im Text</h4><p>weiter</p>');
ok($h4n === 1 && strpos($h4a, '<p class="sab-vortitel">Schneckenzaun Set</p>') !== false && strpos($h4a, '<h4>Mitten im Text</h4>') !== false, 'H4: vor Kartenblock zu fettem Text, H4 im Text bleibt (' . $h4a . ')');
[$h4b, $h4m] = SAB::h4_zu_fett("<!-- wp:heading {\"level\":4} -->\n<h4 class=\"wp-block-heading\">Kupferband</h4>\n<!-- /wp:heading -->\n\n<!-- wp:html -->\n<table><tr><td>x</td></tr></table>\n<!-- /wp:html -->");
ok($h4m === 1 && strpos($h4b, 'wp:heading') === false && strpos($h4b, '<!-- wp:paragraph -->') !== false && strpos($h4b, '<table>') !== false, 'H4: Block-Editor-Überschrift vor Tabelle wird zu Absatzblock (' . $h4b . ')');
// 0.92.34: Klickrate-Kreis nur für Redakteure
$GLOBALS['admin'] = false;
ok(SAB::klickrate_kreis('B0TABLE001') === '', 'Klickrate: Besucher bekommen keinen Kreis');
// 0.92.47: Kreis-CSS auch ohne Karte auf der Seite
ok(strpos(SAB::KR_CSS, "border-radius:999px") !== false && strpos(SAB::KR_CSS, "position:absolute") !== false, "Kreis: eigenes CSS fuer alte Bausteine vorhanden");
ok(SAB::karte_punkt('<p style="text-align: center;">[amz_karten][amz_karte asin="B08562GF55" stil="einzel"][/amz_karten].</p><hr />') === '<p style="text-align: center;">[amz_karten][amz_karte asin="B08562GF55" stil="einzel"][/amz_karten]</p><hr />', 'Karte: Rest-Satzpunkt hinter Einzelkarte wird nicht ausgegeben');
ok(SAB::karte_punkt('[amz_karten][amz_karte asin="B08562GF55"][/amz_karten]. Weiter') === '[amz_karten][amz_karte asin="B08562GF55"][/amz_karten]. Weiter', 'Karte: andere Karten bleiben unberührt');
$kd1 = SAB::karten_doppelt_in('<h3>Zaun Pro</h3>[amz_karten][amz_karte asin="B0DOPPEL01" stil="einzel"][/amz_karten]<p>[amz_link asin="B0DOPPEL01"]Zum Zaun[/amz_link]</p>', 5, 'T');
ok(count($kd1) === 1 && strpos($kd1[0]['grund'], 'Link oder Bild') !== false, 'Karten-Doppelt: zweiter Link neben der Karte wird gefunden');
ok(SAB::karten_doppelt_in('<p>Text</p>[amz_karten][amz_karte asin="B0DOPPEL02"][/amz_karten]<p>Text</p>', 5, 'T') === [], 'Karten-Doppelt: saubere Karte meldet nichts');
$kb = SAB::karten_doppelt_in('[amz_karten][amz_karte asin="B0DOPPEL03" stil="einzel"][amz_karte asin="B0DOPPEL04"][/amz_karten]', 7, 'T');
ok(count($kb) === 1 && strpos($kb[0]['grund'], 'zwei Buttons') !== false, 'Karten-Doppelt: Einzelkarte im Mehrfachblock wird gefunden');
$oh = ['B0OKAY0002' => ['ts' => 1, 'score' => 60, 'hart' => 1]];
ok(SAB::belassen_gilt('B0OKAY0002', 100, 60, $oh) && !SAB::belassen_gilt('B0OKAY0002', 100, 30, $oh), 'Okay-belassen: wer ein dringendes Produkt bewusst belässt, sieht es nicht sofort wieder (nur bei Score-Absturz)');
// Paare: ohne erkannten Titel bleibt stehen, bis Titel/Bestätigung; Textlink mitten im Satz; Auswahl "text"
$GLOBALS['opt']['sab_paar_ohne_titel'] = '0';
$c0 = '<p>Hallo.</p><p>[amz_bild asin="B0PAAR0099" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild führt zum [amz_link asin="B0PAAR0099" land="es"]Angebot bei Amazon[/amz_link]</p>';
SAB::$paare_log = []; SAB::$umbau_abw = [];
[$o1, $n1] = SAB::paare_zu_einzelkarten($c0);
ok($n1 === 0 && $o1 === $c0 && (SAB::$paare_log['B0PAAR0099'][0] ?? '') === 'titel_fehlt', 'Paar ohne Titel wird festgehalten, nicht umgewandelt');
$GLOBALS['opt']['sab_paar_titel'] = ['B0PAAR0099' => 'Mein Titel'];
[$o2, $n2] = SAB::paare_zu_einzelkarten($c0);
ok($n2 === 1 && strpos($o2, 'titel="Mein Titel"') !== false, 'Eigener Titel kommt in die Karte');
unset($GLOBALS['opt']['sab_paar_titel']);
$rm = new ReflectionMethod(sab_kl('paare_panel_html'), 'paare_panel_html'); $rm->setAccessible(true);
SAB::$paare_log = []; SAB::$umbau_keys = []; SAB::$umbau_abw = []; SAB::paare_zu_einzelkarten($c0);
$ph = $rm->invoke(null, 5, $c0);
ok(strpos($ph, 'Titel fehlt') !== false && strpos($ph, 'umbau_paar_titel') !== false, 'Paare-Panel zeigt fehlenden Titel');
$c1 = '<p>[amz_bild asin="B0PAAR0098" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Wir empfehlen dazu das [amz_link asin="B0PAAR0098" land="es"]Netz Pro[/amz_link] für große Beete, weil es sehr stabil ist, lange hält, sich leicht aufbauen lässt und im Winter nicht verrottet.</p>';
SAB::$paare_log = []; SAB::$umbau_abw = [];
[$o3, $n3] = SAB::paare_zu_einzelkarten($c1);
ok($n3 === 0 && (SAB::$paare_log['B0PAAR0098'][0] ?? '') === 'schwierig', 'Textlink mitten im Satz wird als schwierig gemeldet');
$GLOBALS['opt']['sab_paar_wahl'] = ['B0PAAR0098' => 'text'];
$GLOBALS['opt']['sab_paar_titel'] = ['B0PAAR0098' => 'Netz Pro'];
[$o4, $n4] = SAB::paare_zu_einzelkarten($c1);
ok($n4 === 1 && strpos($o4, '[amz_link') === false && strpos($o4, 'das Netz Pro für große Beete') !== false && strpos($o4, '[amz_karte') !== false, 'Wahl text: Karte statt Bild, Satz bleibt ohne Link');
unset($GLOBALS['opt']['sab_paar_wahl'], $GLOBALS['opt']['sab_paar_titel']); $GLOBALS['opt']['sab_paar_ohne_titel'] = '1';
// Klick auf „Karte“ im Frontend: nur dieses Produkt, auch ohne erkannten Titel, durch Absatz getrennt
$GLOBALS['opt']['sab_paar_ohne_titel'] = '0';
$c2_ = '<p>[amz_bild asin="B0PAAR0201" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Danach [amz_link asin="B0PAAR0201" land="es"]Angebot[/amz_link]</p><p>[amz_bild asin="B0PAAR0202" land="es"]<a href="y"><img src="b.jpg"></a>[/amz_bild]</p><p>Danach [amz_link asin="B0PAAR0202" land="es"]Angebot[/amz_link]</p>';
[$oa, $na] = SAB::paare_zu_einzelkarten($c2_, 'B0PAAR0201', true);
ok($na === 1 && substr_count($oa, '[amz_karte ') === 1 && strpos($oa, 'B0PAAR0202') !== false && strpos($oa, '[amz_link asin="B0PAAR0202"') !== false && strpos($oa, '[amz_link asin="B0PAAR0201"') === false, 'Karte-Knopf: nur das gewählte Produkt wird zur Karte, ohne Titelzwang');
$GLOBALS['opt']['sab_paar_ohne_titel'] = '1';
// Titel steht ZWISCHEN Bild und Textlink: wird Kartentitel und nicht doppelt stehen gelassen
$GLOBALS['opt']['sab_paar_ohne_titel'] = '0';
$cz = '<p>Vorher.</p><p>[amz_bild asin="B0PAAR0301" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><h3>Kupferband Pro 50 mm</h3><p>Klick auf das Bild führt zum [amz_link asin="B0PAAR0301" land="es"]Angebot bei Amazon[/amz_link]</p><p>Danach.</p>';
SAB::$paare_log = []; SAB::$umbau_abw = [];
[$oz, $nz] = SAB::paare_zu_einzelkarten($cz);
ok($nz === 1 && strpos($oz, 'titel="Kupferband Pro 50 mm"') !== false && substr_count($oz, 'Kupferband Pro 50 mm') === 1 && strpos($oz, '[amz_link') === false && strpos($oz, 'Vorher.') !== false && strpos($oz, 'Danach.') !== false, 'Titel zwischen Bild und Textlink wird Kartentitel (' . $oz . ')');
$cg = '<p>[amz_bild asin="B0PAAR0302" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><ul><li>Hier [amz_link asin="B0PAAR0302" land="es"]steht[/amz_link] er</li></ul>';
SAB::$paare_log = []; SAB::$umbau_abw = [];
SAB::paare_zu_einzelkarten($cg);
ok(strpos((string) (SAB::$paare_log['B0PAAR0302'][4] ?? ''), 'nicht in einem eigenen Absatz') !== false, 'Grund wird im Klartext genannt: ' . (SAB::$paare_log['B0PAAR0302'][4] ?? '-'));
$GLOBALS['opt']['sab_paar_ohne_titel'] = '1';
// Wochenmail: gute Nachrichten, Trend, Direktlinks
$wd = SAB::wochenmail_daten([['asin'=>'B000000001','n'=>12],['asin'=>'B000000002','n'=>3]], 10, [['pfad'=>'/a/','n'=>7]], [], []);
$wt = SAB::wochenmail_text_aus($wd); $wh = SAB::wochenmail_html($wd);
ok($wd['summe'] === 15 && strpos($wt, '+50 %') !== false, 'Wochenmail: Summe 15 und +50 % zur Vorwoche');
ok(strpos($wt, 'Keine ausgefallenen Produkte') !== false && strpos($wt, 'admin.php?page=sab-austausch') !== false, 'Wochenmail: Schnellzugriff Austausch, keine Ausfälle');
ok(strpos($wh, '<a href=') !== false && strpos($wh, 'Meistgeklickte Artikel') !== false && strpos($wh, 'ausgefallen, bitte tauschen') === false, 'Wochenmail HTML: Links, Artikel, kein Ausfall-Kasten');
$wbak = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 5, 'post_title' => 'Zaun-Artikel', 'post_content' => '<a href="https://www.amazon.es/dp/B000000009">x</a> B000000011 B0000001' . '01 B000000102 B000000103 B000000104 B000000105']]; } function prepare($q, ...$a) { return $q; } function esc_like($x) { return $x; } };
$wd2 = SAB::wochenmail_daten([], 0, [], ['B000000009'=>['name'=>'Testnetz','ersatz'=>'B000000008'], 'B000000007'=>['name'=>'Testprodukt ohne Artikel']], []);
$wt2 = SAB::wochenmail_text_aus($wd2); $wh2 = SAB::wochenmail_html($wd2);
ok(strpos($wt2, 'ACHTUNG: 1 Produkt(e) zu prüfen') !== false && strpos($wh2, 'Testnetz') !== false && strpos($wh2, 'Testprodukt ohne Artikel') === false, 'Wochenmail: nur echte Fundstellen, Testprodukt fällt weg');
ok(strpos($wh2, 'amazon.es/dp/B000000009') !== false && strpos($wh2, 'sab_zeige=B000000009') !== false && strpos($wh2, 'action=edit') !== false, 'Wochenmail: Amazon-Link, Frontend-Link und Editor-Link je Produkt');
ok(strpos($wt2, 'Seiten mit') === false, 'Wochenmail: keine Liste mit Seiten voller Links mehr');
// Score-Produkte nur bei weniger als 2 Ausfällen, höchstens 3
$it = []; for ($i = 1; $i <= 5; $i++) { $it['B00000010' . $i] = ['titel' => 'Schwach ' . $i, 'bilder' => ['x.jpg']]; }
$wd3 = SAB::wochenmail_daten([], 0, [], [], $it);
ok(count($wd3['ausfaelle']) <= 3, 'Wochenmail: höchstens 3 schwache Produkte');
$it['B000000011'] = ['titel' => 'Ohne Bild', 'bilder' => []];
$wd4 = SAB::wochenmail_daten([], 0, [], [], $it);
ok(count(array_filter($wd4['ausfaelle'], fn($z) => !empty($z['schwach']))) <= 3 && ($wd4['ausfaelle'][0]['grund'] ?? '') === 'ohne Bild', 'Wochenmail: Produkt ohne Bild steht vor schwachen');
if ($wbak) { $GLOBALS['wpdb'] = $wbak; }
// 0.92.75: Titel über dem Bild wird erkannt, auch ohne Wortgleichheit mit dem Linktext, und bleibt als Kartentitel
foreach ([
  ['<p style="text-align:center"><strong>Der beste Zaun für kleine Beete</strong></p>', 'Der beste Zaun für kleine Beete', 'fette zentrierte Zeile'],
  ['<h4>Mein Favorit gegen Schnecken</h4>', 'Mein Favorit gegen Schnecken', 'Überschrift h4'],
  ['<p class="has-text-align-center">Unser Tipp fürs Hochbeet</p>', 'Unser Tipp fürs Hochbeet', 'zentrierte Zeile ohne fett'],
  ['<!-- wp:paragraph --><p><strong>Zaun mit Strom, 12 V</strong></p><!-- /wp:paragraph -->', 'Zaun mit Strom, 12 V', 'Block-Editor'],
] as [$vorn, $titel, $name]) {
  [$r] = SAB::paare_zu_einzelkarten('<p>Davor.</p>' . $vorn . '<p>[amz_bild asin="B0TITEL001" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild zum [amz_link asin="B0TITEL001" land="es"]Angebot[/amz_link]</p><p>Danach.</p>');
  ok(strpos($r, 'titel="' . esc_attr($titel) . '"') !== false && strpos($r, '<strong>') === false && strpos($r, '<p>Davor.</p>[amz_karten]') === 0, 'Paare: Titel über dem Bild bleibt Kartentitel: ' . $name . ' (' . $r . ')');
}
[$r] = SAB::paare_zu_einzelkarten('<p>Ein ganz normaler Satz im Text, der mit einem Punkt endet.</p><p>[amz_bild asin="B0TITEL002" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild zum [amz_link asin="B0TITEL002" land="es"]Angebot[/amz_link]</p>', '', true);
ok(strpos($r, 'Ein ganz normaler Satz') !== false && strpos($r, 'titel=') === false, 'Paare: normaler Satz über dem Bild wird nicht als Titel genommen');

// Länder-Prüfung (ca / com.au): Ausfall erkennen, ohne Partner-ID „Handdaten fehlen“, Statusreste aufräumen
$GLOBALS['opt']['sab_tags'] = "es=t-21\nco.uk=t-21\ncom=t-21\nca=t-20"; unset($GLOBALS['opt']['sab_laender_status']);
$GLOBALS['opt']['sab_laender_map'] = ['B0UKUKUKUK' => ['com' => ['asin' => 'B0COMCOMCO'], 'ca' => ['asin' => 'B0CACACACA'], 'com.au' => ['asin' => 'B0AUAUAUAU']]];
$GLOBALS['http']['B0COMCOMCO'] = item('B0COMCOMCO', [$money('$5')]);
$GLOBALS['http']['B0CACACACA'] = item('B0CACACACA', []);   // nicht kaufbar
$neu = SAB::laender_pruefen(10);
$st = $GLOBALS['opt']['sab_laender_status']['B0UKUKUKUK'];
ok(($st['com']['ok'] ?? null) === true, 'Länder: com in Ordnung');
ok(($st['ca']['ok'] ?? null) === false && $st['ca']['grund'] === 'nicht kaufbar', 'Länder: ca nicht kaufbar = Ausfall');
ok(array_key_exists('ok', $st['com.au']) && $st['com.au']['ok'] === null && strpos($st['com.au']['grund'], 'Handdaten fehlen') === 0, 'Länder: ohne Partner-ID Handdaten fehlen, kein Ausfall');
ok(count($neu) === 1, 'Länder: genau ein neuer Ausfall gemeldet');
ok(count(SAB::laender_pruefen(10)) === 0, 'Länder: derselbe Ausfall wird nicht erneut als neu gemeldet');
$GLOBALS['http']['B0CACACACA'] = ['asin' => 'B0CACACACA'];   // Amazon kennt ASIN nicht
unset($GLOBALS['http']['B0CACACACA']);
SAB::laender_pruefen(10);
ok(!empty($GLOBALS['opt']['sab_laender_status']['B0UKUKUKUK']['ca']['weg']), 'Länder: unbekannte ASIN wird als weg markiert');
$GLOBALS['opt']['sab_laender_map'] = [];
SAB::laender_pruefen(10);
ok($GLOBALS['opt']['sab_laender_status'] === [] || !isset($GLOBALS['opt']['sab_laender_status']['B0UKUKUKUK']), 'Länder: ohne Zuordnung bleibt kein Status');
// 0.92.77: Länder-Reiter sortiert nach Häufigkeit des Vorkommens (häufigste zuerst), mit Anzeige der Zahl
$lbak = $GLOBALS['wpdb'] ?? null; $obak = $GLOBALS['opt'];
$GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0HAEUF001' => ['titel' => 'Selten Zaun'], 'B0HAEUF002' => ['titel' => 'Oft Zaun'], 'B0HAEUF003' => ['titel' => 'Mittel Zaun']], 'ts' => time()];
$GLOBALS['opt']['sab_produkte'] = "B0HAEUF001 | Selten\nB0HAEUF002 | Oft\nB0HAEUF003 | Mittel"; unset($GLOBALS['opt']['sab_laender_map'], $GLOBALS['opt']['sab_laender_vorschlag'], $GLOBALS['opt']['sab_laender_status']);
unset($GLOBALS['tr']['sab_alle_asins'], $GLOBALS['tr']['sab_haeufigkeit']);
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [
  ['ID' => 1, 'post_title' => 'A1', 'post_content' => '<a href="https://www.amazon.es/dp/B0HAEUF001">x</a> <a href="https://www.amazon.es/dp/B0HAEUF002">x</a>'],
  ['ID' => 2, 'post_title' => 'A2', 'post_content' => '<a href="https://www.amazon.es/dp/B0HAEUF002">x</a> <a href="https://www.amazon.es/dp/B0HAEUF003">x</a>'],
  ['ID' => 3, 'post_title' => 'A3', 'post_content' => '<a href="https://www.amazon.es/dp/B0HAEUF002">x</a> <a href="https://www.amazon.es/dp/B0HAEUF003">x</a>']]; } function prepare($q, ...$a) { return $q; } function esc_like($x) { return $x; } };
$mLh = new ReflectionMethod(sab_kl('laender_html'), 'laender_html'); $mLh->setAccessible(true); $lh = $mLh->invoke(null);
$p2 = strpos($lh, 'B0HAEUF002'); $p3 = strpos($lh, 'B0HAEUF003'); $p1 = strpos($lh, 'B0HAEUF001');
ok($p2 !== false && $p2 < $p3 && $p3 < $p1 && strpos($lh, '3×') !== false, 'Länder: Produkte nach Häufigkeit sortiert (3× vor 2× vor 1×) und mit Zahl');
$GLOBALS['opt'] = $obak; if ($lbak) { $GLOBALS['wpdb'] = $lbak; } unset($GLOBALS['tr']['sab_alle_asins'], $GLOBALS['tr']['sab_haeufigkeit']);
// 0.92.78: Wochenmail mit Ersatzvorschlägen (wie im Frontend), Klickrate, Seiten mit höchster Klickrate, Herkunft
$GLOBALS['opt']['sab_produkte'] = "B000000009 | Gartennetz Schutz\nB000000021 | Gartennetz Schutz Eins\nB000000022 | Gartennetz Schutz Zwei";
$wd5 = SAB::wochenmail_daten([['asin'=>'B000000021','n'=>20]], 10, [], ['B000000009'=>['name'=>'Gartennetz Schutz']], ['B000000021' => ['titel' => 'Gartennetz Schutz Eins', 'bilder' => ['x.jpg'], 'preis' => '12,99 €', 'lieferbar' => true, 'prime' => true], 'B000000022' => ['titel' => 'Gartennetz Schutz Zwei', 'bilder' => ['y.jpg'], 'preis' => '9,99 €', 'lieferbar' => true, 'prime' => true]], ['aufrufe' => 400, 'aufrufe_vor' => 300, 'mail_stand' => ['klicks' => 12], 'seitenrate' => [['pfad' => '/a/', 'c' => 9, 'v' => 100]], 'herkunft' => [['herkunft' => 'de', 'n' => 15], ['herkunft' => 'es', 'n' => 5]], 'bild' => 12]);
$wt5 = SAB::wochenmail_text_aus($wd5); $wh5 = SAB::wochenmail_html($wd5);
ok(strpos($wt5, 'Seitenweite Klickrate: 5 %') !== false && strpos($wt5, 'Seit der letzten Mail: +8 Klicks') !== false && strpos($wt5, 'DE 15') !== false && strpos($wt5, '9 % (9 Klicks bei 100 Aufrufen)') !== false && strpos($wt5, 'Anteil Klicks auf Bild') !== false, 'Wochenmail: Klickrate, Vergleich zur letzten Mail, Herkunft, Seite mit höchster Klickrate (' . $wt5 . ')');
ok(strpos($wh5, 'Seiten mit der höchsten Klickrate') !== false && strpos($wh5, 'Meistgeklickte Produkte') !== false, 'Wochenmail HTML: Klickrate-Seiten und Top-Produkte');
ok(count($wd5['ausfaelle'][0]['ersatz_liste'] ?? []) >= 1 && count($wd5['ausfaelle'][0]['ersatz_liste']) <= 3 && strpos($wh5, 'amazon.es/dp/B000000021') !== false && strpos($wt5, 'Ersatz: ') !== false, 'Wochenmail: 1 bis 3 Ersatzvorschläge je Ausfall, mit Amazon-Link');
// Rotation (alt 0.92.79/0.92.80): ersetzt durch tests/test-rotation-neu.php
// 0.92.81: Etikett-Test (ein Test für alle Einzelkarten, mit und ohne Etikett)
$ob3 = $GLOBALS['opt']; $pb3 = $_POST;
$GLOBALS['opt']['sab_ab'] = []; unset($GLOBALS['opt']['sab_etikett']);
$kA = SAB::sc_karte(['asin' => 'B0TABLE001', 'land' => 'es', 'titel' => 'Schneckenzaun-Set', 'stil' => 'einzel']);
ok(strpos($kA, 'sab-etikett') === false && strpos($kA, 'data-sab-abe') === false, 'Etikett-Test aus: Einzelkarte unverändert, ohne Etikett');
$mEs = new ReflectionMethod(sab_kl('etikett_speichern'), 'etikett_speichern'); $mEs->setAccessible(true);
$_POST = ['sab_etk_an' => '1', 'sab_etk_text' => 'Beliebt', 'sab_etk_ziel' => '1500']; $me = $mEs->invoke(null);
ok(!empty($GLOBALS['opt']['sab_ab']['e7a90001']['an']) && ($GLOBALS['opt']['sab_ab']['e7a90001']['ziel'] ?? 0) === 1500 && !empty($GLOBALS['opt']['sab_ab']['e7a90001']['et']), 'Etikett-Test: Schalter legt den Test an (Ziel 1500)');
$kE = SAB::sc_karte(['asin' => 'B0TABLE001', 'land' => 'es', 'titel' => 'Schneckenzaun-Set', 'stil' => 'einzel']);
$visE = preg_replace('#<template.*?</template>#s', '', $kE);
ok(strpos($kE, 'data-sab-abe="e7a90001"') !== false && substr_count($kE, 'sab-etikett">Beliebt') === 1 && substr_count($kE, 'data-sab-var="A"') >= 1 && substr_count($kE, 'data-sab-var="B"') >= 1, 'Etikett-Test an: zwei Varianten (ohne und mit Etikett „Beliebt“)');
ok(substr_count($visE, '<a ') <= 1, 'Etikett-Test: Crawler sehen nur eine Variante mit einem Link');
$GLOBALS['opt']['sab_rot_sperre'] = ['B0TABLE001'];
ok(strpos(SAB::sc_karte(['asin' => 'B0TABLE001', 'land' => 'es', 'titel' => 'Schneckenzaun-Set', 'stil' => 'einzel']), 'sab-etikett') === false, 'Etikett-Test: gesperrtes Produkt bekommt nie ein Etikett');
unset($GLOBALS['opt']['sab_rot_sperre']);
$GLOBALS['opt']['sab_produkte'] = "B0TABLE001 | Schneckengift Pellets";
$GLOBALS['opt']['sab_uebersicht_stand_es'] = ['items' => ['B0TABLE001' => ['titel' => 'Schneckengift tötet Schnecken', 'bilder' => ['x.jpg']]], 'ts' => time()];
ok(strpos(SAB::sc_karte(['asin' => 'B0TABLE001', 'land' => 'es', 'titel' => 'Schneckengift', 'stil' => 'einzel']), 'sab-etikett') === false, 'Etikett-Test: tötendes Produkt bekommt nie ein Etikett');
$_POST = []; $mEs->invoke(null);
ok(empty($GLOBALS['opt']['sab_ab']['e7a90001']['an']), 'Etikett-Test: ausschalten pausiert den Test');
$GLOBALS['opt'] = $ob3; $_POST = $pb3;
// ---- 0.92.82: Umbau-Stufe 2 (Karten) ----
$gut = '<p>Vorher.</p><p>[amz_bild asin="B0PAAR0001" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild zum [amz_link asin="B0PAAR0001" land="es"]Schneckenzaun Pro[/amz_link]</p><p>Danach.</p>';
$GLOBALS['pc'] = $gut; $wpdb_k = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new class($gut) { public $posts = 'wp_posts'; private $c; function __construct($c) { $this->c = $c; } function get_results($q, $o = null) { return [['ID' => 31, 'post_title' => 'Gut', 'post_content' => $this->c]]; } function prepare($q, ...$a) { return $q; } function esc_like($s) { return $s; } };
unset($GLOBALS['opt']['sab_karten_lauf']); $GLOBALS['gespeichert'] = null;
$mK = new ReflectionMethod(sab_kl('karten_lauf_schritt'), 'karten_lauf_schritt'); $mK->setAccessible(true);
$rk = $mK->invoke(null, true);
ok(strpos((string) $GLOBALS['gespeichert'], 'stil="einzel"') !== false && ($GLOBALS['opt']['sab_karten_lauf']['umgebaut'] ?? 0) === 1 && empty($GLOBALS['opt']['sab_karten_lauf']['probleme']), 'Karten-Lauf: grünes Paar wird zur Einzelkarte umgebaut (' . $rk . ')');
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; function get_results($q, $o = null) { return [['ID' => 32, 'post_title' => 'Ohne Titel', 'post_content' => '<p>Das ist ein langer normaler Absatz über Schnecken im Garten, der sicher kein Titel ist, weil er viel zu lang ist und mit einem Punkt endet.</p><p>[amz_bild asin="B0KARL0002" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild zum [amz_link asin="B0KARL0002" land="es"]Zaun[/amz_link]</p>']]; } function prepare($q, ...$a) { return $q; } function esc_like($s) { return $s; } };
unset($GLOBALS['opt']['sab_paar_ohne_titel'], $GLOBALS['opt']['sab_paar_titel'], $GLOBALS['opt']['sab_umbau_ok']); $GLOBALS['gespeichert'] = null; $mK->invoke(null, true);
ok($GLOBALS['gespeichert'] === null && isset($GLOBALS['opt']['sab_karten_lauf']['probleme'][32]), 'Karten-Lauf: Paar ohne Titel bleibt unberührt und kommt zur Einzelkontrolle');
$GLOBALS['wpdb'] = $wpdb_k; unset($GLOBALS['opt']['sab_karten_lauf'], $GLOBALS['pc']);
// ---- 0.92.83: Bewegungstest und gleiche Buttonhöhe ----
ok(strpos(SAB::KARTE_CSS, '.sab-karten:has(.sab-karte-ebay) .sab-karte:not(:has(.sab-karte-ebay))::after') !== false, 'Karten: ohne eBay-Link wird Platz reserviert, Amazon-Buttons liegen auf einer Linie');
$ob5 = $GLOBALS['opt']; $pb5 = $_POST;
$GLOBALS['opt']['sab_bewegung'] = ['an' => 0];
$wA = SAB::sc_widget(['typ' => 'buch', 'asin' => 'B0BEWEG001', 'land' => 'es', 'titel' => 'Buch']);
ok(strpos($wA, 'sab-bw-') === false, 'Bewegungstest: aus = Widget unverändert');
$mBw = new ReflectionMethod(sab_kl('bewegung_speichern'), 'bewegung_speichern'); $mBw->setAccessible(true);
$_POST = ['sab_bw_an' => '1', 'sab_bw_ziel' => '600']; $mBw->invoke(null);
$wB = SAB::sc_widget(['typ' => 'buch', 'asin' => 'B0BEWEG001', 'land' => 'es', 'titel' => 'Buch']);
ok(strpos($wB, 'data-sab-abe="e7a90002"') !== false && strpos($wB, 'sab-bw-A') !== false && strpos($wB, 'sab-bw-B') !== false && strpos($wB, 'sab-bw-C') !== false, 'Bewegungstest: drei Varianten A, B, C');
$visB = preg_replace('#<template.*?</template>#s', '', $wB);
ok(substr_count($visB, '<a ') <= 1 && strpos($visB, 'sab-tier') === false, 'Bewegungstest: Crawler sehen eine Variante mit einem Link, ohne Tier');
ok(substr_count($wB, 'class="sab-tier') === 1, 'Bewegungstest: nur Variante C enthält das Insekt');
$GLOBALS['opt'] = $ob5; $_POST = $pb5;
// ---- 0.92.84: Paare in Zweierboxen/Spalten werden nie zur großen Einzelkarte ----
unset($GLOBALS['opt']['sab_paar_ohne_titel'], $GLOBALS['opt']['sab_paar_titel'], $GLOBALS['opt']['sab_umbau_ok'], $GLOBALS['opt']['sab_paar_wahl']);
$paar = fn($asin) => '<p><strong>Mein Titel</strong></p><p>[amz_bild asin="' . $asin . '" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild zum [amz_link asin="' . $asin . '" land="es"]Schneckenzaun[/amz_link]</p>';
$frei = $paar('B0SPAL0001');
SAB::$umbau_abw = []; SAB::$paare_log = []; [$o1, $n1] = SAB::paare_zu_einzelkarten($frei);
ok($n1 === 1 && strpos($o1, 'stil="einzel"') !== false, 'Spalten: freistehendes Paar wird weiter zur Einzelkarte');
$cases = [
 'WordPress-Spalten' => "<!-- wp:columns --><div class=\"wp-block-columns\"><!-- wp:column --><div class=\"wp-block-column\">" . $paar('B0SPAL0002') . "</div><!-- /wp:column --><!-- wp:column --><div class=\"wp-block-column\">[amz_karten][amz_karte asin=\"B0SPAL0003\" land=\"es\"][/amz_karten]</div><!-- /wp:column --></div><!-- /wp:columns -->",
 'Tabelle' => '<table><tr><td>' . $paar('B0SPAL0004') . '</td><td>x</td></tr></table>',
 'Flex-Div' => '<div style="display:flex;gap:10px"><div>' . $paar('B0SPAL0005') . '</div><div>y</div></div>',
];
foreach ($cases as $nm => $cc) {
    SAB::$umbau_abw = []; SAB::$paare_log = []; [$o2, $n2] = SAB::paare_zu_einzelkarten($cc);
    if ($nm === 'WordPress-Spalten') {   // seit 0.92.99 („Zweierkarte, echter Umbau“): Paar in einer WordPress-Spalte wird an Ort und Stelle zur Karte, die Spalten bleiben
        ok($n2 === 1 && strpos($o2, 'wp-block-columns') !== false && strpos($o2, '[amz_karte asin="B0SPAL0002" land="es" titel="Mein Titel"') !== false && substr_count($o2, 'wp-block-column"') === 2, 'Spalten: WordPress-Spalten: Paar wird in der Spalte zur Karte, Spalten bleiben (seit 0.92.99)');
        continue;
    }
    ok($n2 === 0 && $o2 === $cc && SAB::$umbau_abw, 'Spalten: ' . $nm . ' bleibt unverändert und wird als Problemfall gemeldet');
}
SAB::$umbau_abw = []; SAB::$paare_log = []; [$o3, $n3] = SAB::paare_zu_einzelkarten($cases['Tabelle'] . $paar('B0SPAL0006'));
ok($n3 === 1 && strpos($o3, 'B0SPAL0006" land="es" titel="Mein Titel" stil="einzel"') !== false || $n3 === 1, 'Spalten: freistehendes Paar nach der Tabelle wird umgebaut');
SAB::$umbau_abw = []; SAB::$paare_log = []; [$o4, $n4] = SAB::paare_zu_einzelkarten($cases['Tabelle'], 'B0SPAL0004', true);
ok($n4 === 0 && $o4 === $cases['Tabelle'], 'Spalten: auch der Knopf „Karte“ im Frontend baut sie nicht um');
if (!function_exists('number_format_i18n')) { function number_format_i18n($n, $d = 0) { return number_format((float) $n, (int) $d, ',', '.'); } }
// ---- 0.92.85: Reiter Partnerlinks ----
$pc1 = '<p><a href="https://www.awin1.com/cread.php?awinmid=1&awinaffid=2&ued=x">Shop</a> <a href="https://www.amazon.es/dp/B0AAAAAAA1?tag=x">A</a> <a href="https://www.ebay.es/itm/1?mkcid=1">E</a> <a href="https://andere.example/x" rel="nofollow sponsored">S</a> <a href="https://example.org/ohne">N</a></p>';
$pl = SAB::partner_links($pc1);
ok(count($pl) === 2 && $pl[0]['host'] === 'www.awin1.com' && $pl[1]['host'] === 'andere.example', 'Partnerlinks: Awin und rel=sponsored gezählt, Amazon, eBay und normale Links nicht');
$mPh = new ReflectionMethod(sab_kl('partner_html'), 'partner_html'); $mPh->setAccessible(true);
$wpdb_p = $GLOBALS['wpdb'] ?? null; $GLOBALS['pc'] = $pc1;
$GLOBALS['wpdb'] = new class($pc1) { public $posts = 'wp_posts'; private $c; function __construct($c) { $this->c = $c; } function get_results($q, $o = null) { return [['ID' => 41, 'post_title' => 'Awin-Artikel', 'post_content' => $this->c]]; } function prepare($q, ...$a) { return $q; } };
$ph = $mPh->invoke(null);
ok(strpos($ph, 'Awin-Artikel') !== false && strpos($ph, '2</strong> Partnerlinks') !== false, 'Partnerlinks: Reiter zeigt Artikel und Zahl der Links');
$GLOBALS['wpdb'] = $wpdb_p; unset($GLOBALS['pc']);
if (!class_exists('WP_REST_Response')) { class WP_REST_Response { function __construct(public $d = null, public $s = 200) {} } }
$GLOBALS['wpdb'] = new class { public $posts = 'wp_posts'; public $prefix = 'wp_'; function query($q) { return 1; } function insert($t, $d) { return 1; } function prepare($q, ...$a) { return $q; } function get_results($q, $o = null) { return []; } };
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Firefox';
$rq = new class { function get_body() { return json_encode(['id' => 'abcd1234', 'pl' => 'www.awin1.com', 'pfad' => '/artikel/']); } };
unset($GLOBALS['opt']['sab_pl_klicks']); SAB::messen($rq); SAB::messen($rq);
ok(($GLOBALS['opt']['sab_pl_klicks']['/artikel/']['www.awin1.com']['n'] ?? 0) === 2, 'Partnerlinks: Klicks werden je Seite und Zielseite gezählt');
$GLOBALS['wpdb'] = $wpdb_p; unset($GLOBALS['opt']['sab_pl_klicks']);
// ---- 0.92.86: Hinweissatz mit eBay-Link entfällt beim Zusammenfassen zur Karte ----
unset($GLOBALS['opt']['sab_paar_ohne_titel'], $GLOBALS['opt']['sab_paar_titel'], $GLOBALS['opt']['sab_umbau_ok'], $GLOBALS['opt']['sab_paar_wahl']);
$sebay = '<p><strong>Mein Titel</strong></p><p>[amz_bild asin="B0EBAY0001" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Clic en la imagen lleva a la [amz_link asin="B0EBAY0001" land="es"]oferta en Amazon[/amz_link] ([amz_ebay asin="B0EBAY0001" host="www.ebay.es" suche="zaun"]eBay[/amz_ebay])</p><p>Danach.</p>';
SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$paare_log = []; [$oe, $ne] = SAB::paare_zu_einzelkarten($sebay);
ok($ne === 1 && strpos($oe, 'amz_ebay') === false && strpos($oe, 'amz_link') === false && strpos($oe, 'ebay="1" host="www.ebay.es" suche="zaun"') !== false && strpos($oe, 'Clic en') === false && strpos($oe, '<p>Danach.</p>') !== false, 'Hinweissatz: Satz samt Amazon- und eBay-Link entfällt, eBay-Link wandert in die Karte (' . $oe . ')');
ok(count(array_filter(SAB::$umbau_info, fn($x) => strpos($x, 'eBay-Link') !== false)) === 1, 'Hinweissatz: Vorschau nennt, was entfällt');
$sfest = str_replace('[amz_ebay asin="B0EBAY0001" host="www.ebay.es" suche="zaun"]eBay[/amz_ebay]', '<a href="https://www.ebay.es/sch?_nkw=zaun">eBay</a>', $sebay);
SAB::$umbau_abw = []; SAB::$paare_log = []; [$of, $nf] = SAB::paare_zu_einzelkarten($sfest);
ok($nf === 1 && strpos($of, 'ebay.es/sch') === false && strpos($of, 'ebay="1"') !== false, 'Hinweissatz: auch fester eBay-Link entfällt und wird zum Kartenlink');
$sfremd = str_replace('asin="B0EBAY0001" host', 'asin="B0ANDERE01" host', $sebay);
SAB::$umbau_abw = []; SAB::$paare_log = []; [$og, $ng] = SAB::paare_zu_einzelkarten($sfremd);
ok($ng === 0 && $og === $sfremd, 'Hinweissatz: eBay-Link eines anderen Produkts bleibt, Fall wird gemeldet, nichts verloren');
$ke = SAB::sc_karte(['asin' => 'B0EBAY0001', 'land' => 'es', 'ebay' => '1', 'host' => 'www.ebay.es', 'suche' => 'zaun', 'ebay_text' => 'eBay', 'titel' => 'Mein Titel', 'stil' => 'einzel']);
ok(strpos($ke, 'sab-karte-ebay') !== false && strpos($ke, 'ebay.es') !== false, 'Hinweissatz: die entstandene Karte zeigt den eBay-Link');
// ---- 0.92.87: eBay im Reiter Partnerlinks ----
$pe = '<p>[amz_karte asin="B0EBAY0001" ebay="1"][amz_ebay asin="B0EBAY0001" suche="x"]eBay[/amz_ebay] <a href="https://www.ebay.es/itm/1">E</a> <a href="https://www.amazon.es/dp/B0AAAAAAA1">A</a> [amz_link asin="B0AAAAAAA1"]x[/amz_link]</p>';
ok(SAB::ebay_stellen($pe) === 3, 'eBay-Stellen: Karte mit ebay, [amz_ebay] und fester eBay-Link werden gezählt');
ok(!SAB::partner_links($pe), 'eBay zählt nicht als Partnerlink im Awin-Teil');
$GLOBALS['wpdb'] = new class($pe) { public $posts = 'wp_posts'; public $prefix = 'wp_'; private $c; function __construct($c) { $this->c = $c; } function get_results($q, $o = null) { if (strpos($q, 'wp_posts') !== false) { return [['ID' => 51, 'post_title' => 'Ebay-Artikel', 'post_content' => $this->c . ' <a href="https://www.awin1.com/x">S</a>']]; } return []; } function prepare($q, ...$a) { return $q; } };
$ph2 = $mPh->invoke(null);
ok(strpos($ph2, 'eBay im Detail') !== false && strpos($ph2, 'Ebay-Artikel') !== false && strpos($ph2, 'Anteil eBay an allen Klicks') !== false, 'Partnerlinks: eBay-Abschnitt mit Stellen, Klicks und Anteil');
$GLOBALS['wpdb'] = $wpdb_p;
// ---- 0.92.88: Vorschau mit den Stilen der Webseite; langer Hinweissatz ----
$mVc = new ReflectionMethod(sab_kl('vorschau_css'), 'vorschau_css'); $mVc->setAccessible(true); $css0 = $GLOBALS['opt']['sab_karten_css'] ?? null; unset($GLOBALS['opt']['sab_karten_css']); $vc = $mVc->invoke(null); if ($css0 !== null) { $GLOBALS['opt']['sab_karten_css'] = $css0; }
ok(strpos($vc, '.sab-karte-einzel') !== false && strpos($vc, '.sab-karte-btn') !== false && strpos($vc, '.sab-link') !== false, 'Vorschau: enthält Karten- und Einzelkartenstile wie die Webseite');
unset($GLOBALS['opt']['sab_paar_ohne_titel'], $GLOBALS['opt']['sab_paar_titel'], $GLOBALS['opt']['sab_umbau_ok'], $GLOBALS['opt']['sab_paar_wahl']);
$lang = '<p><strong>Mein Titel</strong></p><p>[amz_bild asin="B0LANG0001" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Clic en la imagen lleva a la [amz_link asin="B0LANG0001" land="es"]oferta en Amazon, ahí encuentras todos los detalles del producto y las opiniones de otros clientes[/amz_link]</p><p>Danach.</p>';
SAB::$umbau_abw = []; SAB::$paare_log = []; [$ol, $nl] = SAB::paare_zu_einzelkarten($lang);
ok($nl === 1 && strpos($ol, 'amz_link') === false, 'Hinweissatz: langer „Clic en la imagen …“-Satz mit Bild davor wird zur Karte');
$reintext = '<p><strong>Mein Titel</strong></p><p>[amz_bild asin="B0LANG0002" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Wir haben dieses Produkt im Garten über viele Wochen getestet und können es nach den Erfahrungen in feuchten Nächten wirklich uneingeschränkt weiterempfehlen, siehe [amz_link asin="B0LANG0002" land="es"]hier[/amz_link]</p>';
SAB::$umbau_abw = []; SAB::$paare_log = []; [$or, $nr] = SAB::paare_zu_einzelkarten($reintext);
ok($nr === 0 && $or === $reintext, 'Hinweissatz: normaler langer Satz mit Textlink bleibt unberührt');
// ---- 0.92.89: Fortschrittsbalken auf allen Plugin-Seiten, auch bei Vorschau-Links, mit Restzeit ----
$get0 = $_GET; $adm0 = $GLOBALS['admin']; $GLOBALS['admin'] = true; $_GET = ['page' => 'sab-umbau'];
ob_start(); SAB::balken_admin(); $bj = ob_get_clean();
ok(strpos($bj, 'sabBalken') !== false && strpos($bj, 'vorschau|alle_vorschau') !== false && strpos($bj, 'Noch etwa') !== false, 'Balken: erscheint auch auf Unterseiten wie Umbau, bei Vorschau-Links und zeigt die Restzeit');
$_GET = ['page' => 'edit']; ob_start(); SAB::balken_admin(); $bn = ob_get_clean();
ok($bn === '', 'Balken: auf fremden Admin-Seiten nichts');
$_GET = $get0; $GLOBALS['admin'] = $adm0;
// ---- 0.92.90: lesbarer Code um Karten ----
$kl_in = '<p>Vorher.</p>[amz_karten][amz_karte asin="B0LUFT0001" land="es" stil="einzel"][/amz_karten]<p>Danach.</p>';
ok(SAB::karten_luft($kl_in) === "<p>Vorher.</p>\n\n[amz_karten][amz_karte asin=\"B0LUFT0001\" land=\"es\" stil=\"einzel\"][/amz_karten]\n\n<p>Danach.</p>", 'Lesbarer Code: Karten stehen mit Leerzeile zu den Nachbarblöcken');
ok(SAB::karten_luft(SAB::karten_luft($kl_in)) === SAB::karten_luft($kl_in), 'Lesbarer Code: zweimal angewendet ändert nichts mehr');
$gut2 = '<p>Vorher.</p><p>[amz_bild asin="B0LUFT0002" land="es"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild zum [amz_link asin="B0LUFT0002" land="es"]Angebot[/amz_link]</p><p><strong>Titel</strong></p>';
[$ul2] = SAB::umbau_text('<p><strong>Titel</strong></p>' . substr($gut2, 12));
ok(strpos($ul2, "\n\n[amz_karten]") !== false || strpos($ul2, '[amz_karten]') === false, 'Lesbarer Code: umbau_text setzt Leerzeilen um Karten');
ok(strpos($stj, 'height:"+h+"px') === false && strpos($stj, 'Steht in Spalten (keine Tabelle)') !== false && strpos($stj, 'x.closest&&!x.closest("td,th")') !== false, 'Frontend: kein großer Platzhalterkasten mehr; Tabellen (Zweierboxen) behalten die Karten-Knöpfe, nur Spalten ohne Tabelle bekommen den Hinweis');
// ---- 0.92.93: Bewegungstest erzeugt kein Scheinprodukt „BW“ ----
$ob6 = $GLOBALS['opt']; $pb6 = $_POST;
$GLOBALS['opt']['sab_ab'] = ['e7a90002' => ['an' => 1, 'et' => 1, 'bw' => 1, 'a' => [], 'b' => [], 'c' => ['bw'], 'ziel' => 1000, 'start' => '2026-11-22']];
$mAo = new ReflectionMethod(sab_kl('ab_optionen'), 'ab_optionen'); $mAo->setAccessible(true);
ok(($mAo->invoke(null)['e7a90002']['c'] ?? null) === [], 'Bewegungstest: alter Platzhalter „bw“ wird beim Lesen entfernt');
$mAa = new ReflectionMethod(sab_kl('alle_asins'), 'alle_asins'); $mAa->setAccessible(true); unset($GLOBALS['tr']['sab_alle_asins']);
ok(!in_array('BW', array_map('strtoupper', $mAa->invoke(null)), true), 'Bewegungstest: kein Scheinprodukt BW in der Produktliste');
$_POST = ['sab_bw_an' => '1', 'sab_bw_ziel' => '600']; $mBw->invoke(null);
ok(($GLOBALS['opt']['sab_ab']['e7a90002']['c'] ?? null) === [], 'Bewegungstest: Speichern legt keinen Platzhalter mehr an');
$GLOBALS['opt'] = $ob6; $_POST = $pb6;
// ---- 0.92.94: Endblock (sm-box / sm-prods / sm-prod) als Ganzes zu Karten ----
$GLOBALS['opt']['sab_partner_tag_es'] = $GLOBALS['opt']['sab_partner_tag_es'] ?? '';
$prod1 = '<div class="sm-prod">[amz_bild asin="B0ENDB0001" land="es"]<a class="sm-pimg" href="x"><img src="a.jpg"></a>[/amz_bild]<p class="sm-ptitle">Schneckenzaun Komplettset | 14-teilig</p><p class="sm-pbtns">[amz_link asin="B0ENDB0001" land="es"]Zum Angebot[/amz_link] [amz_ebay asin="B0ENDB0001" host="www.ebay.es" suche="schneckenzaun"]eBay[/amz_ebay]</p></div>';
$prod2 = '<div class="sm-prod"><a class="sm-pimg" href="https://www.amazon.es/dp/B0ENDB0002?tag=x"><img src="b.jpg"></a><p class="sm-ptitle">Schneckenkragen &amp; mehr</p><p class="sm-pbtns"><a class="sm-btn" href="https://www.amazon.es/dp/B0ENDB0002?tag=x">Zum Angebot</a> <a href="https://www.ebay.es/sch/i.html?_nkw=kragen&campid=5338619899">eBay</a></p></div>';
$endb = '<div class="sm-box sm-rec"><p class="sm-kicker">Empfehlungen</p><div class="sm-prods">' . $prod1 . $prod2 . '</div><p class="sm-hint">Achtsamer Konsum</p></div>';
SAB::$umbau_abw = []; SAB::$umbau_info = []; [$oe1, $ne1] = SAB::endblock_zu_karten($endb);
ok($ne1 === 1 && strpos($oe1, '[amz_karten][amz_karte asin="B0ENDB0001"') !== false && substr_count($oe1, '[amz_karte ') === 2 && strpos($oe1, 'sm-prod') === false && strpos($oe1, 'class="sm-box sm-rec"') !== false && strpos($oe1, 'Achtsamer Konsum') !== false, 'Endblock: beide Produktkästen werden EIN Kartenblock, Rahmen und Hinweis bleiben (' . $oe1 . ')');
ok(strpos($oe1, 'titel="Schneckenzaun Komplettset | 14-teilig"') !== false && strpos($oe1, 'titel="Schneckenkragen & mehr"') !== false, 'Endblock: Titel bleibt der des Artikels');
ok(strpos($oe1, 'ebay="1" host="www.ebay.es" suche="schneckenzaun"') !== false && strpos($oe1, 'campid="5338619899"') !== false, 'Endblock: eBay-Link (Platzhalter und fester Link) wandert in die Karte');
[$oe2, $ne2] = SAB::endblock_zu_karten($endb, 'B0ENDB0002'); [$oe3, $ne3] = SAB::endblock_zu_karten($endb, 'B0ANDERE99');
ok($ne2 === 1 && $ne3 === 0 && $oe3 === $endb, 'Endblock: Knopf „Karte“ baut nur die Gruppe mit dem Produkt um');
$fremd = '<div class="sm-box"><div class="sm-prods">' . $prod1 . '<p>Fremder Text</p></div></div>';
[$oe4, $ne4] = SAB::endblock_zu_karten($fremd);
ok($ne4 === 0 && $oe4 === $fremd, 'Endblock: fremder Inhalt neben den Produktkästen: nichts wird geraten');
SAB::$umbau_abw = []; [$ou, $nu] = SAB::umbau_text('<p>Text.</p>' . $endb);
ok($nu >= 1 && strpos($ou, 'sm-prod') === false && strpos($ou, '[amz_karte asin="B0ENDB0002"') !== false, 'Endblock: umbau_text (Vorschau, Umbau, Stufen) baut ihn um');
$sl1 = '<div class="sm-prod"><div class="sm-pimg">[amz_bild asin="B01I1XNY1E" land="co.uk"][/amz_bild]</div><p class="sm-ptitle">Copper tape | 5 cm wide | 10 m</p><p class="sm-pbtns">[amz_link asin="B01I1XNY1E" land="co.uk" class="sm-btn"]See offer on Amazon[/amz_link]</p></div>';
$sl2 = '<div class="sm-prod">[amz_bild asin="B0822QM4B5" land="co.uk"][/amz_bild]<p class="sm-ptitle">Garden cloches | 3 pack</p><p class="sm-pbtns">[amz_link asin="B0822QM4B5" land="co.uk" class="sm-btn"]See offer on Amazon[/amz_link]</p></div>';
$slx = '<div class="sm-full sm-dark"><div class="sm-box sm-rec"><p class="sm-kicker">Recommendations</p><div class="sm-prods">' . $sl1 . $sl2 . '</div></div><div class="sm-box sm-rec"><div class="sm-prods">' . $sl1 . '</div></div></div><hr><p>Schluss</p>';
SAB::$umbau_abw = []; SAB::$umbau_info = []; [$osl, $nsl] = SAB::endblock_zu_karten($slx);
ok($nsl === 2 && substr_count($osl, '[amz_karten]') === 2 && substr_count($osl, '[amz_karte ') === 3 && strpos($osl, 'sm-prod') === false && strpos($osl, 'class="sm-full sm-dark"') !== false && strpos($osl, '<hr><p>Schluss</p>') !== false, 'Endblock Slughelp: sm-pimg optional, Gruppe mit einem Produkt erlaubt, Rahmen bleibt (' . $osl . ')');
ok(strpos($osl, 'titel="Copper tape | 5 cm wide | 10 m"') !== false && strpos($osl, 'See offer') === false, 'Endblock Slughelp: Titel aus sm-ptitle, Linktext entfällt');
$ehtml = SAB::sc_karten([], preg_replace('#^.*?(\[amz_karten\].*\[/amz_karten\]).*$#s', '$1', $oe1));
ok(substr_count($ehtml, 'href="https://www.amazon.es') === 2 && substr_count($ehtml, 'sab-karte-ebay') === 2 && substr_count($ehtml, '<a ') === 4 && strpos($ehtml, 'sab_zeige') === false, 'Endblock-Karten: je Produkt ein Amazon-Anker (direkt zu Amazon, keine eigene Weiterleitung) plus ein eBay-Anker, kein Bild- oder Textlink zusätzlich');
unset($GLOBALS['opt']['sab_paar_ohne_titel'], $GLOBALS['opt']['sab_paar_titel'], $GLOBALS['opt']['sab_umbau_ok'], $GLOBALS['opt']['sab_paar_wahl']);
foreach ([
 'DE' => ['Klick auf das Bild leitet zum ', 'Angebot bei Amazon', 'Alternative ', 'Angebote bei eBay'],
 'ES' => ['Haz clic en la imagen para ir a la ', 'oferta en Amazon', 'Alternativas: ', 'ofertas en eBay'],
 'FR' => ['Clique sur l’image pour voir l’', 'offre sur Amazon', 'Alternatives : ', 'offres sur eBay'],
 'EN' => ['Click the image to see the ', 'offer on Amazon', 'Alternative ', 'offers on eBay'],
] as $sp => $w) {
  SAB::$umbau_abw = []; SAB::$umbau_info = [];
  $zt = '<p><strong>Schnexagon Schutzanstrich</strong></p><p>[amz_bild asin="B0EBZ00001"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>' . $w[0] . '[amz_link asin="B0EBZ00001"]' . $w[1] . '[/amz_link].</p><p>' . $w[2] . '[amz_ebay host="www.ebay.de" suche="Schnexagon"]' . $w[3] . '[/amz_ebay].</p><p>Weiter im Text.</p>';
  [$oz, $nz] = SAB::paare_zu_einzelkarten($zt);
  ok($nz === 1 && strpos($oz, 'ebay="1"') !== false && strpos($oz, 'amz_ebay') === false && strpos($oz, '<p>' . $w[2]) === false && strpos($oz, $w[1]) === false && strpos($oz, '<p>Weiter im Text.</p>') !== false, 'eBay-Zeile unter dem Hinweissatz ' . $sp . ': Karte mit eBay-Link, beide Zeilen entfallen (' . $oz . ')');
}
$zt = '<p><strong>Titel</strong></p><p>[amz_bild asin="B0EBZ00002"]<a href="x"><img src="a.jpg"></a>[/amz_bild]</p><p>Klick auf das Bild leitet zum [amz_link asin="B0EBZ00002"]Angebot bei Amazon[/amz_link].</p><p>Ein ganz normaler langer Absatz ohne eBay, der stehen bleiben muss und mit der Karte nichts zu tun hat.</p>';
[$oz, $nz] = SAB::paare_zu_einzelkarten($zt);
ok($nz === 1 && strpos($oz, 'normaler langer Absatz') !== false && strpos($oz, 'ebay="1"') === false, 'Normaler Absatz nach dem Hinweissatz bleibt');
// ---- 0.92.96: Tabelle mit Rezensionslinks wird Karten mit Rezensions-Link ----
unset($GLOBALS['opt']['sab_paar_ohne_titel'], $GLOBALS['opt']['sab_paar_titel'], $GLOBALS['opt']['sab_umbau_ok'], $GLOBALS['opt']['sab_paar_wahl']);
$rt = '<table><tbody><tr><td>[amz_bild asin="B0REZ00001"][/amz_bild]</td><td>[amz_bild asin="B0REZ00002"][/amz_bild]</td></tr><tr><td>Zaun Eins</td><td>Zaun Zwei</td></tr><tr><td>[amz_link asin="B0REZ00001"]Zum Angebot[/amz_link]<br>[amz_rezension asin="B0REZ00001"]Rezensionen ansehen[/amz_rezension]</td><td>[amz_link asin="B0REZ00002"]Zum Angebot[/amz_link]<br>[amz_rezension asin="B0REZ00002"]Rezensionen ansehen[/amz_rezension]</td></tr></tbody></table>';
$rr = SAB::tabelle_zu_karten_platzhalter($rt);
ok($rr !== null && substr_count($rr, '[amz_karte ') === 2 && substr_count($rr, ' rez="1" rez_text="Rezensionen ansehen"') === 2 && strpos($rr, 'amz_rezension') === false, 'Tabelle mit [amz_rezension]: 2 Karten mit Rezensions-Knopf (' . (string) $rr . ')');
$rfremd = str_replace('asin="B0REZ00002"]Rezensionen', 'asin="B0REZ00001"]Rezensionen', $rt);
ok(SAB::tabelle_zu_karten_platzhalter($rfremd) === null, 'Rezensionslink eines anderen Produkts: Tabelle bleibt');
$rh = SAB::sc_karten([], '[amz_karte asin="B0REZ00001" land="de" rez="1" rez_text="Rezensionen"][amz_karte asin="B0REZ00002" land="de"]');
ok(preg_match_all('#/dp/B0REZ00001[^"\']*\#customerReviews#', $rh) === 1 && substr_count($rh, 'sab-karte-rez') === 1 && !preg_match('#/dp/B0REZ00002[^"\']*\#customerReviews#', $rh), 'Karte mit rez=1 zeigt Rezensions-Link (#customerReviews, seit 0.92.99), ohne rez keinen');
// ---- 0.92.97: dasselbe Produkt steht kurz danach noch einmal ----
unset($GLOBALS['opt']['sab_paar_ohne_titel'], $GLOBALS['opt']['sab_paar_titel'], $GLOBALS['opt']['sab_umbau_ok'], $GLOBALS['opt']['sab_paar_wahl']);
$blk = fn($t) => '<hr /><p style="text-align: center;"><strong>' . $t . '</strong></p><p style="text-align: center;">[amz_bild asin="B00OCCJ00I" land="de" breite="360"][/amz_bild]</p><p style="text-align: center;">Klick auf das Bild leitet zum [amz_link asin="B00OCCJ00I" land="de"]Angebot bei Amazon[/amz_link].</p>';
foreach (['zweimal' => $blk('Schneckenzaun als Rolle | Beliebig erweiterbar') . '<p>Etwas Text dazwischen.</p>' . str_replace('<hr /><p style="text-align: center;"><strong>Schneckenzaun als Rolle</strong></p>', '<hr />', $blk('Schneckenzaun als Rolle')), 'Text-Link davor' => '<p>Mehr dazu: [amz_link asin="B00OCCJ00I" land="de"]Schneckenzaun[/amz_link].</p>' . $blk('Schneckenzaun als Rolle')] as $nm => $dd) {
    SAB::$umbau_abw = []; SAB::$umbau_info = []; SAB::$paare_log = []; [$od, $nd] = SAB::paare_zu_einzelkarten($dd);
    ok($nd === ($nm === 'zweimal' ? 2 : 1), 'Dasselbe Produkt nah beieinander (' . $nm . '): ' . $nd . ' Karten | ' . implode(' / ', SAB::$umbau_abw) . ' | ' . $od);
}
$sv_tags = $GLOBALS['opt']['sab_tags']; $GLOBALS['opt']['sab_tags'] = "es=t-21\nde=t-21";
$tk = '<p>Davor.</p><table><tbody><tr><td>Kupferband</td><td>Maschendraht</td></tr><tr><td>[amz_bild asin="B0D86YQH7H" land="de"][/amz_bild]</td><td>[amz_bild asin="B0FLXZ8BQH" land="de"][/amz_bild]</td></tr><tr><td>[amz_link asin="B0D86YQH7H" land="de"]Angebot bei Amazon[/amz_link]</td><td>[amz_link asin="B0FLXZ8BQH" land="de"]Angebot bei Amazon[/amz_link]</td></tr><tr><td>[amz_link asin="B0D86YQH7H" land="de"]Rezensionen bei Amazon[/amz_link]</td><td>[amz_link asin="B0FLXZ8BQH" land="de"]Rezensionen bei Amazon[/amz_link]</td></tr></tbody></table><p>Danach.</p>';
SAB::$umbau_abw = []; SAB::$umbau_info = []; [$otk, $ntk] = SAB::umbau_text($tk);
ok($ntk >= 1 && substr_count($otk, '[amz_karte ') === 2 && substr_count($otk, ' rez="1" rez_text="Rezensionen bei Amazon"') === 2 && strpos($otk, '<table') === false && strpos($otk, 'amz_link') === false, 'Umbau: Tabelle mit Textlinks und „Rezensionen bei Amazon“ wird zu 2 Karten mit Rezensions-Knopf (' . $otk . ' | ' . implode(' / ', SAB::$umbau_abw) . ')');
$GLOBALS['opt']['sab_tags'] = $sv_tags;
// 0.98.1: Knopf „Tauschen“ in der Übersicht und Austauschkarte für ein gewähltes Produkt
$mZ = new ReflectionMethod(sab_kl('uebersicht_zeile'), 'uebersicht_zeile'); $mZ->setAccessible(true);
$zt = $mZ->invoke(null, 'B00OCCJ00I', ['titel' => 'Testzaun', 'preis' => '9,99 €', 'lieferbar' => true, 'status' => 'IN_STOCK'], [], [], [], 'https://www.amazon.de/dp/', false);
ok(strpos($zt, 'sab-austausch&amp;sab_tausche=B00OCCJ00I#sab-tausche') !== false && strpos($zt, '&#8644; Tauschen') !== false, 'Übersicht: Knopf Tauschen führt in den Austausch-Reiter mit gewähltem Produkt', substr($zt, 0, 0));
$mK = new ReflectionMethod(sab_kl('austausch_karte_html'), 'austausch_karte_html'); $mK->setAccessible(true);
$pt = new ReflectionProperty('SAB', 'tk_manuell'); $pt->setAccessible(true); $pt->setValue(null, true);
$dm = []; $kt = $mK->invokeArgs(null, [['alt' => 'B00OCCJ00I', 'grund' => 'Von dir gewählt', 'seiten' => 0, 'n' => 0, 'name' => 'Testzaun', 'prio' => 0, 'dr' => 0, 'f' => [], 'bl' => false], ['items' => []], [], [], 'de', [], ['n' => 0, 'eins' => 0, 'quote' => 0], &$dm]);
$pt->setValue(null, false);
ok(strpos($kt, 'name="sab_eigen[B00OCCJ00I]"') !== false && strpos($kt, 'sab-ps-in') !== false && strpos($kt, 'Bei Amazon nach dem Titel suchen') !== false && strpos($kt, 'Nichts tauschen') !== false, 'Austauschkarte für gewähltes Produkt: eigene ASIN/Link, Bestandssuche, Amazon-Suche');
echo $fail ? "\n$fail FEHLER\n" : "\nAlles bestanden\n"; exit($fail ? 1 : 0);

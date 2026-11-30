<?php
// Offline-Test 1AB Speed ohne WordPress: php tests/test-speed.php  (kleine Stubs für die benötigten WP-Funktionen)
define('ABSPATH', dirname(__DIR__) . '/');
const DAY_IN_SECONDS = 86400; const HOUR_IN_SECONDS = 3600; const MINUTE_IN_SECONDS = 60; const MB_IN_BYTES = 1048576;
$GLOBALS['opt'] = []; $GLOBALS['tr'] = []; $GLOBALS['hooks'] = []; $GLOBALS['http_code'] = 200;
function add_action($h, $f, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][] = [$f, $p]; } function add_filter($h, $f, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][] = [$f, $p]; }
function register_activation_hook(...$a) {} function register_deactivation_hook(...$a) {} function plugin_basename($f) { return '1ab-speed/1ab-speed.php'; }
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['opt'][$k]); return true; }
function get_site_option($k, $d = false) { return $d; }
function get_transient($k) { return $GLOBALS['tr'][$k] ?? false; }
function set_transient($k, $v, $t) { $GLOBALS['tr'][$k] = $v; return true; }
function delete_transient($k) { unset($GLOBALS['tr'][$k]); return true; }
function is_admin() { return false; } function is_feed() { return false; } function is_embed() { return false; } function wp_doing_ajax() { return false; }
function is_customize_preview() { return !empty($GLOBALS['customize']); } function is_multisite() { return false; }
function esc_url($u) { return htmlspecialchars($u, ENT_QUOTES); } function esc_html($t) { return htmlspecialchars($t, ENT_QUOTES); } function esc_attr($t) { return htmlspecialchars($t, ENT_QUOTES); }
function sanitize_text_field($t) { return trim(strip_tags((string) $t)); } function sanitize_key($k) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) $k)); }
function home_url($p = '') { return 'https://beispiel.test' . $p; } function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } function set_url_scheme($u) { return preg_replace('#^http:#', 'https:', $u); }
function admin_url($p = "") { return "https://beispiel.test/wp-admin/" . $p; }
$GLOBALS['updir'] = sys_get_temp_dir() . '/abspeedtest-' . getmypid();
function wp_upload_dir($t = null, $c = true) { return ['basedir' => $GLOBALS['updir'], 'baseurl' => 'http://beispiel.test/wp-content/uploads', 'error' => false]; }
function wp_mkdir_p($d) { return @mkdir($d, 0777, true) || is_dir($d); }
function size_format($b) { return $b . ' B'; } function is_wp_error($x) { return $x instanceof WP_Error; } class WP_Error { public $m; function __construct($c = '', $m = '') { $this->m = $m; } function get_error_message() { return $this->m; } }
function wp_remote_get($u, $a = []) { $GLOBALS['last_get'] = $u; if ($GLOBALS['http_code'] === 0) return new WP_Error('x', 'keine Verbindung'); $f = $GLOBALS['updir'] . '/1ab-speed-css/' . basename(parse_url($u, PHP_URL_PATH)); return ['code' => $GLOBALS['http_code'], 'body' => $GLOBALS['http_code'] === 200 && is_file($f) ? file_get_contents($f) : 'Not found']; }
function wp_remote_retrieve_response_code($r) { return $r['code']; } function wp_remote_retrieve_body($r) { return $r['body']; }
function wp_next_scheduled($h) { return false; } function wp_schedule_event(...$a) { return true; } function wp_schedule_single_event(...$a) { return true; }
class WP_Dep { public $deps; function __construct($d) { $this->deps = $d; } }
class WP_Scripts_Stub { public $registered = []; }
$GLOBALS['wps'] = new WP_Scripts_Stub(); $GLOBALS['wps']->registered['jquery'] = new WP_Dep(['jquery-core', 'jquery-migrate']);
function wp_scripts() { return $GLOBALS['wps']; }

require dirname(__DIR__) . '/speed/1ab-speed.php';

$fail = 0;
function ok($c, $n) { global $fail; echo ($c ? 'OK   ' : 'FEHLER ') . $n . "\n"; if (!$c) $fail++; }
function setopt($a) { $GLOBALS['opt']['abspeed_options'] = array_merge(abspeed_defaults(), $a); }
function reset_page() { $GLOBALS['abspeed_img_count'] = 0; $GLOBALS['abspeed_bg'] = false; $GLOBALS['abspeed_lz'] = false; $GLOBALS['abspeed_facade'] = false; }
function out($f, ...$a) { ob_start(); $f(...$a); return ob_get_clean(); }
function rrm($d) { if (!is_dir($d)) return; foreach (scandir($d) as $f) { if ($f === '.' || $f === '..') continue; is_dir("$d/$f") ? rrm("$d/$f") : unlink("$d/$f"); } rmdir($d); }

/* ===== Version ===== */
$src = file_get_contents(dirname(__DIR__) . '/speed/1ab-speed.php');
preg_match('/^ \* Version: (.+)$/m', $src, $hv);
ok(trim($hv[1]) === ABSPEED_VER && ABSPEED_VER === '0.7.0', 'Version in Kopfzeile und Konstante gleich (0.7.0)');
ok(!abspeed_opt('css_extern') && !abspeed_opt('jq_migrate'), 'Neue Schalter CSS auslagern und jquery-migrate sind standardmäßig aus');

/* ===== Lazy Load: Bilder ===== */
setopt([]); reset_page();
$h = abspeed_content('<p><img src="https://beispiel.test/a.jpg" width="10" height="10"><img src="https://beispiel.test/b.jpg" width="10" height="10"></p>');
ok(preg_match('/<img fetchpriority="high" src="[^"]*a\.jpg"/', $h) && strpos($h, 'loading="lazy" src="https://beispiel.test/b.jpg"') !== false, 'Erstes Bild sofort + hohe Priorität, zweites lazy');
setopt(['skip_n' => 2]); reset_page();
$h = abspeed_content('<img src="/1.jpg" width="1" height="1" loading="lazy"><img src="/2.jpg" width="1" height="1" loading="lazy"><img src="/3.jpg" width="1" height="1">');
ok(substr_count($h, 'loading="lazy"') === 1 && substr_count($h, 'fetchpriority') === 1 && strpos($h, 'loading="lazy" src="/3.jpg"') !== false, 'Erste 2 Bilder sofort (loading=lazy entfernt), nur das erste mit Priorität');
setopt(['exclude_src' => 'logo']); reset_page();
$h = abspeed_content('<img src="/x.jpg" width="1" height="1"><img src="/wp-content/uploads/logo.png" width="1" height="1"><img src="/y.jpg" width="1" height="1" data-no-lazy="1">');
ok(strpos($h, '<img src="/wp-content/uploads/logo.png"') !== false && strpos($h, '<img src="/y.jpg"') !== false, 'Ausschluss nach Bildadresse und data-no-lazy');
setopt([]); reset_page();
$h = abspeed_content_extra('<img src="/avatar.png" width="1" height="1">');
ok(strpos($h, 'loading="lazy"') !== false && $GLOBALS['abspeed_img_count'] === 0, 'Widgets/Profilbilder: lazy, zählen nicht als erstes Bild');
$h = abspeed_content('<img src="/haupt.jpg" width="1" height="1">');
ok(strpos($h, 'fetchpriority="high"') !== false, 'Danach ist das Beitragsbild trotzdem „erstes Bild“');
setopt(['exclude_pages' => '/kontakt/']); reset_page(); $_SERVER['REQUEST_URI'] = '/kontakt/?x=1';
$in = '<img src="/a.jpg"><img src="/b.jpg">';
ok(abspeed_content($in) === $in, 'Ausgeschlossene Seite bleibt unverändert');
$_SERVER['REQUEST_URI'] = '/';

setopt([]); reset_page();
$js = '<script>var t="<div style=\\"background:url(x.jpg)\\"></div><img src=\\"y.jpg\\">";</script>';
$h = abspeed_content('<img src="/a.jpg" width="1" height="1">' . $js . '<img src="/b.jpg" width="1" height="1">');
ok(strpos($h, $js) !== false && strpos($h, 'loading="lazy" src="/b.jpg"') !== false, 'Inhalt von <script> bleibt unangetastet, Bilder danach werden bearbeitet');

/* ===== Hintergrundbilder ===== */
setopt([]); reset_page();
$h = abspeed_content('<div class="hero" style="background-image:url(/h.jpg)">A</div><p>x</p><div style="background: #fff url(\'/b.jpg\') no-repeat">B</div><div style="color:red">C</div>');
ok(strpos($h, '<div class="hero" style="background-image:url(/h.jpg)">') !== false, 'Erstes Hintergrundbild (oben) lädt sofort');
ok(strpos($h, '<div class="abspeed-bg" style="background: #fff url(\'/b.jpg\') no-repeat">') !== false && $GLOBALS['abspeed_bg'], 'Weiteres Hintergrundbild bekommt Klasse abspeed-bg (Stil bleibt unverändert)');
ok(strpos($h, '<div style="color:red">') !== false, 'Element ohne Bild bleibt unverändert');
$head = out('abspeed_head');
ok(strpos($head, 'abspeed-js') !== false && strpos($head, 'background-image:none!important') !== false && strpos($head, 'removeAttribute') === false && strpos($head, 'classList.remove') !== false, 'Kopf: Merker + Stil + Sicherheitsnetz ohne Fußskript');
$foot = out('abspeed_footer');
ok(strpos($foot, '.abspeed-bg') !== false && strpos($foot, 'abspeedLz=1') !== false, 'Fuß: Beobachter für Hintergründe');
reset_page();
$h = abspeed_content('<img src="/a.jpg" width="1" height="1"><section class="x y" style="background-image:url(/s.jpg)"></section>');
ok(strpos($h, 'class="abspeed-bg x y"') !== false, 'Reihenfolge: Bild zuerst gezählt, Hintergrund danach verzögert');

/* ===== Videos ===== */
setopt([]); reset_page();
$h = abspeed_content('<img src="/a.jpg" width="1" height="1"><video autoplay muted loop playsinline poster="/p.jpg"><source src="/v.mp4" type="video/mp4"></video><video controls src="/k.mp4"></video>');
ok(strpos($h, '<video preload="none" data-abs-video="1" autoplay') !== false && strpos($h, '<source data-abs-src="/v.mp4"') !== false && $GLOBALS['abspeed_lz'], 'Autoplay-Video: Quelle erst bei Sichtbarkeit');
ok(strpos($h, '<video preload="none" controls src="/k.mp4">') !== false, 'Normales Video: preload=none (wie bisher)');
reset_page();
$h = abspeed_content('<video autoplay muted src="/hero.mp4"></video>');
ok($h === '<video autoplay muted src="/hero.mp4"></video>', 'Autoplay-Video ganz oben (erstes Element) bleibt sofort');

/* ===== Iframes ===== */
setopt([]); reset_page();
$h = abspeed_content('<iframe src="https://karte.test/x" width="600" height="400"></iframe>');
ok(strpos($h, 'src="about:blank" data-abs-src="https://karte.test/x"') !== false && strpos($h, '<noscript>') !== false, 'Iframe: verzögert mit noscript-Rückfall');
setopt(['youtube' => 0]); reset_page();
$h = abspeed_content('<iframe src="https://www.youtube.com/embed/abcdefghijk"></iframe>');
ok(strpos($h, 'data-abs-src') !== false, 'YouTube-Klickvorschau aus: Iframe wird trotzdem verzögert (vorher gar nicht)');
setopt(['yt_thumb' => 1]); reset_page();
$h = abspeed_content('<iframe src="https://www.youtube.com/embed/abcdefghijk"></iframe><img src="/a.jpg" width="1" height="1">');
ok(strpos($h, 'class="abspeed-bg abspeed-fc"') !== false && strpos($h, 'fetchpriority="high"') !== false, 'YouTube-Vorschaubild verzögert, zählt nicht als erstes Bild');

/* ===== a3 Lazy Load aktiv ===== */
$GLOBALS['opt']['active_plugins'] = ['a3-lazy-load/a3-lazy-load.php', '1ab-speed/1ab-speed.php'];
ok(abspeed_a3_active(), 'a3 Lazy Load wird über die Plugin-Liste erkannt');
setopt([]); reset_page();
$h = abspeed_content('<img src="/a.jpg" width="1" height="1"><img src="/b.jpg" width="1" height="1"><div style="background-image:url(/c.jpg)"></div><div style="background-image:url(/d.jpg)"></div><iframe src="https://karte.test/x"></iframe><video autoplay src="/v.mp4"></video><video autoplay src="/w.mp4"></video>');
ok(strpos($h, '<img src="/b.jpg"') !== false && strpos($h, 'abspeed-bg') === false && strpos($h, 'data-abs-') === false, 'a3 aktiv: kein doppeltes Lazy Load (Bilder, Hintergründe, Iframes, Videos)');
ok(strpos($h, 'class="a3-notlazy"') !== false && strpos($h, 'fetchpriority="high"') !== false, 'a3 aktiv: Hauptbild bekommt a3-notlazy und hohe Priorität');
ok(strpos($h, '<iframe loading="lazy" src="https://karte.test/x">') !== false, 'a3 aktiv: Iframe nur mit eingebautem loading=lazy');
$h = abspeed_img(['<img class="lazy lazy-hidden" data-src="/x.jpg" src="data:image/gif;base64,R0">']);
ok($h === '<img class="lazy lazy-hidden" data-src="/x.jpg" src="data:image/gif;base64,R0">', 'Von a3 bearbeitetes Bild bleibt unangetastet');
ok(out('abspeed_head') === '', 'a3 aktiv: kein Kopf-Skript für Hintergründe');
ob_start(); abspeed_a3_notice_html(); $n = ob_get_clean();
ok(strpos($n, 'a3 Lazy Load kann jetzt deaktiviert werden') !== false, 'Hinweis „a3 Lazy Load kann jetzt deaktiviert werden“');
$GLOBALS['opt']['active_plugins'] = ['1ab-speed/1ab-speed.php'];
ok(!abspeed_a3_active(), 'a3 nicht aktiv erkannt');

/* ===== jquery-migrate ===== */
setopt([]); abspeed_jq_migrate();
ok(in_array('jquery-migrate', $GLOBALS['wps']->registered['jquery']->deps, true), 'jquery-migrate: Standard aus → bleibt');
setopt(['jq_migrate' => 1]); abspeed_jq_migrate();
ok($GLOBALS['wps']->registered['jquery']->deps === ['jquery-core'], 'jquery-migrate: eingeschaltet → nicht mehr an jquery gehängt');

/* ===== Inline-CSS auslagern ===== */
rrm($GLOBALS['updir']);
$big = str_repeat('.a{color:red}', 200); // 2,6 KB
$head = "<meta charset=\"utf-8\">\n<style id=\"generate-style-inline-css\">\n$big\n</style>\n<link rel=\"stylesheet\" href=\"/x.css\">\n<style id=\"klein-inline-css\">.b{x:y}</style>\n<style id=\"wp-custom-css\">\n" . str_repeat('.c{background:url(/wp-content/uploads/c.png)}', 40) . "\n</style>\n";
setopt([]);
ok(abspeed_css_on() === false, 'CSS-Modul standardmäßig aus');
ob_start(); echo 'X'; abspeed_css_head_start(); echo $head; abspeed_css_head_end(); $o = ob_get_clean();
ok($o === 'X' . $head, 'Ausgeschaltet: Kopf unverändert');
setopt(['css_extern' => 1]);
ok(abspeed_css_on(), 'Eingeschaltet aktiv');
$o = abspeed_css_process($head);
ok(preg_match('#<link rel="stylesheet" id="generate-style-inline-css" href="https://beispiel\.test/wp-content/uploads/1ab-speed-css/generate-style-inline-css-([0-9a-f]{12})\.css" media="all" />#', $o, $m1) === 1, 'Theme-Inline-CSS → <link> auf versionierte Datei (https)');
ok(strpos($o, '<style id="klein-inline-css">.b{x:y}</style>') !== false, 'Kleiner/nicht ausgewählter Block bleibt inline');
ok(strpos($o, 'id="wp-custom-css" href=') !== false, 'Customizer „Zusätzliches CSS“ ausgelagert');
ok(strpos($o, '<meta charset="utf-8">') === 0 && strpos($o, '<link rel="stylesheet" href="/x.css">') !== false && strpos($o, 'generate-style-inline-css') < strpos($o, '/x.css') && strpos($o, '/x.css') < strpos($o, 'wp-custom-css'), 'Reihenfolge im Kopf bleibt gleich');
$f1 = $GLOBALS['updir'] . '/1ab-speed-css/generate-style-inline-css-' . $m1[1] . '.css';
ok(is_file($f1) && file_get_contents($f1) === $big, 'Datei enthält genau das CSS');
$cf = glob($GLOBALS['updir'] . '/1ab-speed-css/wp-custom-css-*.css');
ok($cf && strpos(file_get_contents($cf[0]), 'url(https://beispiel.test/wp-content/uploads/c.png)') !== false, 'Adressen /wp-content/… werden absolut (Datei liegt woanders)');
ok(is_file($GLOBALS['updir'] . '/1ab-speed-css/index.php'), 'Ordner hat index.php');
$o2 = abspeed_css_process(str_replace('.a{color:red}', '.a{color:blue}', $head));
preg_match('#generate-style-inline-css-([0-9a-f]{12})\.css#', $o2, $m2);
ok($m2 && $m2[1] !== $m1[1], 'CSS geändert → neuer Dateiname (Cache erneuert sich)');
$rel = '<style id="neve-style-inline-css">' . str_repeat('.d{background:url(bild.png)}', 50) . '</style>';
ok(abspeed_css_process($rel) === $rel, 'Seitenrelative Adresse im CSS → bleibt sicher inline');
$auto = '<style>' . str_repeat('.e{margin:0}', 400) . '</style>';
ok(abspeed_css_process($auto) === $auto, 'Block ohne ID bleibt inline (ohne „andere große Blöcke“)');
setopt(['css_extern' => 1, 'css_auto' => 1]);
ok(strpos(abspeed_css_process($auto), 'inline-') !== false && strpos(abspeed_css_process($auto), '<link') === 0, 'Mit „andere große Blöcke“: Block ohne ID (z. B. Sparkling) ausgelagert');
setopt(['css_extern' => 1]);
// Puffer-Kette über wp_head
ob_start(); abspeed_css_head_start(); echo $head; abspeed_css_head_end(); $o3 = ob_get_clean();
ok(strpos($o3, '<link rel="stylesheet" id="generate-style-inline-css"') !== false, 'wp_head-Puffer: Ersetzung im echten Ablauf');
ob_start(); abspeed_css_head_start(); echo $head; ob_start(); echo 'fremd'; abspeed_css_head_end(); ob_end_flush(); $o4 = ob_get_clean();
ok($o4 === $head . 'fremd', 'Fremder offener Puffer: nichts verändert, nichts verloren');
$GLOBALS['customize'] = true; ok(!abspeed_css_on(), 'Customizer-Vorschau: bleibt inline'); $GLOBALS['customize'] = false;
// Schreiben scheitert → inline
rrm($GLOBALS['updir']); mkdir($GLOBALS['updir'], 0777, true); file_put_contents($GLOBALS['updir'] . '/1ab-speed-css', 'datei statt ordner');
$h5 = str_replace(['red', 'c.png'], ['green', 'c5.png'], $head); $o5 = abspeed_css_process($h5);
ok($o5 === $h5 && get_transient('abspeed_css_fail') && !empty(get_option('abspeed_css_err')['msg']), 'Ordner nicht anlegbar → alles bleibt inline, Fehler gemerkt (1 Std. Pause)');
unlink($GLOBALS['updir'] . '/1ab-speed-css'); delete_transient('abspeed_css_fail');
// Selbsttest
$GLOBALS['http_code'] = 200; ok(abspeed_css_selftest() === true && !get_option('abspeed_css_blocked'), 'Selbsttest: Datei erreichbar');
$GLOBALS['http_code'] = 403; ok(abspeed_css_selftest() === false && get_option('abspeed_css_blocked') && !abspeed_css_on(), 'Selbsttest: 403 → Modul gesperrt, CSS bleibt inline');
$GLOBALS['http_code'] = 0; ok(abspeed_css_selftest() === true && !get_option('abspeed_css_blocked'), 'Selbsttest: Server erreicht sich nicht selbst → nicht sperren, nur Hinweis');
$GLOBALS['http_code'] = 200;
// Aufräumen
abspeed_css_process($head);
$files = glob($GLOBALS['updir'] . '/1ab-speed-css/*.css'); touch($files[0], time() - 40 * DAY_IN_SECONDS);
ok(abspeed_css_cleanup() === 1 && count(glob($GLOBALS['updir'] . '/1ab-speed-css/*.css')) === count($files) - 1, 'Aufräumen löscht nur Dateien, die 30 Tage nicht benutzt wurden');
// Einstellungen speichern
$s = abspeed_sanitize(['css_extern' => '1', 'css_ids' => "wp-custom-css, <b>böse</b>\nneve-style-inline-css", 'skip_n' => '99', 'exclude_src' => "logo\nicon"]);
ok($s['css_ids'] === 'wp-custom-css neve-style-inline-css' && $s['skip_n'] === 20 && $s['exclude_src'] === 'logo icon' && $s['css_extern'] === 1 && $s['jq_migrate'] === 0, 'Einstellungen werden sauber gespeichert');
rrm($GLOBALS['updir']);

echo $fail ? "\n$fail FEHLER\n" : "\nAlles bestanden\n";
exit($fail ? 1 : 0);

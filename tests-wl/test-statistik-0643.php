<?php
// Offline-Test 1AB-Test-Statistik 0.64.3: Klickliste, Heatmap-Flecken, Zahlen an den Links, Popup 30 Tage, Widerspruch gegen die Wiedergabe.
// Aufruf: php tests-wl/test-statistik-0643.php [Pfad zu mini-statistik.php]
require __DIR__ . '/lib/wp-stubs.php';
if (!function_exists('checked')) { function checked($a, $b, $e = true) { return $a == $b ? ' checked' : ''; } }
if (!function_exists('selected')) { function selected($a, $b, $e = true) { return $a == $b ? ' selected' : ''; } }
if (!function_exists('esc_textarea')) { function esc_textarea($t) { return htmlspecialchars((string)$t); } }
if (!function_exists('sanitize_textarea_field')) { function sanitize_textarea_field($t) { return trim(strip_tags((string)$t)); } }
if (!function_exists('get_locale')) { function get_locale() { return $GLOBALS['loc'] ?? 'de_DE'; } }
require $argv[1] ?? dirname(__DIR__) . '/statistik/src/mini-statistik/mini-statistik.php';
global $wpdb;

function js_ok($js) { // Skript mit Node auf Syntaxfehler prüfen
    $f = tempnam(sys_get_temp_dir(), 'ms') . '.js'; file_put_contents($f, $js);
    exec('node --check ' . escapeshellarg($f) . ' 2>&1', $o, $rc); unlink($f);
    return [$rc === 0, implode("\n", $o)];
}

ok(version_compare(Mini_Statistik::VERSION, '0.64.4', '>=') && (int)Mini_Statistik::DB_VERSION >= 22, 'Version mindestens 0.64.4, Datenbank-Stand mindestens 22');

// ---------- Klickliste ----------
$L = 'Mini_Statistik_Heatmap_Plus';
$a = $L::lesbar('Link amazon.de · Zum Angebot');
ok($a['art'] === 'Link' && $a['ziel'] === 'amazon.de' && $a['text'] === 'Zum Angebot', 'Klickliste: Link mit Ziel und Text');
$a = $L::lesbar('Link /ratgeber/igel/ · Igel im Winter');
ok($a['art'] === 'Link' && $a['ziel'] === '/ratgeber/igel/' && $a['text'] === 'Igel im Winter', 'Klickliste: interner Link mit Pfad');
$a = $L::lesbar(Mini_Statistik_Heatmap_Plus::text('Link  · ')); ok($a['art'] === 'Link' && $a['text'] === 'Link ohne Text', 'Klickliste: Link ohne Text und Ziel bekommt einen Namen (gespeicherte Namen sind getrimmt)');
$a = $L::lesbar(Mini_Statistik_Heatmap_Plus::text('Link amazon.de · ')); ok($a['art'] === 'Link' && $a['text'] === 'amazon.de', 'Klickliste: Link ohne Text zeigt das Ziel');
$a = $L::lesbar(Mini_Statistik_Heatmap_Plus::text('Knopf · ')); ok($a['art'] === 'Knopf' && $a['text'] === 'Knopf ohne Text', 'Klickliste: Knopf ohne Text');
$a = $L::lesbar('Knopf · Weiter'); ok($a['art'] === 'Knopf' && $a['text'] === 'Weiter', 'Klickliste: Knopf');
$a = $L::lesbar('Bild · igel.jpg'); ok($a['art'] === 'Bild' && $a['text'] === 'igel.jpg', 'Klickliste: Bild');
$a = $L::lesbar('Bild ohne Link · igel.jpg'); ok($a['art'] === 'Bild' && $a['text'] === 'igel.jpg', 'Klickliste: Bild ohne Link');
$a = $L::lesbar('Irgendwas'); ok($a['art'] === 'Stelle' && $a['text'] === 'Irgendwas', 'Klickliste: unbekannte Form bleibt lesbar');
ok($L::lesbar_text('Link amazon.de · Zum Angebot') === 'Link: Zum Angebot (amazon.de)', 'Kurztext für die Anzeige auf der Seite');

$h = $L::klick_karte('Das wurde am meisten angeklickt', [['Link amazon.de · <b>Fett</b> & "x"', 12, 3], ['Knopf · Weiter', 4, 1]], 'leer', true);
ok(strpos($h, 'Das wurde am meisten angeklickt') !== false && strpos($h, '12') !== false && strpos($h, 'amazon.de') !== false, 'Klickliste: Titel, Klicks, Ziel');
ok(strpos($h, '<b>Fett</b>') === false && strpos($h, '&lt;b&gt;Fett&lt;/b&gt;') !== false, 'Klickliste: Texte aus der Seite nur als Text, nie als HTML');
ok(strpos($h, '>1<') !== false && strpos($h, '<th class="num">Seiten</th>') !== false, 'Klickliste: Spalte Seiten für die ganze Website');
ok(strpos($L::klick_karte('T', [['Knopf · Weiter', 4, 1]], 'leer'), 'Seiten</th>') === false, 'Klickliste: einzelne Seite ohne Spalte Seiten');
ok(strpos($L::klick_karte('T', [], 'Noch keine Klicks.'), 'Noch keine Klicks.') !== false, 'Klickliste: leer zeigt einen Hinweis');
$wpdb->q = []; $wpdb->regeln = ['/SHOW TABLES/' => ['wp_ms_heat_el'], '/GROUP BY eh/' => [['el' => 'Knopf · Weiter', 'n' => '7', 'seiten' => '2']]];
$r = $L::klick_rohdaten('/a/', 'm', 15);
ok($r === [['Knopf · Weiter', 7, 2]], 'Klickliste: Zeilen aus der Datenbank (Text, Klicks, Seiten)');
$sql = implode(' ', $wpdb->q);
ok(strpos($sql, "art = 'e'") !== false && strpos($sql, "pfad = '/a/'") !== false && strpos($sql, "dev = 'm'") !== false, 'Klickliste: nur Elementklicks, nur diese Seite und dieses Gerät');
$wpdb->q = []; $L::klick_rohdaten('', '', 15);
ok(strpos(implode(' ', $wpdb->q), 'pfad =') === false, 'Klickliste: ohne Seite = ganze Website');

// ---------- Heatmap: Flecken, Seite, Einzelansicht ----------
$svg = Mini_Statistik_Heatmap::svg(['v' => 10, 'r' => array_fill(0, 20, .5), 'z' => array_fill(0, 20, 2.0), 'k' => [[3, 4, 9], [4, 4, 5]]]);
ok(strpos($svg, 'radialGradient') !== false && substr_count($svg, 'url(#msglut)') === 2 && strpos($svg, 'Rasterfeld') !== false, 'Heatmap: weiche Flecken statt harter Punkte, Hinweis auf das Rasterfeld');
$GLOBALS['cap'] = true; $GLOBALS['login'] = true; $_GET['ms_heat'] = '1';
ob_start(); Mini_Statistik_Heatmap::overlay(); $ov = ob_get_clean();
preg_match('~<script>(.*)</script>~s', $ov, $m); $js = $m[1] ?? '';
[$syn, $msg] = js_ok($js);
ok($js !== '' && $syn, 'Heatmap auf der Seite: Skript ohne Syntaxfehler ' . $msg);
ok(strpos($js, 'Klickpunkte (grobes Raster)') !== false && strpos($js, 'Zahl am Link') !== false && strpos($js, 'Am meisten angeklickt') !== false, 'Heatmap auf der Seite: Zahlen an Links, Punkte abschaltbar, Liste im Rahmen');
ok(strpos($js, 'input[type=submit]') !== false && strpos($js, '"Link "+h+" · "') !== false, 'Heatmap auf der Seite: gleiche Schlüssel wie im Zählskript');
$cnt = file_get_contents(dirname(__DIR__) . '/statistik/src/mini-statistik/module/heatmap-plus.php');
preg_match('/function desc\(e\)\{(.*?)return""\}/s', str_replace("\n", '', $cnt), $d1);
ok(strpos($js, '"Knopf · "+tx_(b.textContent||b.value||b.getAttribute("aria-label"))') !== false && strpos($cnt, '"Knopf · "+tx_(b.textContent||b.value||b.getAttribute("aria-label"))') !== false, 'Bezeichnung von Knöpfen in Zählskript und Ansicht gleich');
unset($_GET['ms_heat']); $GLOBALS['cap'] = false; $GLOBALS['login'] = false;
// REST: liefert die Elementklicks mit
class Req { function __construct($p) { $this->p = $p; } function get_param($k) { return $this->p[$k] ?? null; } }
$wpdb->q = []; $wpdb->regeln = ['/SHOW TABLES/' => ['x'], '/art = \'e\'/' => [['el' => 'Link amazon.de · Zum Angebot', 'n' => '5', 'seiten' => '1']]];
$res = Mini_Statistik_Heatmap::rest_lesen(new Req(['pfad' => '/a/', 'dev' => 'm']));
ok(isset($res->data['e']) && $res->data['e'][0] === ['Link amazon.de · Zum Angebot', 5, 'Link: Zum Angebot (amazon.de)'], 'Heatmap-Daten für die Seite enthalten die Elementklicks');
$q = $_GET; $_GET['hdev'] = '';
$wpdb->regeln = ['/SHOW TABLES/' => ['x'], '/art = \'e\'/' => [['el' => 'Knopf · Weiter', 'n' => '7', 'seiten' => '1']], '/typ, px, py/' => [['typ' => 'v', 'px' => 0, 'py' => 0, 'n' => '40', 's' => 0], ['typ' => 'k', 'px' => 3, 'py' => 4, 'n' => '2', 's' => 0]]];
$det = Mini_Statistik_Heatmap::detail('/a/', '', function ($x) { return 'https://x.test/?' . http_build_query(array_filter($x)); }, 'https://x.test/');
ok(strpos($det, 'Das wurde am meisten angeklickt') !== false && strpos($det, 'Weiter') !== false, 'Einzelansicht: Klickliste mit den Klicks der Seite');
ok(strpos($det, 'grobe Übersicht') !== false && strpos($det, 'Rasterfeld') !== false, 'Einzelansicht: Punkte als grobe Übersicht gekennzeichnet und erklärt');
ok(strpos($det, 'Das wurde am meisten angeklickt') < strpos($det, 'Wo wird gelesen und geklickt?'), 'Einzelansicht: erst die Liste, dann die Punkte-Übersicht');
$GLOBALS['wpdb']->regeln = [];
ok(strpos(Mini_Statistik::heat_html('https://x.test/admin'), 'Das wird auf dieser Website am meisten angeklickt') !== false, 'Seitenliste: Karte mit den meistgeklickten Elementen der ganzen Website');

// ---------- Popup: 30 Tage ----------
ok(AB1_Weiterlesen::std()['pop_tage'] === 30, 'Popup: Standard 30 Tage');
$t0 = 30 * 86400 * 700 + 100; // Anfang eines 30-Tage-Blocks
$k30a = AB1_Weiterlesen::kennung('1.2.3.4', 'UA', 'geheim', $t0, 30); $k30b = AB1_Weiterlesen::kennung('1.2.3.4', 'UA', 'geheim', $t0 + 20 * 86400, 30);
$k7a = AB1_Weiterlesen::kennung('1.2.3.4', 'UA', 'geheim', $t0); $k7b = AB1_Weiterlesen::kennung('1.2.3.4', 'UA', 'geheim', $t0 + 20 * 86400);
ok($k30a === $k30b, 'Kennung bleibt bei 30 Tagen Sperre auch nach 20 Tagen gleich (sonst wäre die Sperre nach einer Woche weg)');
ok($k7a !== $k7b, 'Kennung mit 7 Tagen wechselt wie bisher');
ok(AB1_Weiterlesen::kennung('1.2.3.4', 'UA', 'geheim', $t0) === AB1_Weiterlesen::kennung('1.2.3.4', 'UA', 'geheim', $t0, 7), 'Ohne Angabe gilt weiter 7 Tage (alte Aufrufe unverändert)');
ok($k30a !== AB1_Weiterlesen::kennung('1.2.3.5', 'UA', 'geheim', $t0, 30) && $k30a !== AB1_Weiterlesen::kennung('1.2.3.4', 'UA', 'anderes', $t0, 30), 'Kennung: andere IP oder anderer Schlüssel = andere Kennung');
ok(preg_match('/^[a-f0-9]{64}$/', $k30a) === 1 && strpos($k30a, '1.2.3.4') === false, 'Kennung: nicht umkehrbar, keine IP im Klartext');
$GLOBALS['opt']['ab1_wl_opt'] = ['pop_tage' => 7, 'pop_sek' => 12];
ok(Mini_Statistik::popup_tage_migrieren() === true && $GLOBALS['opt']['ab1_wl_opt']['pop_tage'] === 30 && $GLOBALS['opt']['ab1_wl_opt']['pop_sek'] === 12, 'Umstellung: gespeicherte 7 Tage werden 30, übrige Einstellungen bleiben');
$GLOBALS['opt']['ab1_wl_opt'] = ['pop_tage' => 14];
ok(Mini_Statistik::popup_tage_migrieren() === false && $GLOBALS['opt']['ab1_wl_opt']['pop_tage'] === 14, 'Umstellung: eigener Wert (14) bleibt');
$GLOBALS['opt']['ab1_wl_opt'] = [];
ok(Mini_Statistik::popup_tage_migrieren() === false && AB1_Weiterlesen::opt('pop_tage') === 30, 'Umstellung: nichts gespeichert = Standard 30');
$GLOBALS['opt']['ab1_wl_opt'] = ['pop_tage' => 90]; ok(AB1_Weiterlesen::opt('pop_tage') === 90, 'Popup: bis 90 Tage einstellbar');
$GLOBALS['opt']['ab1_wl_opt'] = [];

// ---------- Widerspruch gegen die Wiedergabe ----------
ok(strpos(file_get_contents(dirname(__DIR__) . '/statistik/src/mini-statistik/module/replay.php'), "add_shortcode('ms_wiedergabe_widerspruch', [__CLASS__, 'widerspruch_shortcode'])") !== false && is_callable(['Mini_Statistik_Replay', 'widerspruch_shortcode']), 'Kurzcode [ms_wiedergabe_widerspruch] ist angemeldet');
foreach (['de_DE' => 'Aufzeichnung in diesem Browser ausschalten', 'en_US' => 'Turn off recording in this browser', 'fr_FR' => 'Désactiver l’enregistrement', 'es_ES' => 'Desactivar la grabación', 'it_IT' => 'Turn off recording'] as $loc => $txt) {
    $GLOBALS['loc'] = $loc; $out = Mini_Statistik_Replay::widerspruch_shortcode();
    ok(strpos($out, trim(json_encode($txt), '"')) !== false, "Widerspruch-Knopf in der Sprache $loc");
}
$GLOBALS['loc'] = 'de_DE'; $out = Mini_Statistik_Replay::widerspruch_shortcode();
preg_match('~<script>(.*)</script>~s', $out, $m);
[$syn, $msg] = js_ok($m[1] ?? '');
ok($syn, 'Widerspruch-Skript ohne Syntaxfehler ' . $msg);
ok(strpos($out, 'setItem("ms_rp_off","1")') !== false && strpos($out, 'cookie') === false && strpos($out, 'fetch') === false && strpos($out, 'XMLHttpRequest') === false, 'Widerspruch: nur ein Eintrag im Browser, kein Cookie, nichts zum Server');
$rs = Mini_Statistik_Replay::skript();
ok(strpos($rs, 'localStorage.getItem("ms_rp_off")==="1")return') !== false && strpos($rs, 'setItem') === false, 'Aufnahme beachtet den Widerspruch und speichert selbst nichts');
[$syn, $msg] = js_ok('var c={},tx=function(){};' . $rs); ok($syn, 'Aufnahme-Skript ohne Syntaxfehler ' . $msg);
[$syn, $msg] = js_ok('var c={},tx=function(){};' . Mini_Statistik_Heatmap::skript() . Mini_Statistik_Heatmap_Plus::skript()); ok($syn, 'Heatmap-Zählskripte ohne Syntaxfehler ' . $msg);
$ab = Mini_Statistik_Replay::datenschutz_absatz(false, 30, 10);
ok(strpos($ab, '[ms_wiedergabe_widerspruch]') !== false && strpos($ab, '30 Tagen') !== false && strpos($ab, 'etwa 10 %') !== false && strpos($ab, 'Do Not Track') !== false && strpos($ab, 'kein Cookie') !== false, 'Datenschutz-Absatz (Deutsch): Anteil, Löschfrist, Widerspruch, kein Cookie');
ok(strpos(Mini_Statistik_Replay::datenschutz_absatz(true, 30), 'nur mit Ihrer Einwilligung') !== false, 'Datenschutz-Absatz nennt die Einwilligung, wenn verlangt');
ok(strpos(Mini_Statistik_Replay::datenschutz_absatz_en(false, 14, 5), 'deleted after 14 days') !== false && strpos(Mini_Statistik_Replay::datenschutz_absatz_en(false, 14, 5), '[ms_wiedergabe_widerspruch]') !== false, 'Datenschutz-Absatz (Englisch)');
$es = Mini_Statistik_Replay::einstellungen_html(true);
ok(strpos($es, 'Widerspruch und Textbaustein') !== false && strpos($es, '[ms_wiedergabe_widerspruch]') !== false && substr_count($es, '<textarea readonly') === 2, 'Einstellungen: Widerspruch und Textbaustein (Deutsch, Englisch) auch bei ausgeschalteter Aufzeichnung');
ok(empty(Mini_Statistik_Replay::opts()['an']) && !Mini_Statistik_Replay::aktiv(), 'Die Aufzeichnung bleibt ausgeschaltet');
ok(strpos(Mini_Statistik::datenschutz_text(), 'Sitzungs-Wiedergabe') === false, 'Datenschutz-Textbaustein der Statistik nennt die Wiedergabe nicht, solange sie aus ist');
$GLOBALS['opt']['ms_replay'] = ['an' => 1, 'anteil' => 10, 'tage' => 30]; $GLOBALS['filter']['ms_pro_an'] = true; $GLOBALS['opt']['ms_pro'] = $GLOBALS['opt']['ms_pro'] ?? [];
if (Mini_Statistik_Replay::aktiv()) ok(strpos(Mini_Statistik::datenschutz_text(), '[ms_wiedergabe_widerspruch]') !== false, 'Datenschutz-Textbaustein der Statistik enthält den Widerspruch, sobald die Wiedergabe läuft');

// ---------- Geschwindigkeit der Besucherseite (0.64.4) ----------
$pl = Mini_Statistik_Heatmap_Plus::skript();
ok(strpos($pl, 'MO=Date.now') === false && substr_count($pl, 'new MutationObserver') === 1 && strpos($pl, 'ob.disconnect()') !== false, 'Besucherseite: Änderungsbeobachter läuft nur kurz nach einem Klick auf etwas Unklickbares, nicht dauerhaft');
$iv = substr($pl, strpos($pl, 'setInterval(function(){if(document.hidden||!HD.length)'), 400); $iv = substr($iv, 0, strpos($iv, '},1000);'));
ok(strpos($iv, 'getBoundingClientRect') === false && strpos($iv, 'scrollY') !== false, 'Besucherseite: Sekundentakt liest keine Layout-Daten (Positionen der Überschriften werden gemerkt)');
$all = Mini_Statistik_Heatmap::skript() . $pl; ok(substr_count($all, 'setInterval(') === 2, 'Besucherseite: höchstens zwei Sekundentakte, beide nur bei sichtbarem Tab');
$wpdb->regeln = ['/SHOW TABLES/' => ['x'], '/GROUP BY eh/' => [['el' => 'Knopf · A', 'n' => '3', 'seiten' => '1']]]; $GLOBALS['tr'] = [];
Mini_Statistik_Heatmap_Plus::klick_rohdaten('', '', 15); $wpdb->q = []; $zw = Mini_Statistik_Heatmap_Plus::klick_rohdaten('', '', 15);
ok($zw === [['Knopf · A', 3, 1]] && !array_filter($wpdb->q, function ($q) { return strpos($q, 'GROUP BY eh') !== false; }), 'Backend: Klickliste der ganzen Website wird 10 Minuten zwischengespeichert (zweiter Aufruf ohne Abfrage)');

ende();

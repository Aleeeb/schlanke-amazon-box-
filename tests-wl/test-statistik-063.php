<?php
// Offline-Test 1AB-Test-Statistik 0.63: Heatmap-Modul und Drill-down. Aufruf: php tests-wl/test-statistik-063.php [Pfad zu mini-statistik.php]
require __DIR__ . '/lib/wp-stubs.php';
require $argv[1] ?? dirname(__DIR__) . '/statistik/src/mini-statistik/mini-statistik.php';
global $wpdb;

ok(version_compare(Mini_Statistik::VERSION, '0.63.0', '>='), 'Version ab 0.63.0 (' . Mini_Statistik::VERSION . ')');
$kopf = file_get_contents((new ReflectionClass('Mini_Statistik'))->getFileName());
ok(strpos($kopf, ' * Version: ' . Mini_Statistik::VERSION) !== false, 'Kopfzeile passt zur Version');
ok(class_exists('Mini_Statistik_Heatmap') && class_exists('Mini_Statistik_Drilldown') && class_exists('Mini_Statistik_UI'), 'Module geladen (Heatmap, Drill-down, Oberfläche)');

// ---------- Heatmap: gleiche Tabelle und Messregeln wie Affiliate Help ----------
ok(Mini_Statistik_Heatmap::tabelle() === 'wp_sab_heat', 'Heatmap nutzt die bisherige Tabelle wp_sab_heat (keine Daten verloren)');
Mini_Statistik_Heatmap::tabelle_anlegen();
$sql = end($GLOBALS['dbdelta']);
ok(strpos($sql, 'CREATE TABLE wp_sab_heat') !== false && strpos($sql, 'UNIQUE KEY zaehler (tag, pfad, dev, typ, px, py)') !== false && strpos($sql, 'pfad VARCHAR(190)') !== false, 'Tabelle mit identischem Aufbau (dbDelta ändert bestehende nicht)');
ok(strpos($sql, 'ip') === false || !preg_match('/\bip\b/i', $sql), 'Heatmap-Tabelle ohne IP-Spalte');

$z = Mini_Statistik_Heatmap::zeilen(['f' => 1, 'r' => 3, 'z' => ['0' => 5, '2' => 1000, '25' => 3, '-1' => 4], 'k' => [[3, 10], [99, 99], 'x', [1]]]);
$typen = array_count_values(array_column($z, 0));
ok(($typen['v'] ?? 0) === 1 && ($typen['r'] ?? 0) === 4, 'Erster Teil: 1 Aufruf und Lesetiefe Streifen 0–3');
$zz = array_values(array_filter($z, function ($x) { return $x[0] === 'z'; }));
ok(count($zz) === 2 && $zz[0][4] === 5 && $zz[1][4] === 895, 'Verweilzeit: höchstens 900 s je Meldung, ungültige Streifen fallen weg');
$kk = array_values(array_filter($z, function ($x) { return $x[0] === 'k'; }));
ok(count($kk) === 2 && $kk[1][1] === 19 && $kk[1][2] === 49, 'Klickpunkte im Raster 20 × 50 begrenzt, Unsinn verworfen');
ok(Mini_Statistik_Heatmap::zeilen(['z' => [], 'k' => []]) === [], 'leere Meldung: keine Zeilen');
ok(Mini_Statistik_Heatmap::pfad('https://x.test/garten/igel/?a=1') === '/garten/igel/' && Mini_Statistik_Heatmap::pfad('/a b') === '' && strlen(Mini_Statistik_Heatmap::pfad('/' . str_repeat('a', 300))) === 190, 'Pfad wie bisher bereinigt (ohne Query, höchstens 190 Zeichen)');

$a = Mini_Statistik_Heatmap::auswerten([
    ['typ' => 'v', 'px' => 0, 'py' => 0, 'n' => 10, 's' => 0],
    ['typ' => 'r', 'px' => 0, 'py' => 0, 'n' => 10, 's' => 0], ['typ' => 'r', 'px' => 0, 'py' => 1, 'n' => 5, 's' => 0],
    ['typ' => 'z', 'px' => 0, 'py' => 1, 'n' => 5, 's' => 42],
    ['typ' => 'k', 'px' => 4, 'py' => 7, 'n' => 3, 's' => 0],
]);
ok($a['v'] === 10 && $a['r'][0] == 1 && $a['r'][1] == 0.5 && $a['z'][1] == 4.2 && $a['k'] === [[4, 7, 3]], 'Auswertung wie bisher (Anteil je Streifen, Ø Sekunden, Klickpunkte)');
$svg = Mini_Statistik_Heatmap::svg($a);
ok(strpos($svg, '<svg') === 0 && substr_count($svg, '<rect') === 20 && substr_count($svg, '<circle') === 1 && strpos($svg, '50 %') !== false, 'Seitenbild: 20 Streifen, Klickpunkt, Anteil je Streifen');
ok(Mini_Statistik_Heatmap::seiten_url('/unter/seite/') === 'https://x.test/unter/seite/?ms_heat=1', 'Link „Auf der Seite ansehen“ ohne doppeltes Unterverzeichnis');

// aktiv() je nach Modus
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'off'];
ok(!Mini_Statistik_Heatmap::aktiv(), 'Modus Aus: Statistik erfasst keine Heatmap (Affiliate Help bleibt zuständig)');
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'client', 'hub_url' => ''];
ok(!Mini_Statistik_Heatmap::aktiv(), 'Sender ohne Zentrale: nicht aktiv (Zählskript läuft dort nicht)');
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'client', 'hub_url' => 'https://hub.test', 'site_key' => 'k'];
ok(Mini_Statistik_Heatmap::aktiv(), 'Sender mit Zentrale: aktiv');
$GLOBALS['opt']['sab_heat'] = '0';
ok(!Mini_Statistik_Heatmap::aktiv() && !Mini_Statistik_Heatmap::an(), 'Schalter sab_heat = 0 gilt weiter für beide');
unset($GLOBALS['opt']['sab_heat']);
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub', 'sites' => "x.test|geheim"];
ok(Mini_Statistik_Heatmap::aktiv(), 'Zentrale: aktiv');

// Zählskript enthält die Heatmap genau dann, wenn aktiv
ob_start(); Mini_Statistik::print_script(); $js = ob_get_clean();
ok(strpos($js, '"hm":"https:\/\/x.test\/?rest_route=\/mini-statistik\/v1\/heat"') !== false && strpos($js, 'if(c.hm)(function(){') !== false, 'Zählskript: Heatmap an die eigene Seite');
ok(strpos($js, 'document.cookie') === false && strpos($js, 'localStorage.setItem') === false, 'Heatmap ohne Cookie und ohne eigene Speicherung im Browser');
ok(substr_count($js, '<script>') === 1, 'kein zusätzliches Skript-Tag (eingebettet in das vorhandene Zählskript)');
$GLOBALS['opt']['sab_heat'] = '0';
ob_start(); Mini_Statistik::print_script(); $js0 = ob_get_clean();
ok(strpos($js0, 'c.hm') === false && strpos($js0, '"hm"') === false, 'Heatmap aus: Zählskript ohne Heatmap');
ok(strlen(Mini_Statistik_Heatmap::skript()) < 1300, 'Heatmap-Teil klein (' . strlen(Mini_Statistik_Heatmap::skript()) . ' Zeichen)');
ok(strlen($js) - strlen($js0) < 1300 + 5500, 'Heatmap mit Plus zusammen unter 7 KB inline (' . (strlen($js) - strlen($js0)) . ' Zeichen, gezippt rund ein Drittel)');
unset($GLOBALS['opt']['sab_heat']);
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'off'];
ob_start(); Mini_Statistik::print_script(); $jso = ob_get_clean();
ok(strpos($jso, '<script>') === false, 'Modus Aus: gar kein Zählskript');

// Speichern über REST: Roboter, Redaktion und abgeschalteter Schalter werden nicht gezählt
class FakeReq { public $b; function __construct($b) { $this->b = $b; } function get_body() { return $this->b; } function get_param($k) { return $this->p[$k] ?? null; } public $p = []; }
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0) Chrome/120';
$wpdb->q = [];
$r = Mini_Statistik_Heatmap::rest_speichern(new FakeReq(json_encode(['hm' => 1, 'p' => '/igel/', 'dev' => 'm', 'f' => 1, 'r' => 0, 'z' => ['0' => 3], 'k' => [[1, 1]]])));
$ins = implode("\n", $wpdb->q);
ok($r->status === 204 && strpos($ins, 'INSERT INTO wp_sab_heat (tag, pfad, dev, typ, px, py, n, s) VALUES') !== false && strpos($ins, "'/igel/'") !== false && strpos($ins, "'m'") !== false && strpos($ins, 'ON DUPLICATE KEY UPDATE n = n + VALUES(n)') !== false, 'Besucher: Zähler in wp_sab_heat (Handy)');
$wpdb->q = [];
$_SERVER['HTTP_USER_AGENT'] = 'Googlebot/2.1';
Mini_Statistik_Heatmap::rest_speichern(new FakeReq(json_encode(['hm' => 1, 'p' => '/igel/', 'f' => 1])));
ok(!$wpdb->q, 'Roboter: nichts gespeichert');
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Chrome/120'; $GLOBALS['login'] = true; $GLOBALS['cap'] = true;
Mini_Statistik_Heatmap::rest_speichern(new FakeReq(json_encode(['hm' => 1, 'p' => '/igel/', 'f' => 1])));
ok(!$wpdb->q, 'angemeldete Redaktion: nichts gespeichert');
$GLOBALS['login'] = false; $GLOBALS['cap'] = false;
Mini_Statistik_Heatmap::rest_speichern(new FakeReq(json_encode(['p' => '/igel/', 'f' => 1])));
ok(!$wpdb->q, 'Meldung ohne Heatmap-Kennzeichen: nichts gespeichert');
Mini_Statistik_Heatmap::rest_speichern(new FakeReq(json_encode(['hm' => 1, 'pfad' => '/alt/', 'f' => 1])));
ok(strpos(implode("\n", $wpdb->q), "'/alt/'") !== false, 'altes Feld „pfad“ (Affiliate-Help-Format) wird auch verstanden');

// Anzeige: Statistik zeigt nur, wenn sie erfasst oder Affiliate Help fehlt
ok(!Mini_Statistik_Heatmap::aktiv() && Mini_Statistik_Heatmap::zeigt_an(), 'ohne Affiliate Help zeigt die Statistik vorhandene Heatmap-Daten auch im Modus Aus');
$_GET['ms_heat'] = '1'; $GLOBALS['login'] = true; $GLOBALS['cap'] = true;
ob_start(); Mini_Statistik_Heatmap::overlay(); $ov = ob_get_clean();
ok(strpos($ov, 'mini-statistik\/v1\/heat-daten') !== false && strpos($ov, 'Einzelheiten im Backend') !== false, 'Seitenansicht der Heatmap für die Redaktion');
unset($_GET['ms_heat']); $_GET['sab_heat'] = '1';
ob_start(); Mini_Statistik_Heatmap::overlay(); ok(ob_get_clean() !== '', 'alter Schalter ?sab_heat=1 funktioniert weiter'); unset($_GET['sab_heat']);
$GLOBALS['login'] = false; $GLOBALS['cap'] = false;
ok(isset($GLOBALS['routes']['mini-statistik/v1/heat']) || in_array(['Mini_Statistik_Heatmap', 'routes'], $GLOBALS['hooks']['rest_api_init'] ?? [], true), 'REST-Adressen werden angemeldet');
Mini_Statistik_Heatmap::routes();
ok(($GLOBALS['routes']['mini-statistik/v1/heat']['methods'] ?? '') === 'POST' && ($GLOBALS['routes']['mini-statistik/v1/heat-daten']['methods'] ?? '') === 'GET', 'Erfassen (POST, offen) und Lesen (GET, nur Redaktion)');
$GLOBALS['cap'] = false;
ok(call_user_func($GLOBALS['routes']['mini-statistik/v1/heat-daten']['permission_callback']) === false, 'Heatmap-Daten nur für angemeldete Redaktion');

// Backend-Liste
$wpdb->regeln = ["/SHOW TABLES/" => ['wp_sab_heat'], "/GROUP BY pfad ORDER BY v DESC/" => [['pfad' => '/igel/', 'v' => 40, 'r' => 400, 's' => 1200, 'k' => 9, 'm' => 30]]];
$l = Mini_Statistik_Heatmap::liste(function ($p) { return 'https://x.test/wp-admin/admin.php?page=mini-statistik-heatmap&ms_v=' . rawurlencode($p); });
ok(strpos($l, '50 %') !== false && strpos($l, '30 s') !== false && strpos($l, '75 %') !== false && strpos($l, 'ms_v=%2Figel%2F') !== false, 'Heatmap-Liste: Lesetiefe 50 %, Lesezeit, Handy-Anteil, Link zur Einzelansicht');

// ---------- Drill-down ----------
$P = ['Mini_Statistik_Drilldown', 'pruefen'];
ok($P('seite', 'x.test/garten/igel/') === ['typ' => 'seite', 'wert' => 'x.test/garten/igel/'] && $P('seite', '/a/') === ['typ' => 'seite', 'wert' => '/a/'], 'Seite: mit und ohne Website');
ok($P('seite', 'javascript:alert(1)') === null && $P('seite', '/a"><script>') === null, 'Seite: gefährliche Werte abgelehnt');
ok($P('produkt', 'B0ABCDEFGH')['wert'] === 'B0ABCDEFGH' && $P('produkt', "B0'; DROP") === null, 'Produkt: nur Buchstaben/Ziffern');
ok($P('quelle', 'direkt / unbekannt')['wert'] === '' && $P('quelle', 'Google.com')['wert'] === 'google.com', 'Quelle: Direkt und Hostname');
ok($P('land', 'de')['wert'] === 'DE' && $P('land', 'DEU') === null, 'Land: zweistelliges Kürzel');
ok($P('geraet', 'mobil') !== null && $P('geraet', 'toaster') === null && $P('art', 'Suchmaschinen') !== null && $P('art', 'x') === null, 'Gerät und Herkunftsart nur aus fester Liste');
ok($P('unsinn', 'x') === null && $P('seite', ['a']) === null, 'unbekannte Art abgelehnt');
ok(Mini_Statistik_Drilldown::seite_teile('x.test/a/b') === ['x.test', '/a/b'] && Mini_Statistik_Drilldown::seite_teile('/a') === ['', '/a'], 'Seite in Website und Pfad zerlegen');

Mini_Statistik_Drilldown::$base = null;
ok(Mini_Statistik_Drilldown::link('seite', '/a', '7') === '7' && Mini_Statistik_Drilldown::url('seite', '/a') === '', 'ohne Grundadresse keine Links (z. B. Live-Ansicht)');
Mini_Statistik_Drilldown::$base = 'https://x.test/wp-admin/admin.php?page=mini-statistik';
$_GET = ['tage' => '7', 'f_dev' => 'mobil', 'ms_pane' => 'k', 'boese' => '1'];
$u = Mini_Statistik_Drilldown::url('seite', 'x.test/a b/');
ok(strpos($u, 'tage=7') !== false && strpos($u, 'f_dev=mobil') !== false && strpos($u, 'ms_d=seite') !== false && strpos($u, 'ms_v=x.test%2Fa%20b%2F') !== false && strpos($u, 'boese') === false && strpos($u, 'ms_pane') === false, 'Link behält Zeitraum und Filter, sonst nichts');
$z = Mini_Statistik_Drilldown::zurueck_url();
ok(strpos($z, 'tage=7') !== false && strpos($z, 'ms_d') === false, 'Zurück: gleiche Einstellungen ohne Einzelansicht');
$_GET['ms_d'] = 'land'; $_GET['ms_v'] = 'es';
ok(Mini_Statistik_Drilldown::anfrage() === ['typ' => 'land', 'wert' => 'ES'], 'Anfrage aus der Adresse gelesen');

// Links in den bestehenden Tabellen
Mini_Statistik::$pg_site = '';
$pc = Mini_Statistik::pg_cell('x.test/igel/');
ok(strpos($pc, 'ms-dd-mehr') !== false && strpos($pc, 'ms_d=seite') !== false, 'Seitenname in allen Tabellen: Einzelheiten aufklappbar');
ob_start(); Mini_Statistik::bars('Herkunft', [['google.com', 5, Mini_Statistik_Drilldown::url('quelle', 'google.com')], ['ohne', 2]]); $b = ob_get_clean();
ok(substr_count($b, 'class="ms-dd"') === 1 && strpos($b, 'ms_d=quelle') !== false, 'Balken: mit Link (Drill-down) und ohne Link (wie bisher)');

// Einzelansicht Seite mit Datenbank-Attrappe
$wpdb->regeln = [
    "/SELECT COUNT\\(\\*\\) FROM \\(SELECT DISTINCT day, visitor/" => [12],
    "/SELECT COUNT\\(\\*\\) FROM wp_mini_statistik WHERE kind='view'/" => [20],
    "/SUM\\(secs\\) s, AVG\\(scroll\\) g/" => ['s' => 600, 'g' => 55],
    "/SELECT target, via, COUNT/" => [['target' => 'amazon.de', 'via' => 'img', 'n' => 4], ['target' => 'example.org', 'via' => 'txt', 'n' => 1]],
    "/SELECT day, COUNT\\(\\*\\) n FROM wp_mini_statistik WHERE kind='view'/" => [['day' => gmdate('Y-m-d'), 'n' => 20]],
    "/SELECT day, COUNT\\(\\*\\) n FROM wp_mini_statistik WHERE kind='click'/" => [['day' => gmdate('Y-m-d'), 'n' => 5]],
    "/SELECT ref, COUNT/" => [['ref' => 'google.com', 'n' => 15], ['ref' => '', 'n' => 5]],
    "/SELECT cc, COUNT/" => [['cc' => 'DE', 'n' => 18]],
    "/COALESCE\\(NULLIF\\(device/" => [['a' => 'mobil', 'n' => 14], ['a' => 'desktop', 'n' => 6]],
    "/SELECT item, target, MAX\\(pn\\)/" => [['item' => 'B0ABCDEFGH', 'target' => 'amazon.de', 'pn' => 'Igelhaus', 'lb' => '', 'n' => 4], ['item' => '', 'target' => 'example.org', 'pn' => '', 'lb' => 'Mehr', 'n' => 1]],
];
$_GET = ['tage' => '30'];
$h = Mini_Statistik_Drilldown::zeigen(['typ' => 'seite', 'wert' => 'x.test/igel/'], ['w_all' => "day >= '2026-11-01'", 'hw' => '', 'from' => gmdate('Y-m-d', time() - 29 * 86400), 'to' => gmdate('Y-m-d'), 'pure' => false]);
ok(strpos($h, '← Übersicht') !== false && strpos($h, 'history.back()') !== false, 'Einzelansicht: zurück zur Übersicht und einen Schritt zurück');
ok(strpos($h, 'Seite / Beitrag') !== false && strpos($h, '<b>20</b><span>Seitenaufrufe') !== false && strpos($h, '<b>12</b><span>Besucher') !== false && strpos($h, '<b>30 s</b><span>Ø Zeit') !== false && strpos($h, '<b>55 %</b>') !== false && strpos($h, '<b>5</b><span>Klicks auf externe') !== false, 'Kennzahlen: Aufrufe, Besucher, Zeit, Scrolltiefe, Klicks');
ok(strpos($h, 'Zeitverlauf') !== false && strpos($h, '<svg class="ms-verlauf"') !== false, 'Zeitverlauf als eigenes SVG (keine Bibliothek)');
ok(strpos($h, 'ms_d=quelle&amp;ms_v=google.com') !== false && strpos($h, 'ms_d=land&amp;ms_v=DE') !== false && strpos($h, 'ms_d=geraet&amp;ms_v=mobil') !== false, 'Herkunft, Länder, Geräte führen eine Ebene tiefer');
ok(strpos($h, 'ms_d=produkt&amp;ms_v=B0ABCDEFGH') !== false && strpos($h, 'ms_d=ziel&amp;ms_v=amazon.de') !== false && strpos($h, 'Igelhaus') !== false, 'Klicks: Produkte und Ziele führen weiter');
ok(strpos($h, 'ms_d=heat&amp;ms_v=%2Figel%2F') !== false, 'Seite: Link zur Heatmap');
ok(strpos($h, 'cdn') === false && strpos($h, '<script src') === false && strpos($h, '<link') === false, 'kein externes JS/CSS');
$sq = implode("\n", $wpdb->q);
ok(strpos($sq, "site = 'x.test' AND path = '/igel/'") !== false, 'Abfrage auf genau diese Seite');

// Produkt in Pure: keine Herkunft (keine Besucherkennung)
$wpdb->q = [];
$hp = Mini_Statistik_Drilldown::zeigen(['typ' => 'produkt', 'wert' => 'B0ABCDEFGH'], ['w_all' => '1=1', 'hw' => '', 'from' => gmdate('Y-m-d'), 'to' => gmdate('Y-m-d'), 'pure' => true]);
ok(strpos($hp, 'Pure-Ansicht lässt sich ein Klick keinem Aufruf zuordnen') !== false && strpos(implode("\n", $wpdb->q), 'visitor') === false, 'Pure: Produkt-Einzelheiten ohne Besucherkennung');
ok(strpos($hp, 'amazon.de/dp/B0ABCDEFGH') !== false, 'Produkt: Link zum Shop');
$wpdb->q = [];
Mini_Statistik_Drilldown::zeigen(['typ' => 'land', 'wert' => 'ES'], ['w_all' => '1=1', 'hw' => '', 'from' => gmdate('Y-m-d'), 'to' => gmdate('Y-m-d'), 'pure' => false]);
ok(strpos(implode("\n", $wpdb->q), "(site, day, visitor) IN (SELECT site, day, visitor FROM wp_mini_statistik WHERE kind='view' AND 1=1 AND cc = 'ES')") !== false, 'Land: Klicks über dieselben Besucher am selben Tag');

// Oberfläche
$r = Mini_Statistik_UI::reihe(['2026-01-02' => [3, 1]], '2026-01-01', '2026-01-03');
ok($r === ['2026-01-01' => [0, 0], '2026-01-02' => [3, 1], '2026-01-03' => [0, 0]], 'Tagesreihe lückenlos');
$r = Mini_Statistik_UI::reihe(['2025-01-02' => [3, 0], '2025-01-20' => [2, 1], '2025-03-01' => [1, 0]], '2025-01-01', '2025-12-31');
ok($r === ['2025-01' => [5, 1], '2025-03' => [1, 0]], 'lange Zeiträume je Monat');
ok(strpos(Mini_Statistik_UI::css(), '@media(max-width:782px)') !== false && strpos(Mini_Statistik_UI::css(), '@import') === false, 'Handy-Ansicht, keine externen Schriften');

// Sortierung aus 0.62.1 unverändert und auch in neuen Ansichten
$sj = Mini_Statistik::sortier_js();
ok(strpos($sj, 'kb:1024,mb:1048576') !== false && strpos($sj, 'Date.UTC(') !== false && strpos($sj, 'ms:.001') !== false, 'Sortierung mit Einheiten und Datum (aus 0.62.1)');
$src = file_get_contents((new ReflectionClass('Mini_Statistik'))->getFileName());
ok(strpos($src, "'h' => 'Heatmap'") !== false && strpos($src, "'ms_d', 'ms_v'] as \$k) if (isset(\$d['q'][\$k])") !== false, 'Reiter Heatmap; Zentrale reicht Drill-down an Sende-Seiten weiter');
// Alte Kombination: Affiliate Help vor 0.94 (ohne Absprache) bleibt zuständig, sonst würde doppelt gezählt
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub', 'sites' => "x.test|geheim"]; unset($GLOBALS['opt']['sab_heat']);
ok(Mini_Statistik_Heatmap::aktiv(), 'ohne Affiliate Help: Statistik erfasst');
eval('class SAB { const VERSION = "0.93.4"; }');
ok(!Mini_Statistik_Heatmap::aktiv(), 'mit Affiliate Help 0.93 (ohne Absprache): Statistik erfasst NICHT (keine Doppelzählung)');
ob_start(); Mini_Statistik::print_script(); ok(strpos(ob_get_clean(), 'c.hm') === false, 'dann auch kein Heatmap-Teil im Zählskript');
ende();

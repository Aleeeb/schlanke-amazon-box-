<?php
// Offline-Test 1AB-Test-Statistik 0.64: Heatmap Plus, Pro-Freischaltung, Sitzungs-Wiedergabe.
// Aufruf: php tests-wl/test-pro-064.php [Pfad zu mini-statistik.php]
require __DIR__ . '/lib/wp-stubs.php';
if (!function_exists('checked')) { function checked($a, $b, $e = true) { return $a == $b ? ' checked' : ''; } }
if (!function_exists('selected')) { function selected($a, $b, $e = true) { return $a == $b ? ' selected' : ''; } }
if (!function_exists('esc_textarea')) { function esc_textarea($t) { return htmlspecialchars((string)$t); } }
if (!function_exists('sanitize_textarea_field')) { function sanitize_textarea_field($t) { return trim(strip_tags((string)$t)); } }
require $argv[1] ?? dirname(__DIR__) . '/statistik/src/mini-statistik/mini-statistik.php';
global $wpdb;

ok(version_compare(Mini_Statistik::VERSION, '0.64.0', '>=') && (int)Mini_Statistik::DB_VERSION >= 22, 'Version ab 0.64.0, Datenbank-Stand 22');
ok(class_exists('Mini_Statistik_Heatmap_Plus') && class_exists('Mini_Statistik_Pro') && class_exists('Mini_Statistik_Replay'), 'Neue Module geladen (Heatmap Plus, Pro, Sitzungen)');
Mini_Statistik_Heatmap_Plus::tabelle_anlegen(); Mini_Statistik_Replay::tabelle_anlegen();
$sql = implode("\n", $GLOBALS['dbdelta']);
ok(strpos($sql, 'CREATE TABLE wp_ms_heat_el') !== false && strpos($sql, 'CREATE TABLE wp_ms_replay') !== false && !preg_match('/\b(ip|visitor|cookie)\b/i', $sql), 'Neue Tabellen ohne IP, Kennung oder Cookie');

// ---------- Heatmap Plus ----------
$z = Mini_Statistik_Heatmap_Plus::zeilen(['f' => 1, 'h' => [[0, 'Einleitung', 12], [1, 'Kontakt: max@beispiel.de, Tel. 0170 1234567', 5], [2, '', 3], [3, 'Fazit', 9999, 1], 'x'],
    'b' => ['B0ABC12345 · Kupferband'], 'c' => ['B0ABC12345 · Kupferband'], 'e' => ['Link amazon.de · Zum Angebot'], 'r' => ['Knopf · Weiter'], 't' => ['Bild ohne Link · igel.jpg'], 'x' => ['unbekannt']]);
$arten = array_count_values(array_column($z, 0));
ok($arten == ['v' => 1, 'h' => 3, 'b' => 1, 'c' => 1, 'e' => 1, 'r' => 1, 't' => 1], 'Meldung wird zu Zählern je Art (unbekannte Arten fallen weg)');
$h = array_values(array_filter($z, function ($x) { return $x[0] === 'h'; }));
ok($h[0][1] === '00|Einleitung' && $h[0][2] === 1 && $h[0][3] === 12, 'Überschrift: Reihenfolge, Text, erreicht, Sekunden');
ok(strpos($h[1][1], '@') === false && strpos($h[1][1], '1234567') === false, 'Texte ohne Mail-Adressen und Telefonnummern (' . $h[1][1] . ')');
ok($h[2][1] === '03|Fazit' && $h[2][2] === 0 && $h[2][3] === 900, 'Folgemeldung zählt die Überschrift nicht noch einmal, Sekunden höchstens 900');
ok(Mini_Statistik_Heatmap_Plus::quelle('g') === 'g' && Mini_Statistik_Heatmap_Plus::quelle('<x>') === 'd', 'Herkunftsart nur aus fester Liste');
$wpdb->q = [];
Mini_Statistik_Heatmap_Plus::speichern(['p' => '/kupfer/?a=1', 'dev' => 'm', 'q' => 'g', 'f' => 1, 'e' => ["Link · O'Reilly"]]);
$ins = implode(' ', $wpdb->q);
ok(strpos($ins, 'INSERT INTO wp_ms_heat_el') !== false && strpos($ins, "'/kupfer/','m','g','v'") !== false && strpos($ins, "O\\'Reilly") !== false && strpos($ins, 'ON DUPLICATE KEY UPDATE n = n + VALUES(n)') !== false, 'Speichern: ein INSERT mit Zählern, Werte maskiert');
$wpdb->q = []; Mini_Statistik_Heatmap_Plus::speichern(['p' => 'javascript:x', 'f' => 1]); ok(!$wpdb->q, 'Ungültige Adresse: nichts gespeichert');

$rows = [['art' => 'v', 'el' => '', 'n' => 100, 's' => 0], ['art' => 'h', 'el' => '01|Anbringen', 'n' => 60, 's' => 1200], ['art' => 'h', 'el' => '00|Einleitung', 'n' => 95, 's' => 3000], ['art' => 'h', 'el' => '02|Fazit', 'n' => 20, 's' => 200],
    ['art' => 'b', 'el' => 'B0AAAAAAA1 · Oben', 'n' => 40, 's' => 0], ['art' => 'c', 'el' => 'B0AAAAAAA1 · Oben', 'n' => 8, 's' => 0], ['art' => 'b', 'el' => 'B0BBBBBBB1 · Unten', 'n' => 30, 's' => 0], ['art' => 'c', 'el' => 'B0BBBBBBB1 · Unten', 'n' => 1, 's' => 0],
    ['art' => 't', 'el' => 'Bild ohne Link · igel.jpg', 'n' => 7, 's' => 0], ['art' => 'r', 'el' => 'Knopf · Weiter', 'n' => 4, 's' => 0], ['art' => 'e', 'el' => 'Link amazon.de · Zum Angebot', 'n' => 9, 's' => 0]];
$d = Mini_Statistik_Heatmap_Plus::auswerten($rows);
ok($d['v'] === 100 && array_keys($d['h']) === ['00|Einleitung', '01|Anbringen', '02|Fazit'], 'Auswertung: Überschriften in Seitenreihenfolge');
$p = Mini_Statistik_Heatmap_Plus::produkte($d);
ok(abs($p['B0AAAAAAA1 · Oben']['rate'] - 0.2) < 1e-9 && abs($p['B0BBBBBBB1 · Unten']['anteil'] - 0.3) < 1e-9, 'Produktstellen: Klickrate je Sichtkontakt und Anteil der Aufrufe');
$hw = implode("\n", array_column(Mini_Statistik_Heatmap_Plus::hinweise($d), 1));
ok(strpos($hw, 'Höchstens 40 % der Aufrufe sehen') !== false, 'Hinweis: Produktstelle zu weit unten');
ok(strpos($hw, '„B0BBBBBBB1 · Unten“ wird oft gesehen') !== false, 'Hinweis: Stelle wird gesehen, aber selten geklickt');
ok(strpos($hw, 'Vor „Fazit“ steigen viele aus') !== false && strpos($hw, 'Vor „Anbringen“ steigen viele aus') !== false, 'Hinweis: Ausstieg zwischen zwei Überschriften');
ok(strpos($hw, '7 tote Klicks auf „Bild ohne Link · igel.jpg“') !== false && strpos($hw, '4 Frust-Klicks') !== false, 'Hinweis: tote Klicks und Frust-Klicks');
$d2 = $d; $d2['b'] = ['B0AAAAAAA1 · Oben' => 90]; $d2['c'] = [];
ok(strpos(implode(' ', array_column(Mini_Statistik_Heatmap_Plus::hinweise($d, $d2), 1)), 'Handy und Computer unterscheiden sich') !== false, 'Hinweis: großer Unterschied zwischen Handy und Computer');
ok(Mini_Statistik_Heatmap_Plus::hinweise(['v' => 5] + $d)[0][0] === 'info', 'Wenige Aufrufe: nur der Hinweis, dass noch Daten fehlen');
$wpdb->regeln = ['/FROM wp_ms_heat_el/' => $rows];
$html = Mini_Statistik_Heatmap_Plus::detail('/kupfer/', function ($q) { return 'https://x.test/wp-admin/admin.php?page=mini-statistik-heatmap&' . http_build_query($q); }, ['hq' => 'g', 'hvgl' => 'geraet']);
ok(strpos($html, 'Wie weit wird gelesen?') !== false && strpos($html, 'Produktstellen: gesehen und geklickt') !== false && strpos($html, 'Frust-Klicks') !== false && strpos($html, 'Tote Klicks') !== false && strpos($html, 'Hinweise') !== false, 'Einzelansicht: alle Abschnitte da');
ok(strpos($html, 'ms-chip ms-on">Suchmaschinen') !== false && strpos($html, 'ms-chip ms-on">Handy ↔ Computer') !== false && strpos($html, '<th class="num">Computer</th>') !== false, 'Filter Herkunft und Vergleich Handy/Computer');
ok(strpos(implode(' ', $wpdb->q), "q = 'g'") !== false && strpos(implode(' ', $wpdb->q), "dev = 'm'") !== false, 'Filter wirken in der Abfrage');
$js = Mini_Statistik_Heatmap_Plus::skript();
ok(strpos($js, '.value') === false || strpos($js, 'b.value') !== false, 'Plus-Skript liest keine Eingabefelder aus (nur Knopftext)');
ok(!preg_match('/cookie|localStorage|sessionStorage|keydown|keypress|input\(/i', $js), 'Plus-Skript: kein Cookie, kein Speicher im Browser, keine Tastatur');

// ---------- Pro-Freischaltung ----------
$kp = sodium_crypto_sign_keypair(); $pub = base64_encode(sodium_crypto_sign_publickey($kp)); $sk = sodium_crypto_sign_secretkey($kp);
$b = function ($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); };
$code = function ($d) use ($b, $sk) { $r = json_encode($d); return '1AB-PRO-' . $b($r) . '.' . $b(sodium_crypto_sign_detached($r, $sk)); };
ok(Mini_Statistik_Pro::pruefen($code(['d' => '*', 'e' => '', 'n' => 'Alexander']), 'irgendwas.de', null, $pub)['ok'], 'Code für alle Websites gilt überall');
ok(Mini_Statistik_Pro::pruefen($code(['d' => 'beispiel.de', 'e' => '']), 'www.beispiel.de', null, $pub)['ok'] && Mini_Statistik_Pro::pruefen($code(['d' => 'beispiel.de', 'e' => '']), 'shop.beispiel.de', null, $pub)['ok'], 'Code für eine Domain gilt auch mit www und Unterdomain');
$r = Mini_Statistik_Pro::pruefen($code(['d' => 'beispiel.de', 'e' => '']), 'andere.de', null, $pub); ok(!$r['ok'] && strpos($r['grund'], 'beispiel.de') !== false, 'Andere Domain: abgelehnt mit Grund');
ok(!Mini_Statistik_Pro::pruefen($code(['d' => '*', 'e' => '2026-01-01']), 'x.de', '2026-11-30', $pub)['ok'] && Mini_Statistik_Pro::pruefen($code(['d' => '*', 'e' => '2026-12-31']), 'x.de', '2026-11-30', $pub)['ok'], 'Ablaufdatum wird beachtet');
$c = $code(['d' => 'beispiel.de', 'e' => '']); [$teil, $sig] = explode('.', substr($c, 8));
$falsch = '1AB-PRO-' . $b(json_encode(['d' => '*', 'e' => ''])) . '.' . $sig;
ok(!Mini_Statistik_Pro::pruefen($falsch, 'x.de', null, $pub)['ok'], 'Veränderter Code (Domain auf * gesetzt) wird abgelehnt');
ok(!Mini_Statistik_Pro::pruefen($c, 'beispiel.de', null, base64_encode(str_repeat('a', 32)))['ok'], 'Code mit fremdem Schlüssel wird abgelehnt');
ok(!Mini_Statistik_Pro::pruefen('quatsch', 'x.de')['ok'] && !Mini_Statistik_Pro::pruefen('', 'x.de')['ok'], 'Unsinn und leer: nicht aktiv');
ok(strlen((string)base64_decode(Mini_Statistik_Pro::PUB, true)) === 32, 'Öffentlicher Schlüssel im Plugin eingetragen');
ok(!Mini_Statistik_Pro::an(), 'Ohne Code ist Pro aus');
$quelle = file_get_contents(dirname(__DIR__) . '/statistik/src/mini-statistik/module/pro.php') . file_get_contents(dirname(__DIR__) . '/tools/pro-code.php');
ok(!preg_match('#wp_remote_|curl_|file_get_contents\(\s*[\'"]https?://#', file_get_contents(dirname(__DIR__) . '/statistik/src/mini-statistik/module/pro.php')), 'Prüfung ohne Verbindung nach außen');
ok(!preg_match('/[A-Za-z0-9+\/]{86}==/', $quelle), 'Kein geheimer Schlüssel im Repo');
// Werkzeug erzeugt gültige Codes
$tmp = tempnam(sys_get_temp_dir(), 'k'); file_put_contents($tmp, base64_encode($sk));
$aus = trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/tools/pro-code.php') . ' ' . escapeshellarg($tmp) . ' kunde.de 2099-01-01 ' . escapeshellarg('Kunde GmbH')));
unlink($tmp);
$r = Mini_Statistik_Pro::pruefen($aus, 'kunde.de', null, $pub);
ok($r['ok'] && $r['daten']['n'] === 'Kunde GmbH' && strpos($r['grund'], '2099-01-01') !== false, 'tools/pro-code.php erzeugt einen gültigen Code');
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub']; $kt = Mini_Statistik_Pro::karte();
ok(strpos($kt, 'nicht aktiv') !== false && strpos($kt, 'Sitzungs-Wiedergabe') !== false && strpos($kt, 'nur mit Pro') !== false && strpos($kt, ' disabled') !== false, 'Einstellungen: Karte Pro, Wiedergabe ohne Code gesperrt');

// ---------- Sitzungs-Wiedergabe ----------
ok(Mini_Statistik_Replay::payload() === null, 'Ohne Pro: keine Aufzeichnung');
$GLOBALS['filter']['ms_pro_an'] = true; $GLOBALS['opt']['ms_replay'] = ['an' => 1, 'anteil' => 25, 'ausschluss' => "/konto/\n/kasse/", 'max_tag' => 2];
$_SERVER['REQUEST_URI'] = '/kupfer/?x=1'; $pl = Mini_Statistik_Replay::payload();
ok($pl && $pl['a'] === 25 && $pl['c'] === 0 && strpos($pl['u'], 'mini-statistik/v1/replay') !== false, 'Mit Pro und eingeschaltet: Anteil 25 %');
$_SERVER['REQUEST_URI'] = '/kasse/schritt-2/'; ok(Mini_Statistik_Replay::payload() === null, 'Ausgeschlossene Seiten werden nie aufgezeichnet');
$GLOBALS['opt']['ms_replay']['einwilligung'] = 1; $_SERVER['REQUEST_URI'] = '/kupfer/'; ok(Mini_Statistik_Replay::payload()['c'] === 1, 'Einstellung „nur nach Einwilligung“ wird ans Skript gegeben');
$e = Mini_Statistik_Replay::ereignisse([[0, 'g', 390, 800, 5000, 0], [5, 'm', 10, 20], [9, 'k', 1, 2], [12, 'c', 30, 40, 'Link: Mail an max@beispiel.de'], [13, 'r', 30, 40, '<b>x</b>'], [20, 's', 999999], [30, 'f', 'INPUT', 'geheimes Passwort'], [99999, 'h', 1], 'x']);
$typen = array_column($e['ev'], 1);
ok($typen === ['g', 'm', 'c', 'r', 's', 'f', 'h'] && $e['klicks'] === 1 && $e['frust'] === 1, 'Ereignisse: nur bekannte Arten, Klicks und Frust gezählt');
ok($e['ev'][2][4] === 'Link: Mail an …' && $e['ev'][3][4] === 'x' && $e['ev'][4][2] === 200000 && $e['ev'][5] === [30, 'f', 'INPUT'] && $e['ev'][6][0] === 36000, 'Ereignisse: Text gesäubert, Werte begrenzt, von Eingabefeldern nur „aktiv“, nie der Inhalt');
$wpdb->q = []; $GLOBALS['tr'] = [];
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
$req = new class { public $b; function get_body() { return $this->b; } };
$req->b = json_encode(['rid' => 'abcdef0123456789', 'seq' => 0, 'p' => '/kupfer/', 'dev' => 'm', 'q' => 's', 'w' => 390, 'h' => 800, 'ev' => [[0, 'g', 390, 800, 5000, 0], [4, 'c', 1, 2, 'Link: A']]]);
Mini_Statistik_Replay::rest_speichern($req);
$q = implode(' ', $wpdb->q);
ok(strpos($q, 'INSERT INTO wp_ms_replay') !== false && strpos($q, "'abcdef0123456789'") !== false && strpos($q, 'CONCAT(ev') !== false && strpos($q, "'/kupfer/','m','s',390,800") !== false, 'Aufzeichnung gespeichert, Folgeteile werden angehängt');
ok(strpos($q, '127.0.0.1') === false && strpos($q, 'Mozilla') === false, 'Keine IP, kein Browser-Kennzeichen gespeichert');
$wpdb->q = []; $req->b = json_encode(['rid' => 'nicht-hex!', 'p' => '/a/', 'ev' => [[0, 'm', 1, 1]]]); Mini_Statistik_Replay::rest_speichern($req); ok(!$wpdb->q, 'Ungültige Nummer: nichts gespeichert');
$_SERVER['HTTP_USER_AGENT'] = 'Googlebot'; $req->b = json_encode(['rid' => 'abcdef0123456780', 'seq' => 0, 'p' => '/a/', 'ev' => [[0, 'm', 1, 1]]]); Mini_Statistik_Replay::rest_speichern($req); ok(!$wpdb->q, 'Roboter werden nicht aufgezeichnet');
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
foreach (['abcdef0123456781', 'abcdef0123456782'] as $rid) { $req->b = json_encode(['rid' => $rid, 'seq' => 0, 'p' => '/a/', 'ev' => [[0, 'm', 1, 1]]]); Mini_Statistik_Replay::rest_speichern($req); }
ok(count($wpdb->q) === 1, 'Obergrenze je Tag (hier 2) wird eingehalten');
$wpdb->q = []; $req->b = json_encode(['rid' => 'abcdef0123456783', 'seq' => 0, 'p' => '/konto/', 'ev' => [[0, 'm', 1, 1]]]); $GLOBALS['tr'] = []; Mini_Statistik_Replay::rest_speichern($req); ok(!$wpdb->q, 'Ausgeschlossene Seite: auch serverseitig nichts gespeichert');
$GLOBALS['filter']['ms_pro_an'] = false; $GLOBALS['tr'] = []; $req->b = json_encode(['rid' => 'abcdef0123456784', 'seq' => 0, 'p' => '/a/', 'ev' => [[0, 'm', 1, 1]]]); Mini_Statistik_Replay::rest_speichern($req); ok(!$wpdb->q, 'Pro abgelaufen: nichts mehr gespeichert');
$GLOBALS['filter']['ms_pro_an'] = true;
$rs = Mini_Statistik_Replay::skript();
$rs0 = str_replace('localStorage.getItem("ms_rp_off")', '', $rs); // erlaubt: nur den Widerspruch LESEN (0.64.3), nie etwas speichern
ok(!preg_match('/keydown|keyup|keypress|\.value|cookie|localStorage|sessionStorage|innerHTML|outerHTML/i', $rs0) && strpos($rs, 'ms_rp_off') !== false, 'Aufnahme: keine Tastatur, keine Eingaben, kein Seiteninhalt, nichts im Browser gespeichert (nur der Widerspruch wird gelesen)');
ok(strpos($rs, 'msReplayOk') !== false && strpos($rs, 'Math.random()*100>=R.a') !== false, 'Aufnahme: Einwilligung und Anteil werden beachtet');
// Zählskript: Teile nur, wenn eingeschaltet
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub', 'site_key' => 'k']; $GLOBALS['opt']['ms_replay']['einwilligung'] = 0;
ob_start(); Mini_Statistik::print_script(); $ps = ob_get_clean();
ok(strpos($ps, 'if(c.rp)') !== false && strpos($ps, '"rp":{') !== false && strpos($ps, 'if(c.hp)') !== false, 'Zählskript enthält Heatmap Plus und (bei Pro) die Aufnahme');
$GLOBALS['opt']['ms_replay']['an'] = 0; ob_start(); Mini_Statistik::print_script(); $ps2 = ob_get_clean();
ok(strpos($ps2, 'if(c.rp)') === false && strpos($ps2, '"rp"') === false, 'Wiedergabe aus: kein Aufnahme-Skript');
// Abspieler: Texte aus der Aufnahme können kein HTML einschleusen
$GLOBALS['cap'] = true;
$wpdb->regeln = ['/FROM wp_ms_replay WHERE rid/' => ['rid' => 'abcdef0123456789', 't0' => '2026-11-30 10:00:00', 'pfad' => '/kupfer/', 'dev' => 'm', 'q' => 'g', 'w' => 390, 'h' => 800, 'dauer' => 42, 'klicks' => 1, 'frust' => 0, 'ev' => '[0,"g",390,800,5000,0],[4,"c",1,2,"</script><img src=x onerror=alert(1)>"]']];
$ap = Mini_Statistik_Replay::abspieler('abcdef0123456789');
ok(strpos($ap, '</script><img') === false && strpos($ap, '</script>') !== false && strpos($ap, 'sandbox="allow-same-origin"') !== false, 'Abspieler: Daten sicher eingebettet, Seite im Rahmen ohne Skripte');
ok(strpos($ap, 'li.textContent=') !== false && strpos($ap, 'innerHTML') === false, 'Abspieler: Texte nur als Text, nie als HTML');
$wpdb->regeln = ['/FROM wp_ms_replay WHERE 1=1/' => [['rid' => 'abcdef0123456789', 't0' => '2026-11-30 10:00:00', 'pfad' => '/kupfer/', 'dev' => 'm', 'q' => 'g', 'w' => 390, 'h' => 800, 'dauer' => 42, 'klicks' => 3, 'frust' => 2]]];
$li = Mini_Statistik_Replay::liste();
ok(strpos($li, 'rid=abcdef0123456789') !== false && strpos($li, '#b32d2e">2</b>') !== false && strpos($li, 'nur mit Frust-Klicks') !== false, 'Liste: Aufzeichnungen mit Frust-Klicks hervorgehoben, Filter');
$GLOBALS['opt']['ms_replay']['an'] = 1;
ok(strpos(Mini_Statistik::datenschutz_text(), 'Sitzungs-Wiedergabe') !== false && strpos(Mini_Statistik::datenschutz_text(), 'Tastatureingaben') !== false, 'Datenschutz-Textbaustein nennt die Wiedergabe, wenn sie läuft');
ende();

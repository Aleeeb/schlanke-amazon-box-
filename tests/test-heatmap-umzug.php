<?php
require_once __DIR__ . '/_klasse.php';
// Offline-Test Heatmap-Umzug (1AB Affiliate Help 0.94 + 1AB-Test-Statistik 0.63): php tests/test-heatmap-umzug.php
// Prüft mit BEIDEN echten Plugins: Genau eines erfasst die Heatmap, nie beide; ohne neue Statistik bleibt alles wie bisher.
require dirname(__DIR__) . '/tests-wl/lib/wp-stubs.php';
function get_post_field(...$a) { return ''; } function is_singular() { return false; } function get_the_ID() { return 1; }
function get_site_option($k, $d = false) { return $d; } function get_site_transient($k) { return false; } function set_site_transient(...$a) {}
function wp_remote_get(...$a) { return []; } function is_wp_error($x) { return false; }
function shortcode_atts($d, $a) { return array_merge($d, array_intersect_key((array)$a, $d)); }
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux) Firefox/130';
class Leiste { public $n = []; function add_node($a) { $this->n[$a['id']] = $a; } }

$quelle = getenv('MS_AH') ?: dirname(__DIR__) . '/1ab-affiliate-help.php';
require $quelle;
$gen = new ReflectionProperty('SAB', 'genutzt'); $gen->setAccessible(true); $gen->setValue(null, true);   // Seite mit Produkten
$mess = function () { ob_start(); SAB::messskript(); return ob_get_clean(); };
$ah_heat = function ($js) { return strpos($js, 'hm:1') !== false && strpos($js, 'function HS()') !== false; };
$leiste = function () { $b = new Leiste(); SAB::leisten_symbol($b); return $b->n; };

ok(SAB::VERSION === '0.94.0', 'Affiliate Help 0.94.0');
ok(method_exists('SAB', 'heat_bei_statistik'), 'Affiliate Help 0.94 kennt die Absprache (Statistik darf übernehmen)');
ok(strpos(file_get_contents($quelle), ' * Version: 0.94.0') !== false, 'Kopfzeile 0.94.0');

// 1) Ohne Statistik-Plugin: alles wie bisher
ok(!SAB::heat_bei_statistik(), 'ohne Statistik: Affiliate Help bleibt zuständig');
$js = $mess();
ok($ah_heat($js), 'ohne Statistik: Messskript erfasst die Heatmap wie bisher');
ok(strpos($js, 'pv:1') !== false && strpos($js, 'data-sab-asin') !== false, 'übrige Messung unverändert');
$GLOBALS['cap'] = true; $GLOBALS['login'] = true; $_GET['sab_heat'] = '1';
ob_start(); SAB::heat_overlay(); $ov = ob_get_clean();
ok(strpos($ov, 'sab\/v1\/heat') !== false, 'ohne Statistik: Heatmap-Ansicht von Affiliate Help');
ok(isset($leiste()['sab-heat']), 'ohne Statistik: Leisten-Schalter von Affiliate Help');
$GLOBALS['cap'] = false; $GLOBALS['login'] = false; unset($_GET['sab_heat']);

// 2) Neue Statistik geladen (Ladereihenfolge: Affiliate Help zuerst, wie alphabetisch in WordPress)
require getenv('MS_ST') ?: dirname(__DIR__) . '/statistik/src/mini-statistik/mini-statistik.php';
$st = function () { ob_start(); Mini_Statistik::print_script(); $j = ob_get_clean(); return strpos($j, 'if(c.hm)(function(){') !== false; };

foreach ([
    'Modus Aus' => [['mode' => 'off'], '1', 'ah'],
    'Sender ohne Zentrale' => [['mode' => 'client', 'hub_url' => ''], '1', 'ah'],
    'Sender mit Zentrale' => [['mode' => 'client', 'hub_url' => 'https://hub.test', 'site_key' => 'k'], '1', 'st'],
    'Zentrale' => [['mode' => 'hub', 'sites' => "x.test|k"], '1', 'st'],
    'Zentrale, Heatmap aus' => [['mode' => 'hub', 'sites' => "x.test|k"], '0', 'keins'],
] as $fall => [$o, $schalter, $wer]) {
    $GLOBALS['opt']['mini_statistik'] = $o; $GLOBALS['opt']['sab_heat'] = $schalter;
    if ($wer === 'keins') { $GLOBALS['wpdb']->q = []; SAB::heat_speichern(['pfad' => '/x/', 'f' => 1]); $a = !$st() && !$GLOBALS['wpdb']->q; }   // wie in 0.93: Affiliate Help speichert bei sab_heat = 0 nichts
    else $a = $wer === 'ah' ? $ah_heat($mess()) && !$st() : !$ah_heat($mess()) && $st();
    ok($a, "$fall: " . ['ah' => 'nur Affiliate Help erfasst', 'st' => 'nur die Statistik erfasst', 'keins' => 'niemand erfasst (Schalter aus)'][$wer] . ' – nie doppelt');
}

// Statistik aktiv: Affiliate Help blendet Anzeige und Schalter aus, Statistik zeigt sie (auch mit dem alten ?sab_heat=1)
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub', 'sites' => "x.test|k"]; $GLOBALS['opt']['sab_heat'] = '1';
$GLOBALS['cap'] = true; $GLOBALS['login'] = true; $_GET['sab_heat'] = '1';
ob_start(); SAB::heat_overlay(); $ov_ah = ob_get_clean();
ob_start(); Mini_Statistik_Heatmap::overlay(); $ov_st = ob_get_clean();
ok($ov_ah === '' && strpos($ov_st, 'mini-statistik\/v1\/heat-daten') !== false, 'Statistik aktiv: nur EINE Heatmap-Ansicht (die der Statistik)');
$n = $leiste(); $b = new Leiste(); Mini_Statistik_Heatmap::leiste($b);
ok(!isset($n['sab-heat']) && isset($b->n['ms-heat']), 'Statistik aktiv: Leisten-Schalter nur von der Statistik');
// Statistik nicht aktiv, Affiliate Help da: Statistik zeigt nichts doppelt
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'off'];
ob_start(); SAB::heat_overlay(); $ov_ah = ob_get_clean();
ob_start(); Mini_Statistik_Heatmap::overlay(); $ov_st = ob_get_clean();
ok($ov_ah !== '' && $ov_st === '', 'Statistik aus: nur die Ansicht von Affiliate Help');
$b = new Leiste(); Mini_Statistik_Heatmap::leiste($b);
ok(isset($leiste()['sab-heat']) && !isset($b->n['ms-heat']), 'Statistik aus: nur der Schalter von Affiliate Help');
$GLOBALS['cap'] = false; $GLOBALS['login'] = false; unset($_GET['sab_heat']);

// Dieselben Daten: gleiche Tabelle, Affiliate Help nimmt alte Meldungen (Seiten aus dem Cache) weiter an
$tab = new ReflectionMethod(sab_kl('heattabelle'), 'heattabelle'); $tab->setAccessible(true);
ok($tab->invoke(null) === Mini_Statistik_Heatmap::tabelle(), 'beide Plugins: dieselbe Tabelle ' . Mini_Statistik_Heatmap::tabelle());
$GLOBALS['opt']['mini_statistik'] = ['mode' => 'hub', 'sites' => "x.test|k"];
$GLOBALS['wpdb']->q = [];
SAB::heat_speichern(['pfad' => '/igel/', 'f' => 1, 'z' => ['0' => 2]]);
ok(strpos(implode("\n", $GLOBALS['wpdb']->q), 'INSERT INTO wp_sab_heat') !== false, 'Meldung aus einer zwischengespeicherten alten Seite geht nicht verloren');
// Gleiche Zeilen aus beiden Plugins
$ah = []; $GLOBALS['wpdb']->q = [];
$d = ['f' => 1, 'r' => 2, 'z' => ['1' => 7], 'k' => [[2, 3]]];
SAB::heat_speichern($d + ['pfad' => '/a/', 'dev' => 'm']); $q1 = preg_replace('/\s+/', ' ', end($GLOBALS['wpdb']->q));
$GLOBALS['wpdb']->q = []; $GLOBALS['tr']['sab_heat_auf'] = 1;
Mini_Statistik_Heatmap::speichern($d + ['p' => '/a/', 'dev' => 'm']); $q2 = preg_replace('/\s+/', ' ', $GLOBALS['wpdb']->q[0]);
ok($q1 === $q2, 'Statistik schreibt exakt dieselben Zählerzeilen wie Affiliate Help');
ende();

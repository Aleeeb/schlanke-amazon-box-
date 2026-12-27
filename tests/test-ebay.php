<?php
// Offline-Test der eBay-Anbindung: php tests/test-ebay.php
define('ABSPATH', '/x/'); const DAY_IN_SECONDS = 86400;
$GLOBALS['opt'] = ['sab_ebay_client_id' => 'AppId', 'sab_ebay_client_secret' => 'Cert', 'sab_ebay_ids' => "5338684933\n", 'sab_ebay_markt' => 'EBAY_DE']; $GLOBALS['tr'] = []; $GLOBALS['calls'] = []; $GLOBALS['edit'] = false;
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; } function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['tr'][$k] ?? false; } function set_transient($k, $v, $t) { $GLOBALS['tr'][$k] = $v; } function delete_transient($k) { unset($GLOBALS['tr'][$k]); }
function sanitize_key($k) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) $k)); }
function shortcode_atts($d, $a) { return array_merge($d, array_intersect_key((array) $a, $d)); }
function esc_url($u) { return htmlspecialchars($u); } function esc_html($t) { return htmlspecialchars($t); } function esc_attr($t) { return htmlspecialchars($t); }
function wp_strip_all_tags($t) { return strip_tags($t); } function current_user_can($c) { return $GLOBALS['edit']; } function is_wp_error($x) { return false; }
function wp_remote_retrieve_body($r) { return $r['body']; } function wp_remote_retrieve_response_code($r) { return $r['code']; }
function wp_remote_post($u, $a) { $GLOBALS['calls'][] = 'POST ' . $u; return $GLOBALS['tok'] ?? ['code' => 200, 'body' => json_encode(['access_token' => 'T1', 'expires_in' => 7200])]; }
function wp_remote_get($u, $a) {
    $GLOBALS['calls'][] = 'GET ' . $u; if (($a['headers']['Authorization'] ?? '') !== 'Bearer T1') { return ['code' => 401, 'body' => '{}']; }
    if (strpos($u, '/item_summary/search') !== false) { return ['code' => 200, 'body' => json_encode(['itemSummaries' => $GLOBALS['sum']])]; }
    if (strpos($u, '/item/v1%7C111') !== false) { return ['code' => 200, 'body' => json_encode(['itemId' => 'v1|111|0', 'title' => 'Neuer Titel', 'image' => ['imageUrl' => 'https://i.ebayimg.com/images/g/AAA/s-l225.jpg'], 'itemWebUrl' => 'https://www.ebay.de/itm/Neuer-Titel/111111111111?hash=x'])]; }
    return ['code' => 404, 'body' => '{}'];
}
require dirname(__DIR__) . '/ebay/ebay.php';
$fail = 0; function ok($c, $m) { global $fail; echo ($c ? 'OK   ' : 'FEHL ') . $m . "\n"; if (!$c) { $fail++; } }
$vor = fn($m) => gmdate('Y-m-d\TH:i:s.000\Z', time() - (int) ($m * 30.4 * 86400));
$GLOBALS['sum'] = [
    ['itemId' => 'v1|111|0', 'title' => 'Alt und gut', 'image' => ['imageUrl' => 'https://i.ebayimg.com/images/g/AAA/s-l225.jpg'], 'itemWebUrl' => 'https://www.ebay.de/itm/Alt-und-gut/111111111111?x=1', 'itemCreationDate' => $vor(14), 'condition' => 'Neu', 'seller' => ['feedbackPercentage' => '99.6', 'feedbackScore' => 4200]],
    ['itemId' => 'v1|222|0', 'title' => 'Frisch', 'image' => ['imageUrl' => 'https://i.ebayimg.com/images/g/BBB/s-l225.jpg'], 'itemWebUrl' => 'https://www.ebay.de/itm/222222222222', 'itemCreationDate' => $vor(0.2), 'condition' => 'Neu', 'seller' => ['feedbackPercentage' => '100', 'feedbackScore' => 12]],
    ['itemId' => 'v1|333|0', 'title' => 'Ohne Bild', 'itemWebUrl' => 'https://www.ebay.de/itm/333333333333', 'itemCreationDate' => $vor(20), 'seller' => ['feedbackPercentage' => '99', 'feedbackScore' => 900]],
];
$r = SAB_Ebay::suche('schornstein abdeckung');
ok(is_array($r) && count($r) === 2, 'Treffer ohne Bild fliegen raus');
ok($r[0]['id'] === 'v1|111|0' && $r[0]['passt'] && !$r[1]['passt'], 'alt und gut zuerst, frisch passt nicht');
ok(strpos($r[0]['bild'], 's-l500') !== false, 'Bild auf 500 px');
ok(count(array_filter($GLOBALS['calls'], fn($c) => strpos($c, 'POST') === 0)) === 1, 'Token einmal geholt');
SAB_Ebay::suche('x'); ok(count(array_filter($GLOBALS['calls'], fn($c) => strpos($c, 'POST') === 0)) === 1, 'Token aus Zwischenspeicher');
ok(strpos(SAB_Ebay::partnerlink('https://www.ebay.de/itm/Alt-und-gut/111111111111?x=1', 'karte-a'), 'https://www.ebay.de/itm/111111111111?mkcid=1&mkrid=707-53477-19255-0&siteid=77&campid=5338684933&customid=karte-a&toolid=10001&mkevt=1') === 0, 'Partnerlink mit Kampagne');
SAB_Ebay::uebernehmen('Abdeckung 1', $r[0], 'schornstein abdeckung'); ok(isset(SAB_Ebay::karten()['abdeckung1']), 'Karte gespeichert');
$h = SAB_Ebay::karte(['id' => 'abdeckung1']); ok(strpos($h, '<img') !== false && strpos($h, 'sponsored') !== false && strpos($h, 'campid=5338684933') !== false && strpos($h, 'Angebot bei eBay ansehen') !== false, 'frische Karte mit Bild und sponsored');
$n = count($GLOBALS['calls']); SAB_Ebay::karte(['id' => 'abdeckung1']); ok(count($GLOBALS['calls']) === $n, 'Karte ruft eBay beim Anzeigen nie ab');
$GLOBALS['opt']['sab_ebay_karten']['abdeckung1']['ts'] = time() - 90000; $h = SAB_Ebay::karte(['id' => 'abdeckung1']);
ok(strpos($h, '<img') === false && strpos($h, '_nkw=schornstein+abdeckung') !== false, 'älter als 24 Std.: kein Bild, Suchlink');
ok(SAB_Ebay::auffrischen() === 1 && SAB_Ebay::karten()['abdeckung1']['titel'] === 'Neuer Titel', 'Cron erneuert alten Eintrag');
$GLOBALS['opt']['sab_ebay_karten']['abdeckung1']['id'] = 'v1|999|0'; $GLOBALS['opt']['sab_ebay_karten']['abdeckung1']['ts'] = 0; SAB_Ebay::auffrischen();
$e = SAB_Ebay::karten()['abdeckung1']; ok($e['weg'] && $e['bild'] === '' && $e['url'] === '', 'beendetes Angebot verliert Bild und Adresse');
ok(strpos(SAB_Ebay::karte(['id' => 'abdeckung1']), 'Bei eBay vergleichen') !== false, 'beendet: Suchlink');
ok(SAB_Ebay::karte(['id' => 'gibtsnicht']) === '', 'unbekannte Karte: Besucher sehen nichts');
$GLOBALS['edit'] = true; ok(strpos(SAB_Ebay::karte(['id' => 'gibtsnicht']), 'noch nicht angelegt') !== false, 'Redakteur sieht Hinweis'); $GLOBALS['edit'] = false;
$GLOBALS['tr'] = []; $GLOBALS['tok'] = ['code' => 401, 'body' => json_encode(['error_description' => 'invalid_client'])]; ok(SAB_Ebay::token() === '' && strpos(SAB_Ebay::$fehler, 'invalid_client') !== false, 'falsche Schlüssel: klare Meldung');
echo $fail ? "$fail FEHLER\n" : "alles gut\n"; exit($fail ? 1 : 0);

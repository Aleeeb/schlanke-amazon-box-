<?php
// eBay-Karte: Abruf, Zwischenspeicher, Ersatz bei Amazon-Ausfall, REST. php tests/test-ebay-karte.php
define('ABSPATH', dirname(__DIR__) . '/'); const MB_IN_BYTES = 1048576; const HOUR_IN_SECONDS = 3600; const MINUTE_IN_SECONDS = 60; const DAY_IN_SECONDS = 86400;
$GLOBALS['opt'] = ['sab_ebay_ids' => '5338246548', 'sab_ebay_karte' => '1', 'sab_ebay_app_id' => 'app', 'sab_ebay_cert_id' => 'geheim']; $GLOBALS['tr'] = []; $GLOBALS['abrufe'] = [];
function shortcode_atts($d, $a) { return array_merge($d, array_intersect_key((array) $a, $d)); } function plugin_basename($f) { return 'x.php'; } function wp_next_scheduled($x) { return true; } function add_shortcode(...$a) {} function add_action(...$a) {} function add_filter(...$a) {}
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opt'][$k] = $v; return true; }
function get_transient($k) { return $GLOBALS['tr'][$k] ?? false; } function set_transient($k, $v, $t) { $GLOBALS['tr'][$k] = $v; } function delete_transient($k) { unset($GLOBALS['tr'][$k]); }
function esc_url($u) { return htmlspecialchars($u); } function esc_html($t) { return htmlspecialchars($t); } function esc_attr($t) { return htmlspecialchars($t); }
function wp_json_encode($d) { return json_encode($d); } function wp_date($f, $t) { return date($f, $t); } function get_locale() { return 'de_DE'; }
function nocache_headers() {} function rest_url($p) { return 'https://x.test/wp-json/' . $p; } function is_wp_error($x) { return false; }
function wp_remote_retrieve_response_code($r) { return $r['code']; } function wp_remote_retrieve_body($r) { return $r['body']; }
function wp_remote_post($u, $a) { $GLOBALS['abrufe'][] = [$u, $a]; return ['code' => 200, 'body' => json_encode(['access_token' => 't', 'expires_in' => 7200])]; }
function wp_remote_get($u, $a) { $GLOBALS['abrufe'][] = [$u, $a]; return ['code' => $GLOBALS['code'] ?? 200, 'body' => json_encode(['itemSummaries' => [['title' => 'Schneckenzaun <b>Metall</b>', 'image' => ['imageUrl' => 'https://i.ebayimg.com/x.jpg'], 'itemAffiliateWebUrl' => 'https://www.ebay.de/itm/1?campid=5338246548&mkevt=1', 'price' => ['value' => '24.90', 'currency' => 'EUR'], 'shippingOptions' => [['shippingCost' => ['value' => '0.00', 'currency' => 'EUR']]], 'seller' => ['username' => 'jemand']]]])]; }
function wp_upload_dir() { $d = sys_get_temp_dir() . '/sab-ebay-test'; return ['basedir' => $d, 'baseurl' => 'https://x.test/up']; }
function wp_mkdir_p($d) { @mkdir($d, 0777, true); } function current_user_can($c) { return false; } function get_the_ID() { return 0; } function get_queried_object_id() { return 0; }
function wp_schedule_single_event(...$a) { return true; } function wp_upload_bits() {} function wp_remote_retrieve_header($r, $h) { return 'image/jpeg'; }
require dirname(__DIR__) . '/1ab-affiliate-help.php';
$fehler = 0; function t($n, $ok) { global $fehler; echo ($ok ? 'OK   ' : 'FEHL ') . $n . "\n"; if (!$ok) { $fehler++; } }
class Req { function __construct(public string $k) {} function get_param($x) { return $this->k; } }

$h = SAB::sc_ebay_karte(['suche' => 'Schneckenzaun']);
t('Platzhalter ohne Abruf beim Seitenaufbau', strpos($h, 'data-sab-ebay=') !== false && !$GLOBALS['abrufe']);
preg_match('/data-sab-ebay="(\w+)"/', $h, $m);
$r = SAB::ebay_rest(new Req($m[1] . ',unbekannt'));
t('nur gemerkte Kennungen', array_keys($r) === [$m[1]]);
$k = $r[$m[1]];
t('Bild, aber kein Preis und kein Versand', strpos($k, 'i.ebayimg.com') !== false && strpos($k, '24,90') === false && strpos($k, '€') === false && stripos($k, 'Versand') === false);
t('Titel maskiert', strpos($k, '<b>') === false);
t('Partner-Link', strpos($k, 'campid=5338246548') !== false);
[$u, $a] = $GLOBALS['abrufe'][1];
t('nur Sofortkauf, neu, deutscher Markt', strpos($u, 'FIXED_PRICE') !== false && strpos($u, 'sort=') === false && $a['headers']['X-EBAY-C-MARKETPLACE-ID'] === 'EBAY_DE');
t('Kampagne im Kopf', $a['headers']['X-EBAY-C-ENDUSERCTX'] === 'affiliateCampaignId=5338246548');
t('Verkäufer nicht gespeichert', strpos(json_encode($GLOBALS['tr']), 'jemand') === false);
$n = count($GLOBALS['abrufe']); SAB::ebay_rest(new Req($m[1]));
t('zweiter Aufruf aus Zwischenspeicher', count($GLOBALS['abrufe']) === $n);
foreach ($GLOBALS['tr'] as $key => $v) { if (is_array($v)) { $GLOBALS['tr'][$key]['ts'] = time() - 5 * 3600 - 1; } }
SAB::ebay_rest(new Req($m[1]));
t('nach 5 Stunden neu geholt', count($GLOBALS['abrufe']) === $n + 1);
$GLOBALS['tr'] = []; $GLOBALS['code'] = 403;
t('Ablehnung: keine Karte', SAB::ebay_rest(new Req($m[1])) === []);
$n = count($GLOBALS['abrufe']); SAB::ebay_rest(new Req($m[1]));
t('Fehler wird gemerkt', count($GLOBALS['abrufe']) === $n);
ob_start(); SAB::ebay_skript(); $js = ob_get_clean();
t('Skript im Fuß', strpos($js, 'sab-ebk-js') !== false && strpos($js, 'geheim') === false);
$GLOBALS['opt']['sab_ebay_karte'] = '0';
t('ausgeschaltet: nichts', SAB::sc_ebay_karte(['suche' => 'x']) === '' && SAB::ebay_rest(new Req($m[1])) === []);
$GLOBALS['opt']['sab_ebay_karte'] = '1'; $GLOBALS['code'] = 200; $GLOBALS['tr'] = [];
SAB::ebay_treffer_speichern('B0TEST0001', 'de', 'v1|123|0');
$h = SAB::sc_ebay_karte(['asin' => 'B0TEST0001']); preg_match('/data-sab-ebay="(\w+)"/', $h, $m2);
$GLOBALS['abrufe'] = []; SAB::ebay_rest(new Req($m2[1]));
t('bestätigtes Angebot wird direkt geholt', strpos(end($GLOBALS['abrufe'])[0], '/item/v1%7C123%7C0') !== false);
SAB::ebay_treffer_speichern('B0TEST0001', 'de', 'keins');
t('keins passt: keine Karte', SAB::sc_ebay_karte(['asin' => 'B0TEST0001']) === '');
SAB::ebay_treffer_speichern('B0TEST0001', 'de', 'v1|123|0'); $GLOBALS['code'] = 404; SAB::ebay_woche();
t('beendetes Angebot wird markiert', !empty($GLOBALS['opt']['sab_ebay_treffer']['de|B0TEST0001']['weg']));
t('gespeichert ohne Preis und Bild', array_keys($GLOBALS['opt']['sab_ebay_treffer']['de|B0TEST0001']) === ['id', 'ts', 'weg']);
$x = ['titel' => 'T', 'bild' => 'https://i.ebayimg.com/x.jpg', 'link' => 'https://www.ebay.de/itm/1', 'preis' => 5.0, 'waehrung' => 'EUR', 'versand' => 0.0, 'ts' => time()];
t('ohne Angaben keine Sterne', strpos(SAB::ebay_karte_html($x, 'de'), '★') === false);
$y = SAB::ebay_karte_html($x + ['von' => strtotime('2027-01-04'), 'bis' => strtotime('2027-01-06'), 'sterne' => 4.5, 'stimmen' => 12], 'de');
t('Lieferfenster und Bewertung', strpos($y, '04.01. – 06.01.') !== false && strpos($y, '4,5 (12 Bewertungen bei eBay)') !== false);
// Zurück zu Amazon
$GLOBALS['code'] = 200; $GLOBALS['tr'] = []; unset($GLOBALS['opt']['sab_ebay_treffer']);
$GLOBALS['tr']['sab_de_B0TEST0009'] = ['ts' => time(), 'titel' => 'Kragen', 'bild' => '', 'link' => '', 'weg' => true, 'verfuegbar' => false];
$h = SAB::sc_karte(['asin' => 'B0TEST0009', 'land' => 'de', 'titel' => 'Kragen']);
t('Amazon weg: eBay-Platz', preg_match('/data-sab-ebay="(\w+)"/', $h, $m3) === 1);
$x = SAB::ebay_rest(new Req($m3[1]));
t('Amazon weg: eBay-Karte', strpos($x[$m3[1]] ?? '', 'sab-ebk') !== false);
$GLOBALS['tr']['sab_de_B0TEST0009'] = ['ts' => time(), 'titel' => 'Kragen', 'bild' => 'https://m.media-amazon.com/a.jpg', 'link' => 'https://www.amazon.de/dp/B0TEST0009', 'weg' => false, 'verfuegbar' => true];
$x = SAB::ebay_rest(new Req($m3[1]));
t('Amazon wieder da: Amazon-Karte statt eBay', strpos($x[$m3[1]] ?? '', 'sab-karte') !== false && strpos($x[$m3[1]], 'sab-ebk') === false);
echo $fehler ? "$fehler Fehler\n" : "Alles bestanden\n"; exit($fehler ? 1 : 0);

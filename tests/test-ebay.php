<?php
// eBay-Links: Partner-Kennungen, Linktext, Länderskript. php tests/test-ebay.php
define('ABSPATH', dirname(__DIR__) . '/');
$GLOBALS['opt'] = ['sab_ebay_ids' => '5338246548'];
function plugin_basename($f) { return "x.php"; } function wp_next_scheduled($x) { return true; } function add_shortcode(...$a) {} function add_action(...$a) {} function add_filter(...$a) {}
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; }
function esc_url($u) { return str_replace('&', '&#038;', $u); }
function get_locale() { return $GLOBALS['loc'] ?? 'en_US'; }
function wp_json_encode($d) { return json_encode($d); }
require dirname(__DIR__) . '/1ab-affiliate-help.php';
$fehler = 0;
function t($n, $ok) { global $fehler; echo ($ok ? 'OK   ' : 'FEHL ') . $n . "\n"; if (!$ok) { $fehler++; } }
$f = fn($h) => html_entity_decode(SAB::ebay_verguetet($h), ENT_QUOTES, 'UTF-8');
$alt = '<a href="https://www.ebay.co.uk/sch/i.html?_nkw=slug+collars&#038;mkcid=1&#038;mkevt=1&#038;toolid=10001&#038;campid=5338246548" rel="sponsored">or on eBay</a>';
$r = $f($alt);
t('UK bekommt mkrid', strpos($r, 'campid=5338246548&mkrid=710-53481-19255-0') !== false);
t('Suchbegriff bleibt', strpos($r, '_nkw=slug+collars') !== false);
t('Text im Fließtext', strpos($r, '>or compare on eBay</a>') !== false);
t('zweimal anwenden ändert nichts', $f($f($alt)) === $f($alt));
t('Karte: Compare on eBay', strpos($f('<a class="sab-karte-ebay" href="https://www.ebay.com/sch/i.html?_nkw=x">eBay</a>'), '>Compare on eBay</a>') !== false);
t('ohne campid wird die eigene ergänzt', strpos($f('<a href="https://www.ebay.com/sch/i.html?_nkw=x">x</a>'), 'campid=5338246548') !== false);
t('fremde campid bleibt', substr_count($f('<a href="https://www.ebay.de/sch/i.html?_nkw=x&campid=111">x</a>'), 'campid=') === 1);
t('falsche mkrid korrigiert', strpos($f('<a href="https://www.ebay.co.uk/?campid=1&mkrid=711-53200-19255-0">x</a>'), 'mkrid=710-53481') !== false);
t('Kurzlink unberührt', strpos($f('<a href="https://ebay.us/abc">eBay</a>'), 'href="https://ebay.us/abc">eBay<') !== false);
t('fremde Domain unberührt', $f('<a href="https://notebay.com/x">eBay</a>') === '<a href="https://notebay.com/x">eBay</a>');
t('data-href unberührt', strpos($f('<a data-href="https://www.ebay.com/a" href="/b">x</a>'), 'mkrid') === false);
$GLOBALS['opt']['sab_ebay_ids'] = '';
t('ohne eigene ID unverändert', strpos($f('<a href="https://www.ebay.com/sch/i.html?_nkw=x">x</a>'), 'mk') === false);
ob_start(); SAB::ebay_land_skript(); $js = ob_get_clean();
t('Skript für englische Seite', strpos($js, 'sab-ebay-land') !== false);
file_put_contents(getenv('JSOUT') ?: sys_get_temp_dir() . '/ebay-land.js', preg_replace('~</?script[^>]*>~', '', $js));
echo $fehler ? "$fehler Fehler\n" : "Alles bestanden\n"; exit($fehler ? 1 : 0);

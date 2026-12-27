<?php
// Test: gegenseitige Karten A <-> B (Entwürfe), get_the_excerpt schickt Inhalt durch the_content wie WordPress.
define('ABSPATH','/x/'); $FILES = $argv[1];
$P=[1=>['c'=>'<p>Artikel A</p><a class="ab-karte" href="http://x/b/"><span>B</span></a>','ex'=>''],2=>['c'=>'<p>Artikel B</p><a class="ab-karte" href="http://x/a/"><span>A</span></a>','ex'=>'']];
$tiefe=0;
function is_singular(){return true;} function in_the_loop(){return true;} function is_main_query(){return true;}
function home_url($p=''){return 'http://x'.$p;} function url_to_postid($u){return str_contains($u,'/b/')?2:1;}
function esc_url($u){return $u;} function esc_html($s){return $s;} function get_permalink($id){return $id==1?'http://x/a/':'http://x/b/';}
function get_the_title($id){return "T$id";} function get_the_post_thumbnail(){return '';} function ab_seo_tx($a){return $a['de'];}
function get_post_meta(){return '';} function wp_strip_all_tags($s){return strip_tags($s);} function wp_trim_words($t){return $t;}
function get_post_field($f,$id){global $P; return $f==='post_content'?$P[$id]['c']:$P[$id]['ex'];}
function get_the_excerpt($id){global $P,$tiefe; if(++$tiefe>50) throw new Exception('Rekursion'); return ab_seo_karten_auffrischen_x($P[$id]['c']);}
function ab_seo_karten_auffrischen_x($c){return ab_seo_karten_auffrischen($c);}
function add_filter(){} function add_action(){} function __($s){return $s;} function wp_kses_post($s){return $s;}
$src=file_get_contents($FILES); $src=preg_replace('/^<\?php/','',$src);
// nur die beiden Funktionen laden
preg_match('/function ab_seo_karte_kurztext.*?^}\n/ms',$src,$a); preg_match('/function ab_seo_karte\(.*?^}\n/ms',$src,$b); preg_match('/function ab_seo_karten_auffrischen\(.*?^}\n/ms',$src,$c);
eval($a[0].$b[0].$c[0]);
try { $o=ab_seo_karten_auffrischen($P[1]['c']); echo "OK: ".strlen($o)." Zeichen, Karten: ".substr_count($o,'class="ab-karte"')."\n"; } catch (Exception $e) { echo "FEHLER: ".$e->getMessage()."\n"; }

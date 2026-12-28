<?php
// Offline-Test Adressliste des Aufwärmens: php tests/test-aufwaermen-adressen.php
define( 'ABSPATH', '/' ); const HOUR_IN_SECONDS = 3600;
function add_action(...$a){} function home_url($p=''){return 'https://x.test'.$p;}
function get_post_types(){return array('post'=>'post','attachment'=>'attachment');}
function get_posts($a){return array(1,2);} function get_permalink($i){return "https://x.test/beitrag-$i/";}
$terms=array('category'=>array('rat','maus'),'post_tag'=>array('falle'));
function get_terms($a){global $terms; return $terms[$a['taxonomy']];}
function get_term_link($t){return $t==='maus' ? new stdClass() : "https://x.test/thema/$t/";}
require dirname(__DIR__).'/speed/modules/aufwaermen.php';
$fail=0; function t($n,$c){global $fail; echo ($c?'OK   ':'FEHLER ').$n."\n"; if(!$c){$fail++;}}
$u=abwarm_urls();
t('Startseite zuerst',$u[0]==='https://x.test/');
t('Kategorie- und Schlagwortseiten dabei',in_array('https://x.test/thema/rat/',$u,true)&&in_array('https://x.test/thema/falle/',$u,true));
t('Fehler bei einem Begriff wird übergangen',count($u)===5);
t('Beiträge dabei',in_array('https://x.test/beitrag-2/',$u,true));
$terms=array('category'=>new stdClass(),'post_tag'=>array());
t('Fehler bei get_terms: Rest bleibt',count(abwarm_urls())===3);
echo $fail ? "$fail FEHLER\n" : "Alles bestanden\n"; exit($fail?1:0);

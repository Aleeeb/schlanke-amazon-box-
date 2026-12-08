<?php
// Offline-Test Modul Aufwärmen: php tests/test-aufwaermen.php
define( 'ABSPATH', '/' ); const HOUR_IN_SECONDS = 3600;
$o = array(); $tr = array();
function add_action(...$a){} function home_url($p=''){return 'https://x.test'.$p;}
function get_post_types(){return array('post'=>'post','page'=>'page','attachment'=>'attachment');}
function get_posts($a){return array(1,2,3,4,5);} function get_permalink($i){return $i==3?'https://x.test/a/':'https://x.test/p'.$i.'/';}
function get_transient($k){global $tr;return $tr[$k]??false;} function set_transient($k,$v,$t=0){global $tr;$tr[$k]=$v;} function delete_transient($k){global $tr;unset($tr[$k]);}
function update_option($k,$v,$a=null){global $o;$o[$k]=$v;}
require dirname(__DIR__).'/speed/modules/aufwaermen.php';
$seen=array(); $f=function($u) use(&$seen){$seen[]=$u;return array('ok'=>$u!=='https://x.test/p4/','code'=>$u==='https://x.test/p4/'?500:200,'ms'=>1);};
$off=0;$fails=array();$n=0;
do{$r=abwarm_step($off,$f);$off=$r['next'];$fails=array_merge($fails,$r['fails']);$n++;}while(!$r['done']);
$ok = $r['total']===6 && count($seen)===6 && $n===3 && count($fails)===1 && strpos($fails[0],'HTTP 500')!==false && isset($o['abwarm_last']) && get_transient('abwarm_list')===false && $seen[0]==='https://x.test/';
echo $ok ? "OK\n" : "FEHLER ".json_encode(array($r,$seen,$n,$fails))."\n"; exit($ok?0:1);

<?php
// Offline-Test Rechenaufwand: php tests/test-rechenaufwand.php
define( 'ABSPATH', '/' );
function add_action(...$a){} function get_option($k,$d=false){return $d;}
require dirname(__DIR__).'/speed/modules/rechenaufwand.php';
$fail=array(); function t($n,$c){global $fail; if(!$c){$fail[]=$n;}}
t('kind cron',abcost_kind(array('cron'=>1,'ajax'=>1))==='cron'); t('kind ajax',abcost_kind(array('ajax'=>1))==='ajax');
t('kind admin',abcost_kind(array('admin'=>1,'login'=>1))==='admin'); t('kind login',abcost_kind(array('login'=>1))==='login');
t('kind bot',abcost_kind(array('ua'=>'Mozilla/5.0 (compatible; Googlebot/2.1)'))==='bot'); t('kind aufwärmer',abcost_kind(array('ua'=>'1AB-Speed-Aufwaermen'))==='bot');
t('kind visitor',abcost_kind(array('ua'=>'Mozilla/5.0 (iPhone) Safari'))==='visitor');
t('path',abcost_path('/a/b/?x=1#y')==='/a/b/'&&abcost_path('')==='/'&&strlen(abcost_path('/'.str_repeat('a',300)))===120);
$d=array(); abcost_add($d,'2026-12-12','visitor',array('ms'=>100,'cpu'=>40,'mem'=>20480,'q'=>30)); abcost_add($d,'2026-12-12','visitor',array('ms'=>200,'cpu'=>60,'mem'=>20480,'q'=>50));
t('add',$d['2026-12-12']['visitor']===array(2,300,100,40960,80));
$tp=array(); for($i=0;$i<70;$i++){abcost_top_add($tp,'d','/p'.$i.'/',array('ms'=>1,'cpu'=>$i+1,'q'=>1));} t('top max 60',count($tp['d'])===60&&isset($tp['d']['/p69/'])&&!isset($tp['d']['/p0/']));
$d=array('2026-01-01'=>array(),'2026-12-10'=>array()); abcost_prune($d,35,strtotime('2026-12-12')); t('prune',!isset($d['2026-01-01'])&&isset($d['2026-12-10']));
t('cpu',abcost_cpu_ms(array('ru_utime.tv_sec'=>1,'ru_utime.tv_usec'=>500000,'ru_stime.tv_sec'=>0,'ru_stime.tv_usec'=>250000))===1750);
$c=abcost_cfg(); t('default aus',$c['on']===0&&$c['sample']===10);
echo $fail ? "FEHLER: ".implode(', ',$fail)."\n" : "OK\n"; exit($fail?1:0);

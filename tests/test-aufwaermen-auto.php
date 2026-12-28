<?php
// Offline-Test Aufwärm-Automatik: php tests/test-aufwaermen-auto.php
define( 'ABSPATH', '/' ); const HOUR_IN_SECONDS = 3600;
date_default_timezone_set( 'UTC' );
$o = array(); $tr = array(); $sched = array();
function add_action(...$a){} function home_url($p=''){return 'https://x.test'.$p;}
function get_post_types(){return array('post'=>'post');} function get_posts($a){return array();} function get_permalink($i){return '';}
function get_transient($k){global $tr;return $tr[$k]??false;} function set_transient($k,$v,$t=0){global $tr;$tr[$k]=$v;} function delete_transient($k){global $tr;unset($tr[$k]);}
function get_option($k,$d=false){global $o;return array_key_exists($k,$o)?$o[$k]:$d;}
function update_option($k,$v,$a=null){global $o;$o[$k]=$v;} function delete_option($k){global $o;unset($o[$k]);}
function wp_clear_scheduled_hook($h){global $sched;unset($sched[$h]);} function wp_schedule_single_event($t,$h){global $sched;$sched[$h]=$t;}
function wp_date($f,$ts){return gmdate($f,$ts);}
require dirname(__DIR__).'/speed/modules/aufwaermen.php';
$fail=array(); function t($n,$c){global $fail; if(!$c){$fail[]=$n;}}

/* Kopfzeilen */
$i=abwarm_cache_info(array('Age'=>'375','X-Varnish-Cache'=>'HIT')); t('varnish hit',$i['state']==='hit'&&$i['age']===375);
$i=abwarm_cache_info(array('age'=>'0','x-varnish-cache'=>'MISS')); t('varnish miss',$i['state']==='miss'&&$i['age']===0);
$i=abwarm_cache_info(array('cf-cache-status'=>'HIT','age'=>'117904')); t('cf hit',$i['state']==='hit'&&$i['age']===117904);
$i=abwarm_cache_info(array('cf-cache-status'=>'DYNAMIC')); t('cf dynamic',$i['state']==='none');
$i=abwarm_cache_info(array('server'=>'nginx')); t('nichts',$i['state']==='unknown'&&$i['age']===-1);
$i=abwarm_cache_info(array('age'=>'50')); t('nur age',$i['state']==='hit');

/* Zeitfenster */
$c=abwarm_defaults(); t('fenster nachts',abwarm_in_window($c,2)&&!abwarm_in_window($c,12)&&!abwarm_in_window($c,6)&&abwarm_in_window($c,1));
$c2=array('from'=>22,'to'=>4); t('fenster über mitternacht',abwarm_in_window($c2,23)&&abwarm_in_window($c2,3)&&!abwarm_in_window($c2,10));
t('ganztägig',abwarm_in_window(array('from'=>0,'to'=>0),13));
$now=gmdate('U',strtotime('2026-12-12 12:00:00')); $nw=abwarm_next_window($c,$now); t('nächstes fenster',gmdate('G',$nw)==='1'&&$nw>$now&&$nw-$now<=13*3600+900);

/* Fälligkeit */
$cfg=abwarm_cfg(); t('cfg default aus',$cfg['on']===0&&$cfg['ttl_h']===720&&$cfg['lead_h']===24);
$p=array('ok'=>true,'code'=>200,'ms'=>10,'state'=>'hit','age'=>86400); $st=array(); abwarm_apply($st,'u1',$p,1000000);
t('füllzeit aus age',$st['u1']['f']===1000000-86400);
t('fällig = füllzeit+ttl-lead',abwarm_due_at($st['u1'],$cfg)===1000000-86400+(720-24)*3600);
$p2=array('ok'=>true,'code'=>200,'ms'=>10,'state'=>'miss','age'=>0); abwarm_apply($st,'u2',$p2,1000000); t('miss = jetzt gefüllt',$st['u2']['f']===1000000);
t('unbekannt = sofort',abwarm_due_at(array(),$cfg)===0);

/* Alle 4 Stunden: ein Treffer, der älter ist als eingestellt, darf nicht sofort wieder fällig sein (sonst Dauerschleife) */
$c4=array('ttl_h'=>4,'lead_h'=>0);
$e=array(); abwarm_apply($e,'u',array('ok'=>true,'code'=>200,'ms'=>1,'state'=>'hit','age'=>80000),1000000);
t('alter Treffer: nächster Versuch in 4 Std.',abwarm_due_at($e['u'],$c4)===1000000+14400);
t('36/12, Treffer noch nicht fällig: wie bisher',abwarm_due_at($e['u'],array('ttl_h'=>36,'lead_h'=>12))===1000000-80000+86400);
t('36/12, Treffer überfällig: höchstens 4 Std.',abwarm_due_at(array('f'=>900000,'w'=>1000000,'c'=>200),array('ttl_h'=>36,'lead_h'=>12))===1000000+14400);
abwarm_apply($e,'u',array('ok'=>true,'code'=>200,'ms'=>1,'state'=>'miss','age'=>0),1000000); t('neu gefüllt: in 4 Std.',abwarm_due_at($e['u'],$c4)===1000000+14400);
$x=array(); abwarm_apply($x,'v',array('ok'=>false,'code'=>404,'ms'=>1,'state'=>'none','age'=>-1),1000000); t('Fehlerseite: nicht sofort wieder',abwarm_due_at($x['v'],$c4)===1000000+14400);
t('nach Leerung (f=0) sofort',abwarm_due_at(array('f'=>0,'w'=>1000000,'c'=>200),$c4)===0);

/* Volle Leerung durch das Theme meldet sich, Einzel-Leerung und Fehlschlag nicht */
$gemeldet=0; function do_action($n){global $gemeldet; if($n==='abwarm_cache_purged')$gemeldet++;}
abwarm_theme_purge(array('ok'=>true,'menge'=>0)); abwarm_theme_purge(array('ok'=>true,'menge'=>3)); abwarm_theme_purge(array('ok'=>false,'menge'=>0));
t('nur volle Leerung meldet',$gemeldet===1);

/* Lauf: nur Fälliges, Pause, Zustand */
$o['abwarm_cfg']=array('on'=>1,'ttl_h'=>720,'lead_h'=>24,'from'=>0,'to'=>0,'pause'=>3,'max_run'=>3,'load'=>0);
$N=gmdate('U',strtotime('2026-12-12 03:00:00'));
$urls=array('https://x.test/','https://x.test/a/','https://x.test/b/','https://x.test/c/','https://x.test/d/');
$seen=array(); $sleeps=0;
$fetch=function($u) use(&$seen){$seen[]=$u;return array('ok'=>true,'code'=>200,'ms'=>5,'state'=>'miss','age'=>0);};
$sl=function($us) use(&$sleeps){$sleeps++;};
$r=abwarm_run(array('now'=>$N,'fetch'=>$fetch,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1));
t('max_run 3',$r['done']===3&&count($seen)===3); t('startseite zuerst',$seen[0]==='https://x.test/'); t('pausen',$sleeps===2);
t('zeitplan gesetzt',isset($sched['abwarm_cron'])&&$sched['abwarm_cron']>$N);
$r=abwarm_run(array('now'=>$N+400,'fetch'=>$fetch,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1,'state'=>$GLOBALS['o']['abwarm_state']));
t('rest 2 (nichts doppelt)',$r['done']===2&&count($seen)===5&&count(array_unique($seen))===5);
$seen=array();
$hitf=function($u) use(&$seen){$seen[]=$u;return array('ok'=>true,'code'=>200,'ms'=>5,'state'=>'hit','age'=>800);};
$r=abwarm_run(array('now'=>$N+800,'fetch'=>$hitf,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1,'state'=>$GLOBALS['abwarm_state_out']));
t('danach nichts fällig (nur Stichprobe, kein Purge)',$r['done']===0&&count($seen)<=3&&$r['purged']===0);
t('nächster Wake später (~29 Tage −1)',$sched['abwarm_cron']>$N+86400*20||$sched['abwarm_cron']<=$N+86400+900); // spätestens nach 24 h erneut nachsehen

/* Stichprobe erkennt Leerung: Seiten gelten frisch, Server meldet aber MISS */
$seen=array(); $o['abwarm_state']=array(); foreach($urls as $u){$o['abwarm_state'][$u]=array('f'=>$N-3600,'u'=>0,'s'=>'hit','w'=>$N-3600,'c'=>200,'ms'=>1,'a'=>3600);}
$r=abwarm_run(array('now'=>$N,'fetch'=>$fetch,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1));
t('purge erkannt',$r['purged']===1&&$r['done']>=1);

/* Kontrolle bei 4-Std.-Einstellung: alte Treffer (f weit zurück) werden trotzdem kontrolliert */
$o['abwarm_cfg']=array('on'=>1,'ttl_h'=>4,'lead_h'=>0,'from'=>0,'to'=>0,'pause'=>0,'max_run'=>25,'load'=>0);
$o['abwarm_state']=array(); foreach($urls as $i=>$u){$o['abwarm_state'][$u]=array('f'=>$N-500000,'u'=>0,'s'=>'hit','w'=>$N-1000-$i,'c'=>200,'ms'=>1,'a'=>500000);}
$seen=array(); $r=abwarm_run(array('now'=>$N,'fetch'=>$hitf,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1));
t('kontrolle sieht höchstens 5 an',count($seen)===5&&$r['purged']===0&&$r['done']===0);
t('nächste Kontrolle in höchstens 15 Min.',$sched['abwarm_cron']<=$N+900);
t('kontrolle vermerkt',$o['abwarm_check']['n']===5&&$o['abwarm_check']['leer']===0);
foreach($o['abwarm_state'] as $k=>$e){$o['abwarm_state'][$k]['w']=$N-1000;}
$seen=array(); $r=abwarm_run(array('now'=>$N,'fetch'=>$fetch,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1));
t('leere Seite: alle übrigen neu',$r['purged']===1&&$r['done']===4&&count($seen)===5&&count(array_unique($seen))===5);

/* Lastgrenze */
$o['abwarm_cfg']['load']=1.0; $o['abwarm_state']=array(); $seen=array();
$r=abwarm_run(array('now'=>$N,'fetch'=>$fetch,'sleep'=>$sl,'urls'=>$urls,'load'=>5.0));
t('last: nichts abgerufen',$r['done']===0&&count($seen)===0&&strpos($r['note'],'ausgelastet')!==false);
$o['abwarm_cfg']['load']=0;

/* Außerhalb des Zeitfensters */
$o['abwarm_cfg']['from']=1; $o['abwarm_cfg']['to']=6; $o['abwarm_state']=array(); $seen=array();
$r=abwarm_run(array('now'=>strtotime('2026-12-12 14:00:00'),'fetch'=>$fetch,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1));
t('ausserhalb: nichts',$r['done']===0&&count($seen)===0);
t('ausserhalb: nächster Lauf im Fenster',abwarm_in_window(abwarm_cfg(),abwarm_hour($sched['abwarm_cron'])));
/* dringend (neue Seite) läuft trotzdem */
$o['abwarm_state']=array('https://x.test/a/'=>array('u'=>1,'f'=>0));
$r=abwarm_run(array('now'=>strtotime('2026-12-12 14:00:00'),'fetch'=>$fetch,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1));
t('dringend läuft',$r['done']===1&&$seen===array('https://x.test/a/'));

/* Kein Cache erkannt -> Job hält an */
$o['abwarm_cfg']['from']=0; $o['abwarm_cfg']['to']=0; $o['abwarm_cfg']['max_run']=10; $o['abwarm_state']=array(); unset($sched['abwarm_cron']);
$nofetch=function($u){return array('ok'=>true,'code'=>200,'ms'=>5,'state'=>'none','age'=>-1);};
$r=abwarm_run(array('now'=>$N,'fetch'=>$nofetch,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1));
t('kein cache: stop',$r['stop']===1&&!isset($sched['abwarm_cron'])&&!empty($o['abwarm_nocache']));

/* Fehlerserie bricht ab */
unset($o['abwarm_nocache']); $o['abwarm_state']=array();
$bad=function($u){return array('ok'=>false,'code'=>500,'ms'=>5,'state'=>'unknown','age'=>-1);};
$r=abwarm_run(array('now'=>$N,'fetch'=>$bad,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1));
t('3 Fehler: Abbruch',$r['fail']===3&&$r['done']===3);

/* skip */
$o['abwarm_cfg']['skip']='/b/'; $o['abwarm_state']=array(); $seen=array();
abwarm_run(array('now'=>$N,'fetch'=>$fetch,'sleep'=>$sl,'urls'=>$urls,'load'=>0.1,'schedule'=>false));
t('skip',!in_array('https://x.test/b/',$seen,true)&&count($seen)===4);

echo $fail ? "FEHLER: ".implode(', ',$fail)."\n" : "OK\n"; exit($fail?1:0);

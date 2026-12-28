#!/usr/bin/env python3
"""Prüft „Alles verwalten“. Aufruf wie test-anbindung.py, frisch mit aufsetzen.sh: test-verwalten.py <WordPress-Ordner>
SEO, Speed, Statistik und Spamschutz kommen aus dem Quelltext; Etsy und GitHub werden nachgestellt."""
import os, sys, shutil, hashlib, json
HIER = os.path.dirname(os.path.abspath(__file__)); REPO = os.path.abspath(HIER + '/../..')
src = open(HIER + '/test-anbindung.py', encoding='utf-8').read(); exec(src[:src.index('# Ausgeschaltet nach dem Aktivieren')])
P = WP + '/wp-content/plugins/'
for q, z in (('seo/1ab-seo', '1ab-seo'), ('speed', '1ab-speed'), ('statistik/src/mini-statistik', 'mini-statistik'), ('spamschutz', 'spam-anders')):
    shutil.rmtree(P + z, ignore_errors=True); shutil.copytree(REPO + '/' + q, P + z)
# Alte Spamschutz-Version in einem anders benannten Ordner
h = open(P + 'spam-anders/1ab-spamschutz.php', encoding='utf8').read(); NEU = re.search(r'Version:\s*([\d.]+)', h).group(1)
open(P + 'spam-anders/1ab-spamschutz.php', 'w', encoding='utf8').write(h.replace('Version: ' + NEU, 'Version: 0.0.1', 1))
ZIP = REPO + '/1ab-spamschutz-%s.zip' % NEU
json.dump({'version': NEU, 'zip': 'https://github.com/Aleeeb/schlanke-amazon-box-/raw/main/x.zip', 'sha256': hashlib.sha256(open(ZIP, 'rb').read()).hexdigest()}, open(WP + '/upd.json', 'w'))
open(WP + '/wp-content/mu-plugins/nach.php', 'w').write('''<?php
add_filter('pre_http_request',function($r,$a,$u){
 $ok=function($b)use($a){if(!empty($a['stream'])){file_put_contents($a['filename'],$b);}return array('headers'=>array(),'body'=>empty($a['stream'])?$b:'','response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>$a['filename']??null);};
 if(strpos($u,'update-1ab-spamschutz.json')!==false)return $ok(file_get_contents(ABSPATH.'upd.json'));
 if(strpos($u,'/raw/main/x.zip')!==false)return $ok(file_get_contents(%s));
 return $r;},10,3);
class MOL_Catalog{static function get_items(){return array(array('listing_id'=>77,'title'=>'Tasse'));}}
class MOL_Etsy_Client{
 function read_listing_texts($id){return get_option('t_etsy',array('titel'=>'Tasse','beschreibung'=>'Alt & schön','tags'=>array('tasse')));}
 function apply_listing_draft($id,$d){if($d['title']==='kaputt')return new WP_Error('x','nein');update_option('t_etsy',array('titel'=>$d['title'],'beschreibung'=>$d['description'],'tags'=>$d['tags']));return array();}}
''' % json.dumps(ZIP))
r = php('require_once ABSPATH."wp-admin/includes/plugin.php";foreach(array("1ab-seo/1ab-seo.php","1ab-speed/1ab-speed.php","mini-statistik/mini-statistik.php","spam-anders/1ab-spamschutz.php") as $p){$e=activate_plugin($p);if(is_wp_error($e))echo $p,":",$e->get_error_message();}'
        'update_option("mini_statistik",array("mode"=>"hub","site_key"=>"GEHEIMKEY","sites"=>"a.de|GEHEIM","def_days"=>30));update_option("sab_tags","de=eigen-21");'
        '$m=wp_create_nav_menu("Haupt");update_option("widget_custom_html",array(2=>array("title"=>"Alt","content"=>"<p>hallo</p>"),"_multiwidget"=>1));'
        'update_option("sidebars_widgets",array("wp_inactive_widgets"=>array(),"sidebar-1"=>array("custom_html-2"),"array_version"=>3));echo "M=$m";')
MENU = int(re.search(r'M=(\d+)', r).group(1)); t('Plugins aktiv', r.strip().startswith('M='), r)
s, h_, b = schalter('an'); EIGEN = php('echo get_option("ab_anb_client");')
def verbinde(u):
    v, c = pk(); f = felder(zust(anfrage(c, client_id=EIGEN))[2]); f.update(umfang=u, antwort='ja', ab_anb_pw='test-passwort-1')
    s, h, b = rq(adm, B + '/wp-admin/admin-post.php', f); q = dict(up.parse_qsl(up.urlparse(h.get('Location', '')).query))
    return tausch(q['code'], v, client_id=EIGEN)[1]
E = verbinde('lesen entwurf'); V = verbinde('verwalten'); A = V['access_token']
namen = lambda tok: [x['name'] for x in rpc(tok, 'tools/list')[1]['result']['tools']]
NEUE = {'inhalt_speichern', 'css_speichern', 'einstellung_speichern', 'rueckgaengig', 'etsy_angebot_speichern', 'paket_aktualisieren', 'statistik_lesen'}
t('Zustimmung bietet die Wahl', 'value="verwalten"' in zust(anfrage(pk()[1], client_id=EIGEN))[2])
t('verwalten: Werkzeuge', NEUE <= set(namen(A)), namen(A)); t('Entwurfs-Verbindung: keine', not NEUE & set(namen(E['access_token'])))
for n in NEUE: t('Entwurfs-Verbindung darf nicht ' + n, ruf(E['access_token'], n)[0] == 'RPC')
def ok_(r, n): t(n, r[0] == 'ok', r); return r[1] if r[0] == 'ok' else {}
def nein(r, n): t('abgelehnt: ' + n, r[0] in ('FEHLER', 'RPC') and 'Interner' not in str(r[1]), r)
def zurueck(d): return ruf(A, 'rueckgaengig', aenderung=d.get('aenderung', 0))
post = lambda i, f='post_content': php('echo get_post(%d)->%s;' % (i, f))
# Inhalte: vorhandenes HTML bleibt, neues gefährliches nicht
ALT = '<p>Eins</p><style>p{color:red}</style><script>var a=1;</script><form action="/x"><input name="q"></form><a onclick="g()" href="/y">k</a>'
pid = int(php('kses_remove_filters();echo wp_insert_post(wp_slash(array("post_type"=>"page","post_status"=>"publish","post_title"=>"Voll","post_author"=>1,"post_content"=>\'%s\')));' % ALT.replace("'", "\\'")))
L = ruf(A, 'inhalt_lesen', id=pid)[1]
d = ok_(ruf(A, 'inhalt_speichern', id=pid, stand=L['stand'], suchen='Eins', ersetzen='Zwei <strong>neu</strong> <a href="https://example.org/quelle?a=1&b=2">Quelle</a>'), 'ändern mit Altbestand')
c = post(pid); t('Skript, Stil, Formular bleiben', '<script>var a=1;</script>' in c and '<form action="/x">' in c and 'onclick="g()"' in c and 'Zwei' in c, c); t('bleibt veröffentlicht', d.get('status') == 'publish')
ok_(zurueck(d), 'rückgängig'); t('Stand wie vorher', post(pid) == ALT, post(pid)); nein(zurueck(d), 'zweimal rückgängig')
L = ruf(A, 'inhalt_lesen', id=pid)[1]
for n, x in {'Skript': '<script>alert(1)</script>', 'Skript geändert': None, 'Ereignis': '<img src="/a.jpg" onerror="x()">', 'javascript-Link': '<a href="javascript:x()">a</a>', 'fremder iFrame': '<iframe src="https://evil.example"></iframe>', 'Formular': '<form action="https://evil.example"><input></form>', 'Stil-Block': '<style>body{}</style>', 'Meta': '<meta http-equiv="refresh" content="0;url=https://evil.example">', 'SVG': '<svg onload=x()></svg>', 'fremde Partner-Kennung': '<a href="https://www.amazon.de/dp/B000000000?tag=dieb-21">k</a>', 'iFrame ohne Ende': '<iframe src="https://evil.example">', 'Tag ohne Ende': '<img src=x onerror=alert(1)', 'Kommentar ohne Ende': '<!--', 'Textfeld ohne Ende': '<textarea>', 'Tag im Wert': '<p title="</noscript><img src=x onerror=a()>">x</p>', 'Kurzlink': '<a href="https://amzn.to/3abcDEF">k</a>', 'Kennung kodiert': '<a href="https://www.amazon.de/dp/B000000000?t%61g=dieb-21">k</a>'}.items():
    kw = dict(suchen='var a=1;', ersetzen='var a=2;') if x is None else dict(suchen='Eins', ersetzen=x)
    nein(ruf(A, 'inhalt_speichern', id=pid, stand=L['stand'], **kw), n)
nein(ruf(A, 'inhalt_speichern', id=pid, stand=L['stand'], inhalt=ALT + '<iframe src="https://evil.example">'), 'offener iFrame am Schluss')
nein(ruf(A, 'inhalt_speichern', id=pid, stand=L['stand'], suchen='href="/y"', ersetzen='href="/y" onmouseover="x()"'), 'Attribut hineingeschmuggelt'); t('nichts verändert', post(pid) == ALT)
d = ok_(ruf(A, 'inhalt_speichern', id=pid, stand=L['stand'], suchen='Eins', ersetzen='<a href="https://www.amazon.de/dp/B000000000?tag=eigen-21">k</a> <iframe src="https://www.youtube-nocookie.com/embed/abcdefgh"></iframe>'), 'eigene Kennung und Video')
nein(ruf(A, 'inhalt_speichern', id=pid, stand=L['stand'], titel='x'), 'alter Stand')
nein(ruf(A, 'inhalt_speichern', id=IDS['priv'], stand='x', titel='h'), 'private Seite'); nein(ruf(A, 'inhalt_speichern', id=IDS['pw'], stand='x', titel='h'), 'Passwort-Beitrag')
d = ok_(ruf(A, 'inhalt_speichern', typ='post', titel='Neu & öffentlich', inhalt='<p>Hallo</p>', status='veroeffentlicht', schlagwoerter=['ratte']), 'neu veröffentlicht'); NID = d.get('id', 0)
t('öffentlich erreichbar', d.get('status') == 'publish' and rq(anon, d.get('adresse', B))[0] == 200, d); ok_(zurueck(d), 'Neues zurück'); t('Neues ist Entwurf, nicht gelöscht', post(NID, 'post_status') == 'draft')
d = ok_(ruf(A, 'inhalt_speichern', typ='post', titel='Später', status='geplant', datum='2030-01-02 10:00'), 'geplant'); t('Status geplant', d.get('status') == 'future')
nein(ruf(A, 'inhalt_speichern', typ='post', titel='x', status='geplant'), 'geplant ohne Datum')
# Entwurf mit fremdem Autor bearbeiten und veröffentlichen
L = ok_(ruf(A, 'inhalt_lesen', id=IDS['entw']), 'fremden Entwurf lesen'); d = ok_(ruf(A, 'inhalt_speichern', id=IDS['entw'], stand=L['stand'], status='veroeffentlicht'), 'veröffentlichen'); t('Autor bleibt', post(IDS['entw'], 'post_author') == '1')
t('Entwurfs-Verbindung sieht fremde Entwürfe nicht', ruf(E['access_token'], 'inhalt_lesen', id=IDS['pw'])[0] == 'FEHLER')
# Bild sofort
PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
b_ = ok_(ruf(A, 'medien_hochladen', daten=PNG, alt='Punkt', quelle='Test'), 'Upload'); t('gleich in der Mediathek', 'wp-content/uploads' in b_.get('adresse', '') and rq(anon, b_.get('adresse', B))[0] == 200, b_)
d = ok_(ruf(A, 'medium_aendern', id=b_.get('id', 0), alt='Anderer'), 'Bildangaben'); ok_(zurueck(d), 'Bildangaben zurück')
L = ruf(A, 'inhalt_lesen', id=pid)[1]; d = ok_(ruf(A, 'inhalt_speichern', id=pid, stand=L['stand'], titelbild=b_.get('id', 0)), 'Titelbild'); ok_(zurueck(d), 'Titelbild zurück')
# SEO
d = ok_(ruf(A, 'seo_speichern', id=pid, titel='SEO-Titel', beschr='B'), 'SEO'); t('SEO gesetzt', ruf(A, 'seo_lesen', id=pid)[1]['titel'] == 'SEO-Titel'); nein(ruf(A, 'seo_speichern', id=pid, canonical='https://evil.example/'), 'fremdes canonical'); ok_(zurueck(d), 'SEO zurück'); t('SEO leer', ruf(A, 'seo_lesen', id=pid)[1]['titel'] == '')
# Menü
eintraege = lambda: [x for m in ruf(A, 'menues_lesen')[1]['menues'] if m['id'] == MENU for x in m['eintraege']]
d = ok_(ruf(A, 'menue_eintrag', aktion='neu', menue=MENU, seite_id=pid), 'Menü neu'); MI = d.get('id', 0); t('im Menü', [x['id'] for x in eintraege()] == [MI], eintraege())
d2 = ok_(ruf(A, 'menue_eintrag', aktion='aendern', id=MI, titel='Anders'), 'Menü ändern'); t('Titel', eintraege()[0]['titel'] == 'Anders'); ok_(zurueck(d2), 'Menü zurück'); t('Titel zurück', eintraege()[0]['titel'] == 'Voll', eintraege())
d3 = ok_(ruf(A, 'menue_eintrag', aktion='entfernen', id=MI), 'Menü entfernen'); t('ausgeblendet', eintraege() == []); ok_(zurueck(d3), 'wieder da'); t('wieder im Menü', len(eintraege()) == 1)
nein(ruf(A, 'menue_eintrag', aktion='neu', menue=MENU, titel='x', adresse='https://evil.example/'), 'Menü fremdes Ziel'); ok_(ruf(A, 'menue_eintrag', aktion='neu', menue=MENU, titel='Etsy', adresse='https://www.etsy.com/shop/x'), 'Menü bekanntes Ziel')
# Widgets
w = lambda: ruf(A, 'widgets_lesen')[1]['bereiche']
d = ok_(ruf(A, 'widget_speichern', aktion='aendern', id='custom_html-2', text='<p>neu</p>'), 'Widget ändern'); t('Widgettext', w()['sidebar-1'][0]['content'] == '<p>neu</p>', w()); ok_(zurueck(d), 'Widget zurück'); t('Widget wie vorher', w()['sidebar-1'][0]['content'] == '<p>hallo</p>')
d = ok_(ruf(A, 'widget_speichern', aktion='neu', art='custom_html', bereich='sidebar-1', titel='N', text='<p>n</p>'), 'Widget neu'); t('zwei Widgets', len(w()['sidebar-1']) == 2); ok_(zurueck(d), 'Neues Widget weg'); t('wieder eins', len(w()['sidebar-1']) == 1)
nein(ruf(A, 'widget_speichern', aktion='aendern', id='custom_html-2', text='<script>x</script>'), 'Widget-Skript'); nein(ruf(A, 'widget_speichern', aktion='neu', art='text', bereich='gibtsnicht'), 'fremder Bereich')
# CSS
d = ok_(ruf(A, 'css_speichern', css='body{color:red}'), 'CSS'); d2 = ok_(ruf(A, 'css_speichern', anhaengen='a{color:blue}'), 'CSS anhängen'); nein(zurueck(d), 'ältere CSS-Änderung zuerst'); ok_(zurueck(d2), 'CSS zurück'); ok_(zurueck(d), 'CSS ganz zurück'); t('CSS leer', ruf(A, 'zusatz_css_lesen')[1]['css'] == '')
for n, x in {'import': '@import "x.css";', 'fremdes Bild': 'a{background:url(https://evil.example/p)}', 'maskiert': 'a{background:u\\72l(\\68ttps://evil.example/p)}', 'protokolllos': 'a{background:url(//evil.example/p)}', 'image-set': 'a{background:image-set("https://evil.example/p" 1x)}', 'Ausbruch': '</style><script>x</script>'}.items(): nein(ruf(A, 'css_speichern', css=x), 'CSS ' + n)
# Weiterleitungen
d = ok_(ruf(A, 'weiterleitungen_speichern', neu='/alt → /neu'), 'Weiterleitung'); t('steht drin', '/alt → /neu' in ruf(A, 'weiterleitungen_lesen')[1]['liste']); nein(ruf(A, 'weiterleitungen_speichern', neu='/a → https://evil.example/'), 'Weiterleitung nach außen'); nein(ruf(A, 'weiterleitungen_speichern', neu='/ → /x'), 'Startseite umleiten'); ok_(zurueck(d), 'Weiterleitung zurück')
# Einstellungen
L = ok_(ruf(A, 'einstellungen_lesen'), 'Liste'); n = [x['name'] for x in L.get('einstellungen', [])]; t('Liste ohne Geheimes', 'mini_statistik' in n and not {'abspam_secret', 'tierhilfe_cf', 'sab_client_secret', 'mini_statistik_salt'} & set(n), n)
m = ok_(ruf(A, 'einstellungen_lesen', name='mini_statistik'), 'Statistik-Einstellung'); t('Schlüssel ausgeblendet', 'GEHEIM' not in m.get('wert_json', 'GEHEIM'), m)
for x in ('abspam_secret', 'tierhilfe_cf', 'admin_email', 'active_plugins', 'siteurl', 'ab_anb_verwalten', 'sab_client_secret', 'mindoflove_etsy_token'):
    nein(ruf(A, 'einstellungen_lesen', name=x), 'lesen ' + x); nein(ruf(A, 'einstellung_speichern', name=x, wert_json='"x"'), 'schreiben ' + x)
php('update_option("abspam_options",array("mode"=>"observe","liste"=>"wort\\nwer@example.net"));')
m = ok_(ruf(A, 'einstellungen_lesen', name='abspam_options'), 'Spamliste'); t('Mailadresse ausgeblendet', 'example.net' not in m.get('wert_json', 'example.net'), m)
nein(ruf(A, 'einstellung_speichern', name='abspam_options', feld='liste', wert_json='"wort\\n(geschützt)"'), 'Ausgeblendetes zurückschreiben'); ok_(ruf(A, 'einstellung_speichern', name='abspam_options', feld='mode', wert_json='"active"'), 'anderes Feld')
nein(ruf(A, 'einstellung_speichern', name='sab_tags', wert_json='"de=dieb-21"'), 'Partner-Kennungen ändern')
for f in ('mode', 'site_key', 'sites', 'hub_url'): nein(ruf(A, 'einstellung_speichern', name='mini_statistik', feld=f, wert_json='"x"'), 'Feld ' + f)
nein(ruf(A, 'einstellung_speichern', name='mini_statistik', wert_json='{}'), 'ganze Statistik-Einstellung')
d = ok_(ruf(A, 'einstellung_speichern', name='mini_statistik', feld='def_days', wert_json='"90"'), 'ein Feld'); t('Zahl bleibt Zahl, Schlüssel bleibt', php('echo json_encode(get_option("mini_statistik"));').count('GEHEIM') == 2 and '"def_days":90' in php('echo json_encode(get_option("mini_statistik"));')); ok_(zurueck(d), 'Feld zurück')
d = ok_(ruf(A, 'einstellung_speichern', name='abspeed_options', feld='emojis', wert_json='0'), 'Speed-Schalter'); nein(ruf(A, 'einstellung_speichern', name='blogdescription', wert_json='"<script>x</script>"'), 'Skript in Einstellung'); nein(ruf(A, 'einstellung_speichern', name='ab_seo_social', wert_json='"https://evil.example/x"'), 'fremde Adresse in Einstellung')
d = ok_(ruf(A, 'einstellung_speichern', name='sab_hinweis_text', wert_json='"Neuer Hinweis"'), 'neue Einstellung'); ok_(zurueck(d), 'neue Einstellung zurück'); t('wieder nicht vorhanden', php('var_export(get_option("sab_hinweis_text"));') == 'false')
# Statistik
php('global $wpdb;$wpdb->insert($wpdb->prefix."mini_statistik",array("day"=>gmdate("Y-m-d"),"ts"=>gmdate("Y-m-d H:i:s"),"kind"=>"view","site"=>"test.de","path"=>"/a","visitor"=>"BESUCHER1","hum"=>1));')
s_ = ok_(ruf(A, 'statistik_lesen', tage=7), 'Statistik'); t('Zahlen ohne Kennung', s_.get('seiten') and 'BESUCHER1' not in json.dumps(s_), s_)
# Etsy
x = ok_(ruf(A, 'etsy_angebote_lesen'), 'Etsy-Liste'); d = ok_(ruf(A, 'etsy_angebot_speichern', id=77, beschreibung='Neu & besser', tags=['a', 'b']), 'Etsy ändern'); t('Etsy gesetzt', ruf(A, 'etsy_angebote_lesen', id=77)[1]['beschreibung'] == 'Neu & besser'); ok_(zurueck(d), 'Etsy zurück'); t('Etsy wie vorher', ruf(A, 'etsy_angebote_lesen', id=77)[1]['beschreibung'] == 'Alt & schön')
nein(ruf(A, 'etsy_angebot_speichern', id=77, titel='kaputt'), 'Etsy-Fehler'); nein(ruf(A, 'etsy_angebot_speichern', id=77, tags=[]), 'Tags leeren')
# Pakete
x = ok_(ruf(A, 'pakete_lesen'), 'Pakete'); t('Spamschutz neuer', any(p['paket'] == 'spamschutz' and p['neuer'] for p in x.get('pakete', [])), x)
x = ok_(ruf(A, 'paket_aktualisieren', paket='spamschutz'), 'Paket-Update'); t('neue Version, gleicher Ordner, aktiv', x.get('nachher') == NEU and not os.path.exists(P + '1ab-spamschutz') and php('echo (int)in_array("spam-anders/1ab-spamschutz.php",(array)get_option("active_plugins"));') == '1', x)
nein(ruf(A, 'paket_aktualisieren', paket='spamschutz'), 'schon aktuell'); nein(ruf(A, 'paket_aktualisieren', paket='anbindung'), 'fremdes Paket')
# Oberfläche: entziehen, Rückgängig, Sperre
x = ok_(ruf(A, 'aenderungen_lesen'), 'Änderungen'); d = ok_(ruf(A, 'css_speichern', css='i{}'), 'CSS für Knopf'); b = rq(adm, B + '/wp-admin/options-general.php?page=1ab-anbindung')[2]; t('Seite zeigt Änderungen', 'Rückgängig' in b and 'Alles verwalten' in b and 'Schreiben entziehen' in b and 'Fatal' not in b)
s, h_, b = schalter('zurueck', familie=str(d.get('aenderung'))); t('Knopf Rückgängig', 'info=zurueck' in h_.get('Location', '') and ruf(A, 'zusatz_css_lesen')[1]['css'] == '', h_.get('Location'))
s, h_, b = rq(red, B + '/wp-admin/admin-post.php', dict(action='ab_anb_schalter', was='verwalten_an', familie='alle', ab_anb_pw='test-passwort-2')); t('Redakteur darf nicht freigeben', s == 403, s)
fam = [k for k in php('echo implode(",",array_keys(get_option("ab_anb_verwalten")));').split(',') if k]; t('genau eine Freigabe', len(fam) == 1, fam)
schalter('verwalten_aus', familie=fam[0]); t('entzogen: sofort nur noch Entwürfe', not NEUE & set(namen(A)) and ruf(A, 'css_speichern', css='x{}')[0] == 'RPC' and 'entwurf_anlegen' in namen(A))
schalter('aus'); t('Sperre löscht Freigaben', php('var_export(get_option("ab_anb_verwalten"));') == 'false')
lg = open(WP + '/wp-content/debug.log').read() if os.path.exists(WP + '/wp-content/debug.log') else ''; m = [l for l in lg.splitlines() if '1ab-anbindung' in l]; t('keine PHP-Meldungen aus dem Plugin', not m, m[:5])
print('%d bestanden, %d fehlgeschlagen' % (ok, bad)); sys.exit(1 if bad else 0)

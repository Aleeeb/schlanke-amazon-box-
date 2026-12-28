#!/usr/bin/env python3
"""Prüft, dass ein Plugin-Update bestehende Verbindungen behält.

Aufruf (Server wie bei test-anbindung.py, frisch mit aufsetzen.sh): test-update.py <WordPress-Ordner> <alte Version, z. B. 0.1.0>
Die alte Version kommt aus anbindung/1ab-anbindung-<Version>.zip, die neue aus dem Quelltext.
Eingespielt wird mit dem WordPress-Upgrader wie beim Hochladen eines ZIPs („Aktuelle Version ersetzen“).
"""
import os, sys, shutil, subprocess, tempfile, time
HIER = os.path.dirname(os.path.abspath(__file__)); ALT = sys.argv.pop(2)
# Hilfsfunktionen (Anmelden, Zustimmen, Token, MCP) aus dem großen Test übernehmen.
src = open(HIER + '/test-anbindung.py', encoding='utf-8').read(); exec(src[:src.index('# Ausgeschaltet nach dem Aktivieren')])
tmp = tempfile.mkdtemp(); neu_zip = shutil.make_archive(tmp + '/neu', 'zip', HIER + '/..', '1ab-anbindung')

def einspielen(zipdatei):
    r = php('require_once ABSPATH."wp-admin/includes/admin.php";require_once ABSPATH."wp-admin/includes/class-wp-upgrader.php";'
            '$u=new Plugin_Upgrader(new Automatic_Upgrader_Skin());$r=$u->install("' + zipdatei + '",array("overwrite_package"=>true));echo "ERGEBNIS:".var_export($r,true);')
    time.sleep(3)  # OPcache des Testservers prüft die Dateien nur alle 2 Sekunden
    t('eingespielt: ' + os.path.basename(zipdatei), 'ERGEBNIS:true' in r, r)

def verbinde():
    v, c = pk(); q = anfrage(c, client_id=client, scope=None); f = felder(zust(q)[2])
    f.update(umfang='lesen entwurf', antwort='ja', ab_anb_pw='test-passwort-1')
    s, h, b = rq(adm, B + '/wp-admin/admin-post.php', f); a = dict(up.parse_qsl(up.urlparse(h.get('Location', '')).query))
    if 'code' not in a: return None
    s, T, h = tausch(a['code'], v, client_id=client); return T if s == 200 else None

einspielen(os.path.abspath(HIER + '/../1ab-anbindung-%s.zip' % ALT))
# aufsetzen.sh hat schon die neue Version aktiviert: Tabellen wegwerfen und von der alten Version neu anlegen lassen.
php('require_once ABSPATH."wp-admin/includes/plugin.php";deactivate_plugins("1ab-anbindung/1ab-anbindung.php");global $wpdb;'
    'foreach(array("zugang","protokoll","bild","aenderung") as $n)$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}ab_anb_$n");delete_option("ab_anb_schema");')
php('require_once ABSPATH."wp-admin/includes/plugin.php";activate_plugin("1ab-anbindung/1ab-anbindung.php");')
def hat(tabelle, spalte):
    return php('global $wpdb;$wpdb->suppress_errors(true);echo false===$wpdb->query("SELECT ' + spalte + ' FROM {$wpdb->prefix}ab_anb_' + tabelle + ' LIMIT 0")?"nein":"ja";') == 'ja'
t('Ausgangslage: alte Tabellen', not hat('aenderung', 'vorher') and (ALT >= '0.4.2' or not hat('bild', 'medium')) and (ALT >= '0.4' or not hat('zugang', 'name')))
schalter('an'); client = php('echo get_option("ab_anb_client");'); vorher = verbinde(); t('vorher verbunden', vorher)
ruhend = verbinde(); t('zweite Verbindung', ruhend)  # wird erst nach dem Update wieder benutzt
einspielen(neu_zip)
t('Plugin noch aktiv und eingeschaltet', php('echo (int)in_array("1ab-anbindung/1ab-anbindung.php",(array)get_option("active_plugins")),get_option("ab_anb_an");') == '11')
t('alter Zugriff geht weiter', rpc(vorher['access_token'], 'ping')[0] == 200)
s, T = erneuere(vorher['refresh_token'], client_id=client); t('erneuern nach Update', s == 200, T)
t('neuer Zugriff', s == 200 and rpc(T['access_token'], 'ping')[0] == 200)
s2, T2 = erneuere(ruhend['refresh_token'], client_id=client); t('ruhende Verbindung erneuert', s2 == 200, T2)
N = verbinde(); t('neu verbinden ohne Aus/Ein', N)
P = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
r = ruf(T['access_token'], 'medien_hochladen', daten=P, alt='a', quelle='q'); t('Upload nach Update (neue Tabelle)', r[0] == 'ok' and r[1]['wartet_auf_freigabe'], r)
# Schreiben erlauben: die alte Verbindung bekommt die neuen Werkzeuge, ohne neu zu verbinden.
def namen(tok): return [x['name'] for x in rpc(tok, 'tools/list')[1]['result']['tools']]
t('ohne Erlaubnis kein Veröffentlichen', 'inhalt_speichern' not in namen(T['access_token']) and ruf(T['access_token'], 'inhalt_speichern', typ='page', titel='x')[0] == 'RPC')
def pw_form(passwort, fam='alle'):
    b = rq(adm, B + '/wp-admin/options-general.php?page=1ab-anbindung')[2]; n = re.search(r'id="ab-anb-pw".*?name="_wpnonce" value="(\w+)"', b, re.S).group(1)
    return rq(adm, B + '/wp-admin/admin-post.php', dict(action='ab_anb_schalter', was='verwalten_an', _wpnonce=n, ab_anb_pw=passwort, familie=fam))[1].get('Location', '')
t('falsches Passwort gibt nichts frei', 'passwort' in pw_form('falsch') and 'inhalt_speichern' not in namen(T['access_token']))
t('erlaubt', 'info=verwalten' in pw_form('test-passwort-1'))
t('alte Verbindung darf jetzt', 'inhalt_speichern' in namen(T['access_token']) and ruf(T['access_token'], 'inhalt_speichern', typ='page', titel='Nach Update', status='veroeffentlicht')[0] == 'ok')
s3, T3 = erneuere(T['refresh_token'], client_id=client); t('nach Erneuern weiter erlaubt, Umfang unverändert', s3 == 200 and T3['scope'] == 'lesen entwurf' and 'inhalt_speichern' in namen(T3['access_token']), T3)
print('%d bestanden, %d fehlgeschlagen' % (ok, bad)); sys.exit(1 if bad else 0)

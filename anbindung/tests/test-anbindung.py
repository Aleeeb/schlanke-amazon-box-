#!/usr/bin/env python3
"""Prüft 1AB Anbindung gegen das lokale Test-WordPress (aufsetzen.sh). Aufruf: test-anbindung.py <WordPress-Ordner>"""
import base64, hashlib, http.cookiejar, json, os, re, secrets, subprocess, sys, time, concurrent.futures as cf
import urllib.parse as up, urllib.request as ur, urllib.error as ue
WP = sys.argv[1]; B = 'http://127.0.0.1:8099'; IDS = json.load(open(WP + '/ids.json'))
CB = 'https://claude.ai/api/mcp/auth_callback'; CID = 'https://claude.ai/oauth/test-client'; MCP = B + '/wp-json/1ab-anbindung/v1/mcp'; TOK = B + '/wp-json/1ab-anbindung/v1/token'
ok = bad = 0
def t(name, c, extra=''):
    global ok, bad
    if c: ok += 1
    else: bad += 1; print('FEHLER', name, str(extra)[:400])
class NoR(ur.HTTPRedirectHandler):
    def redirect_request(self, *a): return None
def opener(): return ur.build_opener(ur.ProxyHandler({}), NoR(), ur.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def rq(o, url, data=None, h={}, m=None):
    if isinstance(data, dict): data = up.urlencode(data).encode()
    try: r = o.open(ur.Request(url, data, h, method=m), timeout=60)
    except ue.HTTPError as e: r = e
    return r.status if hasattr(r, 'status') else r.code, r.headers, r.read().decode('utf8', 'replace')
def php(code):
    return subprocess.run(['php', '-r', '$_SERVER["HTTP_HOST"]="127.0.0.1:8099";require "wp-load.php";' + code], cwd=WP, capture_output=True, text=True).stdout
def login(u, p):
    o = opener(); rq(o, B + '/wp-login.php'); s, h, b = rq(o, B + '/wp-login.php', {'log': u, 'pwd': p, 'wp-submit': '1', 'testcookie': '1'}); return o, s
anon = opener(); adm, s = login('admin', 'test-passwort-1'); t('Admin angemeldet', s == 302, s); red, s = login('redak', 'test-passwort-2'); t('Redakteur angemeldet', s == 302, s)
def schalter(was, **x):
    s, h, b = rq(adm, B + '/wp-admin/options-general.php?page=1ab-anbindung'); n = re.search(r'name="_wpnonce" value="(\w+)"', b).group(1)
    return rq(adm, B + '/wp-admin/admin-post.php', dict(action='ab_anb_schalter', was=was, _wpnonce=n, **x))
def pk():
    v = secrets.token_urlsafe(48); return v, base64.urlsafe_b64encode(hashlib.sha256(v.encode()).digest()).decode().rstrip('=')
def anfrage(ch, **x):
    q = dict(response_type='code', client_id=CID, redirect_uri=CB, code_challenge=ch, code_challenge_method='S256', state='st a&t', resource=MCP); q.update(x); return {k: v for k, v in q.items() if v is not None}
def zust(q, o=None): return rq(o or adm, B + '/wp-admin/admin-post.php?' + up.urlencode(q))
def felder(b): 
    import html; return {k: html.unescape(v) for k, v in re.findall(r'<input type="hidden"[^>]*name="([^"]+)" value="([^"]*)"', b)}
def code(umfang='lesen entwurf'):
    v, c = pk(); s, h, b = zust(anfrage(c)); f = felder(b); f.update(umfang=umfang, antwort='ja')
    s, h, b = rq(adm, B + '/wp-admin/admin-post.php', f); return v, dict(up.parse_qsl(up.urlparse(h.get('Location', '')).query)), h.get('Location', '')
def tausch(c, v, **x):
    d = dict(grant_type='authorization_code', code=c, code_verifier=v, client_id=CID, redirect_uri=CB, resource=MCP); d.update(x); s, h, b = rq(opener(), TOK, d); return s, json.loads(b), h
def erneuere(r, **x):
    d = dict(grant_type='refresh_token', refresh_token=r, client_id=CID); d.update(x); s, h, b = rq(opener(), TOK, d); return s, json.loads(b)
def rpc(tok, method, params=None, id=1, h={}, roh=None):
    m = {'jsonrpc': '2.0', 'method': method}
    if id is not None: m['id'] = id
    if params is not None: m['params'] = params
    hd = {'Content-Type': 'application/json', 'Accept': 'application/json, text/event-stream'}
    if tok: hd['Authorization'] = 'Bearer ' + tok
    hd.update(h); s, hh, b = rq(opener(), MCP, roh if roh is not None else json.dumps(m).encode(), hd)
    return s, (json.loads(b) if b.strip() else None), hh
def ruf(tok, name, **a):
    s, d, h = rpc(tok, 'tools/call', {'name': name, 'arguments': a})
    if 'error' in d: return 'RPC', d['error']['message']
    r = d['result']; return ('FEHLER', r['content'][0]['text']) if r['isError'] else ('ok', json.loads(r['content'][0]['text']))

# Ausgeschaltet nach dem Aktivieren
t('aus: MCP 404', rpc(None, 'initialize')[0] == 404); r0 = rq(anon, B + '/.well-known/oauth-authorization-server'); t('aus: keine Metadaten', r0[0] != 200 and 'issuer' not in r0[2], (r0[0], r0[2]))
t('aus: Token 503', tausch('x', 'y')[0] == 503); t('aus: Zustimmung 403', zust(anfrage(pk()[1]))[0] == 403); t('aus: kein Konto', php('echo (int)get_option("ab_anb_konto");') == '0')
# Besucher: nichts geladen, keine zusätzliche Abfrage
q1 = [rq(opener(), B + '/?zaehl=1')[2] for _ in range(3)][-1]; php('require_once ABSPATH."wp-admin/includes/plugin.php";deactivate_plugins("1ab-anbindung/1ab-anbindung.php");')
q0 = [rq(opener(), B + '/?zaehl=1')[2] for _ in range(3)][-1]; php('require_once ABSPATH."wp-admin/includes/plugin.php";activate_plugin("1ab-anbindung/1ab-anbindung.php");')
n1, n0 = [re.search(r'<!--Q(\d+)-->', x).group(1) for x in (q1, q0)]
t('Besucher: gleich viele Abfragen', n1 == n0, (n1, n0)); t('Besucher: nur Hauptdatei', re.findall(r'<!--F(.*?)-->', q1) == ['1ab-anbindung.php'], re.findall(r'<!--F(.*?)-->', q1))
strip = lambda x: re.sub(r'<!--[QF].*?-->', '', x); t('Besucher: Seite unverändert', strip(q1) == strip(q0)); print('Abfragen mit/ohne Plugin:', n1, n0)
# Einschalten
s, h, b = rq(adm, B + '/wp-admin/admin-post.php', {'action': 'ab_anb_schalter', 'was': 'an'}); t('Einschalten ohne Prüfzahl abgelehnt', s == 403, s)
s, h, b = rq(red, B + '/wp-admin/admin-post.php', {'action': 'ab_anb_schalter', 'was': 'an'}); t('Redakteur darf nicht schalten', s == 403, s)
s, h, b = schalter('an'); t('eingeschaltet', 'info=an' in h.get('Location', ''), h.get('Location'))
t('Optionen nicht automatisch geladen', php('$a=wp_load_alloptions();echo count(preg_grep("~^ab_anb~",array_keys($a)));') == '0')
caps = php('$u=get_userdata((int)get_option("ab_anb_konto"));$c=array_keys(array_filter($u->allcaps));sort($c);echo implode(",",$c);'); t('Konto-Rechte', caps == 'ab_claude,edit_pages,edit_posts,read', caps)
kn = php('$i=(int)get_option("ab_anb_konto");wp_set_password("bekannt-123",$i);echo get_userdata($i)->user_login;'); t('Konto kann sich nicht anmelden', login(kn, 'bekannt-123')[1] == 200)
t('Konto ohne Anwendungspasswort', php('var_export(wp_is_application_passwords_available_for_user((int)get_option("ab_anb_konto")));') == 'false')
# Metadaten
s, h, b = rpc(None, 'initialize'); www = b and h.get('WWW-Authenticate') or ''; s, d, h = rpc(None, 'initialize'); www = h.get('WWW-Authenticate', ''); t('401 mit Hinweis', s == 401 and 'resource_metadata="' in www, www)
s, h, b = rq(anon, re.search('resource_metadata="([^"]+)"', www).group(1)); d = json.loads(b); t('Ressource', d['resource'] == MCP and d['authorization_servers'] == [B], d)
s, h, b = rq(anon, B + '/.well-known/oauth-authorization-server'); as_ = json.loads(b)
t('Server-Metadaten', as_['issuer'] == B and as_['code_challenge_methods_supported'] == ['S256'] and as_['client_id_metadata_document_supported'] and 'none' in as_['token_endpoint_auth_methods_supported'] and 'no-store' in h['Cache-Control'], as_)
# Zustimmung
v, c = pk(); s, h, b = zust(anfrage(c), opener()); loc = h.get('Location', ''); t('unangemeldet zur Anmeldung', s == 302 and '/wp-login.php?redirect_to=' in loc, (s, loc))
ziel = up.parse_qs(up.urlparse(loc).query)['redirect_to'][0]; t('Anfrage bleibt erhalten', dict(up.parse_qsl(up.urlparse(ziel).query))['state'] == 'st a&t', ziel)
t('Redakteur darf nicht zustimmen', zust(anfrage(c), red)[0] == 403)
s, h, b = zust(anfrage(c)); t('Seite geschützt', s == 200 and h['X-Frame-Options'] == 'DENY' and "frame-ancestors 'none'" in h['Content-Security-Policy'], h)
for n, x in {'fremder Client': {'client_id': 'https://evil.example/c'}, 'Client-Trick @': {'client_id': 'https://claude.ai@evil.example/c'}, 'Client-Trick Host': {'client_id': 'https://claude.ai.evil.example/c'}, 'Client http': {'client_id': 'http://claude.ai/c'}, 'fremder Rücksprung': {'redirect_uri': 'https://evil.example/'}, 'Rücksprung mit Zusatz': {'redirect_uri': CB + '?x=1'}, 'Rücksprung localhost': {'redirect_uri': 'http://localhost:3118/callback'}, 'PKCE plain': {'code_challenge_method': 'plain'}, 'ohne PKCE': {'code_challenge': None}, 'fremde Ressource': {'resource': 'https://evil.example/mcp'}, 'ohne Ressource': {'resource': None}, 'token statt code': {'response_type': 'token'}}.items():
    for o in (adm, opener()):
        s, h, b = zust(anfrage(c, **x), o); t('abgelehnt: ' + n, s == 400 and not h.get('Location'), (s, h.get('Location')))
s, h, b = zust(anfrage(c, state='"><script>x</script>')); t('kein XSS', '<script>' not in b)
f = felder(zust(anfrage(c))[2]); g = dict(f, antwort='ja', umfang='lesen', code_challenge=pk()[1]); t('Prüfzahl an Anfrage gebunden', rq(adm, B + '/wp-admin/admin-post.php', g)[0] == 403)
g = dict(f, antwort='ja'); g.pop('ab_anb_nonce'); t('CSRF abgelehnt', rq(adm, B + '/wp-admin/admin-post.php', g)[0] == 403)
s, h, b = rq(adm, B + '/wp-admin/admin-post.php', dict(f, antwort='nein')); t('Abbrechen', 'error=access_denied' in h['Location'] and h['Location'].startswith(CB + '?'), h['Location'])
# Token
v, q, loc = code(); t('Code', loc.startswith(CB + '?') and q['state'] == 'st a&t' and q['iss'] == B, loc)
t('falscher Prüfwert', tausch(q['code'], pk()[0])[1] == {'error': 'invalid_grant'}); t('danach Code verbraucht', tausch(q['code'], v)[1] == {'error': 'invalid_grant'})
v, q, _ = code(); t('falscher Client', tausch(q['code'], v, client_id='https://claude.ai/anders')[0] == 400); t('falscher Rücksprung', tausch(q['code'], v, redirect_uri=CB + '/')[0] == 400)
v, q, _ = code(); s, h, b = rq(opener(), TOK + '?' + up.urlencode(dict(grant_type='authorization_code', code=q['code'], code_verifier=v, client_id=CID, redirect_uri=CB)), b''); t('Werte aus der Adresse zählen nicht', s == 400, b)
s, T, h = tausch(q['code'], v); t('Token', s == 200 and T['token_type'] == 'Bearer' and T['expires_in'] == 3600 and T['scope'] == 'lesen entwurf' and 'no-store' in h['Cache-Control'], T)
db = php('global $wpdb;echo json_encode($wpdb->get_results("SELECT * FROM {$wpdb->prefix}ab_anb_zugang"));'); t('nur Prüfsummen gespeichert', T['access_token'] not in db and T['refresh_token'] not in db and hashlib.sha256(T['access_token'].encode()).hexdigest() in db)
A = T['access_token']; t('MCP geht', rpc(A, 'ping')[1]['result'] == {}); t('Erneuerungs-Schlüssel ist kein Zugriff', rpc(T['refresh_token'], 'ping')[0] == 401)
t('Code zweimal: abgelehnt', tausch(q['code'], v)[0] == 400); t('Code zweimal: Verbindung gelöscht', rpc(A, 'ping')[0] == 401)
def neu(u='lesen entwurf'): v, q, _ = code(u); return tausch(q['code'], v)[1]
T = neu(); s, T2 = erneuere(T['refresh_token']); t('Erneuern', s == 200 and T2['refresh_token'] != T['refresh_token'], T2); t('sofort doppelt: nur abgelehnt', erneuere(T['refresh_token'])[0] == 400 and rpc(T2['access_token'], 'ping')[0] == 200)
php('global $wpdb;$wpdb->query("UPDATE {$wpdb->prefix}ab_anb_zugang SET benutzt=benutzt-60 WHERE benutzt>0");'); t('später doppelt: Verbindung weg', erneuere(T['refresh_token'])[0] == 400 and rpc(T2['access_token'], 'ping')[0] == 401)
v, q, _ = code()
with cf.ThreadPoolExecutor(8) as ex: r = list(ex.map(lambda _: tausch(q['code'], v)[0], range(8)))
t('gleichzeitig höchstens einmal', r.count(200) <= 1, r)
T = neu(); php('global $wpdb;$wpdb->query("UPDATE {$wpdb->prefix}ab_anb_zugang SET ablauf=1 WHERE art=\'zugriff\'");'); t('abgelaufen', rpc(T['access_token'], 'ping')[0] == 401); t('erneuerbar', erneuere(T['refresh_token'])[0] == 200)
T = neu(); php('get_userdata(1)->set_role("editor");'); t('Admin herabgestuft: Zugang weg', rpc(T['access_token'], 'ping')[0] == 401 and erneuere(T['refresh_token'])[0] == 400); php('get_userdata(1)->set_role("administrator");')
# Protokoll MCP
A = neu()['access_token']
d = rpc(A, 'initialize', {'protocolVersion': '2025-06-18', 'capabilities': {}, 'clientInfo': {'name': 'x', 'version': '1'}})[1]['result']; t('initialize', d['protocolVersion'] == '2025-06-18' and d['capabilities'] == {'tools': {}}, d)
t('unbekannte Version', rpc(A, 'initialize', {'protocolVersion': '1999'})[1]['result']['protocolVersion'] == '2025-11-25'); s, d, h = rpc(A, 'notifications/initialized', id=None); t('Benachrichtigung 202 leer', s == 202 and d is None, (s, d))
t('unbekannte Methode', rpc(A, 'x/y')[1]['error']['code'] == -32601); t('falsche Kopfzeile', rpc(A, 'ping', h={'MCP-Protocol-Version': 'x'})[0] == 400); t('fremder Origin', rpc(A, 'ping', h={'Origin': 'https://evil.example'})[0] == 403)
t('Stapel abgelehnt', rpc(A, '', roh=b'[{"jsonrpc":"2.0","id":1,"method":"ping"}]')[0] == 400); t('kaputtes JSON', rpc(A, '', roh=b'{')[0] == 400); t('GET 405', rq(opener(), MCP, h={'Authorization': 'Bearer ' + A})[0] == 405)
t('Schlüssel in der Adresse zählt nicht', rq(opener(), MCP + '?access_token=' + A, b'{}', {'Content-Type': 'application/json'})[0] == 401)
W = [x['name'] for x in rpc(A, 'tools/list')[1]['result']['tools']]; t('Werkzeuge', W == ['zustand', 'inhalte_suchen', 'inhalt_lesen', 'medien_suchen', 'menues_lesen', 'entwurf_anlegen', 'entwurf_aendern'], W)
L = neu('lesen')['access_token']; t('nur lesen: Liste', len(rpc(L, 'tools/list')[1]['result']['tools']) == 5); t('nur lesen: kein Schreiben', ruf(L, 'entwurf_anlegen', typ='page', titel='x')[0] == 'RPC')
# Lesen
d = ruf(A, 'zustand'); t('zustand', d[0] == 'ok' and d[1]['wordpress'], d); d = ruf(A, 'inhalte_suchen'); ids = [x['id'] for x in d[1]['ergebnisse']]
t('Liste ohne Geheimes', IDS['pub'] in ids and not {IDS['priv'], IDS['entw'], IDS['pw']} & set(ids), ids)
t('Entwurfsliste ohne fremde', ruf(A, 'inhalte_suchen', status='entwurf')[1]['ergebnisse'] == []); t('Suche findet Geheimes nicht', ruf(A, 'inhalte_suchen', suche='GEHEIM')[1]['ergebnisse'] == [])
for k in ('priv', 'entw', 'pw'): t('nicht lesbar: ' + k, ruf(A, 'inhalt_lesen', id=IDS[k])[0] == 'FEHLER'); t('nicht kopierbar: ' + k, ruf(A, 'entwurf_anlegen', typ='page', titel='k', kopie_von=IDS[k])[0] == 'FEHLER')
d = ruf(A, 'inhalt_lesen', id=IDS['lang'])[1]; t('Stück', d['weiter_ab'] == 40000 and len(d['inhalt']) == 40000 and ruf(A, 'inhalt_lesen', id=IDS['lang'], ab=80000)[1]['weiter_ab'] is None)
t('Menüs/Medien', ruf(A, 'menues_lesen')[0] == 'ok' and ruf(A, 'medien_suchen')[0] == 'ok')
# Entwürfe
s, d = ruf(A, 'entwurf_anlegen', typ='page', titel="Neu 'x' \\ y", inhalt='<p>Eins "zwei" \\ drei</p>'); t('Entwurf', s == 'ok' and d['status'] == 'draft' and 'hinweis' not in d, d); E = d
g = ruf(A, 'inhalt_lesen', id=E['id'])[1]; t('Text unverändert', g['titel'] == "Neu 'x' \\ y" and g['inhalt'] == '<p>Eins "zwei" \\ drei</p>' and g['stand'] == E['stand'], g)
s, d = ruf(A, 'entwurf_aendern', id=E['id'], stand=E['stand'], suchen='Eins', ersetzen='Vier'); t('ändern', s == 'ok' and 'Vier' in ruf(A, 'inhalt_lesen', id=E['id'])[1]['inhalt'], d); t('alter Stand abgelehnt', ruf(A, 'entwurf_aendern', id=E['id'], stand=E['stand'], titel='z')[0] == 'FEHLER')
t('Status-Feld gibt es nicht', ruf(A, 'entwurf_anlegen', typ='page', titel='x', status='publish')[0] == 'RPC'); t('anderer Typ', ruf(A, 'entwurf_anlegen', typ='wp_template', titel='x')[0] == 'RPC')
s, d = ruf(A, 'entwurf_anlegen', typ='page', titel='boese', inhalt='<p onclick="x()">a</p><script>alert(1)</script>'); c = ruf(A, 'inhalt_lesen', id=d['id'])[1]['inhalt']; t('Skript entfernt + Hinweis', '<script' not in c and 'onclick' not in c and 'hinweis' in d, c)
s, d = ruf(A, 'entwurf_anlegen', typ='page', titel='Kopie', kopie_von=IDS['pub']); t('Kopie', s == 'ok' and 'hinweis' in d, d)
for k in ('pub', 'entw'): t('fremdes nicht änderbar: ' + k, ruf(A, 'entwurf_aendern', id=IDS[k], stand='x', titel='h')[0] == 'FEHLER')
st = d['stand']; php('wp_update_post(array("ID"=>%d,"post_status"=>"publish"));' % d['id']); t('nach Veröffentlichung nicht mehr änderbar', ruf(A, 'entwurf_aendern', id=d['id'], stand=st, titel='h')[0] == 'FEHLER')
t('Original unberührt', php('echo get_post(%d)->post_content;' % IDS['pub']) == 'Hallo <style>p{}</style> Welt ä')
# Aufgewertetes Konto, Protokoll, Grenze, Sperre
php('get_userdata((int)get_option("ab_anb_konto"))->add_role("administrator");'); t('aufgewertetes Konto wird nicht benutzt', ruf(A, 'zustand')[0] == 'FEHLER'); php('get_userdata((int)get_option("ab_anb_konto"))->set_role("ab_claude");')
log = php('global $wpdb;echo json_encode($wpdb->get_results("SELECT * FROM {$wpdb->prefix}ab_anb_protokoll"));'); t('Protokoll ohne Inhalte/Schlüssel', 'entwurf_anlegen' in log and A not in log and 'alert(1)' not in log)
s, h, b = rq(adm, B + '/wp-admin/options-general.php?page=1ab-anbindung'); t('Einstellungsseite', s == 200 and 'Trennen' in b and 'entwurf_anlegen' in b)
r = [ruf(A, 'zustand')[0] for _ in range(65)]; t('Grenze je Minute', r[-1] == 'FEHLER')
t('andere REST-Wege bleiben zu', rq(opener(), B + '/wp-json/wp/v2/pages?status=draft', h={'Authorization': 'Bearer ' + A})[0] in (400, 401))
schalter('aus'); t('Sperre sofort', rpc(A, 'ping')[0] == 404); schalter('an'); t('nach Sperre alter Zugang tot', rpc(A, 'ping')[0] == 401)
php('require_once ABSPATH."wp-admin/includes/plugin.php";deactivate_plugins("1ab-anbindung/1ab-anbindung.php");activate_plugin("1ab-anbindung/1ab-anbindung.php");'); t('nach Neu-Aktivieren aus', rpc(None, 'ping')[0] == 404)
lg = open(WP + '/wp-content/debug.log').read() if os.path.exists(WP + '/wp-content/debug.log') else ''; m = [l for l in lg.splitlines() if '1ab-anbindung' in l]; t('keine PHP-Meldungen aus dem Plugin', not m, m[:3])
print('%d bestanden, %d fehlgeschlagen' % (ok, bad)); sys.exit(1 if bad else 0)

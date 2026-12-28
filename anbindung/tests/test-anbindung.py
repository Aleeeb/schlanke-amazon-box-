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
    v, c = pk(); s, h, b = zust(anfrage(c)); f = felder(b); f.update(umfang=umfang, antwort='ja', ab_anb_pw='test-passwort-1')
    s, h, b = rq(adm, B + '/wp-admin/admin-post.php', f); return v, dict(up.parse_qsl(up.urlparse(h.get('Location', '')).query)), h.get('Location', '')
def tausch(c, v, **x):
    php('delete_transient("ab_anb_tok");')
    d = dict(grant_type='authorization_code', code=c, code_verifier=v, client_id=CID, redirect_uri=CB, resource=MCP); d.update(x); s, h, b = rq(opener(), TOK, d); return s, json.loads(b), h
def erneuere(r, **x):
    php('delete_transient("ab_anb_tok");')
    d = dict(grant_type='refresh_token', refresh_token=r, client_id=CID); d.update(x); s, h, b = rq(opener(), TOK, d); return s, json.loads(b)
def rpc(tok, method, params=None, id=1, h={}, roh=None):
    m = {'jsonrpc': '2.0', 'method': method}
    if id is not None: m['id'] = id
    if params is not None: m['params'] = params
    hd = {'Content-Type': 'application/json', 'Accept': 'application/json, text/event-stream'}
    if tok: hd['Authorization'] = 'Bearer ' + tok
    hd.update(h); s, hh, b = rq(opener(), MCP, roh if roh is not None else json.dumps(m).encode(), hd)
    return s, (json.loads(b) if b.strip() else None), hh
BREMSE = [False]
def ruf(tok, werkzeug, **a):
    if not BREMSE[0]: php('global $wpdb;$wpdb->query("UPDATE {$wpdb->prefix}ab_anb_protokoll SET zeit=zeit-4000");')
    s, d, h = rpc(tok, 'tools/call', {'name': werkzeug, 'arguments': a})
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
# Standard: nur eigene Kennung
t('fremde claude.ai-Kennung standardmäßig abgelehnt', rq(adm, B + '/wp-admin/admin-post.php?' + up.urlencode(dict(response_type='code', client_id=CID, redirect_uri=CB, code_challenge='a'*43, code_challenge_method='S256', resource=MCP)))[0] == 400)
def reg(uri):
    s, h, b = rq(opener(), B + '/wp-json/1ab-anbindung/v1/register', json.dumps({'redirect_uris': [uri], 'client_name': 'x'}).encode(), {'Content-Type': 'application/json'}); return s, json.loads(b)
GR = 'https://chatgpt.com/connector_platform_oauth_redirect'
for n, cb in (('Claude', CB), ('ChatGPT', GR)):
    s, j = reg(cb); t(n + ': Registrierung', s == 201, (s, j))
t('Registrierung fremde Adresse', reg('https://evil.example/cb')[0] == 400)
EIGEN = reg(CB)[1]['client_id']
def verbinde(cb, name, pw='test-passwort-1'):
    v, c = pk(); f = felder(zust(anfrage(c, client_id=EIGEN, redirect_uri=cb))[2]); f.update(umfang='lesen', antwort='ja', ab_anb_pw=pw, ab_anb_name=name)
    s, h, b = rq(adm, B + '/wp-admin/admin-post.php', f); loc = h.get('Location', ''); return s, v, dict(up.parse_qsl(up.urlparse(loc).query)), loc
t('falsches Passwort', verbinde(CB, 'x', 'falsch')[0] == 403)
VERB = []
for n, cb in (('Claude Konto A', CB), ('Claude Konto B', CB), ('ChatGPT', GR)):
    s, v, q, loc = verbinde(cb, n); t(n + ': Rücksprung', loc.startswith(cb + '?') and q.get('iss') == B, (s, loc))
    s, T, h = tausch(q['code'], v, client_id=EIGEN, redirect_uri=cb); t(n + ': Token', s == 200, T); VERB.append(T)
t('alle drei gleichzeitig', all(rpc(x['access_token'], 'ping')[0] == 200 for x in VERB))
t('ChatGPT mit Origin', rpc(VERB[2]['access_token'], 'ping', h={'Origin': 'https://chatgpt.com'})[0] == 200)
t('ChatGPT erneuern', erneuere(VERB[2]['refresh_token'], client_id=EIGEN)[0] == 200)
s, v, q, loc = verbinde(GR, 'z'); t('Code an Rücksprung gebunden', tausch(q['code'], v, client_id=EIGEN, redirect_uri=CB)[0] == 400)
schalter('offen_an'); php('delete_transient("ab_anb_tok");')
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
f = felder(zust(anfrage(c))[2]); g = dict(f, antwort='ja', ab_anb_pw='test-passwort-1', umfang='lesen', code_challenge=pk()[1]); t('Prüfzahl an Anfrage gebunden', rq(adm, B + '/wp-admin/admin-post.php', g)[0] == 403)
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
W = [x['name'] for x in rpc(A, 'tools/list')[1]['result']['tools']]; t('Werkzeuge', set(W) >= {'zustand', 'inhalte_suchen', 'inhalt_lesen', 'medien_suchen', 'menues_lesen', 'entwurf_anlegen', 'entwurf_aendern', 'medien_hochladen'}, W)
L = neu('lesen')['access_token']; t('nur lesen: Liste', len(rpc(L, 'tools/list')[1]['result']['tools']) >= 5); t('nur lesen: kein Upload', ruf(L, 'medien_hochladen', daten='x', alt='a', quelle='q')[0] == 'RPC'); t('nur lesen: kein Schreiben', ruf(L, 'entwurf_anlegen', typ='page', titel='x')[0] == 'RPC')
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
# Bilder: erst nach Freigabe öffentlich
import base64 as b64
PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
zahl = lambda: int(php('echo (int)wp_count_posts("attachment")->inherit;'))
W0 = neu()['access_token']; n0 = zahl()
def bild(): return ruf(W0, 'medien_hochladen', daten=PNG, alt='Ein Punkt', quelle='Test, CC0', dateiname='punkt')
s, d = bild(); t('Upload wartet', s == 'ok' and d['wartet_auf_freigabe'] and 'wp-content/uploads' not in d['adresse'] and zahl() == n0, (s, d))
s1, h1, b1 = rq(opener(), d['adresse']); t('Besucher sieht wartendes Bild nicht', s1 == 404, s1)
s1, h1, b1 = rq(adm, d['adresse']); t('Admin sieht Vorschau', s1 == 200 and h1['Content-Type'] == 'image/png', s1)
e = ruf(W0, 'entwurf_anlegen', typ='post', titel='Mit Bild', inhalt=d['html'])[1]; t('Entwurf veröffentlicht nichts', zahl() == n0)
php('wp_set_current_user(1);wp_publish_post(%d);' % e['id']); c = php('echo get_post(%d)->post_content;' % e['id'])
t('Veröffentlichen gibt frei', zahl() == n0 + 1 and 'ab_anb_bild' not in c and 'wp-content/uploads' in c and 'wartet' not in c, c)
s1, h1, b1 = rq(opener(), d['adresse']); t('alte Adresse leitet weiter', s1 == 302 and 'wp-content/uploads' in h1.get('Location', ''), s1)
s, d2 = bild(); k = d2['adresse'].split('b=')[1]; schalter('bild_ja', familie=k); t('Knopf Freigeben', zahl() == n0 + 2)
s, d3 = bild(); k = d3['adresse'].split('b=')[1]
s1, h1, b1 = rq(adm, B + '/wp-admin/options-general.php?page=1ab-anbindung'); t('Liste wartender Bilder', k in b1)
schalter('bild_nein', familie=k); t('Knopf Verwerfen', zahl() == n0 + 2 and rq(adm, d3['adresse'])[0] == 404)
# Versteckte Adressen geben nichts frei
s, d4 = bild(); n1 = zahl()
h = ruf(W0, 'entwurf_anlegen', typ='post', titel='Versteckt', inhalt='<!-- ' + d4['adresse'] + ' --><a href="' + d4['adresse'] + '">x</a><img hidden src="' + d4['adresse'] + '">')[1]
php('wp_set_current_user(1);wp_publish_post(%d);' % h['id']); t('versteckt: nichts freigegeben', zahl() == n1)
h = ruf(W0, 'entwurf_anlegen', typ='post', titel='Ohne Recht', inhalt=d4['html'])[1]; php('wp_publish_post(%d);' % h['id']); t('ohne Upload-Recht: nichts freigegeben', zahl() == n1)
r = ruf(W0, 'entwurf_anlegen', typ='page', titel='Trick', inhalt='<iframe title=\' src="https://www.youtube-nocookie.com/embed/AAAAAAAA"\' src="https://evil.example"></iframe>')
t('iFrame-Trick abgelehnt', r[0] == 'FEHLER', r)
x = php('require_once ABSPATH."wp-admin/includes/admin.php";require_once WP_PLUGIN_DIR."/1ab-anbindung/inc/updater.php";set_transient("ab_anb_update_json",array("version"=>"9","zip"=>"https://github.com/Aleeeb/x.zip"),600);'
        '$r=apply_filters("upgrader_pre_download",false,"https://github.com/Aleeeb/x.zip",null,array("plugin"=>"1ab-anbindung/1ab-anbindung.php"));echo is_wp_error($r)?$r->get_error_code():"durch";')
t('Update ohne Prüfsumme abgelehnt', x.endswith('ab_anb_summe'), x)
# Zustimmungstext
cg = zust(anfrage(pk()[1], client_id=EIGEN, redirect_uri=GR))[2]; t('Zustimmung nennt ChatGPT und Upload', 'ChatGPT mit' in cg and 'Bilder hochladen' in cg and 'Claude' not in cg)
# Fremde Fehlversuche sperren keine echte Verbindung aus
R0 = neu()['refresh_token']; [rq(opener(), TOK, {'grant_type': 'refresh_token', 'refresh_token': 'x' * 43, 'client_id': CID}) for _ in range(35)]
s1, h1, b1 = rq(opener(), TOK, {'grant_type': 'refresh_token', 'refresh_token': R0, 'client_id': CID}); t('echte Erneuerung trotz Fehlversuchen', s1 == 200, b1)
# Aufgewertetes Konto, Protokoll, Grenze, Sperre
php('get_userdata((int)get_option("ab_anb_konto"))->add_role("administrator");'); t('aufgewertetes Konto wird nicht benutzt', ruf(A, 'zustand')[0] == 'FEHLER'); php('get_userdata((int)get_option("ab_anb_konto"))->set_role("ab_claude");')
log = php('global $wpdb;echo json_encode($wpdb->get_results("SELECT * FROM {$wpdb->prefix}ab_anb_protokoll"));'); t('Protokoll ohne Inhalte/Schlüssel', 'entwurf_anlegen' in log and A not in log and 'alert(1)' not in log)
s, h, b = rq(adm, B + '/wp-admin/options-general.php?page=1ab-anbindung'); t('Einstellungsseite', s == 200 and 'Trennen' in b and 'entwurf_anlegen' in b)
BREMSE[0]=True; r = [ruf(A, 'zustand')[0] for _ in range(65)]; t('Grenze je Minute', r[-1] == 'FEHLER', r); print('erlaubt je Verbindung und Minute:', r.count('ok')); BREMSE[0]=False
t('andere REST-Wege bleiben zu', rq(opener(), B + '/wp-json/wp/v2/pages?status=draft', h={'Authorization': 'Bearer ' + A})[0] in (400, 401))
schalter('aus'); t('Sperre sofort', rpc(A, 'ping')[0] == 404); schalter('an'); t('nach Sperre alter Zugang tot', rpc(A, 'ping')[0] == 401)
php('require_once ABSPATH."wp-admin/includes/plugin.php";deactivate_plugins("1ab-anbindung/1ab-anbindung.php");activate_plugin("1ab-anbindung/1ab-anbindung.php");'); t('nach Neu-Aktivieren aus', rpc(None, 'ping')[0] == 404)
lg = open(WP + '/wp-content/debug.log').read() if os.path.exists(WP + '/wp-content/debug.log') else ''; m = [l for l in lg.splitlines() if '1ab-anbindung' in l]; t('keine PHP-Meldungen aus dem Plugin', not m, m[:3])
print('%d bestanden, %d fehlgeschlagen' % (ok, bad)); sys.exit(1 if bad else 0)

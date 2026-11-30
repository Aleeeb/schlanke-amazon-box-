# Prüft 1AB Speed 0.8 in der echten Test-WordPress-Seite (Server muss auf 127.0.0.1:8899 laufen)
import json, re, subprocess, sys, urllib.request

S = sys.argv[1]  # scratchpad
URL = 'http://127.0.0.1:8899/testbeitrag-2/'
fail = 0


def ok(c, m):
    global fail
    print(('OK   ' if c else 'FEHLER ') + m)
    if not c:
        fail += 1


def php(*a):
    return subprocess.run(['php', S + '/setup08.php', S + '/wpsite'] + list(a), capture_output=True, text=True).stdout.strip()


def get(url=URL, cookie=None, method='GET', data=None):
    req = urllib.request.Request(url, method=method, data=data)
    if cookie:
        req.add_header('Cookie', cookie)
    try:
        r = urllib.request.urlopen(req, timeout=30)
        return r.status, dict(r.headers), r.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as e:
        return e.code, dict(e.headers), e.read().decode('utf-8', 'replace')


cookie = php('cookie')
alles = {"css_file": 1, "bg": 1, "jq_migrate": 1, "preload": 1, "spec": 1, "xmlrpc": 1, "embeds": 1, "head_clean": 1,
         "heartbeat": 1, "srcset_old": 1, "vgw_css": 1}

# 1. Alles aus (Grundzustand 0.7-Standard): keine neuen Dinge
php('opts', '{}')
c, h, b = get()
ok(c == 200 and 'rel="preload" as="image"' not in b and 'vgw-metis-sidebar' in b and 'name="generator"' in b, 'Standard: keine neuen Funktionen aktiv (Vorladen aus, VG-Wort-CSS da, Generator da)')

# 2. Alles an, ohne Testmodus: Besucher bekommt alles
php('opts', json.dumps(alles))
c, h, b = get()
pre = re.search(r'<link rel="preload" as="image"[^>]*>', b)
ok(pre is not None, 'Vorladen: <link rel=preload> im Kopf')
if pre:
    hero = re.search(r'<img\b[^>]*fetchpriority="high"[^>]*>', b.split('</head>', 1)[1])
    src = re.search(r'\ssrc="([^"]+)"', hero.group(0)).group(1) if hero else ''
    ok(hero is not None and ('href="' + src + '"') in pre.group(0), 'Vorladen: gleiche Datei wie das Hauptbild (' + src.rsplit('/', 1)[-1] + ')')
    ok(b.find('rel="preload" as="image"') < b.find('stylesheet'), 'Vorladen: steht vor den Stylesheets')
ok('vgw-metis-sidebar' not in b, 'VG-Wort-Editor-CSS für Besucher weg')
ok('name="generator"' not in b and 'wlwmanifest' not in b and 'EditURI' not in b and "rel='shortlink'" not in b, 'Kopf aufgeräumt (Generator, wlwmanifest, RSD, Shortlink)')
ok('wp-embed' not in b and 'application/json+oembed' not in b, 'Embeds: keine oEmbed-Links und kein wp-embed.js')
ok('X-Pingback' not in h, 'XML-RPC: kein X-Pingback-Header')
m = re.search(r'<img\b[^>]*alt="alt-ohne-srcset"[^>]*>', b)
ok(m is not None and 'srcset=' in m.group(0) and 'sizes=' in m.group(0), 'srcset für alte Bilder ergänzt')
m2 = re.search(r'<img\b[^>]*alt="original-ohne-masse"[^>]*>', b)
ok(m2 is not None and 'srcset=' in m2.group(0) and 'width=' in m2.group(0), 'Original ohne Maße: srcset und Breite/Höhe ergänzt')
c, h, b2 = get(cookie=cookie)
ok('vgw-metis-sidebar' in b2, 'VG-Wort-Editor-CSS für angemeldete Admins weiter da')
c, h, x = get('http://127.0.0.1:8899/xmlrpc.php', method='POST', data=b'<?xml version="1.0"?><methodCall><methodName>pingback.ping</methodName><params></params></methodCall>')
ok('pingback.ping' in x or 'not exist' in x or 'nicht' in x or '-32601' in x, 'XML-RPC: pingback.ping nicht mehr vorhanden')

# 3. Testmodus: Besucher ohne, Admin mit
php('opts', json.dumps(dict(alles, testmode=1)))
c, h, b = get()
ok('rel="preload" as="image"' not in b and 'vgw-metis-sidebar' in b and '1ab-speed-css' not in b, 'Testmodus: Besucher sehen nichts von den ⚗-Funktionen')
ok('name="generator"' not in b, 'Testmodus: Funktionen ohne ⚗ (Kopf aufräumen) gelten für alle')
c, h, b = get(cookie=cookie)
ok('rel="preload" as="image"' in b and '1ab-speed-css' in b, 'Testmodus: angemeldeter Admin sieht die ⚗-Funktionen')
ok('no-store' in h.get('Cache-Control', '') and h.get('X-1AB-Speed') == 'test', 'Testmodus: Admin-Ansicht wird nie zwischengespeichert')
ok('1AB Speed: Testmodus' in b, 'Admin-Leiste zeigt „1AB Speed: Testmodus“')
c, h, b = get(URL + '?abspeed=test')
ok('rel="preload" as="image"' not in b, '?abspeed=test ohne Anmeldung wirkt nicht')

# 4. Vergleich ?abspeed=off für Admin
php('opts', json.dumps(alles))
c, h, b = get(URL + '?abspeed=off', cookie=cookie)
ok('rel="preload" as="image"' not in b and 'abspeed-fc' not in b and '1ab-speed-css' not in b and 'data-abs-src' not in b and 'abspeed-bg' not in b, '?abspeed=off: Seite ohne 1AB Speed (bis auf die Admin-Leiste gleich wie mit deaktiviertem Plugin)')
ok('no-store' in h.get('Cache-Control', '') and h.get('X-1AB-Speed') == 'aus', '?abspeed=off: nie zwischengespeichert')
c, h, b = get(URL + '?abspeed=off')
ok('rel="preload" as="image"' in b, '?abspeed=off ohne Anmeldung wirkt nicht')

# 5. WebP
php('opts', json.dumps(dict(alles, webp=1)))
out = php('upload-webp')
ok('image/webp' in out and 'neu-c' in out, 'WebP für neue Uploads: Zwischengrößen als WebP (' + out[:120] + ')')
php('opts', json.dumps(dict(alles, webp_old=1)))
r = php('webpbatch')
st = json.loads(r.split(' ', 1)[1]) if ' ' in r else {}
ok(r.startswith('ok') and st.get('files', 0) > 0 and st.get('saved', 0) > 0, 'WebP vorhandene Bilder: Portion umgewandelt (' + r[:120] + ')')
c, h, b = get()
m = re.search(r'<img\b[^>]*alt="alt-ohne-srcset"[^>]*>', b)
ok(m is not None and '.jpg.webp' in m.group(0), 'WebP wird im HTML ausgeliefert (src/srcset)')
ok('<a href' not in b or not re.search(r'<a [^>]*href="[^"]+\.jpg\.webp"', b), 'Links auf Originale bleiben .jpg')
w = re.search(r'(http://127\.0\.0\.1:8899/wp-content/uploads/[^"\s,]+\.jpg\.webp)', b)
if w:
    c, h, _ = get(w.group(1))
    ok(c == 200 and 'webp' in h.get('Content-Type', ''), 'WebP-Datei abrufbar, Typ ' + h.get('Content-Type', ''))
pre = re.search(r'<link rel="preload" as="image"[^>]*>', b)
ok(pre is not None and '.webp' in pre.group(0), 'Vorladen nutzt ebenfalls die WebP-Adresse')
print('\n' + (str(fail) + ' FEHLER' if fail else 'Alles bestanden'))
sys.exit(1 if fail else 0)

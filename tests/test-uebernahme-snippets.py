#!/usr/bin/env python3
"""Prüft die Übernahme der Code-Snippets in Theme und Plugins gegen ein lokales Test-WordPress auf Port 8123 (siehe Projektdokument).
Aufruf: test-uebernahme-snippets.py [Ordner mit echten Seiten <host>.html zum Vergleich der Danke-Karte]"""
import http.client, re, sys, os, html
bad = 0
def t(n, c, x=''):
    global bad
    if not c: bad += 1
    print('ok  ' if c else 'FEHLER', n, '' if c else str(x)[:300])
def g(h, p):
    c = http.client.HTTPConnection('127.0.0.1', 8123, timeout=60); c.request('GET', p, headers={'Host': h + ':8123'}); r = c.getresponse()
    return r.status, dict(r.getheaders()), r.read().decode('utf8', 'replace')
def karte(b):
    m = re.search(r'<section class="dk-danke.*?</section>', b, re.S); return m.group(0) if m else ''
def norm(k):
    k = re.sub(r'href="[^"]*"', 'href', k); k = re.sub(r'<picture class="abspeed-pic">.*?(<img[^>]*>)</picture>', r'\1', k, flags=re.S); k = re.sub(r'<img[^>]*>', '<img>', k); return html.unescape(re.sub(r'\s+', ' ', k))
SP = {'schneckenhilfe.de': 'kasten', 'federhilfe.de': 'ende-de', 'zeckenhilfe.de': 'ende-de', 'maulwurfhilfe.de': 'ende-de', 'hilftachtsam.de': 'ende-de', 'www.slughelp.com': 'ende-en', 'ayuda-babosas.com': 'ende-es', 'aide-limaces.info': 'ende-fr'}
D = sys.argv[1] if len(sys.argv) > 1 else ''
for h, s in SP.items():
    st, _, b = g(h, f'/{s}/'); k = karte(b)
    t(f'{h}: genau eine Danke-Karte', b.count('class="dk-danke"') == 1 and b.count('id="dank-karte"') == 1, (st, b.count('class="dk-danke"')))
    t(f'{h}: alter Schluss weg, Rest bleibt', ('Alter Gruß' not in b and '>Alex<' not in b and ('danach' in b or s == 'kasten')) and '<p>alt</p>' not in b)
    if D and os.path.exists(f'{D}/{h}.html'):
        e = open(f'{D}/{h}.html').read(); a, z = norm(karte(e)), norm(k)
        i = next((i for i in range(min(len(a), len(z))) if a[i] != z[i]), None)
        t(f'{h}: Karte wie bisher auf der echten Seite', a == z, (i, a[(i or 0) - 40:(i or 0) + 60], z[(i or 0) - 40:(i or 0) + 60]))
t('rattenhilfe.net: keine neue Karte', 'class="dk-danke"' not in g('rattenhilfe.net', '/ende-de/')[2])
t('Ohne alten Schluss: Maulwurf nichts, Slughelp angehängt', 'class="dk-danke"' not in g('maulwurfhilfe.de', '/ohne/')[2] and 'class="dk-danke"' in g('www.slughelp.com', '/ohne/')[2])
b = g('schneckenhilfe.de', '/kasten/?alt=1')[2]
t('Altes Snippet läuft noch: trotzdem nur eine Karte', b.count('class="dk-danke"') == 1 and b.count('id="dank-karte"') == 1)
for h, soll in (('federhilfe.de', 2), ('schneckenhilfe.de', 1), ('hilftachtsam.de', 1), ('zeckenhilfe.de', 0)):
    b = g(h, '/bilder/')[2]; t(f'{h}: KI-Marke an {soll} Bildern', b.count('class="sab-ki') == soll, b.count('class="sab-ki'))
b = g('schneckenhilfe.de', '/bilder/?alt=1')[2]; t('KI-Marke nicht doppelt neben altem Snippet', b.count('class="sab-ki"') + b.count('sab-ki-c"') == 1)
b = g('zeckenhilfe.de', '/links/')[2]; L = re.findall(r'<a [^>]*(?:amazon\.de/dp|amzn\.to|ebay\.de/x|amazonas\.org|ebay\.com/)[^>]*>', b)
t('Affiliate-Links gekennzeichnet, fremde nicht', len(L) == 5 and [('sponsored' in x) for x in L] == [True, True, True, False, True] and L[2].count('sponsored') == 1 and 'nofollow sponsored' in L[1], L)
b = g('federhilfe.de', '/stimmen/')[2]
t('Tierstimmen erst nach Klick', b.count('class="abspeed-ton"') == 2 and 'data-embed="https://www.xeno-canto.org/123/embed"' in b and 'Amsel &amp; Co' in b and not re.search(r'<iframe[^>]*(xeno|wikimedia)', re.sub(r'<noscript>.*?</noscript>', '', b, flags=re.S)))
t('Andere Einbettung bleibt verzögertes iframe', 'data-abs-src="https://example.org/karte"' in b)
b = g('schneckenhilfe.de', '/faq/')[2]; t('FAQ-Schema aus sh-faq, einmal', b.count('"FAQPage"') == 1 and 'Frage zwei?' in b, b.count('FAQPage'))
b = g('maulwurfhilfe.de', '/category/tiere/')[2]; t('Kategorieseite zeigt Seite', 'seite-mit-kat' in b)
st, hd, _ = g('maulwurfhilfe.de', '/finanzierung/'); t('Weiterleitung /finanzierung/', st == 301 and hd.get('Location', '').endswith('/seite-mit-kat/'), (st, hd.get('Location')))
b = g('maulwurfhilfe.de', '/ohne/')[2]; t('E-Mail als Kommentarname gekürzt', 'max.muster' in b and 'max.muster@' not in b)
for h, soll in (('maulwurfhilfe.de', True), ('hilftachtsam.de', False)):
    t(f'{h}: Formular oben = {soll}', ('th-form-oben' in re.search(r'<body[^>]*>', g(h, '/ohne/')[2]).group(0)) == soll)
t('Rattenhilfe: Knöpfe in Leitfarbe, sonst nicht', 'th-knopf-leit' in g('rattenhilfe.net', '/ohne/')[2] and 'th-knopf-leit' not in re.search(r'<body[^>]*>', g('zeckenhilfe.de', '/ohne/')[2]).group(0))
b = g('schneckenhilfe.de', '/')[2]; t('Schneckenhilfe: alte Gestaltung, Überschrift hell', 'id="th-altstil"' in b and '#ffd470' in b); t('Maulwurf ohne alte Gestaltung', 'th-altstil' not in g('maulwurfhilfe.de', '/')[2])
print('alles bestanden' if not bad else f'{bad} Fehler'); sys.exit(bad > 0)

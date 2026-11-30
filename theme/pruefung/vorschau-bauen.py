#!/usr/bin/env python3
"""Tierhilfe – baut die statische Vorschau unter theme/vorschau/ aus einer laufenden Test-WordPress-Seite.

Aufruf:  python3 theme/pruefung/vorschau-bauen.py http://localhost:8099
Voraussetzung: Test-WordPress mit aktivem Theme und den Testdaten (Beitrag „Schnecken sanft vertreiben“).
Was passiert: Die echten, vom Theme erzeugten Seiten werden geladen und so umgeschrieben, dass sie ohne
WordPress laufen: style.css und th-start.js kommen direkt aus ../tierhilfe/ (Änderungen am Theme sind sofort
sichtbar), Bilder liegen in vorschau/bilder/, Links zeigen auf die anderen Vorschauseiten.
Dazu kommen plugin-css.css (Kopie des CSS der Plugins, nur Vorschau) und vorschau.js (Farbpaket-Umschalter).
Nicht Teil des Theme-ZIPs.
"""
import os
import re
import shutil
import sys
import urllib.request

BASIS = sys.argv[1].rstrip('/') if len(sys.argv) > 1 else 'http://localhost:8099'
ZIEL = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'vorschau')
UPLOADS = os.environ.get('UPLOADS', '/root/wp/wp-content/uploads')
SEITEN = {
    'index.html': ('/', 'Startseite (Theme-Startseite mit Hero, Karten, Schritten)'),
    'beitrag.html': ('/?p=8', 'Beitrag mit allen Bausteinen'),
    'archiv.html': ('/?cat=2', 'Kategorie-Archiv (Kartenraster)'),
    'leinwand.html': ('/?page_id=20', 'Vorlage „Leere Leinwand“ mit mh-Hero-Block'),
}
ZIELE = {'/': 'index.html', '/?p=8': 'beitrag.html', '/?cat=2': 'archiv.html', '/?page_id=20': 'leinwand.html'}


def laden(pfad):
    with urllib.request.urlopen(BASIS + pfad) as antwort:
        return antwort.read().decode('utf-8')


def umschreiben(html, titel):
    bilder = set()
    # Kopf aufräumen: nur Theme-CSS, CSS-Variablen und Seitentitel behalten.
    html = re.sub(r"<link rel='stylesheet' id='(?!tierhilfe-css)[^>]*>\n?", '', html)
    html = re.sub(r'<link rel="(alternate|https://api.w.org/|EditURI|canonical|shortlink)"[^>]*>\s*', '', html)
    html = re.sub(r"<link rel='(shortlink)'[^>]*>\s*", '', html)
    html = re.sub(r"<meta name='robots'[^>]*>\n?", '', html)
    html = re.sub(r"href='[^']*/themes/tierhilfe/style\.css[^']*'", "href='../tierhilfe/style.css'", html)
    html = re.sub(r'src="[^"]*/themes/tierhilfe/js/th-start\.js[^"]*"', 'src="../tierhilfe/js/th-start.js"', html)
    html = re.sub(r'<script[^>]*comment-reply[^>]*></script>\n?', '', html)
    html = html.replace('</head>', '<link rel="stylesheet" href="plugin-css.css">\n<link rel="stylesheet" href="vorschau.css">\n</head>')
    html = html.replace('</body>', '<script src="vorschau.js"></script>\n</body>')
    html = re.sub(r'<title>[^<]*</title>', '<title>Vorschau Tierhilfe – ' + titel + '</title>', html)
    # Bilder: srcset entfernen, auf lokale Kopien zeigen.
    html = re.sub(r'\s(srcset|sizes)="[^"]*"', '', html)

    def bild(m):
        pfad = m.group(1)
        bilder.add(pfad)
        return 'bilder/' + os.path.basename(pfad)
    html = re.sub(re.escape(BASIS) + r'/wp-content/uploads/([^"\'\s>]+\.(?:jpg|png|webp))', bild, html)
    # Links: andere Vorschauseiten oder „#“.

    def link(m):
        url = m.group(2).replace('&#038;', '&').replace('&amp;', '&')
        pfad = url[len(BASIS):] if url.startswith(BASIS) else None
        if pfad is not None and pfad in ZIELE:
            return m.group(1) + ZIELE[pfad] + m.group(3)
        if url.startswith('#') or not url.startswith('http'):
            return m.group(0)
        return m.group(1) + '#' + m.group(3)
    html = re.sub(r'(href=["\'])([^"\']*)(["\'])', link, html)
    html = re.sub(r'(action=["\'])[^"\']*(["\'])', r'\1#\2', html)
    html = re.sub(r'/\*# sourceURL=[^*]*\*/\n?', '', html)
    return html, bilder


def main():
    os.makedirs(os.path.join(ZIEL, 'bilder'), exist_ok=True)
    alle = set()
    for datei, (pfad, titel) in SEITEN.items():
        html, bilder = umschreiben(laden(pfad), titel)
        kopf = '<!-- Statische Vorschau des Themes Tierhilfe 1.0.0-beta: ' + titel + '. Erzeugt aus der echten Theme-Ausgabe mit theme/pruefung/vorschau-bauen.py; style.css und th-start.js kommen direkt aus ../tierhilfe/. -->\n'
        with open(os.path.join(ZIEL, datei), 'w', encoding='utf-8') as f:
            f.write(html.replace('<!doctype html>', '<!doctype html>\n' + kopf, 1))
        alle |= bilder
    for pfad in alle:
        shutil.copy(os.path.join(UPLOADS, pfad), os.path.join(ZIEL, 'bilder', os.path.basename(pfad)))
    print('Vorschau gebaut:', ', '.join(SEITEN), '–', len(alle), 'Bilder')


if __name__ == '__main__':
    main()

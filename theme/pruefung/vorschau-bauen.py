#!/usr/bin/env python3
"""Tierhilfe – baut die statische Vorschau unter theme/vorschau/ aus einer laufenden Test-WordPress-Seite.

Aufruf:  python3 theme/pruefung/vorschau-bauen.py http://localhost:8099
Voraussetzung: Test-WordPress mit aktivem Theme und den Testdaten (Beitrag „Schnecken sanft vertreiben“).
Was passiert: Die echten, vom Theme erzeugten Seiten werden geladen und so umgeschrieben, dass sie ohne
WordPress laufen: style.css, die Baustein-Dateien aus css/, die Schriften und die Skripte kommen direkt aus
../tierhilfe/ (Änderungen am Theme sind sofort sichtbar), Bilder und das Beispielvideo liegen in vorschau/bilder/,
Links zeigen auf die anderen Vorschauseiten.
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
with open(os.path.join(os.path.dirname(ZIEL), 'tierhilfe', 'style.css'), encoding='utf-8') as _f:
    VERSION = re.search(r'^Version:\s*(\S+)', _f.read(), re.M).group(1)
SEITEN = {
    'index.html': ('/', 'Startseite (Theme-Startseite mit Hero, Karten, Schritten)'),
    'beitrag.html': ('/?p=8', 'Beitrag mit allen Bausteinen'),
    'archiv.html': ('/?cat=2', 'Kategorie-Archiv (Kartenraster)'),
    'leinwand.html': ('/?page_id=20', 'Vorlage „Leere Leinwand“ mit mh-Hero-Block'),
    'video-kopf.html': ('/?page_id=40', 'Vorlage „Video-Kopf“ (Hero mit Video auf einer normalen Seite)'),
    'farbklassen.html': ('/?p=42', 'Farbklassen alter Inhalte (WordPress, GeneratePress, Neve)'),
}
ZIELE = {'/': 'index.html', '/?p=8': 'beitrag.html', '/?cat=2': 'archiv.html', '/?page_id=20': 'leinwand.html',
         '/?page_id=40': 'video-kopf.html', '/?p=42': 'farbklassen.html'}


def laden(pfad):
    with urllib.request.urlopen(BASIS + pfad) as antwort:
        return antwort.read().decode('utf-8')


def umschreiben(html, titel):
    bilder = set()
    # Kopf aufräumen: nur Theme-CSS, CSS-Variablen und Seitentitel behalten.
    html = re.sub(r"<link rel='stylesheet' id='(?!tierhilfe)[^>]*>\n?", '', html)

    # Gebündelte Datei (Kern + Bausteine aus uploads/tierhilfe/) wieder in style.css + css/<baustein>.css zerlegen,
    # damit die Vorschau Änderungen am Theme sofort zeigt.
    def buendel(m):
        with urllib.request.urlopen(m.group(1)) as antwort:
            kopf = antwort.read(400).decode('utf-8', 'replace')
        namen = re.search(r'Bausteine ([a-z0-9, -]+)\.', kopf)
        links = ["<link rel='stylesheet' id='tierhilfe-css' href='../tierhilfe/style.css' media='all' />"]
        for name in (namen.group(1).split(', ') if namen else []):
            links.append("<link rel='stylesheet' id='tierhilfe-" + name + "-css' href='../tierhilfe/css/" + name + ".css' media='all' />")
        return '\n'.join(links)
    html = re.sub(r"<link rel='stylesheet' id='tierhilfe-css' href='([^']*/uploads/tierhilfe/bausteine-[a-f0-9]+\.css)'[^>]*>", buendel, html)
    html = re.sub(r'<link rel="preload"[^>]*>\n?', '', html)
    html = re.sub(r'<link rel="(alternate|https://api.w.org/|EditURI|canonical|shortlink)"[^>]*>\s*', '', html)
    html = re.sub(r"<link rel='(shortlink)'[^>]*>\s*", '', html)
    html = re.sub(r"<meta name='robots'[^>]*>\n?", '', html)
    html = re.sub(r"(href|src)=(['\"])[^'\"]*/themes/tierhilfe/([^'\"?]+)(\?[^'\"]*)?\2", r"\1=\2../tierhilfe/\3\2", html)
    html = re.sub(r'url\("[^"]*/themes/tierhilfe/([^"]+)"\)', r'url("../tierhilfe/\1")', html)
    html = re.sub(r'<script[^>]*comment-reply[^>]*></script>\n?', '', html)
    html = html.replace('</head>', '<link rel="stylesheet" href="plugin-css.css">\n<link rel="stylesheet" href="vorschau.css">\n</head>')
    html = html.replace('</body>', '<script src="vorschau.js"></script>\n</body>')
    html = re.sub(r'<title>[^<]*</title>', '<title>Vorschau Tierhilfe – ' + titel + '</title>', html)
    # Bilder: <source> im <picture> behält eine einzelne Datei (die passende für Handys), sonst srcset entfernen.
    def quelle(m):
        kandidaten = [k.strip().split(' ')[0] for k in m.group(2).split(',')]
        passend = [k for k in kandidaten if re.search(r'-(5\d\d|6\d\d|7\d\d)x\d+\.', k)] or kandidaten
        return m.group(1) + 'srcset="' + passend[0] + '"'
    html = re.sub(r'(<source [^>]*?)srcset="([^"]*)"', quelle, html)
    html = re.sub(r'(<img[^>]*?)\s(srcset|sizes)="[^"]*"', r'\1', html)
    html = re.sub(r'(<img[^>]*?)\s(srcset|sizes)="[^"]*"', r'\1', html)

    def bild(m):
        pfad = m.group(1)
        bilder.add(pfad)
        return 'bilder/' + os.path.basename(pfad)
    html = re.sub(re.escape(BASIS) + r'/wp-content/uploads/([^"\'\s>,]+\.(?:jpg|png|webp|mp4|webm))', bild, html)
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
        kopf = '<!-- Statische Vorschau des Themes Tierhilfe ' + VERSION + ': ' + titel + '. Erzeugt aus der echten Theme-Ausgabe mit theme/pruefung/vorschau-bauen.py; CSS, Schriften und Skripte kommen direkt aus ../tierhilfe/. -->\n'
        with open(os.path.join(ZIEL, datei), 'w', encoding='utf-8') as f:
            f.write(html.replace('<!doctype html>', '<!doctype html>\n' + kopf, 1))
        alle |= bilder
    for pfad in alle:
        shutil.copy(os.path.join(UPLOADS, pfad), os.path.join(ZIEL, 'bilder', os.path.basename(pfad)))
    print('Vorschau gebaut:', ', '.join(SEITEN), '–', len(alle), 'Bilder')


if __name__ == '__main__':
    main()

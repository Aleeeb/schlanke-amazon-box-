# Bericht: Theme „Tierhilfe“ 1.0.0-beta (30.11.2026)

Gebaut im Branch `theme-tierhilfe` nach dem Anforderungsprofil vom 28.11. Nichts nach `main` gemergt, nichts auf einer Seite installiert.

## Was gebaut wurde

- **Ein Theme für alle 8 Seiten.** Das Theme erkennt die Seite an der Adresse und nimmt das passende Farbpaket (Schnecke für Schneckenhilfe, Slughelp, Ayuda, Aide; Feder; Zecke; Maulwurf; Achtsam). Im Customizer mit einem Klick umschaltbar, danach frei anpassbar.
- **28 Design-Werte als CSS-Variablen** (12 Farben, 6 Schrift, 7 Layout, Logo, Hero-Höhe, Abdunklung). Eine Quelle: `inc/werte.php`. Alles ist in `DESIGN.md` beschrieben.
- **Customizer** „Tierhilfe-Theme“ mit 8 Bereichen: Farben, Schrift, Layout, Kopf, Startseite/Hero/Video, Footer, Handy, Einstellungen sichern. Farben und Größen ändern sich in der Vorschau sofort, ohne Neuladen.
- **Export/Import als JSON** (unter 2 KB). Kein eigenes Formular, kein AJAX: Import läuft über „Veröffentlichen“ im Customizer, jeder Wert wird einzeln geprüft. Für Claude auch per WP-CLI (`tierhilfe_export_daten()`, `tierhilfe_import_anwenden()`).
- **Alle Bausteine mitgetragen:** Menüs (2 Ebenen, Touch und Tastatur), Seitenleiste je Seitentyp rechts/links/aus, mitlaufender Bereich, Handy-Verhalten (unten / nur Widgets mit Klasse `th-handy` / aus), Footer mit 1–4 Spalten, Footer-Menü, Copyright mit Jahr. Gestaltet sind außerdem Produktkarten `sab-*`, Weiterlesen/Popup `ab1wl`/`#ab1p`, `sm-*`, `sh-danke`, Hero-Blöcke `fh-`/`mh-`/`al-`, TOC+ `toc_*`, StarBox `abh_*`, Kommentare und Kern-Widgets.
- **Startseite:** wie heute (statische Seite) oder Theme-Startseite mit Hero, Karten und „So hilfst du“. Dazu ein Hero-Video: zuerst kommt das Standbild, das Video lädt erst nach dem Seitenaufbau. Es läuft nur ab einer einstellbaren Bildschirmbreite, nie bei Datensparmodus oder „Bewegung reduzieren“, und hat einen Pause-Knopf.
- **Seitenvorlagen:** Standard, Volle Breite, Leere Leinwand.
- **Block-Muster:** „Hinweis: Partnerlinks“ und „Dank-Karte“ (Klassen `sh-danke th-dank`).
- **Sprachen:** alle festen Texte übersetzbar. Deutsch, Spanisch und Französisch liegen bei, Englisch ist die Grundsprache (152 Texte, lesbares Format `.l10n.php`).
- **Zusätzliches CSS** wird beim Speichern als Datei `uploads/tierhilfe/zusatz-css-1.css` geschrieben und gecacht. Klappt das nicht, gibt WordPress das CSS wie bisher inline aus.
- **Aufgeräumt:** Emoji-Skript, oEmbed-Skript, jquery-migrate und Generator-Hinweis sind aus. Block-CSS kommt nur für genutzte Blöcke, als Datei. Das große Inline-CSS „global-styles“ von WordPress ist durch wenige eigene Regeln in `style.css` ersetzt (Abschnitt 8).
- **Vorschau ohne WordPress:** `theme/vorschau/index.html`, `beitrag.html`, `archiv.html`, `leinwand.html`. Die Seiten stammen aus der echten Theme-Ausgabe; `style.css` und das Skript kommen direkt aus `theme/tierhilfe/`. Unten rechts lässt sich das Farbpaket umschalten (oder z. B. `index.html#paket=feder` aufrufen). Fertige Bilder für Handy und Desktop liegen in `theme/vorschau/ansichten/`.
- **Prüfwerkzeuge** in `theme/pruefung/`: `pruefe-theme.php` (harte Grenzen), `phpcs.xml` (Code-Check), `zip-bauen.sh`, `vorschau-bauen.py`, Browser-Tests in `test-wordpress/`.
- **ZIP:** `theme/tierhilfe-1.0.0-beta.zip`, 136 265 Bytes, SHA-256 `420cab6d9d0fca72a39265b7f0244eea09a32215b1e8ae517838288dd70d25c6`.

## Harte Grenzen und Messwerte

Getestet in einer Test-WordPress-Seite (WordPress 7.3-alpha, SQLite, PHP 8.3.6, WP_DEBUG an) mit 8 Beiträgen, Menüs, Widgets und allen Bausteinen.

| Grenze | Soll | Gemessen | Ergebnis |
|---|---|---|---|
| CSS des Themes | eine Datei, ≤ 30 KB | `style.css` 30 390 Bytes (30 720 erlaubt) | erfüllt, aber knapp |
| Inline-CSS | nur Farb-Variablen, ≤ 2 KB | 783 Bytes (größtes Farbpaket); sonst kein Inline-CSS des Themes | erfüllt |
| JavaScript | ≤ 3 KB, defer, ohne jQuery | `th-start.js` 2 937 Bytes, `defer`, kein jQuery | erfüllt |
| Ohne JavaScript | Seite funktioniert | Menü steht offen, Untermenüs sichtbar, Standbild statt Video | erfüllt |
| Schriften | Systemschrift, nichts von fremden Servern | Systemschrift; Platz für eine lokale WOFF2; keine fremden Hosts | erfüllt |
| Lighthouse mobil | ≥ 95, LCP < 2 s, CLS < 0,05 | Start: Leistung 99, Barrierefreiheit 100, LCP 1,8 s, CLS 0, TBT 0 ms. Beitrag: 99, 100, LCP 1,8 s, CLS 0 | erfüllt (lokal; auf echter Testkopie noch messen) |
| Unnötige Dateien | Emoji, oEmbed, jquery-migrate aus; Block-CSS nur genutzt | im Quelltext geprüft: alles aus, Block-CSS einzeln je Block | erfüllt |
| PHP-Fehler | keine Fehler/Warnungen, PHP 7.4–8.4 | `php -l` 27 Dateien ok; PHPCompatibility 7.4–8.4: 0 Funde; WP_DEBUG: 0 Meldungen vom Theme (mit/ohne Menüs, Widgets, Plugin, mit kaputten Werten) | erfüllt (PHP 8.4 nur statisch geprüft) |
| Escaping | jede Ausgabe escaped | PHPCS WordPress-Regeln (mit Sicherheitsteil): 0 Fehler, 0 Warnungen. Test mit `<script>` in Titel, Farbe, Knopf-Link: alles entfernt bzw. auf Standard | erfüllt |
| Eingaben | jede Einstellung mit Prüffunktion | 64 Einstellungen über `tierhilfe_bereinige()`. Import: Prüfung + Fehlermeldung bei falschem JSON. Keine Formulare, kein AJAX, keine Uploads außer Mediathek | erfüllt |
| Kein fremder Code | keine Bibliotheken, keine externen Aufrufe | Abhängigkeitsliste leer, keine fremden Hosts im Theme | erfüllt |
| Fehlerfestigkeit | Ersatz statt Fehler | ohne Menü: Ersatzmenü; ohne Widgets: Suche + Neueste; ohne Footer-Widgets: Name + Untertitel; ohne Bild: Farbverlauf | erfüllt |
| Tippflächen | ≥ 44 px | 12 Seiten-/Geräte-Kombinationen: 0 Ziele unter 44 × 44 px. Ausgenommen sind Links im Fließtext (WCAG-Ausnahme) und der Kartentitel, dessen Klickfläche die ganze Karte ist | erfüllt |
| Kontraste | AA | alle Farbpakete: schwächstes Paar 5,12 : 1 (Zecke) bis 5,85 : 1. Im Browser gemessen: niedrigster Textkontrast 5,3 : 1. Hero: weiß auf hellstem Bild 4,74 : 1 | erfüllt |
| Ein H1 je Seite | 1 | Start, Beitrag, Archiv, Suche, 404, Leinwand: je 1 | erfüllt |
| Querscrollen | keins | 0 px Überlauf auf allen Seiten, 390 px und 1366 px | erfüllt |

Dazu im Browser geprüft: Handy-Menü auf/zu, Untermenü per Knopf, Escape schließt, Desktop-Untermenü per Tab erreichbar. Customizer ohne Konsolenfehler, Live-Vorschau für Farbe und Ecken, Farbpaket setzt alle Farben, Export liefert gültiges JSON. Mit dem echten Plugin „1AB Affiliate Help“ aktiv: keine Meldungen.

## Entscheidungen, die ich selbst getroffen habe

1. **Kennungen für den Theme-Wechsel:** Hauptmenü heißt `primary`, Seitenleiste `sidebar-1`, Footer `footer-1` bis `footer-4`. So ordnet WordPress beim Wechsel von GeneratePress, Neve und Sparkling vieles selbst zu.
2. **Aus dem Prototyp entfernt,** weil nicht im Anforderungsprofil: A/B-Seitenleisten mit localStorage, Lese-Schnecke, „Tipp des Tages“, fest eingebaute Amazon-/eBay-Knöpfe. Die Dank-Karte ist jetzt ein Block-Muster.
3. **„global-styles“ abgeschaltet** (Inline-CSS von WordPress, mehrere KB) und durch eigene Regeln ersetzt. „core-block-supports“ bleibt, weil das Layout-CSS einzelner Inhaltsblöcke ist. Zurück zum WordPress-Verhalten: Filter `tierhilfe_wp_global_styles`.
4. **Block-CSS als Dateien** statt inline (`styles_inline_size_limit` = 0): mehr kleine, gecachte Anfragen (HTTP/2), dafür kein Inline-CSS.
5. **Produktknöpfe der Plugins** behalten ihre Farben (A/B-getestet). Das Theme ändert nur Ecken, Schrift und Tippflächen.
6. **Hero-Abdunklung** ist gleichmäßig 55 % statt Verlauf, damit weiße Schrift auch auf hellen Bildern AA erreicht.
7. **Zecke Moosgrün #4a6a1f, Maulwurf Erdbraun #6b4a2e** als Vorschlag (AA geprüft).
8. **Kein eingebauter Updater:** Ein Update über GitHub braucht einen Abruf von außen. Das widerspricht „keine externen Aufrufe“, darum soll Alexander entscheiden (siehe unten). Die Prüfsumme des ZIPs steht oben.

## Was offen ist

- **Innere Klassen der Hero-Blöcke `fh-`/`mh-`/`al-` und von `sh-danke`** konnte ich nicht ablesen: Der Abruf der Seiten lieferte nur Text, kein HTML. Das Theme gestaltet sie darum allgemein (Fläche, Ecken, Pillen-Knöpfe, nie zu breit). Auf der Testkopie prüfen und das alte Zusätzliche CSS dafür erst danach entfernen.
- **Farbklassen alter Themes** (z. B. GeneratePress-Palette `has-contrast-color`) und die WordPress-Standardpalette sind ohne „global-styles“ nicht gestaltet. Auf der Testkopie prüfen, ob Inhalte sie nutzen.
- **Lighthouse auf echter Testkopie** (DreamHost mit 1AB Speed). Lokal lag LCP bei 1,8 s, knapp unter 2 s; die Größe des Hero-Bildes entscheidet.
- **PHP 8.4 live** mit WP_DEBUG auf der Testkopie (hier nur statisch geprüft, PHP 8.3 live).
- **CSS-Budget fast voll** (330 Bytes frei). Weitere Gestaltung braucht Kürzungen, oder die Plugin-Regeln wandern später in die Plugins.
- **Lange Menüs:** Bei 960–1300 px Breite bricht ein Menü mit 7 Punkten plus Suche und Knopf auf zwei Zeilen um. Für solche Seiten ist „Menü unter dem Logo“ ruhiger.
- **Sprachvarianten:** Nutzt eine Seite z. B. `es_MX` oder `fr_BE`, die passende Datei kopieren und umbenennen.

## Was Alexander entscheiden muss

1. **Leitfarben:** Zecke Moosgrün #4a6a1f und Maulwurf Erdbraun #6b4a2e (statt heute Dunkelblau) – passt das? Vorschau: `vorschau/index.html#paket=zecke` bzw. `#paket=maulwurf`.
2. **Updates:** (a) kleiner Updater wie bei den Plugins: prüft nur im Backend `update-tierhilfe.json` auf GitHub, mit SHA-256; (b) ohne Updater, ZIP von Hand hochladen.
3. **„global-styles“ weglassen** (schneller, kein Inline-CSS) oder zur Sicherheit anlassen, bis die Testkopie geprüft ist?
4. **Eigene Schrift** (eine lokale WOFF2 ≤ 60 KB, z. B. für Überschriften) oder bei Systemschrift bleiben?
5. **Testkopie:** Welche DreamHost-Seite wird die Testkopie (Vorschlag aus dem Profil: danach Maulwurfhilfe als erste Live-Seite)?

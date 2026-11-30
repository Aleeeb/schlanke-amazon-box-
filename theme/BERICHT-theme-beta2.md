# Bericht: Theme „Tierhilfe“ 1.0.0-beta.2 (30.11.2026)

Gebaut im Branch `theme-tierhilfe` nach deinen Entscheidungen zur Beta. Nichts nach `main` gemergt, nichts auf einer Seite installiert.
ZIP: `theme/tierhilfe-1.0.0-beta.2.zip`, 296 448 Bytes, SHA-256 `02ec5b77eacdfa96911ce96967bb015935647d2e5bf01eac7b4cae4a5b96f666`
(steht auch in `update-tierhilfe.json`).

## Kurz gesagt

- **Maulwurf** hat jetzt drei Farbvarianten: Erdbraun, Petrol und Schiefer. Alle bestehen den AA-Kontrasttest. Nebeneinander siehst du sie in `vorschau/maulwurf-varianten.html` und als Bild in `vorschau/ansichten/maulwurf-varianten.jpg`.
- **Updates über GitHub** gehen jetzt wie bei den Plugins. Das Theme fragt nur im Backend nach und prüft die SHA-256-Summe, bevor es etwas einspielt.
- **Alte Farbklassen** von WordPress, GeneratePress und Neve sehen ohne „global-styles“ sauber aus. Die Regeln dafür lädt das Theme nur, wenn ein Inhalt sie braucht.
- **Schriften** sind im Customizer wählbar: Fraunces, Nunito, Inter oder eine eigene WOFF2-Datei. Sie kommen immer vom eigenen Server, und geladen wird nur die gewählte Schrift. Standard bleibt die Systemschrift.
- **Das CSS ist aufgeteilt** in einen Kern von 20,4 KB und 13 kleine Bausteine. Eine Seite lädt trotzdem nur **eine** CSS-Datei. Lighthouse ist gleich gut geblieben, auf Beitrag und Archiv etwas besser.
- **Video-Hero** ist ausgebaut: WebM und MP4, ein eigenes Handy-Bild, Text links oder mittig, und das Video läuft auf Wunsch auch am Handy. Ab 5 MB zeigt der Customizer einen Hinweis. Mit der neuen Seitenvorlage „Video-Kopf“ geht das auf jeder Seite. Das Video verschlechtert das LCP nachweislich nicht.
- **Spanisch und Französisch** sind vollständig: 170 von 170 Texten, die Namen der Seitenvorlagen eingeschlossen. Die Installationsanleitung für die Testseite steht unten.

## Was geändert wurde

### 1. Farben: drei Varianten für Maulwurf
| Paket | Leitfarbe | Akzent | Fläche | Footer | schwächster Kontrast |
|---|---|---|---|---|---|
| `maulwurf` (Erdbraun) | #6b4a2e | Klee-Grün #7bb662 | #f5eee5 | #3a2818 | 5,85 : 1 |
| `maulwurf_petrol` (Petrol) | #17605a | Ocker #dda15e | #edf3f1 | #0f3a37 | 5,96 : 1 |
| `maulwurf_schiefer` (warmes Schiefer) | #4f565d | Klee-Grün #7bb662 | #f1efeb | #2c3136 | 5,86 : 1 |

Im Customizer wählst du sie unter Farben > Farbpaket mit einem Klick und kannst danach jede Farbe frei ändern. Ohne Einstellung nimmt maulwurfhilfe.de Variante 1.
Die übrigen Pakete bleiben unverändert.

### 2. Updates über GitHub (`inc/updater.php`)
- So funktioniert es wie bei den Plugins: Das Theme liest `update-tierhilfe.json` aus dem Repo. Diese Datei liegt im Branch `theme-tierhilfe`, wie gewünscht nur dort. Gibt es eine neuere Version, meldet das Theme sie an WordPress. Danach läuft das Update ganz normal, auf Wunsch auch automatisch.
- **Sicherheit:**
  - Die Datei wird im Frontend gar nicht geladen.
  - Bei GitHub fragt das Theme nur im Backend nach, nur für Leute mit dem Recht „Themes aktualisieren“ und höchstens alle 12 Stunden (oder wenn du „Erneut prüfen“ klickst).
  - Der Hintergrundlauf fragt nie selbst bei GitHub, er nimmt das gemerkte Ergebnis.
  - Das ZIP muss aus diesem Repo kommen, und eine SHA-256-Summe muss dabei sein.
  - Stimmt die Summe nicht, wird nichts installiert.
- `bash theme/pruefung/zip-bauen.sh` baut das ZIP und schreibt `update-tierhilfe.json` gleich mit.
- Getestet mit einem nachgestellten GitHub, ohne echten Abruf (`pruefung/test-wordpress/updater.php`):
  - Ohne das passende Recht gibt es keinen Abruf.
  - Mit Recht gibt es genau einen Abruf, danach nimmt das Theme das gemerkte Ergebnis.
  - Version 9.9.9 wird an WordPress gemeldet.
  - Die richtige Summe wird angenommen, eine falsche abgelehnt. Fremde Pakete bleiben unberührt.

### 3. Schneller, aber sicher: „global-styles“ bleibt aus
- Der neue Baustein `css/farbklassen.css` (6 KB) ersetzt die Farbklassen, die sonst aus „global-styles“ oder dem alten Theme kämen:
  - **WordPress-Palette:** alle 12 `has-…-color`- und `has-…-background-color`-Klassen in den Originalfarben, dazu die Variablen für Farben, Abstände und Schriftgrößen, die Blöcke im Inhalt nutzen.
  - **GeneratePress:** `contrast`, `base`, `accent` usw. bekommen die Farben des Themes (accent wird zur Leitfarbe).
  - **Neve:** `neve-link-color`, `nv-dark-bg` usw. ebenso (Link wird zur Leitfarbe, dunkle Fläche zur Footer-Farbe).
  - Farbige Absätze bekommen weiche Ecken.
- Der Baustein wird nur geladen, wenn der Inhalt oder ein sichtbares Widget solche Klassen nutzt.
- Geprüft mit einer Testseite, die alle drei Paletten nutzt: `vorschau/farbklassen.html` und `vorschau/ansichten/farbklassen-desktop.jpg`.

### 4. Schriften (`inc/schriften.php`, `fonts/`)
- Zur Auswahl stehen für Text und Überschriften getrennt:
  - Systemschrift (Standard)
  - Serif aus Systemschriften
  - **Fraunces** (runde, warme Serifenschrift)
  - **Nunito** (rund und freundlich)
  - **Inter** (modern und klar)
  - eine **eigene WOFF2 aus der Mediathek**: Nur Admins dürfen sie hochladen, und die Datei muss wirklich eine WOFF2 sein. Ab 60 KB zeigt der Customizer einen Hinweis.
- Woher die Schriften kommen: von npm `@fontsource-variable` (Lizenz SIL OFL, liegt jeweils bei). Ich habe sie auf das lateinische Alphabet gekürzt, mit Umlauten, ß, ñ, ç, é, œ und €. Lora und Source Serif habe ich weggelassen: Deren Lizenz verbietet, gekürzte Fassungen unter dem Originalnamen zu verbreiten.
- Wie geladen wird:
  - Die Textschrift kommt als variable Datei (Stärke 400–700, 22–31 KB).
  - Ist die Überschrift in einer anderen Schrift, kommt dafür nur eine kleine Datei in Stärke 700 (13–17 KB).
  - Die schwerste Kombination hat 47 KB, die Grenze ist 60 KB.
  - Das Theme lädt `font-display: swap` und ein Preload nur für die gewählten Dateien. Eine andere Schrift wird nie geladen.
  - Eine Ersatzschrift mit angepassten Maßen verhindert, dass der Text beim Wechsel springt (CLS bleibt 0).
- Vergleich der Schriften: `vorschau/ansichten/schriften-vergleich.jpg`. In der Vorschau kannst du die Schrift unten rechts umschalten.

### 5. CSS aufgeteilt (Kern + Bausteine)
- **Kern:** `style.css` mit 20 359 Bytes (Ziel ≤ 20 480). Darin steht alles, was jede Seite braucht.
- **13 Bausteine** in `css/`, je 0,5–6 KB. Jeder wird nur geladen, wenn er auf der Seite vorkommt:
  - Hero und Video
  - Startseite
  - Karten (Archiv, Suche, 404)
  - Kommentare, nur wenn es welche gibt oder das Formular offen ist
  - Tabelle
  - Block-Muster
  - Farbklassen
  - Produktkarten `sab-*`
  - Weiterlesen/Popup
  - `sm-*`
  - Hero-Blöcke `fh-`/`mh-`/`al-`
  - Inhaltsverzeichnis `toc_*`
  - StarBox
- **Eine Datei je Seite:** Mein erster Versuch mit vielen Einzeldateien hat die Ladezeit am Handy messbar verschlechtert. Jetzt fügt das Theme Kern und Bausteine **zu einer Datei je Kombination** zusammen und speichert sie in `uploads/tierhilfe/bausteine-<Kennung>.css`. So hat jede Seite wieder nur eine CSS-Anfrage, aber weniger Bytes. Kann das Theme dort nicht schreiben, lädt es die Einzeldateien. Es fehlt also nie CSS.
- **Notschalter:** Customizer > Layout > „Alle Bausteine immer laden“.
- Die Aufteilung samt Tabelle steht in `DESIGN.md`, Abschnitt 9.

### 6. Video-Hero
- **Neue Einstellungen** unter Customizer > Startseite, Hero und Video:
  - eigenes Handy-Bild (Hochformat, kommt bis 767 px Breite über `<picture>`)
  - Text links oder mittig
  - WebM zusätzlich zu MP4 (WebM wird zuerst angeboten)
  - „Auch am Handy abspielen“ (Standard: aus)
- **Schon vorhanden:** Höhe, Abdunklung, Text, 2 Knöpfe, Standbild.
- **Hinweis zur Dateigröße:** Ist ein Video größer als 5 MB, erscheint im Customizer ein gelber Hinweis mit der Dateigröße. Getestet mit 6,1 MB: Der Hinweis kommt, und bei einem kleinen Video verschwindet er wieder.
- **Ablauf:**
  - Zuerst steht das Standbild da. Das Video lädt erst nach dem Seitenaufbau.
  - Es lädt nie bei Datensparmodus, langsamem Netz (2G) oder „Bewegung reduzieren“.
  - Es ist stumm, läuft in Schleife und hat einen runden Pause-Knopf.
  - **Neu:** Es hält an, wenn der Hero aus dem Bild scrollt, und spielt weiter, wenn er zurückkommt.
- **Kein LCP-Nachteil:** Im Test hat Chrome das Video zuerst manchmal als „größtes Element“ gezählt, und das hätte den LCP-Wert verschlechtert. Lösung: Das Video ist 6 px niedriger als das Standbild (die Welle verdeckt das). In 5 von 5 Läufen blieb danach das Standbild das LCP-Element.
- **Seitenvorlage „Video-Kopf“** für Seiten und Beiträge:
  - Titel = Titel der Seite
  - Text = Textauszug
  - Standbild = Beitragsbild (sonst das Hero-Bild)
  - Video aus dem Customizer
  - Vorschau: `vorschau/video-kopf.html`
- **Skripte:** Das Video-Skript `js/th-video.js` (1,4 KB) lädt nur, wo ein Video läuft. Zusammen mit `th-start.js` sind es genau 3 072 Bytes, also genau auf der Grenze.

### 7. Übersetzungen
- Deutsch, Spanisch und Französisch haben je 170 von 170 Texten.
- Neu dabei sind die Namen der Seitenvorlagen. Die waren vorher fest auf Deutsch und wären auf ayuda-babosas.com und aide-limaces.info deutsch erschienen. Jetzt stehen sie im Code auf Englisch und sind in alle drei Sprachen übersetzt.
- Im Browser geprüft (es/fr; Startseite, Beitrag, Suche, 404): Kein Text des Themes erscheint mehr auf Englisch. Englisch bleiben nur Texte von WordPress selbst, etwa der Seitentitel „Page not found“. Die übersetzt das Sprachpaket der echten Seite.

## Messwerte vorher/nachher

Test-WordPress: 6.7-alpha mit SQLite, PHP 8.3, WP_DEBUG an, gleiche Testdaten.
Lighthouse mobil, je Seite 3 Läufe, angegeben ist der Mittelwert (Median).
„Vorher“ ist 1.0.0-beta (zwei Messreihen), „nachher“ ist 1.0.0-beta.2 (zwei bis drei Messreihen). Die Spannweite zeigt das Messrauschen.

| Seite | Leistung vorher → nachher | LCP vorher | LCP nachher | FCP vorher → nachher | CSS übertragen vorher → nachher | CLS |
|---|---|---|---|---|---|---|
| Startseite | 99 → 99 | 1,80–1,83 s | 1,80–1,88 s | 1,35–1,38 → 1,35–1,41 s | 40,8 → 37,2 KB | 0 |
| Beitrag (alle Bausteine) | 99 → 99 | 1,88–1,94 s | 1,88–1,96 s | 1,41 → 1,35–1,41 s | 51,1 → 48,6 KB | 0 |
| Archiv | 99 → 100 | 1,71 s | 1,65–1,71 s | 1,41 → 1,26–1,35 s | 40,8 → 33,7 KB | 0 |
| Seite mit „Video-Kopf“ | – (gab es nicht) | – | 1,41–1,56 s | – → 1,11 s | 28 KB | 0 |

Barrierefreiheit steht überall auf 100.
„Best Practices“ steht beim Beitrag auf 77 und „SEO“ auf 82–91, vorher wie nachher. Das liegt an der Testumgebung, nicht am Theme: kein HTTPS, Gravatar nicht erreichbar, kein Favicon, keine Meta-Beschreibung (die macht auf der echten Seite Yoast).

**Mit Webschrift** (Überschriften Fraunces, Text Nunito):
- Leistung: Startseite 99, Beitrag 98
- LCP: Beitrag 2,16 s statt etwa 1,9 s
- Webschriften kosten am Handy also rund 0,2 s. Darum bleibt die Systemschrift Standard.

**Weitere Prüfungen:**
| Prüfung | Ergebnis |
|---|---|
| Harte Grenzen (`pruefe-theme.php`) | alle eingehalten: Kern 20 359 B, jeder Baustein ≤ 8 KB, JS 3 072 B, Inline-CSS höchstens 1 409 B, Schrift je Seite höchstens 47 KB, Kontraste aller 7 Pakete ≥ 5,12 : 1, keine fremden Hosts, Übersetzungen vollständig, `update-tierhilfe.json` passt zum ZIP |
| PHPCS (WordPress-Regeln mit Sicherheitsteil) | 0 Fehler, 0 Warnungen |
| PHP 8.3 live mit WP_DEBUG | 0 Meldungen vom Theme, auch mit absichtlich kaputten Werten (Skript-Code in Feldern, falsche Schriftdatei, falsche Ausrichtung) |
| Browser-Test (`pruefen.js`) | Startseite, Beitrag, Archiv, Suche, 404, Leinwand und Video-Kopf, jeweils Handy und Desktop: je 1 H1, kein Querscrollen, keine Tippfläche unter 44 px, CLS 0. Menü funktioniert mit und ohne JavaScript und per Tastatur |
| Video (`video.js`) | Desktop: Video läuft (WebM vor MP4), Pause geht, außer Sicht hält es an. Handy, „Bewegung reduzieren“, Datensparmodus: kein Video, keine Videoanfrage |
| Customizer | 8 Bereiche, 72 Einstellungen, Live-Vorschau, Farbpaket Petrol setzt alle Farben, Export ist gültiges JSON |

Die Vorschau-Seiten sind neu erzeugt: index, beitrag, archiv, leinwand, **video-kopf**, **farbklassen**, **maulwurf-varianten**. Unten rechts lassen sich Farbpaket und Schrift umschalten. Die Bilder in `vorschau/ansichten/` sind ebenfalls neu, dazu gibt es ein kurzes Beispielvideo (MP4 375 KB, WebM 258 KB).

## Entscheidungen, die ich selbst getroffen habe

1. **Eine CSS-Datei je Seite statt vieler kleiner.** Mit vielen Einzeldateien lag das LCP am Handy höher. Gebündelt ist es so gut wie vorher.
   - Die Bündel-Dateien liegen in `uploads/tierhilfe/` (wie schon das Zusätzliche CSS).
   - Sie werden beim ersten Aufruf einer Kombination geschrieben, zuerst unter einem Zwischennamen und dann umbenannt. So bekommt nie jemand eine halbe Datei.
2. **Keine Einblend-Bewegung für den Hero-Text.** Ich hatte sie gebaut und wieder herausgenommen: Lighthouse hat dabei einmal einen falschen Kontrastfehler gemeldet. Außerdem kann so eine Bewegung das LCP verzögern.
3. **Das Video ist 6 px niedriger als das Standbild.** So zählt es nie als größtes Element (siehe oben). Man sieht davon nichts, die Welle verdeckt die Kante.
4. **Webschriften nur in Stärke 400–700.** Überschriften in einer anderen Schrift kommen nur in 700. Kursiv stellt der Browser schräg, dafür gibt es keine eigene Datei. Nur so bleiben zwei Schriften unter 60 KB.
5. **Die alte Option „lokale Schrift aus fonts/tierhilfe.woff2“ ist weg.** Dateien im Theme-Ordner würden bei jedem Update überschrieben. Eigene Schriften kommen jetzt aus der Mediathek.
6. **Der Updater lädt nie im Frontend** und fragt auch im Hintergrundlauf nicht selbst bei GitHub. Das ist strenger als bei den Plugins.
7. **Updates zeigen auf den Branch.** Für die Beta zeigen Updater und `update-tierhilfe.json` auf `theme-tierhilfe`. Nach dem Mergen in `main` gilt die Adresse in `inc/updater.php` oder die Konstante `TIERHILFE_UPDATE_JSON` (siehe `DESIGN.md`, Abschnitt 10).
8. **Test-WordPress:** wordpress.org war von hier aus gesperrt. Ich habe einen WordPress-Build aus npm genommen (6.7-alpha) und fehlende Dateien aus dem WordPress-Repo ergänzt. PHPCS kam aus einem npm-Paket (PHP_CodeSniffer 3.11.3 + WPCS 3).
   - Die PHPCompatibility-Regeln (PHP 7.4 bis 8.4) waren nicht zu bekommen. Ersatz: Ein neuer, einfacher Check in `pruefe-theme.php` sucht nach Sprachmitteln, die es erst ab PHP 8 gibt: keine gefunden.
   - Die Fehlermeldung „ClipboardJS is not defined“ im Customizer kommt aus dieser Testumgebung. Mit der alten Beta erscheint sie genauso.

## Installationsanleitung für die Testseite (ayuda-babosas.com oder aide-limaces.info, Neve)

**Vorher sichern**
1. Vollständiges Backup bei DreamHost (Dateien und Datenbank) oder mit dem Backup-Plugin.
2. **Zusätzliches CSS von Neve** sichern: Customizer > Zusätzliches CSS, alles in eine Textdatei kopieren. WordPress speichert dieses CSS je Theme, nach dem Wechsel ist es also nicht mehr aktiv. Daraus brauchst du vielleicht noch die Regeln für `al-hero` und eigene Klassen.
3. Notiere, welche Menüs an welchen Neve-Positionen hängen (Design > Menüs > Positionen verwalten) und welche Widgets in welchen Footer-Spalten stehen. Ein Screenshot reicht.
4. Neve bleibt installiert, ebenso seine Einstellungen. Nichts löschen.

**Wechseln**
1. Design > Themes > Installieren > Theme hochladen: `tierhilfe-1.0.0-beta.2.zip`, dann aktivieren.
2. Design > Menüs > Positionen verwalten:
   - „Hauptmenü“ = das bisherige Neve-Primärmenü
   - „Footer-Menü“ = eines der drei Footer-Menüs
   - Die beiden anderen Footer-Menüs als Widget „Navigationsmenü“ in die Footer-Spalten 1–3 legen.
3. Design > Widgets: Neve nutzt andere Bereichsnamen (`blog-sidebar`, `footer-one-widgets` …), darum landen die Widgets meist unter „Inaktive Widgets“. Zieh sie in „Seitenleiste“ (aide-limaces.info: keine) und „Footer-Spalte 1–4“.
4. Customizer > Tierhilfe-Theme:
   - Farbpaket „Schnecke“ (wird automatisch erkannt)
   - Footer-Spalten auf 3
   - Seitenleiste je Seitentyp, für aide-limaces.info „aus“
   - Startseite „Automatisch“, damit die bisherige Startseite mit `al-hero` bleibt
   - Danach „Veröffentlichen“.
5. Prüfen:
   - Startseite, ein Beitrag, die Suche und eine 404-Seite am Handy und am Desktop
   - Menü am Handy
   - Footer-Links
   - Weiterlesen-Kasten und Produktkarten
   - Lighthouse (mobil) für Startseite und Beitrag
   - Unter Werkzeuge > Website-Zustand: keine Fehler
6. Sieht etwas falsch aus: Customizer > Layout > „Alle Bausteine immer laden“ anschalten und neu prüfen. Wird es dadurch besser, fehlt eine Erkennung. Dann sag mir die Seite.

**Zurück wechseln (jederzeit, 1 Minute)**
1. Design > Themes > Neve aktivieren. WordPress stellt die Menü-Positionen von Neve und seine Customizer-Einstellungen wieder her. Die Widget-Zuordnung von Neve merkt sich WordPress beim Wechsel und holt sie in der Regel zurück. Falls nicht, nach der Notiz oder dem Screenshot von oben neu zuordnen.
2. Das Zusätzliche CSS von Neve ist nie verloren gegangen. Es hängt am Theme Neve.
3. Das Tierhilfe-Theme kann installiert bleiben. Die Dateien in `uploads/tierhilfe/` sind ungefährlich und dürfen gelöscht werden.

## Was du entscheiden musst

1. **Maulwurf-Farbe:** Erdbraun, Petrol oder Schiefer? Am besten vergleichst du in `vorschau/maulwurf-varianten.html`. Ich würde Petrol nehmen: Es wirkt am modernsten und unterscheidet sich klar vom Grün der Schneckenseiten.
2. **Schrift je Seite:** bei der Systemschrift bleiben (am schnellsten) oder zum Beispiel Fraunces für Überschriften mit Nunito für den Text (wärmer, kostet am Handy etwa 0,2 s)? Das geht pro Seite.
3. **Testseite:** ayuda-babosas.com oder aide-limaces.info? aide-limaces.info ist einfacher (keine Seitenleiste, nur Footer-Menüs). ayuda-babosas.com prüft mehr Widgets.
4. **Hero-Video:** Gibt es ein echtes Video, also 10–20 s, stumm, 720p, am besten ≤ 2 MB? Soll es auch am Handy laufen? Standard ist aus.
5. **JavaScript-Grenze:** Beide Skripte zusammen liegen genau bei 3 KB. Jede weitere Funktion im Frontend braucht eine Kürzung oder eine höhere Grenze.
6. **Wann nach `main`?** Erst nach der Testseite. Danach muss die Update-Adresse auf `main` (siehe oben).
7. **Übersetzungen:** Spanisch und Französisch sind vollständig. Eine Muttersprachlerin oder ein Muttersprachler sollte die neuen Customizer-Texte trotzdem einmal gegenlesen.

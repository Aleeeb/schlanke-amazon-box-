# DESIGN.md – Theme „Tierhilfe“ 1.0.0-beta.24

Diese Datei beschreibt alle Design-Werte, CSS-Klassen, Vorlagen und Einstellungen des Themes.
Sie ist für Menschen und für Claude gedacht: Wer etwas ändern will, findet hier, **wo** es steht.

Grundsatz (Anforderungsprofil 28.11.): Sicherheit und Tempo > Funktion > Ästhetik.
Alles Sichtbare hängt an den Design-Werten unten. Wer sie ändert (Customizer, Export/Import oder Datei), ändert die ganze Seite stimmig.

## 1. Dateien und ihre Aufgabe

| Datei | Aufgabe |
|---|---|
| `style.css` | Kern-CSS (≤ 20 KB), das jede Seite braucht, 12 Abschnitte, mit Standardwerten aller Variablen |
| `css/*.css` | Baustein-CSS: nur geladen, wenn der Baustein vorkommt (Tabelle in Abschnitt 9) |
| `functions.php` | Lädt nur die Teile aus `inc/` |
| `inc/werte.php` | **Die eine Quelle:** Design-Werte, Farbpakete, Optionen, Prüffunktionen, CSS-Variablen |
| `inc/petition.php` | Unterschriftenliste: Shortcodes `[th_petition]`, `[th_petition_liste]`, `[th_petition_zahl]`, Widget „Tierhilfe: Unterschriftenliste“, Verwaltung unter Werkzeuge > Unterschriften (Double-Opt-in, E-Mail nach Bestätigung gelöscht, Honeypot, Begrenzung) |
| `inc/widget-favoriten.php` | Widget „Tierhilfe: Lieblingsartikel“ (bis zu vier gewählte Artikel mit kleinem Bild, für den Fuß) |
| `inc/inhaltsverzeichnis.php` | Inhaltsverzeichnis vom Theme (Ersatz für Table of Contents Plus): Sprungmarken, Kasten vor der ersten Überschrift, `[no_toc]`, Widget „Tierhilfe: Inhaltsverzeichnis“ |
| `inc/einrichtung.php` | Theme-Funktionen, Menüpositionen, Widget-Bereiche, Körper-Klassen, Seitenleisten-Position |
| `inc/laden.php` | CSS/JS einbinden, CSS-Variablen + @font-face inline (einziges Inline-CSS), Emoji/oEmbed/jquery-migrate aus, Block-CSS nur für genutzte Blöcke |
| `inc/bausteine.php` | Entscheidet je Seite, welche Bausteine aus `css/` nötig sind, und liefert Kern + Bausteine als eine gecachte Datei aus |
| `inc/schriften.php` | Schriften vom eigenen Server: @font-face und Preload nur der gewählten Schrift, WOFF2-Upload für die Mediathek |
| `inc/hero.php` | Hero mit Bild, Handy-Bild und Video (`tierhilfe_hero()`), lädt `js/th-video.js` nur bei Video |
| `inc/updater.php` | Updates über GitHub mit SHA-256-Prüfung (Abschnitt 10); nur im Backend/Cron geladen |
| `inc/zusatz-css.php` | „Zusätzliches CSS“ wird als gecachte Datei `uploads/tierhilfe/zusatz-css-<Blog>.css` ausgeliefert |
| `inc/vorheriges-css.php` | Beim Wechsel zu Tierhilfe: Hatte das vorige Theme Zusätzliches CSS, zeigt das Backend einen Hinweis mit „In Tierhilfe übernehmen“ (Abschnitt 9); nur im Backend geladen |
| `inc/vorlagen.php` | Kleine Ausgabe-Funktionen: Symbole, Welle, Logo, Menü, Untermenü-Knöpfe, Beitrags-Infos, Copyright |
| `inc/muster.php` | Block-Muster „Hinweis: Partnerlinks“ und „Dank-Karte“ |
| `inc/customizer.php` | Customizer-Bereich „Tierhilfe-Theme“, Live-Vorschau, Export/Import |
| `inc/class-tierhilfe-export-control.php` | Anzeige-Feld für den Export (nur im Customizer geladen) |
| `header.php`, `footer.php`, `sidebar.php`, `searchform.php`, `comments.php` | Kopf, Fuß, Seitenleiste, Suche, Kommentare |
| `index.php` | Blog, Archive, Suche (Karten als Raster oder Liste) |
| `single.php`, `page.php`, `404.php`, `front-page.php` | Beitrag, Seite, Fehlerseite, Startseite |
| `page-templates/volle-breite.php` | Seitenvorlage „Volle Breite (ohne Seitenleiste)“ (auch für Beiträge) |
| `page-templates/leinwand.php` | Seitenvorlage „Leere Leinwand (nur Kopf und Fuß)“ für Startseiten aus eigenen Blöcken |
| `page-templates/video-kopf.php` | Seitenvorlage „Video-Kopf“: Hero mit Bild/Video über jeder Seite oder jedem Beitrag |
| `template-parts/hero.php`, `karte.php`, `seite.php` | Hero der Theme-Startseite, eine Karte, Inhalt einer Seite |
| `js/th-start.js` | Frontend-Skript jeder Seite (defer): Handy-Menü, Untermenüs, Kopf beim Scrollen |
| `js/th-video.js` | Nur auf Seiten mit Hero-Video (defer): Video nach dem Laden, Pause-Knopf, Anhalten außer Sicht. Beide Skripte zusammen ≤ 3 KB |
| `js/th-customizer-vorschau.js`, `js/th-customizer-steuerung.js` | Nur im Customizer: Live-Vorschau, Farbpakete, Export-Download |
| `languages/de_DE.l10n.php`, `es_ES…`, `fr_FR…` | Übersetzungen (lesbares PHP-Format von WordPress 6.5+); Ausgangstexte sind Englisch |
| `fonts/` | Fraunces, Nunito, Inter als WOFF2 (SIL OFL, Latin-Untermenge): `<name>.woff2` variabel 400–700, `<name>-700.woff2` nur Stärke 700 für Überschriften, Lizenz `<name>-OFL.txt` |

## 2. Design-Werte (CSS-Variablen)

Jeder Wert ist eine Theme-Einstellung `th_<schlüssel>` und eine CSS-Variable. Die Variablen stehen in `style.css`
(Abschnitt 1, Standard) und werden von WordPress inline in `:root` überschrieben (unter 1 KB).
Regel für den Namen: `farbe_` fällt weg, `_` wird `-` (`farbe_leit` → `--th-leit`). Farben ohne eigene Einstellung
kommen aus dem gewählten Farbpaket.

| Schlüssel | CSS-Variable | Standard (Bereich) | Customizer | Bedeutung |
|---|---|---|---|---|
| `farbe_leit` | `--th-leit` | #1d6b4a | farben | Leitfarbe (Knöpfe, Links) |
| `farbe_leit_text` | `--th-leit-text` | #ffffff | farben | Text auf Leitfarbe |
| `farbe_akzent` | `--th-akzent` | #f2b84b | farben | Akzentfarbe (Etiketten, Wellenlinien) |
| `farbe_akzent_text` | `--th-akzent-text` | #2a1f00 | farben | Text auf Akzentfarbe |
| `farbe_hintergrund` | `--th-hintergrund` | #fffcf7 | farben | Seitenhintergrund |
| `farbe_flaeche` | `--th-flaeche` | #f4efe4 | farben | Fläche (Karten, Seitenleiste) |
| `farbe_flaeche_2` | `--th-flaeche-2` | #e7efe7 | farben | Zweite Fläche (Kästen, Zitate) |
| `farbe_text` | `--th-text` | #1f2a24 | farben | Text |
| `farbe_text_leise` | `--th-text-leise` | #545e58 | farben | Leiser Text (Datum, Hinweise) |
| `farbe_linie` | `--th-linie` | #e2dccf | farben | Linien und Ränder |
| `farbe_fuss` | `--th-fuss` | #173f30 | farben | Footer-Hintergrund |
| `farbe_fuss_text` | `--th-fuss-text` | #e7f0ea | farben | Footer-Text |
| `schrift_text` | `--th-schrift-text` | system | schrift | Schrift für Text |
| `schrift_titel` | `--th-schrift-titel` | system | schrift | Schrift für Überschriften |
| `schrift_groesse` | `--th-schrift-groesse` | 18px (15–22) | schrift | Schriftgröße am Handy (px) |
| `schrift_groesse_desktop` | `--th-schrift-groesse-desktop` | 19px (15–24) | schrift | Schriftgröße am Desktop (px) |
| `zeilenhoehe` | `--th-zeilenhoehe` | 1.65 (1.3–2) | schrift | Zeilenhöhe |
| `titel_gewicht` | `--th-titel-gewicht` | 700 (400–800) | schrift | Stärke der Überschriften |
| `breite_seite` | `--th-breite-seite` | 1200px (900–1600) | layout | Seitenbreite (px) |
| `lesebreite` | `--th-lesebreite` | 68ch (55–80) | layout | Lesespalte (Zeichen) |
| `breite_seitenleiste` | `--th-breite-seitenleiste` | 320px (240–420) | layout | Breite der Seitenleiste (px) |
| `radius` | `--th-radius` | 16px (0–28) | layout | Eckenradius (px) |
| `radius_klein` | `--th-radius-klein` | 10px (0–20) | layout | Kleiner Eckenradius (px) |
| `abstand` | `--th-abstand` | 24px (12–40) | layout | Grundabstand (px) |
| `uebergang` | `--th-uebergang` | 180ms (0–200) | layout | Übergangsdauer (ms, höchstens 200) |
| `logo_breite` | `--th-logo-breite` | 180px (60–400) | kopf | Logo-Breite (px) |
| `hero_hoehe` | `--th-hero-hoehe` | 62vh (30–100) | hero | Hero-Höhe (% des Bildschirms) |
| `hero_abdunklung` | `--th-hero-abdunklung` | 55% (0–85) | hero | Abdunklung im Hero (%; unter 55 kann weiße Schrift schwer lesbar werden) |

**Abgeleitete Variablen** (nur in `style.css`, nicht einstellbar): `--th-leit-hell` (12 % Leitfarbe auf Hintergrund: Menü-Markierung),
`--th-leit-dunkel` (Leitfarbe abgedunkelt: Hover, Überschriften h3, Widget-Titel), `--th-schatten` (nur beim Darüberfahren),
`--th-rand` (Seitenrand am Handy, mindestens 16 px), `--th-tipp` (44 px, Mindestgröße jeder Tippfläche), `--th-welle` (Form der Wellenlinie unter Überschriften).

**Schriften** (`schrift_text`, `schrift_titel`): `system` = Systemschrift (Standard, am schnellsten), `serif` = warme Serifenschrift aus
Systemschriften, `fraunces` (runde, warme Serifenschrift), `nunito` (runde, freundliche Schrift ohne Serifen), `inter` (moderne, klare
Schrift ohne Serifen), `eigen` = WOFF2 aus der Mediathek (`th_schrift_eigen`). Alles kommt vom eigenen Server (nie Google Fonts).
Geladen wird nur, was gewählt ist: Textschrift als variable Datei (400–700, 22–31 KB), eine andere Überschriftenschrift nur in Stärke 700
(13–17 KB). Größte Kombination 47 KB (Grenze 60 KB). `font-display: swap`, Preload nur der gewählten Datei(en), dazu eine Ersatzschrift
mit angepassten Maßen (`size-adjust`), damit beim Austausch nichts springt. Kursiv wird vom Browser schräg gestellt (keine eigene Datei).
Untermenge: Latin mit Umlauten, ß, ñ, ç, é/è/ê, œ, €, „“ ‚‘ «» – … (Unicode 0020–00FF plus wenige Zeichen).
Messung: Mit Webschrift liegt das LCP am Handy rund 0,1–0,3 s höher als mit Systemschrift; Systemschrift bleibt darum Standard.
Für eine nicht-System-Überschriftenschrift setzt das Theme die Körper-Klasse `th-titel-<schrift>`.

## 3. Farbpakete (Vorlagen je Seite)

Ein Klick im Customizer (Farben > Farbpaket) setzt alle Farbfelder; danach ist jede Farbe frei änderbar.
Ohne Einstellung erkennt das Theme die Seite an der Adresse und nimmt das passende Paket.

| Paket | Seiten | Leitfarbe | Akzent | Fläche | Fläche 2 | Footer |
|---|---|---|---|---|---|---|
| `schnecke` | schneckenhilfe.de, slughelp.com, ayuda-babosas.com, aide-limaces.info | Waldgrün #1d6b4a | Sonnengelb #f2b84b | Leinen #f4efe4 | Salbei #e7efe7 | #173f30 |
| `feder` | federhilfe.de | Himmelblau #155a96 | Rotkehlchen-Orange #e8833a | Morgennebel #eef3f8 | #f6efe6 | #12395e |
| `zecke` | zeckenhilfe.de | Moosgrün #4a6a1f (Vorschlag) | Mohnrot #c8372d (Text weiß) | #f2f0e4 | #eaf0e0 | #2b3f16 |
| `maulwurf` | maulwurfhilfe.de (Variante 1) | Erdbraun #6b4a2e (heute Dunkelblau #0F248C) | Klee-Grün #7bb662 | #f5eee5 | #eaf1e4 | #3a2818 |
| `maulwurf_petrol` | maulwurfhilfe.de (Variante 2) | Petrolgrün #17605a | Ocker #dda15e (Text #2b1a05) | #edf3f1 | #f6efe4 | #0f3a37 |
| `maulwurf_schiefer` | maulwurfhilfe.de (Variante 3) | Warmes Schiefer #4f565d | Klee-Grün #7bb662 | #f1efeb | #eaf1e4 | #2c3136 |
| `achtsam` | hilftachtsam.de | Lotusblau #2f5aae | Lavendel #b9a6e3 | #f1f0f8 | #f6f1ea | #1e3566 |

Gemeinsam in allen Paketen: Hintergrund #fffcf7 (warmes Weiß), Text #1f2a24, leiser Text #545e58, Linien #e2dccf, Text auf Leitfarbe weiß.
Alle Pakete erfüllen WCAG AA (Text mindestens 4,5 : 1); schwächstes Paar je Paket 5,1 bis 6,0 : 1 (Messung: `theme/pruefung/pruefe-theme.php`).
Die drei Maulwurf-Varianten nebeneinander: `theme/vorschau/maulwurf-varianten.html` und `vorschau/ansichten/maulwurf-varianten.jpg`.
Automatisch nimmt maulwurfhilfe.de Variante 1; jede Variante ist im Customizer mit einem Klick wählbar.

## 4. Weitere Einstellungen (keine CSS-Variablen)

| Einstellung | Werte | Standard | Customizer | Bedeutung |
|---|---|---|---|---|
| `th_farbpaket` | schnecke, feder, zecke, maulwurf, maulwurf_petrol, maulwurf_schiefer, achtsam | nach Adresse | farben | Farbpaket (setzt alle Farben, danach frei anpassbar) |
| `th_schrift_eigen` | schriftdatei | 0 | schrift | Eigene WOFF2 aus der Mediathek (nur Dateien mit WOFF2-Kennung; Hinweis über 60 KB) |
| `th_kopf_layout` | rechts, unten | rechts | kopf | Aufbau des Kopfes |
| `th_kopf_suche` | janein | an | kopf | Suche im Kopf zeigen |
| `th_kopf_knopf_text` | text | (leer) | kopf | Knopf im Kopf: Text (leer = kein Knopf) |
| `th_kopf_knopf_url` | url | (leer) | kopf | Knopf im Kopf: Link |
| `th_kopf_mitlaufend` | janein | an | kopf | Kopf bleibt beim Scrollen stehen |
| `th_start_modus` | auto, seite, theme | auto | hero | Startseite |
| `th_hero_an` | janein | an | hero | Hero auf der Theme-Startseite zeigen |
| `th_hero_bild` | bild | 0 | hero | Hero-Bild (auch Standbild für das Video) |
| `th_hero_bild_handy` | bild | 0 | hero | Eigenes Bild für Handys bis 767 px (Hochformat), per `<picture>` |
| `th_hero_ausrichtung` | links, mitte | links | hero | Ausrichtung von Titel, Text und Knöpfen im Hero |
| `th_hero_titel` | text | (leer) | hero | Hero-Überschrift (leer = Seitentitel) |
| `th_hero_text` | textlang | (leer) | hero | Hero-Text (leer = Untertitel der Seite) |
| `th_hero_knopf1_text` | text | (leer) | hero | Knopf 1: Text |
| `th_hero_knopf1_url` | url | (leer) | hero | Knopf 1: Link |
| `th_hero_knopf2_text` | text | (leer) | hero | Knopf 2: Text |
| `th_hero_knopf2_url` | url | (leer) | hero | Knopf 2: Link |
| `th_hero_video_an` | janein | aus | hero | Hintergrundvideo abspielen |
| `th_hero_video` | video | 0 | hero | Videodatei MP4 (stumm, 10–20 s, am besten ≤ 2 MB; Hinweis im Customizer über 5 MB) |
| `th_hero_video_webm` | video | 0 | hero | Videodatei WebM (optional, wird zuerst angeboten) |
| `th_hero_video_handy` | janein | aus | hero | Video auch am Handy abspielen (nie bei Datensparmodus/2G/„Bewegung reduzieren“) |
| `th_hero_video_ab` | zahl | 768 | hero | Video erst ab dieser Bildschirmbreite (px); gilt nicht, wenn „auch am Handy“ an ist |
| `th_start_kacheln` | janein | an | hero | Neueste Beiträge als Karten zeigen |
| `th_start_schritte` | janein | an | hero | Schritte „So hilfst du“ zeigen |
| `th_schritt1_titel` | text | (leer) | hero | Schritt 1: Titel |
| `th_schritt1_text` | textlang | (leer) | hero | Schritt 1: Text |
| `th_schritt2_titel` | text | (leer) | hero | Schritt 2: Titel |
| `th_schritt2_text` | textlang | (leer) | hero | Schritt 2: Text |
| `th_schritt3_titel` | text | (leer) | hero | Schritt 3: Titel |
| `th_schritt3_text` | textlang | (leer) | hero | Schritt 3: Text |
| `th_sl_beitrag` | rechts, links, aus | rechts | layout | Seitenleiste bei Beiträgen |
| `th_sl_seite` | rechts, links, aus | rechts | layout | Seitenleiste bei Seiten |
| `th_sl_archiv` | rechts, links, aus | rechts | layout | Seitenleiste bei Archiven und Suche |
| `th_sl_mitlaufend` | janein | an | layout | Widgets in „Seitenleiste, mitlaufend“ bleiben beim Scrollen sichtbar |
| `th_nach_oben` | janein | an | layout | Kleiner „Nach oben“-Knopf unten rechts (erscheint nur beim Hochscrollen) |
| `th_beitrag_kategorien` | janein | aus | layout | Kategorien unter dem Beitragstitel (Datum: `th_beitrag_datum`, jetzt ebenfalls aus) |
| `th_toc_aktiv` | janein | an | layout | Inhaltsverzeichnis im Text zeigen |
| `th_toc_seiten` | janein | an | layout | Auch auf Seiten (nicht nur bei Beiträgen) |
| `th_toc_min` | zahl 2–10 | 4 | layout | Ab so vielen Überschriften |
| `th_toc_zu` | zahl 0–40 | 10 | layout | Verzeichnis ab so vielen Einträgen zunächst zugeklappt (0 = immer offen); lange Listen scrollen innen |
| `th_toc_ebenen` | 2, 3, 4 | 3 | layout | Tiefste Überschriftenebene (h2, h2–h3, h2–h4) |
| `th_titel_unter_bild` | janein | an | layout | Titelbild über dem Titel (aus: Titel zuerst, dann das Bild) |
| `th_leiste_wachsen` | janein | an | layout | Seitenleiste wächst bei langen Artikeln mit (inc/leiste-wachsen.php, js/th-leiste.js), höchstens 5 Produktplätze; ganz unten angeheftete Reserve (Beliebte Artikel, kurzes Inhaltsverzeichnis, optional Bild), nie höher als der Bildschirm, am Handy/unter dem Text aus |
| `th_leiste_bild` | bild | leer | layout | Bild in der angehefteten Reserve (optional) |
| `th_autorenbox` | janein | an | layout | Autorenbox unter Beiträgen (nur mit Profiltext des Autors; ersetzt StarBox, bei laufender StarBox still) |
| `th_autorenbox_foto` | bild | leer | layout | Foto der Autorenbox (Mediathek-ID); leer = Anfangsbuchstabe. Nie von Gravatar geladen |
| `th_toc_titel` | text | leer | layout | Titel des Verzeichnisses (leer = „Contents“ übersetzt) |
| `th_bausteine_immer` | janein | aus | layout | Sicherheitsschalter: alle Bausteine auf jeder Seite laden |
| `th_beitrag_titelbild` | janein | an | layout | Titelbild bei Beiträgen zeigen |
| `th_seite_titelbild` | janein | an | layout | Titelbild bei Seiten zeigen (oben, unter der Überschrift) |
| `th_beitrag_datum` | janein | aus | layout | Datum bei Beiträgen zeigen |
| `th_archiv_stil` | raster, liste | raster | layout | Archive und Suche |
| `th_sl_handy` | unten, auswahl, aus | unten | handy | Seitenleiste am Handy |
| `th_fuss_spalten` | zahl | 3 | fuss | Widget-Spalten im Footer |
| `th_fuss_copyright` | text | © {jahr} {name} | fuss | Copyright-Zeile ({jahr} = aktuelles Jahr, {name} = Seitentitel) |

Prüfung: Jede Einstellung läuft durch `tierhilfe_bereinige()` (Farbe → `sanitize_hex_color`, Zahl → auf min/max begrenzt,
Auswahl → nur erlaubte Schlüssel, URL → `esc_url_raw` nur http/https/mailto, Text → `sanitize_text_field`, Bild/Video → ganze Zahl,
Schriftdatei → nur Anhang mit Endung .woff2).
Ungültige Werte werden zum Standardwert. Gelesen wird immer über `tierhilfe_wert()`, also auch beim Ausgeben noch einmal geprüft.

## 5. CSS-Klassen

Alle Klassen des Themes beginnen mit `th-`. Aufbau nach BEM-Art: `th-block`, `th-block__teil`, `th-block--variante`. Zustände: `ist-offen`, `ist-gescrollt`, `ist-video`, `ist-mitlaufend`.

**Körper-Klassen** (an `<body>`, aus `inc/einrichtung.php`): `th-kopf-rechts|unten`, `th-kopf-mitlaufend`, `th-sl-rechts|links|aus`
(gilt für die aktuelle Seite), `th-sl-handy-unten|auswahl|aus`, `th-archiv-raster|liste`, `th-titel-serif|lokal`. Dazu `th-js` an `<html>`, sobald JavaScript läuft.

| Bereich | Klassen |
|---|---|
| Rahmen | `th-breit` (Seitenbreite mit Rand), `th-rahmen` (Raster Inhalt + Seitenleiste), `th-spalte`, `th-haupt`, `th-titel`, `th-listenkopf`, `th-listenkopf__text`, `th-leer` |
| Kopf | `th-kopf`, `th-kopf__innen`, `th-marke`, `th-marke__name`, `th-menue-knopf`, `th-nav`, `th-menue`, `th-unter-knopf`, `th-kopf__suche`, `th-kopf__knopf`, `th-sprunglink` |
| Knöpfe | `th-knopf`, `th-knopf--akzent`, `th-knopf--hell` (für dunkle Flächen); Block-Knöpfe (`wp-block-button__link`, `is-style-outline`) sehen gleich aus |
| Hero (`css/hero.css`) | `th-hero`, `th-hero--bild`, `th-hero--links`, `th-hero--mitte`, `th-hero__bild` (auch im `<picture>` mit Handy-Bild), `th-hero__video`, `th-hero__innen`, `th-hero__titel`, `th-hero__text`, `th-hero__knoepfe`, `th-hero__pause`, `th-welle`, `th-welle--hero`, `th-welle--fuss`; Daten am Hero: `data-th-video`, `data-th-webm`, `data-th-video-ab` |
| Startseite | `th-start`, `th-start__inhalt`, `th-abschnitt`, `th-abschnitt__titel` (mit Wellenlinie), `th-schritte`, `th-schritt`, `th-schritt__titel` |
| Karten | `th-karten` (Raster), `th-karte`, `th-karte__bild`, `th-karte__text`, `th-karte__titel`, `th-karte__link` (macht die ganze Karte klickbar), `th-karte__auszug` |
| Beitrag | `th-artikel`, `th-artikel__kopf`, `th-artikel__bild`, `th-infos`, `th-infos__kat`, `th-infos__trenner`, `th-inhalt` (Lesespalte; `alignwide`/`alignfull` laufen breiter), `th-seitenlinks`, `th-weiter`, `th-weiter__hinweis`, `th-weiter__titel`, `th-seitenzahlen` |
| Leinwand | `th-leinwand` (Inhalt ohne Breitenbegrenzung) |
| Seitenleiste | `th-seitenleiste`, `th-widget`, `th-widget__titel`, `th-seitenleiste__fest` (+ `ist-mitlaufend`), `th-handy` (selbst an Widgets vergeben: am Handy sichtbar bei „Nur Widgets mit th-handy“) |
| Lieblingsartikel | `th-favoriten`, `th-fav`, `th-fav__bild` (+ `th-fav__bild--leer`), `th-fav__titel` |
| Inhaltsverzeichnis | `th-toc` (Kasten, `<details>`), `th-toc__kopf`, `th-toc__titel`, `th-toc__schalter`, `th-toc__liste`, `th-toc__nr`; Widget `th-toc-widget` |
| Nach oben | `th-oben` (+ `ist-sichtbar`; ein Link `#top` aus `tierhilfe_nach_oben_knopf()` in `inc/laden.php`) |
| Suche | `th-suche`, `th-suche__feld`, `th-suche__knopf` |
| Footer | `th-fuss`, `th-fuss__spalten`, `th-fuss__spalten--1…4`, `th-fuss__spalte`, `th-fuss__ersatz`, `th-fuss__name`, `th-fuss__leiste`, `th-fuss__nav`, `th-fuss__menue`, `th-fuss__copyright` |
| Kommentare | `th-kommentare`, `th-kommentare__titel`, `th-kommentare__zu`, `th-kommentarliste` |
| Eigene Bausteine | `th-hinweis` (Partnerlink-Hinweis), `th-dank` + `sh-danke` (Dank-Karte), `th-dank__titel`, `th-dank__notiz` |
| Symbole | `th-symbol`, `th-symbol--suche|menue|runter|pfeil|pause|abspielen` (SVG, keine Icon-Schrift) |

**Fremde Klassen, die das Theme mitträgt** (Bausteine in `css/`, Abschnitt 9; Farben der Produktknöpfe bleiben, wie die Plugins sie testen):

| Herkunft | Klassen | Was das Theme tut |
|---|---|---|
| 1AB Affiliate Help | `sab-karten`, `sab-karte`, `sab-link`, `sab-produkt`, `sab-karte-btn`, `sab-text`, `sab-karte-ebay`, `sab-karte-rez`, `sab-hinweis` | Ecken und Schrift wie das Theme, Tippflächen 44 px, unter 480 px einspaltig |
| 1AB Weiterlesen / Popup | `ab1wl`, `#ab1p`, `ab1p-box`, `ab1p-h`, `ab1p-x`, `ab1p-k`, `ab1p-liste`, `ab1p-n` | Leitfarbe, Theme-Schrift, Schließen-Knopf und Links 44 px |
| Seitenfarben-Blöcke | `sm-box`, `sm-rec`, `sm-kicker`, `sm-prods`, `sm-prod`, `sm-pimg`, `sm-ptitle`, `sm-pbtns`, `sm-btn`, `sm-hint`, `sm-world` | Grundgestalt in Theme-Farben, damit das alte Zusätzliche CSS wegfallen kann |
| Hero-Blöcke | `fh-hero`, `mh-hero`, `al-hero`, `*-kachel*`, Links mit `btn`/`button` im Klassennamen | Fläche, Ecken, Pillen-Knöpfe, nie breiter als der Bildschirm |
| Dank-Karte alt | `sh-danke` | wie `th-dank` |
| Table of Contents Plus | `#toc_container`, `toc_title`, `toc_list`, `toc_number`, `toc_widget`, `toc_widget_list`, `toc_toggle` | Fläche, Leitfarbe, Tippflächen |
| Autorenbox (Theme) | `th-autor`, `th-autor__bild`, `th-autor__label`, `th-autor__name`, `th-autor__bio`, `th-autor__mehr` | Karte mit rundem Foto, Name, Profiltext, Link „alle Beiträge“ |
| StarBox | `abh_box`, `abh_tabs`, `abh_image`, `abh_name`, `abh_job`, `abh_description` | Fläche, runde Bilder, Tippflächen |
| WordPress-Blöcke | `is-layout-flex|grid|flow|constrained`, `is-content-justification-*`, `has-text-align-*`, `has-*-font-size` | Ersatz für das Inline-CSS „global-styles“ (Abschnitt 8) |
| WordPress-Palette | `has-<slug>-color`, `has-<slug>-background-color` (black, white, vivid-red, pale-cyan-blue … alle 12), Variablen `--wp--preset--color|spacing|font-size--*` | `css/farbklassen.css`: Originalfarben, Abstände und Größen wie bei WordPress |
| GeneratePress-Palette | `has-contrast|contrast-2|contrast-3|base|base-2|base-3|accent-color` / `-background-color`, Variablen `--contrast` … `--accent` | `css/farbklassen.css`: auf Theme-Farben gelegt (accent → Leitfarbe, contrast → Text, base → Fläche) |
| Neve-Palette | `has-neve-link-color|neve-link-hover|neve-text-color|nv-site-bg|nv-light-bg|nv-dark-bg|nv-text-dark-bg|nv-c-1|nv-c-2-…`, Variablen `--nv-*` | `css/farbklassen.css`: auf Theme-Farben gelegt (Link → Leitfarbe, dunkle Fläche → Footer-Farbe) |

## 6. Menüs, Widget-Bereiche, Vorlagen, Muster

- **Menüpositionen:** `primary` (Hauptmenü, 2 Ebenen) und `footer`. Der Name `primary` ist gewählt, damit WordPress beim Wechsel von GeneratePress, Neve oder Sparkling das Hauptmenü selbst zuordnet. Ohne Menü erscheint ein Ersatz (Start + erste 6 Seiten).
- **Widget-Bereiche:** `sidebar-1` (Seitenleiste; gleiche Kennung wie GeneratePress und Sparkling), `th-mitlaufend` (unter der Seitenleiste, bleibt beim Scrollen stehen), `footer-1` bis `footer-4`. Ohne Widgets: Seitenleiste zeigt Suche + Neueste Beiträge, Footer zeigt Seitenname + Untertitel.
- **Seitenvorlagen:** Standard, „Volle Breite (ohne Seitenleiste)“, „Leere Leinwand (nur Kopf und Fuß)“, „Video-Kopf“ (für Seiten und Beiträge: Hero mit Titel der Seite, Textauszug als Untertitel, Beitragsbild oder Hero-Bild als Standbild, Video aus dem Customizer; darunter Inhalt in voller Breite). Die Namen sind englisch im Code und in allen drei Sprachdateien übersetzt.
- **Startseite:** `th_start_modus` = `auto` (statische Seite wie heute, sonst Theme-Startseite), `seite`, `theme` (Hero, Inhalt der statischen Seite, Karten, „So hilfst du“).
- **Block-Muster** (Kategorie „Tierhilfe“): `tierhilfe/hinweis-partner`, `tierhilfe/dank-karte` (Klassen `sh-danke th-dank`, Links nach dem Einfügen eintragen).

## 7. Export und Import (für Claude ohne Klicken)

Format (JSON, unter 2 KB):

```json
{ "format": "tierhilfe-einstellungen", "theme_version": "1.0.0-beta", "seite": "schneckenhilfe.de",
  "werte": { "farbe_leit": "#1d6b4a", "radius": 16, "…": "…" },
  "einstellungen": { "farbpaket": "schnecke", "kopf_layout": "rechts", "…": "…" } }
```

- **Customizer:** Tierhilfe-Theme > Einstellungen sichern. Export als Textfeld mit „Als Datei herunterladen“; Import: JSON einfügen und „Veröffentlichen“. Kein eigenes Formular, kein AJAX: WordPress prüft Rechte und Nonce, jeder Wert wird einzeln geprüft.
- **WP-CLI:** lesen `wp eval 'echo wp_json_encode( tierhilfe_export_daten(), JSON_PRETTY_PRINT );'`; schreiben `wp eval 'tierhilfe_import_anwenden( json_decode( file_get_contents( "einstellungen.json" ), true ) );'`; einzelner Wert `wp theme mod set th_farbe_leit "#155a96"`.
- Bild- und Video-IDs werden nur übernommen, wenn der Export von derselben Seite stammt (`seite`). Unbekannte Schlüssel werden übergangen.

## 8. So ändert man etwas

- **Neuer Design-Wert:** in `inc/werte.php` → `tierhilfe_design_werte()` eintragen, in `style.css` Abschnitt 1 den Standard ergänzen und die Variable nutzen, hier in Abschnitt 2 eintragen. Customizer, Live-Vorschau und Export kommen von selbst.
- **Neues Farbpaket:** `tierhilfe_farbpakete()` und `tierhilfe_paket_der_seite()`; danach `vorschau/vorschau.js` angleichen (die Prüfung meldet Abweichungen).
- **Neuer fester Text:** englisch mit `__( '…', 'tierhilfe' )`, Übersetzung in alle drei `languages/*.l10n.php`.
- **Neuer Baustein:** Datei `css/<name>.css` mit Kopfkommentar anlegen, in `tierhilfe_bausteine()` (inc/bausteine.php) die Bedingung eintragen, hier in Abschnitt 9 ergänzen. Grenze je Baustein 8 KB.
- **Vor jeder Version:** `php theme/pruefung/pruefe-theme.php` (Größen, Kontraste, Schriften, fremde Hosts, PHP 7.4, Übersetzungen, Update-Datei), `phpcs --standard=theme/pruefung/phpcs.xml theme/tierhilfe` (WordPress-Regeln mit Sicherheitsteil, PHP 7.4–8.4) und `bash theme/pruefung/zip-bauen.sh` (ZIP + `update-tierhilfe.json`).

## 9. CSS-Aufteilung: Kern und Bausteine

Ziel: Jede Seite lädt nur das CSS, das sie zeigt. `style.css` ist der Kern (≤ 20 KB: Werte, Grundlagen, Knöpfe, Rahmen, Kopf und Menü,
Inhalt, Block-Grundlagen, Seitenleiste, Suche, Footer, Formulare). Alles andere liegt in `css/` und wird von `inc/bausteine.php` im Kopf
der Seite dazugenommen. Ausgeliefert wird **eine** Datei je Kombination: `uploads/tierhilfe/bausteine-<Kennung>.css` = Kern + Bausteine,
einmal geschrieben und danach vom Browser gecacht (Kennung aus Version, Namen und Änderungszeit; alte Dateien räumt das Backend nach einem
Update weg). So hat eine Seite eine CSS-Anfrage wie vorher. Seiten ohne Bausteine laden nur `style.css`. Kann nichts geschrieben werden,
kommen `style.css` und die Einzeldateien – nie fehlt CSS. Notschalter: Customizer > Layout > „Alle Bausteine immer laden“,
Filter `tierhilfe_bausteine` (einzelne erzwingen) und `tierhilfe_bausteine_buendeln` (Bündeln aus).

| Baustein | Größe | Wird geladen, wenn … |
|---|---|---|
| `hero.css` | 2,9 KB | Theme-Startseite mit Hero, Seitenvorlage „Video-Kopf“ oder `th-hero` im Inhalt |
| `start.css` | 1,3 KB | Theme-Startseite mit Karten oder „So hilfst du“ |
| `karten.css` | 1,6 KB | Blog, Archive, Suche, 404 oder Theme-Startseite (auch Listenkopf und „nichts gefunden“) |
| `kommentare.css` | 1,3 KB | Beitrag/Seite mit Kommentaren oder offenem Kommentarformular |
| `tabelle.css` | 0,5 KB | eine Tabelle im Inhalt oder in einem Widget |
| `muster.css` | 1,1 KB | `th-hinweis`, `th-dank` oder `sh-danke` im Inhalt oder in einem sichtbaren Widget |
| `farbklassen.css` | 6,0 KB | Farbklassen `has-…-color`, `var(--wp--preset…)`, `var(--contrast…)`, `var(--nv-…)` im Inhalt oder in Widgets |
| `sab.css` | 0,9 KB | Platzhalter `[amz_…]` oder Klassen `sab-` (1AB Affiliate Help) |
| `weiterlesen.css` | 0,6 KB | Beitrag und 1AB-Test-Statistik aktiv (Weiterlesen/Popup) oder `ab1wl`/`ab1p` im Inhalt |
| `sm.css` | 1,4 KB | Seitenfarben-Blöcke `sm-box`, `sm-prods` … |
| `endblock.css` | 7,1 KB | Endblock am Artikelende: `sm-world`, `sm-full` oder `sm-strip` im Inhalt (Kacheln, Streifen, Produktkästen, Wischleiste) |
| `endblock-tiere.css` | 4,6 KB | `sm-crawl` im Inhalt: die kriechenden Tiere (Aufbau, Berührung, kleine Bewegungen); am Handy ausgeblendet |
| `endblock-tiere2.css` | 6,0 KB | wie `endblock-tiere.css`: die Laufwege der fünf Tiere (zwei Dateien nur wegen der 8-KB-Grenze) |
| `hinweis.css` | 3,7 KB | Hinweis-Widget `uh-box` (Seitenleiste) oder Beitragsliste `sh-pop` (Footer) in einem sichtbaren Widget; dazu die Überschrift `h2.widget-title` von Hand gebauter HTML-Widgets |
| `hero-bloecke.css` | 0,9 KB | Klassen `fh-`, `mh-`, `al-` im Inhalt |
| `toc.css` | 1,7 KB | Wikipedia-artiges Verzeichnis (hängende Nummern). Einzelseite mit aktivem Table of Contents Plus, TOC-Widget aktiv oder `[toc`/`toc_` im Inhalt |
| `verzeichnis.css` | 2,4 KB | Das Theme-Inhaltsverzeichnis `th-toc` (Wikipedia-Stil, aufklappbar ohne Skript) und das Widget; Beitrag mit Einstellung „im Text“ oder aktives Widget. Ersetzt `toc.css`, sobald das Plugin aus ist |
| `video.css` | 1,6 KB | YouTube-Video im Text (`rh-yt`): Vorschaufläche mit Knopf, nach dem Klick iFrame (youtube-nocookie), `js/th-youtube.js`, Markup aus `inc/einbettung.php` |
| `autorenbox.css` | 2,2 KB | Die Theme-Autorenbox `th-autor` (Karte, Foto mit Ring, Akzentstrich; mobil mittig) bei Beiträgen mit Einstellung „Autorenbox“ |
| `starbox.css` | 0,6 KB | Beitrag mit aktiver StarBox oder `[starbox`/`abh_` im Inhalt. Fällt weg, sobald StarBox überall aus ist |
| `fuss-wunsch.css` | 0,4 KB | Im Customizer (Footer) ist ein Schlusswunsch eingetragen: mittig, kursiv, unter dem Fußmenü |
| `beitragsnav.css` | 1,4 KB | Einzelner Beitrag: „Entrada anterior / siguiente“ (`th-weiter`) als zwei helle Karten mit Pfeilen |
| `fuss.css` | 0,9 KB | Immer (der Fuß steht überall): Links im Fuß einheitlich dezent unterstrichen, beim Zeigen weiß mit goldener Linie |
| `kopf.css` | 1,5 KB | immer: Desktop-Kopfzeile, Menüpunkt mit Pfeil als eine Fläche, Such-Knopf kreisrund |
| `oben.css` | 1,0 KB | Einstellung „Nach oben“-Knopf an (Standard): der Knopf `th-oben` (44 px, halbtransparent, unten rechts); Skript `js/th-oben.js` (eigene kleine Datei, nur wenn an) |
| `seitenleiste.css` | 2,7 KB | Seitenleiste ist an: Aufbau der Spalte, mitlaufende Widgets und Handy-Auswahl (früher im Kern, dort Platz gespart), dazu weiße Karten mit weichem Schatten, Widget-Titel mit Farbstreifen, Pfeil-Listen, runde Suche (Farben aus `--th-leit`/`--th-akzent`) |
| `petition.css` | 1,6 KB | Unterschriftenliste: Shortcode `[th_petition…]` im Text oder Widget „Tierhilfe: Unterschriftenliste“ aktiv |
| `favoriten.css` | 1,2 KB | Widget „Tierhilfe: Lieblingsartikel“ (`th-favoriten`) ist aktiv: kleine Vorschaubilder neben dem Titel |
| `knoepfe.css` | 2,6 KB | zuletzt geladen, sobald Hinweis-Widget, Produktkarten, Endblock, Kommentare oder die Seitenleiste vorkommen: einheitliche Knöpfe (`uh-btn`, `sab-karte-btn`, `th-knopf`), Farben der Produktknöpfe bleiben |

Widgets zählen nur aus Bereichen, die auf der Seite sichtbar sind (Footer immer, Seitenleiste nur, wenn sie an ist).
Im Block-Editor sind alle Bausteine geladen, damit dort alles wie im Frontend aussieht.

### Lieblingsartikel im Fuß (seit 1.0.0-beta.7)

Das Widget „Tierhilfe: Lieblingsartikel“ (`inc/widget-favoriten.php`, Klasse `th-favoriten`, Liste `th-fav`) zeigt bis zu vier gewählte Beiträge oder Seiten mit 60-px-Vorschaubild und Titel. Titel und Artikel stellt man im Widget aus einer Liste ein; fehlt das Beitragsbild, erscheint ein ruhiges Feld (`th-fav__bild--leer`). Gedacht für den Fuß (statt langer Linklisten, ohne Spendenaufruf: der steht einmal in der Seitenleiste und auf der Seite „Transparenz und Unterstützung“).

### Zusätzliches CSS des vorigen Themes (seit 1.0.0-beta.3)

WordPress speichert „Zusätzliches CSS“ **je Theme**. Wer zu Tierhilfe wechselt, verliert damit das CSS des alten Themes still und leise
(so waren auf ayuda-babosas.com der Endblock und das Hinweis-Widget ungestaltet: riesige Tier- und Herzsymbole). Zwei Maßnahmen:

1. **Bekannte Stile sind jetzt Bausteine im Theme:** `endblock*.css` (Endblock `sm-*`) und `hinweis.css` (Hinweis-Widget `uh-*`, Footer-Liste
   `sh-pop`). Sie stammen aus dem Zusätzlichen CSS von Neve/GeneratePress, sind aufgeräumt und werden nur geladen, wenn die Klassen vorkommen.
   Das Zusätzliche CSS dafür wird nicht mehr gebraucht.
2. **Hinweis beim Wechsel (`inc/vorheriges-css.php`):** Beim Aktivieren merkt sich das Theme, ob das vorige Theme Zusätzliches CSS hatte.
   Das Backend zeigt dann (nur Leuten mit dem Recht „Themes bearbeiten“) einen Hinweis mit **„In Tierhilfe übernehmen“** (hängt das alte CSS mit
   Kopfkommentar an das Zusätzliche CSS von Tierhilfe an und öffnet es im Customizer zur Kontrolle) und **„Hinweis ausblenden“**. Es geschieht nichts
   von selbst, das CSS des alten Themes bleibt unberührt. Hat Tierhilfe schon eigenes Zusätzliches CSS, kommt kein Hinweis.

Test ohne WordPress: `php theme/pruefung/test-bausteine-und-altes-css.php`.

## 10. Updates über GitHub

`inc/updater.php` (nur im Backend, im WordPress-Hintergrundlauf und mit WP-CLI geladen, nie im Frontend):
- liest höchstens alle 12 Stunden (oder bei „Erneut prüfen“) `update-tierhilfe.json` aus dem Repo, nur für angemeldete Leute mit dem Recht
  „Themes aktualisieren“. Der Hintergrundlauf fragt nie selbst, er nutzt das gemerkte Ergebnis.
- Format: `{"version":"1.0.0-beta.7","zip":"https://github.com/Aleeeb/schlanke-amazon-box-/raw/theme-tierhilfe/theme/tierhilfe-1.0.0-beta.7.zip","sha256":"…"}`.
  Das ZIP muss aus diesem Repo kommen, die Summe muss da sein (64 Hex-Zeichen), sonst wird nichts gemeldet.
- prüft das heruntergeladene ZIP mit SHA-256, bevor WordPress es auspackt; stimmt die Summe nicht, wird nichts installiert.
- Beta: Die JSON-Datei liegt im Branch `theme-tierhilfe`. Nach dem Zusammenführen in `main` in wp-config.php
  `define( 'TIERHILFE_UPDATE_JSON', 'https://raw.githubusercontent.com/Aleeeb/schlanke-amazon-box-/main/update-tierhilfe.json' );`
  setzen (oder die Adresse in `inc/updater.php` ändern). Abschalten: `define( 'TIERHILFE_UPDATE_AUS', true );`.
- Neue Version veröffentlichen: Version in `style.css` erhöhen, `bash theme/pruefung/zip-bauen.sh` (baut ZIP und schreibt
  `update-tierhilfe.json` mit Summe), beides committen und pushen.

### Inhaltsverzeichnis vom Theme (seit 1.0.0-beta.15, Anker mit „8211“ für „–“ wie beim Plugin)

`inc/inhaltsverzeichnis.php` hängt sich mit Priorität 200 an `the_content` (nach Kurzcodes und nach dem Weiterlesen-Kasten). Es liest `h2` bis `h4` (Standard `h2`/`h3`), setzt `id`-Sprungmarken an die Überschriften und fügt das Verzeichnis vor der ersten Überschrift ein, wenn mindestens `th_toc_min` (4) da sind.

- **Sprungmarken wie beim Plugin:** Akzente und Satzzeichen weg, Leerzeichen zu `_`, Groß-/Kleinschreibung bleibt (`¿Cómo puedes…?` → `Como_puedes…`), doppelte bekommen `_2`. Alte Links `#Anker` gehen weiter. Hat eine Überschrift schon eine `id`, bleibt sie.
- **Für Suchmaschinen:** `<div role="navigation" data-nosnippet>` mit echten Links `#sprungmarke`, genau wie das Plugin. Die Abschnitte können weiter als „Sprung zu“-Links erscheinen.
- **Ohne Skript:** Auf- und Zuklappen macht `<details open>`; „[hide]“/„[show]“ sind zwei Spans, die per CSS wechseln.
- **`[no_toc]`** im Text schaltet das Verzeichnis ab (wie beim Plugin). Läuft das Plugin noch (der Text enthält schon `id="toc_container"`), bleibt das Theme stumm.
- **Widget** „Tierhilfe: Inhaltsverzeichnis“ zeigt dieselben Einträge in der Seitenleiste (leer, wenn die Seite keins hat).
- Test: `php theme/pruefung/test-inhaltsverzeichnis.php`.

## Seitenleiste mischen (beta.23)
`inc/seitenleiste-mix.php`: Das Widget „Naturschutz-Boxen“ (Plugin 1AB SEO) wird in „sidebar-1“ nicht als eine lange Karte gezeigt, sondern je Organisation als eigene Karte (Logo, Knöpfe) gleichmäßig zwischen die anderen Widgets verteilt. Dazu die Karte „Meistgelesen in dieser Woche“ (drei Artikel der letzten 7 Tage aus der Tabelle des Statistik-Plugins, 6 Stunden zwischengespeichert, ohne Daten unsichtbar). Abschalten: Filter `tierhilfe_seitenleiste_mix` bzw. `tierhilfe_meistgelesen` auf false.

## Tippflächen am Handy (beta.24)
Quellenzahlen (`.ab-fn__link`) haben bei grobem Zeiger eine unsichtbare Tippfläche (+15/+9 px) und eine helle Marke; „Nach oben“ ist 52 px groß, mit Tippfläche rundherum und eigenem Klick-Skript (scrollt sofort nach oben).

## Startseite ohne Inhaltsverzeichnis (beta.25)
`tierhilfe_toc_gefragt()` gibt auf der Startseite immer false zurück; Beiträge und Seiten behalten ihr Verzeichnis.

## Video-Vorschau und Autorenbox (beta.26)
YouTube-Platzhalter zeigen ein Vorschaubild, das der Server einmalig nach uploads/rh-yt/ lädt (Besucher fragen vor dem Klick nichts bei YouTube an). Autorenbox des Plugins 1AB SEO: `.ab-autor__medium{flex:none}` verhindert das Quetschen des Fotos.

## Video-Vorschau wählen (beta.27)
Standard ist das von YouTube gewählte Vorschaubild. Je Video im Platzhalter überschreibbar: `data-frame="1|2|3"` (Standbild bei 25/50/75 %) oder `data-bild="Mediathek-Nummer oder Adresse"` (eigenes Bild). Das erste Einzelbild eines Videos bietet YouTube nicht an.

## Rücksprung von der Quellenliste (beta.29)
`js/th-quellen.js` (nur Einzelseiten): Jede Quellenzahl im Text erhält eine Sprungmarke, jeder Eintrag der Quellenliste einen einzigen Pfeil „↑“, der an die Stelle zurückführt, von der man kam (sonst an die erste Fundstelle). Vorher gab es am Desktop keinen Weg zurück außer dem Browser-Zurück-Knopf.

## Kartenblock mit Überschrift (beta.30, überarbeitet in beta.32)
Jeder `[amz_karten]`-Block im Artikel bekommt davor `<p class="th-karten-kopf"><strong>Titel</strong></p>` (Querbalken in der Leitfarbe mit Überschrift, ohne „Anzeige“-Etikett). Der Block darunter ist gerahmt (`css/sab.css`), die beiden bilden eine abgesetzte Einheit. Die Überschrift nennt den Nutzen im Abschnitt (z. B. „Zum Abdichten: Edelstahlwolle und Drahtgeflecht“).

## Keine Hinweise im Video-Platzhalter und am Kartenblock (beta.31)
Auf Wunsch entfallen das Etikett „Anzeige“ am Kartenbalken und der Satz im Video-Platzhalter („Data is sent to YouTube only after you click“). Technisch ändert sich nichts: Das Video lädt weiter erst beim Klick, das Vorschaubild liegt auf dem eigenen Server.

## Kartenblock dezenter, eBay-Suche (beta.32)
`css/sab.css`: Der Block wirkt ruhiger. Davor und danach je 4 rem Weißraum, die Überschrift ist eine kleine Kapitälchen-Zeile mit feiner Querlinie (kein Balken, kein Rahmen). Knöpfe sind klein und als Umriss gestaltet (Farbe der Leitfarbe), nicht mehr volle Breite und Vollfläche. Der eBay-Link („oder bei eBay suchen“) ist ein leiser Textlink unter dem Knopf.
Im Artikel trägt jede `[amz_karte]` `ebay="1" suche="…" ebay_text="oder bei eBay suchen"`. Das Plugin baut daraus eine eBay-**Suche** (nicht ein einzelnes Produkt) mit der Kampagnen-ID aus Einstellungen → „eBay-Kampagnen-IDs“. Der Suchbegriff steht kurz und allgemein im Artikel (z. B. „Edelstahlwolle Mäuse“), weil der Amazon-Produkttitel zu lang und markenbezogen wäre.

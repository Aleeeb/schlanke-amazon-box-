# DESIGN.md – Theme „Tierhilfe“ 1.0.0-beta

Diese Datei beschreibt alle Design-Werte, CSS-Klassen, Vorlagen und Einstellungen des Themes.
Sie ist für Menschen und für Claude gedacht: Wer etwas ändern will, findet hier, **wo** es steht.

Grundsatz (Anforderungsprofil 28.11.): Sicherheit und Tempo > Funktion > Ästhetik.
Alles Sichtbare hängt an den Design-Werten unten. Wer sie ändert (Customizer, Export/Import oder Datei), ändert die ganze Seite stimmig.

## 1. Dateien und ihre Aufgabe

| Datei | Aufgabe |
|---|---|
| `style.css` | Die eine CSS-Datei (≤ 30 KB), 14 Abschnitte, mit Standardwerten aller Variablen |
| `functions.php` | Lädt nur die Teile aus `inc/` |
| `inc/werte.php` | **Die eine Quelle:** Design-Werte, Farbpakete, Optionen, Prüffunktionen, CSS-Variablen |
| `inc/einrichtung.php` | Theme-Funktionen, Menüpositionen, Widget-Bereiche, Körper-Klassen, Seitenleisten-Position |
| `inc/laden.php` | CSS/JS einbinden, CSS-Variablen inline (einziges Inline-CSS), Emoji/oEmbed/jquery-migrate aus, Block-CSS nur für genutzte Blöcke |
| `inc/zusatz-css.php` | „Zusätzliches CSS“ wird als gecachte Datei `uploads/tierhilfe/zusatz-css-<Blog>.css` ausgeliefert |
| `inc/vorlagen.php` | Kleine Ausgabe-Funktionen: Symbole, Welle, Logo, Menü, Untermenü-Knöpfe, Beitrags-Infos, Copyright |
| `inc/muster.php` | Block-Muster „Hinweis: Partnerlinks“ und „Dank-Karte“ |
| `inc/customizer.php` | Customizer-Bereich „Tierhilfe-Theme“, Live-Vorschau, Export/Import |
| `inc/class-tierhilfe-export-control.php` | Anzeige-Feld für den Export (nur im Customizer geladen) |
| `header.php`, `footer.php`, `sidebar.php`, `searchform.php`, `comments.php` | Kopf, Fuß, Seitenleiste, Suche, Kommentare |
| `index.php` | Blog, Archive, Suche (Karten als Raster oder Liste) |
| `single.php`, `page.php`, `404.php`, `front-page.php` | Beitrag, Seite, Fehlerseite, Startseite |
| `page-templates/volle-breite.php` | Seitenvorlage „Volle Breite (ohne Seitenleiste)“ (auch für Beiträge) |
| `page-templates/leinwand.php` | Seitenvorlage „Leere Leinwand (nur Kopf und Fuß)“ für Startseiten aus eigenen Blöcken |
| `template-parts/hero.php`, `karte.php`, `seite.php` | Hero der Theme-Startseite, eine Karte, Inhalt einer Seite |
| `js/th-start.js` | Einziges Frontend-Skript (≤ 3 KB, defer): Handy-Menü, Untermenüs, Kopf beim Scrollen, Hero-Video |
| `js/th-customizer-vorschau.js`, `js/th-customizer-steuerung.js` | Nur im Customizer: Live-Vorschau, Farbpakete, Export-Download |
| `languages/de_DE.l10n.php`, `es_ES…`, `fr_FR…` | Übersetzungen (lesbares PHP-Format von WordPress 6.5+); Ausgangstexte sind Englisch |
| `fonts/` | Platz für eine eigene Schrift `tierhilfe.woff2` (≤ 60 KB, variabel). Leer = Systemschrift |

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

**Schriften:** `system` = Systemschrift (Standard, am schnellsten), `serif` = warme Serifenschrift aus Systemschriften,
`lokal` = Datei `fonts/tierhilfe.woff2` (nie von fremden Servern). Für Überschriften setzt `serif` zusätzlich die Körper-Klasse `th-titel-serif`.

## 3. Farbpakete (Vorlagen je Seite)

Ein Klick im Customizer (Farben > Farbpaket) setzt alle Farbfelder; danach ist jede Farbe frei änderbar.
Ohne Einstellung erkennt das Theme die Seite an der Adresse und nimmt das passende Paket.

| Paket | Seiten | Leitfarbe | Akzent | Fläche | Fläche 2 | Footer |
|---|---|---|---|---|---|---|
| `schnecke` | schneckenhilfe.de, slughelp.com, ayuda-babosas.com, aide-limaces.info | Waldgrün #1d6b4a | Sonnengelb #f2b84b | Leinen #f4efe4 | Salbei #e7efe7 | #173f30 |
| `feder` | federhilfe.de | Himmelblau #155a96 | Rotkehlchen-Orange #e8833a | Morgennebel #eef3f8 | #f6efe6 | #12395e |
| `zecke` | zeckenhilfe.de | Moosgrün #4a6a1f (Vorschlag) | Mohnrot #c8372d (Text weiß) | #f2f0e4 | #eaf0e0 | #2b3f16 |
| `maulwurf` | maulwurfhilfe.de | Erdbraun #6b4a2e (heute Dunkelblau #0F248C) | Klee-Grün #7bb662 | #f5eee5 | #eaf1e4 | #3a2818 |
| `achtsam` | hilftachtsam.de | Lotusblau #2f5aae | Lavendel #b9a6e3 | #f1f0f8 | #f6f1ea | #1e3566 |

Gemeinsam in allen Paketen: Hintergrund #fffcf7 (warmes Weiß), Text #1f2a24, leiser Text #545e58, Linien #e2dccf, Text auf Leitfarbe weiß.
Alle Pakete erfüllen WCAG AA (Text mindestens 4,5 : 1); schwächstes Paar je Paket 5,1 bis 5,9 : 1 (Messung: `theme/pruefung/pruefe-theme.php`).

## 4. Weitere Einstellungen (keine CSS-Variablen)

| Einstellung | Werte | Standard | Customizer | Bedeutung |
|---|---|---|---|---|
| `th_farbpaket` | schnecke, feder, zecke, maulwurf, achtsam | schnecke | farben | Farbpaket (setzt alle Farben, danach frei anpassbar) |
| `th_kopf_layout` | rechts, unten | rechts | kopf | Aufbau des Kopfes |
| `th_kopf_suche` | janein | an | kopf | Suche im Kopf zeigen |
| `th_kopf_knopf_text` | text | (leer) | kopf | Knopf im Kopf: Text (leer = kein Knopf) |
| `th_kopf_knopf_url` | url | (leer) | kopf | Knopf im Kopf: Link |
| `th_kopf_mitlaufend` | janein | an | kopf | Kopf bleibt beim Scrollen stehen |
| `th_start_modus` | auto, seite, theme | auto | hero | Startseite |
| `th_hero_an` | janein | an | hero | Hero auf der Theme-Startseite zeigen |
| `th_hero_bild` | bild | 0 | hero | Hero-Bild (auch Standbild für das Video) |
| `th_hero_titel` | text | (leer) | hero | Hero-Überschrift (leer = Seitentitel) |
| `th_hero_text` | textlang | (leer) | hero | Hero-Text (leer = Untertitel der Seite) |
| `th_hero_knopf1_text` | text | (leer) | hero | Knopf 1: Text |
| `th_hero_knopf1_url` | url | (leer) | hero | Knopf 1: Link |
| `th_hero_knopf2_text` | text | (leer) | hero | Knopf 2: Text |
| `th_hero_knopf2_url` | url | (leer) | hero | Knopf 2: Link |
| `th_hero_video_an` | janein | aus | hero | Hintergrundvideo abspielen |
| `th_hero_video` | video | 0 | hero | Videodatei (MP4 oder WebM, stumm, 10–20 s, am besten ≤ 2 MB) |
| `th_hero_video_ab` | zahl | 768 | hero | Video erst ab dieser Bildschirmbreite (px) |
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
| `th_beitrag_titelbild` | janein | an | layout | Titelbild bei Beiträgen zeigen |
| `th_beitrag_datum` | janein | an | layout | Datum bei Beiträgen zeigen |
| `th_archiv_stil` | raster, liste | raster | layout | Archive und Suche |
| `th_sl_handy` | unten, auswahl, aus | unten | handy | Seitenleiste am Handy |
| `th_fuss_spalten` | zahl | 3 | fuss | Widget-Spalten im Footer |
| `th_fuss_copyright` | text | © {jahr} {name} | fuss | Copyright-Zeile ({jahr} = aktuelles Jahr, {name} = Seitentitel) |

Prüfung: Jede Einstellung läuft durch `tierhilfe_bereinige()` (Farbe → `sanitize_hex_color`, Zahl → auf min/max begrenzt,
Auswahl → nur erlaubte Schlüssel, URL → `esc_url_raw` nur http/https/mailto, Text → `sanitize_text_field`, Bild/Video → ganze Zahl).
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
| Hero | `th-hero`, `th-hero--bild`, `th-hero__bild`, `th-hero__video`, `th-hero__innen`, `th-hero__titel`, `th-hero__text`, `th-hero__knoepfe`, `th-hero__pause`, `th-welle`, `th-welle--hero`, `th-welle--fuss` |
| Startseite | `th-start`, `th-start__inhalt`, `th-abschnitt`, `th-abschnitt__titel` (mit Wellenlinie), `th-schritte`, `th-schritt`, `th-schritt__titel` |
| Karten | `th-karten` (Raster), `th-karte`, `th-karte__bild`, `th-karte__text`, `th-karte__titel`, `th-karte__link` (macht die ganze Karte klickbar), `th-karte__auszug` |
| Beitrag | `th-artikel`, `th-artikel__kopf`, `th-artikel__bild`, `th-infos`, `th-infos__kat`, `th-infos__trenner`, `th-inhalt` (Lesespalte; `alignwide`/`alignfull` laufen breiter), `th-seitenlinks`, `th-weiter`, `th-weiter__hinweis`, `th-weiter__titel`, `th-seitenzahlen` |
| Leinwand | `th-leinwand` (Inhalt ohne Breitenbegrenzung) |
| Seitenleiste | `th-seitenleiste`, `th-widget`, `th-widget__titel`, `th-seitenleiste__fest` (+ `ist-mitlaufend`), `th-handy` (selbst an Widgets vergeben: am Handy sichtbar bei „Nur Widgets mit th-handy“) |
| Suche | `th-suche`, `th-suche__feld`, `th-suche__knopf` |
| Footer | `th-fuss`, `th-fuss__spalten`, `th-fuss__spalten--1…4`, `th-fuss__spalte`, `th-fuss__ersatz`, `th-fuss__name`, `th-fuss__leiste`, `th-fuss__nav`, `th-fuss__menue`, `th-fuss__copyright` |
| Kommentare | `th-kommentare`, `th-kommentare__titel`, `th-kommentare__zu`, `th-kommentarliste` |
| Eigene Bausteine | `th-hinweis` (Partnerlink-Hinweis), `th-dank` + `sh-danke` (Dank-Karte), `th-dank__titel`, `th-dank__notiz` |
| Symbole | `th-symbol`, `th-symbol--suche|menue|runter|pfeil|pause|abspielen` (SVG, keine Icon-Schrift) |

**Fremde Klassen, die das Theme mitträgt** (Abschnitt 13 in `style.css`; Farben der Produktknöpfe bleiben, wie die Plugins sie testen):

| Herkunft | Klassen | Was das Theme tut |
|---|---|---|
| 1AB Affiliate Help | `sab-karten`, `sab-karte`, `sab-link`, `sab-produkt`, `sab-karte-btn`, `sab-text`, `sab-karte-ebay`, `sab-karte-rez`, `sab-hinweis` | Ecken und Schrift wie das Theme, Tippflächen 44 px, unter 480 px einspaltig |
| 1AB Weiterlesen / Popup | `ab1wl`, `#ab1p`, `ab1p-box`, `ab1p-h`, `ab1p-x`, `ab1p-k`, `ab1p-liste`, `ab1p-n` | Leitfarbe, Theme-Schrift, Schließen-Knopf und Links 44 px |
| Seitenfarben-Blöcke | `sm-box`, `sm-rec`, `sm-kicker`, `sm-prods`, `sm-prod`, `sm-pimg`, `sm-ptitle`, `sm-pbtns`, `sm-btn`, `sm-hint`, `sm-world` | Grundgestalt in Theme-Farben, damit das alte Zusätzliche CSS wegfallen kann |
| Hero-Blöcke | `fh-hero`, `mh-hero`, `al-hero`, `*-kachel*`, Links mit `btn`/`button` im Klassennamen | Fläche, Ecken, Pillen-Knöpfe, nie breiter als der Bildschirm |
| Dank-Karte alt | `sh-danke` | wie `th-dank` |
| Table of Contents Plus | `#toc_container`, `toc_title`, `toc_list`, `toc_number`, `toc_widget`, `toc_widget_list`, `toc_toggle` | Fläche, Leitfarbe, Tippflächen |
| StarBox | `abh_box`, `abh_tabs`, `abh_image`, `abh_name`, `abh_job`, `abh_description` | Fläche, runde Bilder, Tippflächen |
| WordPress-Blöcke | `is-layout-flex|grid|flow|constrained`, `is-content-justification-*`, `has-text-align-*`, `has-*-font-size` | Ersatz für das Inline-CSS „global-styles“ (Abschnitt 8) |

## 6. Menüs, Widget-Bereiche, Vorlagen, Muster

- **Menüpositionen:** `primary` (Hauptmenü, 2 Ebenen) und `footer`. Der Name `primary` ist gewählt, damit WordPress beim Wechsel von GeneratePress, Neve oder Sparkling das Hauptmenü selbst zuordnet. Ohne Menü erscheint ein Ersatz (Start + erste 6 Seiten).
- **Widget-Bereiche:** `sidebar-1` (Seitenleiste; gleiche Kennung wie GeneratePress und Sparkling), `th-mitlaufend` (unter der Seitenleiste, bleibt beim Scrollen stehen), `footer-1` bis `footer-4`. Ohne Widgets: Seitenleiste zeigt Suche + Neueste Beiträge, Footer zeigt Seitenname + Untertitel.
- **Seitenvorlagen:** Standard, „Volle Breite (ohne Seitenleiste)“, „Leere Leinwand (nur Kopf und Fuß)“.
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
- **Vor jeder Version:** `php theme/pruefung/pruefe-theme.php` (Größen, Kontraste, fremde Hosts, Übersetzungen) und `phpcs --standard=theme/pruefung/phpcs.xml theme/tierhilfe` (WordPress-Regeln mit Sicherheitsteil, PHP 7.4–8.4).

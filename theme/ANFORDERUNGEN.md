Anforderungsprofil Theme „Tierhilfe“
Nov 28, 2026 · @1ablight
Ziele und Rangfolge
Ein schlankes, klassisches WordPress-Theme für alle 8 Seiten, das sie so darstellt, wie sie heute sind, nur schneller, sicherer und schöner. Bei jedem Zielkonflikt gilt diese Rangfolge:
Sicherheit und Tempo. Keine Angriffsfläche, kein Fehler darf eine Seite lahmlegen, jede Seite lädt mobil schnell.
Funktion. Alles, was die Seiten heute zeigen, funktioniert weiter: Menüs, Seitenleisten, Widgets, Footer, die Karten und Blöcke der eigenen Plugins.
Ästhetik. Ruhig, naturnah und modern, mit freundlichen Farbakzenten. Professionell, nichts wirkt billig.
Dazu kommen zwei Arbeitsziele: Alles Wichtige ist im Customizer einstellbar, und Claude kann das Theme später leicht lesen, ändern und je Seite anpassen. Was die Seiten nicht brauchen, kommt nicht hinein.
Bestand: was die Seiten heute nutzen
Die 8 Seiten laufen auf drei fremden Themes und tragen je 74–106 KB zusätzliches CSS inline im Kopf jeder Seite. Funktion kommt fast ganz aus Widgets, Menüs, eigenen HTML-Blöcken und den drei 1AB-Plugins, nicht aus dem Theme. Erhoben am 28.11. im Frontend (Startseite und ein Beitrag je Seite).
| Seite | Theme | Inline-CSS | Hauptmenü (oben/gesamt) | Seitenleiste | Footer | Startseite |
|---|---|---|---|---|---|---|
| schneckenhilfe.de | GeneratePress + GP Premium | 80–104 KB | 6 / 57 | 24 Widgets, ca. 9.000 px | 8 Widgets, 46 Links | Hero (eigener Block) |
| federhilfe.de | GeneratePress | 88 KB | 7 / 61 | 20 Widgets | 11 Widgets, 35 Links + 5 Rechtslinks | Hero fh- mit Kacheln |
| zeckenhilfe.de | GeneratePress | ähnlich Schnecke | Infos 14, Wespen 13 Unterpunkte | Doppelungen | wie Schnecke | Hero |
| maulwurfhilfe.de | Sparkling (Colorlib) | 78–106 KB | 7 / 38 | 17 Widgets, 6.200 px | nur Footer-Menü, 6 Links | Seitenvorlage „Blöcke“ mit mh- Hero, Kacheln, Schritten |
| hilftachtsam.de | Neve | 74 KB | Neve-Menü | auf Start keine | 10 Widgets, 52 Links, Termine | Hero |
| slughelp.com | GeneratePress | ähnlich | englisch | wie Schnecke | wie Schnecke | Hero |
| ayuda-babosas.com | Neve | ähnlich | spanisch | Footer-Menüs | Menüs | Hero |
| aide-limaces.info | Neve | 76 KB | 3 Menüs im Footer | keine | 3 Menüs | großer Hero al-hero mit Hintergrund (411 px) |

Widget-Arten in den Seitenleisten: Suche, Navigationsmenü (5–13 Stück je Seite), eigene HTML-/Block-Widgets (Über uns, Mitglied werden, Spenden, Buchtipps, Partnerlogos), Neueste Beiträge, Kategorien, Inhaltsverzeichnis-Widget (Table of Contents Plus).
Bausteine im Inhalt, die das Theme mittragen muss: Produktkarten sab-* (1AB Affiliate Help), Weiterlesen-Kasten und Popup ab1wl/ab1p (1AB-Test-Statistik), Seitenfarben-Blöcke sm-*, Dank-Karte sh-danke, Hero-Blöcke fh-/mh-/al-, Inhaltsverzeichnis toc_*, Autorenbox StarBox, Kommentare.
Fremde Plugins im Frontend: Yoast SEO, Table of Contents Plus, StarBox, VG Wort Metis, Code Snippets, WP-Optimize, Akismet. Schriften heute: Systemschrift (GeneratePress), Arial (Neve), Open Sans als Webfont (Sparkling). Grundschrift 14–19 px.
Muss-Anforderungen je Bereich
Das Theme stellt jede heutige Seite ohne Inhaltsänderung dar: gleiche Menüs, gleiche Widgets, gleiche Blöcke. Neu ist nur die Hülle.
| Bereich | Muss | Einstellbar im Customizer |
|---|---|---|
| Kopf | Logo (Bild oder Text), Seitentitel, Hauptmenü rechts oder darunter, optional Suche und ein Knopf (z. B. „Spenden“); bleibt beim Scrollen optional schmal stehen | Logo-Breite, Ausrichtung, Suche an/aus, Knopf-Text und -Ziel, mitlaufend an/aus |
| Hauptmenü | 2 Ebenen, Aufklappen per Tastatur und Touch, Handy-Menü als ausfahrbare Leiste ohne Bibliothek, Tippflächen ≥ 44 px | Menüposition „Hauptmenü“ |
| Startseite | Wahlweise statische Seite mit eigenen Blöcken (wie heute) oder Theme-Startseite mit Hero, Kacheln, „So hilfst du“ | Hero an/aus, Bild, Video, Titel, Text, 2 Knöpfe, Höhe, Abdunklung |
| Video-Header | Kurzes stummes Schleifenvideo (MP4/WebM, empfohlen ≤ 2 MB, 10–20 s) hinter dem Hero. Erst Standbild, Video lädt nach dem Seitenaufbau; nie auf Handy mit Datensparmodus, nie bei „Bewegung reduzieren“; Pause-Knopf | Videodatei, Standbild, nur ab Bildschirmbreite X, an/aus |
| Seitenleiste | Widget-Bereich rechts, wahlweise links oder aus; je Seitentyp (Beitrag, Seite, Archiv) getrennt schaltbar; am Handy unter dem Text oder nur ausgewählte Widgets; letzte Widgets optional mitlaufend | Position, Breite, Handy-Verhalten, mitlaufend an/aus |
| Widgets | Alle WordPress-Kern-Widgets und Block-Widgets sauber gestaltet: Suche, Menü, Neueste Beiträge, Kategorien, eigenes HTML, Bild; Inhaltsverzeichnis-Widget von TOC+ | – |
| Footer | 1–4 Widget-Spalten, darunter Footer-Menü und Copyright-Zeile mit Jahr automatisch, kein Theme-Credit | Spaltenzahl, Copyright-Text |
| Beitrag/Seite | Lesespalte 65–72 Zeichen, Bilder und breite Blöcke dürfen breiter laufen, Titelbild optional, Datum optional, Kommentare, Autorenbox (StarBox) darunter | Titelbild an/aus, Datum an/aus, Seitenleiste je Typ |
| Archive und Suche | Kartenraster mit Bild, Titel, Auszug; Seitenzahlen | Raster oder Liste |
| Seitenvorlagen | Standard, Volle Breite ohne Seitenleiste, Leere Leinwand (nur Kopf und Fuß) für Startseiten mit eigenen Blöcken | – |
| Plugins | 1AB-Karten, Weiterlesen, Popup, TOC+, StarBox, Yoast, VG Wort laufen unverändert; Theme liefert Farb-Variablen, die sie nutzen können | – |
| Eigene Bausteine | Hinweis-Box (Partnerlinks) und Dank-Karte als fertige Block-Muster statt CSS je Seite | Texte über das Muster |
| Sprachen | Alle festen Texte übersetzbar, Deutsch, Englisch, Spanisch, Französisch mitgeliefert | – |
| Barrierefreiheit | Sprunglink, sichtbarer Fokus, Kontrast mindestens AA, ein H1 je Seite | – |

Sicherheit, Tempo, Fehlerfestigkeit
Diese Grenzen gelten als harte Abnahme: Eine Version, die eine davon reißt, wird nicht veröffentlicht.
| Ziel | Grenze | Prüfung vor jeder Version |
|---|---|---|
| CSS des Themes | eine Datei, ≤ 30 KB unkomprimiert, kein Inline-CSS außer Farb-Variablen (≤ 2 KB) | Größe im Build gemessen |
| JavaScript des Themes | ≤ 3 KB, ohne jQuery, lädt verzögert (defer); Seite funktioniert ohne JS | Größe gemessen, Menü ohne JS getestet |
| Schriften | Systemschrift als Standard; wahlweise eine lokale Variable Font (WOFF2, ≤ 60 KB), nie von Google geladen | keine fremden Hosts im Quelltext |
| Ladezeit | Lighthouse mobil ≥ 95, LCP < 2 s, CLS < 0,05 auf Start und Beitrag | Messung auf der Testseite |
| Unnötige WordPress-Dateien | Emoji-Skript, oEmbed-Skript, jquery-migrate im Frontend aus; Block-CSS nur für genutzte Blöcke | Quelltext-Prüfung |
| Ausgaben | jede Ausgabe escaped (esc_html, esc_attr, esc_url, wp_kses_post) | automatischer Code-Check (PHPCS WordPress-Regeln, Sicherheitsteil) |
| Eingaben | jede Customizer-Einstellung mit eigener Prüffunktion (Zahl, Farbe, Auswahl, URL); keine eigenen Formulare, keine AJAX-Endpunkte, keine Datei-Uploads außer über die Mediathek | Test mit ungültigen Werten |
| Kein fremder Code | keine eingebundenen Bibliotheken, Frameworks oder externen Aufrufe; keine Telemetrie | Abhängigkeitsliste leer |
| Fehlerfestigkeit | fehlt ein Plugin, ein Menü, ein Bild oder ein Widget, zeigt das Theme einen sinnvollen Ersatz statt eines Fehlers; PHP 7.4 bis 8.4 ohne Warnung | Test ohne Plugins, ohne Menüs, mit PHP 8.4 und WP_DEBUG |
| Updates | über das GitHub-Repo mit Prüfsumme wie die Plugins; Kind-Theme nicht nötig, weil Anpassungen im Customizer liegen | Prüfsumme gegen veröffentlichtes ZIP |

Gestaltung
Ruhig und naturnah als Grundton, freundliche Farbe nur als Akzent: viel Weißraum, warme helle Flächen, weiche Ecken und eine kräftige Leitfarbe je Seite für Knöpfe, Links und Markierungen.
Flächen: warmes Weiß als Hintergrund, Karten und Seitenleiste auf einem zarten Naturton (Leinen, Salbei, Morgennebel). Keine harten Rahmen, Abstände statt Linien.
Farbe: eine Leitfarbe je Seite plus eine freundliche Akzentfarbe (z. B. Sonnengelb, Mohnrot, Himmelblau) für kleine Hingucker: Etiketten, Zähler, Hervorhebungen, Wellenlinie unter Überschriften. Akzent nie großflächig.
Schrift: groß und ruhig, Grundschrift 18 px am Handy, 19 px am Desktop, Zeilenhöhe 1,65. Überschriften etwas enger, wahlweise mit runder Serifenschrift für Wärme.
Formen: Ecken 14–20 px, sanfte Schatten nur beim Darüberfahren, Knöpfe als Pillen. Eine organische Form (Blatt-/Wellenkante) als Trenner zwischen Hero und Inhalt.
Bewegung: nur kurze, sanfte Übergänge (≤ 200 ms), alles aus bei „Bewegung reduzieren“.
Dunkelmodus: später möglich, weil alle Farben als Variablen laufen; nicht in Version 1.
| Seite | Leitfarbe (Vorschlag, heute als Linkfarbe genutzt) | Akzent |
|---|---|---|
| schneckenhilfe.de | Waldgrün #1D6B4A | Sonnengelb |
| slughelp.com, ayuda-babosas.com, aide-limaces.info | Waldgrün wie Schnecke | Sonnengelb |
| federhilfe.de | Himmelblau #155A96 | Rotkehlchen-Orange |
| zeckenhilfe.de | Moosgrün (noch festzulegen) | Mohnrot |
| maulwurfhilfe.de | Erdbraun (heute Dunkelblau #0F248C) | Klee-Grün |
| hilftachtsam.de | Lotusblau #2F5AAE | Lavendel |

Customizer und KI-Bearbeitbarkeit
Alles Sichtbare hängt an rund 25 benannten Design-Werten (Farben, Schrift, Abstände, Radien). Wer sie im Customizer oder per Datei ändert, ändert die ganze Seite stimmig.
Customizer-Bereiche: Farben (Leitfarbe, Akzent, Hintergrund, Fläche, Text), Schrift (System oder lokale Schrift, Größe, Überschriften-Stil), Layout (Inhaltsbreite, Seitenleiste je Seitentyp, Ecken), Kopf, Hero und Video, Footer, Handy.
Live-Vorschau: Farb- und Größenänderungen sofort sichtbar, ohne Neuladen.
Vorlagen je Seite: fertige Farbpakete („Schnecke“, „Feder“, „Maulwurf“, „Achtsam“ …) mit einem Klick, danach frei anpassbar.
Export und Import: alle Theme-Einstellungen als eine kleine JSON-Datei. So kann Claude die Einstellungen einer Seite lesen, ändern und auf eine andere Seite übertragen, ohne dass jemand im Customizer klickt.
Für Claude lesbar gebaut: jede Datei hat eine klare Aufgabe und einen Kopfkommentar; eine Datei DESIGN.md beschreibt alle Design-Werte, CSS-Klassen und Vorlagen; CSS-Klassen tragen ein einheitliches Präfix th-; keine erzeugten oder verkleinerten Dateien im Repo.
Kein Zwang zum Code: zusätzliches CSS bleibt möglich, wird aber in eine gecachte Datei geschrieben statt inline in jede Seite.
Bewusst weggelassen
Was die Seiten heute nicht nutzen, kommt nicht hinein. Jede dieser Funktionen wäre zusätzlicher Code, zusätzliche Angriffsfläche und zusätzliche Ladezeit.
Page Builder, Slider, Karussells, Mega-Menüs, Icon-Schriften
Teilen-Knöpfe, Tracking, Cookie-Banner, Google Fonts, externe Bibliotheken
WooCommerce-Unterstützung, Portfolio, Demo-Import, Theme-eigene Bewertungen
Eigene SEO-Ausgaben (Meta, Schema, Breadcrumbs): das macht Yoast
Eigene Lazy-Load-, Cache- oder Optimierungsfunktionen: das macht WordPress selbst und 1AB Speed
Site Editor (Block-Theme): bleibt klassisch, weil Pflege per Datei und Git einfacher und sicherer ist
Umstellung
Erst Testkopie, dann eine Seite nach der anderen; jede Umstellung ist mit einem Klick zurückzunehmen, weil das alte Theme installiert bleibt.
Theme 1.0 bauen und im Repo veröffentlichen, Vorschau-Bilder für Handy und Desktop.
Testkopie einer DreamHost-Seite mit 1AB Speed anlegen, Theme dort aktivieren, Widgets und Menüs prüfen, Lighthouse messen.
Maulwurfhilfe als erste Live-Seite (Sparkling soll ohnehin weg), vorher Messung, danach Messung.
Danach Zecke, Feder, Schnecke, Slughelp, Ayuda, Aide, Hilftachtsam; je Seite Farbpaket und Seitenleiste ordnen.
Abnahme je Seite: alle Grenzen aus „Sicherheit, Tempo, Fehlerfestigkeit“ erfüllt, keine Inhaltsänderung nötig, Startseite sieht mindestens so gut aus wie vorher.
Live umgestellt wird jede Seite nur mit Alexanders Ja.
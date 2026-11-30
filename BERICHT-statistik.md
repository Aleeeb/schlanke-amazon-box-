# Bericht: Heatmap-Umzug und neues Statistik-Backend

Branch `statistik-heatmap-backend-b` (von main, Stand 89ce775). **Nichts ist veröffentlicht, nichts nach main gemergt.**

> Hinweis: Der Branch `statistik-heatmap-backend` war beim Hochladen schon belegt. Ein anderer Lauf derselben Aufgabe hatte dort kurz vorher eine eigene Fassung abgelegt (Commit 42829c6, Module unter `module/`). Damit nichts überschrieben wird, liegt diese Fassung unter `statistik-heatmap-backend-b`. Bitte nur **eine** der beiden Fassungen übernehmen. Beide nutzen dieselben Versionsnummern.

## Was geändert wurde

### 1. Heatmap zieht in die Statistik um
- **1AB-Test-Statistik 0.63.0**: neues Modul `heatmap-modul.php`. Es übernimmt Erfassung und Anzeige.
  - Gleiche Tabelle (`wp_sab_heat`), gleiche Zähler, gleicher Schalter (`sab_heat`). Die alten Daten bleiben einfach da, nichts wird umkopiert. Ein Test vergleicht: beide Plugins schreiben bei gleicher Messung genau dieselbe Datenbankzeile.
  - Datenschutz wie bisher: keine IP, kein Cookie, keine Kennung. Redaktion und Roboter werden nicht gezählt. Neu: „Do Not Track“ und die Markierung „eigenes Gerät“ der Statistik werden beachtet.
  - Anzeige: oben in der Leiste „Heatmap dieser Seite zeigen“ (unter „Statistik“). Im Backend gibt es einen neuen Reiter „Heatmap“ mit allen Seiten. Ein Klick zeigt Lesetiefe, Zeit je Abschnitt, Klickkarte, Verlauf und die Geräte-Auswahl.
  - Der alte Link `?sab_heat=1` funktioniert weiter.
- **1AB Affiliate Help 0.94.0**: Mit `SAB::heat_bei_statistik()` gilt: Ist Statistik 0.63 aktiv, fehlen das Heatmap-Skript, der Leisten-Eintrag und die Heatmap-Ansicht. Ohne neue Statistik bleibt alles wie bisher.
- **Keine doppelte Erfassung**, auch bei gemischten Versionen und Seiten aus dem Cache: Das Skript der Statistik bleibt stumm, sobald noch das alte Skript von Affiliate Help auf der Seite steht. Affiliate Help nimmt solche Meldungen weiter an. So ist jede Kombination sauber (alt/neu, Cache). Im Browser getestet.
- Notbremse ohne neue Version: Filter `ms_heatmap_uebernehmen` → `false`. Dann erfasst Affiliate Help wieder selbst.

### 2. Backend mit Drill-down (Modul `drilldown-modul.php`)
- Von jeder Zahl in die Einzelheiten: **Seite/Beitrag** (Knopf „›“ neben jedem Seitennamen, dazu „Klicks nach Seite“), **Produkt** (Name in der Produktliste), **Herkunft** und **Land** (Balken in der Übersicht) und **Heatmap**.
- Eine Einzelansicht zeigt: Kennzahlen, Verlauf (Aufrufe und Klicks je Tag), Herkunft, Länder, Geräte, Seiten und Klicks. Von dort geht es weiter in die nächste Ebene (z. B. Seite → Herkunft → Produkt).
- „← Zurück“ geht im Browser zurück, also zum gleichen Reiter und an die gleiche Stelle. Sonst führt es zur Übersicht. Zeitraum, Seite, Roboter-Schalter und Filter bleiben erhalten.
- Ruhigere Optik: weniger Schatten und Kanten, runde Auswahlknöpfe für den Zeitraum. In den Einzelheiten fehlt die Echtzeit-Karte. Am Handy getestet (390 px): nichts ragt seitlich heraus, Diagramme sind höher, Tabellen werden zu Karten.
- Pure-Ansicht: Was eine Besucherkennung braucht, erscheint grau mit „entfällt in Pure“.
- Sende-Seiten: Die Einzelheiten rechnet die Zentrale. Die Heatmap kommt von der Website selbst.
- Sortierung aus 0.62.1 (Einheiten, Datum) unverändert. Sie ist jetzt eine Funktion (`sortier_js()`) und gilt auch in den Einzelheiten.
- Kein externes JS/CSS. Das Frontend bekommt nur das kleine Heatmap-Skript (inline, rund 1 KB).

### Sonstiges
- Quellcode entpackt unter `statistik/src/mini-statistik/`. Der erste Commit enthält den unveränderten Stand 0.62.1, damit man den Unterschied sieht.
- ZIPs und `update.json`-Dateien sind **nur im Branch** neu gebaut, mit sha256.
- README ergänzt (Module, Heatmap-Umzug). `tests-wl/test-weiterlesen-041.php` läuft jetzt auch ohne Pfadangabe.

## Testergebnis
`for t in tests/*.php tests-wl/*.php; do php $t; done`
- test-heatmap-umzug.php (neu, 24 Prüfungen): alles bestanden
- test-drilldown-063.php (neu, 36 Prüfungen): alles bestanden
- test-hintergrund, test-sicherheit, test-statistik, test-weiterlesen-041: alles bestanden
- test-offline: 746 OK, **3 Fehler, die es schon auf main gab** (gleiche Zahl vor und nach der Änderung): „Baustein [amz_rezension]“, „Spalten: WordPress-Spalten …“, „Karte mit rez=1 …“
- `php -l` ohne Fehler für alle geänderten Dateien. Die JS-Teile sind mit `node --check` geprüft. Die Erkennung „altes Skript auf der Seite“ ist in Chromium getestet.

## Was beim Ausrollen zu beachten ist
1. **Ein Merge nach main ist sofort live** (ZIPs und JSONs im Branch sind fertig). Wer stufenweise ausrollen will: zuerst nur die Statistik-Dateien (`statistik/…`) übernehmen, später Affiliate Help. Beide Reihenfolgen sind sicher.
2. Auf Seiten **ohne** Affiliate Help legt die Statistik die Tabelle `wp_sab_heat` beim ersten Admin-Aufruf oder bei der ersten Messung an.
3. Die Statistik erfasst die Heatmap jetzt auf **allen Seiten**, auch ohne Produkte, und auch wenn der Statistik-Modus „Aus“ ist. Abschalten geht wie bisher mit der Option `sab_heat` = `0`.
4. Seiten-Cache (WP Rocket u. ä.): nach dem Update leeren. Nötig ist das nicht (es wird nichts doppelt gezählt), aber erst dann sendet das neue Skript.
5. Zentrale und Sende-Seiten: Den Reiter „Heatmap“ und die Einzelheiten gibt es auf Sende-Seiten erst, wenn **Zentrale und Seite** 0.63 haben. Gemischt geht nichts kaputt, der Reiter fehlt dann nur.

## Offene Fragen
- Soll die Heatmap auch bei Statistik-Modus „Aus“ laufen? (Jetzt: ja, wie früher in Affiliate Help.) Soll sie nur auf Seiten mit Produkten laufen wie früher? (Jetzt: alle Seiten.)
- „Do Not Track“ wird jetzt beachtet (früher nicht). Das ergibt etwas weniger Zählungen. Passt das so?
- Heatmap-Daten bleiben je Website. Eine zentrale Heatmap aller Seiten an der Zentrale gibt es nicht. Wird das gewünscht?
- Die 3 alten Testfehler in test-offline sollten getrennt angeschaut werden.

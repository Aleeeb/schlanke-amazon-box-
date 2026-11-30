# Bericht: Heatmap-Umzug und neues Backend (Branch `statistik-heatmap-backend`)

Stand: 30.11.2026 · 1AB-Test-Statistik **0.63.0** · 1AB Affiliate Help **0.94.0**
Nichts ist veröffentlicht. Auf `main` wurde nichts geändert und nichts zusammengeführt.

## Was ist neu?

### 1. Die Heatmap ist umgezogen
- **Die Statistik übernimmt jetzt Erfassung und Anzeige.** Neues Modul `module/heatmap.php`.
- **Keine Daten gehen verloren:** Die Statistik nutzt **dieselbe Tabelle** (`{prefix}sab_heat`) mit genau demselben Aufbau, denselben Schalter (`sab_heat`), dieselben Messregeln und dieselbe 90-Tage-Grenze. Fehlt die Tabelle (Seite ohne Affiliate Help), legt die Statistik sie an (DB-Version 20).
- **Absprache zwischen den Plugins:** Affiliate Help fragt beim Seitenaufbau `Mini_Statistik_Heatmap::aktiv()`. Ist das wahr (Statistik ab 0.63, Modus „Zentrale“ oder „Sender mit Zentrale“, Heatmap nicht ausgeschaltet), dann
  - lässt Affiliate Help den Heatmap-Teil aus seinem Messskript weg,
  - blendet seine Heatmap-Ansicht und seinen Leisten-Schalter aus.
  Sonst bleibt bei Affiliate Help alles wie bisher. Die Reihenfolge, in der WordPress die Plugins lädt, spielt keine Rolle.
- **Schutz vor alter Affiliate-Help-Version:** Läuft noch Affiliate Help vor 0.94 (ohne diese Absprache), übernimmt die Statistik **nicht** und Affiliate Help erfasst weiter. So kann auch die Mischung „neue Statistik + alte Affiliate Help“ nie doppelt zählen.
- **Nie doppelt gezählt:** Eine Seite enthält immer nur ein Heatmap-Skript. Beide Speicherstellen nehmen weiter Meldungen an. Seiten, die noch aus einem Seiten-Cache mit dem alten Skript kommen, gehen also nicht verloren.
- **Datenschutz wie bisher:** nur Zähler je Seite, Tag und Gerät (Handy oder Computer). Es werden keine IP, kein Cookie und keine Besucherkennung gespeichert. Roboter und angemeldete Redakteure werden nicht gezählt. Neu: Wer „Do Not Track“ eingestellt oder sich über die Statistik ausgeschlossen hat, wird auch für die Heatmap nicht gemessen.
- **Kein zusätzliches Skript:** Der Heatmap-Teil (rund 1 KB) steckt im vorhandenen Zählskript der Statistik. Es gibt keinen zusätzlichen Skript-Block und keine zusätzliche Datei.
- **Anzeige:**
  - neuer Reiter „Heatmap“ und eigener Menüpunkt „1AB-Test-Statistik → Heatmap“ mit der Liste der Seiten (Aufrufe, Lesetiefe, Lesezeit, Klicks, Handy-Anteil);
  - Einzelansicht je Seite mit Zeitverlauf, Seitenbild (Streifen und Klickpunkte) und Tabelle je Abschnitt;
  - in der oberen Leiste der Schalter „Heatmap“. Der alte Link `?sab_heat=1` funktioniert weiter.

### 2. Ruhigeres Backend mit Drill-down
- Ein Klick auf **Seite/Beitrag, Produkt, Quelle, Herkunftsart, Land, Gerät oder Klickziel** öffnet eine Einzelansicht. Sie zeigt Kennzahlen, Zeitverlauf (Aufrufe und Klicks), Herkunft (Quellen, Länder, Geräte), Seiten und Klicks (Produkte, Ziele). Jede dieser Angaben lässt sich wieder anklicken. Von einer Seite führt ein Link zu ihrer Heatmap.
- **Zurück:** „← Übersicht“ (gleicher Zeitraum, gleiche Filter, gleicher Reiter) oder „Zurück“ (ein Schritt).
- Zeitraum, Website, Filter und „Roboter einbeziehen“ bleiben beim Wechsel erhalten. In der Einzelansicht lässt sich der Zeitraum direkt umstellen.
- **Pure-Ansicht:** Auswertungen, die eine Besucherkennung bräuchten (zum Beispiel die Herkunft der Klickenden), werden als „entfällt“ gezeigt, nicht berechnet.
- **Sende-Seiten:** Die Zentrale reicht den Drill-down weiter. Die Heatmap wird immer auf der Website selbst gerechnet.
- **Gestaltung:** ruhigere Karten und Kennzahlen, Diagramme als schlankes Inline-SVG, gut lesbar am Handy (geprüft bei 390 px Breite). Es gibt kein externes JS oder CSS und keine Bibliothek. Im Frontend kommt nichts dazu.
- **Sortierung aus 0.62.1 (Einheiten, Datum) unverändert:** Sie liegt jetzt in `Mini_Statistik::sortier_js()` und ist Zeichen für Zeichen geprüft. Sie gilt auch für die neuen Tabellen.
- **Module für die spätere Fassung „Pure“:** `module/ui.php`, `module/heatmap.php` (ohne Besucherkennung), `module/drilldown.php`.

## Dateien
- `statistik/src/mini-statistik/`: entpackter Quellcode. Hier wird ab jetzt geändert, das ZIP wird daraus gebaut.
- `statistik/mini-statistik.zip` und `statistik/update.json` (0.63.0, sha256 `b153006d…1d96b6`): nur im Branch.
- `1ab-affiliate-help.php`, `1ab-affiliate-help.zip` und `update-1ab-affiliate-help.json` (0.94.0, sha256 `3a76317d…a602c6`): nur im Branch.
- Neue Tests: `tests/test-heatmap-umzug.php` (beide echten Plugins zusammen) und `tests-wl/test-statistik-063.php`. Gemeinsame Test-Attrappe: `tests-wl/lib/wp-stubs.php`.
- `tests-wl/test-weiterlesen-041.php` läuft jetzt auch ohne Pfadangabe.

## Testergebnis
`for t in tests/*.php tests-wl/*.php; do php $t; done`:

| Test | Ergebnis |
|---|---|
| test-heatmap-umzug (neu) | Alles bestanden (Statistik aktiv / nicht aktiv / aus, nie doppelt, gleiche Zeilen, gleiche Tabelle) |
| test-statistik-063 (neu) | Alles bestanden (70 Prüfungen: Heatmap, Drill-down, Sicherheit der Eingaben, Pure, Sortierung, alte Affiliate-Help-Version) |
| test-hintergrund, test-sicherheit, test-statistik | Alles bestanden |
| test-weiterlesen-041 | Alles bestanden |
| test-offline | **3 Fehler, die schon auf `main` (89ce775) bestehen.** Sie betreffen `[amz_rezension]`, „WordPress-Spalten“ und „Karte mit rez=1“ und haben mit diesem Umbau nichts zu tun. |

`php -l` meldet für alle geänderten Dateien keine Fehler. Die Statistik-Tests liefen auch gegen den Inhalt des gebauten ZIPs.

## Beim Ausrollen beachten
1. **Die Reihenfolge der Updates ist egal.** Jede Kombination der Versionen funktioniert:
   - Statistik 0.63 mit Affiliate Help 0.93: Affiliate Help erfasst weiter, die Statistik nicht.
   - Statistik 0.62 mit Affiliate Help 0.94: Affiliate Help erfasst weiter.
   - Statistik 0.63 mit Affiliate Help 0.94: Die Statistik übernimmt.
   - Es zählt nie doppelt, und alle Daten landen in derselben Tabelle.
2. **Seiten-Cache leeren** (WP Rocket o. Ä.) nach beiden Updates. Alte Seiten senden weiter an Affiliate Help, das ist gewollt und verliert nichts.
3. Seiten im Statistik-Modus „Aus“ oder „Sender ohne Zentrale“ behalten die Heatmap von Affiliate Help. Der Hinweis im Heatmap-Reiter sagt das.
4. Auf der Zentrale zeigt die Heatmap nur die eigene Website. Jede Website sieht ihre Heatmap im eigenen Backend. Die Einzelansicht einer fremden Seite verlinkt dorthin.
5. Der Drill-down für Sende-Seiten braucht die Zentrale ab 0.63. Mit einer älteren Zentrale erscheint stattdessen einfach die Übersicht.
6. Zum Veröffentlichen den Branch nach `main` mergen. ZIPs und JSONs liegen fertig im Branch.

## Offene Fragen
- Die Statistik erfasst die Heatmap auf **allen** Seiten, Affiliate Help nur auf Seiten mit Produkten. Dadurch gibt es mehr Heatmap-Seiten und mehr Zeilen. Falls gewünscht, ist eine Beschränkung auf Beiträge leicht möglich.
- Angemeldete Abonnenten (ohne Redaktionsrechte) zählt die Statistik nicht mit, Affiliate Help tat es. Ich halte das für in Ordnung.
- Die 3 alten Fehler in `test-offline.php` sollten getrennt angesehen werden.


---

# Nachtrag 0.64.0 (Branch `statistik-heatmap-pro`, aufbauend auf `statistik-heatmap-backend`)

Nichts veröffentlicht, nichts nach main gemergt. 1AB Affiliate Help bleibt 0.94.0 (keine Änderung nötig).

## Neu
- **Heatmap Plus** (für alle, ohne Code): Lesetiefe je Überschrift, Produktstellen „gesehen gegen geklickt“ (Klickrate je Sichtkontakt), Klicks je Element, Frust-Klicks, tote Klicks, automatische Hinweise, Vergleich Handy ↔ Computer und letzte 30 Tage ↔ 30 Tage davor, Filter nach Herkunftsart. Nur Zähler, keine IP, kein Cookie, keine Eingaben.
- **Pro-Freischaltung**: ein Plugin für alle, Pro per Code. Der Code ist digital unterschrieben (Ed25519) und wird ohne fremden Server geprüft. Codes erzeugt `tools/pro-code.php`.
- **Sitzungs-Wiedergabe (Pro)**: Menü „Sitzungen“. Aufzeichnung je Seitenaufruf (Scrollen, Maus/Finger, Klicks, Fenstergröße), Abspielen über der echten Seite mit Tempo, Pausen überspringen, Zeitleiste und Ereignisliste. Filter nach Gerät, Seite und „nur mit Frust-Klicks“. Standardmäßig aus; Anteil, Tagesgrenze, Aufbewahrung, Ausschluss-Seiten und „nur nach Einwilligung“ einstellbar.

## Tests
- Neu: `tests-wl/test-pro-064.php` (alles bestanden): Plus-Zähler und Hinweise, Pro-Codes (gültig, fremde Domain, Unterdomain, abgelaufen, verändert, fremder Schlüssel, Werkzeug), Wiedergabe (Säuberung, Tagesgrenze, Ausschluss, Roboter, kein Pro, sichere Einbettung im Abspieler).
- Im echten Browser (Chromium) geprüft: Aufnahme und Plus-Meldungen auf einer Testseite, Abspieler spielt ab und scrollt mit. Keine JavaScript-Fehler.
- Alle bisherigen Tests bestanden. In `test-offline` bleiben die 3 Fehler, die es schon auf main gab.

## Beim Ausrollen beachten
- Frontend: Das Zählskript wird um rund 5 KB inline größer (gezippt etwa 2 KB). Es gibt keine zusätzliche Datei und keine Anfrage beim Laden. Die Aufnahme kommt nur mit Pro und eingeschalteter Wiedergabe dazu.
- Den Pro-Code auf den eigenen Seiten eintragen (Einstellungen → Pro oder wp-config.php). Danach unter Einstellungen → Pro die Wiedergabe einschalten.
- **Rechtlich (keine Rechtsberatung):** Die Heatmap-Zähler sind datensparsam. Die Sitzungs-Wiedergabe zeichnet dagegen Bewegungen auf; ob das ohne Einwilligung erlaubt ist, ist umstritten (§ 25 TDDDG, DSGVO). Für die Verkaufsfassung nicht als „ohne Cookie-Banner gesetzeskonform“ bewerben, ohne es prüfen zu lassen. Der Datenschutz-Textbaustein nennt die Wiedergabe automatisch, wenn sie läuft.

# 1AB Speed 0.9.0 – Reiter „Bilder“ (WebP, AVIF, picture, PNG, Originale) – 01.12.2026

Gebaut aus: Repo-Fassung 0.8.0 (sha256 b958f1b6…, bytegleich geprüft) + Übersicht und Aufräumen aus der Handfassung 0.8.0-test. **Noch nicht im Repo, noch nicht ausgerollt** (Repo-Freigabe wurde abgelehnt).

- ZIP: speed-plugin\1ab-speed-0.9.0.zip
- sha256: fe152d5736507f21cede7ecb9e8db88e562ff43bcaaadebbb19384f36627f811
- update.json: Felder `version` (0.9.0), `zip` (beginnt mit https://github.com/Aleeeb/schlanke-amazon-box-/), `sha256`.

## 0.8.0-test ist enthalten
Die Handfassung unterschied sich von 0.6.10 nur durch dashboard.php (Übersicht), dbscan.php (Aufräumen) und Einhängestellen in 1ab-speed.php. Alles unverändert übernommen. Reiter: Übersicht, Einstellungen, Bilder, Auswertung, Updates, Aufräumen.

## Neu im Reiter „Bilder“ (alles standardmäßig aus)
- Bild-Einstellungen wandern in den neuen Reiter (gleiche Optionsnamen). Speichern auf „Einstellungen“ lässt sie unangetastet.
- WebP für neue Uploads und vorhandene Bilder (Hintergrundjob alle 5 Minuten).
- AVIF zusätzlich für JPEG-Fotos, nur mit <picture>.
- <picture>-Rückfall: <img> bleibt unverändert, davor <source> für AVIF/WebP. Quellen nur bei lückenlosem srcset; veraltete Geschwister nie; Hauptbild-Vorladen nimmt die AVIF/WebP-Quelle mit type. Ausnahme: Klasse no-lazy oder data-no-picture.
- PNG als verlustfreies WebP (nur wenn mind. 10 % kleiner).
- Qualität WebP (82) und AVIF (55) einstellbar.
- Fortschrittsbalken; Knöpfe: Portion umwandeln, Von vorn prüfen, Auslieferung prüfen, Alle WebP/AVIF löschen.
- Größte Bilder: „Auf N px verkleinern“ mit Sicherung in uploads/1ab-speed-originals/ und „Zurücknehmen“.
- Eigener Encoder (Imagick, sonst GD), echte Probe, ob der Server das Format schreiben kann.

## Fehler aus 0.8.0, behoben
- PNG wurde im Hintergrund verlustbehaftet nach WebP umgewandelt (Schrift hätte unscharf werden können). Jetzt nur verlustfrei.
- WebP-Geschwister blieben nach „Bild neu berechnen“ stehen. Jetzt werden sie gelöscht und per Zeitstempel geprüft.

## Tests (echtes WordPress 6.4.3, MariaDB, Imagick mit WebP+AVIF, Chrome)
- Job: 34 WebP + 20 AVIF, 0 Fehler; Handyfoto richtig gedreht; Transparenz erhalten.
- Foto 253 KB → WebP 95 KB → AVIF 47 KB. PNG-Grafik 22 KB → 8 KB, alle PNG-WebP pixelgleich.
- Chrome lädt AVIF/WebP, jede Datei einmal, keine Konsolenfehler. Testmodus: Besucher sehen nichts davon.
- Admin: 20 Prüfungen bestanden (Nonce, Speichern, Verkleinern, Sicherung bytegleich, Zurücknehmen, Löschen). Alle Reiter ohne PHP-Meldung.
- Lebenszyklus: neuer Upload, Job holt nach, Löschen entfernt alle Geschwister.

## Nicht getestet / beachten
- Theme-CSS mit `figure > img` greift mit <picture> nicht mehr (im Test +4 px Abstand je Bild). Daher ⚗ und erst im Testmodus prüfen. Tierhilfe, GeneratePress, Neve, Sparkling nicht geprüft.
- Nicht getestet: PHP 7.4, WordPress 6.9/7.x, die 8 echten Seiten, Raidboxes-Varnish/Cloudflare mit .avif (Knopf „Auslieferung prüfen“).
- Neue Uploads mit „WebP für neue Uploads“: WebP-Größen, keine AVIF-Geschwister dazu.
- Platz prüfen: WebP+AVIF brauchen etwa 30–60 % zusätzlich zu den JPEGs.

## Reihenfolge beim Ausrollen
1. 0.9.0 ins Repo, update.json auf 0.9.0. Auf Schneckenhilfe prüfen, ob Übersicht und Aufräumen noch da sind.
2. Schneckenhilfe: Testmodus an, „Auslieferung prüfen“, WebP für vorhandene Bilder, Fortschritt beobachten.
3. Als Admin vergleichen (?abspeed=off / ?abspeed=test), dann <picture> und AVIF testen, Testmodus aus, Varnish leeren.

## 0.9.1 (2026-12-02) – Fund aus dem Livetest auf ayuda-babosas.com
- Fehler: Bei `<picture>` wurde `sizes="auto, …"` an der `<source>` entfernt. Der Browser wählte dann nach Fensterbreite statt nach echter Bildbreite, im Test 17 von 36 Bildern mehr als 1,5-fach zu breit (bis 4,2-fach).
- Korrektur: `auto, …` bleibt an der `<source>` stehen (Chrome nutzt die echte Breite, andere Browser lesen den Rest der Liste wie beim `<img>`).
- Ergebnis Ayuda, Beitrag „pintura-disuasoria“: zu breite Bilder 17 → 1; WebP-Übertragung für 45 Dateien 3753 KB → 1574 KB; keine kaputten Bilder; Bildgrößen im Layout unverändert.
- Logo-Größe im Kopf schwankt beim Scrollen (Theme), nicht wegen `<picture>`.
- Beobachtung: TTFB-Messwert 4,1 s liegt an Cloudflare „DYNAMIC“ (HTML nicht gecacht), Server selbst 0,4–1,1 s.

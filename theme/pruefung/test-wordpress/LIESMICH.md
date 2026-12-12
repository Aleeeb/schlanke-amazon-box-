# Test-WordPress für das Theme Tierhilfe

So werden die Versionen geprüft (1.0.0-beta: WordPress 7.3-alpha; 1.0.0-beta.2: siehe unten). Nicht Teil des Theme-ZIPs.

1. WordPress mit SQLite-Integration einrichten, Theme-Ordner nach `wp-content/themes/tierhilfe` verlinken, `php -S localhost:8099`.
2. `php einrichten.php` legt Bilder, 8 Beiträge, Seiten, Menüs (2 Ebenen), Widgets und Hero-Einstellungen an (Inhalt: `beispiel-inhalt.html`).
3. `node pruefen.js` prüft Startseite, Beitrag, Archiv, Suche, 404 und Leinwand am Handy (390 px) und Desktop (1366 px):
   ein H1, kein Querscrollen, Tippflächen ≥ 44 px, Kontraste AA, Layout-Verschiebung, Konsole, Menü mit und ohne JavaScript, Tastatur.
4. `GROSS=<id> KLEIN=<id> node customizer.js <Ordner>` prüft Customizer-Bereiche, Live-Vorschau, Farbpakete, Export, Hero-/Schriftfelder und den Hinweis bei Videos über 5 MB (Anmeldung admin/passwort123 der Testseite).
5. `node video.js [pfad]` prüft das Hero-Video (Desktop ja mit WebM vor MP4, Handy nein, „Bewegung reduzieren“ nein, Datensparmodus nein, Pause-Knopf, Anhalten außer Sicht, Standbild bleibt LCP).
6. `php ungueltig.php` setzt absichtlich kaputte Werte (Skript-Code, falsche Farben, Zahlen außerhalb); danach Seite laden und prüfen, dass alles escaped ist.
7. `php import-zusatz.php` prüft Export/Import und das Zusätzliche CSS als Datei.
8. `php updater.php` prüft den Theme-Updater ohne echten Abruf (nur Backend mit Recht, Meldung an WordPress, SHA-256 richtig/falsch, fremde Pakete unberührt).
Für Lighthouse: `npx lighthouse http://localhost:8099/ --only-categories=performance,accessibility,best-practices,seo` (mobil ist Standard), je Seite 3 Läufe, Median.

Stand 1.0.0-beta.2 (30.11.2026): WordPress 6.7-alpha (Build aus npm `@wp-playground/wordpress-builds`, fehlende Dateien aus dem WordPress-Repo 6.7 ergänzt) mit SQLite, PHP 8.3, WP_DEBUG an. Sprache über ein kleines MU-Plugin (Option `test_locale`), weil kein Sprachpaket installiert ist. Für Video-Tests: kurze MP4/WebM in die Mediathek laden, `th_hero_video`, `th_hero_video_webm`, `th_hero_video_an` setzen; Seite 40 mit Vorlage „Video-Kopf“.

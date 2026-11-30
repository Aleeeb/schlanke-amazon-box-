# Test-WordPress für das Theme Tierhilfe

So wurde 1.0.0-beta am 30.11.2026 geprüft (WordPress 7.3-alpha mit SQLite, PHP 8.3, WP_DEBUG an). Nicht Teil des Theme-ZIPs.

1. WordPress mit SQLite-Integration einrichten, Theme-Ordner nach `wp-content/themes/tierhilfe` verlinken, `php -S localhost:8099`.
2. `php einrichten.php` legt Bilder, 8 Beiträge, Seiten, Menüs (2 Ebenen), Widgets und Hero-Einstellungen an (Inhalt: `beispiel-inhalt.html`).
3. `node pruefen.js` prüft Startseite, Beitrag, Archiv, Suche, 404 und Leinwand am Handy (390 px) und Desktop (1366 px):
   ein H1, kein Querscrollen, Tippflächen ≥ 44 px, Kontraste AA, Layout-Verschiebung, Konsole, Menü mit und ohne JavaScript, Tastatur.
4. `node customizer.js <Ordner>` prüft Customizer-Bereiche, Live-Vorschau, Farbpakete und Export (Anmeldung admin/passwort123 der Testseite).
5. `node video.js` prüft das Hero-Video (Desktop ja, Handy nein, „Bewegung reduzieren“ nein, Pause-Knopf).
6. `php ungueltig.php` setzt absichtlich kaputte Werte (Skript-Code, falsche Farben, Zahlen außerhalb); danach Seite laden und prüfen, dass alles escaped ist.
7. `php import-zusatz.php` prüft Export/Import und das Zusätzliche CSS als Datei.
Für Lighthouse: `npx lighthouse http://localhost:8099/ --only-categories=performance,accessibility,best-practices,seo` (mobil ist Standard).

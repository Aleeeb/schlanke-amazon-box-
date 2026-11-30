# Test in echtem WordPress (ohne Internet)

So wurde 1AB Speed 0.7.0 am 30.11.2026 in einem echten WordPress geprüft. WordPress 6.6 kam aus dem npm-Paket `@wp-playground/wordpress-builds`, als Datenbank diente SQLite. Dazu kam ein nachgebautes klassisches Theme mit Inline-CSS wie bei GeneratePress und einem `<style>`-Block ohne ID wie bei Sparkling.

1. `npm i @wp-playground/wordpress-builds jquery@3.7.1 jquery-migrate@3.4.1`
2. `wp-beta.zip` entpacken.
   - SQLite-Plugin nach `wp-content/plugins/` legen und `db.copy` als `wp-content/db.php` kopieren. Die Platzhalter darin ersetzen.
   - jQuery-Dateien nach `wp-includes/js/jquery/` legen.
3. In `wp-config.php` eintragen: `WP_HOME` und `WP_SITEURL` = `http://127.0.0.1:8899`.
4. `speed/` als `wp-content/plugins/1ab-speed/` kopieren und `theme-gp-test/` als `wp-content/themes/gp-test/` (dazu `img/logo.png` und `img/hero.jpg` anlegen).
5. `php setup.php <wp-ordner> '{"css_file":1,"bg":1}'`, dann im WordPress-Ordner `php -S 127.0.0.1:8899` starten.
6. `node browsertest.js http://127.0.0.1:8899/testbeitrag/ an` ausführen und dasselbe mit allen Schaltern aus wiederholen. Danach die Screenshots vergleichen; sie müssen pixelgleich sein.
7. Für 0.8: `php setup08.php <wp-ordner> medien`, dann `python3 test08.py <scratch-ordner>` (erwartet setup08.php und wpsite/ im selben Ordner).

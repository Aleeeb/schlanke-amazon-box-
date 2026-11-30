# Bericht 1AB Speed 0.8.0 (Branch `speed-0.8`)

Stand: 30.11.2026. **Nicht veröffentlicht.** `update-1ab-speed.json` und main sind unverändert (dort steht weiter 0.6.10). 0.8.0 baut auf 0.7.0 (Branch `speed-css-lazyload`) auf und enthält alles davon.

## Neu in 0.8
Alle neuen Schalter sind **standardmäßig aus**. Bei einem Update ändert sich auf keiner Seite etwas, bis man sie einschaltet. Auch „Ganze Seite“ aus 0.7 ist jetzt standardmäßig aus und wird per Testmodus geprüft (Entscheidung Alexander, 30.11.). Die mit ⚗ markierten Schalter wirken im Testmodus nur für Admins.

### Testmodus und Vergleich
- **Testmodus:**
  - Die ⚗-Funktionen gelten nur für angemeldete Admins, Besucher sehen alles wie vorher. Unter ⚗ fallen: „Ganze Seite“, Hintergründe, CSS als Datei, jquery-migrate, Hauptbild vorladen, Links vorab laden, Embeds, VG-Wort-CSS, srcset für alte Bilder, WebP-Auslieferung.
  - Admin-Ansichten werden nie zwischengespeichert (`no-store`, `DONOTCACHEPAGE`). So landet keine Testfassung im Cloudflare- oder Hoster-Cache.
- **Admin-Leiste im Frontend:** Menü „1AB Speed“ mit drei Ansichten: „ohne 1AB Speed“ (`?abspeed=off`), „mit allen Funktionen“ (`?abspeed=test`) und „normal“. Beide Zusätze wirken nur für Admins. `?abspeed=test` hilft, wenn Cloudflare angemeldeten Admins sonst die Besucherfassung zeigt.

### Schneller laden
- **⚗ Hauptbild vorladen:**
  - Das Bild mit `fetchpriority="high"` bekommt ein `<link rel="preload">` direkt nach `<meta charset>`, mit genau seinen `src`, `srcset` und `sizes`. Dadurch wird nichts doppelt geladen.
  - Gibt es schon ein Vorladen, oder ist das Bild lazy, passiert nichts.
- **⚗ Links beim Draufzeigen vorab laden** (WordPress 6.8+):
  - Es wird nur die Seite geholt (prefetch, Stufe „moderate“).
  - Bewusst **kein** prerender: Die 1AB-Test-Statistik zählt per JavaScript, und vorab angezeigte Seiten würden sonst mitgezählt.
  - Warenkorb und Kasse sind ausgeschlossen.
- **⚗ VG-Wort METIS:** `vgw-metis-sidebar.css` (eine Editor-Datei, Prüfbericht 23.11.) wird für Besucher nicht mehr geladen. Angemeldete Nutzer behalten sie, und sie bleibt auch, wenn ein anderes Stylesheet davon abhängt. Die Zählmarke wird nicht angefasst.
- **⚗ Embeds:** Die eigenen Beiträge werden nicht mehr als Einbettung für fremde Seiten angeboten (kein wp-embed.js, keine oEmbed-Links). YouTube & Co. in eigenen Beiträgen gehen weiter.
- **Kopf aufräumen:** RSD, wlwmanifest, Shortlink und die WordPress-Versionsnummer fallen weg.
- **XML-RPC abschalten:** auch `pingback.ping` und der `X-Pingback`-Header. Das ist ein Schutz vor Angriffen; XML-RPC brauchen nur Jetpack und die alte Handy-App.
- **Heartbeat** nur alle 60 Sekunden, das senkt die Serverlast.
- **Dashicons bewusst nicht abgeschaltet:** Für Besucher lädt WordPress sie nur, wenn Theme oder Plugin sie wirklich benutzen.

### Bilder
- **Höchstgröße neuer Uploads**, z. B. 1920 px. Leer heißt WordPress-Standard 2560 px. Das Original wird trotzdem aufbewahrt.
- **⚗ srcset für alte Bilder:**
  - Bilder, die ohne `srcset` direkt mit einer Mediathek-Adresse eingefügt sind, bekommen `srcset` und `sizes`. Das Handy lädt dann eine kleine Fassung statt des Originals.
  - Die Zuordnung Adresse → Mediathek-Bild wird gemerkt, es gibt also keine wiederholten Datenbankabfragen.
- **WebP für neue Uploads:**
  - Die Zwischengrößen von JPEG-Fotos entstehen als WebP. Das Original bleibt JPEG.
  - PNG-Grafiken mit Schrift bleiben PNG.
  - Das funktioniert nur, wenn der Server WebP kann. Es gilt auch für die Umwandlung im Browser ab WordPress 7.1, die denselben Filter nutzt.
- **⚗ WebP für vorhandene Bilder:**
  - Alle 5 Minuten wandelt WP-Cron eine Portion um, höchstens etwa 20 Sekunden lang. Die Ergebnisse liegen als `datei.jpg.webp` neben dem Original.
  - Eine WebP-Datei, die größer als das JPEG wäre, wird verworfen.
  - Handyfotos werden richtig gedreht.
  - Pause bei weniger als 1 GB freiem Speicher und während einer Sicherung.
  - Ausgeliefert wird nur in `<img>`/`<source>` (src, srcset) und nur, wo die WebP-Datei existiert. Links auf das Original bleiben `.jpg`.
  - Beim Löschen eines Bildes werden die WebP-Dateien mitgelöscht.
  - Selbsttest beim Einschalten: Wird `.webp` mit dem richtigen Typ ausgeliefert? Wenn nicht, wird nichts umgestellt.
- **Bilder-Check in der Auswertung:**
  - ob der Server WebP/AVIF kann
  - die Höchstgröße neuer Uploads
  - Mediathek-Dateien über 500 KB (die 5 größten)
  - der Fortschritt der WebP-Umwandlung
  - auf der Startseite: Mediathek-Bilder ohne `srcset` und Bilder über 200 KB

## Vorschläge aus anderen Threads geprüft
- **Popup-Bilder `#ab1p` erst beim Öffnen laden** (Prüfbericht 23.11., Punkt 1): Das ist in der 1AB-Test-Statistik schon gelöst (`data-ab1src`). 1AB Speed stört das nicht.
- **Zusätzliches CSS auslagern** (Punkt 8): erledigt in 0.7.
- **jquery-migrate und VG-Wort-Admin-CSS im Frontend abschalten** (Punkt 11): jquery-migrate gab es schon in 0.7, VG-Wort ist neu in 0.8.
- **Zu große Bilder, z. B. Logo 1200 px für 220 px Anzeige** (Punkt 11): Der Bilder-Check zeigt sie jetzt an, „srcset für alte Bilder“ und WebP helfen. Ein Logo aus dem Customizer muss man trotzdem einmal kleiner hochladen.
- **Theme „Tierhilfe“** schaltet Emoji, oEmbed und jquery-migrate selbst ab und schreibt sein Zusätzliches CSS selbst in eine Datei.
  - 1AB Speed verträgt sich damit: Das CSS-Modul fasst „Zusätzliches CSS“ nicht an, wenn das Theme die WordPress-Ausgabe entfernt hat.
  - Doppelt abschalten schadet nicht.
- **Seiten-Cache selbst bauen** (Punkt 12): bewusst nicht. Raidboxes hat einen eingebaut, und Cloudflare ist vorgeschaltet.

## Tests
- `php -l`: alle Dateien ohne Fehler.
- `tests/test-speed.php`: **98 Prüfungen, alle bestanden**.
- **Echtes WordPress 6.6** (SQLite, nachgebautes Theme mit VG-Wort-Datei, Mediathek-Fotos), `tests/wp-browser/test08.py`: **27 Prüfungen, alle bestanden.** Geprüft wurden:
  - Testmodus für Besucher, Admin und Vergleichsansichten, jeweils mit no-store
  - Vorladen mit derselben Datei wie das Hauptbild
  - VG-Wort-CSS, Kopf, Embeds, XML-RPC/Pingback
  - srcset für alte Bilder
  - WebP für neue Uploads und für vorhandene Bilder: 31 Dateien, 6 MB kleiner; Auslieferung mit Typ `image/webp`; Löschen entfernt die WebP-Dateien
  - Einstellungsseite und Auswertung ohne PHP-Hinweise
- **Browser (Chromium, Desktop und Handy):**
  - Mit allen 0.8-Schaltern (außer srcset/WebP) ist die Seite **pixelgleich** zu „aus“. Keine JavaScript-Fehler, jQuery läuft.
  - Mit srcset/WebP laden alle Bilder. Unterschiede gibt es nur innerhalb der Bilder, weil eine kleinere Fassung bzw. WebP geladen wird; das Layout ist identisch.
- **Nicht testbar:**
  - echte Themes und die 8 Live-Seiten. Von hier aus sind sie gesperrt, und in dieser Sitzung gab es keinen Chrome.
  - WordPress 6.8+ für „Links vorab laden“; die Testseite hat 6.6, das wurde nur offline geprüft.
  - PHP 7.4.

## Beim Ausrollen beachten
1. Zuerst 0.7 ausrollen (a3 abschalten) oder gleich 0.8 nehmen. 0.8 enthält 0.7.
2. Pro Seite:
   1. **Testmodus an**, dann die gewünschten ⚗-Schalter einschalten.
   2. Als Admin über die Admin-Leiste vergleichen.
   3. Danach Testmodus aus und Seiten-Cache leeren.
3. **WebP vorhandene Bilder:**
   - Vorher prüfen, ob genug Speicher frei ist. Die Auswertung zeigt das; die WebP-Dateien brauchen ungefähr 30–60 % zusätzlich zu den JPEGs.
   - Das Sicherungsmodul sichert die WebP-Dateien mit.
   - Wer Cloudflare Polish nutzt, braucht das Modul nicht.
4. **XML-RPC:** nicht einschalten, wenn eine Seite Jetpack oder die WordPress-App nutzt.
5. **Höchstgröße:** gilt nur für neue Uploads.

## Offen / nächste Schritte
- Selbstprüfung nach jedem Update: Startseite und Beitrag abrufen, bei Fehlern das Modul abschalten und eine Mail schicken.
- Google Fonts lokal und Schriften als WOFF2 (Maulwurfhilfe lädt 4 WOFF-Dateien, 101 KB).
- Fremd-Skripte bis zur ersten Bedienung verzögern (mit Ausschlussliste).
- `content-visibility` für Kommentare und Fuß.
- Ab WordPress 6.9 für „Ganze Seite“ den eingebauten Puffer von WordPress nutzen.
- Datenbank aufräumen mit Knopf, mit Sicherung vorher.
- Echttest auf einer Kopie (DreamHost-Seite), mit PHP 7.4/8.x und WordPress 6.9+.

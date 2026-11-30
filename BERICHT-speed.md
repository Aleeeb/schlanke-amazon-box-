# Bericht 1AB Speed 0.7.0 (Branch `speed-css-lazyload-alt`)

> **Achtung, doppelte Arbeit:** Während dieses Laufs hat ein zweiter, gleichzeitig laufender Durchgang derselben geplanten Aufgabe den Branch `speed-css-lazyload` mit einer eigenen, vollständigen Umsetzung angelegt: Module `css-file.php`, `lazy-extra.php` und `jquery-migrate.php`, 69 Prüfungen. Diesen Branch habe ich **nicht überschrieben**. Meine Fassung liegt deshalb im Branch **`speed-css-lazyload-alt`**. Beide setzen dieselben drei Aufgaben um. Bitte nur **eine** der beiden Fassungen veröffentlichen. Die geplante Aufgabe läuft offenbar doppelt; bitte in der Liste der geplanten Aufgaben nachsehen.

Stand: 30.11.2026. **Nichts ist veröffentlicht.** `update-1ab-speed.json`, `1ab-speed.zip` und main sind unverändert. Die Seiten bekommen dieses Update erst, wenn jemand es nach main bringt und das Release-Skript laufen lässt.

## Wichtig vorab: Quellordner war veraltet
Im Ordner `speed/` auf main lag noch Version **0.6.6**, veröffentlicht ist aber **0.6.10** (Emojis entfernen, „bleibt nach Update aktiv“, Sicherungs-Verbesserungen). Ich habe deshalb zuerst `speed/` aus `1ab-speed-0.6.10.zip` wiederhergestellt (eigener Commit, ohne die Datei `1ab-speed.php.orig`) und erst darauf aufgebaut. Sonst wären diese Funktionen mit 0.7.0 verloren gegangen.

## Was geändert ist

### 1. Inline-CSS auslagern (neues Modul `speed/modules/css-extern.php`)
- Schalter „Großes Inline-CSS im Seitenkopf als Datei laden“, **standardmäßig aus**, pro Seite in *1AB Speed → Einstellungen* einschaltbar.
- Ausgelagert werden die Style-Blöcke mit diesen IDs (änderbar): `wp-custom-css` (Customizer „Zusätzliches CSS“), `generate-style-inline-css`, `neve-style-inline-css`, `global-styles-inline-css`.
- Zusatzschalter „andere große Style-Blöcke (ab 4 KB, auch ohne ID)“, standardmäßig aus. Den braucht vermutlich **Sparkling**, weil das Theme sein CSS ohne ID ausgibt.
- Die Dateien liegen in `uploads/1ab-speed-css/`. Der Dateiname enthält eine Prüfsumme des Inhalts. Ändert sich das CSS, entsteht automatisch eine neue Datei, also erneuert sich der Cache von selbst.
- Jeder Block wird **genau an seiner Stelle** durch ein `<link>` ersetzt. Dadurch bleibt die Reihenfolge gleich und die Seite sieht gleich aus. Im Browser-Test (Chromium) waren die Screenshots für Desktop und Handy **pixelgleich**.
- In diesen Fällen bleibt das CSS sicher inline:
  - Blöcke unter 1 KB und nicht ausgewählte Blöcke, also z. B. kritisches CSS für den ersten Bildschirm.
  - Seitenrelative Adressen im CSS (`url(bild.png)`, `url(#id)`). Adressen wie `/wp-content/…` werden automatisch absolut gemacht.
  - Der Ordner kann nicht angelegt werden oder ist nicht beschreibbar. Dann folgt eine Stunde Pause und eine Meldung in den Einstellungen.
  - Mehr als 300 Dateien. Das ist ein Schutz, falls ein Block auf jeder Seite anders ist.
  - Customizer-Vorschau, Notaus und Fälle, in denen ein anderes Plugin den Ausgabepuffer durcheinanderbringt.
- **Selbsttest beim Speichern:** Das Plugin schreibt eine Test-Datei und ruft sie über die echte Adresse ab. Bei einer klaren Ablehnung (z. B. 403/404) wird das Modul gesperrt und das CSS bleibt inline. Erreicht sich der Server nur selbst nicht, gibt es lediglich einen Hinweis.
- Aufräumen: Einmal täglich werden Dateien gelöscht, die 30 Tage nicht benutzt wurden. Dateien, die noch benutzt werden, werden wöchentlich aufgefrischt. 30 Tage deshalb, damit alte Seiten im Cloudflare- oder Hoster-Cache nie auf eine gelöschte Datei zeigen.
- Die Auswertung zeigt neu den Punkt „Inline-CSS im Seitenkopf“ (Größe).

### 2. a3 Lazy Load ablösen
Das konnte a3, aber 1AB Speed noch nicht. Jetzt ist es ergänzt:
- **Hintergrundbilder** (`style="background-image:url(…)"` im Beitrag) laden erst, wenn sie fast sichtbar sind.
  - Am Markup ändert sich nur eine zusätzliche Klasse.
  - Ohne JavaScript erscheinen die Bilder ganz normal.
  - Sicherheitsnetz: Läuft das Fußskript nicht (z. B. weil im Theme `wp_footer` fehlt), werden nach dem Laden der Seite alle Hintergründe gezeigt.
- **Autoplay-Videos** (z. B. stumme Hintergrundvideos) laden erst, wenn sie fast sichtbar sind. Normale Videos bekommen wie bisher `preload="none"`.
- **Die ersten N Bilder sofort laden** (Zahl einstellbar, Standard 1, wie bisher). Gezählt werden Bilder, Hintergründe und Autoplay-Videos in der echten Reihenfolge. Nur das allererste Bild bekommt `fetchpriority="high"`.
- **Mehr Stellen:**
  - Block-Widgets und Profilbilder (Gravatar) werden jetzt auch verzögert.
  - Bilder aus Widgets zählen nicht mehr als „erstes Bild“ und nehmen dem Beitragsbild deshalb nicht mehr die Priorität weg.
- **Ausnahmen:**
  - wie bisher nach Klasse
  - neu nach Merkmal `data-no-lazy`/`data-skip-lazy`
  - neu nach Teilen der Bildadresse (z. B. „logo“)
  - neu für ganze Seiten nach Teilen der Seitenadresse (z. B. „/kontakt/“)
- Kleine Fehler aus der Vorversion sind behoben:
  - War „YouTube-Klickvorschau“ aus, wurden Iframes gar nicht verzögert.
  - Mit „YouTube-Vorschaubild laden“ erschien das Vorschaubild nie, weil zwei `style`-Attribute ausgegeben wurden. Jetzt ist es eins, und das Vorschaubild lädt erst, wenn es fast sichtbar ist.
  - Inhalt von `<script>`-Blöcken im Beitrag wird nicht mehr angefasst.
- **Solange a3 aktiv ist** (erkannt über Konstanten, Klassen und die Liste der aktiven Plugins), gibt es kein doppeltes Lazy Load:
  - Bilder, Hintergründe, Autoplay-Videos und Iframes überlässt 1AB Speed dann a3. Bei Iframes setzt es höchstens das eingebaute `loading="lazy"`.
  - Weiter aktiv bleiben die YouTube-Klickvorschau und die Hauptbild-Priorität. Das Hauptbild bekommt zusätzlich die Klasse `a3-notlazy`.
- **Hinweis im Backend:** „a3 Lazy Load kann jetzt deaktiviert werden“. Er erscheint auf der Plugin-Liste, im Dashboard und auf der 1AB-Speed-Seite. Die Auswertung nennt es ebenfalls.

### 3. jquery-migrate nur bei Bedarf
- Schalter „jquery-migrate nicht mehr automatisch laden“, **standardmäßig aus**.
- Wenn er an ist, gilt das nur im Frontend: jquery-migrate hängt dann nicht mehr automatisch an jQuery. Skripte, die es ausdrücklich verlangen, bekommen es weiterhin.
- Die Auswertung zeigt, ob jquery-migrate geladen wird.

### Sonstiges
- Version **0.7.0** (Kopfzeile, `ABSPEED_VER`, `ABBK_VER`).
- ZIP nur im Branch `speed-css-lazyload-alt`: `1ab-speed-0.7.0.zip`, sha256 `a8eda82bf49330b34b256063a343af781e6d7d83ef01b7e865a8ba098d6640da`.

## Testergebnis
- `php -l` ohne Fehler auf allen geänderten Dateien: `speed/1ab-speed.php`, `speed/modules/css-extern.php`, `speed/modules/backup.php`, `tests/test-speed.php`.
- Neuer Test `tests/test-speed.php` mit kleinen WordPress-Stubs: **54 Prüfungen, alle bestanden**. Er deckt Lazy Load, Hintergründe, Videos, Iframes, a3, jquery-migrate, das CSS-Modul mit Rückfällen, Selbsttest und Aufräumen sowie das Speichern der Einstellungen ab.
- Browser-Test mit Chromium:
  - Ausgelagertes CSS: pixelgleich mit inline (Desktop und Handy).
  - Hintergrund unten: zuerst ohne Bild, nach dem Scrollen mit Bild.
  - Autoplay-Video: Quelle erst nach dem Scrollen.
  - Ohne Fußskript: Bild trotzdem sichtbar.
- Vorhandene Tests:
  - `test-hintergrund`, `test-sicherheit`, `test-statistik` bestanden.
  - `test-offline.php` (3 Fehler) und `tests-wl/test-weiterlesen-041.php` (bricht ab) schlagen **schon auf main genauso** fehl. Sie betreffen 1AB Affiliate Help, nicht 1AB Speed.
- Nicht möglich war ein Test in einem echten WordPress mit GeneratePress, Neve und Sparkling. wordpress.org und fremde GitHub-Repos sind von hier aus gesperrt.

## Beim Ausrollen beachten
1. Zum Veröffentlichen den Branch nach main bringen und `./release-1ab-speed.sh speed` ausführen. Wichtig: `speed/` auf main ist dann wieder aktuell, und das ZIP `1ab-speed-0.7.0.zip` aus dem Branch kann man dabei ersetzen oder löschen. Erst dann holen die 8 Seiten das Update.
2. Nach dem Update ändert sich ohne eigenes Zutun Folgendes:
   - Hintergrundbilder und Autoplay-Videos werden verzögert, aber nur auf Seiten **ohne** a3.
   - Widgets und Profilbilder werden verzögert.
   - CSS-Auslagerung und jquery-migrate bleiben aus.
3. **a3 abschalten** (im Browser, pro Seite) und danach eine Seite mit vielen Bildern ansehen. Die Bilder sollten beim Scrollen erscheinen.
4. **CSS-Auslagerung** am besten Seite für Seite einschalten, dann 2–3 Seiten im privaten Fenster ansehen und den Seiten-Cache leeren (Cloudflare, Raidboxes). Bei **Sparkling** zusätzlich „andere große Style-Blöcke“ einschalten. Die Auswertung zeigt, wie viel Inline-CSS übrig bleibt.
5. **jquery-migrate** nur einzeln testen: einschalten, Seite mit Menü, Slider oder Formular öffnen und die Browser-Konsole auf Fehler prüfen. Besonders vorsichtig bei Sparkling, weil das Theme auf Bootstrap/jQuery aufbaut.
6. Notaus wie bisher: `define('ABSPEED_OFF', true);` in wp-config.php.

## Offene Fragen
- Gibt es auf einzelnen Seiten Optimierungs-Plugins, die Skripte verzögern (z. B. WP Rocket „Delay JS“)? Die neuen Skripte sind mit `data-cfasync="false"`/`data-no-optimize` markiert, und das Sicherheitsnetz greift. Trotzdem lohnt dort ein Blick.
- Soll der Auslagern-Schalter nach erfolgreichem Test auf allen Seiten Standard werden? Laut Auftrag ist er vorerst aus.
- Unterscheidet sich das Theme-CSS bei Neve von Seite zu Seite (pro Beitrag)? Dann würden viele Dateien entstehen. Die Grenze liegt bei 300, danach bleibt das CSS inline und die Einstellungen zeigen einen Hinweis. Bitte nach ein paar Tagen die Dateizahl in den Einstellungen ansehen.

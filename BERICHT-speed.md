# Bericht 1AB Speed 0.7.0 (Branch `speed-css-lazyload`)

Stand: 30.11.2026 · **Nicht veröffentlicht.** `update-1ab-speed.json`, `1ab-speed.zip` und die alten ZIPs auf main sind unverändert. Nichts wurde nach main gemergt.

## Vorab: Quellcode auf main war veraltet
Der Ordner `speed/` auf main stand noch auf **0.6.6**, ausgeliefert wird aber **0.6.10** (nur im ZIP). Ich habe darum zuerst den Inhalt von `1ab-speed-0.6.10.zip` nach `speed/` übernommen (eigener Commit) und darauf aufgebaut. Die Datei `1ab-speed.php.orig`, die versehentlich im 0.6.10-ZIP steckt, habe ich weggelassen.

## Was geändert ist

### 1. Inline-CSS auslagern (neues Modul `speed/modules/css-file.php`)
- Schalter „CSS aus dem Seitenkopf in eine Datei auslagern“ – **standardmäßig aus**, pro Seite unter *1AB Speed → Einstellungen* einschaltbar.
- Ausgelagert werden: Customizer „Zusätzliches CSS“ (`wp-custom-css`) und jedes Theme-/Plugin-Inline-CSS, das über WordPress angemeldet ist (z. B. `generate-style-inline`, `neve-style-inline`, `global-styles`).
- Ablage: `wp-content/uploads/1ab-speed-css/<name>-<prüfsumme>.css`. Ändert sich das CSS, entsteht automatisch eine neue Datei mit neuem Namen → Browser und Cloudflare holen sie frisch.
- Der `<link>` steht **genau an der Stelle**, an der vorher der `<style>`-Block stand. Die Reihenfolge der Regeln bleibt also gleich, und weil ein `<link>` im Kopf das Zeichnen genauso abwartet wie vorher der `<style>`-Block, gibt es kein Aufflackern. Ein eigenes „kritisches CSS“ ist deshalb nicht nötig.
- Sicherer Rückfall auf inline, wenn …
  - die Datei nicht geschrieben werden kann (dann 1 Stunde Pause, Meldung in den Einstellungen),
  - das CSS relative Bildadressen enthält (`url(bild.png)`), die aus einer Datei woanders hinzeigen würden,
  - ein Block kleiner als 2 KB ist (lohnt keine eigene Anfrage),
  - ein Block von Seite zu Seite wechselt (mehr als 12 Fassungen in 30 Tagen),
  - der Selbsttest im Backend die Datei nicht abrufen kann (z. B. 403) – dann schaltet es sich selbst zurück auf inline,
  - Customizer-Vorschau oder AMP aktiv ist.
- Seitenabhängige Block-Styles (`core-block-supports`) bleiben immer inline. Weitere Handles kann man im Feld „CSS: diese Style-Handles inline lassen“ eintragen.
- Alte Dateien bleiben 30 Tage nach der letzten Nutzung liegen (für zwischengespeicherte Seiten), danach werden sie gelöscht.
- In den Einstellungen: Selbsttest, Tabelle der ausgelagerten Blöcke, Knopf „CSS-Dateien neu erzeugen“.
- Auswertung zeigt neu „CSS inline im Seitenkopf“ (Größe).

### 2. a3 Lazy Load ablösen (neues Modul `speed/modules/lazy-extra.php` + Anpassungen im Hauptplugin)
Vergleich mit a3 Lazy Load (Bilder in Inhalt, Widgets, Beitragsbildern, Gravataren; Iframes und Videos; Ausschluss per Klasse und Seite):

| a3 Lazy Load | 1AB Speed vorher | 1AB Speed 0.7.0 |
|---|---|---|
| Bilder im Inhalt / Beitragsbild | ja | ja |
| Bilder in Widgets, Theme-Teilen, „Ähnliche Beiträge“ | nur Text-Widgets | **neu: „Ganze Seite“** (natives `loading="lazy"`, Kopfbereich mit Logo bleibt sofort) |
| Gravatare | nein | **neu** |
| Block-/HTML-Widgets (auch Iframes/YouTube) | nein | **neu** |
| Iframes, Videos | ja | ja (+ Klickvorschau YouTube/Vimeo) |
| Hintergrundbilder | – (a3 kann das nicht) | **neu**, Schalter, standardmäßig aus |
| Ausschluss per Klasse | ja | ja, zusätzlich `data-no-lazy` / `data-skip-lazy` |
| Ausschluss per Dateiname | – | **neu** |
| Ausschluss ganzer Seiten | ja | **neu** (Teil der Adresse, eine pro Zeile) |
| Erstes Bild nicht lazy | – | ja (+ `fetchpriority="high"`), gilt jetzt auch fürs erste Hintergrundbild |

- **Kein doppeltes Lazy Load:** a3 wird zuverlässiger erkannt (Konstanten, Klassen und Eintrag in den aktiven Plugins). Solange a3 aktiv ist, lässt 1AB Speed Bilder, fremde Iframes, Hintergründe, Gravatare und die „Ganze Seite“ in Ruhe. Iframes/Bilder, die schon von a3 (oder einem anderen Lazy Load) umgebaut wurden, werden nie noch einmal angefasst. YouTube-Klickvorschau und Hauptbild-Priorität laufen weiter.
- **Hinweis im Backend** (Dashboard, Plugins, 1AB Speed): „a3 Lazy Load kann jetzt deaktiviert werden.“ Sobald a3 aus ist, übernimmt 1AB Speed ohne weiteres Zutun.
- Hintergrundbilder: Elemente mit `style="background-image:url(…)"` bekommen die Klasse `abspeed-bg`; das Bild lädt kurz bevor es sichtbar wird. Ohne JavaScript ist alles wie vorher sichtbar.

### 3. jQuery Migrate nur bei Bedarf (neues Modul `speed/modules/jquery-migrate.php`)
- Schalter, **standardmäßig aus**. Wenn an: Im Frontend wird jQuery ohne Migrate geladen. Migrate kommt trotzdem, wenn ein Skript es selbst als Abhängigkeit nennt oder sein Handle im Feld „Skripte, die jQuery Migrate brauchen“ steht. Backend und Login bleiben unverändert.
- Auswertung zeigt, ob jQuery Migrate auf der Startseite geladen wird.

### Sonstiges
- Version **0.7.0** (Kopfzeile, `ABSPEED_VER`, `ABBK_VER`).
- ZIP `1ab-speed-0.7.0.zip` liegt **nur im Branch** (sha256 steht in der Commit-Nachricht).

## Testergebnis
- Neuer Test `tests/test-speed.php` (Stubs ohne WordPress): **69 Prüfungen, alle bestanden** – inkl. eigenem Durchlauf „a3 ist aktiv“.
- `php -l` auf alle geänderten Dateien: ohne Fehler (PHP 8.3; Code nutzt nichts über PHP 7.4 hinaus).
- Vorhandene Tests: `test-hintergrund`, `test-sicherheit`, `test-statistik` bestanden. `test-offline.php` meldet **3 Fehler** und `tests-wl/test-weiterlesen-041.php` bricht ab – beides war schon auf main so und betrifft 1AB Affiliate Help / Weiterlesen, nicht 1AB Speed.
- **Nicht getestet:** in einem echten WordPress mit GeneratePress/Neve/Sparkling. WordPress und Themes ließen sich in dieser Umgebung nicht herunterladen (wordpress.org und fremde GitHub-Repos gesperrt). Das Verhalten von `WP_Styles` ist in den Stubs nachgebaut.

## Beim Ausrollen beachten
1. Erst auf **einer** Seite testen: ZIP von Hand installieren (Plugins → Installieren → Hochladen) oder per Release-Skript veröffentlichen, wenn alles passt. Achtung: Alle 8 Seiten holen Updates automatisch von main.
2. Nach dem Update ändert sich ohne a3 sofort: „Ganze Seite“ und Gravatare sind standardmäßig **an** (nur natives `loading="lazy"`, ungefährlich). Auf Seiten mit aktivem a3 ändert sich am Lazy Load nichts.
3. CSS auslagern pro Seite einschalten, dann **Seiten-Cache (Raidboxes) und Cloudflare leeren**, Startseite + einen Beitrag + mobil ansehen. Im Selbsttest muss 🟢 stehen. Sieht etwas anders aus: Schalter aus (wirkt sofort) oder den betroffenen Handle unter „inline lassen“ eintragen.
4. a3 Lazy Load im Browser deaktivieren, dann Cache leeren und prüfen, ob Bilder unten auf der Seite und Videos noch erscheinen.
5. jQuery Migrate erst testen, wenn der Rest läuft: einschalten, Seiten durchklicken (Menü mobil, Slider, Formulare), Browser-Konsole auf Fehler prüfen.
6. Der Ordner `uploads/1ab-speed-css/` wird von Backup/Umzug mitgenommen; nach einem Umzug entstehen die Dateien sowieso neu.

## Offene Fragen
- **Sparkling:** Falls das Theme sein Customizer-CSS direkt als `<style>` in den Kopf schreibt (ohne WordPress-Anmeldung), erkennt das Modul es nicht; dann bleibt dieser Teil inline. Die Auswertung zeigt, wie viel CSS danach noch inline steht – wenn es auf den Sparkling-Seiten viel bleibt, kann ich das gezielt nachrüsten.
- Sollen „Ganze Seite“ und Gravatare beim ersten Ausrollen lieber auch standardmäßig aus sein? (Ich habe sie an gelassen, weil sie auf a3-Seiten ohnehin ruhen und sonst nur `loading="lazy"` ergänzen.)
- Hintergrundbilder sind aus Vorsicht standardmäßig aus (großes Titelbild könnte sonst kurz später erscheinen). Auf welchen Seiten soll ich sie einschalten?
- Hinweis zum Auftrag: Das `add_repo`-Werkzeug stand in diesem Lauf nicht zur Verfügung; das Repo war schon geklont, Pushen ging trotzdem.

## Nachtrag (zweiter Lauf, 30.11.2026): Übernahmen aus `speed-css-lazyload-alt`
Die Aufgabe lief zweimal gleichzeitig. Die zweite Fassung liegt im Branch `speed-css-lazyload-alt`. **Dieser Branch hier ist die empfohlene Fassung.** Aus der anderen Fassung habe ich nur kleine Verbesserungen übernommen:
- **YouTube-Vorschaubild:** Es wurden zwei `style`-Attribute ausgegeben. Der Browser nahm nur das erste, deshalb erschien das Vorschaubild nie. Jetzt ist es ein einziges Attribut. Der Fehler steckte schon in 0.6.10.
- **Iframes, wenn die Klickvorschau aus ist:** Bisher wurden dann gar keine Iframes verzögert. Jetzt werden sie wie andere Iframes behandelt.
- **Hintergrundbilder:**
  - Neu ist ein Sicherheitsnetz: Läuft das Fußskript nicht (z. B. weil `wp_footer` fehlt oder ein Optimierer es verzögert), erscheinen alle Hintergründe nach dem Laden der Seite trotzdem.
  - Die Skripte sind mit `data-cfasync="false"`/`data-no-optimize` markiert, damit Cloudflare Rocket Loader & Co. sie nicht verschieben.
- 3 neue Prüfungen. `tests/test-speed.php` meldet „Alles bestanden“ (72 Prüfungen). `php -l` ist ohne Fehler.
- Das ZIP ist neu gebaut: `1ab-speed-0.7.0.zip`, sha256 `d6cf4f80a95ded3c7b448f924febdd18afd754a0876d222f2dce75603db8690f`. Es liegt weiterhin nur im Branch.
- **Nicht geändert:** „Ganze Seite“ bleibt standardmäßig an. Das ist die offene Frage oben und Alexanders Entscheidung.

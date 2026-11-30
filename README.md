# 1AB Affiliate Help

WordPress-Plugin für Amazon-Partnerlinks (Ersatz für AAWP).

## Release
1. Version in `1ab-affiliate-help.php` erhöhen (Kopfzeile und `const VERSION`).
2. Tests laufen lassen: `for t in tests/*.php; do php $t; done` (alle müssen „Alles bestanden“ melden).
3. ZIP mit Ordner `1ab-affiliate-help/` bauen und als `1ab-affiliate-help.zip` ablegen.
4. `update-1ab-affiliate-help.json` mit Version, ZIP-Adresse und `sha256` des ZIPs (`sha256sum 1ab-affiliate-help.zip`) aktualisieren. Das Plugin prüft die Summe vor dem Einspielen.

Die alte Linie `schlanke-amazon-box.*` und `update.json` bleiben nur für Seiten, die noch nicht umgestellt sind.

## Datenschutz und Aufbewahrung
Klick-, Seiten-, A/B- und Heatmap-Daten enthalten keine IP und kein Cookie. Standardmäßig wird nichts gelöscht. Wer will, setzt `sab_aufbewahrung_tage` auf eine Tageszahl, dann werden ältere Zeilen täglich entfernt. Obergrenze der Messungen: `sab_messungen_je_minute` (Filter, Standard 600).

## 1AB-Test-Statistik (Unterordner `statistik/`)
Zweites Plugin im selben Repo (Ordner `mini-statistik/`, Hauptdatei `mini-statistik.php`). Update-Quelle: `statistik/update.json` mit Version, ZIP-Adresse (`statistik/mini-statistik.zip`) und `sha256`. Release: Version in Kopfzeile und `const VERSION` erhöhen, ZIP mit Ordner `mini-statistik/` bauen, nach `statistik/mini-statistik.zip` legen, `sha256sum` in `statistik/update.json` eintragen. Es gibt nur dieses eine Repo für beide Plugins.

### Statistik-Quellcode, Module und Heatmap (ab 0.63.0)
Der Quellcode der Statistik liegt entpackt unter `statistik/src/mini-statistik/`; das ZIP wird daraus gebaut (`cd statistik/src && zip -qrX ../mini-statistik.zip mini-statistik`). Tests: `for t in tests/*.php tests-wl/*.php; do php $t; done` (die Tests in `tests-wl/` prüfen ohne Angabe den Quellcode im Repo).

Module der Statistik (für die spätere Fassung „Pure“ einzeln übernehmbar):
- `mini-statistik.php`: Erfassung, Zentrale/Sende-Seiten, Übersicht mit Reitern.
- `heatmap-modul.php` (`MS_Heatmap`): Heatmap-Erfassung und -Anzeige, nur Zähler je Seite, Tag und Gerät, ohne Kennung. Gleiche Tabelle `{prefix}sab_heat` und gleicher Schalter `sab_heat` wie früher in 1AB Affiliate Help.
- `drilldown-modul.php` (`MS_Drill`): Einzelheiten zu Seite, Produkt, Herkunft, Land (Parameter `ms_d`, `ms_v`).
- `weiterlesen-modul.php`: Weiterlesen & Popup.

Heatmap-Umzug: 1AB Affiliate Help (ab 0.94.0) erfasst und zeigt die Heatmap nur noch, solange keine Statistik ab 0.63.0 aktiv ist (`SAB::heat_bei_statistik()`). Zurückdrehen ohne neue Version: Filter `ms_heatmap_uebernehmen` auf `false`.

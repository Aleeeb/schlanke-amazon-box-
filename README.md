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

Ab 0.63 liegt der Quellcode der Statistik zusätzlich entpackt unter `statistik/src/mini-statistik/` (dort ändern, dann ZIP daraus bauen). Module: `module/heatmap.php` (Heatmap, übernommen aus Affiliate Help, gleiche Tabelle `{prefix}sab_heat`), `module/drilldown.php` (Einzelansichten), `module/ui.php` (Oberfläche). Tests: `for t in tests/*.php tests-wl/*.php; do php $t; done` (die Statistik-Tests nehmen ohne Angabe den Quellcode aus `statistik/src/`).

## Heatmap (ab Affiliate Help 0.94 / Statistik 0.63)
Ist die Statistik ab 0.63 aktiv (Modus Zentrale oder Sender mit Zentrale) und `sab_heat` nicht `0`, erfasst und zeigt die Statistik die Heatmap; Affiliate Help erfasst dann nicht mehr und blendet Ansicht und Leisten-Schalter aus. Sonst macht Affiliate Help alles wie bisher. Beide schreiben in dieselbe Tabelle, eine Seite enthält immer nur ein Heatmap-Skript.

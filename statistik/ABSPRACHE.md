# Absprache für alle, die am Statistik-Plugin arbeiten (Stand 05.12.2026)

Vor jeder Veröffentlichung: `git fetch`, `statistik/update.json` und `git log origin/main -- statistik` ansehen und auf dem neuesten Stand aufbauen. Nie eine ältere Fassung über eine neuere legen. Der Quelltext liegt in `statistik/src/mini-statistik/` (die Zip wird daraus gebaut).

- **main enthält jetzt 0.66.1** = 0.66.0 plus: Weiterlesen-Box und Exit-Popup auch auf Seiten mit Kategorie (federhilfe.de legt alle Artikel als Seiten an, dort lief beides bisher nie). Seiten ohne Kategorie und die Startseite bleiben ausgenommen; Websites ohne Kategorien für Seiten verhalten sich wie bisher. Test: `php tests-wl/test-weiterlesen-seiten-0661.php`.
- Frühere Zeile: main enthielt 0.66.0 = 0.64.4 plus die zuvor nur auf schneckenhilfe.de laufende 0.65.0 (Tagesklicks-Grafik, Echtzeit-Grafik, Tabellen) plus 0.66.0 (Reiter oben, kompakter Kopf, Pure als Schalter, verständlicher Status, Reiter-Fehler behoben). Darauf aufbauen.
- Frühere Zeile: main enthielt 0.64.4 (Klickliste, Heatmap-Flecken, Zahlen an den Links, Popup-Sperre 30 Tage, Widerspruch für die Wiedergabe, schlankeres Zählskript).
- **schneckenhilfe.de meldet 0.65.0.** Diese Fassung steht NICHT im Repo (Stand 02.12.2026). Wer sie gebaut hat: bitte auf main pushen und mit 0.64.4 zusammenführen (`git merge-file`), dann als 0.65.1 oder höher veröffentlichen. Die Seiten dürfen keine Funktionen verlieren.
- Tests: `php tests-wl/test-weiterlesen-seiten-0661.php`, `php tests-wl/test-statistik-0643.php`, `tests-wl/test-pro-064.php`, `tests/test-statistik-alarm.php`, `tests/test-statistik-bots.php`, `tests/test-heatmap-umzug.php`.

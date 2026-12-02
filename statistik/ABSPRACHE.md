# Absprache für alle, die am Statistik-Plugin arbeiten (Stand 02.12.2026)

Vor jeder Veröffentlichung: `git fetch`, `statistik/update.json` und `git log origin/main -- statistik` ansehen und auf dem neuesten Stand aufbauen. Nie eine ältere Fassung über eine neuere legen. Der Quelltext liegt in `statistik/src/mini-statistik/` (die Zip wird daraus gebaut).

- **main enthält 0.64.4** (Klickliste, Heatmap-Flecken, Zahlen an den Links, Popup-Sperre 30 Tage, Widerspruch für die Wiedergabe, schlankeres Zählskript).
- **schneckenhilfe.de meldet 0.65.0.** Diese Fassung steht NICHT im Repo (Stand 02.12.2026). Wer sie gebaut hat: bitte auf main pushen und mit 0.64.4 zusammenführen (`git merge-file`), dann als 0.65.1 oder höher veröffentlichen. Die Seiten dürfen keine Funktionen verlieren.
- Tests: `php tests-wl/test-statistik-0643.php`, `tests-wl/test-pro-064.php`, `tests/test-statistik-alarm.php`, `tests/test-statistik-bots.php`, `tests/test-heatmap-umzug.php`.

# fonts/ – Schriften vom eigenen Server

Standard ist die Systemschrift (keine Datei, am schnellsten). Im Customizer unter Schrift lassen sich für Text und Überschriften wählen:
Fraunces (runde, warme Serifenschrift), Nunito (runde, freundliche Schrift ohne Serifen), Inter (moderne, klare Schrift ohne Serifen)
oder eine eigene WOFF2-Datei aus der Mediathek.

- `<name>.woff2`: variabel, Stärke 400–700, für Text (fett im Text inklusive).
- `<name>-700.woff2`: nur Stärke 700, für Überschriften, wenn sie eine andere Schrift als der Text haben.
- `<name>-OFL.txt`: Lizenz (SIL Open Font License 1.1). Die Dateien sind Untermengen von Fontsource (npm `@fontsource-variable/<name>` 5.3.0),
  gemacht mit fontTools: Latin (U+0020–00FF, Œœ, Ÿ, „“ ‚‘ ‹› « » – — … € ™), Stärke 400–700 bzw. 700, ohne Hinting.

Es wird nur geladen, was gewählt ist (inc/schriften.php), nie von fremden Servern. Grenze je Seite 60 KB (geprüft in theme/pruefung/pruefe-theme.php).

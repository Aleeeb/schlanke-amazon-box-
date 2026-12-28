# Regeln für dieses Repository

## Die neueste Version muss immer ins Repo

Die neueste Version **aller Themes und Pakete** (Plugins) muss immer auf `main` liegen. Das gilt für jede Sitzung und jedes Werkzeug, auch wenn auf einem Rechner gebaut oder direkt auf einer Website eingespielt wurde.

Zu jeder neuen Version gehören:

1. der Quelltext,
2. das ZIP mit Versionsnummer,
3. die passende Update-Datei (`update*.json`). Sie verteilt an die Websites: erst hochsetzen, wenn die Version wirklich ausgerollt werden soll.

Eine Aufgabe ist erst fertig, wenn das auf `main` liegt.

## Vorher prüfen

- Vor dem Hochladen prüfen, ob `main` oder der Arbeitsordner inzwischen eine neuere Version hat. Nie Neueres mit Älterem überschreiben.
- Das Repository ist öffentlich: keine Passwörter, Tokens, Lizenz- oder Pro-Codes und keine privaten Dateien.
- Den Branch `theme-tierhilfe` nicht löschen: Die Update-Adresse des Themes zeigt darauf.
- Auch die Websites prüfen: Die dort installierten Versionen können neuer sein als `main`. Dann den Quelltext suchen und nachtragen, bevor daran weitergebaut wird.

## Theme: Update-Datei = Veröffentlichung

Seit Theme 1.0.0-beta.196 installieren die Websites neue Theme-Versionen selbst. Wer `update-tierhilfe.json` auf `main` hochsetzt, spielt damit innerhalb eines halben Tages auf alle Seiten ein, ohne Rückfrage. Deshalb die neue Version zuerst auf der Testseite (ayuda-babosas.com) einspielen und prüfen, erst dann die Update-Datei hochsetzen.

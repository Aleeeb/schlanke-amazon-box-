# 1AB Anbindung 0.5.0 (auf den Seiten läuft 0.4.1; 0.4.2 und 0.5.0 sind noch nicht ausgerollt)

Verbindet eine WordPress-Seite mit Claude und ChatGPT (MCP, „Streamable HTTP“, OAuth mit PKCE).

**Kein Mensch hat Anmeldung (`inc/oauth.php`) und Schreibwerkzeuge bisher geprüft. Mit dem echten ChatGPT und mit dem echten Etsy ist nichts davon getestet.**

## Was eine Verbindung darf

- **Lesen** und **Entwürfe/Bilder** wie bisher: nichts wird veröffentlicht.
- **Alles verwalten** (nur nach Klick und Passwort eines Administrators, je Verbindung oder „für alle“): Seiten und Beiträge speichern und veröffentlichen, Bilder, SEO-Felder, Menüs, Widgets, Zusatz-CSS, Weiterleitungen, freigegebene Einstellungen von Theme und 1AB-Plugins, Statistik lesen, eigene Pakete aktualisieren, Etsy-Angebote (Titel, Beschreibung, Tags; braucht Etsy Hub ab 0.3.3).
- **Immer gesperrt:** Löschen, Benutzer, Passwörter und Schlüssel, Mailadressen, Partner-Kennungen (nur lesen), fremde Plugins, PHP, neue Skripte/Formulare/fremde iFrames, fremde Adressen in CSS, Menüs, Widgets und Einstellungen.
- **Rückgängig:** Jede Änderung steht 90 Tage im Protokoll (auch auf der Einstellungsseite). Zurückgenommen wird nur, wenn seitdem niemand sonst dort geändert hat. Paket-Updates sind nicht rücknehmbar.
- Die Freigabe steht in der Option `ab_anb_verwalten`, getrennt von den Schlüsseln. Bestehende Verbindungen bleiben beim Update und beim Freigeben erhalten.

## Uploads und bekannte Grenzen

- Hochgeladene Bilder liegen bis zur Freigabe in der Datenbank. Freigegeben wird auf der Einstellungsseite oder beim Veröffentlichen durch jemanden mit Upload-Recht (nur sichtbare `<img>`). Vor dem Veröffentlichen die Bilder in der Vorschau ansehen.
- Neu verbinden ist weiterhin nötig nach 30 Tagen ohne Nutzung, spätestens nach 90 Tagen, nach „Zugang sofort sperren“, Deaktivieren oder Löschen.
- Offen aus der Prüfung vom 27.12.: Mengengrenzen lassen sich durch gleichzeitige Aufrufe überschreiten; alle Verbindungen teilen sich ein Entwurfskonto; geht die Antwort beim Erneuern verloren, kann die Verbindung enden; wer auf `main` schreiben darf, kann Code auf Seiten mit Auto-Update bringen.

- „Alles verwalten“: Ein fremder Text (Kommentar, Etsy-Text) kann eine KI zu falschen Änderungen verleiten. Dagegen helfen nur die Sperren oben, das Protokoll und Rückgängig. Externe Quellen-Links in Beiträgen sind erlaubt.

## Updates behalten Verbindungen

- Bei jeder Änderung an den Tabellenspalten `AB_ANB_SCHEMA` in `inc/kern.php` erhöhen. Die Anpassung läuft beim ersten Aufruf nach dem Update.
- Vor jeder neuen Version `tests/test-update.py` gegen die ausgerollte Version laufen lassen.
- Zum Aktualisieren das ZIP hochladen und „Aktuelle Version ersetzen“. Das Plugin NICHT löschen (löscht alle Verbindungen) und nicht „Zugang sofort sperren“.

- Nach dem Aktivieren ausgeschaltet. Einschalten: Einstellungen > 1AB Anbindung. Dort auch „Zugang sofort sperren“, Verbindungen und Protokoll.
- Besucher: nur die Hauptdatei wird gelesen, keine Abfrage, kein CSS/JS.
- Rücksprung nur zu Claude und ChatGPT (feste Adressen). Zugelassen ist die Client-ID der Website (auch per Registrierung); Kennungen von claude.ai nur nach Freigabe in den Einstellungen. Zustimmung nur durch einen Administrator mit Passwort.
- Schlüssel: nur als SHA-256 gespeichert; Code 2 Minuten, Zugriff 1 Stunde, Erneuerung 30 Tage mit Wechsel, spätestens nach 90 Tagen neu verbinden.
- Jede Seite ist ein eigener Connector. Die Zentrale aus dem Konzept kommt später.
- Bekannte Grenze (Entwürfe): Skripte, `<style>` und fremde iframes werden aus Entwürfen entfernt (gewollt). „kopie_von“ weist darauf hin.

Test: `tests/aufsetzen.sh <WordPress> <sqlite-database-integration>`, dann `php -S 127.0.0.1:8099 router.php` im WordPress-Ordner und `tests/test-anbindung.py <WordPress>`; danach jeweils frisch aufsetzen und `tests/test-verwalten.py <WordPress>` sowie `tests/test-update.py <WordPress> 0.4.1` (auch 0.4.2 und 0.1.0).

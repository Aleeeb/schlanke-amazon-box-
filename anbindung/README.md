# 1AB Anbindung 0.1.0 (Testfassung, noch auf keiner Seite)

Verbindet eine WordPress-Seite mit Claude (MCP, „Streamable HTTP“, OAuth mit PKCE). Lesen und eigene Entwürfe; kein Veröffentlichen, Löschen, Hochladen, keine Plugins, Benutzer oder Einstellungen.

**Nicht auf main und nicht auf Live-Seiten, bevor die Anmeldung (`inc/oauth.php`) unabhängig geprüft ist.**

- Nach dem Aktivieren ausgeschaltet. Einschalten: Einstellungen > 1AB Anbindung. Dort auch „Zugang sofort sperren“, Verbindungen und Protokoll.
- Besucher: nur die Hauptdatei wird gelesen, keine Abfrage, kein CSS/JS.
- Zugelassen ist nur Claude: feste Rücksprung-Adresse `https://claude.ai/api/mcp/auth_callback`, Client-Kennung auf claude.ai/claude.com. Keine offene Client-Registrierung. Claude Code (localhost) ist nicht zugelassen.
- Schlüssel: nur als SHA-256 gespeichert; Code 2 Minuten, Zugriff 1 Stunde, Erneuerung 30 Tage mit Wechsel, spätestens nach 90 Tagen neu verbinden.
- Jede Seite ist ein eigener Connector. Die Zentrale aus dem Konzept kommt später.
- Bekannte Grenze: WordPress entfernt in Entwürfen Skripte, `<style>` und iframes (gewollt). „kopie_von“ weist darauf hin.

Test: `tests/aufsetzen.sh <WordPress> <sqlite-database-integration>`, dann `php -S 127.0.0.1:8099 router.php` im WordPress-Ordner und `tests/test-anbindung.py <WordPress>`.

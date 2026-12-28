# 1AB Spamschutz 0.3.0

Eigener Spamschutz für Kommentare als Ersatz für Akismet. Alles läuft auf dem eigenen Server, es gibt keine Verbindung zu externen Diensten.

## Einführung in drei Schritten
1. **Installieren, Modus „Beobachten“ (Standard).** Das Plugin bewertet jeden neuen Kommentar und protokolliert es, greift aber nicht ein. Akismet bleibt aktiv und entscheidet weiter.
2. **Lernfilter anlernen.** Unter „Lernfilter“ auf „Jetzt trainieren“ klicken (liest freigegebene Kommentare als „echt“ und den Spamordner als „Spam“). Danach lernt er laufend mit: aus deinen Klicks (Spam, Kein Spam, Freigeben) und aus Akismets Urteil „Spam“.
3. **Nach 2–3 Wochen unter „Vergleich mit Akismet“ nachsehen:** Wie viel von Akismets Spam hätte das Plugin allein erkannt? Gab es Falschalarme (echte Kommentare, die als Spam gegolten hätten)? Passt es, auf **Aktiv** stellen und Akismet danach deaktivieren.

## Wie bewertet wird
Jeder Kommentar bekommt Punkte. Ab 30 (einstellbar) kommt er in die Moderation, ab 60 in den Spamordner. Gelöscht wird nie sofort; Spam im Spamordner wird nach 15 Tagen entfernt (einstellbar, wie bei Akismet). Jede Bewertung steht mit Gründen im Protokoll und als Spalte „Spamschutz“ in der Kommentarliste.

| Signal | Punkte |
|---|---|
| Verstecktes Feld (Honigtopf) ausgefüllt | +100 |
| Browser-Angabe fehlt (kein JavaScript) / ungültig | +40 |
| Zu schnell abgeschickt (unter 3 s) / keine Eingabe im Formular | +35 / +25 |
| Pingback/Trackback (Standard: nicht erwünscht) | +70 |
| Bot-Kennung oder leerer User-Agent | +50 / +40 |
| Kein Referer / Referer von fremder Seite | +10 / +20 |
| Links: 1 / 2 / 3 oder mehr; BBCode-Link | +5 / +20 / +40; +40 |
| Kurzlink, verdächtige Endung, Link auf IP-Adresse | +25, +15, +20 |
| Adresse im Namen, Werbewort im Namen, Wegwerf-E-Mail | +30, +25, +25 |
| Spam-Wörter (DE/EN/ES/FR, je Treffer, höchstens 50) | +20 |
| Fremde Schrift (kyrillisch, chinesisch, arabisch …) | +35 |
| Allgemeines Lob mit Link | +25 |
| Viele Absendungen vom selben Besucher (10 Min / 1 Std) | +30 / +50 |
| Früherer Spam vom selben Besucher/E-Mail (1 / 2 / 5 oder mehr) | +10 / +30 / +50 |
| Gleicher Text schon gesendet (1 / 3 oder mehr) | +40 / +60 |
| E-Mail-Absender schon einmal freigegeben | −30 |
| Lernfilter (nach dem, was er gelernt hat) | −70 … +70 |
| Keine Mausbewegung, Berührung, Scrollen oder Tastendruck im Formular (nur Skript Version 2; abschaltbar) | +20 |
| E-Mail-Domain ohne Mailserver (nur wenn eingeschaltet, Standard aus) | +25 |
| Eintrag auf deiner Sperrliste | +100 |
| Eintrag auf deiner Erlaubnisliste (IP, E-Mail, @domain) | −60 |
| Angemeldeter Moderator | nie Spam |

## Neu in 0.3.0
- **Lob-Spam ohne Link**: Lob oder Dank zum Einstieg plus Floskel („werde ich ausprobieren“, „kann es kaum erwarten“, Frage in die Runde) gibt +20; ist der Name leer, höchstens 5 Zeichen lang oder werblich (APK, Casino), noch +15. Dann darf der Lernfilter nichts abziehen, und der Kommentar kommt in die Moderation, auch im Beobachtungsmodus (Einstellung „Lob-Spam zurückhalten“).

## Neu in 0.2.1
- Fehlt die Browser-Angabe (kein echter Browser, z. B. ein Bot, der direkt abschickt), darf der Lernfilter höchstens 10 Punkte abziehen. Grund: Lob-Spam in gutem Deutsch („Toller Beitrag! … Danke für die Tipps!“) sieht für den Lernfilter wie ein echter Kommentar aus und hatte den Abzug sonst bis −68 getrieben.
- „Allgemeines Lob mit Link“ gilt jetzt bis 400 Zeichen (vorher 200); mehr Lob-Formulierungen und einige Spam-Wörter (APK-/Glücksspiel-Seiten) in der Liste.

## Neu in 0.2.0
- **Sperr- und Erlaubnisliste** (eigener Reiter): IP, IP-Netz (`203.0.113.0/24`, auch IPv6), E-Mail-Adresse, `@domain`, Domain (Sperrliste: auch im Kommentartext und im Website-Feld). Die Erlaubnisliste nimmt nur 60 Punkte ab, damit ein gefälschter Absender eindeutigen Spam nicht durchbringt.
- **Verhalten im Formular**: Das Skript meldet, ob irgendeine Zeigerbewegung, Berührung, Scrollen, Taste oder ein Klick stattfand (jeweils einmal, ohne Dauer-Beobachtung). Fehlt alles, gibt es +20 Punkte – nie mehr, damit niemand ausgesperrt wird (Tastatur, Sprachsteuerung, Screenreader). Seiten im Zwischenspeicher mit dem alten Skript (Version 1) werden nicht bestraft.
- **Website-Angabe**: wahlweise unverändert (Standard), „entfernen, wenn Name und Webadresse übereinstimmen“ (der Name wird dann nur ersetzt, wenn er selbst eine Webadresse ist: „Gast“ / „Invité“ / „Invitado“ / „Guest“) oder Feld ausblenden und nie speichern. Moderatoren sind ausgenommen. Greift auch im Beobachtungsmodus.
- **E-Mail-Domain prüfen** (Standard aus): DNS-Abfrage der Domain der Kommentator-Adresse (MX, ersatzweise A/AAAA), Ergebnis wird 7 Tage (negativ 1 Tag) zwischengespeichert. Betrifft nur die Adresse des Kommentators, nicht die eigenen Domains.
- **Aussortiert** (eigener Reiter): die letzten 30 Tage mit Text, Punkten und Gründen; „Kein Spam – freigeben“ bzw. „Spam“ mit einem Klick, der Lernfilter lernt mit. Dazu ein **Dashboard-Widget**.
- Bewusst **kein** Sprach- oder Länderfilter: Deutsche im Ausland und Browser-Übersetzung sind normal.

## Der Lernfilter
Er erkennt Spam an Wörtern, Wortpaaren, Link-Zielen, Absender-Merkmalen und Mustern (naiver Bayes-Filter, wie bei klassischen Mailfiltern). Er lernt nur auf der jeweiligen Seite. Gespeichert werden nur 16-stellige Kürzel und Zähler, keine Texte. Das Gewicht wächst mit dem Lernstoff und gilt voll ab 50 Spam- und 15 echten Kommentaren. Ein trainiertes Modell lässt sich exportieren und auf einer neuen Seite importieren.

## Datenschutz
Besucher-IP, E-Mail und Text stehen im Protokoll nur als nicht umkehrbares Kürzel (HMAC mit geheimem Schlüssel der Seite) und höchstens 90 Tage. Unter „Datenschutz“ steht ein Textbaustein für die Datenschutzerklärung. Das ist keine Rechtsberatung.

## Andere Formulare
Ein Kontaktformular kann das Urteil abfragen:
```php
$r = apply_filters( 'abspam_check_submission', null, array( 'author' => $name, 'email' => $mail, 'content' => $text ) );
if ( $r && $r['decision'] === 'spam' ) { /* nicht senden */ }
```
Ergebnis: `score`, `decision` (`ham`, `hold`, `spam`), `reasons`, `txt`. Für Formulare ohne das Skript im Kommentarformular wird nur auf Inhalt, Links, Vorgeschichte und Lernfilter geprüft.

## Cloudflare und Proxys
Läuft eine Seite hinter Cloudflare, unter „Einstellungen“ die „Besucher-Adresse aus“ auf *Cloudflare* stellen (das Plugin weist im Backend darauf hin). Sonst sehen alle Besucher wie Cloudflare aus. Das Skript im Formular trägt `data-cfasync="false"`, damit Rocket Loader es nicht verschiebt. Seitenzwischenspeicher (auch bei Cloudflare) sind unproblematisch: Im HTML steht nichts, was sich pro Aufruf ändert.

## Geschwindigkeit
Bei normalen Seitenaufrufen gibt es keine Datenbankabfrage durch das Plugin (Einstellungen werden mit den anderen WordPress-Einstellungen in einer Abfrage geladen). Auf Seiten mit Kommentarformular kommen etwa 700 Zeichen HTML und ein kleines Inline-Skript dazu, keine zusätzliche Anfrage. Das Skript hängt nur zwei Lauscher an das Formular selbst (Eingabe, Absenden); es lauscht nicht auf Scrollen oder Mausbewegungen und kostet Besucher, die nie zu den Kommentaren kommen, nichts. Ein Nachladen erst beim Sichtbarwerden wäre ein zusätzlicher Abruf und damit langsamer. Arbeit entsteht erst beim Absenden eines Kommentars (einige kleine Abfragen) und einmal täglich bei der Pflege.

## Notaus
In `wp-config.php`: `define( 'ABSPAM_OFF', true );`

## Grenzen
- Akismet wertet Daten von Millionen Seiten aus und erkennt neue Spam-Wellen sofort. Dieses Plugin kennt nur die eigene Seite. Wie groß der Abstand ist, zeigt der Vergleich im Beobachtungsmodus.
- Das Skript im Formular misst Zeit und Eingaben im Browser. Echte Browser-Bots, die sich wie Menschen verhalten, fängt es nicht; dagegen helfen Lernfilter, Wortliste und Vorgeschichte.
- Blockiert eine Sicherheitsrichtlinie (CSP) Inline-Skripte, fehlt die Browser-Angabe (+40, also „verdächtig“, nicht Spam).
- Spam, den Akismet still verwirft, ohne ihn zu speichern, kann der Vergleich nicht sehen.
- Die Lern-Beispiele im Test sind erfunden. Die Güte auf echten Seiten zeigt erst der Beobachtungsmodus.

## Tests
`php tests/test-spamschutz.php` (Kern) und `php tests/test-spamschutz-wp.php` (WordPress-Anbindung mit Attrappen, ohne echte Datenbank). Beide melden „Alles bestanden“. Das Formular-Skript prüft `tests/test-spamschutz-form.js` in einem simulierten Browser (jsdom, optional; Aufruf steht im Kopf der Datei).

# Bericht: Theme „Tierhilfe“ 1.0.0-beta.3 (01.12.2026)

Branch `theme-tierhilfe`, nichts nach `main` gemergt. ZIP: `theme/tierhilfe-1.0.0-beta.3.zip`, 307 386 Bytes,
SHA-256 `139e33692e986265b5ffcfcf4b5d47457d86ce9d2bf64458ff79421bb18a7757` (steht auch in `update-tierhilfe.json`).

## Anlass
Livetest auf ayuda-babosas.com: Endblock und Seitenleiste waren fehlerhaft. Ursache: Die Stile für den Endblock (`sm-*`) und das
Hinweis-Widget (`uh-*`) standen im „Zusätzlichen CSS“ von Neve. WordPress speichert das je Theme, nach dem Wechsel war es nicht mehr aktiv.
Folge: Tier-Grafiken im Endblock je 800 × 500 px (Endblock 13 149 px hoch statt gut 4 000), Herzsymbole im Hinweis-Widget 280 × 280 px.
Sofortlösung am 01.12.: die Regeln von Hand ins Zusätzliche CSS von Tierhilfe kopiert. Diese Version macht es dauerhaft.

## Was neu ist
1. **Vier neue Bausteine** (aus dem Neve-CSS, aufgeräumt, nur geladen, wenn die Klassen vorkommen):
   - `endblock.css` (7,1 KB): Endblock `sm-world`, `sm-full`, `sm-strip`
   - `endblock-tiere.css` (4,6 KB) und `endblock-tiere2.css` (6,0 KB): die kriechenden Tiere `sm-crawl` (zwei Dateien wegen der 8-KB-Grenze)
   - `hinweis.css` (3,4 KB): Hinweis-Widget `uh-box` und Footer-Liste `sh-pop`
   - Erkennung in `inc/bausteine.php` (Text des Beitrags und der sichtbaren Widgets, Footer immer). Reihenfolge wie früher: nach `sm`.
   - Die 20 Animationen (`@keyframes`) stimmen zahlengenau mit dem Original überein (Prüfsumme je Animation, Original von ayuda gelesen).
   - Beim Aufräumen wiederhergestellt: Die Farbe des Scrollbalken-Daumens im Endblock (`background:var(--a2)`). Beim Kopieren aus dem Browser war sie
     verloren gegangen, weil dessen Ausgabe `var()` in Kurzschreibweisen leert.
2. **Hinweis beim Theme-Wechsel** (`inc/vorheriges-css.php`): Hatte das vorige Theme Zusätzliches CSS, zeigt das Backend einen Hinweis mit
   „In Tierhilfe übernehmen“ und „Hinweis ausblenden“. Nichts geschieht von selbst, das alte CSS bleibt beim alten Theme. Texte auf Deutsch, Spanisch, Französisch.

## Prüfungen
| Prüfung | Ergebnis |
|---|---|
| `php theme/pruefung/pruefe-theme.php` | alle Grenzen eingehalten (neue Bausteine je ≤ 8 KB; Übersetzungen 175 von 175) |
| `php theme/pruefung/test-bausteine-und-altes-css.php` (neu) | 25 von 25 Prüfungen: Erkennung der Bausteine in Beitrag und Widgets, kein Fehlalarm bei ähnlichen Wörtern, Hinweis, Übernehmen, Ausblenden, Recht, Kommentar-Sicherheit |
| CSS-Syntax (tinycss2) | alle 17 Dateien ohne Fehler |
| PHP-Syntax (`php -l`) | alle geänderten Dateien ohne Fehler |
| PHPCS (WordPress-Regeln) | **nicht gelaufen:** Packagist ist für die Sitzung gesperrt. Code im WordPress-Stil geschrieben (Nonce, Rechteprüfung, Escaping, Textdomain), vor der Veröffentlichung auf `main` mit `phpcs` nachholen |
| Browser (Test-WordPress, Lighthouse) | **nicht gelaufen**, erst auf ayuda nach dem Update ansehen |

## Entscheidungen
- **Bausteine im Theme statt im Plugin Affiliate Help.** Das Plugin erzeugt `sm-world` und `uh-box` nicht: Beides ist von Hand gebautes HTML in Beiträgen
  und Widgets, das Plugin wertet den Endblock nur aus. Das Theme ist für alle 8 Seiten vorgesehen und kennt die Baustein-Erkennung schon.
- **Kein automatisches Kopieren** des alten CSS beim Wechsel: Es enthält auch Theme-Eigenes (Neve: `.container`, Menü …) und kann mit Tierhilfe kollidieren.
  Darum Hinweis mit Knopf statt stillem Übernehmen.

## Nach dem Update auf ayuda
Das von Hand eingetragene Zusätzliche CSS (ca. 24 KB, Kopfkommentar „Aus Neve übernommen am 01.12.2026“) ist dann doppelt vorhanden und kann
im Customizer unter „CSS adicional“ geleert werden. Danach Beitrag mit Endblock und Seitenleiste am Handy und am Desktop ansehen.

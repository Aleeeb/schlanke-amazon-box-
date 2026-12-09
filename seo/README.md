# 1AB SEO & Social (Unterordner `seo/`)

Version 0.11.0 (Reiter „Profil“: Name, Texte, Autor, Schwesterseite, YouTube, Affiliate, Naturschutz-Organisationen, Fußzeile und Menütexte je Seite; neutrale Vorlage aus WordPress für alle Seiten außer rattenhilfe.net/rathelp.net, Knöpfe auf de/en/es/fr; Affiliate-Felder aus den Einstellungen ins Profil verschoben; hreflang und llms.txt mit Sprache der Schwesterseite; Test: tests/test-profil-seite.php). Davor 0.10.1 (Umzug: leere Bild-IDs und leere Organisation ignoriert, Bild gleich Beitragsbild = grau). Davor 0.10.0 (Reiter „Umzug von Yoast“ mit Übernahme und Rückgängig, Umzugsmodus solange Yoast/Rank Math aktiv: keine Eingriffe in die Seite; neue Ausgaben: Social-Titel/-Bild je Seite, nofollow, erweiterte Robots, SEO bei Kategorien, Bestätigungscodes, Archiv-Einstellungen, Trennzeichen, Hauptkategorie in Adressen, Ersatz für yoast_breadcrumb(), Weiterleitung alter Yoast-Sitemaps; Kommentare: Datenschutz-Zeile unter dem Absendeknopf wie auf den Schwesterseiten; Test: tests/test-umzug.php). Davor 0.9.1 (Kommentare: Name, E-Mail, Webseite freiwillig, aufklappbarer Datenschutzhinweis mit Link; robots.txt nur ASCII). Davor 0.9.0 (robots.txt als echte Datei, SEO- und GEO-freundlich, Knopf unter Einstellungen; Ampel erkennt gesperrtes /wp-includes/; Test: tests/test-robots.php). Davor 0.6.2 (eBay-Kampagne 5339273684 als Standard; davor 0.6.1: Stand 2026-12-06: Affiliate-Knöpfe als Einstellungen statt fest in profil.php, Ampel-Meldungen für Grün korrigiert, robots-Hinweis korrigiert. Davor 0.6.0: SEO-Ampel und GEO-Check unter Einstellungen > SEO-Ampel, inc/ampel.php, Test: tests/test-ampel.php). ZIP: `seo/1ab-seo.zip` (Ordner `1ab-seo/`, Hauptdatei `1ab-seo.php`), Quelltext lesbar in `seo/1ab-seo/`. sha256 des ZIPs: f60af45aa92eedfb214f1a213ae79576563c16126a0d1fd65702edbb5854304a

## Was drin ist (Stufe 1, läuft auf rattenhilfe.net)
- Profil DE/EN (`inc/profil.php`): Name, Slogan, Affiliate-Text wie Federhilfe, Organisationen mit Logos
- Widgets (`inc/widgets.php`): Affiliate-Hinweis, Naturschutz-Organisationen mit Logo und Buttons, Social
- Frontend (`inc/frontend.php`): Karten für „Weiterführende Artikel“, Autorenbox, Kommentarformular, Quellen als Hochzahl-Fußnoten
- Einrichtung (`inc/einrichtung.php`): Logo und Favicon, Menüs (Haupt- und Fußmenü), Widgets in Seitenleiste und Fußzeile, Einstellungsseite mit „Einrichtung erneut anwenden“

## Bekannte Fehler
- „Einrichtung erneut anwenden“ löscht und erstellt die Menüs neu, aber `nav_menu_locations` bleibt leer. Menüs müssen danach unter Design > Menüs den Orten primary und footer zugewiesen werden. Ursache im Code noch offen.

## Noch nicht gebaut (Stufe 2, Beschreibung im Plugin nennt es schon)
SEO-Titel und Meta-Beschreibung aus den Feldern `rh_description` bzw. Auszug, Canonical, Open Graph / Twitter, hreflang aus `rh_hreflang_alt`, JSON-LD-Schema, Sitemap, robots/llms.txt (GEO), Metabox.

## Leitlinien
Nur so viel Plugin wie nötig; was WordPress selbst kann, bleibt bei WordPress. Keine Fremdaufrufe im Frontend.

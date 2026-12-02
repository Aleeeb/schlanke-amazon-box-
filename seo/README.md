# 1AB SEO & Social (Unterordner `seo/`)

Version 0.2.1 (Stand 2026-12-02; Organisationskarten nur mit Logo und mittigen Knöpfen). ZIP: `seo/1ab-seo.zip` (Ordner `1ab-seo/`, Hauptdatei `1ab-seo.php`), Quelltext lesbar in `seo/1ab-seo/`. sha256 des ZIPs: 33e21b335c2094b3cee17e1c991494a8228d792f8e1ba3da5398a7109df74e48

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

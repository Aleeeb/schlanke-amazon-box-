# MindOfLove Etsy Hub – Version 0.3.2

## 0.3.3
- Titel, Beschreibung und Tags eines Angebots lassen sich über 1AB Anbindung lesen und ändern.

## 0.3.2
- Sperrt Etsy das Blättern auch mit Verbindung, holen andere Sortierungen weitere Angebote. Die Verwaltung zeigt „x von y“.

## 0.3.1
- Große Shops: Etsy begrenzt das Blättern ohne Anmeldung. Eine bestehende Etsy-Verbindung wird deshalb beim Lesen mitgeschickt; ohne Verbindung erscheinen die ersten 100 Angebote.

## 0.3.0 – Weitere eigene Etsy-Shops

- Neuer Shortcode-Zusatz: `[mindoflove_catalog shop="youartnow" limit="60" title="…" text="…" eyebrow="…" price="0"]`.
- Liest nur öffentliche Angebote; dafür genügt der gespeicherte App-Schlüssel, keine zweite Etsy-Verbindung.
- Eigener Zwischenspeicher je Shop. Ein Fehler dort berührt MindOfLove nicht.
- Shopnamen stehen im Menü MindOfLove (voreingestellt: YouArtNow). Bearbeiten und Hochladen gibt es weiter nur für MindOfLove.

## 0.2.28 – Automatischer Abgleich und Fehlerkorrekturen

- Neuer, rein lesender Abgleich alle 4 Stunden (WP-Cron). Vorher gab es nur den Knopf.
- Preise erscheinen nur, wenn der letzte Abgleich höchstens 6 Stunden her ist.
- „Bei Etsy anwenden“ liest das Angebot über die richtige Etsy-Adresse.
- Mehr als 100 Angebote werden vollständig gelesen.
- Abgelaufene Zugänge gelten nicht mehr als „verbunden“.
- Eine Datenbankabfrage weniger auf jeder Besucherseite.

## 0.2.27 – Sichere Bildposition beim Upload

- Die Etsy-Galerie zeigt nach einer Synchronisierung die tatsächliche Bildposition.
- Beim Upload eines neuen Bildes kann eine Position von 1 bis zur nächsten freien Position gewählt werden.
- Einfügen verschiebt vorhandene Bilder nur nach hinten; es entfernt oder überschreibt kein bestehendes Etsy-Bild.
- Die Eingabe wird gegen den zuletzt synchronisierten Bildstand geprüft. Bei einem ungültigen oder veralteten Stand wird nichts zu Etsy gesendet.

Diese Version liest aktive Etsy-Angebote einschließlich vollständiger Beschreibung, Produktmerkmalen, Materialien, Personalisierungsangaben sowie Variantenwerten lesend in den lokalen Katalog ein.
Bei einem fehlgeschlagenen Katalogabruf zeigt sie im privaten Adminbereich den betroffenen Schritt und den HTTP-Status an.
Der Shop-Abruf verarbeitet die einzelne Shop-Antwort korrekt und prüft den Shopnamen MindOfLove vor der Synchronisierung.

Dieses WordPress-Plugin ist die Grundlage für einen kleinen MindOfLove-Bereich auf hilftachtsam.de.

## Bereits enthalten

- Shortcode `[mindoflove_catalog]` für eine öffentliche Katalogseite.
- Ruhiges, responsives Kartenlayout für Produktbilder, Preis und Etsy-Link.
- Private WordPress-Verwaltungsseite **MindOfLove**.
- Lokaler Katalog-Cache als vorbereiteter Datenpunkt.
- Serverseitige OAuth-Verbindung mit PKCE sowie `listings_r`, `listings_w`, `shops_r` und `shops_w`.
- Manueller, rein lesender Abruf der aktiven Etsy-Angebote einschließlich Titel, Etsy-Link, erstem Produktbild und Preis in den lokalen Katalog-Cache.
- Verschlüsselte Speicherung der Zugangsdaten und OAuth-Token; keine Ausgabe im Frontend.
- Produktentwürfe für Titel, Beschreibung und Tags sowie ausdrücklich bestätigter Upload zusätzlicher Etsy-Produktbilder und -videos.
- Medienübersicht mit allen synchronisierten Produktbildern und freien Bild- bzw. Video-Plätzen.

## Bewusste Sicherheitsentscheidung

Die Etsy-Zugangsdaten werden ausschließlich im privaten WordPress-Menü eingegeben, verschlüsselt gespeichert und nie im öffentlichen Seitenquelltext ausgegeben. Schreibende Änderungen laufen nur nach ausdrücklicher Bestätigung im Backend.

## Geplanter nächster Ausbau

1. Die im Menü **MindOfLove** angezeigte HTTPS-Callback-Adresse beim bestehenden Etsy-Seller-App-Eintrag hinterlegen.
2. Keystring und Shared Secret nur im privaten MindOfLove-Menü speichern.
3. Etsy einmalig mit rein lesenden Rechten verbinden.
4. Aktive Listings mit **„Aktive Etsy-Angebote synchronisieren (nur lesen)”** lesend abrufen und in den Katalog-Cache synchronisieren.
5. Prüfseite für Modellumfang, Preis, Bildreihenfolge und Printify-Abgleich ergänzen.
6. Schreibende Etsy-Aktionen getrennt hinter einer ausdrücklichen Freigabe anbieten.

## Testinstallation

1. Den Ordner `mindoflove-etsy-hub` als ZIP-Datei in WordPress unter **Plugins → Installieren → Plugin hochladen** hochladen.
2. Aktivieren.
3. Eine Seite anlegen und dort `[mindoflove_catalog]` einfügen.

Der erste Entwurf zeigt bis zur Etsy-Synchronisierung bewusst keine erfundenen Produkte an.

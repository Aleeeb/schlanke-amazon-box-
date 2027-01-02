# Forschernetz 0.8.0: Stand im Repo
Nur Programm, KEINE Daten (öffentliches Repo). Gesperrte Daten (tötende/gewaltsame Methoden) dürfen nie hinein.
- forschernetz/1ab-forschernetz.zip: Programm, Ordner 1ab-forschernetz/ (Update-Paket)
- forschernetz/update.json: Version, Raw-Adresse der ZIP, SHA-256. Das Plugin fragt diese Datei alle 6 h ab und aktualisiert sich automatisch (Filter auto_update_plugin).
- forschernetz/src/1ab-forschernetz/: Quellcode
Neue Version: Plugin-Kopf und ABFN_VERSION erhöhen, ZIP bauen, SHA-256 in update.json eintragen, alles im selben Commit nach main.
Daten liegen auf den Seiten in wp-content/uploads/1ab-forschernetz/ (data/, private/) und überstehen Updates. Neue Daten kommen als Seiten-ZIP (Programm + data/ + private/) aus Drive, enthalten private Daten, nie veröffentlichen.

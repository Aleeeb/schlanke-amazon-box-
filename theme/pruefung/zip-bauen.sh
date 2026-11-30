#!/bin/bash
# Tierhilfe – baut theme/tierhilfe-<Version>.zip (Ordner tierhilfe/ im ZIP), zeigt die SHA-256-Prüfsumme und schreibt
# update-tierhilfe.json (Repo-Wurzel) für den Theme-Updater (inc/updater.php).
# Aufruf im Repo: bash theme/pruefung/zip-bauen.sh [branch]   (Standard-Branch für die ZIP-Adresse: theme-tierhilfe)
# Vorher: php theme/pruefung/pruefe-theme.php muss „Alle Grenzen eingehalten“ melden.
set -e
cd "$(dirname "$0")/.."
BRANCH="${1:-theme-tierhilfe}"
VER=$(grep -m1 "^Version:" tierhilfe/style.css | sed 's/Version: *//')
Z="tierhilfe-$VER.zip"
php pruefung/pruefe-theme.php > /dev/null || { echo "Prüfung fehlgeschlagen, kein ZIP."; exit 1; }
rm -f "$Z"
find tierhilfe -type f | LC_ALL=C sort | TZ=UTC zip -q -X -D "$Z" -@
SUMME=$(sha256sum "$Z" | cut -d' ' -f1)
printf '{"version":"%s","zip":"https://github.com/Aleeeb/schlanke-amazon-box-/raw/%s/theme/%s","sha256":"%s"}\n' "$VER" "$BRANCH" "$Z" "$SUMME" > ../update-tierhilfe.json
echo "$Z $(stat -c %s "$Z") Bytes, SHA-256 $SUMME"
echo "update-tierhilfe.json geschrieben (Branch $BRANCH)."
php pruefung/pruefe-theme.php | tail -4

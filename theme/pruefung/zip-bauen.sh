#!/bin/bash
# Tierhilfe – baut theme/tierhilfe-<Version>.zip (Ordner tierhilfe/ im ZIP) und zeigt die SHA-256-Prüfsumme.
# Aufruf im Repo: bash theme/pruefung/zip-bauen.sh
# Vorher: php theme/pruefung/pruefe-theme.php muss „Alle Grenzen eingehalten“ melden.
set -e
cd "$(dirname "$0")/.."
VER=$(grep -m1 "^Version:" tierhilfe/style.css | sed 's/Version: *//')
Z="tierhilfe-$VER.zip"
php pruefung/pruefe-theme.php > /dev/null || { echo "Prüfung fehlgeschlagen, kein ZIP."; exit 1; }
rm -f "$Z"
find tierhilfe -type f | LC_ALL=C sort | TZ=UTC zip -q -X -D "$Z" -@
echo "$Z $(stat -c %s "$Z") Bytes, SHA-256 $(sha256sum "$Z" | cut -d' ' -f1)"

#!/usr/bin/env bash
# Builds dist/volunteer-signup.zip (folder volunteer-signup/ inside),
# containing only what WordPress needs. Usage: bin/build-zip.sh
set -euo pipefail
cd "$(dirname "$0")/.."
SLUG=volunteer-signup
rm -rf dist && mkdir -p "dist/$SLUG"
cp -r "$SLUG.php" readme.txt assets includes "dist/$SLUG/"
(cd dist && zip -qr "$SLUG.zip" "$SLUG")
rm -rf "dist/$SLUG"
echo "Built dist/$SLUG.zip ($(grep -m1 -E '^ \* Version:' $SLUG.php | awk '{print $3}'))"

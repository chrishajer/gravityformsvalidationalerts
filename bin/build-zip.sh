#!/usr/bin/env bash
# Builds a distributable zip containing only the files listed in
# bin/dist-manifest.txt (via stage.sh), wrapped in a gravityformsvalidationalerts/
# top-level folder, matching the shape of a real Labs add-on download.
set -euo pipefail

cd "$(dirname "$0")/.."
REPO_ROOT="$(pwd)"
SLUG="gravityformsvalidationalerts"
VERSION="$(grep -m1 '^ \* Version:' validationalerts.php | awk '{print $3}')"
OUT="$REPO_ROOT/${SLUG}_${VERSION}.zip"

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
bin/stage.sh "$STAGE/$SLUG"

rm -f "$OUT"
(cd "$STAGE" && zip -rq "$OUT" "$SLUG")

echo "Built $OUT"

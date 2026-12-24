#!/usr/bin/env bash
# Copies exactly the files/dirs listed in bin/dist-manifest.txt into the given
# staging directory. Used by deploy.sh and build-zip.sh so both ship the
# same file set — nothing dev-only, nothing missing.
set -euo pipefail

cd "$(dirname "$0")/.."

STAGE="${1:?Usage: stage.sh <staging-dir>}"

rm -rf "$STAGE"
mkdir -p "$STAGE"

grep -vE '^\s*(#|$)' bin/dist-manifest.txt | rsync -a -r --files-from=- ./ "$STAGE/"

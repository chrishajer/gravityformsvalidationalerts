#!/usr/bin/env bash
# Deploys the current working tree to one site, shipping only the files
# listed in dist-manifest.txt (via stage.sh). Since the staging directory
# never contains dev-only files, a plain `rsync --delete` from it is safe:
# anything on the destination that isn't in the manifest gets removed.
set -euo pipefail

cd "$(dirname "$0")/.."

TARGET="${1:?Usage: deploy.sh <local|ch|fairwind|gsmtp|rb|all>}"
SLUG="gravityformsvalidationalerts"

deploy_one() {
	local target="$1" dest
	case "$target" in
		local)
			dest="/Users/hajer/Local Sites/claude/app/public/wp-content/plugins/$SLUG"
			;;
		ch|fairwind|gsmtp|rb)
			dest="$target:public_html/wp-content/plugins/$SLUG"
			;;
		*)
			echo "Unknown target: $target (expected local|ch|fairwind|gsmtp|rb|all)" >&2
			exit 1
			;;
	esac

	rsync -az --delete "$STAGE/" "$dest/"
	echo "Deployed to $target"
}

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
bin/stage.sh "$STAGE"

if [[ "$TARGET" == "all" ]]; then
	for t in local ch fairwind gsmtp rb; do
		deploy_one "$t"
	done
else
	deploy_one "$TARGET"
fi

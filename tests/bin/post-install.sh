#!/usr/bin/env bash

set -e

SOURCE="tmp/wordpress/wp-content/plugins/sqlite-database-integration/db.copy"
TARGET="tmp/wordpress/wp-content/db.php"

if [[ ! -f "$SOURCE" ]]; then
	echo "Could not find $SOURCE. Run composer install first."
	exit 1
fi

echo "Copying $SOURCE to $TARGET"

cp "$SOURCE" "$TARGET"

echo "Done"

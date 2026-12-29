#!/bin/sh
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
test -f "$root/receiver/public/index.php" || sh "$root/scripts/fetch-receiver.sh"
find "$root" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
for f in "$root"/scripts/*.sh; do sh -n "$f"; done
php "$root/tests/routes_test.php"

#!/bin/sh
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
test -f "$root/receiver/public/index.php" || sh "$root/scripts/fetch-receiver.sh"
find "$root" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
for f in "$root"/scripts/*.sh; do sh -n "$f"; done
php "$root/tests/routes_test.php"

# Fork enxuto: nada versionado fora da lista KEEP de sync-upstream.sh.
keep=$(sed -n "s/^KEEP='\(.*\)'\$/\1/p" "$root/scripts/sync-upstream.sh")
test -n "$keep"
extra=$(git -C "$root/.." ls-files | grep -Ev "$keep" || true)
[ -z "$extra" ] || { echo "arquivos fora da lista do fork:"; echo "$extra" | head -20; exit 1; }

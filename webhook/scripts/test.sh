#!/bin/sh
# Checks of the webhook host (CI, deploy and sync run it). Needs PHP 8.5 and Composer.
set -eu
root=$(cd "$(dirname "$0")/../.." && pwd)
cd "$root"
test -f vendor/autoload.php || composer install --no-interaction --no-progress --no-scripts
find bin config public src webhook -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
php -l bin/console >/dev/null
# Each script with the shell of its shebang (sync-upstream.sh is bash).
for f in webhook/scripts/*.sh; do case "$(head -1 "$f")" in *bash*) bash -n "$f" ;; *) sh -n "$f" ;; esac; done
APP_SECRET=ci php bin/console lint:container --env=test >/dev/null
php webhook/tests/webhook_test.php
php webhook/tests/switch_test.php

# Lean fork: nothing tracked outside the KEEP list of sync-upstream.sh.
keep=$(sed -n "s/^KEEP='\(.*\)'\$/\1/p" webhook/scripts/sync-upstream.sh)
test -n "$keep"
extra=$(git ls-files | grep -Ev "$keep" || true)
[ -z "$extra" ] || { echo "files outside the fork list:"; echo "$extra" | head -20; exit 1; }

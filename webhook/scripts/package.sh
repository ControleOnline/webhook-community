#!/bin/sh
# Builds the Locaweb package. Usage: package.sh <output-dir> (empty or missing)
#   <out>/webhook-app/   the Symfony app (outside the docroot) with production vendor/
#   <out>/public_html/   index.php (transition switch), .htaccess and the docs assets
set -eu
out=${1:?usage: package.sh <dir>}
root=$(cd "$(dirname "$0")/../.." && pwd)
app="$out/webhook-app"
mkdir -p "$app" "$out/public_html"
cd "$root"
git archive HEAD bin config public src composer.json composer.lock .env | tar -x -C "$app"
chmod +x "$app/bin/console"
composer install --working-dir="$app" --no-dev --no-interaction --no-progress --no-scripts --classmap-authoritative
# APP_SECRET signs nothing here (no session, no form); a fresh one per deploy keeps it out of the repository.
printf 'APP_ENV=prod\nAPP_SECRET=%s\n' "$(openssl rand -hex 16)" > "$app/.env.local"
php "$app/bin/console" assets:install "$out/public_html" --no-interaction >/dev/null
rm -rf "$app/var"
cp webhook/deploy/index.php "$out/public_html/index.php"
cp public/.htaccess "$out/public_html/.htaccess"

#!/bin/sh
# Monta o pacote da Locaweb. Uso: package.sh <pasta-de-saida> (vazia ou inexistente)
set -eu
out=${1:?usage: package.sh <dir>}
root=$(cd "$(dirname "$0")/.." && pwd)
test -f "$root/receiver/public/index.php" || sh "$root/scripts/fetch-receiver.sh"
mkdir -p "$out/public_html" "$out/webhook-receiver" "$out/webhook"
cp -R "$root/receiver/src" "$root/receiver/bin" "$root/receiver/public" "$out/webhook-receiver/"
cp "$root/receiver/config.example.php" "$out/config.example.php"
cp -R "$root/public" "$out/webhook/"
rm -f "$out/webhook/public/.htaccess"
printf "<?php\n\nrequire __DIR__ . '/../webhook/public/index.php';\n" > "$out/public_html/index.php"
cp "$root/public/.htaccess" "$out/public_html/.htaccess"

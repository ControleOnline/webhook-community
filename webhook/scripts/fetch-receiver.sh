#!/bin/sh
# Baixa o receptor (fonte única: ControleOnline/api-platform-integration, pasta webhook-receiver/)
# no commit fixado em webhook/receiver.ref. Uso: fetch-receiver.sh [ref] [destino]
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
ref=${1:-$(cat "$root/receiver.ref")}
dest=${2:-"$root/receiver"}
echo "$ref" | grep -Eq '^[0-9a-f]{40}$' || { echo "ref inválido: $ref" >&2; exit 1; }
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
curl -fsSL --retry 3 -o "$tmp/src.tar.gz" "https://codeload.github.com/ControleOnline/api-platform-integration/tar.gz/$ref"
mkdir "$tmp/x"
tar -xzf "$tmp/src.tar.gz" -C "$tmp/x" --strip-components=1
test -f "$tmp/x/webhook-receiver/public/index.php"
rm -rf "$dest"
cp -R "$tmp/x/webhook-receiver" "$dest"
echo "receptor $ref em $dest"

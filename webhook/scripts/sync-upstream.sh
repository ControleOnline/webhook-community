#!/bin/bash
# Atualização automática do fork: merge de ControleOnline/api-community (dev→dev, master→master)
# e do receptor (webhook/receiver.ref). Roda no workflow sync-upstream.yml.
set -euo pipefail

UPSTREAM=https://github.com/ControleOnline/api-community.git
INTEGRATION=https://github.com/ControleOnline/api-platform-integration.git
# Lista fechada do que existe no fork (também conferida por test.sh). Tudo da api-community fora dela é
# removido a cada merge. Importa nos workflows: o repositório enxerga os segredos da organização, então
# o deploy.yml dela publicaria nos servidores da API.
KEEP='^(webhook/.*|docs/fork\.md|LICENSE|\.github/workflows/(sync-upstream|webhook-ci|webhook-deploy|webhook-key|webhook-configure|webhook-watch)\.yml)$'

status=0
summary() { echo "$*" | tee -a "${GITHUB_STEP_SUMMARY:-/dev/null}"; }

git config user.name "github-actions[bot]"
git config user.email "41898282+github-actions[bot]@users.noreply.github.com"
git remote get-url upstream >/dev/null 2>&1 || git remote add upstream "$UPSTREAM"
git fetch -q --no-recurse-submodules upstream dev master
git fetch -q --no-recurse-submodules origin dev master
latest=$(git ls-remote "$INTEGRATION" refs/heads/master | cut -f1)

for branch in dev master; do
  git checkout -q -f -B "sync-$branch" "origin/$branch"
  head_before=$(git rev-parse HEAD)

  if git merge-base --is-ancestor "upstream/$branch" HEAD; then
    summary "- $branch: já está em dia com api-community@$(git rev-parse --short "upstream/$branch")"
  else
    # Sem detecção de rename: arquivo removido aqui e renomeado lá não pode virar conflito nem voltar.
    git merge -q --no-ff --no-commit -X no-renames "upstream/$branch" >/dev/null 2>&1 || true
    drop=$(mktemp)
    git ls-files -z | { grep -zEv "$KEEP" || true; } | sort -zu >"$drop"
    git update-index --force-remove -z --stdin <"$drop"
    xargs -0 -r rm -rf -- <"$drop"
    rm -f "$drop"
    if [ -n "$(git diff --name-only --diff-filter=U)" ]; then
      conflicts=$(git diff --name-only --diff-filter=U | head -50)
      git merge --abort
      git push -q -f origin "upstream/$branch:refs/heads/automation/sync-$branch" \
        && { [ -n "$(gh pr list -R "$GITHUB_REPOSITORY" --head "automation/sync-$branch" --base "$branch" --state open --json number -q '.[].number')" ] \
          || gh pr create -R "$GITHUB_REPOSITORY" --base "$branch" --head "automation/sync-$branch" \
            --title "sync: conflito com api-community ($branch)" --body "Resolver o merge. Arquivos em conflito:"$'\n'"$conflicts"; } \
        || summary "- $branch: não consegui abrir o PR de conflito"
      summary "- $branch: CONFLITO, ver PR"
      status=1
      continue
    fi
    git commit -q -m "sync: merge api-community $branch"
    summary "- $branch: merge de api-community@$(git rev-parse --short "upstream/$branch")"
  fi

  pinned=$(cat webhook/receiver.ref)
  if [ -n "$latest" ] && [ "$latest" != "$pinned" ]; then
    old=$(mktemp -d); new=$(mktemp -d)
    sh webhook/scripts/fetch-receiver.sh "$pinned" "$old/r" >/dev/null
    sh webhook/scripts/fetch-receiver.sh "$latest" "$new/r" >/dev/null
    if ! diff -rq "$old/r" "$new/r" >/dev/null; then
      echo "$latest" > webhook/receiver.ref
      git commit -q -m "sync: receptor ${latest:0:10}" webhook/receiver.ref
      summary "- $branch: receptor atualizado para ${latest:0:10}"
    fi
    rm -rf "$old" "$new"
  fi

  [ "$(git rev-parse HEAD)" = "$head_before" ] && continue
  rm -rf webhook/receiver
  if ! sh webhook/scripts/test.sh; then
    summary "- $branch: testes do webhook falharam depois do merge; nada publicado"
    status=1
  elif ! git push -q origin "HEAD:$branch"; then
    summary "- $branch: push recusado (mudança em workflow da api-community exige o segredo SYNC_TOKEN)"
    status=1
  fi
done

exit $status

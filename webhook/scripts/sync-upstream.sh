#!/bin/bash
# Automatic fork update: merge of ControleOnline/api-community (dev->dev, master->master). Runs in sync-upstream.yml.
#
# The fork is api-community with only the webhook receiver module:
# - INHERITED files follow api-community (the merge brings their changes);
# - every other tracked file is the fork's own (composer.json, config, src, webhook/...): it keeps the fork's
#   version and anything else api-community adds is dropped;
# - the module pins (controleonline/integration and what it needs) follow the api-community composer.json, so a
#   receiver change released there reaches this host by the same merge.
set -euo pipefail

UPSTREAM=https://github.com/ControleOnline/api-community.git
# Closed list of what exists in the fork (also checked by test.sh). Matters for workflows: this repository sees
# the organization secrets, so api-community's deploy.yml would publish to the API servers.
KEEP='^(composer\.(json|lock)|\.env|\.gitignore|bin/console|config/(bootstrap\.php|bundles\.php|services\.yaml|packages/[a-z_]+\.yaml|routes/[a-z_]+\.(yaml|php))|public/(index\.php|\.htaccess)|src/.+\.php|webhook/.+|docs/fork\.md|LICENSE|\.github/workflows/(sync-upstream|webhook-ci|webhook-deploy|webhook-key|webhook-configure|webhook-watch)\.yml)$'
INHERITED='^(bin/console|config/bootstrap\.php|public/index\.php|LICENSE)$'
MODULES='controleonline/integration controleonline/common controleonline/mcp'

status=0
summary() { echo "$*" | tee -a "${GITHUB_STEP_SUMMARY:-/dev/null}"; }

git config user.name "github-actions[bot]"
git config user.email "41898282+github-actions[bot]@users.noreply.github.com"
git remote get-url upstream >/dev/null 2>&1 || git remote add upstream "$UPSTREAM"
git fetch -q --no-recurse-submodules upstream dev master
git fetch -q --no-recurse-submodules origin dev master

for branch in dev master; do
  git checkout -q -f -B "sync-$branch" "origin/$branch"
  head_before=$(git rev-parse HEAD)

  if git merge-base --is-ancestor "upstream/$branch" HEAD; then
    summary "- $branch: already up to date with api-community@$(git rev-parse --short "upstream/$branch")"
  else
    # No rename detection: a file removed here and renamed there must not come back.
    git merge -q --no-ff --no-commit -X no-renames "upstream/$branch" >/dev/null 2>&1 || true
    # Fork-owned files: back to the fork's version (also resolves their conflicts).
    git ls-tree -r -z --name-only "$head_before" | { grep -zEv "$INHERITED" || true; } \
      | xargs -0 -r git checkout "$head_before" --
    # Anything api-community added outside the fork's own tree is dropped.
    drop=$(mktemp)
    git ls-files -z | { grep -zEv "$INHERITED" || true; } | while IFS= read -r -d '' f; do
      git cat-file -e "$head_before:$f" 2>/dev/null || printf '%s\0' "$f"
    done | sort -zu >"$drop"
    git update-index --force-remove -z --stdin <"$drop"
    xargs -0 -r rm -rf -- <"$drop"
    rm -f "$drop"
    if [ -n "$(git diff --name-only --diff-filter=U)" ]; then
      conflicts=$(git diff --name-only --diff-filter=U | head -50)
      git merge --abort
      git push -q -f origin "upstream/$branch:refs/heads/automation/sync-$branch" \
        && { [ -n "$(gh pr list -R "$GITHUB_REPOSITORY" --head "automation/sync-$branch" --base "$branch" --state open --json number -q '.[].number')" ] \
          || gh pr create -R "$GITHUB_REPOSITORY" --base "$branch" --head "automation/sync-$branch" \
            --title "sync: conflict with api-community ($branch)" --body "Resolve the merge. Conflicting files:"$'\n'"$conflicts"; } \
        || summary "- $branch: could not open the conflict PR"
      summary "- $branch: CONFLICT, see PR"
      status=1
      continue
    fi
    git commit -q -m "sync: merge api-community $branch"
    summary "- $branch: merged api-community@$(git rev-parse --short "upstream/$branch")"
  fi

  # Module pins follow api-community.
  changed=()
  for module in $MODULES; do
    theirs=$(git show "upstream/$branch:composer.json" | jq -r --arg m "$module" '.require[$m] // empty')
    ours=$(jq -r --arg m "$module" '.require[$m] // empty' composer.json)
    if [ -n "$theirs" ] && [ "$theirs" != "$ours" ]; then
      jq --indent 4 --arg m "$module" --arg v "$theirs" '.require[$m] = $v' composer.json >composer.json.tmp
      mv composer.json.tmp composer.json
      changed+=("$module:$theirs")
    fi
  done
  if [ ${#changed[@]} -gt 0 ]; then
    if composer update $MODULES --with-dependencies --no-interaction --no-progress --no-scripts; then
      git commit -q -m "sync: modules ${changed[*]}" composer.json composer.lock
      summary "- $branch: modules ${changed[*]}"
    else
      git checkout -- composer.json composer.lock
      summary "- $branch: modules ${changed[*]} do not resolve here; kept the previous pins"
      status=1
    fi
  fi

  [ "$(git rev-parse HEAD)" = "$head_before" ] && continue
  rm -rf vendor
  if ! sh webhook/scripts/test.sh; then
    summary "- $branch: webhook checks failed after the merge; nothing published"
    status=1
  elif ! git push -q origin "HEAD:$branch"; then
    summary "- $branch: push refused (an api-community workflow change needs the SYNC_TOKEN secret)"
    status=1
  fi
done

exit $status

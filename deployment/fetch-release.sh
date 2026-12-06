#!/usr/bin/env bash
set -euo pipefail

target=$1
revision=${2:-}
if [[ $# == 1 ]]; then
    request="deployment/requests/$target.txt"
    if [[ $(wc -c < "$request") -gt 106 ]]; then
        echo 'Deployment request is too large.' >&2
        exit 1
    fi
    mapfile -t fields < "$request"
    if [[ ${#fields[@]} -lt 1 || ${#fields[@]} -gt 2 || ! ${fields[0]:-} =~ ^[0-9a-f]{40}$ ]] ||
        [[ ${#fields[@]} == 2 && ! ${fields[1]} =~ ^[A-Za-z0-9_-]{1,64}$ ]]; then
        echo 'Provide one lowercase commit SHA and an optional retry ID on the next line.' >&2
        exit 1
    fi
    revision=${fields[0]}
fi
[[ $target == controller || $target == node-nj-01 ]]
[[ $revision =~ ^[0-9a-f]{40}$ ]]
gh api "repos/$GH_REPO/compare/$revision...${GITHUB_SHA:?}" --jq '.status' |
    grep -Exq 'ahead|identical'

umask 077
release_dir="$RUNNER_TEMP/host-panel-release"
mkdir "$release_dir"
gh release download "deploy-$target-$revision" --dir "$release_dir" \
    --pattern release.zip --pattern release.manifest --pattern release.manifest.sig
printf '%s\n' "$target $revision" > "$release_dir/request"

#!/usr/bin/env bash
set -euo pipefail

target=$1
if [[ ${GITHUB_RUN_ATTEMPT:?} != 1 ]]; then
    echo 'Push a new deployment request to obtain a fresh production approval.' >&2
    exit 1
fi
if ! gh api "/repos/$GH_REPO/actions/runs/$GITHUB_RUN_ID/approvals" |
    jq -e --arg target "$target" --arg actor "$GITHUB_ACTOR" '
        any(.[]; .state == "approved"
            and (.user.login | type == "string")
            and ((.user.login | ascii_downcase) != ($actor | ascii_downcase))
            and any(.environments[]; .name == $target))
    ' >/dev/null; then
    echo 'No independent approval was verified for the production environment.' >&2
    exit 1
fi

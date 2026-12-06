#!/usr/bin/env bash
# Run under the isolated signing service account with an authorized GPG agent.
set -euo pipefail
[[ $# == 5 ]] || { echo "Usage: sign-release.sh TARGET COMMIT SEQUENCE REVIEWED_SHA256 DIRECTORY" >&2; exit 2; }
target=$1 revision=$2 sequence=$3 digest=$4
[[ $target == controller || $target == node-nj-01 ]]
[[ $revision =~ ^[0-9a-f]{40}$ && $sequence =~ ^[1-9][0-9]{0,17}$ && $digest =~ ^[0-9a-f]{64}$ ]]
cd "$5"
umask 077
printf '%s  release.zip\n' "$digest" | sha256sum -c --status
printf 'host-panel-release-v1\n%s\n%s\n%s\n%s\n' "$target" "$revision" "$sequence" "$digest" |
    cmp - release.manifest
sig=$(mktemp .release-signature.XXXXXXXX)
trap 'rm -f "$sig"' EXIT
gpg --batch --yes --pinentry-mode error --local-user 60C9C138221B22A7EBA1E8F5229D654C9C23AB47 \
    --detach-sign --output "$sig" release.manifest
# Publish the signature without overwriting an existing release signature.
ln "$sig" release.manifest.sig
cmp "$sig" release.manifest.sig

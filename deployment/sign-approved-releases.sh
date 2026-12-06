#!/usr/bin/env bash
# Run from a release-operator-controlled spool, via a user systemd timer.
set -euo pipefail
signer="$(cd "$(dirname "$0")" && pwd)/sign-release.sh"
cd "${1:?supply the private signing spool directory}"
exec 9>.signing.lock
flock -n 9 || exit 0
shopt -s nullglob
for request in *.approved; do
    [[ -d $request && ! -L $request ]] || exit 1
    name=${request%.approved}
    if [[ ! $name =~ ^(controller|node-nj-01)\.([0-9a-f]{40})\.([1-9][0-9]{0,17})\.([0-9a-f]{64})$ ]]; then
        echo 'Invalid approved signing request name' >&2
        exit 1
    fi
    target=${BASH_REMATCH[1]} revision=${BASH_REMATCH[2]} sequence=${BASH_REMATCH[3]} digest=${BASH_REMATCH[4]}
    # Only this account may enqueue packages and write the state directory.
    # On an interrupted run, verify any completed signature before publication.
    if [[ ! -f $request/release.manifest.sig ]]; then
        "$signer" "$target" "$revision" "$sequence" "$digest" "$request"
    fi
    (
        cd "$request"
        printf '%s  release.zip\n' "$digest" | sha256sum --check --status -
        printf 'host-panel-release-v1\n%s\n%s\n%s\n%s\n' "$target" "$revision" "$sequence" "$digest" | cmp - release.manifest
        gpg --batch --status-fd 1 --verify release.manifest.sig release.manifest 2>/dev/null |
            awk '$1=="[GNUPG:]" && $2=="VALIDSIG" && ($3==fp || $NF==fp) {valid++} END {exit valid!=1}' fp=60C9C138221B22A7EBA1E8F5229D654C9C23AB47
    )
    [[ ! -e $name.signed ]]
    mv -T -- "$request" "$name.signed"
done

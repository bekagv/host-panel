#!/usr/bin/env bash
set -euo pipefail
base=$(mktemp -d)
trap 'gpgconf --homedir "$base/gnupg" --kill gpg-agent; rm -rf "$base"' EXIT
export GNUPGHOME="$base/gnupg"
mkdir -m 700 "$GNUPGHOME" "$base/queue"
gpg --batch --passphrase '' --quick-generate-key 'Disposable CI signer' ed25519 cert 1d
primary=$(gpg --batch --with-colons --list-keys | awk -F: '$1=="fpr" {print $10; exit}')
gpg --batch --passphrase '' --quick-add-key "$primary" ed25519 sign 1d
# Run the integration with a disposable trust anchor. Production scripts pin the real identity.
for script in sign-release.sh sign-approved-releases.sh; do
    sed "s/60C9C138221B22A7EBA1E8F5229D654C9C23AB47/$primary/g" "deployment/$script" > "$base/$script"
    chmod 700 "$base/$script"
done
revision=1111111111111111111111111111111111111111
printf fixture > "$base/release.zip"
digest=$(sha256sum "$base/release.zip")
digest=${digest%% *}
name="node-nj-01.$revision.1.$digest"
mkdir "$base/queue/$name.approved"
cd "$base/queue/$name.approved"
cp "$base/release.zip" .
printf 'host-panel-release-v1\nnode-nj-01\n%s\n1\n%s\n' "$revision" "$digest" > release.manifest
"$base/sign-approved-releases.sh" "$base/queue"
test -s "$base/queue/$name.signed/release.manifest.sig"

#!/usr/bin/env bash
set -euo pipefail

target=${1:?Usage: package-release.sh TARGET SEQUENCE OUTPUT_DIRECTORY}
sequence=${2:?Missing release sequence}
output=${3:?Missing output directory}
[[ $sequence =~ ^[1-9][0-9]{0,17}$ ]]
[[ $target == controller || $target == node-nj-01 ]]
cd "$(git rev-parse --show-toplevel)"
git diff --quiet HEAD
revision=$(git rev-parse HEAD)
mkdir -m 700 -- "$output"
output=$(realpath "$output")
staging=$(mktemp -d)
trap 'rm -rf -- "$staging"' EXIT

if [[ $target == controller ]]; then
    git archive HEAD:controller app artisan bootstrap composer.json database public resources routes |
        tar -xf - -C "$staging"
    test -f controller/vendor/autoload.php
    test -f controller/public/build/manifest.json
    cp -a controller/vendor "$staging/"
    cp -a controller/public/build "$staging/public/"
    rm -rf -- "$staging/bootstrap/cache"
else
    (cd node/agent && CGO_ENABLED=0 GOOS=linux GOARCH=amd64 \
        go build -trimpath -o "$staging/host-node" .)
fi

(cd "$staging" && zip -qr -y "$output/release.zip" .)
digest=$(sha256sum "$output/release.zip")
printf 'host-panel-release-v1\n%s\n%s\n%s\n%s\n' \
    "$target" "$revision" "$sequence" "${digest%% *}" > "$output/release.manifest"
printf 'Unsigned release prepared. Inspect and sign the manifest. Release tag: deploy-%s-%s\n' \
    "$target" "$revision"

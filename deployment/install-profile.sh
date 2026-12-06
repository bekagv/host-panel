#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
target=$1
case "$target" in
 controller) server=vps3880699; args=(apache php-fpm.service 80) ;;
 node-nj-01) server=vps3896967; args=() ;;
 *) exit 2 ;;
esac
[[ $(hostname -s) == "$server" ]] || { echo "Expected host $server" >&2; exit 1; }
keyring=/etc/host-panel-deploy/release-keyring.gpg
[[ -f $keyring && ! -L $keyring && $(stat -c %u "$keyring") == 0 ]]
(( (8#$(stat -c %a "$keyring") & 022) == 0 ))
gpg --batch --show-keys --with-colons "$keyring" |
    awk -F: '$1=="pub" {primary=1} $1=="fpr" && primary {print $10; primary=0}' |
    grep -Fxq 60C9C138221B22A7EBA1E8F5229D654C9C23AB47
bash install-executor.sh "$target" deploy "$keyring" "${args[@]}"
command -v selinuxenabled >/dev/null || { echo "Install libselinux-utils" >&2; exit 1; }
if selinuxenabled; then
    base=/opt/host-panel-deploy/releases
    label() {
        local pattern=$1 sample=$2 type=$3
        if [[ $(matchpathcon -n "$sample") != *":$type:"* ]]; then
            semanage fcontext -a -t "$type" "$pattern"
        fi
        [[ $(matchpathcon -n "$sample") == *":$type:"* ]]
    }
    if [[ $target == controller ]]; then
        label "$base(/.*)?" "$base/sample/public/index.php" httpd_sys_content_t
        label "$base/[^/]+/bootstrap/cache(/.*)?" "$base/sample/bootstrap/cache" httpd_sys_rw_content_t
    else
        label "$base/[^/]+/host-node" "$base/sample/host-node" bin_t
    fi
    restorecon -R "$base"
    restorecon /usr/local/sbin/host-panel-deploy /usr/local/sbin/host-panel-deploy-ssh
fi

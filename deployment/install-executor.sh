#!/usr/bin/env bash
# Install the executor and its policy. Application activation is a separate operation.
set -euo pipefail
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
umask 077

usage() {
    echo 'Usage: install-executor.sh TARGET SSH_USER RELEASE_KEYRING [APP_USER RELOAD_UNIT LOOPBACK_PORT]' >&2
    exit 2
}

fail() {
    printf '%s\n' "$1" >&2
    exit 1
}

[[ $EUID == 0 ]] || fail 'Run the installer with sudo on the staging host.'
[[ $# -ge 3 ]] || usage
target=$1
deploy_user=$2
keyring=$3
[[ $deploy_user =~ ^[a-z_][a-z0-9_-]*$ ]] || usage
deploy_uid=$(id -u "$deploy_user" 2>/dev/null) ||
    fail "SSH deployment account '$deploy_user' does not exist."
[[ $deploy_uid != 0 ]] || fail 'Use a dedicated non-root SSH deployment account.'
[[ -s $keyring && -f $keyring ]] ||
    fail "Public release-signing keyring is missing or empty: $keyring"

case "$target:$#" in
    controller:6)
        app_user=$4
        service=$5
        port=$6
        [[ $app_user =~ ^[a-z_][a-z0-9_-]*$ ]] || usage
        app_uid=$(id -u "$app_user" 2>/dev/null) ||
            fail "Controller application account '$app_user' does not exist."
        [[ $app_uid != 0 ]] || fail 'Use the existing non-root controller application account.'
        [[ $service =~ ^[A-Za-z0-9][A-Za-z0-9_.@-]*\.service$ ]] || usage
        [[ $port =~ ^[1-9][0-9]{0,4}$ && $port -le 65535 ]] || usage
        [[ -x /usr/bin/php && -x /usr/bin/curl ]] || { echo 'Controller requires /usr/bin/php and curl.' >&2; exit 1; }
        ;;
    node-nj-01:3)
        node_uid=$(id -u hostnode 2>/dev/null) ||
            fail 'The existing hostnode service account was not found.'
        [[ $(uname -m) == x86_64 && $node_uid != 0 ]] ||
            fail 'The node requires Linux amd64 and a non-root hostnode account.'
        ;;
    *) usage ;;
esac
[[ ( -x /usr/bin/gpgv || -x /usr/bin/gpgv2 ) && -x /usr/bin/systemctl && -x /usr/bin/sudo ]] ||
    { echo 'Install GnuPG gpgv, systemd and sudo first.' >&2; exit 1; }

python=
for candidate in /usr/bin/python3.11 /usr/bin/python3.12 /usr/bin/python3.13 /usr/bin/python3.14 /usr/bin/python3; do
    if [[ -x $candidate ]] && "$candidate" -I -c 'import sys; sys.exit(sys.version_info < (3, 11))'; then
        python=$candidate
        break
    fi
done
[[ -n $python ]] || { echo 'Install distribution Python 3.11 or newer.' >&2; exit 1; }

source_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
config=/etc/host-panel-deploy
root=/opt/host-panel-deploy
sudoers=/etc/sudoers.d/host-panel-deploy
staging=$(mktemp -d)
trap 'rm -rf -- "$staging"' EXIT
if [[ $target == controller ]]; then
    printf '{"target":"controller","app_user":"%s","service":"%s","health_url":"http://127.0.0.1:%s/up"}\n' \
        "$app_user" "$service" "$port" > "$staging/policy"
else
    printf '{"target":"node-nj-01"}\n' > "$staging/policy"
fi
printf '%s ALL=(root) NOPASSWD: NOSETENV: /usr/local/sbin/host-panel-deploy "", /usr/local/sbin/host-panel-deploy --dry-run, /usr/local/sbin/host-panel-deploy --probe\n' \
    "$deploy_user" > "$staging/sudoers"
/usr/sbin/visudo -cf "$staging/sudoers" >/dev/null

ensure_directory() {
    local directory=$1 mode=$2
    if [[ -e $directory || -L $directory ]]; then
        [[ ! -L $directory && -d $directory && $(stat -c '%u:%a' "$directory") == "0:$mode" ]] ||
            { echo "Unexpected ownership or permissions on $directory" >&2; exit 1; }
    else
        install -d -o root -g root -m "$mode" "$directory"
    fi
}
ensure_file() {
    local proposed=$1 destination=$2 mode=$3
    if [[ -e $destination || -L $destination ]]; then
        [[ ! -L $destination && -f $destination && $(stat -c '%u' "$destination") == 0 ]] &&
            cmp -s -- "$proposed" "$destination" ||
            { echo "Review the existing $destination before changing it." >&2; exit 1; }
        chmod "$mode" "$destination"
    else
        install -o root -g root -m "$mode" "$proposed" "$destination"
    fi
}
ensure_directory "$config" 700
ensure_directory "$root" 755
ensure_directory "$root/releases" 755
ensure_file "$staging/policy" "$config/policy.json" 600
if [[ $keyring != "$config/release-keyring.gpg" ]]; then
    ensure_file "$keyring" "$config/release-keyring.gpg" 600
fi
if [[ ! -e $root/sequence && ! -L $root/sequence ]]; then
    printf '0\n' > "$staging/sequence"
    ensure_file "$staging/sequence" "$root/sequence" 600
fi
if [[ ! -e $root/lock && ! -L $root/lock ]]; then
    : > "$staging/lock"
    ensure_file "$staging/lock" "$root/lock" 600
fi
sed "1c\\#!$python -I" "$source_dir/host-panel-deploy" > "$staging/executor"
install -o root -g root -m 0755 "$staging/executor" /usr/local/sbin/host-panel-deploy
install -o root -g root -m 0755 "$source_dir/ssh-entrypoint.sh" /usr/local/sbin/host-panel-deploy-ssh
ensure_file "$staging/sudoers" "$sudoers" 440
echo 'Executor installed. Authorize the restricted SSH key and verify the baseline before using it.'

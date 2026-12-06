#!/usr/bin/env bash
set -euo pipefail

mode=${1:-deploy}
case "$mode" in
    deploy|dry-run|probe) ;;
    *) exit 2 ;;
esac

[[ -n ${SSH_KEY:-} && -n ${KNOWN_HOSTS:-} ]]
[[ ${SSH_USER:-} =~ ^[a-z_][a-z0-9_-]*$ ]]
[[ ${SSH_HOST:-} =~ ^[A-Za-z0-9][A-Za-z0-9.-]*$ ]]
[[ ${SSH_PORT:-} =~ ^[1-9][0-9]{0,4}$ && $SSH_PORT -le 65535 ]]

umask 077
ssh_dir=$(mktemp -d "$RUNNER_TEMP/host-panel-ssh.XXXXXXXX")
trap 'rm -rf -- "$ssh_dir"' EXIT
printf '%s\n' "$SSH_KEY" | tr -d '\r' > "$ssh_dir/key"
printf '%s\n' "$KNOWN_HOSTS" | tr -d '\r' > "$ssh_dir/known_hosts"
unset SSH_KEY KNOWN_HOSTS

send_input() {
    if [[ $mode != probe ]]; then
        python3 deployment/packet.py "$RUNNER_TEMP/host-panel-release"
    fi
}

send_input | ssh -F /dev/null -T -p "$SSH_PORT" -i "$ssh_dir/key" \
        -o UserKnownHostsFile="$ssh_dir/known_hosts" -o GlobalKnownHostsFile=/dev/null \
        -o StrictHostKeyChecking=yes -o BatchMode=yes -o IdentitiesOnly=yes \
        -o ClearAllForwardings=yes -o ConnectTimeout=15 \
        "$SSH_USER@$SSH_HOST" "$mode"

#!/usr/bin/env bash
set -euo pipefail
[[ $EUID == 0 ]] || { echo 'Run as root'; exit 1; }
[[ $# == 1 && -f $1 ]] || { echo 'Usage: bash install-agent.sh /path/to/host-node'; exit 1; }
if systemctl cat hosting-node.service >/dev/null 2>&1; then
  echo 'Legacy hosting-node.service detected. Preserve existing credentials; review the manual before upgrading.' >&2
  exit 1
fi
getent group hostnode >/dev/null || groupadd --system hostnode
id hostnode >/dev/null 2>&1 || useradd --system --gid hostnode --home-dir /var/lib/hostnode --shell /sbin/nologin hostnode
install -d -o hostnode -g hostnode -m 0700 /var/lib/hostnode
install -m 0755 "$1" /usr/local/bin/host-node
install -m 0644 "$(dirname "$0")/host-node.service" /etc/systemd/system/host-node.service
systemctl daemon-reload
if [[ -f /var/lib/hostnode/host-node/config.json ]]; then
  systemctl enable --now host-node
  systemctl restart host-node
else
  echo 'Enroll as hostnode first using the manual; then enable the service.'
fi

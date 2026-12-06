#!/bin/sh
set -eu

case "${SSH_ORIGINAL_COMMAND:-}" in
    deploy) exec /usr/bin/sudo -n -- /usr/local/sbin/host-panel-deploy ;;
    dry-run) exec /usr/bin/sudo -n -- /usr/local/sbin/host-panel-deploy --dry-run ;;
    probe) exec /usr/bin/sudo -n -- /usr/local/sbin/host-panel-deploy --probe ;;
    *) exit 1 ;;
esac

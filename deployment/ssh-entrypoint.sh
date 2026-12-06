#!/bin/sh
set -eu

case "${SSH_ORIGINAL_COMMAND:-}" in
    deploy) exec /usr/bin/sudo -n -- /usr/local/sbin/host-panel-deploy ;;
    *) exit 1 ;;
esac

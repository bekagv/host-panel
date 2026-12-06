#!/usr/bin/env bash
# Local administrator only. This command is deliberately outside SSH sudo rules.
set -euo pipefail
[[ $EUID == 0 && $(hostname -s) == vps3880699 ]]
mode=${1:-}
revision=${2:-}
[[ $revision =~ ^[0-9a-f]{40}$ ]]
case "$mode:$#" in
 preview:2) args=(--pretend) ;;
 apply:3) [[ $3 =~ ^[A-Za-z0-9._-]{1,120}$ ]]; args=() ;;
 *) echo 'Usage: migrate-controller.sh preview REVISION | apply REVISION VERIFIED_BACKUP_ID' >&2; exit 2 ;;
esac
cd /opt/host-panel-deploy
exec 9<lock
flock -n -x 9
[[ ! -e pending && $(readlink current) == "releases/$revision" ]]
release="$PWD/releases/$revision"
[[ $(realpath "$release/.env") == /var/www/.env ]]
if [[ $mode == apply ]]; then
    logger -t host-panel-deploy "Migration approved for $revision backup $3"
fi
cd "$release"
# Require the already-initialized application database before invoking migrate.
/usr/sbin/runuser -u apache -- /usr/bin/php artisan migrate:status --no-interaction >/dev/null
/usr/sbin/runuser -u apache -- /usr/bin/php artisan migrate --force --no-interaction "${args[@]}"

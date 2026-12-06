#!/usr/bin/env bash
# Read-only inventory before installing the executor or switching document roots.
set -euo pipefail
[[ $EUID == 0 ]] || { echo 'Run as administrator to inspect service settings.' >&2; exit 1; }
check() {
    local description=$1
    shift
    "$@" >/dev/null 2>&1 || { echo "Check failed: $description" >&2; exit 1; }
    printf 'OK %s\n' "$description"
}
check 'deployment user deploy' id deploy
check 'trusted keyring exists' test -s /etc/host-panel-deploy/release-keyring.gpg
case "$(hostname -s)" in
 vps3880699)
    check 'environment root:apache 640' test "$(stat -c '%U:%G %a' /var/www/.env)" = 'root:apache 640'
    check 'storage apache:apache 770' test "$(stat -c '%U:%G %a' /var/www/storage)" = 'apache:apache 770'
    check 'application can read its environment' runuser -u apache -- test -r /var/www/.env
    check 'PHP CLI 8.4' php -r 'exit(PHP_MAJOR_VERSION==8 && PHP_MINOR_VERSION==4 ? 0 : 1);'
    check 'PHP-FPM pool configuration' php-fpm -t
    check 'Nginx configuration' nginx -t
    for unit in php-fpm nginx; do check "$unit.service active" systemctl is-active --quiet "$unit.service"; done
    if [[ $(getenforce) == Enforcing ]]; then
        check 'writable HTTP storage context' bash -c '[[ $(stat -c %C /var/www/storage) == *:httpd_sys_rw_content_t:* ]]'
    fi ;;
 vps3896967)
    check 'agent executable' test -x /usr/local/bin/host-node
    for property in User Group; do
        check "agent service $property is hostnode" test "$(systemctl show -p "$property" --value host-node.service)" = hostnode
    done
    for unit in host-node lshttpd mysqld; do check "$unit.service active" systemctl is-active --quiet "$unit.service"; done
    check 'agent can read enrollment' runuser -u hostnode -- test -r /var/lib/hostnode/host-node/config.json ;;
 *) echo 'Unrecognized host profile' >&2; exit 1 ;;
esac

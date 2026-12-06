#!/usr/bin/env bash
# Local administrator only; no remote command execution.
set -Eeuo pipefail
umask 077
[[ $EUID == 0 ]] || { echo 'Run as root on the hosting node'; exit 1; }
source /etc/os-release
[[ $ID == almalinux && ${VERSION_ID%%.*} == 10 && $(uname -m) == x86_64 ]] || { echo 'Requires AlmaLinux 10 x86_64'; exit 1; }
[[ ! -e /usr/local/RCBIN ]] || { echo 'Third-party licensing detected; use a clean OS'; exit 1; }
install -d -m 0755 /var/lib/host-node-status
exec 9>/run/host-node-install.lock
flock -n 9 || { echo 'Installer already running'; exit 1; }
status(){ local tmp; tmp=$(mktemp /var/lib/host-node-status/.status.XXXXXX); printf '{"stage":"%s","state":"%s","timestamp":%s}\n' "$1" "$2" "$(date +%s)" > "$tmp"; chmod 0644 "$tmp"; mv -f "$tmp" /var/lib/host-node-status/install.json; }
stage=preflight
trap 'status "$stage" failed; echo "Failed at $stage; fix error and rerun" >&2' ERR
status "$stage" running
[[ -t 0 ]] || { status "$stage" failed; echo 'Interactive terminal required'; exit 1; }
read -r -p 'Install packages on this dedicated hosting node? Type YES: ' answer
[[ $answer == YES ]] || { status "$stage" cancelled; exit 0; }
stage=packages; status "$stage" running
dnf install -y curl ca-certificates dnf-plugins-core epel-release
# Do not replace an existing MariaDB installation.
if rpm -q mariadb-server >/dev/null; then echo 'MariaDB installed; manual migration required'; false; fi
dnf install -y mysql8.4-server postfix dovecot firewalld chrony
dnf config-manager --set-enabled crb
dnf install -y pdns pdns-backend-mysql certbot
stage=litespeed; status "$stage" running
if [[ ! -x /usr/local/lsws/bin/lshttpd ]]; then
  echo 'Install Enterprise with the official interactive installer: https://docs.litespeedtech.com/lsws/installation/'
  echo 'Download the official Enterprise tarball, verify vendor integrity, run install.sh with your genuine license, then return here.'
  status "$stage" waiting
  exit 0
fi
/usr/local/lsws/bin/lshttpd -v 2>&1 | grep -qi enterprise
/usr/local/lsws/bin/lshttpd -V
stage=php; status "$stage" running
if ! dnf repolist --enabled | grep -qi litespeed; then
  echo 'Enable official LiteSpeed PHP repository using https://docs.litespeedtech.com/lsws/extapp/php/getting_started/ then rerun.'
  status "$stage" waiting; exit 0
fi
dnf install -y lsphp83 lsphp83-mysqlnd lsphp84 lsphp84-mysqlnd
stage=services; status "$stage" running
systemctl enable --now chronyd mysqld lshttpd
systemctl is-active --quiet mysqld
systemctl is-active --quiet lshttpd
# DNS and mail require customer domains, TLS and explicit configuration before activation.
stage=complete; status "$stage" complete
echo 'Base packages installed. DNS, mail, TLS and PHP handlers still require configuration; no public ports opened.'

#!/usr/bin/env bash
# Administrator-controlled development skeleton, not a writable tenant home.
set -Eeuo pipefail
[[ $EUID == 0 && $# == 1 && $1 =~ ^[1-9][0-9]{0,17}$ ]] || { echo 'Run as root: create-customer.sh CUSTOMER_ID'; exit 1; }
name=hpc$1; home=/home/$name
[[ -d /home && ! -L /home && $(stat -c '%u:%g' /home) == 0:0 ]] || exit 1
exec 9>/run/lock/hosting-customer-create.lock
flock -x 9
if getent passwd "$name" >/dev/null || [[ -e $home || -L $home || -e /var/lib/hosting-customers/$name ]]; then
 echo 'Existing account or directory; inspect and migrate explicitly. Nothing overwritten.' >&2; exit 1
fi
useradd --no-create-home --user-group --home-dir "$home" --shell /sbin/nologin --password '!' "$name"
install -d -o root -g "$name" -m 0711 "$home" "$home/domains"
install -d -o root -g "$name" -m 0750 "$home/logs" "$home/mail" "$home/tmp"
echo "Created $name at $home. Development directories are administrator-owned; no tenant write access or enforced quotas."

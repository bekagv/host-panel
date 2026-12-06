#!/usr/bin/env bash
set -Eeuo pipefail
umask 022
[[ $EUID == 0 && $# == 4 && $1 =~ ^[1-9][0-9]{0,17}$ && $2 =~ ^[1-9][0-9]{0,17}$ && $4 =~ ^8\.[34]$ ]] || { echo 'Usage: website-activate.sh CUSTOMER_ID SITE_ID VERIFIED_DOMAIN PHP_VERSION'; exit 1; }
user=hpc$1; site=w$2; domain=$3; php=$4
[[ ${#domain} -le 253 && $domain =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$ ]] || exit 1
[[ ! -e /usr/local/RCBIN ]] || exit 1
getent passwd "$user" >/dev/null
[[ $(id -u "$user") -ge 1000 && -x /usr/local/lsws/lsphp${php/./}/bin/lsphp ]] || exit 1
systemctl is-active --quiet lshttpd
base=/var/lib/hosting-development-sites
[[ ! -L $base ]] || exit 1
install -d -o root -g root -m 0755 "$base"
[[ $(stat -c '%u:%g:%a' "$base") == 0:0:755 ]] || exit 1
root="$base/$site"
[[ ! -e $root && ! -L $root ]] || { echo 'Site already exists; review manually.'; exit 1; }
read -r -p "Create administrator-owned test site $domain? Type YES: " answer
[[ $answer == YES ]] || exit 1
install -d -o root -g root -m 0755 "$root" "$root/public" "$root/public/.well-known" "$root/public/.well-known/acme-challenge"
cat > "$root/public/index.php" <<PHP
<?php header('Content-Type: text/plain'); echo 'Site $site PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.' worker UID '.(function_exists('posix_geteuid')?posix_geteuid():'unavailable');
PHP
cat <<OUT
Created administrator-owned test root: $root/public
In LiteSpeed WebAdmin create virtual host $site, root $root, config \$SERVER_ROOT/conf/vhosts/$site/vhost.xml, scripts enabled, restrained enabled.
Set document root $root/public, index index.php, auto index disabled.
Map only $domain to HTTP listener port 80.
At virtual-host level create LSAPI app $site-php, socket uds://tmp/lshttpd/$site-php.sock, command /usr/local/lsws/lsphp${php/./}/bin/lsphp, Run As User $user, Run As Group $(id -gn "$user"), Max Connections 1, PHP_LSAPI_CHILDREN=1, Instances 1, Start By Server Yes, initial timeout 60, retry 0, backlog 10.
Add virtual-host script handler php -> LiteSpeed SAPI -> $site-php. Apply graceful restart in WebAdmin.
Verify response and worker UID $(id -u "$user") before recording activation. Never upload tenant code here.
OUT

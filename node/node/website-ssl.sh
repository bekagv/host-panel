#!/usr/bin/env bash
set -Eeuo pipefail
[[ $EUID == 0 && $# == 3 && $1 =~ ^[1-9][0-9]{0,17}$ ]] || { echo 'Usage: website-ssl.sh SITE_ID VERIFIED_DOMAIN ACME_EMAIL'; exit 1; }
site=w$1; domain=$2; email=$3
[[ ${#domain} -le 253 && $domain =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$ && $email =~ ^[^[:space:]@]+@[^[:space:]@]+$ ]] || exit 1
root=/var/lib/hosting-development-sites/$site/public
for p in /var/lib/hosting-development-sites "${root%/public}" "$root" "$root/.well-known" "$root/.well-known/acme-challenge"; do [[ -d $p && ! -L $p && $(stat -c '%u:%g:%a' "$p") == 0:0:755 ]] || { echo "Unsafe path: $p"; exit 1; }; done
systemctl is-active --quiet lshttpd
read -r -p "Issue certificate for verified $domain mapped to $site? Type YES: " answer
[[ $answer == YES ]] || exit 1
certbot certonly --webroot -w "$root" --cert-name "hosting-$site" -d "$domain" --email "$email" --agree-tos --non-interactive --keep-until-expiring
openssl x509 -in "/etc/letsencrypt/live/hosting-$site/fullchain.pem" -noout -dates -subject
printf 'Configure virtual host SSL key: /etc/letsencrypt/live/hosting-%s/privkey.pem\nCertificate: /etc/letsencrypt/live/hosting-%s/fullchain.pem\nMap domain on HTTPS listener port 443 and enable chained certificate. Apply changes in WebAdmin.\n' "$site" "$site"

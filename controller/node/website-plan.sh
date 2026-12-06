#!/usr/bin/env bash
set -euo pipefail
[[ $# == 5 && $1 =~ ^[1-9][0-9]{0,17}$ && $2 =~ ^[1-9][0-9]{0,17}$ && $3 =~ ^[a-z0-9.-]+$ && $4 =~ ^8\.[34]$ && $5 =~ ^(primary|additional)$ ]] || { echo 'Usage: website-plan.sh CUSTOMER_ID SITE_ID DOMAIN PHP_VERSION primary|additional'; exit 1; }
if [[ $5 == primary ]]; then root=/home/hpc$1/public_html; else root=/home/hpc$1/domains/$3/public_html; fi
printf 'Virtual host: w%s\nDocument root: %s\nPHP: %s\n' "$2" "$root" "$4"

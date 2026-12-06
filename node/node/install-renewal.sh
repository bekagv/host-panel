#!/usr/bin/env bash
set -Eeuo pipefail
[[ $EUID == 0 ]] || exit 1
command -v certbot >/dev/null
install -d -o root -g root -m 0755 /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/90-hosting-lsws <<'HOOK'
#!/bin/sh
set -eu
case "${RENEWED_LINEAGE:-}" in /etc/letsencrypt/live/hosting-w[0-9]*) /usr/local/lsws/bin/lswsctrl restart ;; esac
HOOK
chmod 0755 /etc/letsencrypt/renewal-hooks/deploy/90-hosting-lsws
for timer in certbot-renew.timer certbot.timer; do
 if systemctl cat "$timer" >/dev/null 2>&1; then systemctl enable --now "$timer"; systemctl list-timers "$timer" --no-pager; exit 0; fi
done
cat > /etc/systemd/system/hosting-certbot-renew.service <<'UNIT'
[Unit]
Description=Renew Let's Encrypt certificates
[Service]
Type=oneshot
ExecStart=/usr/bin/certbot renew --quiet
UNIT
cat > /etc/systemd/system/hosting-certbot-renew.timer <<'UNIT'
[Unit]
Description=Daily Let's Encrypt renewal
[Timer]
OnCalendar=*-*-* 03:00:00
RandomizedDelaySec=3600
Persistent=true
[Install]
WantedBy=timers.target
UNIT
systemctl daemon-reload
systemctl enable --now hosting-certbot-renew.timer

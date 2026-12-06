# Phase 8.2 — 0.9.2-dev
Development release, local administrator-driven jobs. Controller does not execute remote privileged commands. Do not enable untrusted tenant uploads: isolation and quotas are not yet proven. Existing sites and accounts are not automatically migrated. The first website by database ID uses /home/hpcID/public_html, later websites use /home/hpcID/domains/DOMAIN/public_html. These are administrator-controlled development directories (not writable by tenants). Existing account or site directories are refused. Existing old home paths need explicit migration before use.

## Controller
Upload hosting-phase82-complete.zip to /var/www. Stop the development server if applicable. Run:

```sh
cd /var/www && php artisan down && test ! -f database/migrations/2026_01_03_000000_commercial.php && unzip -o hosting-phase82-complete.zip && composer install --no-interaction && npm install && npm run build && php artisan optimize:clear && php artisan migrate --force && php artisan panel:check-phase82 && php tests/websites.php && php artisan up
```
No .env replacement or APP_KEY reset. Existing local custom code not in base archive is not merged. Migration website_jobs adds persistent jobs (if already ran, Laravel skips it).

## Node
Upload hosting-phase82-node.zip to /root/phase82. Run:

```sh
cd /root/phase82 && unzip -o hosting-phase82-node.zip && cd agent && go test ./... && go build -trimpath -o ../host-node . && cd .. && test -f /var/lib/hostnode/host-node/config.json && bash node/install-agent.sh ./host-node && systemctl is-active host-node lshttpd mysqld
```
Legacy hosting-node.service is deliberately rejected by installer; review legacy config instead. No stack reinstall. Use official licensed LiteSpeed, existing HTTP and HTTPS native XML listeners, SELinux enforcing and appropriate file contexts. No DNS resolver changes. Keep WebAdmin private. Install python3 if needed. Existing home migration must be reviewed manually; do not delete existing account or data.

## Deployment workflow
On node create a new account only if it does not exist: `bash node/create-customer.sh CUSTOMER_ID`. Confirm account skeleton in controller. Verify domain ownership and DNS routing to assigned node. Choose PHP and request SSL in website settings. On controller:

```sh
php artisan panel:website-deploy queue SITE_ID
php artisan panel:website-deploy list
php artisan panel:website-deploy export JOB_ID > /root/website-job.json
```
Use actual numeric IDs. Securely transfer JSON to assigned node /root/phase82/website-job.json. Review manifest; only local trusted admin may apply. On node:

```sh
cd /root/phase82
python3 node/deploy-website.py website-job.json
python3 node/deploy-website.py website-job.json --email YOUR_ACME_EMAIL --apply
```
The executor requires exactly one existing native XML listener on each needed port (80 and, for SSL, 443). It refuses existing virtual hosts/domain conflicts and existing roots, creates root-owned test content, generates a native vhost with PHP settings, modifies mappings, runs configuration check and restart, probes local HTTP for PHP version and expected UID, and optionally requests SSL with Certbot then maps HTTPS and probes TLS without skipping validation. It restores original main config if activation fails; retained site directories and certificate artifacts require manual review, and rollback itself may fail. A private rollback copy is necessary even though no app backup is included. Do not edit WebAdmin concurrently. Actual native XML compatibility and per-vhost PHP UID must be tested on your installation. No automatic redirects, updates to existing vhosts, or automatic remote job transport. Legacy website-activate/website-ssl scripts retain old development paths; use deploy-website.py for new sites.

After successful local and external tests, controller: `php artisan panel:website-deploy confirm JOB_ID --ssl-expiry=YYYY-MM-DD` (actual date; omit expiry for HTTP). On failure use `php artisan panel:website-deploy fail JOB_ID`; review residual files before retry. Renewal: `bash node/install-renewal.sh` and `certbot renew --dry-run` on node. Existing renewal schedules should be reviewed first. Controller SSL expiration remains manually recorded.

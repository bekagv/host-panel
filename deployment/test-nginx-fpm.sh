#!/usr/bin/env bash
# Exercise the shipped routing rules with real Nginx and PHP-FPM on a disposable runner.
set -euo pipefail
base=$(mktemp -d)
worker=
web=
cleanup() {
    if [[ $? != 0 ]]; then cat "$base"/{fpm.out,fpm.log,nginx.log} 2>/dev/null || true; fi
    if [[ -n $web ]]; then kill "$web" 2>/dev/null || true; fi
    if [[ -n $worker ]]; then kill "$worker" 2>/dev/null || true; fi
    rm -rf -- "$base"
}
trap cleanup EXIT
for revision in baseline candidate; do
    mkdir -p "$base/$revision/public"
    printf '%s\n' '<?php echo basename(__DIR__), "\n";' > "$base/$revision/release-health.php"
    printf '%s\n' '<?php echo basename(dirname(__DIR__));' > "$base/$revision/public/index.php"
done
ln -s baseline "$base/current"
cat > "$base/fpm.conf" <<FPM
[global]
error_log = $base/fpm.log
[www]
listen = $base/fpm.sock
pm = static
pm.max_children = 2
php_admin_value[opcache.validate_timestamps] = 0
FPM
"$1" -F -y "$base/fpm.conf" > "$base/fpm.out" 2>&1 &
worker=$!
{
    echo "pid $base/nginx.pid; error_log $base/nginx.log; events {} http { client_body_temp_path $base/body; proxy_temp_path $base/proxy; fastcgi_temp_path $base/fastcgi; uwsgi_temp_path $base/uwsgi; scgi_temp_path $base/scgi; access_log off; server { listen 127.0.0.1:18743;"
    sed -e "s|/opt/host-panel-deploy|$base|g" -e "s|/run/php-fpm/www.sock|$base/fpm.sock|g" \
        -e "s|include fastcgi_params;|include ${FASTCGI_PARAMS:-/etc/nginx/fastcgi_params};|" deployment/nginx-controller.conf.example
    echo '} }'
} > "$base/nginx.conf"
nginx -p "$base" -c "$base/nginx.conf" -g 'daemon off;' &
web=$!
for i in {1..50}; do
    if [[ -S $base/fpm.sock ]] && curl -fsS http://127.0.0.1:18743/up >/dev/null 2>&1; then break; fi
    sleep 0.2
done
for revision in baseline candidate baseline; do
    ln -s "$revision" "$base/next"
    mv -Tf "$base/next" "$base/current"
    for endpoint in up _release; do
        [[ $(curl -fsS "http://127.0.0.1:18743/$endpoint") == "$revision" ]]
    done
done

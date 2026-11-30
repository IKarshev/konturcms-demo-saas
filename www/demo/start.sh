#!/bin/sh
set -eu
cd /var/www
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
php artisan config:clear
if grep -qx 'APP_KEY=' .env; then
    php artisan key:generate --force
fi
if [ ! -e storage/.demo-initialized ]; then
    php artisan demo:seed --fresh
    php artisan cms:settings:set elasticsearch host "${DEMO_ELASTICSEARCH_HOST:?}"
    php artisan cms:settings:set elasticsearch prefix "${DEMO_ELASTICSEARCH_PREFIX:?}"
    for index in news pages products categories questions services; do
        php artisan cms:settings:set elasticsearch "index_$index" true
    done
    php artisan cms:settings:set main search_engine elasticsearch
    php artisan elastic:reindex
    php artisan users:admin "${DEMO_ADMIN_LOGIN:?}" "${DEMO_ADMIN_PASSWORD:?}" --no-interaction
    php artisan optimize:clear
    touch storage/.demo-initialized
fi
if [ ! -e public/storage ] && [ ! -L public/storage ]; then
    php artisan storage:link
fi
chown -R www-data:www-data storage bootstrap/cache
# Public demo URLs use HTTPS; TLS terminates at Traefik before nginx.
if ! grep -q 'fastcgi_param HTTPS on;' /etc/nginx/http.d/default.conf; then
    sed -i '/include fastcgi_params;/a\        fastcgi_param HTTPS on;' /etc/nginx/http.d/default.conf
fi
# Use the image's PHP and nginx settings, with MySQL on the shared network.
sed '/^\[program:mariadb\]/,/^$/d' /etc/supervisord.conf > /tmp/demo-supervisord.conf
exec supervisord -c /tmp/demo-supervisord.conf

#!/bin/sh
set -eu
cd /var/www
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public bootstrap/cache
php artisan config:clear
if grep -qx 'APP_KEY=' .env; then
    php artisan key:generate --force
fi
if [ ! -e storage/.demo-initialized ]; then
    php artisan migrate --force
    php artisan demo:seed
    touch storage/.demo-initialized
fi
if [ ! -e public/storage ] && [ ! -L public/storage ]; then
    php artisan storage:link
fi
chown -R www-data:www-data storage bootstrap/cache
# Use the image's PHP and nginx settings, with MySQL on the shared network.
sed '/^\[program:mariadb\]/,/^$/d' /etc/supervisord.conf > /tmp/demo-supervisord.conf
exec supervisord -c /tmp/demo-supervisord.conf

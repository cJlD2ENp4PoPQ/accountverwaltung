#!/bin/bash

printenv | grep -v '^_=' | while IFS='=' read -r k v; do
    printf 'export %s=%q\n' "$k" "$v"
done > /etc/container.env
chmod 600 /etc/container.env

# Start the cron service
service cron start

# Start nginx in the background, then run PHP-FPM as the foreground process
# (the php-fpm image runs PHP-FPM in the foreground by default)

nginx -t || exit 1
nginx

exec php-fpm
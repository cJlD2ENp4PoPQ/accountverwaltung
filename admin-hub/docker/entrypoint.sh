#!/bin/bash
set -e

# Serverschlüssel aus ADMIN_SERVERS (z. B. "sde,xde,rde") für die nginx-Regex aufbereiten
keys=$(echo "${ADMIN_SERVERS:-}" | tr 'A-Z' 'a-z' | tr -cd 'a-z0-9,')
game=$(echo "$keys" | tr ',' '\n' | grep -v '^$' | grep -vx accounts | paste -sd'|' -)
# ohne Spielserver ein Muster, das nie passt (Schlüssel dürfen keinen Bindestrich enthalten)
[ -n "$game" ] || game="no-game-server"
all="accounts|$game"

sed -e "s/__GAME_KEYS__/$game/g" -e "s/__ALL_KEYS__/$all/g" \
    /etc/nginx/admin.conf.tpl > /etc/nginx/sites-available/default

# Datenverzeichnis (Volume): Benutzer, Aktionslogs, CSRF-Secret
mkdir -p /data/user /data/logs
chown www-data:www-data /data /data/logs
chmod 755 /data

nginx -t
nginx

# php-fpm als Vordergrundprozess
exec php-fpm
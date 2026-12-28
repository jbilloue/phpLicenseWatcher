#!/bin/sh
set -eu

: "${ADMIN_USER:?Set ADMIN_USER}"
: "${ADMIN_PASSWORD:?Set ADMIN_PASSWORD}"
: "${DB_PASSWORD:?Set DB_PASSWORD}"

# Admin account for the web/admin/ pages (bcrypt).
printf '%s' "$ADMIN_PASSWORD" | htpasswd -iBc /etc/apache2/phplw.htpasswd "$ADMIN_USER"
chown root:www-data /etc/apache2/phplw.htpasswd
chmod 640 /etc/apache2/phplw.htpasswd

# cron jobs don't inherit the environment: config.php reads this file.
mkdir -p /run/phplw
printf '%s' "$DB_PASSWORD" > /run/phplw/db_password
chown root:www-data /run/phplw/db_password
chmod 640 /run/phplw/db_password
unset ADMIN_PASSWORD

service cron start
exec apache2-foreground

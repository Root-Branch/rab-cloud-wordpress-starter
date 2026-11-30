#!/bin/sh
set -eu
cd /app

WP_AUTH_SECRET=${WP_AUTH_SECRET:-}
if [ "${#WP_AUTH_SECRET}" -lt 32 ]; then
    echo "WP_AUTH_SECRET must contain at least 32 characters." >&2
    exit 1
fi

mkdir -p /data/uploads
test -w /data/uploads

if [ -f wordpress/wp-content/db.php ]; then
    mkdir -p /data/database
    test -w /data/database
else
    : "${WP_DB_HOST:?Set WP_DB_HOST for MySQL or MariaDB}"
    : "${WP_DB_NAME:?Set WP_DB_NAME for MySQL or MariaDB}"
    : "${WP_DB_USER:?Set WP_DB_USER for MySQL or MariaDB}"
    : "${WP_DB_PASSWORD:?Set WP_DB_PASSWORD for MySQL or MariaDB}"
fi

export PORT=${PORT:-8080}
exec frankenphp run --config /Caddyfile --adapter caddyfile

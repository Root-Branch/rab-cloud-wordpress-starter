#!/bin/sh
set -eu
cd /app
read -r config_key WORDPRESS_PATH < wp-cli.yml
export WORDPRESS_PATH

WP_AUTH_SECRET=${WP_AUTH_SECRET:-}
if [ "${#WP_AUTH_SECRET}" -lt 32 ]; then
    echo "WP_AUTH_SECRET must contain at least 32 characters." >&2
    exit 1
fi

mkdir -p /data/uploads
test -w /data/uploads

if [ "${WP_PERSISTENT_CONTENT:-0}" = "1" ]; then
    if [ ! -d /data/wp-content ]; then
        content_seed=$(mktemp -d /data/.wp-content.XXXXXX)
        cp -a "$WORDPRESS_PATH/wp-content/." "$content_seed/"
        mv "$content_seed" /data/wp-content
    fi
    test -w /data/wp-content
    if [ ! -L "$WORDPRESS_PATH/wp-content" ]; then
        rm -rf "$WORDPRESS_PATH/wp-content"
        ln -s /data/wp-content "$WORDPRESS_PATH/wp-content"
    fi
fi

if [ -f "$WORDPRESS_PATH/wp-content/db.php" ]; then
    mkdir -p /data/database
    test -w /data/database
else
    : "${DB_HOST:-${WP_DB_HOST:?Set DB_HOST for MySQL or MariaDB}}"
    : "${DB_NAME:-${WP_DB_NAME:?Set DB_NAME for MySQL or MariaDB}}"
    : "${DB_USER:-${WP_DB_USER:?Set DB_USER for MySQL or MariaDB}}"
    : "${DB_PASSWORD:-${WP_DB_PASSWORD:?Set DB_PASSWORD for MySQL or MariaDB}}"
fi

exec frankenphp run --config /Caddyfile --adapter caddyfile

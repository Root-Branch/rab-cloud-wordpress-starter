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

caddyfile=/Caddyfile
if [ -f /app/.persistent-config ] && [ "${WP_PERSISTENT_CONTENT:-0}" = "1" ]; then
    # Shell edits to these two files survive restarts and rebuilds. Delete a
    # copy to get the image's version back on the next start.
    mkdir -p /data/config
    for file in php.ini Caddyfile; do
        if [ ! -f "/data/config/$file" ]; then
            cp "/app/$file" "/data/config/.$file.tmp"
            mv "/data/config/.$file.tmp" "/data/config/$file"
        fi
        # An edit at the old path lands on the volume too.
        ln -sf "/data/config/$file" "/app/$file"
    done
    ln -sf /data/config/php.ini "${PHP_INI_DIR:-/usr/local/etc/php}/conf.d/php.ini"
    # A broken Caddyfile would crash-loop the container and lock the shell out.
    if frankenphp validate --config /data/config/Caddyfile --adapter caddyfile >/dev/null; then
        caddyfile=/data/config/Caddyfile
    else
        echo "/data/config/Caddyfile is not valid; using the image's Caddyfile." >&2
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

    # MySQL may still be starting (for example a sidecar in the same pod), so
    # wait for it before deciding whether WordPress is installed.
    db_wait=${WP_DB_WAIT_SECONDS:-180}
    until php -r '
        $env = static fn ($key) => getenv($key) ?: getenv("WP_" . $key);
        mysqli_report(MYSQLI_REPORT_OFF);
        [$host, $port] = array_pad(explode(":", $env("DB_HOST"), 2), 2, null);
        $flags = filter_var(getenv("DB_SSL"), FILTER_VALIDATE_BOOLEAN) ? MYSQLI_CLIENT_SSL : 0;
        $db = mysqli_init();
        exit(@mysqli_real_connect($db, $host, $env("DB_USER"), $env("DB_PASSWORD"), $env("DB_NAME"), $port ? (int) $port : null, null, $flags) ? 0 : 1);
    ' > /dev/null 2>&1; do
        if [ "$db_wait" -le 0 ]; then
            echo "Database did not become reachable; exiting so the container restarts." >&2
            exit 1
        fi
        echo "Waiting for the database..."
        sleep 3
        db_wait=$((db_wait - 3))
    done
fi

# Install WordPress before serving traffic so the public installer is never
# reachable. Restarts and redeploys skip this once WordPress is installed.
if ! wp core is-installed > /dev/null 2>&1; then
    if [ -z "${WP_ADMIN_USER:-}" ] || [ -z "${WP_ADMIN_PASSWORD:-}" ] || [ -z "${WP_ADMIN_EMAIL:-}" ] || [ -z "${WP_HOME:-}" ]; then
        echo "WordPress is not installed. Set WP_HOME, WP_ADMIN_USER, WP_ADMIN_PASSWORD and WP_ADMIN_EMAIL to install it." >&2
        exit 1
    fi
    echo "Installing WordPress..."
    wp core install \
        --url="$WP_HOME" \
        --title="${WP_TITLE:-WordPress}" \
        --admin_user="$WP_ADMIN_USER" \
        --admin_password="$WP_ADMIN_PASSWORD" \
        --admin_email="$WP_ADMIN_EMAIL" \
        --skip-email
fi

exec frankenphp run --config "$caddyfile" --adapter caddyfile

#!/bin/sh
set -eu

settings=$(php scripts/settings.php build)
wordpress_version=${settings% *}
sqlite_version=${settings#* }

stage=$(mktemp -d "$PWD/.wordpress-build.XXXXXX")
trap 'rm -rf "$stage"' EXIT

download() {
    curl --fail --silent --show-error --location --retry 3 --proto '=https' --proto-redir '=https' "$1" -o "$2"
}

download "https://wordpress.org/wordpress-$wordpress_version.tar.gz" "$stage/wordpress.tar.gz"
tar -xzf "$stage/wordpress.tar.gz" -C "$stage"
site="$stage/wordpress"
mkdir -p "$site/wp-content"
ln -s /data/uploads "$site/wp-content/uploads"
cp scripts/wp-config.php "$site/wp-config.php"

if [ "$sqlite_version" = off ]; then
    install-php-extensions mysqli
else
    install-php-extensions pdo_sqlite sqlite3
    apt-get update
    apt-get install -y --no-install-recommends sqlite3
    rm -rf /var/lib/apt/lists/*
    php -r '
        $version = (new PDO("sqlite::memory:"))->query("SELECT sqlite_version()")->fetchColumn();
        if (version_compare($version, "3.37.0", "<")) {
            fwrite(STDERR, "SQLite 3.37.0 or newer is required.\n");
            exit(1);
        }
    '
    download "https://downloads.wordpress.org/plugin/sqlite-database-integration.$sqlite_version.zip" "$stage/sqlite.zip"
    unzip -q "$stage/sqlite.zip" -d "$site/wp-content/plugins"
    plugin="$site/wp-content/plugins/sqlite-database-integration"
    test -f "$plugin/wp-includes/sqlite/db.php"
    sed 's|{SQLITE_PLUGIN}|sqlite-database-integration/load.php|g' "$plugin/db.copy" > "$site/wp-content/db.php"
fi

mv -T "$site" wordpress

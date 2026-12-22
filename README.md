# WordPress on Rab Cloud

## Choose versions

Edit [composer.json](composer.json). Set `require.php` to an exact PHP version and choose the WordPress and FrankenPHP versions under `extra.wordpress`. SQLite is enabled by default. Set `sqlite.enabled` to `false` for MySQL or MariaDB. SQLite uses the selected `sqlite.plugin-version` (3.1.0 or newer).

Set `extra.wordpress.wp-cli` to an exact release version to change WP-CLI. It defaults to `2.12.0` and takes effect on the next build.

Add PHP extension packages to `extra.wordpress.php-extensions`, for example `["imagick/imagick", "phpredis/phpredis"]`. The build uses `install-php-extensions` first, with PIE as a fallback. Extensions must support your chosen PHP version. Leave the list empty for no additional extensions.

Set `extra.wordpress.path` to change where WordPress is installed inside the image. It defaults to `/app/wordpress` and must be an unused directory directly under `/app`. Rebuild to update both the web root and the WP-CLI path. Mount persistent storage at `/data`.

After changing PHP or FrankenPHP, run `composer sync-railpack` and commit both JSON files. The pair must have a published FrankenPHP image tag for Debian Trixie.

## Deploy

1. Connect this repo as a Generic App using Railpack. Set the service port to `8080` and mount a persistent volume at `/data` for uploads and the SQLite database. Use one replica and a `ReadWriteOnce` volume for SQLite.
2. Set `WP_HOME` to the public URL and set `WP_AUTH_SECRET` once using `openssl rand -hex 32`. For MySQL or MariaDB, also set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD`. Set `DB_SSL=true` if the server requires an encrypted connection.
3. Set `WP_ADMIN_USER`, `WP_ADMIN_PASSWORD`, `WP_ADMIN_EMAIL` and optionally `WP_TITLE`. On first start the container waits for the database and installs WordPress with these before serving traffic; the web installer (`/wp-admin/install.php`) is always blocked. Then deploy and sign in at `/wp-admin`. Rebuild the image to update core, plugins, or themes. Switching databases requires a data migration.

The image includes WP-CLI and `less`. In the container shell, run `wp --allow-root core version` or `wp --allow-root help`.

V2 single-pod apps set `WP_PERSISTENT_CONTENT=1`: plugins and themes can be installed and updated in WordPress admin. Content is seeded once into `/data/wp-content` and kept across restarts and rebuilds; uploads remain in `/data/uploads`. Later image builds do not replace installed plugins or themes. WordPress core still comes from the image. HA keeps file modifications disabled.

Starter sites created on Rab Cloud also keep `php.ini` and the `Caddyfile` on the volume when they run as a single pod. The first start copies both to `/data/config/`; edit them there in the shell and restart the app. `/app/php.ini` and `/app/Caddyfile` link to those copies, so an edit at either path is kept. The copies survive restarts and rebuilds, so later changes to these two files in the image do not reach the site. Delete a copy and restart to get the image's version back. An invalid `/data/config/Caddyfile` is ignored with a log message and the image's file is used. To enable this in your own fork, set `extra.wordpress.persistent-config` to `true` and `WP_PERSISTENT_CONTENT=1`.

WordPress core always comes from the image, so it is updated by changing the version and rebuilding, never from inside the site. `mu-plugins/rab-cloud.php` removes the core update option from WordPress admin (plugins and themes can still be updated there on single-pod sites), and `scripts/wp-cli-guard.php` stops `wp core update` and `wp core download`. The image's `mu-plugins/` folder replaces `wp-content/mu-plugins`; files in the site's own `wp-content/mu-plugins` are still loaded.

## Build locally

```sh
railpack prepare . --plan-out railpack-plan.json
docker buildx build . --load -f railpack-plan.json \
  --build-arg BUILDKIT_SYNTAX=ghcr.io/railwayapp/railpack-frontend:v0.41.0 \
  -t wordpress-starter
```

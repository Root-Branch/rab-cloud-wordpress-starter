# WordPress on Cardamon PaaS

This repository builds WordPress with Railpack's PHP provider and FrankenPHP. The default image uses SQLite.

## Image settings

Edit [composer.json](composer.json) before building.

| Setting | Default | Format |
| --- | --- | --- |
| `require.php` | `8.4.28` | Exact PHP 8 patch version, 8.2 or newer |
| `extra.wordpress.version` | `7.1.5` | WordPress release version |
| `extra.wordpress.frankenphp` | `1.14.0` | Exact FrankenPHP release |
| `extra.wordpress.sqlite.enabled` | `true` | JSON boolean. Set to `false` for MySQL or MariaDB |
| `extra.wordpress.sqlite.plugin-version` | `3.1.3` | SQLite Database Integration release, 3.1.0 or newer |

When changing PHP or FrankenPHP, run `composer sync-railpack` (or `php scripts/settings.php sync`) and commit both files. Railpack resolves its PHP image before it runs Composer, so the sync command records the combined image tag in `railpack.json`. Choose a PHP and FrankenPHP pair with a published `dunglas/frankenphp:<frankenphp>-php<php>-trixie` tag. WordPress and SQLite settings take effect directly from `composer.json` on the next build.

SQLite mode includes PHP's PDO SQLite and SQLite3 extensions, the SQLite CLI, the WordPress SQLite Database Integration plugin, and its `wp-content/db.php` drop-in. WordPress uses the drop-in during installation. The default plugin release requires WordPress 6.4 or later. Changing database modes selects a different backend. Migrate data before switching an existing site.

## Deploy to PaaS

1. Connect the Git repository as a Generic App with the Railpack builder and the repository root as its build directory.
2. Set the service port to `8080`. If using a different port, set `PORT` to the same value.
3. Mount persistent storage at `/data`. Uploads are stored in `/data/uploads`. SQLite stores its database and sidecar files in `/data/database`, outside the web root. Use one replica and a `ReadWriteOnce` volume that supports local filesystem locking for SQLite.
4. Set `WP_AUTH_SECRET` to a stable secret of at least 32 characters. Generate one with `openssl rand -hex 32`. Set `WP_HOME` to the public URL, including `https://` when TLS terminates at the PaaS ingress.
5. For MySQL or MariaDB mode, create the database and set `WP_DB_HOST` (optionally `host:port`), `WP_DB_NAME`, `WP_DB_USER`, and `WP_DB_PASSWORD`.
6. Deploy and open `/wp-admin/install.php` to create the site.

Core, plugins, and themes are managed in the image. Rebuild to roll out version changes. Back up the persistent data and, in MySQL or MariaDB mode, the external database.

## Run locally

Requires Railpack v0.41.0 and Docker Buildx. This example uses the same Railpack frontend as the PaaS builder and the default SQLite settings.

```sh
railpack prepare . --plan-out railpack-plan.json
docker buildx build . --load -f railpack-plan.json \
  --build-arg BUILDKIT_SYNTAX=ghcr.io/railwayapp/railpack-frontend:v0.41.0 \
  -t wordpress-railpack
docker volume create wordpress-railpack-data
export WP_AUTH_SECRET="$(openssl rand -hex 32)"
docker run --rm -p 127.0.0.1:8080:8080 \
  --mount source=wordpress-railpack-data,target=/data \
  -e WP_HOME=http://localhost:8080 \
  -e WP_AUTH_SECRET \
  wordpress-railpack
```

Open [the WordPress installer](http://localhost:8080/wp-admin/install.php). Reuse the same volume and secret when replacing the container.

[Railpack PHP provider](https://railpack.com/languages/php/) · [FrankenPHP image tags](https://frankenphp.dev/docs/docker/) · [SQLite Database Integration](https://wordpress.org/plugins/sqlite-database-integration/)

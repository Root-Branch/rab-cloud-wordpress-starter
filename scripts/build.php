<?php

declare(strict_types=1);

function run(array $command): void
{
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes);
    if ($process === false || proc_close($process) !== 0) {
        throw new RuntimeException("Failed to run $command[0].");
    }
}

function download(string $url, string $archive): void
{
    run(['curl', '-fsSL', '--retry', '3', '--proto', '=https', '--proto-redir', '=https', '-o', $archive, $url]);
}

function version(array $settings, string $key, string $pattern = '/^\d+\.\d+\.\d+$/D'): string
{
    $value = $settings[$key] ?? null;
    if (!is_string($value) || !preg_match($pattern, $value)) {
        throw new RuntimeException("Invalid Composer version setting: $key.");
    }
    return $value;
}

try {
    chdir(dirname(__DIR__));
    $composer = json_decode(file_get_contents('composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $wordpress = $composer['extra']['wordpress'] ?? [];
    $php = version($composer['require'] ?? [], 'php', '/^8\.(?:[2-9]|[1-9]\d+)\.\d+$/D');
    $frankenphp = version($wordpress, 'frankenphp');
    $image = "dunglas/frankenphp:{$frankenphp}-php{$php}-trixie";
    $railpack = json_decode(file_get_contents('railpack.json'), true, flags: JSON_THROW_ON_ERROR);

    if (($argv[1] ?? '') === 'sync') {
        $railpack['steps']['prepare']['inputs'][0]['image'] = $image;
        $json = json_encode($railpack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents('railpack.json', $json . "\n") === false) {
            throw new RuntimeException('Could not update railpack.json.');
        }
        echo "Railpack base image: $image\n";
        exit;
    }

    if (($railpack['steps']['prepare']['inputs'][0]['image'] ?? null) !== $image || PHP_VERSION !== $php) {
        throw new RuntimeException("Expected $image and PHP $php. Run composer sync-railpack and rebuild.");
    }
    $wordpressVersion = version($wordpress, 'version', '/^\d+\.\d+(?:\.\d+)?$/D');
    $wpCliVersion = version($wordpress + ['wp-cli' => '2.12.0'], 'wp-cli');
    $wordpressPath = ($wordpress + ['path' => '/app/wordpress'])['path'];
    if (!is_string($wordpressPath) || !preg_match('~^/app/[a-zA-Z0-9][a-zA-Z0-9_-]*$~D', $wordpressPath)) {
        throw new RuntimeException('extra.wordpress.path must be a directory directly under /app, such as /app/wordpress.');
    }
    $sqlite = $wordpress['sqlite'] ?? [];
    $useSqlite = $sqlite['enabled'] ?? null;
    if (!is_bool($useSqlite)) {
        throw new RuntimeException('extra.wordpress.sqlite.enabled must be true or false.');
    }
    $pluginVersion = $useSqlite ? version($sqlite, 'plugin-version') : null;
    if ($useSqlite && version_compare($pluginVersion, '3.1.0', '<')) {
        throw new RuntimeException('SQLite Database Integration 3.1.0 or newer is required for DB_PATH.');
    }
    $extensions = $wordpress['php-extensions'] ?? [];
    if (!is_array($extensions) || !array_is_list($extensions)) {
        throw new RuntimeException('extra.wordpress.php-extensions must be a list of Packagist package names.');
    }
    foreach ($extensions as $extension) {
        if (!is_string($extension) || !preg_match('~\A[a-z0-9]+(?:[_.-][a-z0-9]+)*/[a-z0-9]+(?:[_.-][a-z0-9]+)*\z~', $extension)) {
            throw new RuntimeException('Invalid PHP extension package. Use a Packagist name such as imagick/imagick.');
        }
    }
    if ($extensions !== []) {
        run(['sh', 'scripts/install-additional-php-extensions.sh', ...array_unique($extensions)]);
    }

    $archive = tempnam(sys_get_temp_dir(), 'wordpress-') ?: throw new RuntimeException('Could not create a temporary file.');
    try {
        $packages = $useSqlite ? 'less sqlite3' : 'less';
        run(['sh', '-c', "apt-get update && apt-get install -y --no-install-recommends $packages && rm -rf /var/lib/apt/lists/*"]);

        $wpCliUrl = "https://github.com/wp-cli/wp-cli/releases/download/v{$wpCliVersion}/wp-cli-{$wpCliVersion}.phar";
        download("$wpCliUrl.sha256", $archive);
        $checksum = trim(file_get_contents($archive));
        if (!preg_match('/^[0-9a-f]{64}$/D', $checksum)) {
            throw new RuntimeException("Invalid published checksum for WP-CLI $wpCliVersion.");
        }
        download($wpCliUrl, $archive);
        if (hash_file('sha256', $archive) !== $checksum) {
            throw new RuntimeException("WP-CLI $wpCliVersion checksum mismatch.");
        }
        if (!copy($archive, '/usr/local/bin/wp') || !chmod('/usr/local/bin/wp', 0755)) {
            throw new RuntimeException('Could not install WP-CLI.');
        }

        download("https://wordpress.org/wordpress-$wordpressVersion.tar.gz", $archive);
        if (!mkdir($wordpressPath)) {
            throw new RuntimeException("Could not create $wordpressPath. Choose an unused directory.");
        }
        run(['tar', '-xzf', $archive, '--strip-components=1', '-C', $wordpressPath]);
        $contentPath = "$wordpressPath/wp-content";
        if (!symlink('/data/uploads', "$contentPath/uploads") || !copy('scripts/wp-config.php', "$wordpressPath/wp-config.php")) {
            throw new RuntimeException('Could not configure WordPress.');
        }
        if (file_put_contents('wp-cli.yml', "path: $wordpressPath\nrequire:\n  - /app/scripts/wp-cli-guard.php\n") === false) {
            throw new RuntimeException('Could not configure the WP-CLI path.');
        }
        // The platform sets this for its own starter builds; start-container.sh reads the marker.
        if (($wordpress['persistent-config'] ?? false) === true && !touch('.persistent-config')) {
            throw new RuntimeException('Could not enable persistent configuration.');
        }

        if ($useSqlite) {
            run(['install-php-extensions', 'pdo_sqlite', 'sqlite3']);
            download("https://downloads.wordpress.org/plugin/sqlite-database-integration.$pluginVersion.zip", $archive);
            $zip = new ZipArchive();
            $plugins = "$contentPath/plugins";
            if ($zip->open($archive) !== true || !$zip->extractTo($plugins)) {
                throw new RuntimeException('Could not extract SQLite Database Integration.');
            }
            $zip->close();
            $plugin = "$plugins/sqlite-database-integration";
            $dropIn = file_get_contents("$plugin/db.copy");
            if ($dropIn === false || !is_file("$plugin/wp-includes/sqlite/db.php")) {
                throw new RuntimeException('Incomplete SQLite Database Integration archive.');
            }
            $dropIn = str_replace('{SQLITE_PLUGIN}', 'sqlite-database-integration/load.php', $dropIn);
            if (file_put_contents("$contentPath/db.php", $dropIn) === false) {
                throw new RuntimeException('Could not install the SQLite database drop-in.');
            }
        } else {
            run(['install-php-extensions', 'mysqli']);
        }
    } finally {
        unlink($archive);
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}

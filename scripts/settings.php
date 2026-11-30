<?php

declare(strict_types=1);

try {
    $root = dirname(__DIR__);
    $composer = json_decode(file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $wordpress = $composer['extra']['wordpress'] ?? [];
    $sqlite = $wordpress['sqlite'] ?? [];
    $phpVersion = $composer['require']['php'] ?? null;
    $frankenphpVersion = $wordpress['frankenphp'] ?? null;
    $wordpressVersion = $wordpress['version'] ?? null;
    $sqliteEnabled = $sqlite['enabled'] ?? null;
    $sqliteVersion = $sqlite['plugin-version'] ?? null;

    $versions = [
        'require.php' => [$phpVersion, '/^8\.(?:[2-9]|[1-9]\d+)\.\d+$/D'],
        'extra.wordpress.version' => [$wordpressVersion, '/^\d+\.\d+(?:\.\d+)?$/D'],
        'extra.wordpress.frankenphp' => [$frankenphpVersion, '/^\d+\.\d+\.\d+$/D'],
    ];
    if (!is_bool($sqliteEnabled)) {
        throw new RuntimeException('extra.wordpress.sqlite.enabled must be true or false.');
    }
    if ($sqliteEnabled) {
        $versions['extra.wordpress.sqlite.plugin-version'] = [$sqliteVersion, '/^\d+\.\d+\.\d+$/D'];
    }
    foreach ($versions as $field => [$version, $pattern]) {
        if (!is_string($version) || !preg_match($pattern, $version)) {
            throw new RuntimeException("Invalid version in $field. See README.md for supported version formats.");
        }
    }
    if ($sqliteEnabled && version_compare($sqliteVersion, '3.1.0', '<')) {
        throw new RuntimeException('SQLite Database Integration 3.1.0 or newer is required for DB_PATH.');
    }

    $image = "dunglas/frankenphp:{$frankenphpVersion}-php{$phpVersion}-trixie";
    $configPath = $root . '/railpack.json';
    $config = json_decode(file_get_contents($configPath), true, flags: JSON_THROW_ON_ERROR);
    $command = $argv[1] ?? '';
    if ($command === 'sync') {
        $config['steps']['prepare']['inputs'][0]['image'] = $image;
        file_put_contents($configPath, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
        echo "Railpack base image: $image\n";
        exit;
    }
    if ($command !== 'build') {
        throw new RuntimeException('Expected sync or build.');
    }
    if (($config['steps']['prepare']['inputs'][0]['image'] ?? null) !== $image) {
        throw new RuntimeException('Run composer sync-railpack and commit railpack.json after changing PHP or FrankenPHP.');
    }
    if (PHP_VERSION !== $phpVersion) {
        throw new RuntimeException("Expected PHP $phpVersion, found " . PHP_VERSION . '.');
    }

    echo $wordpressVersion, ' ', $sqliteEnabled ? $sqliteVersion : 'off', "\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}

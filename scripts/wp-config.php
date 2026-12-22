<?php

$usesSqlite = is_file(__DIR__ . '/wp-content/db.php');

$databaseEnv = static function (string $key) {
    $value = getenv($key);
    return $value !== false && $value !== '' ? $value : getenv('WP_' . $key);
};
define('DB_NAME', $usesSqlite ? 'wordpress' : $databaseEnv('DB_NAME'));
define('DB_USER', $usesSqlite ? '' : $databaseEnv('DB_USER'));
define('DB_PASSWORD', $usesSqlite ? '' : $databaseEnv('DB_PASSWORD'));
define('DB_HOST', $usesSqlite ? 'localhost' : $databaseEnv('DB_HOST'));
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
if (!$usesSqlite && filter_var(getenv('DB_SSL'), FILTER_VALIDATE_BOOLEAN)) {
    define('MYSQL_CLIENT_FLAGS', MYSQLI_CLIENT_SSL);
}

if ($usesSqlite) {
    define('DB_ENGINE', 'sqlite');
    define('DB_PATH', '/data/database/wordpress.sqlite');
}

$homeUrl = getenv('WP_HOME');
if ($homeUrl !== false && $homeUrl !== '') {
    define('WP_HOME', rtrim($homeUrl, '/'));
    define('WP_SITEURL', WP_HOME);
    if (parse_url(WP_HOME, PHP_URL_SCHEME) === 'https') {
        $_SERVER['HTTPS'] = 'on';
    }
}

$secret = getenv('WP_AUTH_SECRET');
foreach (['AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE'] as $scope) {
    foreach (['_KEY', '_SALT'] as $suffix) {
        $name = $scope . $suffix;
        define($name, hash_hmac('sha256', $name, $secret));
    }
}

$table_prefix = 'wp_';
define('WP_DEBUG', false);
define('DISABLE_WP_CRON', true);
$persistentContent = getenv('WP_PERSISTENT_CONTENT') === '1';
define('DISALLOW_FILE_MODS', !$persistentContent);
define('DISALLOW_FILE_EDIT', true);
if ($persistentContent) {
    define('WP_CONTENT_DIR', '/data/wp-content');
    define('FS_METHOD', 'direct');
    define('WP_AUTO_UPDATE_CORE', false);
}

// Platform plugins ship in the image so every build updates them.
define('WPMU_PLUGIN_DIR', '/app/mu-plugins');

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
require_once ABSPATH . 'wp-settings.php';

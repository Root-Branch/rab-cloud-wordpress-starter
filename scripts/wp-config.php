<?php

$usesSqlite = is_file(__DIR__ . '/wp-content/db.php');

define('DB_NAME', $usesSqlite ? 'wordpress' : getenv('WP_DB_NAME'));
define('DB_USER', $usesSqlite ? '' : getenv('WP_DB_USER'));
define('DB_PASSWORD', $usesSqlite ? '' : getenv('WP_DB_PASSWORD'));
define('DB_HOST', $usesSqlite ? 'localhost' : getenv('WP_DB_HOST'));
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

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
define('DISALLOW_FILE_MODS', true);

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
require_once ABSPATH . 'wp-settings.php';

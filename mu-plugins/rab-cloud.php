<?php
/**
 * Plugin Name: Rab Cloud
 * Description: WordPress core comes from the site's image, so core updates are made in Rab Cloud, not here.
 */

// Core files are replaced by the image on every restart. An update made here
// would upgrade the database and then lose its files.
add_filter('map_meta_cap', static function (array $caps, string $cap): array {
    return $cap === 'update_core' ? ['do_not_allow'] : $caps;
}, 10, 2);

// WordPress would tell these users to "notify the site administrator".
add_action('admin_init', static function (): void {
    remove_action('admin_notices', 'update_nag', 3);
    remove_action('network_admin_notices', 'update_nag', 3);
});

add_action('admin_notices', static function (): void {
    if (get_current_screen()->id !== 'update-core' || !current_user_can('manage_options')) {
        return;
    }
    echo '<div class="notice notice-info"><p><strong>WordPress core is updated from Rab Cloud.</strong> ',
        'To change the WordPress version, open this site in Rab Cloud, go to Settings and choose a new version. ',
        'Plugins and themes can still be updated here.</p></div>';
});

// This folder replaces wp-content/mu-plugins, so keep loading the site's own.
foreach (glob(WP_CONTENT_DIR . '/mu-plugins/*.php') ?: [] as $rabCloudSitePlugin) {
    include_once $rabCloudSitePlugin;
}
unset($rabCloudSitePlugin);

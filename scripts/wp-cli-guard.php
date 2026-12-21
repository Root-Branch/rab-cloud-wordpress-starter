<?php

// Loaded by wp-cli.yml. WP-CLI ignores WordPress capabilities, so the block in
// mu-plugins/rab-cloud.php does not cover it.
foreach (['core update', 'core download'] as $command) {
    WP_CLI::add_hook("before_invoke:$command", static function (): void {
        WP_CLI::error(
            'WordPress core comes from the site\'s image, so changes made here are lost on the next restart. '
            . 'To change the WordPress version, open this site in Rab Cloud, go to Settings and choose a new version.'
        );
    });
}

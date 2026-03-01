<?php
/**
 * Uninstall handler for Elementor Design System
 *
 * This file is executed when the plugin is deleted from WordPress.
 * It cleans up all plugin data including database tables and options.
 *
 * @package ElementorDesignSystem
 * @since 1.0.0
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// 1. Drop custom database table
$table_name = $wpdb->prefix . 'eds_pages';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query("DROP TABLE IF EXISTS `{$table_name}`");

// 2. Delete all plugin options
$options_to_delete = [
    'eds_api_key',
    'eds_sync_settings',
    'eds_code_version',
    'eds_db_version',
    'eds_tracking_settings',
    'eds_tokens',
    'eds_design_tokens',
];

foreach ($options_to_delete as $option) {
    delete_option($option);
    delete_site_option($option); // For multisite
}

// 3. Delete all transients created by the plugin
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    "DELETE FROM {$wpdb->options}
     WHERE option_name LIKE '_transient_eds_%'
     OR option_name LIKE '_site_transient_eds_%'"
);

// 4. Remove post meta created by the plugin
$meta_keys_to_delete = [
    '_eds_template',
    '_eds_variables',
    '_eds_created_at',
    '_eds_updated_at',
];

foreach ($meta_keys_to_delete as $meta_key) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s",
            $meta_key
        )
    );
}

// 5. Remove custom data directory (if accessible and within wp-content)
$data_dir = WP_CONTENT_DIR . '/eds-data/';
if (is_dir($data_dir) && is_writable($data_dir)) {
    // Verify it's within wp-content for security
    $real_data_dir = realpath($data_dir);
    $real_wp_content = realpath(WP_CONTENT_DIR);

    if ($real_data_dir !== false && $real_wp_content !== false && strpos($real_data_dir, $real_wp_content) === 0) {
        // Recursively delete directory
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($data_dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $fileinfo) {
            $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
            @ $todo($fileinfo->getRealPath());
        }

        @rmdir($data_dir);
    }
}

// 6. Clear any scheduled cron jobs
wp_clear_scheduled_hook('eds_sync_remotes');
wp_clear_scheduled_hook('eds_cleanup_revisions');
wp_clear_scheduled_hook('eds_hourly_cleanup');

// 7. Clean up user meta if any
if (is_user_logged_in()) {
    delete_user_meta(get_current_user_id(), 'eds_admin_notices_dismissed');
}

// 8. Flush rewrite rules
flush_rewrite_rules();

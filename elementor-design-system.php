<?php
/**
 * Plugin Name:       Elementor Design System
 * Plugin URI:        https://github.com/your-repo/elementor-design-system
 * Description:       Create and edit Elementor pages programmatically using templates and variables. Supports REST API, WP Admin UI, and WP-CLI.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            EDS
 * License:           Proprietary / Todos los derechos reservados
 * License URI:       none
 * Text Domain:       elementor-design-system
 * Domain Path:       /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('EDS_VERSION', '1.0.0');
define('EDS_PLUGIN_FILE', __FILE__);
define('EDS_PATH', plugin_dir_path(__FILE__));
define('EDS_URL', plugin_dir_url(__FILE__));
define('EDS_TEMPLATES_PATH', EDS_PATH . 'templates/');
define('EDS_MIN_PHP', '8.0');
define('EDS_MIN_WP', '6.0');
define('EDS_MIN_ELEMENTOR', '3.18.0');

/**
 * Check plugin requirements before loading.
 */
function eds_check_requirements(): bool
{
    if (version_compare(PHP_VERSION, EDS_MIN_PHP, '<')) {
        add_action('admin_notices', function () {
            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                sprintf(
                    /* translators: 1: Required PHP version, 2: Current PHP version */
                    esc_html__('Elementor Design System requires PHP %1$s or higher. You are running %2$s.', 'elementor-design-system'),
                    EDS_MIN_PHP,
                    PHP_VERSION
                )
            );
        });
        return false;
    }

    if (version_compare(get_bloginfo('version'), EDS_MIN_WP, '<')) {
        add_action('admin_notices', function () {
            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                sprintf(
                    /* translators: 1: Required WP version */
                    esc_html__('Elementor Design System requires WordPress %1$s or higher.', 'elementor-design-system'),
                    EDS_MIN_WP
                )
            );
        });
        return false;
    }

    return true;
}

/**
 * Load the plugin after all plugins are loaded (to detect Elementor).
 */
function eds_init(): void
{
    if (!eds_check_requirements()) {
        return;
    }

    // ── OPcache: force recompile after file uploads ──────────────────────
    // Bump this version each time you upload new PHP files
    define('EDS_CODE_VERSION', '2.3.0');
    $stored_ver = get_option('eds_code_version', '');
    if ($stored_ver !== EDS_CODE_VERSION) {
        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
        update_option('eds_code_version', EDS_CODE_VERSION);
    }

    // Load core files
    $includes = [
        'includes/class-eds-plugin.php',
        'includes/class-eds-template-registry.php',
        'includes/class-eds-block-registry.php',
        'includes/class-eds-schema-validator.php',
        'includes/class-eds-variable-engine.php',
        'includes/class-eds-conditional-engine.php',
        'includes/class-eds-media-handler.php',
        'includes/class-eds-style-injector.php',
        'includes/class-eds-page-creator.php',
        'includes/api/class-eds-rest-controller.php',
        'includes/api/class-eds-templates-controller.php',
        'includes/api/class-eds-pages-controller.php',
        'includes/api/class-eds-blocks-controller.php',
        'includes/admin/class-eds-admin-page.php',
        'includes/admin/class-eds-admin-notices.php',
    ];

    foreach ($includes as $file) {
        $path = EDS_PATH . $file;
        if (file_exists($path)) {
            // Invalidate OPcache for this specific file so PHP reads from disk
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($path, true);
            }
            require_once $path;
        }
    }

    // Load WP-CLI commands
    if (defined('WP_CLI') && WP_CLI) {
        require_once EDS_PATH . 'includes/cli/class-eds-cli-commands.php';
    }

    // Boot the plugin
    EDS_Plugin::instance();
}
add_action('plugins_loaded', 'eds_init');

/**
 * Activation hook.
 */
register_activation_hook(__FILE__, function () {
    // Create custom DB table for tracking EDS pages
    global $wpdb;
    $table_name = $wpdb->prefix . 'eds_pages';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		post_id BIGINT UNSIGNED NOT NULL,
		template_id VARCHAR(100) NOT NULL,
		variables LONGTEXT NOT NULL,
		created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		UNIQUE KEY post_id (post_id),
		KEY template_id (template_id)
	) {$charset_collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    // Set RBAC Default Capabilities
    $roles = wp_roles()->roles;
    $exclude_roles = ['subscriber', 'customer'];

    foreach ($roles as $role_id => $role_data) {
        if (!in_array($role_id, $exclude_roles, true)) {
            $role = get_role($role_id);
            if ($role) {
                $role->add_cap('eds_manage_options');
                $role->add_cap('eds_manage_templates');
                $role->add_cap('eds_create_pages');
            }
        }
    }

    // Always ensure admin has them
    $admin_role = get_role('administrator');
    if ($admin_role) {
        $admin_role->add_cap('eds_manage_options');
        $admin_role->add_cap('eds_manage_templates');
        $admin_role->add_cap('eds_create_pages');
    }

    update_option('eds_db_version', EDS_VERSION);
});

/**
 * Deactivation hook.
 */
register_deactivation_hook(__FILE__, function () {
    flush_rewrite_rules();
});

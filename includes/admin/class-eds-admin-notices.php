<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shows admin notices when Elementor is not installed/active.
 */
class EDS_Admin_Notices
{

    public function __construct()
    {
        add_action('admin_notices', [$this, 'elementor_missing_notice']);
    }

    public function elementor_missing_notice(): void
    {
        // Only show on EDS pages or plugins page
        $screen = get_current_screen();
        if (!$screen) {
            return;
        }
        if (
            !str_contains($screen->id, 'eds-design-system') &&
            $screen->id !== 'plugins'
        ) {
            return;
        }

        if (defined('ELEMENTOR_VERSION') || class_exists('\Elementor\Plugin')) {
            return; // Elementor is active
        }

        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            sprintf(
                /* translators: %s: Elementor plugin URL */
                wp_kses(
                    __('<strong>Elementor Design System</strong> works best with <a href="%s">Elementor</a> installed and active. Without it, page creation will be limited.', 'elementor-design-system'),
                    ['strong' => [], 'a' => ['href' => []]]
                ),
                esc_url(admin_url('plugin-install.php?s=elementor&tab=search&type=term'))
            )
        );
    }
}

<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Base REST controller with shared utilities.
 */
abstract class EDS_REST_Controller extends WP_REST_Controller
{

    protected $namespace = 'eds/v1'; // phpcs:ignore -- no type: parent WP_REST_Controller defines this without a type hint

    /**
     * Check if the current user can edit pages.
     */
    public function check_permission(WP_REST_Request $request): bool
    {
        if (current_user_can('edit_pages')) {
            return true;
        }
        return $this->verify_api_key($request);
    }

    /**
     * Check if current user has manage_options (for admin-level operations).
     */
    public function check_admin_permission(WP_REST_Request $request): bool
    {
        if (current_user_can('manage_options')) {
            return true;
        }
        return $this->verify_api_key($request);
    }

    /**
     * Verify Custom API Key from Header
     */
    private function verify_api_key(WP_REST_Request $request): bool
    {
        $header_key = $request->get_header('x-eds-api-key');
        if (empty($header_key)) {
            return false;
        }

        $stored_key = get_option('eds_api_key');
        if (empty($stored_key)) {
            return false;
        }

        return hash_equals($stored_key, $header_key);
    }

    /**
     * Build a standardized error response.
     */
    protected function error(string $code, string $message, int $status = 400, array $extra = []): WP_Error
    {
        return new WP_Error(
            $code,
            $message,
            array_merge(['status' => $status], $extra)
        );
    }

    /**
     * Check if Elementor is active.
     */
    protected function requires_elementor(): ?WP_Error
    {
        if (!defined('ELEMENTOR_VERSION') && !class_exists('\Elementor\Plugin')) {
            return $this->error(
                'eds_elementor_not_active',
                __('Elementor is not installed or active.', 'elementor-design-system'),
                500
            );
        }
        return null;
    }
}

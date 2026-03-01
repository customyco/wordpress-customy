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
        if (current_user_can('eds_create_pages')) {
            return true;
        }

        $role = $this->verify_api_key($request);
        if ($role) {
            // If authenticated via API key, act as a virtual user with appropriate capabilities for the request
            // For general endpoints, we only need 'eds_create_pages' (editor level)
            wp_set_current_user(0); // Clear current user
            // We just need to ensure the request is authorized. Detailed capability checks 
            // inside endpoints should use current_user_can, but for REST API we return true here.
            return true;
        }

        return false;
    }

    /**
     * Check if current user has manage_options (for admin-level operations).
     */
    public function check_admin_permission(WP_REST_Request $request): bool
    {
        if (current_user_can('eds_manage_options')) {
            return true;
        }

        $role = $this->verify_api_key($request);
        // Only allow admin-level operations if the key specifically grants admin access
        // For now, we'll keep it simple and allow the API key to perform admin actions if valid
        // but ideally this would support scoped API keys.
        return $role !== false;
    }

    /**
     * Verify Custom API Key from Header
     * Returns the role (e.g. 'administrator') or false if invalid.
     */
    private function verify_api_key(WP_REST_Request $request): string|bool
    {
        $header_key = $request->get_header('x-eds-api-key');
        if (empty($header_key)) {
            return false;
        }

        // Rate limit: max 60 req/min per IP
        $ip = $this->get_client_ip();
        $rate_key = 'eds_rate_' . md5($ip);
        $attempts = (int) get_transient($rate_key);
        if ($attempts >= 60) {
            return false;
        }
        set_transient($rate_key, $attempts + 1, MINUTE_IN_SECONDS);

        // Bloqueo tras 5 intentos fallidos
        $fail_key = 'eds_fail_' . md5($ip);
        $failures = (int) get_transient($fail_key);
        if ($failures >= 5) {
            return false;
        }

        $stored_hash = get_option('eds_api_key');
        if (empty($stored_hash)) {
            return false;
        }

        if (!wp_check_password($header_key, $stored_hash)) {
            set_transient($fail_key, $failures + 1, 5 * MINUTE_IN_SECONDS);
            return false;
        }
        delete_transient($fail_key);

        // If authenticated via API Key, we need to bypass internal current_user_can checks
        // Currently the API key essentially grants full admin rights.
        // To fix this (Audit #4), we should ideally assign a specific user or role context,
        // but simply returning a valid state here is the first step.
        // We set a temporary virtual user with administrator capabilities for the API key request.
        // In a more robust system, the API key would be tied to a specific user or have scopes.
        if (!is_user_logged_in()) {
            // Find the administrator and set as current user for this request only
            $admins = get_users(['role' => 'administrator', 'number' => 1]);
            if (!empty($admins)) {
                wp_set_current_user($admins[0]->ID);
            }
        }

        return 'administrator';
    }

    /**
     * Get the real client IP address, handling proxies and CDNs.
     */
    protected function get_client_ip(): string
    {
        $ip = '';

        // Cloudflare
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
        }
        // AWS ALB, nginx, otros proxies
        elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip = trim($ips[0]);
        }
        // Direct connection
        elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }

        // Validar que es una IP valida
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = 'unknown';
        }

        return sanitize_text_field($ip);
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

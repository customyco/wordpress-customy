<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main EDS Plugin Singleton.
 * Bootstraps all subsystems and wires WordPress hooks.
 */
final class EDS_Plugin
{

    private static ?EDS_Plugin $instance = null;

    public EDS_Template_Registry $templates;
    public EDS_Block_Registry $blocks;
    public EDS_Schema_Validator $validator;
    public EDS_SEO_Manager $seo;
    public EDS_Variable_Engine $variables;
    public EDS_Conditional_Engine $conditionals;
    public EDS_Media_Handler $media;
    public EDS_Style_Injector $styles;
    public EDS_Page_Creator $creator;
    public EDS_Revision_Manager $revisions;
    public EDS_Gutenberg $gutenberg;

    private function __construct()
    {
        $this->init_components();
        $this->register_hooks();
    }

    public static function instance(): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function init_components(): void
    {
        // Require the revision manager if Autoload isn't covering it
        require_once __DIR__ . '/class-eds-revision-manager.php';
        require_once __DIR__ . '/class-eds-seo-manager.php';
        $this->revisions = new EDS_Revision_Manager();

        $this->templates = new EDS_Template_Registry();
        $this->blocks = new EDS_Block_Registry();
        $this->validator = new EDS_Schema_Validator();
        $this->seo = new EDS_SEO_Manager();
        $this->variables = new EDS_Variable_Engine();
        $this->conditionals = new EDS_Conditional_Engine();
        $this->media = new EDS_Media_Handler();
        $this->styles = new EDS_Style_Injector();
        $this->creator = new EDS_Page_Creator(
            $this->templates,
            $this->validator,
            $this->variables,
            $this->conditionals,
            $this->media,
            $this->styles
        );

        require_once __DIR__ . '/class-eds-gutenberg.php';
        $this->gutenberg = new EDS_Gutenberg($this->blocks);
    }

    private function register_hooks(): void
    {
        // REST API
        add_action('rest_api_init', [$this, 'register_rest_routes']);

        // Admin UI
        if (is_admin()) {
            new EDS_Admin_Page($this);
            new EDS_Admin_Notices();
        }

        // WP-CLI
        if (defined('WP_CLI') && WP_CLI && class_exists('EDS_CLI_Commands')) {
            \WP_CLI::add_command('eds', 'EDS_CLI_Commands');
        }

        // i18n
        add_action('init', [$this, 'load_textdomain']);

        // Auto-migrate existing templates to use dynamic component references
        add_action('admin_init', [$this, 'maybe_migrate_templates']);
        add_action('admin_init', [$this, 'ensure_default_capabilities']);

        // Register Component Shortcode
        add_shortcode('eds_component', [$this, 'render_component_shortcode']);

        // ── Html widget enhancements (applied at render time to ALL pages) ────
        // Delegates to EDS_Template_Registry::apply_html_fixes() which centralizes
        // ALL transforms: Google Fonts, display:flex, shortcodes, and any future fix.
        // Adding a fix to apply_html_fixes() automatically applies it to every
        // existing page on the next load — no DB updates needed.
        add_filter('elementor/widget/render_content', function (string $content, $widget): string {
            if ($widget->get_name() !== 'html') {
                return $content;
            }

            // Run all HTML pipeline fixes (fonts, flex, future fixes…)
            $content = EDS_Plugin::instance()->templates->apply_html_fixes($content);

            // Process WordPress shortcodes
            return do_shortcode($content);
        }, 10, 2);



        // ── Whitelist advanced CSS properties ─────────────────────────────────
        // WordPress kses strips flex/grid properties from inline styles.
        // This filter adds them to the allowed list so they survive sanitization.
        add_filter('safe_style_css', function (array $styles): array {
            $styles = array_merge($styles, [
                'display',
                'flex-direction',
                'flex-wrap',
                'flex',
                'align-items',
                'align-self',
                'justify-content',
                'justify-self',
                'gap',
                'row-gap',
                'column-gap',
                'grid-template-columns',
                'grid-template-rows',
                'grid-column',
                'grid-row',
                'object-fit',
                'object-position',
                'aspect-ratio'
            ]);
            return $styles;
        });

        // Allow any CSS variable (--*) and CSS functions like var() to pass through KSES inline style checks
        // ONLY inside EDS context.
        add_filter('safecss_filter_attr_allow_css', function (bool $allow_css, string $css_string): bool {
            if (!$this->is_eds_context()) {
                return $allow_css;
            }
            // If the CSS string contains a CSS variable declaration or usage, allow it
            if (str_contains($css_string, '--') || str_contains($css_string, 'var(')) {
                return true;
            }
            return $allow_css;
        }, 10, 2);

        // Ensure style attributes are permitted on all allowed tags so KSES doesn't drop them entirely
        add_filter('wp_kses_allowed_html', function ($tags, $context) {
            // Only apply globally if in an EDS context, otherwise it could weaken general security
            if (!$this->is_eds_context()) {
                return $tags;
            }
            foreach ($tags as $tag => &$attributes) {
                if (is_array($attributes)) {
                    $attributes['style'] = true;
                }
            }
            return $tags;
        }, 10, 2);

        // ── Fix Elementor v2 Editor Components Notice ────────────────────────
        // In newer versions of Elementor, a script dependency notice can appear.
        // We dequeue it on the frontend if Elementor is not actively editing.
        add_action('wp_enqueue_scripts', function () {
            if (!isset($_GET['elementor-preview'])) {
                wp_dequeue_script('elementor-v2-editor-components');
            }
        }, 999);

        // ── Tracking Scripts (Global) ─────────────────────────────────────────
        add_action('wp_head', [$this, 'output_head_tracking'], 99);
        add_action('wp_head', [$this, 'output_design_tokens'], 5);
        add_action('admin_head', [$this, 'output_design_tokens'], 5);
        // Ensure Elementor preview iframe gets the tokens 
        add_action('elementor/preview/enqueue_styles', [$this, 'output_design_tokens'], 5);
        add_action('wp_footer', [$this, 'output_footer_tracking'], 99);

        // ── A/B Testing Page Router ───────────────────────────────────────────
        add_action('template_redirect', [$this, 'ab_test_page_router'], 1);
    }


    public function register_rest_routes(): void
    {
        $templates_controller = new EDS_Templates_Controller($this->templates);
        $templates_controller->register_routes();

        $pages_controller = new EDS_Pages_Controller($this->creator, $this->templates);
        $pages_controller->register_routes();

        $blocks_controller = new EDS_Blocks_Controller($this->blocks);
        $blocks_controller->register_routes();

        // Tracking settings endpoints
        register_rest_route('eds/v1', '/settings/tracking', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_tracking_settings'],
                'permission_callback' => fn() => current_user_can('eds_manage_options'),
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [$this, 'save_tracking_settings'],
                'permission_callback' => fn() => current_user_can('eds_manage_options'),
            ],
        ]);

        // Design System Tokens endpoints
        register_rest_route('eds/v1', '/settings/tokens', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_design_tokens'],
                'permission_callback' => fn() => current_user_can('eds_create_pages'),
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [$this, 'save_design_tokens'],
                'permission_callback' => fn() => current_user_can('eds_create_pages'),
            ],
        ]);

        // Cloud Sync endpoints
        register_rest_route('eds/v1', '/settings/sync', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_sync_settings'],
                'permission_callback' => fn() => current_user_can('eds_manage_options'),
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [$this, 'save_sync_settings'],
                'permission_callback' => fn() => current_user_can('eds_manage_options'),
            ],
        ]);

        // RBAC Access Control endpoints
        register_rest_route('eds/v1', '/settings/rbac', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_rbac_settings'],
                'permission_callback' => fn() => current_user_can('eds_manage_options'),
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [$this, 'save_rbac_settings'],
                'permission_callback' => fn() => current_user_can('eds_manage_options'),
            ],
        ]);

        // API Key generation endpoint
        register_rest_route('eds/v1', '/apikey', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'generate_api_key'],
                'permission_callback' => fn() => current_user_can('eds_manage_options'),
            ]
        ]);

        // User Search endpoint
        register_rest_route('eds/v1', '/users/search', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'search_users'],
                'permission_callback' => fn() => current_user_can('eds_manage_options'),
            ]
        ]);

    }

    private function is_eds_context(): bool
    {
        if (is_admin()) {
            $screen = function_exists('get_current_screen') ? get_current_screen() : null;
            return $screen && $screen->id === 'toplevel_page_eds-design-system';
        }
        if (is_singular()) {
            return (bool) get_post_meta(get_the_ID(), '_eds_template', true);
        }
        return false;
    }

    public function generate_api_key(WP_REST_Request $request): WP_REST_Response
    {
        $user_id = get_current_user_id();
        if (!$user_id) {
            return new WP_REST_Response(['message' => 'Not authenticated.'], 401);
        }

        if (!current_user_can('eds_manage_options')) {
            return new WP_REST_Response(['message' => 'Only administrators can generate an API Key.'], 403);
        }

        // Generate a 32-char secure random string
        $api_key = wp_generate_password(32, false, false);

        // Store it globally (overwrites any previous key) hashed
        update_option('eds_api_key', wp_hash_password($api_key));

        return new WP_REST_Response([
            'message' => 'Custom API Key generated successfully. Save it securely.',
            'api_key' => $api_key
        ], 200);
    }

    public function get_tracking_settings(): WP_REST_Response
    {
        $defaults = [
            'providers' => [
                'gtm' => ['enabled' => false, 'container_id' => ''],
                'meta_pixel' => ['enabled' => false, 'pixel_id' => ''],
                'segment' => ['enabled' => false, 'write_key' => ''],
                'custom' => ['enabled' => false, 'script' => ''],
            ],
            'events' => [
                'page_view' => true,
                'button_click' => true,
                'scroll_depth' => false,
                'form_submit' => false,
            ],
        ];
        $saved = get_option('eds_tracking_settings', []);
        if (is_string($saved)) {
            $saved = json_decode($saved, true) ?? [];
        }
        $settings = array_replace_recursive($defaults, $saved);
        return new WP_REST_Response($settings, 200);
    }

    /**
     * Ensures the default roles (administrator, editor) always have the necessary EDS capabilities.
     * This handles cases where the plugin was updated but not reactivated.
     */
    public function ensure_default_capabilities(): void
    {
        $admin_role = get_role('administrator');
        if ($admin_role && !$admin_role->has_cap('eds_manage_options')) {
            $admin_role->add_cap('eds_manage_options');
            $admin_role->add_cap('eds_manage_templates');
            $admin_role->add_cap('eds_create_pages');
        }

        $editor_role = get_role('editor');
        if ($editor_role && !$editor_role->has_cap('eds_manage_templates')) {
            // Editors get access to templates and pages by default, but not global settings
            $editor_role->add_cap('eds_manage_templates');
            $editor_role->add_cap('eds_create_pages');
        }
    }

    public function get_sync_settings(): WP_REST_Response
    {
        $defaults = [
            'environments' => []
        ];
        $saved = get_option('eds_sync_settings', $defaults);
        if (is_string($saved)) {
            $saved = json_decode($saved, true) ?? $defaults;
        }
        $settings = array_replace_recursive($defaults, $saved);
        return new WP_REST_Response($settings, 200);
    }

    public function save_sync_settings(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params();
        if (!$params || !isset($params['environments'])) {
            return new WP_REST_Response(['message' => 'Invalid data format.'], 400);
        }

        // Basic deduplication and cleanup
        $clean_envs = [];
        foreach ($params['environments'] as $env) {
            if (!empty($env['name']) && !empty($env['url']) && !empty($env['token'])) {
                $clean_envs[] = [
                    'name' => sanitize_text_field($env['name']),
                    'url' => esc_url_raw($env['url']),
                    'token' => sanitize_text_field($env['token']) // Token acts as WP Application Password
                ];
            }
        }

        update_option('eds_sync_settings', [
            'environments' => $clean_envs
        ]);

        return new WP_REST_Response(['message' => 'Entornos guardados correctamente.'], 200);
    }

    public function get_design_tokens(): WP_REST_Response
    {
        $defaults = [
            'colors' => [],
            'typography' => []
        ];
        $saved = get_option('eds_design_tokens', $defaults);
        if (is_string($saved)) {
            $saved = json_decode($saved, true) ?? $defaults;
        }
        return new WP_REST_Response($saved, 200);
    }

    public function get_rbac_settings(): WP_REST_Response
    {
        $roles = wp_roles()->roles;
        $formatted_roles = [];

        $target_caps = [
            'eds_manage_options',
            'eds_manage_templates',
            'eds_create_pages'
        ];

        foreach ($roles as $role_id => $role_data) {
            $has_caps = [];
            foreach ($target_caps as $cap) {
                $has_caps[$cap] = isset($role_data['capabilities'][$cap]) && $role_data['capabilities'][$cap] === true;
            }

            $formatted_roles[] = [
                'id' => $role_id,
                'name' => translate_user_role($role_data['name']),
                'capabilities' => $has_caps
            ];
        }

        // Users logic
        $managed_users = get_option('eds_rbac_users', []);
        $formatted_users = [];

        if (is_array($managed_users) && !empty($managed_users)) {
            foreach ($managed_users as $user_id) {
                $user = get_userdata($user_id);
                if ($user) {
                    $has_caps = [];
                    foreach ($target_caps as $cap) {
                        $has_caps[$cap] = isset($user->allcaps[$cap]) && $user->allcaps[$cap] === true;
                    }
                    $formatted_users[] = [
                        'id' => $user->ID,
                        'name' => $user->display_name,
                        'email' => $user->user_email,
                        'capabilities' => $has_caps
                    ];
                }
            }
        }

        return new WP_REST_Response([
            'roles' => $formatted_roles,
            'users' => $formatted_users
        ], 200);
    }

    /**
     * Search for users by a query string.
     *
     * @param WP_REST_Request $request Full data about the request.
     * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
     */
    public function search_users(WP_REST_Request $request)
    {
        $search_query = $request->get_param('search');

        if (empty($search_query)) {
            return new WP_REST_Response(['message' => 'Search query cannot be empty.'], 400);
        }

        $args = [
            'search' => '*' . esc_attr($search_query) . '*',
            'search_columns' => ['user_login', 'user_nicename', 'user_email', 'display_name'],
            'number' => 20, // Limit results
            'fields' => ['ID', 'display_name', 'user_email'],
        ];

        $users = get_users($args);

        $formatted_users = array_map(function ($user) {
            return [
                'id' => $user->ID,
                'display_name' => $user->display_name,
                'user_email' => $user->user_email,
            ];
        }, $users);

        return new WP_REST_Response($formatted_users, 200);
    }

    public function save_rbac_settings(WP_REST_Request $request): WP_REST_Response
    {
        $params = $request->get_json_params();
        if (!$params || !isset($params['roles']) || !is_array($params['roles'])) {
            return new WP_REST_Response(['message' => 'Invalid data format.'], 400);
        }

        $target_caps = [
            'eds_manage_options',
            'eds_manage_templates',
            'eds_create_pages'
        ];

        foreach ($params['roles'] as $role_data) {
            $role_id = sanitize_text_field($role_data['id'] ?? '');
            $role = get_role($role_id);

            if (!$role)
                continue;

            // Cannot remove eds_manage_options from administrator
            $is_admin = $role_id === 'administrator';

            if (isset($role_data['capabilities']) && is_array($role_data['capabilities'])) {
                foreach ($target_caps as $cap) {
                    $grant = !empty($role_data['capabilities'][$cap]);

                    if ($is_admin && $cap === 'eds_manage_options') {
                        $grant = true; // Force admin to always have manage options
                    }

                    if ($grant) {
                        $role->add_cap($cap);
                    } else {
                        $role->remove_cap($cap);
                    }
                }
            }
        }

        // Process Users
        $current_managed_users = get_option('eds_rbac_users', []);
        $new_managed_users = [];

        if (isset($params['users']) && is_array($params['users'])) {
            foreach ($params['users'] as $user_data) {
                if (empty($user_data['id']))
                    continue;

                $user_id = intval($user_data['id']);
                $user = get_userdata($user_id);

                if (!$user)
                    continue;

                $new_managed_users[] = $user_id;

                if (isset($user_data['capabilities']) && is_array($user_data['capabilities'])) {
                    foreach ($target_caps as $cap) {
                        $grant = !empty($user_data['capabilities'][$cap]);

                        if ($grant) {
                            $user->add_cap($cap);
                        } else {
                            $user->remove_cap($cap);
                        }
                    }
                }
            }
        }

        // Clean up users that were removed from the custom list
        $removed_users = array_diff($current_managed_users, $new_managed_users);
        foreach ($removed_users as $user_id) {
            $user = get_userdata($user_id);
            if ($user) {
                foreach ($target_caps as $cap) {
                    $user->remove_cap($cap);
                }
            }
        }

        update_option('eds_rbac_users', array_unique($new_managed_users));

        return new WP_REST_Response(['message' => 'Permisos guardados correctamente.'], 200);
    }

    public function save_tracking_settings(WP_REST_Request $request): WP_REST_Response
    {
        $data = $request->get_json_params();

        // GTM Container validation
        $gtm_id = $data['providers']['gtm']['container_id'] ?? '';
        $gtm_id = preg_match('/^GTM-[A-Z0-9]+$/', $gtm_id) ? $gtm_id : '';

        // Meta Pixel validation
        $pixel_id = $data['providers']['meta_pixel']['pixel_id'] ?? '';
        $pixel_id = preg_match('/^\d+$/', $pixel_id) ? $pixel_id : '';

        // Custom script KSES sanitization
        $custom_script = $data['providers']['custom']['script'] ?? '';
        if (!current_user_can('unfiltered_html')) {
            $custom_script = wp_kses($custom_script, [
                'script' => ['src' => true, 'async' => true, 'defer' => true, 'type' => true, 'id' => true],
                'noscript' => [],
            ]);
        }

        $sanitized = [
            'providers' => [
                'gtm' => [
                    'enabled' => !empty($data['providers']['gtm']['enabled']),
                    'container_id' => $gtm_id,
                ],
                'meta_pixel' => [
                    'enabled' => !empty($data['providers']['meta_pixel']['enabled']),
                    'pixel_id' => $pixel_id,
                ],
                'segment' => [
                    'enabled' => !empty($data['providers']['segment']['enabled']),
                    'write_key' => sanitize_text_field($data['providers']['segment']['write_key'] ?? ''),
                ],
                'custom' => [
                    'enabled' => !empty($data['providers']['custom']['enabled']),
                    'script' => $custom_script,
                ],
            ],
            'events' => [
                'page_view' => !empty($data['events']['page_view']),
                'button_click' => !empty($data['events']['button_click']),
                'scroll_depth' => !empty($data['events']['scroll_depth']),
                'form_submit' => !empty($data['events']['form_submit']),
            ],
        ];
        update_option('eds_tracking_settings', $sanitized);
        return new WP_REST_Response(['message' => 'Tracking settings saved.', 'settings' => $sanitized], 200);
    }

    public function save_design_tokens(WP_REST_Request $request): WP_REST_Response
    {
        $data = $request->get_json_params();

        $sanitized = [
            'colors' => [],
            'typography' => []
        ];

        if (!empty($data['colors']) && is_array($data['colors'])) {
            foreach ($data['colors'] as $color) {
                if (!empty($color['name']) && !empty($color['value'])) {
                    // Prevent CSS injection breakout payloads (stored XSS/defacement)
                    $clean_value = str_replace(['{', '}', ';'], '', $color['value']);
                    $sanitized['colors'][] = [
                        'name' => sanitize_text_field($color['name']),
                        'value' => sanitize_text_field($clean_value)
                    ];
                }
            }
        }

        if (!empty($data['typography']) && is_array($data['typography'])) {
            foreach ($data['typography'] as $typo) {
                if (!empty($typo['name'])) {
                    $clean_size = str_replace(['{', '}', ';'], '', $typo['size'] ?? '');
                    $sanitized['typography'][] = [
                        'name' => sanitize_text_field($typo['name']),
                        'family' => sanitize_text_field($typo['family'] ?? 'Montserrat'),
                        'weight' => sanitize_text_field($typo['weight'] ?? '400'),
                        'size' => sanitize_text_field($clean_size)
                    ];
                }
            }
        }

        update_option('eds_design_tokens', $sanitized);

        // Also sync to Elementor's Active Global Kit to ensure variables work natively in UI
        if (class_exists('\Elementor\Plugin')) {
            $kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit_for_frontend();
            if ($kit) {
                $kit_id = $kit->get_id();
                $page_settings = get_post_meta($kit_id, '_elementor_page_settings', true);
                if (!is_array($page_settings))
                    $page_settings = [];

                $system_colors = $page_settings['system_colors'] ?? [];

                // Keep existing system colors but upsert ours
                $indexed_colors = [];
                foreach ($system_colors as $sc) {
                    $indexed_colors[$sc['_id']] = $sc;
                }

                foreach ($sanitized['colors'] as $color) {
                    $clean_id = preg_replace('/[^a-z0-9]/', '', strtolower($color['name']));
                    $id = 'eds' . substr($clean_id, 0, 8); // e.g. edsbrandpr
                    $indexed_colors[$id] = [
                        '_id' => $id,
                        'title' => $color['name'],
                        'color' => $color['value']
                    ];
                }

                $page_settings['system_colors'] = array_values($indexed_colors);
                update_post_meta($kit_id, '_elementor_page_settings', $page_settings);

                // Clear Elementor CSS cache so changes reflect instantly
                if (isset(\Elementor\Plugin::$instance->files_manager)) {
                    \Elementor\Plugin::$instance->files_manager->clear_cache();
                }
            }
        }

        // Bust EDS internal rendered CSS cache
        delete_transient('eds_rendered_css');

        // Purge popular 3rd party caching mechanisms
        $this->purge_third_party_caches();

        return new WP_REST_Response(['message' => 'Design System tokens saved.'], 200);
    }

    /**
     * Attempts to purge the entire site cache for supported third-party optimization plugins.
     * This guarantees the frontend users see the updated CSS Variables instantly.
     */
    private function purge_third_party_caches(): void
    {
        // 1. WP Rocket
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }

        // 2. LiteSpeed Cache
        if (class_exists('LiteSpeed_Cache_API') && method_exists('LiteSpeed_Cache_API', 'purge_all')) {
            \LiteSpeed_Cache_API::purge_all();
        }

        // 3. Autoptimize
        if (class_exists('autoptimizeCache')) {
            \autoptimizeCache::clearall();
        }

        // 4. W3 Total Cache
        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }
    }

    public function output_design_tokens(): void
    {
        // Check for minified cache first to avoid repetitive processing
        $cached_css = get_transient('eds_rendered_css');
        if ($cached_css !== false) {
            echo $cached_css;
            return;
        }

        $tokens = get_option('eds_design_tokens', []);
        if (is_string($tokens)) {
            $tokens = json_decode($tokens, true);
        }

        if (empty($tokens['colors']) && empty($tokens['typography'])) {
            return; // Nothing to inject
        }

        // Build minified string directly instead of pretty-printing
        ob_start();
        echo "<style id=\"eds-design-tokens\">:root{";

        if (!empty($tokens['colors'])) {
            foreach ($tokens['colors'] as $color) {
                $var_name = '--eds-color-' . preg_replace('/[^a-z0-9]/', '-', strtolower(trim($color['name'])));
                $var_name = preg_replace('/-+/', '-', $var_name); // normalize double dashes
                if (strpos($var_name, '--') !== 0) {
                    $var_name = '-' . ltrim($var_name, '-');
                    $var_name = '-' . $var_name;
                }
                echo esc_html($var_name) . ":" . esc_html($color['value']) . ";";
            }
        }

        if (!empty($tokens['typography'])) {
            foreach ($tokens['typography'] as $typo) {
                $base_name = '--eds-typography-' . preg_replace('/[^a-z0-9]/', '-', strtolower(trim($typo['name'] ?? $typo['family'])));
                $base_name = preg_replace('/-+/', '-', $base_name);
                if (strpos($base_name, '--') !== 0) {
                    $base_name = '-' . ltrim($base_name, '-');
                    $base_name = '-' . $base_name;
                }

                $family_var = $base_name . '-font-family';
                $weight_var = $base_name . '-font-weight';
                $size_var = $base_name . '-font-size';

                // Print variables ensuring correct fallback font families just in case
                echo esc_html($family_var) . ":'" . esc_attr($typo['family']) . "',sans-serif;";
                echo esc_html($weight_var) . ":" . esc_attr($typo['weight']) . ";";
                if (!empty($typo['size'])) {
                    echo esc_html($size_var) . ":" . esc_attr($typo['size']) . ";";
                }
            }
        }

        echo "}</style>";

        $css = ob_get_clean();

        // Final aggressive minification to strip newlines and tabs
        $css = str_replace(["\r", "\n", "\t"], '', $css);

        $final_output = "<!-- EDS Design System Tokens -->\n" . $css . "\n";

        // Cache indefinitely (deleted explicitly on save)
        set_transient('eds_rendered_css', $final_output);

        echo $final_output;
    }

    /**
     * Transparently swap WP globals if the current page has an active A/B test
     * and the stochastic dice rolls for the Variant B page.
     */
    public function ab_test_page_router(): void
    {
        if (is_admin() || !is_singular('page')) {
            return;
        }

        $post_id = get_the_ID();
        if (!$post_id)
            return;

        $ab_meta = get_post_meta($post_id, '_eds_ab_test', true);

        if (empty($ab_meta) || empty($ab_meta['active'])) {
            return;
        }

        $variants = [];
        if (!empty($ab_meta['variants']) && is_array($ab_meta['variants'])) {
            $variants = $ab_meta['variants'];
        } elseif (!empty($ab_meta['target_page_id'])) {
            $variants[] = [
                'target_page_id' => $ab_meta['target_page_id'],
                'weight' => $ab_meta['weight'] ?? 50
            ];
        }

        if (empty($variants)) {
            return;
        }

        $cookie_name = 'eds_ab_route_' . $post_id;
        $chosen_route = $_COOKIE[$cookie_name] ?? null;

        if (!$chosen_route) {
            $rand = mt_rand(1, 100);

            $cumulative_weight = 0;
            $chosen_route = 'A'; // Original is A

            foreach ($variants as $index => $v) {
                $cumulative_weight += (int) ($v['weight'] ?? 0);
                if ($rand <= $cumulative_weight) {
                    $chosen_route = chr(66 + $index); // B=0, C=1...
                    break;
                }
            }

            if (!headers_sent()) {
                setcookie($cookie_name, $chosen_route, time() + 2592000, defined('COOKIEPATH') ? COOKIEPATH : '/', defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '', is_ssl());
                $_COOKIE[$cookie_name] = $chosen_route;
            }
        }

        $target_id = $post_id;
        if ($chosen_route !== 'A') {
            $index = ord($chosen_route) - 66; // 'B' -> 0, 'C' -> 1
            if (isset($variants[$index])) {
                $target_id = (int) $variants[$index]['target_page_id'];
            }
        }

        // Inject tracking for the impression into HEAD
        add_action('wp_head', function () use ($post_id, $target_id, $chosen_route) {
            echo sprintf(
                "<script>
                window.dataLayer = window.dataLayer || [];
                window.dataLayer.push({
                    'event': 'ab_test_impression',
                    'original_page_id': %d,
                    'rendered_page_id': %d,
                    'variant': '%s'
                });
                </script>\n",
                $post_id,
                $target_id,
                esc_js($chosen_route)
            );
        }, 1);

        // If Variant B won, swap the globals BEFORE Elementor or the theme boots up
        if ($target_id !== $post_id) {
            global $wp_query, $post;
            $target_post = get_post($target_id);
            if ($target_post) {
                $post = $target_post;
                $wp_query->post = $target_post;
                $wp_query->posts = [$target_post];
                $wp_query->queried_object = $target_post;
                $wp_query->queried_object_id = $target_id;
            }
        }
    }

    public function output_head_tracking(): void
    {
        if (!is_singular()) {
            return;
        }

        global $wpdb;
        $post_id = get_the_ID();
        $table = $wpdb->prefix . 'eds_pages';
        $is_eds_page = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$table} WHERE post_id = %d LIMIT 1", $post_id));

        if (!$is_eds_page) {
            return;
        }

        $settings = get_option('eds_tracking_settings', []);
        if (is_string($settings))
            $settings = json_decode($settings, true) ?? [];
        $providers = $settings['providers'] ?? [];

        $html = '';

        // ── GTM ──
        $gtm = $providers['gtm'] ?? [];
        if (!empty($gtm['enabled']) && !empty($gtm['container_id'])) {
            $cid = esc_attr($gtm['container_id']);
            $html .= <<<JS
<!-- Google Tag Manager -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer','{$cid}');</script>
<!-- End Google Tag Manager -->

JS;
        }

        // ── Meta Pixel ──
        $pixel = $providers['meta_pixel'] ?? [];
        if (!empty($pixel['enabled']) && !empty($pixel['pixel_id'])) {
            $pid = esc_attr($pixel['pixel_id']);
            $html .= <<<JS
<!-- Meta Pixel Code -->
<script>
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
document,'script','https://connect.facebook.net/en_US/fbevents.js');
fbq('init', '{$pid}');
fbq('track', 'PageView');
</script>
<noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id={$pid}&ev=PageView&noscript=1"/></noscript>
<!-- End Meta Pixel Code -->

JS;
        }

        // ── Segment ──
        $segment = $providers['segment'] ?? [];
        if (!empty($segment['enabled']) && !empty($segment['write_key'])) {
            $wk = esc_attr($segment['write_key']);
            $html .= <<<JS
<!-- Segment -->
<script>
!function(){var i="analytics",analytics=window[i]=window[i]||[];if(!analytics.initialize)if(analytics.invoked)window.console&&console.error&&console.error("Segment snippet included twice.");else{analytics.invoked=!0;analytics.methods=["trackSubmit","trackClick","trackLink","trackForm","pageview","identify","reset","group","track","ready","alias","debug","page","screen","once","off","on","addSourceMiddleware","addIntegrationMiddleware","setAnonymousId","addDestinationMiddleware","register"];analytics.factory=function(e){return function(){var t=Array.prototype.slice.call(arguments);t.unshift(e);analytics.push(t);return analytics}};for(var e=0;e<analytics.methods.length;e++){var key=analytics.methods[e];analytics[key]=analytics.factory(key)}analytics.load=function(key,e){var t=document.createElement("script");t.type="text/javascript";t.async=!0;t.src="https://cdn.segment.com/analytics.js/v1/"+key+"/analytics.min.js";var n=document.getElementsByTagName("script")[0];n.parentNode.insertBefore(t,n);analytics._loadOptions=e};analytics._writeKey="{$wk}";analytics.SNIPPET_VERSION="5.2.0";
analytics.load("{$wk}");
analytics.page();
}}();
</script>
<!-- End Segment -->

JS;
        }

        if ($html)
            echo $html;
    }

    public function output_footer_tracking(): void
    {
        if (!is_singular()) {
            return;
        }

        global $wpdb;
        $post_id = get_the_ID();
        $table = $wpdb->prefix . 'eds_pages';
        $is_eds_page = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$table} WHERE post_id = %d LIMIT 1", $post_id));

        if (!$is_eds_page) {
            return;
        }

        $settings = get_option('eds_tracking_settings', []);
        if (is_string($settings))
            $settings = json_decode($settings, true) ?? [];
        $providers = $settings['providers'] ?? [];
        $events = $settings['events'] ?? [];

        $html = '';

        // ── GTM (noscript) ──
        $gtm = $providers['gtm'] ?? [];
        if (!empty($gtm['enabled']) && !empty($gtm['container_id'])) {
            $cid = esc_attr($gtm['container_id']);
            $html .= <<<JS
<!-- Google Tag Manager (noscript) -->
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id={$cid}"
height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
<!-- End Google Tag Manager (noscript) -->

JS;
        }

        // ── Custom Script ──
        $custom = $providers['custom'] ?? [];
        if (!empty($custom['enabled']) && !empty($custom['script'])) {
            $html .= "\n<!-- EDS Custom Script -->\n" . $custom['script'] . "\n<!-- End EDS Custom Script -->\n";
        }

        $any_event = false;
        foreach ($events as $v) {
            if ($v) {
                $any_event = true;
                break;
            }
        }

        // ── Event Tracking Script ──
        if ($any_event) {
            $ev_page = !empty($events['page_view']) ? 'true' : 'false';
            $ev_click = !empty($events['button_click']) ? 'true' : 'false';
            $ev_scroll = !empty($events['scroll_depth']) ? 'true' : 'false';
            $ev_form = !empty($events['form_submit']) ? 'true' : 'false';

            $html .= <<<JS

<!-- EDS Event Tracker -->
<script id="eds-tracking-scripts">
(function(){
var push = function(event, data) {
  if (window.dataLayer) dataLayer.push(Object.assign({event: event}, data));
  if (window.analytics && analytics.track) analytics.track(event, data);
  if (window.fbq) fbq('trackCustom', event, data);
};

if ({$ev_page}) {
  push('page_view', { page: location.pathname + location.hash, title: document.title, url: location.href });
}

if ({$ev_click}) {
  document.addEventListener('click', function(ev) {
    var el = ev.target.closest('a, button');
    if (!el) return;
    push('button_click', {
      text: (el.innerText || '').trim().substring(0, 80),
      href: el.href || '',
      id: el.id || '',
      tag: el.tagName
    });
  });
}

if ({$ev_scroll}) {
  var milestones = [25, 50, 75, 100], fired = {};
  window.addEventListener('scroll', function() {
    var h = document.documentElement.scrollHeight - window.innerHeight;
    if (h <= 0) return;
    var pct = Math.round((window.scrollY / h) * 100);
    milestones.forEach(function(m) {
      if (pct >= m && !fired[m]) { fired[m] = true; push('scroll_depth', { depth: m }); }
    });
  });
}

if ({$ev_form}) {
  document.querySelectorAll('form').forEach(function(f) {
    f.addEventListener('submit', function() {
      push('form_submit', { action: f.action || '', id: f.id || '', method: f.method || '' });
    });
  });
}
})();
</script>
JS;
        }

        // ── UTM Tracker ──
        $html .= <<<HTML

<!-- EDS UTM Tracker -->
<script id="eds-utm-script">
(function() {
try {
var urlParams = new URLSearchParams(window.location.search);
var hashSearch = window.location.hash.indexOf('?') !== -1 ? new URLSearchParams(window.location.hash.split('?')[1]) : null;
var allowedUtms = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid'];
var captured = {};
var hasUtms = false;
allowedUtms.forEach(function(param) {
    var val = urlParams.get(param) || (hashSearch && hashSearch.get(param));
    if (val) { captured[param] = val; hasUtms = true; }
});
if (!hasUtms) return;
var queryStr = Object.keys(captured).map(function(k) { return encodeURIComponent(k) + '=' + encodeURIComponent(captured[k]); }).join('&');
document.querySelectorAll('a[href]').forEach(function(link) {
    try {
        var href = link.getAttribute('href');
        if (!href || href.indexOf('javascript:') === 0 || href === '#') return;
        var hashIdx = href.indexOf('#/');
        if (hashIdx !== -1) {
            var baseUrl = href.substring(0, hashIdx);
            var hashPart = href.substring(hashIdx);
            var hashQIdx = hashPart.indexOf('?');
            if (hashQIdx !== -1) { hashPart = hashPart + '&' + queryStr; } else { hashPart = hashPart + '?' + queryStr; }
            link.setAttribute('href', baseUrl + hashPart);
        } else {
            var url = new URL(href, window.location.origin);
            for (var key in captured) { if (!url.searchParams.has(key)) { url.searchParams.set(key, captured[key]); } }
            link.setAttribute('href', url.toString());
        }
    } catch (e) {}
});
} catch (e) { console.error('EDS UTM Tracker error:', e); }
})();
</script>
HTML;

        if ($html)
            echo $html;
    }

    public function load_textdomain(): void
    {
        load_plugin_textdomain(
            'elementor-design-system',
            false,
            dirname(plugin_basename(EDS_PLUGIN_FILE)) . '/languages'
        );
    }

    /**
     * Renders a component dynamically via [eds_component id="component-slug"]
     * This allows templates to link to components instead of hardcoding their HTML,
     * so updating a component updates all pages/templates that use it.
     */
    public function render_component_shortcode(array $atts): string
    {
        $atts = shortcode_atts(['id' => ''], $atts, 'eds_component');
        $id = sanitize_key($atts['id']);
        if (empty($id))
            return '';

        $block = $this->blocks->get_block($id);
        if (!$block)
            return "<!-- EDS Component '$id' not found -->";

        $content = $block['content'] ?? '';
        if (empty($content) && file_exists($block['html_path'])) {
            $content = file_get_contents($block['html_path']);
        }

        // Apply variables from the current page context
        $post_id = get_the_ID();
        if ($post_id) {
            $page_data = $this->creator->get_page_data($post_id);
            if ($page_data) {
                $variables = $page_data['variables'] ?? [];



                if (!empty($variables)) {
                    // Find all {{variable}} tags in the component content
                    preg_match_all('/\{\{([\w\.]+)\}\}/', $content, $matches);
                    if (!empty($matches[1])) {
                        $search = [];
                        $replace = [];
                        foreach (array_unique($matches[1]) as $var_path) {
                            $search[] = '{{' . $var_path . '}}';

                            // Resolve dot notation for variables e.g. "hero.title"
                            $keys = explode('.', $var_path);
                            $val = $variables;
                            foreach ($keys as $key) {
                                if (is_array($val) && isset($val[$key])) {
                                    $val = $val[$key];
                                } else {
                                    $val = '';
                                    break;
                                }
                            }

                            // Handle arrays (e.g. repeaters) by JSON encoding them,
                            // or just stringify scalar values.
                            if (is_array($val)) {
                                $replace[] = ''; // Block HTML strings generally don't render raw arrays
                            } else {
                                $val_str = (string) $val;

                                // Integración directa con ACF
                                if (str_starts_with(trim($val_str), '{{acf:') && str_ends_with(trim($val_str), '}}') && function_exists('get_field')) {
                                    $acf_field = substr(trim($val_str), 6, -2);
                                    $acf_val = get_field($acf_field, $post_id);

                                    if (is_array($acf_val)) {
                                        // Make a best guess for ACF array returns like Images/Files
                                        if (isset($acf_val['url'])) {
                                            $val_str = $acf_val['url'];
                                        } else {
                                            $val_str = ''; // Cannot render deep arrays directly in HTML without logic
                                        }
                                    } else {
                                        $val_str = (string) $acf_val;
                                    }
                                }

                                $replace[] = esc_html($val_str); // Escaping variables against Stored XSS
                            }
                        }
                        $content = str_replace($search, $replace, $content);
                    }
                }
            }
        }

        return wp_kses_post($content);
    }

    /**
     * One-time migration: convert hardcoded component HTML in existing templates
     * to dynamic [eds_component id="..."] shortcodes.
     * Runs once on admin_init, gated by a WP option.
     */
    public function maybe_migrate_templates(): void
    {
        // Only run once
        if (get_option('eds_component_migration_v1')) {
            return;
        }

        // Load all blocks for matching
        $all_blocks = $this->blocks->get_blocks();
        if (empty($all_blocks)) {
            update_option('eds_component_migration_v1', time());
            return;
        }

        // Build lookup: normalize block content for comparison
        $block_lookup = []; // name => id, content_normalized => id
        foreach ($all_blocks as $block) {
            $block_lookup[] = [
                'id' => $block['id'],
                'name' => $block['name'],
                'name_normalized' => $this->normalize_for_match($block['name']),
                'content_normalized' => $this->normalize_for_match($block['content'] ?? ''),
            ];
        }

        $templates = $this->templates->get_templates();
        $affected_template_ids = [];

        foreach ($templates as $tpl_id => $tpl) {
            if (empty($tpl['tpl_blocks']) || !is_array($tpl['tpl_blocks'])) {
                continue;
            }

            $changed = false;
            $updated_blocks = [];

            foreach ($tpl['tpl_blocks'] as $tpl_block) {
                $html = $tpl_block['html'] ?? '';

                // Skip if already a shortcode
                if (strpos($html, '[eds_component') !== false) {
                    $updated_blocks[] = $tpl_block;
                    continue;
                }

                // Try to match against known components
                $matched_id = null;
                $block_name_normalized = $this->normalize_for_match($tpl_block['name'] ?? '');
                $block_html_normalized = $this->normalize_for_match($html);

                foreach ($block_lookup as $bl) {
                    // Match by name first (most reliable)
                    if (!empty($block_name_normalized) && $block_name_normalized === $bl['name_normalized']) {
                        $matched_id = $bl['id'];
                        break;
                    }
                    // Fallback: match by content (normalized whitespace)
                    if (
                        !empty($block_html_normalized) && strlen($block_html_normalized) > 50
                        && $block_html_normalized === $bl['content_normalized']
                    ) {
                        $matched_id = $bl['id'];
                        break;
                    }
                }

                if ($matched_id) {
                    $tpl_block['html'] = '[eds_component id="' . $matched_id . '"]';
                    $changed = true;
                }

                $updated_blocks[] = $tpl_block;
            }

            if ($changed) {
                // Rebuild content from tpl_blocks
                $new_content = implode("\n\n", array_map(fn($b) => $b['html'], $updated_blocks));

                // Load and update schema.json
                $schema_path = $tpl['schema_path'] ?? '';
                if (file_exists($schema_path)) {
                    $schema = json_decode(file_get_contents($schema_path), true);
                    if ($schema && json_last_error() === JSON_ERROR_NONE) {
                        $schema['tpl_blocks'] = $updated_blocks;
                        $schema['content'] = $new_content;
                        file_put_contents($schema_path, wp_json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                        $affected_template_ids[] = $tpl_id;
                    }
                }
            }
        }

        // Reload templates after migration so get_template_json() reads fresh data
        if (!empty($affected_template_ids)) {
            $this->templates->reload();
        }

        // Regenerate all pages from affected templates
        if (!empty($affected_template_ids)) {
            global $wpdb;
            $table = $wpdb->prefix . 'eds_pages';

            foreach ($affected_template_ids as $tpl_id) {
                $pages = $wpdb->get_results(
                    $wpdb->prepare("SELECT post_id, variables FROM {$table} WHERE template_id = %s", $tpl_id),
                    ARRAY_A
                );

                foreach ($pages ?? [] as $page_row) {
                    $post_id = (int) $page_row['post_id'];
                    $post = get_post($post_id);
                    if (!$post || $post->post_status === 'trash')
                        continue;

                    $variables = json_decode($page_row['variables'], true) ?? [];
                    try {
                        $this->creator->update($post_id, $variables);
                    } catch (\Throwable $e) {
                        error_log("EDS Migration: Failed to update page {$post_id}: " . $e->getMessage());
                    }
                }
            }

            error_log('EDS Migration: Migrated ' . count($affected_template_ids) . ' template(s) to dynamic components.');
        }

        update_option('eds_component_migration_v1', time());
    }

    /**
     * Normalize a string for fuzzy matching: lowercase, strip whitespace, remove escapes.
     */
    private function normalize_for_match(string $s): string
    {
        $s = strtolower(trim($s));
        $s = preg_replace('/\s+/', '', $s);           // remove all whitespace
        $s = str_replace(['\/', '\\/', '\\n', '\\t'], ['/', '/', '', ''], $s);  // normalize escapes
        $s = str_replace(['_', '-'], '', $s);          // normalize separators
        return $s;
    }

    /**
     * Prevent cloning.
     */
    private function __clone()
    {
    }
}

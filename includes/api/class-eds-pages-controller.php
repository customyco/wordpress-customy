<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * REST controller for page CRUD operations.
 *
 * POST   /eds/v1/pages
 * GET    /eds/v1/pages/{page_id}
 * PUT    /eds/v1/pages/{page_id}
 * DELETE /eds/v1/pages/{page_id}
 * POST   /eds/v1/pages/{page_id}/duplicate
 */
class EDS_Pages_Controller extends EDS_REST_Controller
{

    private EDS_Page_Creator $creator;
    private EDS_Template_Registry $registry;
    private EDS_Plugin $plugin;

    public function __construct(EDS_Page_Creator $creator, EDS_Template_Registry $registry)
    {
        $this->creator = $creator;
        $this->registry = $registry;
        $this->plugin = EDS_Plugin::instance();
    }

    public function register_routes(): void
    {
        // Collection
        register_rest_route($this->namespace, '/pages', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'create_page'],
                'permission_callback' => [$this, 'check_permission'],
                'args' => $this->get_create_args(),
            ],
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'list_pages'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        // Single page
        register_rest_route($this->namespace, '/pages/(?P<page_id>\d+)', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_page'],
                'permission_callback' => [$this, 'check_permission'],
            ],
            [
                'methods' => 'PUT',
                'callback' => [$this, 'update_page'],
                'permission_callback' => [$this, 'check_permission'],
            ],
            [
                'methods' => WP_REST_Server::DELETABLE,
                'callback' => [$this, 'delete_page'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        // Duplicate
        register_rest_route($this->namespace, '/pages/(?P<page_id>\d+)/duplicate', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'duplicate_page'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/pages/(?P<page_id>\d+)/export', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'export_page'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/pages/import', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'import_page'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);

        // Revision History
        register_rest_route($this->namespace, '/pages/(?P<page_id>\d+)/revisions', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_revisions'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/pages/(?P<page_id>\d+)/revisions/(?P<rev>[a-zA-Z0-9_-]+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_revision'],
            'permission_callback' => [$this, 'check_permission']
        ]);

        register_rest_route($this->namespace, '/pages/(?P<page_id>\d+)/revisions/(?P<rev>[a-zA-Z0-9_-]+)/restore', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'restore_revision'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);
    }

    // ── Endpoint handlers ─────────────────────────────────────────────────────

    /**
     * POST /eds/v1/pages
     */
    public function create_page(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $elcheck = $this->requires_elementor();
        if ($elcheck) {
            return $elcheck;
        }

        $params = $request->get_json_params();
        $template_id = sanitize_key($params['template_id'] ?? '');
        $variables = $this->sanitize_variables($params['variables'] ?? []);
        $options = [
            'page_title' => sanitize_text_field($params['page_title'] ?? __('New Page', 'elementor-design-system')),
            'page_slug' => sanitize_title($params['page_slug'] ?? ''),
            'status' => sanitize_key($params['status'] ?? 'draft'),
        ];

        if (empty($template_id)) {
            return $this->error('eds_validation_error', __('template_id is required.', 'elementor-design-system'), 400);
        }

        $result = $this->creator->create($template_id, $variables, $options);

        if (is_wp_error($result)) {
            return $result;
        }

        if (!empty($params['seo']) && is_array($params['seo'])) {
            $this->plugin->seo->save_seo_data($result['page_id'], $params['seo']);
        }

        if (isset($params['ab_test']) && is_array($params['ab_test'])) {
            $variants = [];
            if (!empty($params['ab_test']['variants']) && is_array($params['ab_test']['variants'])) {
                foreach ($params['ab_test']['variants'] as $v) {
                    $variants[] = [
                        'target_page_id' => (int) ($v['target_page_id'] ?? 0),
                        'weight' => max(1, min(99, (int) ($v['weight'] ?? 50)))
                    ];
                }
            }
            $ab_data = [
                'active' => !empty($params['ab_test']['active']),
                'variants' => $variants,
            ];
            update_post_meta($result['page_id'], '_eds_ab_test', $ab_data);
        }

        return new WP_REST_Response($result, 201);
    }

    /**
     * GET /eds/v1/pages
     */
    public function list_pages(WP_REST_Request $request): WP_REST_Response
    {
        global $wpdb;
        $table = $wpdb->prefix . 'eds_pages';
        $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY created_at DESC", ARRAY_A);

        $pages = array_filter(array_map(function ($row) {
            $post = get_post($row['post_id']);
            if (!$post || $post->post_status === 'trash')
                return null;
            return [
                'page_id' => (int) $row['post_id'],
                'page_title' => $post->post_title,
                'page_url' => get_permalink($row['post_id']),
                'template_id' => $row['template_id'],
                'status' => $post->post_status,
                'ab_test' => get_post_meta($row['post_id'], '_eds_ab_test', true) ?: [],
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
            ];
        }, $rows ?? []));

        $pages = array_values($pages);

        return new WP_REST_Response(['pages' => $pages, 'total' => count($pages)], 200);
    }

    /**
     * GET /eds/v1/pages/{page_id}
     */
    public function get_page(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $page_id = (int) $request->get_param('page_id');
        $data = $this->creator->get_page_data($page_id);

        if (!$data) {
            return $this->error('eds_page_not_found', __('Page not found or not an EDS page.', 'elementor-design-system'), 404);
        }

        $post = get_post($page_id);

        return new WP_REST_Response([
            'page_id' => $page_id,
            'page_title' => $post->post_title ?? '',
            'page_url' => get_permalink($page_id),
            'edit_url' => admin_url("post.php?post={$page_id}&action=elementor"),
            'template_id' => $data['template_id'],
            'variables' => $data['variables'],
            'seo' => $this->plugin->seo->get_seo_data($page_id),
            'ab_test' => get_post_meta($page_id, '_eds_ab_test', true) ?: ['active' => false, 'target_page_id' => '', 'weight' => 50],
            'status' => $post->post_status ?? 'unknown',
            'created_at' => $data['created_at'],
            'updated_at' => $data['updated_at'],
        ], 200);
    }

    /**
     * PUT /eds/v1/pages/{page_id}
     * Accepts optional 'variables' and/or 'status' (publish|draft|private).
     */
    public function update_page(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $elcheck = $this->requires_elementor();
        if ($elcheck) {
            return $elcheck;
        }

        $page_id = (int) $request->get_param('page_id');
        $params = $request->get_json_params();

        // Apply status change if provided
        $new_status = sanitize_key($params['status'] ?? '');
        if ($new_status && in_array($new_status, ['publish', 'draft', 'private'], true)) {
            wp_update_post(['ID' => $page_id, 'post_status' => $new_status]);
        }

        // Apply SEO change if provided
        if (isset($params['seo']) && is_array($params['seo'])) {
            $this->plugin->seo->save_seo_data($page_id, $params['seo']);
        }

        // Apply A/B Test configuration if provided
        if (isset($params['ab_test']) && is_array($params['ab_test'])) {
            $variants = [];
            if (!empty($params['ab_test']['variants']) && is_array($params['ab_test']['variants'])) {
                foreach ($params['ab_test']['variants'] as $v) {
                    $variants[] = [
                        'target_page_id' => (int) ($v['target_page_id'] ?? 0),
                        'weight' => max(1, min(99, (int) ($v['weight'] ?? 50)))
                    ];
                }
            }
            $ab_data = [
                'active' => !empty($params['ab_test']['active']),
                'variants' => $variants,
            ];
            update_post_meta($page_id, '_eds_ab_test', $ab_data);
        }

        // Apply variable updates if provided
        if (!empty($params['variables'])) {

            // ── SAVE REVISION BACKUP BEFORE MULTIPLE POST_META OVERWRITES ───
            $current_data = $this->creator->get_page_data($page_id);
            if ($current_data) {
                $post = get_post($page_id);
                $revision_payload = [
                    'page_title' => $post->post_title,
                    'status' => $post->post_status,
                    'template_id' => $current_data['template_id'],
                    'variables' => $current_data['variables'],
                ];
                $this->plugin->revisions->save_revision('pages', (string) $page_id, $revision_payload);
            }
            // ────────────────────────────────────────────────────────────────

            $variables = $this->sanitize_variables($params['variables']);
            $result = $this->creator->update($page_id, $variables);
            if (is_wp_error($result)) {
                return $result;
            }
            return new WP_REST_Response($result, 200);
        }

        $post = get_post($page_id);
        return new WP_REST_Response([
            'page_id' => $page_id,
            'status' => $post ? $post->post_status : $new_status,
        ], 200);
    }


    /**
     * DELETE /eds/v1/pages/{page_id}
     * Permanently deletes the page and its EDS record regardless of current post status.
     */
    public function delete_page(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $page_id = (int) $request->get_param('page_id');

        // Use get_post() directly so trashed pages are included (get_page_data skips them)
        $post = get_post($page_id);
        if (!$post) {
            // Already gone — clean up eds_pages table anyway and return success
            global $wpdb;
            $wpdb->delete($wpdb->prefix . 'eds_pages', ['post_id' => $page_id], ['%d']);
            return new WP_REST_Response(['deleted' => true, 'page_id' => $page_id], 200);
        }

        do_action('eds_before_page_delete', $page_id);

        // Permanently delete (true = bypass trash, works even if already in trash)
        $deleted = wp_delete_post($page_id, true);
        if (!$deleted) {
            return $this->error('eds_delete_failed', __('Could not permanently delete page.', 'elementor-design-system'), 500);
        }

        // Remove the EDS record
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'eds_pages', ['post_id' => $page_id], ['%d']);

        return new WP_REST_Response([
            'deleted' => true,
            'page_id' => $page_id,
        ], 200);
    }

    /**
     * POST /eds/v1/pages/{page_id}/duplicate
     */
    public function duplicate_page(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $elcheck = $this->requires_elementor();
        if ($elcheck) {
            return $elcheck;
        }

        $page_id = (int) $request->get_param('page_id');
        $params = $request->get_json_params();
        $options = [
            'title' => sanitize_text_field($params['page_title'] ?? ''),
            'status' => sanitize_key($params['status'] ?? 'draft'),
        ];
        $override_vars = $this->sanitize_variables($params['variables'] ?? []);

        $result = $this->creator->duplicate($page_id, $override_vars, $options);

        if (is_wp_error($result)) {
            return $result;
        }

        return new WP_REST_Response($result, 201);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function get_create_args(): array
    {
        return [
            'template_id' => [
                'required' => true,
                'type' => 'string',
                'sanitize_callback' => 'sanitize_key',
            ],
            'page_title' => [
                'type' => 'string',
                'default' => '',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'page_slug' => [
                'type' => 'string',
                'default' => '',
                // Wrap in closure: WP passes (value, $request, $param) to sanitize_callback.
                // sanitize_title($title, $context) would receive WP_REST_Request as $context → fatal.
                'sanitize_callback' => static fn($v) => sanitize_title((string) $v),
            ],
            'status' => [
                'type' => 'string',
                'default' => 'draft',
                'enum' => ['draft', 'publish', 'private', 'pending'],
            ],
            'variables' => [
                'type' => 'object',
                'default' => [],
            ],
        ];
    }

    /**
     * Deep sanitize a variables array — preserves structure, sanitizes string vals.
     */
    private function sanitize_variables(array $vars): array
    {
        $sanitized = [];
        foreach ($vars as $key => $value) {
            $key = sanitize_key($key);
            if (is_array($value)) {
                $sanitized[$key] = $this->sanitize_variables($value);
            } elseif (is_bool($value)) {
                $sanitized[$key] = $value;
            } elseif (is_numeric($value)) {
                $sanitized[$key] = $value + 0;
            } else {
                $str = (string) $value;
                if (str_contains($str, '<') && str_contains($str, '>')) {
                    $sanitized[$key] = wp_kses_post($str);
                } else {
                    $sanitized_str = sanitize_text_field($str);
                    if ($sanitized_str !== $str && current_user_can('unfiltered_html')) {
                        // Allow unfiltered HTML for admins if they typed valid html-like chars that get stripped
                        $sanitized[$key] = wp_kses_post($str);
                    } else {
                        $sanitized[$key] = $sanitized_str;
                    }
                }
            }
        }
        return $sanitized;
    }

    /** GET /eds/v1/pages/{page_id}/export */
    public function export_page(WP_REST_Request $request)
    {
        $page_id = (int) $request->get_param('page_id');
        $data = $this->creator->get_page_data($page_id);

        if (!$data) {
            return $this->error('eds_page_not_found', __('Page not found or not an EDS page.', 'elementor-design-system'), 404);
        }

        $post = get_post($page_id);

        if (empty($this->plugin)) {
            $this->plugin = EDS_Plugin::instance();
        }

        $export_data = [
            'export_type' => 'eds_page',
            'version' => '1.0.0',
            'data' => [
                'page_title' => $post->post_title ?? '',
                'page_slug' => $post->post_name ?? '',
                'template_id' => $data['template_id'],
                'status' => $post->post_status ?? 'draft',
                'variables' => $data['variables'] ?? [],
            ],
            '_revisions' => $this->plugin->revisions->get_raw_revisions('pages', (string) $page_id)
        ];

        // Format and serve as JSON download natively
        $filename = 'eds-page-' . $page_id . '-' . gmdate('Y-m-d') . '.json';

        $response = new WP_REST_Response($export_data, 200);
        $response->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->header('Content-Type', 'application/json; charset=' . get_option('blog_charset'));

        return $response;
    }

    /** POST /eds/v1/pages/import */
    public function import_page(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $params = $request->get_json_params();

        if (empty($params['export_type']) || $params['export_type'] !== 'eds_page' || empty($params['data'])) {
            return $this->error('eds_invalid_import', __('Invalid page export file.', 'elementor-design-system'), 400);
        }

        $incoming = $params['data'];

        $mock_request = new WP_REST_Request('POST', '/eds/v1/pages');
        $mock_request->set_param('template_id', sanitize_key($incoming['template_id'] ?? ''));
        $mock_request->set_param('page_title', sanitize_text_field($incoming['page_title'] ?? __('Imported Page', 'elementor-design-system')));
        $mock_request->set_param('page_slug', sanitize_title($incoming['page_slug'] ?? ''));
        $mock_request->set_param('status', sanitize_key($incoming['status'] ?? 'draft'));

        $variables = $incoming['variables'] ?? [];
        $mock_request->set_param('variables', is_array($variables) ? $variables : []);

        $response = $this->create_page($mock_request);

        // If import succeeded, transplant the historical timeline
        if (!is_wp_error($response) && isset($response->data['page_id']) && !empty($params['_revisions']) && is_array($params['_revisions'])) {
            $this->plugin->revisions->restore_raw_revisions('pages', (string) $response->data['page_id'], $params['_revisions']);
        }

        return $response;
    }

    /** GET /eds/v1/pages/{page_id}/revisions */
    public function get_revisions(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $page_id = (string) $request->get_param('page_id');
        $revisions = $this->plugin->revisions->get_revisions('pages', $page_id);
        return new WP_REST_Response(['revisions' => $revisions], 200);
    }

    /** GET /eds/v1/pages/{page_id}/revisions/{rev} */
    public function get_revision(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $page_id = (string) $request->get_param('page_id');
        $rev = sanitize_text_field($request->get_param('rev'));

        $data = $this->plugin->revisions->get_revision('pages', $page_id, $rev);
        if (is_wp_error($data)) {
            return $this->error($data->get_error_code(), $data->get_error_message(), 404);
        }

        return new WP_REST_Response($data, 200);
    }

    /** POST /eds/v1/pages/{page_id}/revisions/{rev}/restore */
    public function restore_revision(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request->get_param('page_id');
        $rev_id = sanitize_text_field($request->get_param('rev'));

        $data = $this->plugin->revisions->get_revision('pages', (string) $id, $rev_id);
        if (is_wp_error($data)) {
            return $data; // Return eds_revision_not_found error
        }

        // Just directly update the page via our secure controller function
        $mock_request = new WP_REST_Request('PUT', '/eds/v1/pages');
        $mock_request->set_param('page_id', $id);

        // Ensure values exist in payload before injecting
        if (isset($data['status'])) {
            $mock_request->set_param('status', $data['status']);
        }
        if (isset($data['variables'])) {
            // update_page requires full params map in set_body so it grabs it via get_json_params()
            $mock_request->set_body(json_encode([
                'status' => $data['status'] ?? 'publish',
                'variables' => $data['variables']
            ]));
        }

        return $this->update_page($mock_request);
    }
}

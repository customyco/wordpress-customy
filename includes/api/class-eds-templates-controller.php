<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * REST controller for template discovery endpoints.
 */
class EDS_Templates_Controller extends EDS_REST_Controller
{

    private EDS_Template_Registry $registry;
    private EDS_Plugin $plugin;

    public function __construct(EDS_Template_Registry $registry)
    {
        $this->registry = $registry;
        $this->plugin = EDS_Plugin::instance();
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/templates', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_templates'],
                'permission_callback' => [$this, 'check_permission'],
            ],
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'save_template'],
                'permission_callback' => [$this, 'check_admin_permission'],
                'args' => [
                    'id' => ['required' => true, 'type' => 'string', 'sanitize_callback' => static fn($v) => sanitize_key((string) $v)],
                    'name' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
                    'description' => ['required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field'],
                    'schema' => ['required' => false, 'type' => 'object', 'default' => []],
                    'content' => ['required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => static fn($v) => (string) $v],
                    'content_type' => ['required' => false, 'type' => 'string', 'default' => 'json'],
                    'tpl_blocks' => ['required' => false, 'type' => 'array', 'default' => [], 'sanitize_callback' => static fn($v) => (array) $v],
                ],
            ]
        ]);

        register_rest_route($this->namespace, '/templates/(?P<template_id>[a-zA-Z0-9_-]+)', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_template'],
                'permission_callback' => [$this, 'check_permission'],
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [$this, 'save_template'],
                'permission_callback' => [$this, 'check_admin_permission'],
                'args' => [
                    'name' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
                    'description' => ['required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field'],
                    'schema' => ['required' => false, 'type' => 'object', 'default' => []],
                    'content' => ['required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => static fn($v) => (string) $v],
                    'content_type' => ['required' => false, 'type' => 'string', 'default' => 'json'],
                    'tpl_blocks' => ['required' => false, 'type' => 'array', 'default' => [], 'sanitize_callback' => static fn($v) => (array) $v],
                ],
            ]
        ]);

        register_rest_route($this->namespace, '/templates/(?P<template_id>[a-zA-Z0-9_-]+)/export', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'export_template'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/templates/import', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'import_template'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/templates/(?P<template_id>[a-zA-Z0-9_-]+)/schema', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_schema'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        // Revision History
        register_rest_route($this->namespace, '/templates/(?P<id>[a-zA-Z0-9_-]+)/revisions', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_revisions'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/templates/(?P<id>[a-zA-Z0-9_-]+)/revisions/(?P<rev>[a-zA-Z0-9_-]+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_revision'],
            'permission_callback' => [$this, 'check_permission']
        ]);

        register_rest_route($this->namespace, '/templates/(?P<id>[a-zA-Z0-9_-]+)/revisions/(?P<rev>[a-z0-9\-_]+)/restore', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'restore_revision'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);
    }

    /** GET /eds/v1/templates */
    public function get_templates(WP_REST_Request $request): WP_REST_Response
    {
        $templates = $this->registry->get_templates();

        // Strip raw schema data — only send summary fields
        $response = array_map(function ($t) {
            return [
                'id' => $t['id'],
                'name' => $t['name'],
                'description' => $t['description'],
                'version' => $t['version'],
                'preview_url' => $t['preview_url'],
                'variable_count' => $t['variable_count'],
                'sections' => $t['sections'],
            ];
        }, $templates);

        return new WP_REST_Response(['templates' => $response], 200);
    }

    /** GET /eds/v1/templates/{id} */
    public function get_template(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $template_id = sanitize_key($request->get_param('template_id'));
        $template = $this->registry->get_template($template_id);

        if (!$template) {
            return $this->error('eds_template_not_found', __('Template not found.', 'elementor-design-system'), 404);
        }

        $content = $template['content'] ?? '';
        $content_type = $template['content_type'] ?? 'json';

        if (!$content) {
            if (file_exists($template['html_path'])) {
                $content = file_get_contents($template['html_path']);
                $content_type = 'html';
            } elseif (file_exists($template['template_path'])) {
                $content = file_get_contents($template['template_path']);
                $content_type = 'json';
            }
        }

        $tpl_blocks = $template['schema']['tpl_blocks'] ?? [];
        if (!empty($tpl_blocks) && is_array($tpl_blocks)) {
            $blocks_registry = EDS_Plugin::instance()->blocks;
            foreach ($tpl_blocks as &$block) {
                if (!empty($block['html']) && preg_match('/\[eds_component\s+id=["\']([a-z0-9\-_]+)["\']\s*\]/', $block['html'], $matches)) {
                    $comp = $blocks_registry->get_block($matches[1]);
                    if ($comp && !empty($comp['schema'])) {
                        $block['blkSchema'] = $comp['schema'];
                    }
                }
            }
        }

        return new WP_REST_Response([
            'id' => $template_id,
            'name' => $template['name'],
            'description' => $template['description'],
            'version' => $template['version'],
            'schema' => $template['schema']['variables'] ?? [],
            'tpl_blocks' => $tpl_blocks,
            'content' => $content,
            'content_type' => $content_type,
        ], 200);
    }

    /** GET /eds/v1/templates/{id}/export */
    public function export_template(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $template_id = sanitize_key($request->get_param('template_id'));
        $template = $this->registry->get_template($template_id);

        if (!$template) {
            return $this->error('eds_template_not_found', __('Template not found.', 'elementor-design-system'), 404);
        }

        $content = $template['content'] ?? '';
        $content_type = $template['content_type'] ?? 'json';

        if (!$content) {
            if (file_exists($template['html_path'])) {
                $content = file_get_contents($template['html_path']);
                $content_type = 'html';
            } elseif (file_exists($template['template_path'])) {
                $content = file_get_contents($template['template_path']);
                $content_type = 'json';
            }
        }

        if (empty($this->plugin)) {
            $this->plugin = EDS_Plugin::instance();
        }

        $export_data = [
            'export_type' => 'eds_template',
            'version' => '1.0.0',
            'data' => [
                'id' => $template_id,
                'name' => $template['name'],
                'description' => $template['description'] ?? '',
                'schema' => $template['schema'] ?? [],
                'content' => $content,
                'content_mobile' => $template['content_mobile'] ?? '',
                'content_type' => $content_type,
                'tpl_blocks' => $template['tpl_blocks'] ?? [],
            ],
            '_revisions' => $this->plugin->revisions->get_raw_revisions('templates', $template_id)
        ];

        return new WP_REST_Response($export_data, 200);
    }

    /** POST and PUT /eds/v1/templates */
    public function save_template(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('template_id') ?? $request->get_param('id'));
        if (empty($id)) {
            return $this->error('eds_invalid_id', __('Template ID is required and must be a valid slug.', 'elementor-design-system'), 400);
        }

        // Validacion adicional contra path traversal
        if (preg_match('/\.\./', $id) || preg_match('/[\x00-\x1f]/', $id)) {
            return $this->error('eds_invalid_id', __('Invalid ID format: path traversal detected.', 'elementor-design-system'), 400);
        }

        // Validar longitud maxima
        if (strlen($id) > 100) {
            return $this->error('eds_invalid_id', __('Template ID too long. Maximum 100 characters.', 'elementor-design-system'), 400);
        }

        $templates_dir = rtrim(EDS_TEMPLATES_PATH, '/') . '/' . $id . '/';

        // Verificar que el path esta dentro del directorio esperado
        $real_base = realpath(EDS_TEMPLATES_PATH);
        if ($real_base !== false) {
            wp_mkdir_p($templates_dir);
            $real_target = realpath($templates_dir);
            if ($real_target === false || strpos($real_target, $real_base) !== 0) {
                return $this->error('eds_path_traversal', __('Directory traversal detected.', 'elementor-design-system'), 400);
            }
        } else {
            // Si realpath falla, crear directorio de todas formas
            if (!wp_mkdir_p($templates_dir)) {
                return $this->error('eds_create_dir_fail', __('Could not create template directory.', 'elementor-design-system'), 500);
            }
        }

        $content_type = $request->get_param('content_type') ?? 'json';
        $meta = [
            'template_name' => sanitize_text_field($request->get_param('name')),
            'description' => sanitize_textarea_field($request->get_param('description') ?? ''),
            'version' => '1.0.0',
            'variables' => $request->get_param('schema') ?? [],
            'tpl_blocks' => $this->sanitize_tpl_blocks($request->get_param('tpl_blocks') ?? []),
            'content' => $this->sanitize_content($request->get_param('content') ?? '', $content_type),
            'content_type' => $content_type,
        ];

        // Clean up old files if they exist because now everything is in schema.json
        if (file_exists($templates_dir . 'template.html'))
            unlink($templates_dir . 'template.html');
        if (file_exists($templates_dir . 'template.json'))
            unlink($templates_dir . 'template.json');

        $schema_path = $templates_dir . 'schema.json';
        $written = file_put_contents($schema_path, wp_json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if ($written === false) {
            return $this->error('eds_write_fail', __('Could not write schema.json.', 'elementor-design-system'), 500);
        }

        // Establecer permisos correctos (644 - lectura/escritura para owner, lectura para demas)
        @chmod($schema_path, 0644);

        // ── Auto-propagate to all pages using this template ─────────────────
        $propagation = $this->propagate_template_update($id);

        // ── Cloud Sync Multisite ─────────────────────────────────────────────
        $this->push_to_remotes($id);

        return new WP_REST_Response([
            'id' => $id,
            'name' => $meta['template_name'],
            'message' => __('Template saved successfully.', 'elementor-design-system'),
            'pages_updated' => $propagation['count'],
            'propagation_debug' => $propagation['debug'],
        ], 200);
    }

    /**
     * When a template is updated, find all pages created from it
     * and regenerate them automatically.
     *
     * @return array{count: int, debug: string[]} Number of pages updated + debug log
     */
    private function propagate_template_update(string $template_id): array
    {
        $debug = [];
        $plugin = EDS_Plugin::instance();

        // ── CRITICAL: Reload registry so we read the freshly saved data ────
        $plugin->templates->reload();

        $debug[] = "Template '{$template_id}' loaded.";

        global $wpdb;
        $table = $wpdb->prefix . 'eds_pages';
        $updated = 0;

        $page_ids_done = [];
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'");

        // Strategy A: Check eds_pages table
        if ($table_exists) {
            $pages = $wpdb->get_results(
                $wpdb->prepare("SELECT post_id, variables FROM {$table} WHERE template_id = %s", $template_id),
                ARRAY_A
            );

            if (!empty($pages)) {
                foreach ($pages as $page_row) {
                    $post_id = (int) $page_row['post_id'];
                    $page_ids_done[$post_id] = true;
                    $post = get_post($post_id);
                    if (!$post || $post->post_status === 'trash') {
                        continue;
                    }
                    $variables = json_decode($page_row['variables'], true) ?? [];
                    try {
                        $result = $plugin->creator->update($post_id, $variables);
                        if (!is_wp_error($result)) {
                            $updated++;
                            $debug[] = "Page {$post_id}: UPDATED OK ✓ (from eds_pages)";
                        } else {
                            $debug[] = "Page {$post_id}: WP_Error: " . $result->get_error_message();
                        }
                    } catch (\Throwable $e) {
                        $debug[] = "Page {$post_id}: EXCEPTION: " . $e->getMessage();
                    }
                }
            }
        }

        // Strategy B: Find pages by _eds_template meta
        $meta_pages = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                 WHERE pm.meta_key = '_eds_template' AND pm.meta_value = %s
                 AND p.post_status != 'trash'",
                $template_id
            ),
            ARRAY_A
        );

        if (!empty($meta_pages)) {
            foreach ($meta_pages as $meta_row) {
                $post_id = (int) $meta_row['ID'];
                if (isset($page_ids_done[$post_id]))
                    continue;

                $variables = [];
                $stored_vars = get_post_meta($post_id, '_eds_variables', true);
                if (!empty($stored_vars) && is_string($stored_vars)) {
                    $variables = json_decode($stored_vars, true) ?? [];
                }

                try {
                    $result = $plugin->creator->update($post_id, $variables);
                    if (!is_wp_error($result)) {
                        $updated++;
                        $page_ids_done[$post_id] = true;
                        $debug[] = "Page {$post_id}: UPDATED OK ✓ (from _eds_template meta)";
                    } else {
                        $debug[] = "Page {$post_id}: WP_Error: " . $result->get_error_message();
                    }
                } catch (\Throwable $e) {
                    $debug[] = "Page {$post_id}: EXCEPTION: " . $e->getMessage();
                }
            }
        }

        $debug[] = "Done. Updated {$updated} page(s).";
        // Removed error_log for security audit item #10
        return ['count' => $updated, 'debug' => $debug];
    }

    /** GET /eds/v1/templates/{id}/schema */
    public function get_schema(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $template_id = $request->get_param('template_id');
        $template = $this->registry->get_template($template_id);

        if (!$template) {
            return $this->error('eds_template_not_found', __('Template not found.', 'elementor-design-system'), 404);
        }

        $schema = apply_filters('eds_template_schema', $template['schema']['variables'] ?? [], $template_id);

        // Aggregate embedded component schemas so pages can inject them
        $tpl_blocks = $template['schema']['tpl_blocks'] ?? [];
        if (!empty($tpl_blocks) && is_array($tpl_blocks)) {
            $blocks_registry = EDS_Plugin::instance()->blocks;
            foreach ($tpl_blocks as $block) {
                if (!empty($block['html']) && preg_match('/\[eds_component\s+id=["\']([a-z0-9\-_]+)["\']\s*\]/', $block['html'], $matches)) {
                    $comp = $blocks_registry->get_block($matches[1]);
                    if ($comp && !empty($comp['schema'])) {
                        // Merge the component's variables into the main schema
                        foreach ($comp['schema'] as $v_key => $v_def) {
                            if (!isset($schema[$v_key])) {
                                $schema[$v_key] = $v_def;
                            }
                        }
                    }
                }
            }
        }

        return new WP_REST_Response([
            'template_id' => $template_id,
            'name' => $template['name'],
            'variables' => $schema,
        ], 200);
    }

    private function sanitize_content(string $content, string $content_type): string
    {
        if ($content_type === 'json') {
            $decoded = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return wp_json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            }
            if (!empty($content)) {
                return '[]';
            }
            return '{}';
        }

        // Always sanitize HTML templates
        return wp_kses_post($content);
    }

    private function sanitize_tpl_blocks(array $blocks): array
    {
        $sanitized = [];
        foreach ($blocks as $block) {
            if (is_array($block)) {
                $safe_block = [];
                if (isset($block['id'])) {
                    $safe_block['id'] = sanitize_text_field($block['id']);
                }
                if (isset($block['name'])) {
                    $safe_block['name'] = sanitize_text_field($block['name']);
                }
                if (isset($block['html'])) {
                    $safe_block['html'] = wp_kses_post($block['html']);
                }
                if (isset($block['blkSchema'])) {
                    $safe_block['blkSchema'] = $block['blkSchema']; // Assume sub-schemas are validated when components are saved
                }
                $sanitized[] = $safe_block;
            }
        }
        return $sanitized;
    }

    /** GET /eds/v1/templates/{id}/revisions */
    public function get_revisions(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('id'));
        $revisions = $this->plugin->revisions->get_revisions('templates', $id);
        return new WP_REST_Response(['revisions' => $revisions], 200);
    }

    /** GET /eds/v1/templates/{id}/revisions/{rev} */
    public function get_revision(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('id'));
        $rev = sanitize_text_field($request->get_param('rev'));

        $data = $this->plugin->revisions->get_revision('templates', $id, $rev);
        if (is_wp_error($data)) {
            return $this->error($data->get_error_code(), $data->get_error_message(), 404);
        }

        return new WP_REST_Response($data, 200);
    }

    /** POST /eds/v1/templates/{id}/revisions/{rev}/restore */
    public function restore_revision(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('id'));
        $rev_id = sanitize_text_field($request->get_param('rev'));

        $data = $this->plugin->revisions->get_revision('templates', $id, $rev_id);
        if (is_wp_error($data)) {
            return $data; // Return the exact error
        }

        // Force the ID to match just for absolute safety
        $data['id'] = $id;

        // Using our safe import structure to loop it through security
        $payload = [
            'export_type' => 'eds_template',
            'data' => $data
        ];

        $mock_request = new WP_REST_Request('POST', '/eds/v1/templates/import');
        $mock_request->set_header('Content-Type', 'application/json');
        $mock_request->set_body(json_encode($payload));

        return $this->import_template($mock_request);
    }

    /**
     * Pushes a template update asynchronously to all configured remote environments.
     */
    private function push_to_remotes(string $id): void
    {
        $settings = get_option('eds_sync_settings', ['environments' => []]);
        if (is_string($settings)) {
            $settings = json_decode($settings, true) ?? ['environments' => []];
        }
        $envs = $settings['environments'] ?? [];
        if (empty($envs)) {
            return;
        }

        $template = $this->plugin->templates->get_template($id);
        if (!$template)
            return;

        $payload = [
            'export_type' => 'eds_template',
            'data' => $template
        ];
        $body = wp_json_encode($payload);

        foreach ($envs as $env) {
            $url = rtrim($env['url'], '/') . '/templates/import';
            $token = $env['token'];

            wp_remote_post($url, [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-EDS-API-Key' => $token
                ],
                'body' => $body,
                'timeout' => 5,
                'blocking' => false // Async fire and forget
            ]);
        }
    }

    /** POST /eds/v1/templates/import */
    public function import_template(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $params = $request->get_json_params();

        if (empty($params) || !is_array($params)) {
            return $this->error('eds_import_invalid_json', __('Invalid JSON payload.', 'elementor-design-system'), 400);
        }

        if (empty($params['export_type']) || $params['export_type'] !== 'eds_template') {
            return $this->error('eds_import_invalid_type', __('Invalid export type.', 'elementor-design-system'), 400);
        }

        $data = $params['data'] ?? [];
        if (empty($data['id'])) {
            return $this->error('eds_import_missing_id', __('Template ID is missing from import data.', 'elementor-design-system'), 400);
        }

        $id = sanitize_key($data['id']);
        $name = sanitize_text_field($data['name'] ?? $id);
        $description = sanitize_textarea_field($data['description'] ?? '');
        $schema = $data['schema']['variables'] ?? [];
        $content = $data['content'] ?? '';
        $content_type = $data['content_type'] ?? 'json';
        $tpl_blocks = $data['schema']['tpl_blocks'] ?? [];

        // Create a mock request for save_template
        $mock_request = new WP_REST_Request('POST', '/eds/v1/templates');
        $mock_request->set_param('id', $id);
        $mock_request->set_param('name', $name);
        $mock_request->set_param('description', $description);
        $mock_request->set_param('schema', $schema);
        $mock_request->set_param('content', $content);
        $mock_request->set_param('content_type', $content_type);
        $mock_request->set_param('tpl_blocks', $tpl_blocks);

        $response = $this->save_template($mock_request);

        // If import succeeded, transplant the historical timeline
        if (!is_wp_error($response) && !empty($params['_revisions']) && is_array($params['_revisions'])) {
            $this->plugin->revisions->restore_raw_revisions('templates', $id, $params['_revisions']);
        }

        return $response;
    }
}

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

    public function __construct(EDS_Template_Registry $registry)
    {
        $this->registry = $registry;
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

        register_rest_route($this->namespace, '/templates/(?P<template_id>[a-zA-Z0-9_-]+)/schema', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_schema'],
                'permission_callback' => [$this, 'check_permission'],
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

    /** POST and PUT /eds/v1/templates */
    public function save_template(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('template_id') ?? $request->get_param('id'));
        if (empty($id)) {
            return $this->error('eds_invalid_id', __('Template ID is required and must be a valid slug.', 'elementor-design-system'), 400);
        }

        $templates_dir = rtrim(EDS_TEMPLATES_PATH, '/') . '/' . $id . '/';

        if (!wp_mkdir_p($templates_dir)) {
            return $this->error('eds_create_dir_fail', __('Could not create template directory.', 'elementor-design-system'), 500);
        }

        $meta = [
            'template_name' => sanitize_text_field($request->get_param('name')),
            'description' => sanitize_textarea_field($request->get_param('description') ?? ''),
            'version' => '1.0.0',
            'variables' => $request->get_param('schema') ?? [],
            'tpl_blocks' => $request->get_param('tpl_blocks') ?? [],
            'content' => $request->get_param('content') ?? '',
            'content_type' => $request->get_param('content_type') ?? 'json',
        ];

        // Clean up old files if they exist because now everything is in schema.json
        if (file_exists($templates_dir . 'template.html'))
            unlink($templates_dir . 'template.html');
        if (file_exists($templates_dir . 'template.json'))
            unlink($templates_dir . 'template.json');

        $written = file_put_contents($templates_dir . 'schema.json', wp_json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if ($written === false) {
            return $this->error('eds_write_fail', __('Could not write schema.json.', 'elementor-design-system'), 500);
        }

        // ── Auto-propagate to all pages using this template ─────────────────
        $propagation = $this->propagate_template_update($id);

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
        error_log('EDS TEMPLATE PROPAGATE: ' . implode(' | ', $debug));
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
}

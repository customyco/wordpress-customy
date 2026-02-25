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

        return new WP_REST_Response([
            'id' => $template_id,
            'name' => $template['name'],
            'description' => $template['description'],
            'version' => $template['version'],
            'schema' => $template['schema']['variables'] ?? [],
            'tpl_blocks' => $template['schema']['tpl_blocks'] ?? [],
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

        return new WP_REST_Response([
            'id' => $id,
            'name' => $meta['template_name'],
            'message' => __('Template saved successfully.', 'elementor-design-system'),
        ], 200);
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

        return new WP_REST_Response([
            'template_id' => $template_id,
            'name' => $template['name'],
            'variables' => $schema,
        ], 200);
    }
}

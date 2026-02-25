<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * REST controller for reusable blocks/components.
 */
class EDS_Blocks_Controller extends EDS_REST_Controller
{

    private EDS_Block_Registry $registry;

    public function __construct(EDS_Block_Registry $registry)
    {
        $this->registry = $registry;
    }

    public function register_routes(): void
    {
        register_rest_route($this->namespace, '/blocks', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'list_blocks'],
                'permission_callback' => [$this, 'check_permission'],
                'args' => [
                    'category' => ['type' => 'string', 'default' => ''],
                ],
            ],
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'save_block'],
                'permission_callback' => [$this, 'check_admin_permission'],
                'args' => [
                    'id' => ['required' => true, 'type' => 'string', 'sanitize_callback' => static fn($v) => sanitize_key((string) $v)],
                    'name' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
                    'description' => ['required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field'],
                    'category' => ['required' => false, 'type' => 'string', 'default' => 'general', 'sanitize_callback' => 'sanitize_key'],
                    'icon' => ['required' => false, 'type' => 'string', 'default' => '🧩', 'sanitize_callback' => 'sanitize_text_field'],
                    'schema' => ['required' => false, 'type' => 'object', 'default' => []],
                    'tags' => ['required' => false, 'type' => 'array', 'default' => []],
                    'content' => ['required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => static fn($v) => (string) $v],
                    'content_type' => ['required' => false, 'type' => 'string', 'default' => 'json'],
                ],
            ],
        ]);

        register_rest_route($this->namespace, '/blocks/(?P<block_id>[a-z0-9\-_]+)', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_block'],
                'permission_callback' => [$this, 'check_permission'],
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [$this, 'save_block'], // Pass to same save method
                'permission_callback' => [$this, 'check_admin_permission'],
                'args' => [
                    'name' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
                    // id is passed in URL
                    'description' => ['required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field'],
                    'category' => ['required' => false, 'type' => 'string', 'default' => 'general', 'sanitize_callback' => 'sanitize_key'],
                    'icon' => ['required' => false, 'type' => 'string', 'default' => '🧩', 'sanitize_callback' => 'sanitize_text_field'],
                    'schema' => ['required' => false, 'type' => 'object', 'default' => []],
                    'tags' => ['required' => false, 'type' => 'array', 'default' => []],
                    'content' => ['required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => static fn($v) => (string) $v],
                    'content_type' => ['required' => false, 'type' => 'string', 'default' => 'json'],
                ],
            ],
        ]);

        register_rest_route($this->namespace, '/blocks/(?P<block_id>[a-z0-9\-_]+)/schema', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_schema'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);
    }

    /** GET /eds/v1/blocks */
    public function list_blocks(WP_REST_Request $request): WP_REST_Response
    {
        $category = sanitize_key($request->get_param('category') ?? '');
        $blocks = $this->registry->get_blocks($category);
        return new WP_REST_Response([
            'blocks' => $blocks,
            'total' => count($blocks),
            'categories' => $this->registry->get_categories(),
        ], 200);
    }

    /** GET /eds/v1/blocks/{id} */
    public function get_block(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $block_id = sanitize_key($request->get_param('block_id'));
        $block = $this->registry->get_block($block_id);

        if (!$block) {
            return $this->error('eds_block_not_found', __('Block not found.', 'elementor-design-system'), 404);
        }

        $content = $block['content'] ?? '';
        $content_type = $block['content_type'] ?? 'json';

        if (!$content) {
            if (file_exists($block['html_path'])) {
                $content = file_get_contents($block['html_path']);
                $content_type = 'html';
            } elseif (file_exists($block['block_path'])) {
                $content = file_get_contents($block['block_path']);
                $content_type = 'json';
            }
        }

        return new WP_REST_Response([
            'id' => $block_id,
            'name' => $block['name'],
            'description' => $block['description'],
            'category' => $block['category'],
            'icon' => $block['icon'],
            'schema' => $block['schema'],
            'tags' => $block['tags'],
            'content' => $content,
            'content_mobile' => $block['content_mobile'] ?? '',
            'content_type' => $content_type,
        ], 200);
    }

    /** POST and PUT /eds/v1/blocks (and /blocks/{id}) */
    public function save_block(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('block_id') ?? $request->get_param('id'));
        if (empty($id)) {
            return $this->error('eds_invalid_id', __('Block ID is required and must be a valid slug.', 'elementor-design-system'), 400);
        }

        $blocks_dir = EDS_PATH . 'blocks/' . $id . '/';

        if (!wp_mkdir_p($blocks_dir)) {
            return $this->error('eds_create_dir_fail', __('Could not create block directory.', 'elementor-design-system'), 500);
        }

        $meta = [
            'name' => sanitize_text_field($request->get_param('name')),
            'description' => sanitize_textarea_field($request->get_param('description') ?? ''),
            'category' => sanitize_key($request->get_param('category') ?? 'general'),
            'icon' => sanitize_text_field($request->get_param('icon') ?? '🧩'),
            'version' => '1.0.0',
            'tags' => array_map('sanitize_text_field', (array) ($request->get_param('tags') ?? [])),
            'schema' => $request->get_param('schema') ?? [],
            'content' => $request->get_param('content') ?? '',
            'content_mobile' => $request->get_param('content_mobile') ?? '',
            'content_type' => $request->get_param('content_type') ?? 'json',
        ];

        // Clean up old files if they exist because now everything is in block.json
        if (file_exists($blocks_dir . 'block.html'))
            unlink($blocks_dir . 'block.html');
        if (file_exists($blocks_dir . 'block-elementor.json'))
            unlink($blocks_dir . 'block-elementor.json');

        $written = file_put_contents($blocks_dir . 'block.json', wp_json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if ($written === false) {
            return $this->error('eds_write_fail', __('Could not write block.json.', 'elementor-design-system'), 500);
        }

        return new WP_REST_Response([
            'id' => $id,
            'name' => $meta['name'],
            'message' => __('Block saved successfully.', 'elementor-design-system'),
        ], 200);   // Return 200 OK whether created or updated
    }

    /** GET /eds/v1/blocks/{block_id}/schema */
    public function get_schema(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $block_id = sanitize_key($request->get_param('block_id'));
        $block = $this->registry->get_block($block_id);

        if (!$block) {
            return $this->error('eds_block_not_found', __('Block not found.', 'elementor-design-system'), 404);
        }

        return new WP_REST_Response([
            'block_id' => $block_id,
            'name' => $block['name'],
            'category' => $block['category'],
            'schema' => $block['schema'],
        ], 200);
    }
}

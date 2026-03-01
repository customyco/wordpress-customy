<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}

/**
 * REST controller for reusable blocks/components.
 */
class EDS_Blocks_Controller extends EDS_REST_Controller
{

    private EDS_Block_Registry $registry;
    private EDS_Plugin $plugin;

    public function __construct(EDS_Block_Registry $registry)
    {
        $this->registry = $registry;
        $this->plugin = EDS_Plugin::instance();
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
            [
                'methods' => WP_REST_Server::DELETABLE,
                'callback' => [$this, 'delete_block'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/blocks/(?P<block_id>[a-z0-9\-_]+)/export', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'export_block'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/blocks/import', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'import_block'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/blocks/(?P<block_id>[a-z0-9\-_]+)/schema', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_schema'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);
        // Revision History
        register_rest_route($this->namespace, '/blocks/(?P<id>[a-zA-Z0-9_-]+)/revisions/(?P<rev>[a-zA-Z0-9_-]+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$this, 'get_revision'],
            'permission_callback' => [$this, 'check_permission']
        ]);

        register_rest_route($this->namespace, '/blocks/(?P<id>[a-z0-9\-_]+)/revisions', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_revisions'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/blocks/(?P<id>[a-z0-9\-_]+)/revisions/(?P<rev>[a-z0-9\-_]+)/restore', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'restore_revision'],
                'permission_callback' => [$this, 'check_admin_permission'],
            ],
        ]);

        register_rest_route($this->namespace, '/blocks/(?P<block_id>[a-z0-9\-_]+)/rename-variable', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'rename_variable'],
                'permission_callback' => [$this, 'check_admin_permission'],
                'args' => [
                    'old_key' => ['required' => true, 'type' => 'string'],
                    'new_key' => ['required' => true, 'type' => 'string']
                ]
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

        // Validacion adicional contra path traversal
        if (preg_match('/\.\./', $id) || preg_match('/[\x00-\x1f]/', $id)) {
            return $this->error('eds_invalid_id', __('Invalid ID format: path traversal detected.', 'elementor-design-system'), 400);
        }

        // Validar longitud maxima
        if (strlen($id) > 100) {
            return $this->error('eds_invalid_id', __('Block ID too long. Maximum 100 characters.', 'elementor-design-system'), 400);
        }

        $blocks_dir = EDS_PATH . 'blocks/' . $id . '/';

        // Verificar que el path esta dentro del directorio esperado
        $real_base = realpath(EDS_PATH . 'blocks');
        if ($real_base !== false) {
            wp_mkdir_p($blocks_dir);
            $real_target = realpath($blocks_dir);
            if ($real_target === false || strpos($real_target, $real_base) !== 0) {
                return $this->error('eds_path_traversal', __('Directory traversal detected.', 'elementor-design-system'), 400);
            }
        } else {
            // Si realpath falla, crear directorio de todas formas
            if (!wp_mkdir_p($blocks_dir)) {
                return $this->error('eds_create_dir_fail', __('Could not create block directory.', 'elementor-design-system'), 500);
            }
        }

        $content_type = $request->get_param('content_type') ?? 'json';
        $meta = [
            'name' => sanitize_text_field($request->get_param('name')),
            'description' => sanitize_textarea_field($request->get_param('description') ?? ''),
            'category' => sanitize_key($request->get_param('category') ?? 'general'),
            'icon' => sanitize_text_field($request->get_param('icon') ?? '🧩'),
            'version' => '1.0.0',
            'tags' => array_map('sanitize_text_field', (array) ($request->get_param('tags') ?? [])),
            'schema' => $request->get_param('schema') ?? [],
            'content' => $this->sanitize_content($request->get_param('content') ?? '', $content_type),
            'content_mobile' => $this->sanitize_content($request->get_param('content_mobile') ?? '', $content_type),
            'content_type' => $content_type,
        ];

        // ── SAVE REVISION BACKUP BEFORE OVERWRITING ─────────────────────────
        if (file_exists($blocks_dir . 'block.json')) {
            $existing = json_decode(file_get_contents($blocks_dir . 'block.json'), true);
            if ($existing) {
                // Ignore the snapshot if nothing actually changed
                $hash_old = md5(json_encode($existing));
                $hash_new = md5(json_encode($meta));
                if ($hash_old !== $hash_new) {
                    $this->plugin->revisions->save_revision('blocks', $id, $existing);
                }
            }
        }

        // Clean up old files if they exist because now everything is in block.json
        if (file_exists($blocks_dir . 'block.html'))
            unlink($blocks_dir . 'block.html');
        if (file_exists($blocks_dir . 'block-elementor.json'))
            unlink($blocks_dir . 'block-elementor.json');

        $block_path = $blocks_dir . 'block.json';
        $written = file_put_contents($block_path, wp_json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if ($written === false) {
            return $this->error('eds_write_fail', __('Could not write block.json.', 'elementor-design-system'), 500);
        }

        // Establecer permisos correctos (644 - lectura/escritura para owner, lectura para demas)
        @chmod($block_path, 0644);

        // ── Auto-propagate to all pages using this component ─────────────────
        $propagation = $this->propagate_block_update($id);

        // ── Cloud Sync Multisite ─────────────────────────────────────────────
        $this->push_to_remotes($id);

        return new WP_REST_Response([
            'id' => $id,
            'name' => $meta['name'],
            'message' => __('Block saved successfully.', 'elementor-design-system'),
            'pages_updated' => $propagation['count'],
            'propagation_debug' => $propagation['debug'],
        ], 200);
    }

    /**
     * When a block/component is updated, find all templates that reference it
     * and regenerate all pages created from those templates.
     *
     * @return array{count: int, debug: string[]} Number of pages updated + debug log
     */
    private function propagate_block_update(string $block_id): array
    {
        $debug = [];
        $plugin = EDS_Plugin::instance();

        // ── CRITICAL: Reload registries so we read the freshly saved data ────
        $plugin->blocks->reload();
        $plugin->templates->reload();

        $block = $plugin->blocks->get_block($block_id);
        $block_name = $block ? ($block['name'] ?? '') : '';
        $debug[] = "Block '{$block_id}' loaded, name='{$block_name}'";

        $templates = $plugin->templates->get_templates();
        $debug[] = 'Total templates found: ' . count($templates);

        $affected_template_ids = [];

        // 1. Find templates that use this component
        foreach ($templates as $tpl_id => $tpl) {
            $found = false;
            $tpl_block_names = [];

            if (!empty($tpl['tpl_blocks']) && is_array($tpl['tpl_blocks'])) {
                foreach ($tpl['tpl_blocks'] as $tpl_block) {
                    $html = $tpl_block['html'] ?? '';
                    $tpl_block_name = $tpl_block['name'] ?? '';
                    $tpl_block_names[] = $tpl_block_name;

                    // Match by shortcode reference
                    if (strpos($html, '[eds_component id="' . $block_id . '"]') !== false) {
                        $debug[] = "TPL '{$tpl_id}': MATCH by shortcode in block '{$tpl_block_name}'";
                        $found = true;
                        break;
                    }

                    // Match by block name
                    if (!empty($block_name) && !empty($tpl_block_name)) {
                        $norm_tpl = strtolower(preg_replace('/[\s_\-]+/', '', $tpl_block_name));
                        $norm_blk = strtolower(preg_replace('/[\s_\-]+/', '', $block_name));
                        if ($norm_tpl === $norm_blk) {
                            $debug[] = "TPL '{$tpl_id}': MATCH by name '{$tpl_block_name}'≈'{$block_name}'";
                            $found = true;
                            break;
                        }
                    }
                }
            }

            if (!$found && !empty($tpl['content'])) {
                if (strpos($tpl['content'], '[eds_component id="' . $block_id . '"]') !== false) {
                    $debug[] = "TPL '{$tpl_id}': MATCH in content field";
                    $found = true;
                }
            }

            if (!$found) {
                $debug[] = "TPL '{$tpl_id}': NO match. Block names: [" . implode(', ', $tpl_block_names) . "]";
            }

            if ($found) {
                $affected_template_ids[] = $tpl_id;
            }
        }

        if (empty($affected_template_ids)) {
            $debug[] = 'No affected templates — stopping.';
            // Removed error_log for security audit item #10
            return ['count' => 0, 'debug' => $debug];
        }

        // 2. Auto-migrate any un-migrated tpl_blocks for affected templates
        foreach ($affected_template_ids as $tpl_id) {
            $tpl = $templates[$tpl_id] ?? null;
            if (!$tpl || empty($tpl['tpl_blocks']))
                continue;

            $changed = false;
            $updated_blocks = [];
            foreach ($tpl['tpl_blocks'] as $tpl_block) {
                $html = $tpl_block['html'] ?? '';
                if (strpos($html, '[eds_component') === false) {
                    $tpl_block_name = $tpl_block['name'] ?? '';
                    $norm_tpl = strtolower(preg_replace('/[\s_\-]+/', '', $tpl_block_name));
                    foreach ($plugin->blocks->get_blocks() as $b) {
                        $norm_blk = strtolower(preg_replace('/[\s_\-]+/', '', $b['name'] ?? ''));
                        if (!empty($norm_tpl) && $norm_tpl === $norm_blk) {
                            $tpl_block['html'] = '[eds_component id="' . $b['id'] . '"]';
                            $debug[] = "Migrated '{$tpl_block_name}' → [eds_component id=\"{$b['id']}\"]";
                            $changed = true;
                            break;
                        }
                    }
                }
                $updated_blocks[] = $tpl_block;
            }

            if ($changed) {
                $schema_path = $tpl['schema_path'] ?? '';
                if (file_exists($schema_path)) {
                    $schema = json_decode(file_get_contents($schema_path), true);
                    if ($schema && json_last_error() === JSON_ERROR_NONE) {
                        $schema['tpl_blocks'] = $updated_blocks;
                        $schema['content'] = implode("\n\n", array_map(fn($b) => $b['html'], $updated_blocks));
                        file_put_contents($schema_path, wp_json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                        $debug[] = "Saved migrated schema for '{$tpl_id}'";
                    }
                }
                $plugin->templates->reload();
            }
        }

        // 3. Find all pages and regenerate
        global $wpdb;
        $table = $wpdb->prefix . 'eds_pages';
        $updated = 0;

        // Check if eds_pages table exists
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'");

        foreach ($affected_template_ids as $tpl_id) {
            $page_ids_done = [];

            // Strategy A: Check eds_pages table
            if ($table_exists) {
                $pages = $wpdb->get_results(
                    $wpdb->prepare("SELECT post_id, variables FROM {$table} WHERE template_id = %s", $tpl_id),
                    ARRAY_A
                );
                $pc = is_array($pages) ? count($pages) : 0;
                $debug[] = "TPL '{$tpl_id}': {$pc} page(s) in eds_pages table";

                if (!empty($pages)) {
                    foreach ($pages as $page_row) {
                        $post_id = (int) $page_row['post_id'];
                        $page_ids_done[$post_id] = true;
                        $post = get_post($post_id);
                        if (!$post || $post->post_status === 'trash') {
                            $debug[] = "Page {$post_id}: skipped (missing/trashed)";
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
            } else {
                $debug[] = "eds_pages table does not exist, using meta fallback only";
            }

            // Strategy B: Find pages by _eds_template meta (saved by track_page)
            $meta_pages = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT p.ID FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                     WHERE pm.meta_key = '_eds_template' AND pm.meta_value = %s
                     AND p.post_status != 'trash'",
                    $tpl_id
                ),
                ARRAY_A
            );

            $mc = is_array($meta_pages) ? count($meta_pages) : 0;
            $debug[] = "TPL '{$tpl_id}': {$mc} page(s) found via _eds_template meta";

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

            // Strategy C: If STILL no pages found, scan ALL elementor_canvas pages
            // and directly re-render them with this template
            if (empty($page_ids_done)) {
                $canvas_pages = $wpdb->get_results(
                    "SELECT p.ID FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                     WHERE pm.meta_key = '_wp_page_template' AND pm.meta_value = 'elementor_canvas'
                     AND p.post_type = 'page' AND p.post_status IN ('publish', 'draft', 'private')
                     ORDER BY p.ID DESC",
                    ARRAY_A
                );

                $cc = is_array($canvas_pages) ? count($canvas_pages) : 0;
                $debug[] = "Strategy C: Found {$cc} total Elementor canvas page(s) to check";

                // Get the template data for direct re-rendering
                $tpl_data = $plugin->templates->get_templates();
                $tpl = $tpl_data[$tpl_id] ?? null;

                if ($tpl && !empty($canvas_pages)) {
                    foreach ($canvas_pages as $cp_row) {
                        $post_id = (int) $cp_row['ID'];
                        if (isset($page_ids_done[$post_id]))
                            continue;

                        try {
                            // Try to update via the creator pipeline
                            // get_page_data will now use the fallback strategy
                            $result = $plugin->creator->update($post_id, []);
                            if (!is_wp_error($result)) {
                                $updated++;
                                $page_ids_done[$post_id] = true;
                                $debug[] = "Page {$post_id}: UPDATED OK ✓ (from canvas scan)";
                            } else {
                                // Not an EDS page or different template — skip silently
                                $err = $result->get_error_code();
                                if ($err !== 'eds_page_not_found') {
                                    $debug[] = "Page {$post_id}: WP_Error: " . $result->get_error_message();
                                }
                            }
                        } catch (\Throwable $e) {
                            $debug[] = "Page {$post_id}: EXCEPTION: " . $e->getMessage();
                        }
                    }
                }
            }
        }

        $debug[] = "Done. Updated {$updated} page(s).";
        // Removed error_log for security audit item #10
        return ['count' => $updated, 'debug' => $debug];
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

    /** DELETE /eds/v1/blocks/{id} */
    public function delete_block(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('block_id'));
        if (empty($id)) {
            return $this->error('eds_invalid_id', __('Block ID is required.', 'elementor-design-system'), 400);
        }

        // Must not allow path traversal
        if (strpos($id, '.') !== false || strpos($id, '/') !== false || strpos($id, '\\') !== false) {
            return $this->error('eds_invalid_id', __('Invalid ID format.', 'elementor-design-system'), 400);
        }

        $block_dir = EDS_PATH . 'blocks/' . $id;

        if (!is_dir($block_dir)) {
            return $this->error('eds_block_not_found', __('Block not found.', 'elementor-design-system'), 404);
        }

        $deleted = $this->delete_directory($block_dir);

        if (!$deleted) {
            return $this->error('eds_delete_failed', __('Could not delete block directory.', 'elementor-design-system'), 500);
        }

        return new WP_REST_Response(['deleted' => true, 'id' => $id], 200);
    }

    private function delete_directory(string $dir): bool
    {
        if (!file_exists($dir))
            return true;
        if (!is_dir($dir))
            return unlink($dir);
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..')
                continue;
            if (!$this->delete_directory($dir . DIRECTORY_SEPARATOR . $item))
                return false;
        }
        return rmdir($dir);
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

        // Always sanitize HTML content
        return wp_kses_post($content);
    }

    /** GET /eds/v1/blocks/{id}/export */
    public function export_block(WP_REST_Request $request)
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

        if (empty($this->plugin)) {
            $this->plugin = EDS_Plugin::instance();
        }

        $export_data = [
            'export_type' => 'eds_block',
            'version' => '1.0.0',
            'data' => [
                'id' => $block_id,
                'name' => $block['name'],
                'description' => $block['description'] ?? '',
                'category' => $block['category'] ?? 'general',
                'icon' => $block['icon'] ?? '🧩',
                'schema' => $block['schema'] ?? [],
                'tags' => $block['tags'] ?? [],
                'content' => $content,
                'content_mobile' => $block['content_mobile'] ?? '',
                'content_type' => $content_type,
            ],
            '_revisions' => $this->plugin->revisions->get_raw_revisions('blocks', $block_id)
        ];

        // Format and serve as JSON download natively
        $filename = 'eds-block-' . $block_id . '-' . gmdate('Y-m-d') . '.json';

        $response = new WP_REST_Response($export_data, 200);
        $response->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
        $response->header('Content-Type', 'application/json; charset=' . get_option('blog_charset'));

        return $response;
    }

    public function rename_variable(WP_REST_Request $request)
    {
        $block_id = sanitize_key($request->get_param('block_id'));
        $old_key = sanitize_text_field($request->get_param('old_key'));
        $new_key = sanitize_text_field($request->get_param('new_key'));

        if (empty($old_key) || empty($new_key)) {
            return $this->error('eds_missing_keys', __('Both old_key and new_key are required.', 'elementor-design-system'), 400);
        }

        if (empty($this->plugin)) {
            $this->plugin = EDS_Plugin::instance();
        }

        // 1. Force reload registries
        $this->plugin->blocks->reload();
        $this->plugin->templates->reload();
        $this->plugin->pages->reload();

        $block = $this->plugin->blocks->get_block($block_id);
        if (!$block) {
            return $this->error('eds_block_not_found', __('Block not found.', 'elementor-design-system'), 404);
        }

        $pages_updated = 0;
        $pages = $this->plugin->pages->get_pages();

        // 2. Iterate through all pages
        foreach ($pages as $page_id => $page) {
            $needs_save = false;

            // Check if this page has variable data
            if (!empty($page['fields']) && is_array($page['fields'])) {
                // The fields array has keys like 'base.btn_text' or 'b2_hero.title'
                $updated_fields = [];

                foreach ($page['fields'] as $key => $value) {
                    // Check if the old_key exists either exactly or as a suffix (e.g. b1.old_key)
                    if ($key === $old_key || preg_match('/\.(' . preg_quote($old_key, '/') . ')$/', $key)) {
                        $new_full_key = preg_replace('/\.(' . preg_quote($old_key, '/') . ')$/', '.' . $new_key, $key);
                        if ($key === $old_key) {
                            $new_full_key = $new_key;
                        }
                        $updated_fields[$new_full_key] = $value;
                        $needs_save = true;
                    } else {
                        $updated_fields[$key] = $value;
                    }
                }

                if ($needs_save) {
                    $page['fields'] = $updated_fields;
                    // Save revision before modifying
                    $this->plugin->revisions->save_revision('pages', $page_id, $this->plugin->pages->get_page($page_id));

                    // Direct rewrite to JSON
                    $pages_dir = WP_CONTENT_DIR . '/eds-data/pages/' . $page_id . '/';
                    file_put_contents($pages_dir . 'page.json', wp_json_encode($page, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                    $pages_updated++;
                }
            }
        }

        return new WP_REST_Response([
            'message' => sprintf(__('Migrated variable from "%s" to "%s".', 'elementor-design-system'), $old_key, $new_key),
            'pages_updated' => $pages_updated
        ], 200);
    }

    /**
     * Pushes a block update asynchronously to all configured remote environments.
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

        $block = $this->registry->get_block($id);
        if (!$block)
            return;

        $payload = [
            'export_type' => 'eds_block',
            'data' => $block
        ];
        $body = wp_json_encode($payload);

        foreach ($envs as $env) {
            $url = rtrim($env['url'], '/') . '/blocks/import';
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

    /** POST /eds/v1/blocks/import */
    public function import_block(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $params = $request->get_json_params();

        if (empty($params['export_type']) || $params['export_type'] !== 'eds_block' || empty($params['data'])) {
            return $this->error('eds_invalid_import', __('Invalid block export file.', 'elementor-design-system'), 400);
        }

        $incoming = $params['data'];

        // Ensure ID is passed and valid
        $id = sanitize_key($incoming['id'] ?? '');
        if (empty($id)) {
            // Using wp_generate_password for cryptographic randomness instead of uniqid (audit item #13)
            $id = sanitize_key('block_' . wp_generate_password(16, false, false));
        }

        // Create a mock request to pass to save_block which handles the rest securely
        $mock_request = new WP_REST_Request('POST', '/eds/v1/blocks');
        $mock_request->set_param('block_id', $id);
        $mock_request->set_param('name', sanitize_text_field($incoming['name'] ?? __('Imported Block', 'elementor-design-system')));
        $mock_request->set_param('description', sanitize_textarea_field($incoming['description'] ?? ''));
        $mock_request->set_param('category', sanitize_key($incoming['category'] ?? 'general'));
        $mock_request->set_param('icon', sanitize_text_field($incoming['icon'] ?? '🧩'));

        // Validate Schema Dictionary (Reused from standard flow)
        $mock_request->set_param('schema', $incoming['schema'] ?? []);

        // Tags array
        $mock_request->set_param('tags', array_map('sanitize_text_field', (array) ($incoming['tags'] ?? [])));

        $content_type = sanitize_key($incoming['content_type'] ?? 'json');
        $mock_request->set_param('content_type', $content_type);

        // Explicitly sanitize before injecting to mock_request so save_block is fully protected
        $mock_request->set_param('content', $this->sanitize_content($incoming['content'] ?? '', $content_type));
        $mock_request->set_param('content_mobile', $this->sanitize_content($incoming['content_mobile'] ?? '', $content_type));

        $response = $this->save_block($mock_request);

        // If import succeeded, transplant the historical timeline
        if (!is_wp_error($response) && !empty($params['_revisions']) && is_array($params['_revisions'])) {
            $this->plugin->revisions->restore_raw_revisions('blocks', $id, $params['_revisions']);
        }

        return $response;
    }

    /** GET /eds/v1/blocks/{id}/revisions */
    public function get_revisions(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('id'));
        $revisions = $this->plugin->revisions->get_revisions('blocks', $id);
        return new WP_REST_Response(['revisions' => $revisions], 200);
    }

    /** GET /eds/v1/blocks/{id}/revisions/{rev} */
    public function get_revision(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('id'));
        $rev = sanitize_text_field($request->get_param('rev'));

        $data = $this->plugin->revisions->get_revision('blocks', $id, $rev);
        if (is_wp_error($data)) {
            return $this->error($data->get_error_code(), $data->get_error_message(), 404);
        }

        return new WP_REST_Response($data, 200);
    }

    /** POST /eds/v1/blocks/{id}/revisions/{rev}/restore */
    public function restore_revision(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = sanitize_key($request->get_param('id'));
        $rev_id = sanitize_text_field($request->get_param('rev'));

        $data = $this->plugin->revisions->get_revision('blocks', $id, $rev_id);
        if (is_wp_error($data)) {
            return $data; // Return the exact error (e.g. eds_revision_not_found)
        }

        // Force the ID to match the endpoint target just for absolute safety
        $data['id'] = $id;

        // Wrap the payload in our standard import structure
        $payload = [
            'export_type' => 'eds_block',
            'data' => $data
        ];

        // Dispatch a mock request to the standard import endpoint
        $mock_request = new WP_REST_Request('POST', '/eds/v1/blocks/import');
        $mock_request->set_header('Content-Type', 'application/json');
        $mock_request->set_body(json_encode($payload));

        return $this->import_block($mock_request);
    }
}

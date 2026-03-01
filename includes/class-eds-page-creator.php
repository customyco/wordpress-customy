<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Orchestrates the full 10-step pipeline for creating/updating Elementor pages.
 */
class EDS_Page_Creator
{

    private EDS_Template_Registry $registry;
    private EDS_Schema_Validator $validator;
    private EDS_Variable_Engine $variables;
    private EDS_Conditional_Engine $conditionals;
    private EDS_Media_Handler $media;
    private EDS_Style_Injector $styles;

    /** Meta key to identify EDS-created pages */
    const EDS_META_KEY = '_eds_template';

    public function __construct(
        EDS_Template_Registry $registry,
        EDS_Schema_Validator $validator,
        EDS_Variable_Engine $variables,
        EDS_Conditional_Engine $conditionals,
        EDS_Media_Handler $media,
        EDS_Style_Injector $styles
    ) {
        $this->registry = $registry;
        $this->validator = $validator;
        $this->variables = $variables;
        $this->conditionals = $conditionals;
        $this->media = $media;
        $this->styles = $styles;
    }

    /**
     * Create a new WordPress page using a template + variables.
     *
     * @param string $template_id   Template identifier
     * @param array  $variables     Variable values keyed by schema path
     * @param array  $options       page_title, page_slug, status, etc.
     * @return array|WP_Error       Array with page_id, page_url, edit_url, etc.
     */
    public function create(string $template_id, array $variables, array $options = []): array|WP_Error
    {
        // ── Step 1: Validate schema ──────────────────────────────────────────
        $template = $this->registry->get_template($template_id);
        $block = null;
        $schema = [];
        if ($template) {
            $schema = apply_filters('eds_template_schema', $template['schema']['variables'] ?? [], $template_id);
        } else {
            // Check if it's a component/block instead
            $block_registry = EDS_Plugin::instance()->blocks;
            $block = $block_registry->get_block($template_id);
            if ($block) {
                $schema = apply_filters('eds_block_schema', $block['schema'] ?? [], $template_id);
            } else {
                return new WP_Error(
                    'eds_template_not_found',
                    sprintf(__('Template/Component "%s" not found.', 'elementor-design-system'), $template_id),
                    ['status' => 404]
                );
            }
        }

        $variables = apply_filters('eds_variables_before_process', $variables, $template_id);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            // Removed error_log for security audit item #10 (Sensitive Info in Logs)
        }

        $validation = $this->validator->validate($variables, $schema);
        if (is_wp_error($validation)) {
            return $validation;
        }

        // ── Step 2: Apply defaults ───────────────────────────────────────────
        $variables = $this->validator->apply_defaults($variables, $schema);

        // ── Step 3: Process media ────────────────────────────────────────────
        $variables = $this->process_media_variables($variables, $schema);

        // ── Step 4: Load template content ──────────────────────────
        $template_data = null;
        if ($template) {
            $template_data = $this->registry->get_template_json($template_id);
        } else if ($block) {
            $block_registry = EDS_Plugin::instance()->blocks;
            $template_data = $block_registry->get_block_json($template_id);
        }

        if (!$template_data) {
            return new WP_Error(
                'eds_template_load_error',
                __('Could not load template or block data.', 'elementor-design-system'),
                ['status' => 500]
            );
        }

        // ── Step 5: Evaluate conditions ──────────────────────────────────────
        $template_data = $this->conditionals->evaluate($template_data, $variables);

        // ── Step 6 & 7: Process variables + repeaters ────────────────────────
        $template_data = $this->variables->process($template_data, $variables);

        // ── Step 8: Inject styles ────────────────────────────────────────────
        $template_data = $this->styles->inject($template_data, $variables);
        $template_data = apply_filters('eds_elementor_data_before_save', $template_data, 0, $template_id);

        // ── Step 9: Create WordPress post ────────────────────────────────────
        $post_args = [
            'post_title' => sanitize_text_field($options['page_title'] ?? __('New Page', 'elementor-design-system')),
            'post_status' => in_array($options['status'] ?? 'draft', ['publish', 'draft', 'private', 'pending'], true)
                ? $options['status']
                : 'draft',
            'post_type' => 'page',
            'post_name' => sanitize_title($options['page_slug'] ?? ''),
        ];

        $post_id = wp_insert_post($post_args, true);
        if (is_wp_error($post_id)) {
            return $post_id;
        }

        // ── Set Elementor meta ────────────────────────────────────────────────
        $this->save_elementor_meta($post_id, $template_data);

        // ── Track this page as EDS-created ───────────────────────────────────
        $this->track_page($post_id, $template_id, $variables);

        // ── Step 10: Trigger CSS regeneration ────────────────────────────────
        $this->styles->clear_css_cache($post_id);

        do_action('eds_page_created', $post_id, $template_id, $variables);

        return $this->build_response($post_id, $template_id, $variables);
    }

    /**
     * Update an existing EDS page.
     * Merges new variables with stored variables and regenerates.
     *
     * @param int    $post_id       Target page ID
     * @param array  $new_variables Variables to update (partial update supported)
     * @return array|WP_Error
     */
    public function update(int $post_id, array $new_variables): array|WP_Error
    {
        $page_data = $this->get_page_data($post_id);
        if (!$page_data) {
            return new WP_Error(
                'eds_page_not_found',
                __('Page not found or not created with EDS.', 'elementor-design-system'),
                ['status' => 404]
            );
        }

        $template_id = $page_data['template_id'];
        $old_variables = $page_data['variables'];

        // Deep merge: new variables override old
        $merged = $this->deep_merge($old_variables, $new_variables);

        // Track which paths were changed
        $updated_paths = $this->get_changed_paths($old_variables, $new_variables);

        // Re-run the full pipeline with merged variables
        $template = $this->registry->get_template($template_id);
        $block = null;
        $schema = [];
        if ($template) {
            $schema = apply_filters('eds_template_schema', $template['schema']['variables'] ?? [], $template_id);
        } else {
            $block_registry = EDS_Plugin::instance()->blocks;
            $block = $block_registry->get_block($template_id);
            if ($block) {
                $schema = apply_filters('eds_block_schema', $block['schema'] ?? [], $template_id);
            } else {
                return new WP_Error('eds_template_not_found', __('Template/Component not found.', 'elementor-design-system'), ['status' => 404]);
            }
        }
        $merged = apply_filters('eds_variables_before_process', $merged, $template_id);

        $validation = $this->validator->validate($merged, $schema);
        if (is_wp_error($validation)) {
            return $validation;
        }

        $merged = $this->validator->apply_defaults($merged, $schema);
        $merged = $this->process_media_variables($merged, $schema);

        $template_data = null;
        if ($template) {
            $template_data = $this->registry->get_template_json($template_id);
        } else if ($block) {
            $block_registry = EDS_Plugin::instance()->blocks;
            $template_data = $block_registry->get_block_json($template_id);
        }

        $template_data = $this->conditionals->evaluate($template_data, $merged);
        $template_data = $this->variables->process($template_data, $merged);
        $template_data = $this->styles->inject($template_data, $merged);
        $template_data = apply_filters('eds_elementor_data_before_save', $template_data, $post_id, $template_id);

        $this->save_elementor_meta($post_id, $template_data);
        $this->track_page($post_id, $template_id, $merged);
        $this->styles->clear_css_cache($post_id);

        do_action('eds_page_updated', $post_id, $updated_paths);

        return [
            'page_id' => $post_id,
            'updated_variables' => $updated_paths,
            'status' => get_post_status($post_id),
        ];
    }

    /**
     * Get tracking data for an EDS page.
     * First checks eds_pages table, then falls back to _elementor_data content.
     */
    public function get_page_data(int $post_id): ?array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'eds_pages';

        // Strategy 1: Check eds_pages table
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'");
        if ($table_exists) {
            $row = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$table} WHERE post_id = %d", $post_id),
                ARRAY_A
            );
            if ($row) {
                $row['variables'] = json_decode($row['variables'], true) ?? [];
                return $row;
            }
        }

        // Strategy 2: Parse _elementor_data to find template/component ID
        $elementor_data = get_post_meta($post_id, '_elementor_data', true);
        if (!empty($elementor_data)) {
            // Look for [eds_component id="..."] shortcodes in the data
            if (preg_match_all('/\[eds_component id="([^"]+)"\]/', $elementor_data, $matches)) {
                // Found component references — use the first template that contains these
                $templates = $this->registry->get_templates();
                foreach ($templates as $tpl_id => $tpl) {
                    if (!empty($tpl['tpl_blocks']) && is_array($tpl['tpl_blocks'])) {
                        foreach ($tpl['tpl_blocks'] as $tpl_block) {
                            $html = $tpl_block['html'] ?? '';
                            foreach ($matches[1] as $comp_id) {
                                if (strpos($html, '[eds_component id="' . $comp_id . '"]') !== false) {
                                    // This template contains this component — this page was likely created from it
                                    return [
                                        'post_id' => $post_id,
                                        'template_id' => (string) $tpl_id,
                                        'variables' => [],
                                        'source' => 'elementor_data_fallback',
                                    ];
                                }
                            }
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Duplicate an EDS page.
     */
    public function duplicate(int $post_id, array $override_vars = [], array $options = []): array|WP_Error
    {
        $page_data = $this->get_page_data($post_id);
        if (!$page_data) {
            return new WP_Error('eds_page_not_found', __('Page not found or not an EDS page.', 'elementor-design-system'), ['status' => 404]);
        }

        $post = get_post($post_id);
        $merged = $this->deep_merge($page_data['variables'], $override_vars);

        $new_options = array_merge([
            'page_title' => ($options['title'] ?? $post->post_title) . ' (Copy)',
            'status' => 'draft',
        ], $options);

        return $this->create($page_data['template_id'], $merged, $new_options);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function save_elementor_meta(int $post_id, array $template_data): void
    {
        $json = wp_slash(wp_json_encode($template_data));

        update_post_meta($post_id, '_elementor_data', $json);
        update_post_meta($post_id, '_elementor_edit_mode', 'builder');
        update_post_meta($post_id, '_elementor_template_type', 'page');
        update_post_meta($post_id, '_elementor_version', ELEMENTOR_VERSION ?? '3.0.0');
        update_post_meta($post_id, '_wp_page_template', 'elementor_canvas');
    }

    private function track_page(int $post_id, string $template_id, array $variables): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'eds_pages';
        $wpdb->replace($table, [
            'post_id' => $post_id,
            'template_id' => $template_id,
            'variables' => wp_json_encode($variables),
            'updated_at' => current_time('mysql'),
        ]);
        // Also save as post meta for fallback page discovery
        update_post_meta($post_id, '_eds_template', $template_id);
        update_post_meta($post_id, '_eds_variables', wp_json_encode($variables));
    }

    private function build_response(int $post_id, string $template_id, array $variables): array
    {
        return [
            'page_id' => $post_id,
            'page_url' => get_permalink($post_id),
            'edit_url' => admin_url("post.php?post={$post_id}&action=elementor"),
            'status' => get_post_status($post_id),
            'template_used' => $template_id,
            'variables_applied' => count($variables, COUNT_RECURSIVE),
            'warnings' => [],
        ];
    }

    /**
     * Recursively process image variables in the variable tree.
     */
    private function process_media_variables(array $variables, array $schema): array
    {
        foreach ($schema as $key => $definition) {
            $type = $definition['type'] ?? 'text';

            if ($type === 'image' && isset($variables[$key]) && !empty($variables[$key])) {
                $result = $this->media->process_image_variable($variables[$key]);
                if (!is_wp_error($result)) {
                    $variables[$key] = $result['url']; // Use URL for template replacement
                }
                continue;
            }

            if ($type === 'group' && isset($definition['children']) && is_array($variables[$key] ?? null)) {
                $variables[$key] = $this->process_media_variables($variables[$key], $definition['children']);
                continue;
            }

            if ($type === 'repeater' && isset($definition['item_schema']) && is_array($variables[$key] ?? null)) {
                foreach ($variables[$key] as $i => $item) {
                    if (is_array($item)) {
                        $variables[$key][$i] = $this->process_media_variables($item, $definition['item_schema']);
                    }
                }
            }
        }
        return $variables;
    }

    private function deep_merge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if (is_array($value) && is_array($base[$key] ?? null)) {
                $base[$key] = $this->deep_merge($base[$key], $value);
            } else {
                $base[$key] = $value;
            }
        }
        return $base;
    }

    private function get_changed_paths(array $old, array $new, string $prefix = ''): array
    {
        $paths = [];
        foreach ($new as $key => $value) {
            $path = $prefix ? "{$prefix}.{$key}" : $key;
            if (is_array($value) && is_array($old[$key] ?? null)) {
                $paths = array_merge($paths, $this->get_changed_paths($old[$key], $value, $path));
            } elseif (($old[$key] ?? null) !== $value) {
                $paths[] = $path;
            }
        }
        return $paths;
    }
}

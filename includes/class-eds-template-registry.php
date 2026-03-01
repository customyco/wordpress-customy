<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Scans /templates/ directory and manages all available EDS templates.
 */
class EDS_Template_Registry
{

    private array $templates = [];
    private bool $loaded = false;

    public function __construct()
    {
        $this->load_templates();
    }

    /**
     * Force-reload all templates from disk (invalidates in-memory cache).
     */
    public function reload(): void
    {
        $this->templates = [];
        $this->loaded = false;
        $this->load_templates();
    }

    /**
     * Scan the templates directory and load all available templates.
     */
    private function load_templates(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;

        $templates_dir = EDS_TEMPLATES_PATH;
        clearstatcache();
        if (!is_dir($templates_dir)) {
            return;
        }

        $dirs = glob($templates_dir . '*', GLOB_ONLYDIR);
        foreach ($dirs as $dir) {
            $template_id = basename($dir);
            $template_json = $dir . '/template.json';
            $schema_json = $dir . '/schema.json';
            $html_file = $dir . '/template.html';

            if (!file_exists($schema_json)) {
                continue;
            }

            $schema = json_decode(file_get_contents($schema_json), true);
            if (!$schema || json_last_error() !== JSON_ERROR_NONE) {
                continue;
            }

            $preview_url = '';
            if (file_exists($dir . '/preview.png')) {
                $preview_url = EDS_URL . 'templates/' . $template_id . '/preview.png';
            } elseif (file_exists($dir . '/preview.jpg')) {
                $preview_url = EDS_URL . 'templates/' . $template_id . '/preview.jpg';
            }

            $this->templates[$template_id] = [
                'id' => $template_id,
                'name' => $schema['template_name'] ?? $template_id,
                'description' => $schema['description'] ?? '',
                'version' => $schema['version'] ?? '1.0.0',
                'preview_url' => $preview_url,
                'content' => $schema['content'] ?? '',
                'content_type' => $schema['content_type'] ?? 'json',
                'tpl_blocks' => $schema['tpl_blocks'] ?? [],
                'template_path' => $template_json,
                'html_path' => $html_file,
                'schema_path' => $schema_json,
                'schema' => $schema,
                'variable_count' => $this->count_variables($schema['variables'] ?? []),
                'sections' => array_keys($schema['variables'] ?? []),
            ];
        }

        // Allow external plugins/themes to register their own templates
        do_action('eds_register_templates', $this);
    }

    /**
     * Get all registered templates.
     */
    public function get_templates(): array
    {
        return array_values($this->templates);
    }

    /**
     * Get a specific template by ID.
     * Returns array with keys: id, name, schema, template_path, etc.
     */
    public function get_template(string $template_id): ?array
    {
        return $this->templates[$template_id] ?? null;
    }

    /**
     * Load and return the raw Elementor JSON for a template.
     * Dynamically resolves [eds_component id="..."] shortcodes in tpl_blocks
     * so that the latest component HTML is always used.
     */
    public function get_template_json(string $template_id): ?array
    {
        $template = $this->get_template($template_id);
        if (!$template) {
            return null;
        }

        // ── Dynamic tpl_blocks resolution ────────────────────────────────────
        // If the template has tpl_blocks, rebuild content from them dynamically
        // so component references always fetch the latest HTML.
        if (!empty($template['tpl_blocks']) && is_array($template['tpl_blocks'])) {
            $combined_html = '';
            foreach ($template['tpl_blocks'] as $block) {
                $html = $block['html'] ?? '';
                $html = $this->resolve_component_refs($html);
                $combined_html .= $html . "\n";
            }
            return $this->wrap_html_in_elementor(trim($combined_html));
        }

        if (isset($template['content_type']) && $template['content_type'] === 'html' && !empty($template['content'])) {
            $content = $this->resolve_component_refs($template['content']);
            return $this->wrap_html_in_elementor($content);
        }

        if (isset($template['content_type']) && $template['content_type'] === 'json' && !empty($template['content'])) {
            $json = json_decode($template['content'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $json;
            }
        }

        if (file_exists($template['template_path'])) {
            $content = file_get_contents($template['template_path']);
            if ($content !== false) {
                $json = json_decode($content, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return $json;
                }
            }
        }

        if (file_exists($template['html_path'])) {
            $html = file_get_contents($template['html_path']);
            if ($html !== false) {
                $html = $this->resolve_component_refs($html);
                return $this->wrap_html_in_elementor($html);
            }
        }

        return null;
    }

    /**
     * Resolve [eds_component id="..."] references in HTML by fetching
     * the latest component content from EDS_Block_Registry.
     */
    public function resolve_component_refs(string $html): string
    {
        // Match [eds_component id="some-id"] patterns
        if (preg_match_all('/\[eds_component\s+id=["\']([a-z0-9\-_]+)["\']\s*\]/', $html, $matches, PREG_SET_ORDER)) {
            $blocks = EDS_Plugin::instance()->blocks;
            foreach ($matches as $match) {
                $shortcode = $match[0];
                $block_id = $match[1];
                $block = $blocks->get_block($block_id);
                if ($block) {
                    $block_html = $block['content'] ?? '';
                    if (empty($block_html) && !empty($block['html_path']) && file_exists($block['html_path'])) {
                        $block_html = file_get_contents($block['html_path']);
                    }
                    $html = str_replace($shortcode, $block_html, $html);
                }
            }
        }
        return $html;
    }

    /**
     * Wrap raw HTML into a basic Elementor structure.
     * Runs apply_html_fixes() before saving so transforms are applied at save time.
     */
    private function wrap_html_in_elementor(string $html): array
    {
        $html = $this->apply_html_fixes($html);

        return [
            [
                'id' => substr(md5(wp_generate_password(24, false, false)), 0, 7),
                'elType' => 'section',
                'isInner' => false,
                'settings' => [
                    'layout' => 'full_width',
                    'content_width' => 'full',
                    'gap' => 'no',
                ],
                'elements' => [
                    [
                        'id' => substr(md5(wp_generate_password(24, false, false)), 0, 7),
                        'elType' => 'column',
                        'settings' => ['_column_size' => 100],
                        'elements' => [
                            [
                                'id' => substr(md5(wp_generate_password(24, false, false)), 0, 7),
                                'elType' => 'widget',
                                'settings' => ['html' => $html],
                                'elements' => [],
                                'widgetType' => 'html',
                            ],
                        ],
                        'isInner' => false,
                    ],
                ],
                'isInner' => false,
            ],
        ];
    }

    /**
     * Central pipeline for ALL HTML fixes applied to EDS html widget content.
     *
     * Called at SAVE time (wrap_html_in_elementor) AND at RENDER time
     * (via the elementor/widget/render_content filter in EDS_Plugin).
     * Calling it at render time means ALL existing pages benefit automatically
     * without needing to be recreated or updated in the DB.
     *
     * Add any future HTML transforms here — they will apply everywhere.
     */
    public function apply_html_fixes(string $html): string
    {
        // 1. Strip old burned-in scripts to prevent duplicates or obsolete settings
        $html = preg_replace('/<!-- Google Tag Manager -->.*?<!-- End Google Tag Manager -->/is', '', $html);
        $html = preg_replace('/<!-- Google Tag Manager \(noscript\) -->.*?<!-- End Google Tag Manager \(noscript\) -->/is', '', $html);
        $html = preg_replace('/<!-- Meta Pixel Code -->.*?<!-- End Meta Pixel Code -->/is', '', $html);
        $html = preg_replace('/<!-- Segment -->.*?<!-- End Segment -->/is', '', $html);
        $html = preg_replace('/<!-- EDS Custom Script -->.*?<!-- End EDS Custom Script -->/is', '', $html);
        $html = preg_replace('/<!-- EDS Event Tracker -->.*?<\/script>/is', '', $html);
        $html = preg_replace('/<!-- EDS UTM Tracker -->.*?<\/script>/is', '', $html);

        // 2. Inject Google Fonts (Montserrat, etc.) detected in inline styles
        $html = $this->inject_google_fonts($html);

        // 3. Re-inject display:flex on flex containers (WP kses strips it from DB)
        $html = $this->fix_flex_display($html);

        return $html;
    }

    /**
     * Scan inline style attributes and inject display:flex on any element that
     * uses flex properties but is missing an explicit display: declaration.
     */
    private function fix_flex_display(string $html): string
    {
        return preg_replace_callback(
            '/style\s*=\s*(["\'])(.*?)\1/is',
            function (array $m): string {
                $quote = $m[1];
                $style = $m[2];
                $has_flex_props = preg_match(
                    '/\b(gap|flex-wrap|flex-direction|justify-content|align-items|align-self|align-content)\s*:/i',
                    $style
                );
                $has_display = preg_match('/\bdisplay\s*:/i', $style);
                if ($has_flex_props && !$has_display) {
                    $style = 'display:flex;' . ltrim($style, ';');
                }
                return 'style=' . $quote . $style . $quote;
            },
            $html
        );
    }



    /**
     * Detect Google Fonts used in inline styles and inject the Google Fonts link tag.
     * Skips system fonts. Supports weights 300–800 + italic.
     */
    public function inject_google_fonts(string $html): string
    {
        if (strpos($html, 'fonts.googleapis.com/css2') !== false) {
            return $html;
        }

        preg_match_all('/font-family:\s*[\'"]?([a-zA-Z0-9\s\-]+)[\'"]?/i', $html, $matches);
        if (empty($matches[1])) {
            return $html;
        }

        $system_fonts = [
            'sans-serif',
            'serif',
            'monospace',
            'cursive',
            'fantasy',
            'system-ui',
            'inherit',
            'initial',
            'Arial',
            'Helvetica',
            'Times New Roman',
            'Courier New',
            'Verdana',
            'Georgia',
            'Palatino',
            'Garamond',
            'Bookman',
            'Comic Sans MS',
            'Trebuchet MS',
            'Arial Black',
            'Impact',
        ];

        $fonts = array_unique($matches[1]);
        $google_fonts = [];
        foreach ($fonts as $font) {
            $font_name = trim($font);
            if (in_array(strtolower($font_name), array_map('strtolower', $system_fonts), true)) {
                continue;
            }
            $google_fonts[] = 'family=' . urlencode($font_name) . ':ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400;1,700';
        }

        if (empty($google_fonts)) {
            return $html;
        }

        $fonts_url = 'https://fonts.googleapis.com/css2?' . implode('&', $google_fonts) . '&display=swap';
        $link_tag = '<link href="' . esc_url($fonts_url) . '" rel="stylesheet">' . "\n";

        return $link_tag . $html;
    }

    /**
     * Get schema for a template.
     */
    public function get_schema(string $template_id): ?array
    {
        $template = $this->get_template($template_id);
        return $template['schema'] ?? null;
    }


    /**
     * Register an external template (from another plugin or theme).
     */
    public function register_external(string $id, string $path): void
    {
        $template_json = rtrim($path, '/') . '/template.json';
        $schema_json = rtrim($path, '/') . '/schema.json';

        if (!file_exists($template_json) || !file_exists($schema_json)) {
            return;
        }

        $schema = json_decode(file_get_contents($schema_json), true);
        if (!$schema) {
            return;
        }

        $this->templates[$id] = [
            'id' => $id,
            'name' => $schema['template_name'] ?? $id,
            'description' => $schema['description'] ?? '',
            'version' => $schema['version'] ?? '1.0.0',
            'preview_url' => '',
            'template_path' => $template_json,
            'schema_path' => $schema_json,
            'schema' => $schema,
            'variable_count' => $this->count_variables($schema['variables'] ?? []),
            'sections' => array_keys($schema['variables'] ?? []),
        ];
    }

    /**
     * Validate that a template exists and has valid JSON.
     */
    public function validate_template(string $template_id): bool
    {
        $template = $this->get_template($template_id);
        if (!$template) {
            return false;
        }

        $json = $this->get_template_json($template_id);
        return is_array($json);
    }

    /**
     * Count total variables in a schema (recursive for groups).
     */
    private function count_variables(array $variables, int $depth = 0): int
    {
        $count = 0;
        foreach ($variables as $var) {
            if (!is_array($var)) {
                continue;
            }
            if (isset($var['type']) && $var['type'] === 'group' && isset($var['children'])) {
                $count += $this->count_variables($var['children'], $depth + 1);
            } elseif (isset($var['type']) && $var['type'] === 'repeater' && isset($var['item_schema'])) {
                $count += $this->count_variables($var['item_schema'], $depth + 1);
            } else {
                $count++;
            }
        }
        return $count;
    }
}

<?php

if (!defined('ABSPATH')) {
    exit;
}

class EDS_Gutenberg
{

    private EDS_Block_Registry $blocks;

    public function __construct(EDS_Block_Registry $blocks)
    {
        $this->blocks = $blocks;
        add_action('init', [$this, 'register_block']);
        add_action('enqueue_block_editor_assets', [$this, 'enqueue_editor_assets']);
    }

    public function register_block(): void
    {
        // Register the server-side rendering for the block
        register_block_type('eds/component', [
            'api_version' => 3,
            'editor_script' => 'eds-gutenberg-editor-script',
            'render_callback' => [$this, 'render_block'],
            'attributes' => [
                'component_id' => [
                    'type' => 'string',
                    'default' => ''
                ],
                'variables' => [
                    'type' => 'object',
                    'default' => []
                ]
            ]
        ]);
    }

    public function enqueue_editor_assets(): void
    {
        wp_register_script(
            'eds-gutenberg-editor-script',
            plugin_dir_url(dirname(__FILE__)) . 'assets/admin/js/eds-gutenberg.js',
            ['wp-blocks', 'wp-element', 'wp-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render'],
            filemtime(plugin_dir_path(dirname(__FILE__)) . 'assets/admin/js/eds-gutenberg.js') ?: '1.0.0'
        );

        // Fetch all components to populate the dropdown in Gutenberg
        $components = array_values($this->blocks->get_blocks());

        // Localize data for the React script
        wp_localize_script('eds-gutenberg-editor-script', 'edsGutenbergData', [
            'components' => $components
        ]);
    }

    public function render_block(array $attributes): string
    {
        $id = $attributes['component_id'] ?? '';
        if (empty($id)) {
            return '<div style="padding:20px;background:#f3f4f6;text-align:center;border:1px dashed #ccc;">🚧 Por favor selecciona un Componente EDS.</div>';
        }

        $block = $this->blocks->get_block($id);
        if (!$block) {
            return "<!-- EDS Component '$id' not found -->";
        }

        $content = $block['content'] ?? '';
        if (empty($content) && file_exists($block['html_path'])) {
            $content = file_get_contents($block['html_path']);
        }

        $variables = $attributes['variables'] ?? [];

        // Find all {{variable}} tags in the component content and replace them with Gutenberg block attributes
        if (!empty($variables)) {
            preg_match_all('/\{\{([\w\.]+)\}\}/', $content, $matches);
            if (!empty($matches[1])) {
                $search = [];
                $replace = [];
                foreach (array_unique($matches[1]) as $var_path) {
                    $search[] = '{{' . $var_path . '}}';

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

                    if (is_array($val)) {
                        $replace[] = '';
                    } else {
                        $val_str = (string) $val;

                        // Integración directa con ACF para bloques de Gutenberg
                        if (str_starts_with(trim($val_str), '{{acf:') && str_ends_with(trim($val_str), '}}') && function_exists('get_field')) {
                            $acf_field = substr(trim($val_str), 6, -2);
                            $post_id = get_the_ID();
                            $acf_val = $post_id ? get_field($acf_field, $post_id) : '';

                            if (is_array($acf_val)) {
                                if (isset($acf_val['url'])) {
                                    $val_str = $acf_val['url'];
                                } else {
                                    $val_str = '';
                                }
                            } else {
                                $val_str = (string) $acf_val;
                            }
                        }

                        $replace[] = esc_html($val_str);
                    }
                }
                $content = str_replace($search, $replace, $content);
            }
        }

        return wp_kses_post($content);
    }
}

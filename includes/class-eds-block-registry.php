<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Scans /blocks/ directory and manages all available EDS reusable blocks/components.
 * Each block has: block.json (metadata + schema) + block-elementor.json (Elementor JSON).
 */
class EDS_Block_Registry
{

    private array $blocks = [];
    private bool $loaded = false;

    public function __construct()
    {
        $this->load_blocks();
    }

    /**
     * Force-reload all blocks from disk (invalidates in-memory cache).
     * Call this after writing new block data to ensure fresh content.
     */
    public function reload(): void
    {
        $this->blocks = [];
        $this->loaded = false;
        $this->load_blocks();
    }

    /**
     * Scan /blocks/ dir and load all available blocks.
     */
    private function load_blocks(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;

        $blocks_dir = EDS_PATH . 'blocks/';
        clearstatcache();
        if (!is_dir($blocks_dir)) {
            return;
        }

        $dirs = glob($blocks_dir . '*', GLOB_ONLYDIR);
        if (!$dirs) {
            return;
        }

        foreach ($dirs as $dir) {
            $block_id = basename($dir);
            $meta_file = $dir . '/block.json';
            $elmt_file = $dir . '/block-elementor.json';

            if (!file_exists($meta_file)) {
                continue;
            }

            $meta = json_decode(file_get_contents($meta_file), true);
            if (!$meta || json_last_error() !== JSON_ERROR_NONE) {
                continue;
            }

            $preview_url = '';
            if (file_exists($dir . '/preview.png')) {
                $preview_url = EDS_URL . 'blocks/' . $block_id . '/preview.png';
            } elseif (file_exists($dir . '/preview.jpg')) {
                $preview_url = EDS_URL . 'blocks/' . $block_id . '/preview.jpg';
            }

            $html_file = $dir . '/block.html';

            $this->blocks[$block_id] = [
                'id' => $block_id,
                'name' => $meta['name'] ?? $block_id,
                'description' => $meta['description'] ?? '',
                'category' => $meta['category'] ?? 'general',
                'icon' => $meta['icon'] ?? '🧩',
                'version' => $meta['version'] ?? '1.0.0',
                'preview_url' => $preview_url,
                'block_path' => $elmt_file,
                'html_path' => $html_file,
                'content' => $meta['content'] ?? '',
                'content_type' => $meta['content_type'] ?? 'json',
                'has_elementor' => !empty($meta['content']) || file_exists($elmt_file) || file_exists($html_file),
                'schema' => $meta['schema'] ?? [],
                'variable_count' => count($meta['schema'] ?? []),
                'tags' => $meta['tags'] ?? [],
            ];
        }

        do_action('eds_register_blocks', $this);
    }

    /**
     * Get all registered blocks, optionally filtered by category.
     */
    public function get_blocks(string $category = ''): array
    {
        $blocks = array_values($this->blocks);
        if ($category) {
            $blocks = array_filter($blocks, fn($b) => $b['category'] === $category);
        }
        return array_values($blocks);
    }

    /**
     * Get all unique categories.
     */
    public function get_categories(): array
    {
        $cats = array_unique(array_column(array_values($this->blocks), 'category'));
        sort($cats);
        return $cats;
    }

    /**
     * Get a single block by ID.
     */
    public function get_block(string $block_id): ?array
    {
        return $this->blocks[$block_id] ?? null;
    }

    /**
     * Get the raw Elementor JSON for a block.
     */
    public function get_block_json(string $block_id): ?array
    {
        $block = $this->get_block($block_id);
        if (!$block || !$block['has_elementor']) {
            return null;
        }

        if (isset($block['content_type']) && $block['content_type'] === 'html' && !empty($block['content'])) {
            return $this->wrap_html_in_elementor($block['content']);
        }

        if (isset($block['content_type']) && $block['content_type'] === 'json' && !empty($block['content'])) {
            $json = json_decode($block['content'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $json;
            }
        }

        if (file_exists($block['block_path'])) {
            $content = file_get_contents($block['block_path']);
            if ($content !== false) {
                $json = json_decode($content, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return $json;
                }
            }
        }

        if (file_exists($block['html_path'])) {
            $html = file_get_contents($block['html_path']);
            if ($html !== false) {
                return $this->wrap_html_in_elementor($html);
            }
        }

        return null;
    }

    /**
     * Wrap raw HTML into a basic Elementor structure.
     * Automatically injects Google Fonts (e.g. Montserrat) detected in inline styles.
     */
    private function wrap_html_in_elementor(string $html): array
    {
        // Detect and inject Google Fonts referenced in inline styles
        $html = $this->inject_google_fonts($html);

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
     * Detect Google Fonts used in inline styles and inject the @import link tag.
     */
    private function inject_google_fonts(string $html): string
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
     * Get the schema for a block.
     */
    public function get_block_schema(string $block_id): ?array
    {
        $block = $this->get_block($block_id);
        return $block ? $block['schema'] : null;
    }

    /**
     * Register an external block programmatically.
     */
    public function register_external(string $id, array $meta, string $elementor_json_path): void
    {
        $this->blocks[$id] = array_merge([
            'id' => $id,
            'name' => $id,
            'description' => '',
            'category' => 'custom',
            'icon' => '🧩',
            'version' => '1.0.0',
            'preview_url' => '',
            'block_path' => $elementor_json_path,
            'has_elementor' => file_exists($elementor_json_path),
            'schema' => [],
            'variable_count' => 0,
            'tags' => [],
        ], $meta);
    }

    /**
     * Count number of registered blocks.
     */
    public function count(): int
    {
        return count($this->blocks);
    }
}

<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Injects global colors and fonts into Elementor page settings,
 * and triggers CSS cache regeneration.
 */
class EDS_Style_Injector
{

    /**
     * Inject color/style variables into the template JSON.
     * This is a placeholder pass — actual colors are already replaced by
     * the Variable Engine. This handles Global Colors/Fonts for advanced use.
     */
    public function inject(array $template, array $styles): array
    {
        // Color variables are already replaced by EDS_Variable_Engine.
        // This method handles any post-processing style tweaks.
        return $template;
    }

    /**
     * Set Elementor Global Colors for a post.
     *
     * @param int   $post_id  WordPress post ID.
     * @param array $colors   Array of ['id' => '...', 'title' => '...', 'color' => '#xxxxxx'].
     */
    public function set_global_colors(int $post_id, array $colors): void
    {
        if (!$this->is_elementor_active()) {
            return;
        }

        $page_settings = get_post_meta($post_id, '_elementor_page_settings', true);
        if (!is_array($page_settings)) {
            $page_settings = [];
        }

        $scheme_colors = [];
        foreach ($colors as $color) {
            $scheme_colors[] = [
                '_id' => $color['id'] ?? sanitize_title($color['title'] ?? 'color'),
                'title' => $color['title'] ?? __('Color', 'elementor-design-system'),
                'color' => $color['color'] ?? '#000000',
            ];
        }

        $page_settings['system_colors'] = $scheme_colors;
        update_post_meta($post_id, '_elementor_page_settings', $page_settings);
    }

    /**
     * Set Elementor Global Fonts for a post.
     *
     * @param int   $post_id WordPress post ID.
     * @param array $fonts   Array of ['id' => '...', 'title' => '...', 'font_family' => '...'].
     */
    public function set_global_fonts(int $post_id, array $fonts): void
    {
        if (!$this->is_elementor_active()) {
            return;
        }

        $page_settings = get_post_meta($post_id, '_elementor_page_settings', true);
        if (!is_array($page_settings)) {
            $page_settings = [];
        }

        $scheme_fonts = [];
        foreach ($fonts as $font) {
            $scheme_fonts[] = [
                '_id' => $font['id'] ?? sanitize_title($font['title'] ?? 'font'),
                'title' => $font['title'] ?? __('Font', 'elementor-design-system'),
                'font_family' => $font['font_family'] ?? '',
            ];
        }

        $page_settings['system_typography'] = $scheme_fonts;
        update_post_meta($post_id, '_elementor_page_settings', $page_settings);
    }

    /**
     * Clear Elementor's CSS cache for a specific post.
     */
    public function clear_css_cache(int $post_id): void
    {
        if (!$this->is_elementor_active()) {
            return;
        }

        // Delete compiled CSS meta
        delete_post_meta($post_id, '_elementor_css');

        // Use Elementor's files manager if available
        if (
            class_exists('\Elementor\Plugin') &&
            isset(\Elementor\Plugin::$instance->files_manager)
        ) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        } elseif (
            class_exists('\Elementor\Core\Files\CSS\Post')
        ) {
            $css_file = new \Elementor\Core\Files\CSS\Post($post_id);
            $css_file->update();
        }
    }

    /**
     * Check if Elementor is active and loaded.
     */
    private function is_elementor_active(): bool
    {
        return defined('ELEMENTOR_VERSION') || class_exists('\Elementor\Plugin');
    }
}

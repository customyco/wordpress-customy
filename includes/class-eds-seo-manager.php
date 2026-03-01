<?php
/**
 * EDS SEO & AI Metadata Manager
 *
 * Handles Top-Tier SEO for Search Engines and AI Crawlers (LLMs).
 * Has native support for injecting JSON-LD, Open Graph, and Twitter Cards.
 * Synchronizes transparently with Yoast SEO or AIOSEO if installed.
 */

if (!defined('ABSPATH')) {
    exit;
}

class EDS_SEO_Manager
{
    public function __construct()
    {
        // Output tags early before wp_title or other theme features
        add_action('wp_head', [$this, 'output_meta_tags'], 1);
    }

    /**
     * Check if Yoast SEO is active.
     */
    private function is_yoast_active(): bool
    {
        return defined('WPSEO_VERSION');
    }

    /**
     * Check if All in One SEO is active.
     */
    private function is_aioseo_active(): bool
    {
        return defined('AIOSEO_VERSION');
    }

    /**
     * Check if any recognized third-party SEO plugin is active.
     */
    private function has_third_party_seo(): bool
    {
        return $this->is_yoast_active() || $this->is_aioseo_active();
    }

    /**
     * Get the stored EDS SEO data for a post.
     */
    public function get_seo_data(int $post_id): array
    {
        $data = get_post_meta($post_id, '_eds_seo_data', true);
        if (!is_array($data)) {
            $data = [];
        }

        return wp_parse_args($data, [
            'title' => '',
            'description' => '',
            'keyword' => '',
            'og_image' => '',
        ]);
    }

    /**
     * Save SEO data for a post and sync with 3rd-party plugins.
     */
    public function save_seo_data(int $post_id, array $seo_data): void
    {
        $sanitized = [
            'title' => sanitize_text_field($seo_data['title'] ?? ''),
            'description' => sanitize_textarea_field($seo_data['description'] ?? ''),
            'keyword' => sanitize_text_field($seo_data['keyword'] ?? ''),
            'og_image' => esc_url_raw($seo_data['og_image'] ?? ''),
        ];

        // Save our native copy always
        update_post_meta($post_id, '_eds_seo_data', $sanitized);

        // Sync to Yoast SEO
        if ($this->is_yoast_active()) {
            if ($sanitized['title']) {
                update_post_meta($post_id, '_yoast_wpseo_title', $sanitized['title']);
            } else {
                delete_post_meta($post_id, '_yoast_wpseo_title');
            }

            if ($sanitized['description']) {
                update_post_meta($post_id, '_yoast_wpseo_metadesc', $sanitized['description']);
            } else {
                delete_post_meta($post_id, '_yoast_wpseo_metadesc');
            }

            if ($sanitized['og_image']) {
                update_post_meta($post_id, '_yoast_wpseo_opengraph-image', $sanitized['og_image']);
                update_post_meta($post_id, '_yoast_wpseo_twitter-image', $sanitized['og_image']);
            } else {
                delete_post_meta($post_id, '_yoast_wpseo_opengraph-image');
                delete_post_meta($post_id, '_yoast_wpseo_twitter-image');
            }

            if ($sanitized['keyword']) {
                update_post_meta($post_id, '_yoast_wpseo_focuskw', $sanitized['keyword']);
            }
        }

        // Sync to All in One SEO
        if ($this->is_aioseo_active()) {
            if ($sanitized['title']) {
                update_post_meta($post_id, '_aioseo_title', $sanitized['title']);
            } else {
                delete_post_meta($post_id, '_aioseo_title');
            }

            if ($sanitized['description']) {
                update_post_meta($post_id, '_aioseo_description', $sanitized['description']);
            } else {
                delete_post_meta($post_id, '_aioseo_description');
            }

            if ($sanitized['og_image']) {
                update_post_meta($post_id, '_aioseo_og_image_custom_url', $sanitized['og_image']);
                update_post_meta($post_id, '_aioseo_og_image_type', 'custom_url');
                update_post_meta($post_id, '_aioseo_twitter_image_custom_url', $sanitized['og_image']);
                update_post_meta($post_id, '_aioseo_twitter_image_type', 'custom_url');
            }

            if ($sanitized['keyword']) {
                update_post_meta($post_id, '_aioseo_keyphrases', wp_json_encode([
                    'focus' => [
                        'keyphrase' => $sanitized['keyword'],
                        'analysis' => []
                    ]
                ]));
            }
        }
    }

    /**
     * Render the meta tags natively if no SEO plugin is overriding it.
     */
    public function output_meta_tags(): void
    {
        if (!is_singular('page')) {
            return;
        }

        $post_id = get_the_ID();
        if (!$post_id) {
            return;
        }

        // Verify if it's an EDS page by checking the registry tracking
        global $wpdb;
        $table = $wpdb->prefix . 'eds_pages';
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'");
        if (!$table_exists) {
            return;
        }

        $is_eds_page = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE post_id = %d", $post_id));
        if (empty($is_eds_page)) {
            return;
        }

        $seo = $this->get_seo_data($post_id);

        if ($this->has_third_party_seo()) {
            // We only output the AI JSON-LD Schema if another plugin is handling standard tags.
            // Even Yoast often misses AI-specific structuration unless heavily configured.
            $this->output_json_ld($post_id, $seo);
            return;
        }

        $title = $seo['title'] ?: get_the_title($post_id);
        $description = $seo['description'] ?: wp_trim_words(get_post_field('post_content', $post_id), 25, '...');
        $url = get_permalink($post_id);
        $site_name = get_bloginfo('name');
        $og_image = $seo['og_image'] ?: get_the_post_thumbnail_url($post_id, 'large');

        echo "\n<!-- EDS Top-Tier SEO & AI Optimization -->\n";

        // Ensure max-snippet rules for AI bots
        echo '<meta name="robots" content="max-snippet:-1, max-image-preview:large, max-video-preview:-1" />' . "\n";

        if ($title) {
            echo '<title>' . esc_html($title) . " - " . esc_html($site_name) . '</title>' . "\n";
            echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
            echo '<meta name="twitter:title" content="' . esc_attr($title) . '" />' . "\n";
        }

        if ($description) {
            echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
            echo '<meta property="og:description" content="' . esc_attr($description) . '" />' . "\n";
            echo '<meta name="twitter:description" content="' . esc_attr($description) . '" />' . "\n";
        }

        echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '" />' . "\n";
        echo '<meta property="og:type" content="article" />' . "\n";
        echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";

        if ($og_image) {
            echo '<meta property="og:image" content="' . esc_url($og_image) . '" />' . "\n";
            echo '<meta name="twitter:image" content="' . esc_url($og_image) . '" />' . "\n";
        }

        echo '<link rel="canonical" href="' . esc_url($url) . '" />' . "\n";

        // Output structured data for LLMs (Google AI Overviews / ChatGPT)
        $this->output_json_ld($post_id, $seo, $title, $description, $url, $og_image, $site_name);

        echo "<!-- /EDS SEO -->\n\n";
    }

    private function output_json_ld($post_id, $seo, $title = '', $description = '', $url = '', $og_image = '', $site_name = ''): void
    {
        if (!$title)
            $title = $seo['title'] ?: get_the_title($post_id);
        if (!$description)
            $description = $seo['description'] ?: wp_trim_words(get_post_field('post_content', $post_id), 25, '...');
        if (!$url)
            $url = get_permalink($post_id);
        if (!$site_name)
            $site_name = get_bloginfo('name');
        if (!$og_image)
            $og_image = $seo['og_image'] ?: get_the_post_thumbnail_url($post_id, 'large');

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'WebPage',
            'name' => $title,
            'description' => $description,
            'url' => $url,
            'publisher' => [
                '@type' => 'Organization',
                'name' => $site_name,
            ]
        ];

        if ($og_image) {
            $schema['image'] = $og_image;
        }

        if ($seo['keyword']) {
            $schema['keywords'] = $seo['keyword'];
        }

        $schema['dateModified'] = get_the_modified_date('c', $post_id);

        echo '<script type="application/ld+json" class="eds-ai-schema">' . wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "</script>\n";
    }
}

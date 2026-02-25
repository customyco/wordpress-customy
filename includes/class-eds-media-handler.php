<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles uploading images to the WordPress Media Library.
 * Supports URL-based sideloading and base64-encoded images.
 */
class EDS_Media_Handler
{

    /**
     * Upload an image from a URL to the Media Library.
     * Returns an Elementor-compatible array: { url, id, alt, source }.
     */
    public function upload_from_url(string $url): array|WP_Error
    {
        if (empty($url)) {
            return new WP_Error('eds_invalid_url', __('Empty image URL provided.', 'elementor-design-system'));
        }

        // Check if already a local URL — no need to re-upload
        if ($this->is_local_url($url)) {
            $attachment_id = $this->get_attachment_id_by_url($url);
            if ($attachment_id) {
                return $this->format_attachment($attachment_id);
            }
        }

        // Check cache — if we already uploaded this URL this request
        $cache_key = 'eds_media_' . md5($url);
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            return $cached;
        }

        // Load WP functions needed for upload
        if (!function_exists('media_sideload_image')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }

        $attachment_id = media_sideload_image($url, 0, null, 'id');

        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        $result = $this->format_attachment($attachment_id);
        set_transient($cache_key, $result, HOUR_IN_SECONDS * 24);

        return $result;
    }

    /**
     * Upload an image from a base64-encoded data URI.
     */
    public function upload_from_base64(string $data, string $filename = 'image.jpg'): array|WP_Error
    {
        // Handle data URIs: data:image/jpeg;base64,....
        if (str_starts_with($data, 'data:')) {
            if (preg_match('/^data:image\/(\w+);base64,(.+)$/', $data, $matches)) {
                $extension = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
                $filename = 'eds-upload-' . time() . '.' . $extension;
                $data = $matches[2];
            }
        }

        $decoded = base64_decode($data, true);
        if ($decoded === false) {
            return new WP_Error('eds_invalid_base64', __('Invalid base64 image data.', 'elementor-design-system'));
        }

        $upload_dir = wp_upload_dir();
        $upload_path = $upload_dir['path'] . '/' . $filename;

        // Write file
        global $wp_filesystem;
        if (!$wp_filesystem) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }
        $wp_filesystem->put_contents($upload_path, $decoded);

        if (!function_exists('wp_insert_attachment')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }

        $filetype = wp_check_filetype($filename);
        $attachment = [
            'guid' => $upload_dir['url'] . '/' . $filename,
            'post_mime_type' => $filetype['type'],
            'post_title' => sanitize_file_name($filename),
            'post_content' => '',
            'post_status' => 'inherit',
        ];
        $attachment_id = wp_insert_attachment($attachment, $upload_path);

        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        $metadata = wp_generate_attachment_metadata($attachment_id, $upload_path);
        wp_update_attachment_metadata($attachment_id, $metadata);

        return $this->format_attachment($attachment_id);
    }

    /**
     * Get attachment data by existing attachment ID.
     */
    public function get_attachment(int $id): array|WP_Error
    {
        if (!get_post($id)) {
            return new WP_Error('eds_attachment_not_found', __('Attachment not found.', 'elementor-design-system'));
        }
        return $this->format_attachment($id);
    }

    /**
     * Process an image variable — accepts URL, base64, or attachment ID integer.
     * Returns Elementor-compatible array or WP_Error.
     */
    public function process_image_variable(mixed $value): array|WP_Error
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return $this->get_attachment((int) $value);
        }

        if (is_string($value) && str_starts_with($value, 'data:')) {
            return $this->upload_from_base64($value);
        }

        if (is_string($value) && str_starts_with($value, 'http')) {
            return $this->upload_from_url($value);
        }

        // Allow passing a relative or already-processed path
        if (is_string($value) && !empty($value)) {
            return [
                'url' => $value,
                'id' => 0,
                'alt' => '',
                'source' => 'url',
            ];
        }

        if (is_array($value) && isset($value['url'])) {
            return $value; // Already formatted
        }

        return new WP_Error('eds_invalid_image', __('Invalid image value.', 'elementor-design-system'));
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function format_attachment(int $id): array
    {
        return [
            'url' => wp_get_attachment_url($id),
            'id' => $id,
            'alt' => get_post_meta($id, '_wp_attachment_image_alt', true) ?? '',
            'source' => 'library',
        ];
    }

    private function is_local_url(string $url): bool
    {
        return str_starts_with($url, site_url()) || str_starts_with($url, home_url());
    }

    private function get_attachment_id_by_url(string $url): int
    {
        global $wpdb;
        $attachment = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE guid = %s",
                $url
            )
        );
        return $attachment[0] ?? 0;
    }
}

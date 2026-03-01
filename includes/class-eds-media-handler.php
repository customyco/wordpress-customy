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

        // Validate URL format
        $parsed = wp_parse_url($url);
        if (!$parsed || empty($parsed['host'])) {
            return new WP_Error('eds_invalid_url', 'Invalid URL format.');
        }

        // Only allow HTTP/HTTPS
        $scheme = strtolower($parsed['scheme'] ?? '');
        if (!in_array($scheme, ['https', 'http'], true)) {
            return new WP_Error('eds_invalid_url', 'Only HTTP/HTTPS allowed.');
        }

        // Block private IPs (anti-SSRF)
        $ip = gethostbyname($parsed['host']);
        if ($ip !== $parsed['host']) {
            $blocked = [
                '10.0.0.0/8',
                '172.16.0.0/12',
                '192.168.0.0/16',
                '127.0.0.0/8',
                '169.254.0.0/16',
                '0.0.0.0/8'
            ];
            $ip_long = ip2long($ip);
            foreach ($blocked as $range) {
                [$range_ip, $bits] = explode('/', $range);
                $mask = -1 << (32 - (int) $bits);
                if (($ip_long & $mask) === (ip2long($range_ip) & $mask)) {
                    return new WP_Error('eds_blocked_url', 'Internal URLs not allowed.');
                }
            }
        }

        // Validate extension - SVG removido por riesgo de XSS
        $ext = strtolower(pathinfo($parsed['path'] ?? '', PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'ico', 'bmp'];
        if (!empty($ext) && !in_array($ext, $allowed, true)) {
            return new WP_Error('eds_invalid_image_type', 'Invalid image type. Allowed: JPEG, PNG, GIF, WebP, BMP, ICO.');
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

        // Limitar tamano (5MB)
        if (strlen($decoded) > 5 * 1024 * 1024) {
            return new WP_Error('eds_file_too_large', 'Image exceeds 5MB.');
        }

        // Validar MIME
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->buffer($decoded);
            // Removido SVG por riesgo de XSS - solo permitir imagenes rasterizadas
            $allowed_mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'];
            if (!in_array($mime, $allowed_mimes, true)) {
                return new WP_Error('eds_invalid_image', 'Not a valid image mime type. Allowed: JPEG, PNG, GIF, WebP, BMP.');
            }
        }

        // 1. Sanitizar nombre de archivo
        $filename = sanitize_file_name($filename);

        // 2. Remover extensiones peligrosas
        $dangerous_extensions = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phps', 'cgi', 'pl', 'py', 'jsp', 'asp', 'aspx', 'sh', 'htaccess', 'svg'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (in_array($ext, $dangerous_extensions, true)) {
            return new WP_Error('eds_dangerous_extension', 'Dangerous file extension not allowed.');
        }

        // 3. Solo permitir extensiones de imagen seguras
        $safe_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'ico'];
        if (!in_array($ext, $safe_extensions, true)) {
            $ext = 'jpg'; // Default a jpg si no tiene extension valida
            $filename = pathinfo($filename, PATHINFO_FILENAME) . '.' . $ext;
        }

        $upload_dir = wp_upload_dir();

        // 4. Verificar que el directorio de uploads es valido
        if ($upload_dir['error'] !== false) {
            return new WP_Error('eds_upload_dir_error', $upload_dir['error']);
        }

        $upload_path = $upload_dir['path'] . '/' . $filename;

        // 5. Verificar path traversal - el archivo debe estar dentro del directorio de uploads
        $real_upload_dir = realpath($upload_dir['path']);
        if ($real_upload_dir === false) {
            return new WP_Error('eds_upload_dir_invalid', 'Cannot resolve upload directory.');
        }

        // 6. Asegurar nombre de archivo unico para evitar colisiones
        $unique_filename = wp_unique_filename($upload_dir['path'], $filename);
        $upload_path = $upload_dir['path'] . '/' . $unique_filename;
        $filename = $unique_filename; // Actualizar para uso posterior

        // 7. Verificar nuevamente path traversal con el path final
        // Crear directorio si no existe
        wp_mkdir_p($upload_dir['path']);
        $real_target_dir = realpath(dirname($upload_path));
        if ($real_target_dir === false || strpos($real_target_dir, $real_upload_dir) !== 0) {
            return new WP_Error('eds_path_traversal', 'Path traversal detected. File write blocked.');
        }

        // Write file
        global $wp_filesystem;
        if (!$wp_filesystem) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        $written = $wp_filesystem->put_contents($upload_path, $decoded, 0644); // Permisos restrictivos

        if (!$written) {
            return new WP_Error('eds_write_failed', 'Could not write file to disk.');
        }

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

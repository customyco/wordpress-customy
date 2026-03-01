<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles saving, retrieving, and restoring historical revisions of EDS elements.
 * Revisions are stored as timestamped .json files.
 */
class EDS_Revision_Manager
{
    private string $base_dir;

    public function __construct()
    {
        $upload_dir = wp_upload_dir();
        $this->base_dir = trailingslashit($upload_dir['basedir']) . 'eds-revisions/';
    }

    /**
     * Creates a revision snapshot for a specific item.
     *
     * @param string $type The type of item: 'blocks', 'templates', or 'pages'.
     * @param string $id   The unique slug or ID of the item.
     * @param array  $data The fully serialized payload describing the item.
     * @return bool|WP_Error
     */
    public function save_revision(string $type, string $id, array $data): bool|WP_Error
    {
        if (empty($id) || empty($type)) {
            return new WP_Error('eds_invalid_revision_args', 'Type and ID are required to save a revision.');
        }

        $dir = $this->get_revision_dir($type, $id);
        if (!wp_mkdir_p($dir)) {
            return new WP_Error('eds_mkdir_fail', 'Could not create revision directory.');
        }

        // Cleanup old revisions (keep last 15)
        $this->cleanup_revisions($dir, 15);

        // Naming scheme: 'timestamp-hash.json'
        $filename = time() . '-' . substr(md5(json_encode($data)), 0, 8) . '.json';
        $path = $dir . $filename;

        // Add metadata to the serialized file
        $payload = [
            '_revision_info' => [
                'type' => $type,
                'id' => $id,
                'created_at' => current_time('mysql'),
                'author_id' => get_current_user_id()
            ],
            'data' => $data
        ];

        $written = file_put_contents($path, wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $written !== false;
    }

    /**
     * Gets a list of available revisions for a specific item, sorted newest first.
     */
    public function get_revisions(string $type, string $id): array
    {
        $dir = $this->get_revision_dir($type, $id);
        if (!is_dir($dir)) {
            return [];
        }

        $files = glob($dir . '*.json');
        if (!$files) {
            return [];
        }

        $revisions = [];
        foreach ($files as $file) {
            $filename = basename($file, '.json');
            $parts = explode('-', $filename);

            if (count($parts) < 2)
                continue;

            $timestamp = (int) $parts[0];
            $revisions[] = [
                'rev_id' => $filename,
                'timestamp' => $timestamp,
                'date' => wp_date('M j, Y H:i:s', $timestamp),
                'hash' => $parts[1]
            ];
        }

        // Sort descending by timestamp
        usort($revisions, fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);

        return $revisions;
    }

    /**
     * Reads a specific revision file from disk.
     */
    public function get_revision(string $type, string $id, string $rev_id): array|WP_Error
    {
        // Enforce valid rev_id pattern: timestamp-hash
        if (!preg_match('/^\d+-[a-f0-9]{8}$/', $rev_id)) {
            return new WP_Error('eds_invalid_rev_id', 'Invalid revision ID format.');
        }

        $dir = $this->get_revision_dir($type, $id);
        $path = $dir . $rev_id . '.json';

        if (!file_exists($path)) {
            return new WP_Error('eds_revision_not_found', 'Revision file not found.');
        }

        $content = file_get_contents($path);
        if ($content === false) {
            return new WP_Error('eds_revision_read_error', 'Could not read revision file.');
        }

        $decoded = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE || empty($decoded['data'])) {
            return new WP_Error('eds_revision_corrupt', 'Revision file is corrupt or empty.');
        }

        return $decoded['data'];
    }

    /**
     * Retrieves the raw content of all valid revision files for export purposes.
     * Includes metadata and inner payloads so they can be securely bundled.
     * 
     * @return array[] List of raw decoded JSON payloads for every revision.
     */
    public function get_raw_revisions(string $type, string $id): array
    {
        $dir = $this->get_revision_dir($type, $id);
        if (!is_dir($dir)) {
            return [];
        }

        $files = glob($dir . '*.json');
        if (!$files) {
            return [];
        }

        $raw_revisions = [];
        foreach ($files as $file) {
            $content = file_get_contents($file);
            if ($content === false)
                continue;

            $decoded = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE && !empty($decoded['_revision_info'])) {
                $filename = basename($file);
                // Attach the target filename so the importer knows how to save it exactly
                $decoded['_export_filename'] = $filename;
                $raw_revisions[] = $decoded;
            }
        }

        return $raw_revisions;
    }

    /**
     * Helper to get the deterministic revision path.
     */
    private function get_revision_dir(string $type, string $id): string
    {
        return $this->base_dir . $type . '/' . $id . '/';
    }

    /**
     * Keeps only the newest $max revisions.
     */
    private function cleanup_revisions(string $dir, int $max = 15): void
    {
        $files = glob($dir . '*.json');
        if (!$files || count($files) <= $max) {
            return;
        }

        // Sort ascending (oldest first) so we delete the oldest
        usort($files, fn($a, $b) => filemtime($a) <=> filemtime($b));

        $to_delete = count($files) - $max;
        for ($i = 0; $i < $to_delete; $i++) {
            @unlink($files[$i]); // Silence errors if it fails to delete
        }
    }

    /**
     * Securely reconstructs a historical timeline from an array of raw imported payload revisions.
     */
    public function restore_raw_revisions(string $type, string $id, array $raw_revisions): void
    {
        if (empty($raw_revisions)) {
            return;
        }

        $dir = $this->get_revision_dir($type, $id);
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return; // Can't write here, fail silently during import
        }

        foreach ($raw_revisions as $rev) {
            $filename = $rev['_export_filename'] ?? null;

            // Validate it looks like a valid revision name (timestamp-hash.json)
            if (empty($filename) || !preg_match('/^\d+-[a-f0-9]{8}\.json$/', $filename)) {
                continue;
            }

            unset($rev['_export_filename']); // Clean it back up before saving

            // Make sure the internal ID matches the import destination ID (in case slug changed during import!)
            if (isset($rev['_revision_info']['id'])) {
                $rev['_revision_info']['id'] = $id;
            }

            $path = $dir . $filename;

            // Don't overwrite if it already randomly exists, though unlikely unless duplicate
            if (!file_exists($path)) {
                file_put_contents($path, wp_json_encode($rev, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }
        }

        // Ensure we don't accidentally bloat the server if a malicious payload sent 1000 revisions
        $this->cleanup_revisions($dir, 15);
    }
}

<?php
/**
 * EDS Emergency Fix — Repair corrupted _elementor_data
 *
 * Upload this file to your WordPress root (same folder as wp-config.php),
 * then visit: https://your-site.com/fix-elementor-data.php?secret=eds_fix_2024
 *
 * DELETE THIS FILE from the server after running it.
 */

// Security: simple secret key check
if (($_GET['secret'] ?? '') !== 'eds_fix_2024') {
    http_response_code(403);
    die('Forbidden. Add ?secret=eds_fix_2024 to the URL.');
}

define('SHORTINIT', false);
require_once __DIR__ . '/wp-load.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=== EDS Elementor Data Repair ===\n\n";

global $wpdb;

// Find all posts that have _elementor_data set
$posts = $wpdb->get_results(
    "SELECT post_id, meta_value FROM {$wpdb->postmeta}
     WHERE meta_key = '_elementor_data'
     AND meta_value != ''
     AND meta_value IS NOT NULL",
    ARRAY_A
);

echo "Found " . count($posts) . " posts with _elementor_data.\n\n";

$fixed = 0;
$skipped = 0;
$errors = 0;

foreach ($posts as $row) {
    $post_id = (int) $row['post_id'];
    $raw = $row['meta_value'];

    // Elementor stores it as a JSON string (sometimes double-slashed by WP)
    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        // Try unslashing first (WP adds slashes on storage)
        $decoded = json_decode(wp_unslash($raw), true);
    }

    if (!is_array($decoded)) {
        echo "Post {$post_id}: SKIP (could not decode JSON)\n";
        $skipped++;
        continue;
    }

    $changed = false;
    $repaired = repair_elements($decoded, $post_id, $changed);

    if (!$changed) {
        $skipped++;
        continue;
    }

    // Re-encode and save
    $new_json = wp_slash(wp_json_encode($repaired));
    $result = $wpdb->update(
        $wpdb->postmeta,
        ['meta_value' => $new_json],
        ['post_id' => $post_id, 'meta_key' => '_elementor_data']
    );

    if ($result === false) {
        echo "Post {$post_id}: ERROR saving — " . $wpdb->last_error . "\n";
        $errors++;
    } else {
        // Clear Elementor CSS cache for this post
        delete_post_meta($post_id, '_elementor_css');
        echo "Post {$post_id}: FIXED\n";
        $fixed++;
    }
}

echo "\n=== Summary ===\n";
echo "Fixed:   {$fixed}\n";
echo "Skipped: {$skipped}\n";
echo "Errors:  {$errors}\n";
echo "\nDONE. Delete this file from your server now.\n";

// ── Helper ────────────────────────────────────────────────────────────────────

/**
 * Recursively walk Elementor elements and fix any shortcode/html settings
 * that contain arrays instead of strings.
 */
function repair_elements(array $elements, int $post_id, bool &$changed): array
{
    foreach ($elements as &$el) {
        // Fix shortcode widget: settings['shortcode'] must be a string
        if (
            isset($el['elType']) && $el['elType'] === 'widget' &&
            isset($el['widgetType']) && $el['widgetType'] === 'shortcode' &&
            isset($el['settings']['shortcode']) &&
            is_array($el['settings']['shortcode'])
        ) {
            $arr = $el['settings']['shortcode'];
            // The array is ['html' => '...', 'css' => '...'] from extract_inline_styles()
            $html = $arr['html'] ?? (is_string(reset($arr)) ? reset($arr) : '');
            echo "  Post {$post_id} → shortcode widget had array; extracted html (" . strlen($html) . " chars)\n";
            $el['settings']['shortcode'] = $html;
            $changed = true;
        }

        // Fix html widget: settings['html'] must also be a string
        if (
            isset($el['elType']) && $el['elType'] === 'widget' &&
            isset($el['widgetType']) && $el['widgetType'] === 'html' &&
            isset($el['settings']['html']) &&
            is_array($el['settings']['html'])
        ) {
            $arr = $el['settings']['html'];
            $html = $arr['html'] ?? (is_string(reset($arr)) ? reset($arr) : '');
            echo "  Post {$post_id} → html widget had array; extracted html (" . strlen($html) . " chars)\n";
            $el['settings']['html'] = $html;
            $changed = true;
        }

        // Recurse into child elements
        if (!empty($el['elements']) && is_array($el['elements'])) {
            $el['elements'] = repair_elements($el['elements'], $post_id, $changed);
        }
    }
    unset($el);
    return $elements;
}

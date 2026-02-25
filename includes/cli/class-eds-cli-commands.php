<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP-CLI commands for Elementor Design System.
 *
 * Commands:
 *   wp eds templates list
 *   wp eds templates schema <template_id>
 *   wp eds pages create --template=<id> --title=<title> [--set=<key=value>...] [--variables=<file>] [--status=<status>]
 *   wp eds pages update <page_id> [--set=<key=value>...]
 *   wp eds pages list
 *   wp eds pages duplicate <page_id> [--title=<title>]
 *   wp eds pages export <page_id> [--format=json]
 *   wp eds pages delete <page_id>
 */
class EDS_CLI_Commands
{

    /**
     * Manage EDS templates.
     *
     * ## SUBCOMMANDS
     *
     * list     List all available templates
     * schema   Show schema for a template
     *
     * @param array $args       Positional arguments.
     * @param array $assoc_args Named arguments.
     */
    public function templates(array $args, array $assoc_args): void
    {
        $subcommand = $args[0] ?? 'list';

        match ($subcommand) {
            'list' => $this->templates_list($args, $assoc_args),
            'schema' => $this->templates_schema($args, $assoc_args),
            default => \WP_CLI::error("Unknown subcommand: {$subcommand}. Use: list, schema"),
        };
    }

    /**
     * Manage EDS pages.
     *
     * ## SUBCOMMANDS
     *
     * create    Create a new page
     * update    Update an existing page's variables
     * list      List all EDS pages
     * duplicate Duplicate a page
     * export    Export page variables as JSON
     * delete    Delete an EDS page
     *
     * @param array $args       Positional arguments.
     * @param array $assoc_args Named arguments.
     */
    public function pages(array $args, array $assoc_args): void
    {
        $subcommand = $args[0] ?? 'list';

        match ($subcommand) {
            'create' => $this->pages_create($args, $assoc_args),
            'update' => $this->pages_update($args, $assoc_args),
            'list' => $this->pages_list($args, $assoc_args),
            'duplicate' => $this->pages_duplicate($args, $assoc_args),
            'export' => $this->pages_export($args, $assoc_args),
            'delete' => $this->pages_delete($args, $assoc_args),
            default => \WP_CLI::error("Unknown subcommand: {$subcommand}"),
        };
    }

    // ── Templates subcommands ─────────────────────────────────────────────────

    private function templates_list(array $args, array $assoc_args): void
    {
        $registry = EDS_Plugin::instance()->templates;
        $templates = $registry->get_templates();

        if (empty($templates)) {
            \WP_CLI::warning('No templates found.');
            return;
        }

        $rows = array_map(fn($t) => [
            'ID' => $t['id'],
            'Name' => $t['name'],
            'Version' => $t['version'],
            'Variables' => $t['variable_count'],
            'Description' => mb_substr($t['description'], 0, 50),
        ], $templates);

        \WP_CLI\Utils\format_items('table', $rows, ['ID', 'Name', 'Version', 'Variables', 'Description']);
    }

    private function templates_schema(array $args, array $assoc_args): void
    {
        $template_id = $args[1] ?? '';
        if (empty($template_id)) {
            \WP_CLI::error('Usage: wp eds templates schema <template_id>');
        }

        $registry = EDS_Plugin::instance()->templates;
        $schema = $registry->get_schema($template_id);

        if (!$schema) {
            \WP_CLI::error("Template '{$template_id}' not found.");
        }

        \WP_CLI::print_value($schema, ['format' => 'json']);
    }

    // ── Pages subcommands ─────────────────────────────────────────────────────

    private function pages_create(array $args, array $assoc_args): void
    {
        $template_id = $assoc_args['template'] ?? '';
        if (empty($template_id)) {
            \WP_CLI::error('Usage: wp eds pages create --template=<id> --title=<title>');
        }

        $variables = [];

        // Load from JSON file
        if (!empty($assoc_args['variables'])) {
            $file = $assoc_args['variables'];
            if (!file_exists($file)) {
                \WP_CLI::error("Variables file not found: {$file}");
            }
            $variables = json_decode(file_get_contents($file), true) ?? [];
        }

        // Override with --set="key=value" flags
        $sets = (array) ($assoc_args['set'] ?? []);
        foreach ($sets as $set) {
            [$path, $value] = array_pad(explode('=', $set, 2), 2, '');
            $this->set_nested($variables, $path, $value);
        }

        $options = [
            'page_title' => $assoc_args['title'] ?? 'New EDS Page',
            'page_slug' => $assoc_args['slug'] ?? '',
            'status' => $assoc_args['status'] ?? 'draft',
        ];

        $creator = EDS_Plugin::instance()->creator;
        $result = $creator->create($template_id, $variables, $options);

        if (is_wp_error($result)) {
            \WP_CLI::error($result->get_error_message());
        }

        \WP_CLI::success("Page created! ID: {$result['page_id']}");
        \WP_CLI::log("URL:      {$result['page_url']}");
        \WP_CLI::log("Edit URL: {$result['edit_url']}");
        \WP_CLI::log("Status:   {$result['status']}");
    }

    private function pages_update(array $args, array $assoc_args): void
    {
        $page_id = (int) ($args[1] ?? 0);
        if (!$page_id) {
            \WP_CLI::error('Usage: wp eds pages update <page_id> [--set="key=value"...]');
        }

        $variables = [];
        $sets = (array) ($assoc_args['set'] ?? []);
        foreach ($sets as $set) {
            [$path, $value] = array_pad(explode('=', $set, 2), 2, '');
            $this->set_nested($variables, $path, $value);
        }

        $creator = EDS_Plugin::instance()->creator;
        $result = $creator->update($page_id, $variables);

        if (is_wp_error($result)) {
            \WP_CLI::error($result->get_error_message());
        }

        \WP_CLI::success("Page {$page_id} updated.");
        \WP_CLI::log('Updated variables: ' . implode(', ', $result['updated_variables']));
    }

    private function pages_list(array $args, array $assoc_args): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'eds_pages';
        $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY created_at DESC", ARRAY_A);

        if (empty($rows)) {
            \WP_CLI::warning('No EDS pages found.');
            return;
        }

        $display = array_map(fn($row) => [
            'ID' => $row['post_id'],
            'Title' => get_the_title($row['post_id']),
            'Template' => $row['template_id'],
            'Status' => get_post_status($row['post_id']),
            'Created' => $row['created_at'],
        ], $rows);

        \WP_CLI\Utils\format_items('table', $display, ['ID', 'Title', 'Template', 'Status', 'Created']);
    }

    private function pages_duplicate(array $args, array $assoc_args): void
    {
        $page_id = (int) ($args[1] ?? 0);
        if (!$page_id) {
            \WP_CLI::error('Usage: wp eds pages duplicate <page_id> [--title=<new_title>]');
        }

        $options = ['title' => $assoc_args['title'] ?? ''];
        $creator = EDS_Plugin::instance()->creator;
        $result = $creator->duplicate($page_id, [], $options);

        if (is_wp_error($result)) {
            \WP_CLI::error($result->get_error_message());
        }

        \WP_CLI::success("Duplicated to page ID: {$result['page_id']}");
        \WP_CLI::log("URL: {$result['page_url']}");
    }

    private function pages_export(array $args, array $assoc_args): void
    {
        $page_id = (int) ($args[1] ?? 0);
        if (!$page_id) {
            \WP_CLI::error('Usage: wp eds pages export <page_id>');
        }

        $creator = EDS_Plugin::instance()->creator;
        $data = $creator->get_page_data($page_id);

        if (!$data) {
            \WP_CLI::error("Page {$page_id} not found or not an EDS page.");
        }

        echo json_encode($data['variables'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        echo PHP_EOL;
    }

    private function pages_delete(array $args, array $assoc_args): void
    {
        $page_id = (int) ($args[1] ?? 0);
        if (!$page_id) {
            \WP_CLI::error('Usage: wp eds pages delete <page_id>');
        }

        \WP_CLI::confirm("Are you sure you want to PERMANENTLY delete page {$page_id}? This cannot be undone.");

        do_action('eds_before_page_delete', $page_id);
        $result = wp_delete_post($page_id, true);

        if (!$result) {
            \WP_CLI::error("Could not delete page {$page_id}.");
        }

        \WP_CLI::success("Page {$page_id} permanently deleted.");
    }

    // ── Utility ───────────────────────────────────────────────────────────────

    /**
     * Set a nested value in an array using dot notation.
     * e.g., "hero.headline" => sets $array['hero']['headline'] = $value
     */
    private function set_nested(array &$array, string $path, mixed $value): void
    {
        $keys = explode('.', $path);
        $ref = &$array;
        foreach ($keys as $key) {
            if (!isset($ref[$key]) || !is_array($ref[$key])) {
                $ref[$key] = [];
            }
            $ref = &$ref[$key];
        }

        // Type coercion from string
        if ($value === 'true') {
            $value = true;
        } elseif ($value === 'false') {
            $value = false;
        } elseif (is_numeric($value)) {
            $value = $value + 0;
        }

        $ref = $value;
    }
}

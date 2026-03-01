<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Processes all placeholders in a template JSON array.
 *
 * Syntax supported:
 *   {{variable.path}}           → Simple replacement
 *   {{_generate_id}}            → Unique 8-char hex ID
 *   "{{__repeat:path:subtpl}}"  → Repeater expansion
 */
class EDS_Variable_Engine
{

    private array $generated_ids = [];

    /**
     * Process all placeholders in a template array with the given variables.
     */
    public function process(array $template, array $variables): array
    {
        return $this->process_node($template, $variables);
    }

    /**
     * Resolve a dot-notation variable path (e.g., "hero.headline").
     */
    public function resolve(string $path, array $variables): mixed
    {
        if ($path === '_generate_id') {
            return $this->generate_element_id();
        }

        $keys = explode('.', $path);
        $value = $variables;
        foreach ($keys as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }
        return $value;
    }

    /**
     * Generate a unique 8-character hexadecimal Elementor element ID.
     */
    public function generate_element_id(): string
    {
        do {
            $id = substr(md5(uniqid('', true)), 0, 8);
        } while (in_array($id, $this->generated_ids, true));

        $this->generated_ids[] = $id;
        return $id;
    }

    /**
     * Sanitize a value by its schema type.
     */
    public function sanitize(mixed $value, string $type): mixed
    {
        switch ($type) {
            case 'color':
                $sanitized = sanitize_hex_color($value) ?? $value;
                return is_string($sanitized) ? strtolower($sanitized) : $sanitized;
            case 'url':
                return esc_url_raw($value);
            case 'email':
                return sanitize_email($value);
            case 'textarea':
                return sanitize_textarea_field($value);
            case 'boolean':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);
            case 'number':
                return is_numeric($value) ? $value + 0 : 0;
            case 'text':
            case 'icon':
            default:
                return sanitize_text_field((string) $value);
        }
    }

    // ── Private processing methods ────────────────────────────────────────────

    /**
     * Recursively processes a node in the template.
     * Handles arrays (elements), strings (scalar placeholders), and scalar values.
     */
    private function process_node(mixed $node, array $variables): mixed
    {
        if (is_array($node)) {
            return $this->process_array($node, $variables);
        }

        if (is_string($node)) {
            return $this->process_string($node, $variables);
        }

        return $node;
    }

    private function process_array(array $node, array $variables): array
    {
        $result = [];
        foreach ($node as $key => $value) {
            $processed_key = is_string($key) ? $key : $key;

            // Handle repeater strings at the element level (e.g., "{{__repeat:path:tpl}}")
            if (is_string($value) && str_starts_with($value, '{{__repeat:')) {
                $expanded = $this->expand_repeater($value, $variables, $node);
                foreach ($expanded as $item) {
                    $result[] = $item;
                }
                continue;
            }

            $result[$processed_key] = $this->process_node($value, $variables);
        }
        return $result;
    }

    /**
     * Process a string value, replacing all {{placeholder}} occurrences.
     * If the whole string is one placeholder, returns the typed value.
     * If mixed with text, coerces to string.
     */
    private function process_string(string $value, array $variables): mixed
    {
        // Whole-value single placeholder — return typed value
        if (preg_match('/^\{\{([^}]+)\}\}$/', $value, $m)) {
            return $this->resolve($m[1], $variables);
        }

        // Mixed string — replace all occurrences, stringify
        return preg_replace_callback(
            '/\{\{([^}]+)\}\}/',
            function ($matches) use ($variables) {
                $resolved = $this->resolve($matches[1], $variables);
                return $resolved !== null ? (string) $resolved : '';
            },
            $value
        );
    }

    /**
     * Expand a {{__repeat:path:subtpl}} directive.
     * The subtpl is a property name in the parent element's template, or the repeater
     * declaration is handled inline by looking for __repeat_template sibling.
     */
    private function expand_repeater(string $directive, array $variables, array $sibling_context): array
    {
        // Parse: {{__repeat:features.items:feature_item_template}}
        if (!preg_match('/^\{\{__repeat:([^:]+):([^}]+)\}\}$/', $directive, $m)) {
            return [];
        }

        $path = $m[1]; // e.g. "features.items"
        $tpl_id = $m[2]; // e.g. "feature_item_template" (not used yet — inline expansion)

        $items = $this->resolve($path, $variables);
        if (!is_array($items) || empty($items)) {
            return [];
        }

        // Look for __repeat_template in sibling context
        $item_template = $sibling_context['__repeat_template'] ?? $sibling_context;

        $result = [];
        foreach ($items as $item) {
            // Merge item into variables for resolution
            $merged_vars = $variables;
            $merged_vars['__item'] = $item;
            // Also merge the item keys at root for simpler access like {{title}}
            if (is_array($item)) {
                $merged_vars = array_merge($merged_vars, $item);
            }

            $cloned = $this->process_node($item_template, $merged_vars);
            // Generate fresh IDs
            if (isset($cloned['id']) && $cloned['id'] === $item_template['id'] ?? null) {
                $cloned['id'] = $this->generate_element_id();
            }
            $result[] = $cloned;
        }
        return $result;
    }
}

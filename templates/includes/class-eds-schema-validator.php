<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validates variables against a template schema.
 * Handles types: text, textarea, color, url, image, boolean, icon, group, repeater.
 */
class EDS_Schema_Validator
{

    /**
     * Validate variables and apply defaults.
     *
     * @param array $variables  Incoming variables.
     * @param array $schema     Full schema array (the "variables" key from schema.json).
     * @return WP_Error|true
     */
    public function validate(array $variables, array $schema): WP_Error|true
    {
        $errors = [];
        $this->validate_group($variables, $schema, '', $errors);

        if (!empty($errors)) {
            $wp_error = new WP_Error('eds_validation_error', __('Variable validation failed.', 'elementor-design-system'), [
                'status' => 400,
                'errors' => $errors,
            ]);
            return $wp_error;
        }

        return true;
    }

    /**
     * Apply default values from schema to missing variables.
     */
    public function apply_defaults(array $variables, array $schema): array
    {
        return $this->merge_defaults_group($variables, $schema);
    }

    /**
     * Get list of missing required variable paths.
     */
    public function get_missing_required(array $variables, array $schema): array
    {
        $missing = [];
        $this->find_missing_required($variables, $schema, '', $missing);
        return $missing;
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    private function validate_group(array $data, array $schema, string $prefix, array &$errors): void
    {
        foreach ($schema as $key => $definition) {
            $path = $prefix ? "{$prefix}.{$key}" : $key;
            $value = $data[$key] ?? null;
            $type = $definition['type'] ?? 'text';

            if ($type === 'group' && isset($definition['children'])) {
                $this->validate_group(
                    is_array($value) ? $value : [],
                    $definition['children'],
                    $path,
                    $errors
                );
                continue;
            }

            if ($type === 'repeater') {
                // Validate min/max
                if (is_array($value)) {
                    $min = $definition['min'] ?? 0;
                    $max = $definition['max'] ?? PHP_INT_MAX;
                    if (count($value) < $min) {
                        $errors[] = [
                            'field' => $path,
                            'message' => sprintf(__('Minimum %d items required.', 'elementor-design-system'), $min),
                        ];
                    }
                    if (count($value) > $max) {
                        $errors[] = [
                            'field' => $path,
                            'message' => sprintf(__('Maximum %d items allowed.', 'elementor-design-system'), $max),
                        ];
                    }
                    // Validate each item
                    $item_schema = $definition['item_schema'] ?? [];
                    foreach ($value as $index => $item) {
                        $this->validate_group(
                            is_array($item) ? $item : [],
                            $item_schema,
                            "{$path}[{$index}]",
                            $errors
                        );
                    }
                } elseif (!empty($definition['required'])) {
                    $errors[] = [
                        'field' => $path,
                        'message' => __('This field is required.', 'elementor-design-system'),
                    ];
                }
                continue;
            }

            // Check depends_on
            if (isset($definition['depends_on'])) {
                // Skip validation if dependency isn't met (value not needed)
                // Dependency check is more complex and happens in conditional engine
                if ($value === null) {
                    continue;
                }
            }

            // Required check
            if (!empty($definition['required']) && ($value === null || $value === '')) {
                $errors[] = [
                    'field' => $path,
                    'message' => __('This field is required.', 'elementor-design-system'),
                ];
                continue;
            }

            // Skip if null and not required
            if ($value === null) {
                continue;
            }

            // Type-specific validation
            $type_error = $this->validate_type($value, $type, $definition, $path);
            if ($type_error) {
                $errors[] = $type_error;
            }
        }
    }

    private function validate_type(mixed $value, string $type, array $definition, string $path): ?array
    {
        switch ($type) {
            case 'color':
                if (!preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $value)) {
                    return ['field' => $path, 'message' => __('Invalid HEX color.', 'elementor-design-system')];
                }
                break;

            case 'url':
                if ($value !== '' && !filter_var($value, FILTER_VALIDATE_URL) && !str_starts_with($value, '/') && !str_starts_with($value, '#')) {
                    return ['field' => $path, 'message' => __('Invalid URL.', 'elementor-design-system')];
                }
                break;

            case 'email':
                if (!is_email($value)) {
                    return ['field' => $path, 'message' => __('Invalid email address.', 'elementor-design-system')];
                }
                break;

            case 'text':
                if (isset($definition['max_length']) && mb_strlen($value) > $definition['max_length']) {
                    return [
                        'field' => $path,
                        'message' => sprintf(
                            /* translators: %d: max length */
                            __('Maximum %d characters allowed.', 'elementor-design-system'),
                            $definition['max_length']
                        ),
                    ];
                }
                break;

            case 'textarea':
                if (isset($definition['max_length']) && mb_strlen($value) > $definition['max_length']) {
                    return [
                        'field' => $path,
                        'message' => sprintf(__('Maximum %d characters allowed.', 'elementor-design-system'), $definition['max_length']),
                    ];
                }
                break;

            case 'number':
                if (!is_numeric($value)) {
                    return ['field' => $path, 'message' => __('Must be a number.', 'elementor-design-system')];
                }
                if (isset($definition['min']) && $value < $definition['min']) {
                    return ['field' => $path, 'message' => sprintf(__('Minimum value is %d.', 'elementor-design-system'), $definition['min'])];
                }
                if (isset($definition['max']) && $value > $definition['max']) {
                    return ['field' => $path, 'message' => sprintf(__('Maximum value is %d.', 'elementor-design-system'), $definition['max'])];
                }
                break;
        }

        return null;
    }

    private function merge_defaults_group(array $data, array $schema): array
    {
        foreach ($schema as $key => $definition) {
            $type = $definition['type'] ?? 'text';

            if ($type === 'group' && isset($definition['children'])) {
                $data[$key] = $this->merge_defaults_group(
                    is_array($data[$key] ?? null) ? $data[$key] : [],
                    $definition['children']
                );
                continue;
            }

            if ($type === 'repeater') {
                // Repeaters don't have a single default — skip
                continue;
            }

            if (!array_key_exists($key, $data) && isset($definition['default'])) {
                $data[$key] = $definition['default'];
            }
        }
        return $data;
    }

    private function find_missing_required(array $data, array $schema, string $prefix, array &$missing): void
    {
        foreach ($schema as $key => $definition) {
            $path = $prefix ? "{$prefix}.{$key}" : $key;
            $type = $definition['type'] ?? 'text';
            $value = $data[$key] ?? null;

            if ($type === 'group' && isset($definition['children'])) {
                $this->find_missing_required(
                    is_array($value) ? $value : [],
                    $definition['children'],
                    $path,
                    $missing
                );
                continue;
            }

            if (!empty($definition['required']) && ($value === null || $value === '')) {
                $missing[] = $path;
            }
        }
    }
}

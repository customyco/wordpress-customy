<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Evaluates __condition keys in the template and removes elements that don't pass.
 * Supports boolean values and simple equality/inequality operators.
 */
class EDS_Conditional_Engine
{

    private EDS_Variable_Engine $variable_engine;

    public function __construct()
    {
        $this->variable_engine = new EDS_Variable_Engine();
    }

    /**
     * Evaluate all conditions in the template and remove non-passing elements.
     */
    public function evaluate(array $template, array $variables): array
    {
        return $this->process_elements($template, $variables);
    }

    /**
     * Check if a condition string resolves to true given the variables.
     *
     * Supports:
     *   {{var}}              → truthy check
     *   {{var}} == value     → equality
     *   {{var}} != value     → inequality
     *   {{var}} > value      → greater
     *   {{var}} < value      → less
     *   {{var}} >= value     → greater or equal
     *   {{var}} <= value     → less or equal
     */
    public function check(string $condition, array $variables): bool
    {
        $condition = trim($condition);

        // Operators with two operands
        $operators = ['>=', '<=', '!=', '==', '>', '<'];
        foreach ($operators as $op) {
            if (str_contains($condition, $op)) {
                [$left, $right] = array_map('trim', explode($op, $condition, 2));
                $left_val = $this->resolve_operand($left, $variables);
                $right_val = $this->resolve_operand($right, $variables);
                return $this->compare($left_val, $op, $right_val);
            }
        }

        // Simple truthiness check
        $resolved = $this->resolve_operand($condition, $variables);
        return $this->is_truthy($resolved);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function process_elements(array $elements, array $variables): array
    {
        $result = [];
        foreach ($elements as $key => $element) {
            if (!is_array($element)) {
                $result[$key] = $element;
                continue;
            }

            // Check __condition
            if (isset($element['__condition'])) {
                $condition = $element['__condition'];

                // Condition may be a placeholder string like "{{hero.show_video}}"
                if (is_string($condition)) {
                    // Resolve placeholder if present
                    if (preg_match('/^\{\{([^}]+)\}\}$/', $condition, $m)) {
                        $resolved = $this->variable_engine->resolve($m[1], $variables);
                        $passes = $this->is_truthy($resolved);
                    } else {
                        $passes = $this->check($condition, $variables);
                    }
                } else {
                    $passes = $this->is_truthy($condition);
                }

                if (!$passes) {
                    continue; // Remove this element
                }
            }

            // Remove the __condition key from the output
            unset($element['__condition']);

            // Recursively process child elements
            if (isset($element['elements']) && is_array($element['elements'])) {
                $element['elements'] = $this->process_elements($element['elements'], $variables);
            }

            $result[] = $element;
        }
        return $result;
    }

    private function resolve_operand(string $operand, array $variables): mixed
    {
        if (preg_match('/^\{\{([^}]+)\}\}$/', $operand, $m)) {
            return $this->variable_engine->resolve($m[1], $variables);
        }
        // Literal — try to cast to appropriate type
        if (is_numeric($operand)) {
            return $operand + 0;
        }
        if ($operand === 'true') {
            return true;
        }
        if ($operand === 'false') {
            return false;
        }
        if ($operand === 'null') {
            return null;
        }
        return trim($operand, '"\'');
    }

    private function compare(mixed $left, string $op, mixed $right): bool
    {
        return match ($op) {
            '==' => $left == $right,
            '!=' => $left != $right,
            '>' => $left > $right,
            '<' => $left < $right,
            '>=' => $left >= $right,
            '<=' => $left <= $right,
            default => false,
        };
    }

    private function is_truthy(mixed $value): bool
    {
        if (is_null($value)) {
            return false;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            return !in_array(strtolower($value), ['', '0', 'false', 'null'], true);
        }
        return (bool) $value;
    }
}

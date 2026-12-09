<?php

namespace Give\VendorOverrides\FieldConditions;

use Give\Vendors\StellarWP\FieldConditions\SimpleConditionSet;

/**
 * Evaluates the first condition by its own result. The vendored SimpleConditionSet::passes() starts from `true`,
 * so a leading "or" condition passes regardless of its result.
 *
 * @since TBD
 */
class VisibilityConditionSet extends SimpleConditionSet
{
    /**
     * Returns whether the conditions pass for the given field values.
     *
     * @since TBD
     *
     * @param array<string, scalar|array|null> $values Submitted field values keyed by field name.
     */
    public function passes(array $values): bool
    {
        if (!$this->hasConditions()) {
            return true;
        }

        $passes = null;

        foreach ($this->conditions as $condition) {
            $result = $condition->passes($values);

            if ($passes === null) {
                $passes = $result;
            } elseif ($condition->getLogicalOperator() === 'and') {
                $passes = $passes && $result;
            } else {
                $passes = $passes || $result;
            }
        }

        return $passes;
    }
}

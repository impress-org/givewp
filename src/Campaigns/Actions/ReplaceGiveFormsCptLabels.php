<?php

namespace Give\Campaigns\Actions;

/**
 * @since 4.0.0
 */
class ReplaceGiveFormsCptLabels
{
    /**
     * @since TBD Keep the default "Donation Form" admin bar label; campaigns get their own admin bar item.
     * @since 4.0.0
     */
    public function __invoke(array $labels): array
    {
        $labels['add_new_item'] = __('Add New Campaign Form', 'give');
        $labels['edit_item'] = __('Edit Campaign Form', 'give');

        return $labels;
    }
}

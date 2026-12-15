<?php

declare(strict_types=1);

namespace Give\Donations\ListTable\Columns;

use Give\Donations\Models\Donation;
use Give\Framework\ListTable\ModelColumn;
use Give\Framework\ListTable\Views\TruncatedText;

/**
 * @since 4.3.0
 *
 * @extends ModelColumn<Donation>
 */
class CampaignColumn extends ModelColumn
{
    /**
     * @since 4.3.0
     *
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'campaign';
    }

    /**
     * @since 4.3.0
     *
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return __('Campaign', 'give');
    }

    /**
     * @since 4.21.0 Clamp long campaign names to one line, and drop the aria-label so the link is named by its visible text.
     * @since 4.19.0 Say "No campaign" when the donation has no campaign or its campaign no longer exists.
     * @since 4.8.0 Added class to link
     * @since 4.3.0
     *
     * @inheritDoc
     *
     * @param Donation $model
     */
    public function getCellValue($model): string
    {
        $campaign = $model->campaignId ? $model->campaign : null;

        if ( ! $campaign) {
            return __('No campaign', 'give');
        }

        return TruncatedText::render(
            sprintf(
                '<a href="%s" class="campaignLink">%s</a>',
                admin_url("edit.php?post_type=give_forms&page=give-campaigns&id={$campaign->id}&tab=overview&action=edit"),
                esc_html($campaign->title)
            ),
            $campaign->title
        );
    }
}

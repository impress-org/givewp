<?php

namespace Give\Subscriptions\ListTable;

use Give\Subscriptions\ListTable\Columns\AmountColumn;
use Give\Subscriptions\ListTable\Columns\DonorColumn;
use Give\Subscriptions\ListTable\Columns\FormColumn;
use Give\Subscriptions\ListTable\Columns\IdColumn;
use Give\Framework\ListTable\ListTable;
use Give\Framework\ListTable\StatusVocabulary;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;
use Give\Subscriptions\ListTable\Columns\BillingPeriodColumn;
use Give\Subscriptions\ListTable\Columns\CampaignColumn;
use Give\Subscriptions\ListTable\Columns\RenewalDateColumn;
use Give\Subscriptions\ListTable\Columns\StatusColumn;

/**
 * @since 4.21.0 Send the status vocabulary.
 * @since 2.24.0
 */
class SubscriptionsListTable extends ListTable
{
    /**
     * @since 2.24.0
     *
     * @inheritDoc
     */
    public function id(): string
    {
        return 'subscriptions';
    }

    /**
     * @since 2.24.0
     *
     * @inheritDoc
     */
    public function getDefaultColumns(): array
    {
        return [
            new IdColumn(),
            new AmountColumn(),
            new BillingPeriodColumn(),
            new DonorColumn(),
            new CampaignColumn(),
            new RenewalDateColumn(),
            new StatusColumn(),
        ];
    }

    /**
     * @since 2.24.0
     *
     * @inheritDoc
     */
    public function getDefaultVisibleColumns(): array
    {
        return [
            IdColumn::getId(),
            AmountColumn::getId(),
            DonorColumn::getId(),
            CampaignColumn::getId(),
            BillingPeriodColumn::getId(),
            RenewalDateColumn::getId(),
            StatusColumn::getId(),
        ];
    }

    /**
     * @since 4.21.0
     */
    protected function statuses(): ?StatusVocabulary
    {
        return SubscriptionStatus::vocabulary();
    }
}

<?php

namespace Give\Campaigns\ListTable\Columns;

use Give\Campaigns\Models\Campaign;
use Give\Framework\ListTable\ColumnKind;
use Give\Framework\ListTable\ModelColumn;

/**
 * @since 4.0.0
 */
class StatusColumn extends ModelColumn
{
    /**
     * @since 4.0.0
     */
    public static function getId(): string
    {
        return 'status';
    }

    /**
     * @since 4.0.0
     */
    public function getLabel(): string
    {
        return __('Status', 'give');
    }

    /**
     * @since 4.21.0 Read the label from the status vocabulary.
     * @since 4.0.0
     *
     * @param Campaign $model
     */
    public function getCellValue($model)
    {
        return sprintf(
            '<div class="statusBadge statusBadge--%1$s"><p>%2$s</p></div>',
            $model->status->getValue(),
            $model->status->label()
        );
    }

    /**
     * @since 4.21.0
     *
     * @inheritDoc
     */
    public function getKind(): string
    {
        return ColumnKind::STATUS;
    }
}

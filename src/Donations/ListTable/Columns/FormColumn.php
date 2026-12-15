<?php

declare(strict_types=1);

namespace Give\Donations\ListTable\Columns;

use Give\Donations\Models\Donation;
use Give\Framework\ListTable\ModelColumn;
use Give\Framework\ListTable\Views\TruncatedText;

/**
 * @since 4.19.0
 *
 * @extends ModelColumn<Donation>
 */
class FormColumn extends ModelColumn
{
    /**
     * @since 4.19.0
     *
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'form';
    }

    /**
     * @since 4.19.0
     *
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return __('Form', 'give');
    }

    /**
     * The title comes from the donation record, so no query runs per row. post.php redirects v3 forms to the
     * form builder, so one edit link covers both form types.
     *
     * @since 4.21.0 Clamp long form titles to one line.
     * @since 4.19.0
     *
     * @inheritDoc
     *
     * @param Donation $model
     */
    public function getCellValue($model): string
    {
        $plainTitle = wp_strip_all_tags((string)$model->formTitle);
        $title = esc_html($plainTitle);

        if ( ! $model->formId || ! current_user_can('edit_give_forms')) {
            return $title;
        }

        return TruncatedText::render(
            sprintf(
                '<a href="%s">%s</a>',
                esc_url(admin_url("post.php?post={$model->formId}&action=edit")),
                $title
            ),
            $plainTitle
        );
    }
}

<?php

/**
 * @since 4.21.0
 */

namespace Give\Uninstall\Actions;

use Give\Campaigns\Actions\PreventDeleteDefaultForm;

/**
 * Permanently deletes every post of the given post types, when the data is removed on uninstall.
 *
 * @since 4.21.0
 */
class DeleteGivePosts
{
    /**
     * Deletes the posts of each type, including a campaign's default form.
     *
     * @since 4.21.0
     *
     * @param string[] $postTypes The post types to delete.
     */
    public function __invoke(array $postTypes): void
    {
        $disableHook = 'give_disable_hook-before_delete_post:' . PreventDeleteDefaultForm::class . '@__invoke';

        /*
         * PreventDeleteDefaultForm calls wp_die() for a campaign's default form, which stops the uninstall
         * before it reaches the tables and options. The protection is lifted only while the posts are deleted.
         */
        add_filter($disableHook, '__return_true');

        try {
            foreach ($postTypes as $postType) {
                $postIds = get_posts([
                    'post_type' => $postType,
                    'post_status' => 'any',
                    'numberposts' => -1,
                    'fields' => 'ids',
                ]);

                foreach ($postIds as $postId) {
                    wp_delete_post($postId, true);
                }
            }
        } finally {
            remove_filter($disableHook, '__return_true');
        }
    }
}

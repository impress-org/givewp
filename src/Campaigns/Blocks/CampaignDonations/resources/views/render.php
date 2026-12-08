<?php

use Give\Campaigns\Actions\RenderDonateButton;
use Give\Campaigns\Models\Campaign;

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables; this file is included inside a function, so they are not globals.

/**
 * @var Campaign $campaign
 * @var array $attributes
 */

$sortBy = $attributes['sortBy'] ?? 'top-donations';
$blockTitle = $sortBy === 'top-donations' ? __('Top Donations', 'give') : __('Recent Donations', 'give');
$donateButtonText = $attributes['donateButtonText'] ?? __('Donate', 'give');

$blockInlineStyles = sprintf(
    '--givewp-primary-color: %s; --givewp-secondary-color: %s;',
    esc_attr($campaign->primaryColor ?? '#0b72d9'),
    esc_attr($campaign->secondaryColor ?? '#27ae60')
);
?>
<div
    <?php
    echo wp_kses_data(get_block_wrapper_attributes(['class' => 'givewp-campaign-donations-block'])); ?>
    style="<?php
    echo esc_attr($blockInlineStyles); ?>">
    <div class="givewp-campaign-donations-block__header">
        <h2 class="givewp-campaign-donations-block__title"><?php
            echo esc_html($blockTitle); ?></h2>
        <?php
        if ($attributes['showButton'] && ! empty($donations)) : ?>
            <div class="givewp-campaign-donations-block__donate-button">
                <?php
                echo wp_kses_post(give(RenderDonateButton::class)($campaign, $attributes, $donateButtonText));
                ?>
            </div>
        <?php
        endif; ?>
    </div>

    <?php
    if (empty($donations)) : ?>
        <div class="givewp-campaign-donations-block__empty-state">
            <h3 class="givewp-campaign-donations-block__empty-title">
                <?php
                esc_html_e('Every campaign starts with one donation.', 'give'); ?>
            </h3>
            <p class="givewp-campaign-donations-block__empty-description">
                <?php
                esc_html_e('Be the one to make it happen!', 'give'); ?>
            </p>

            <div class="givewp-campaign-donations-block__empty-icon">
                <img
                    src="<?php
                    echo esc_url(plugin_dir_url(__DIR__) . 'icons/empty-state.svg'); ?>"
                    alt="<?php
                    esc_attr_e('Empty state icon', 'give'); ?>"
                />
            </div>

            <?php
            if ($attributes['showButton']) : ?>
                <div class="givewp-campaign-donations-block__empty-button">
                    <?php
                    $firstDonationButtonText = __('Be the first', 'give');

                    echo wp_kses_post(give(RenderDonateButton::class)($campaign, $attributes, $firstDonationButtonText));
                    ?>
                </div>
            <?php
            endif; ?>
        </div>
    <?php
    else : ?>
        <ul class="givewp-campaign-donations-block__donations">
            <?php
            foreach ($donations as $key => $donation) : ?>
                <li class="givewp-campaign-donations-block__donation">
                    <?php
                    if ($attributes['showIcon']) : ?>
                        <div class="givewp-campaign-donations-block__donation-icon">
                            <img
                                src="<?php
                                echo esc_url($donation->donorAvatarUrl); ?>"
                                alt="<?php
                                esc_attr_e('Donation icon', 'give'); ?>"
                            />
                        </div>
                    <?php
                    endif; ?>

                    <div class="givewp-campaign-donations-block__donation-info">
                        <div class="givewp-campaign-donations-block__donation-description">
                            <?php
                            printf(
                                /* translators: %1$s: donor name, %2$s: donation amount */
                                esc_html_x('%1$s donated %2$s', 'donor name and donation amount', 'give'),
                                '<strong>' . give_encode_shortcode_brackets(esc_html(!$donation->isAnonymous ? $donation->donorName : __('Anonymous', 'give'))) . '</strong>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with esc_html(), then the brackets are encoded.
                                '<strong>' . esc_html($donation->amount->formatToLocale()) . '</strong>'
                            );
                            ?>
                        </div>

                        <span class="givewp-campaign-donations-block__donation-date"><?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %s: human-readable time difference */
                                    esc_html_x('%s ago', 'human-readable time difference', 'give'),
                                    $donation->date
                                )
                            ); ?></span>
                    </div>

                    <?php
                    if ($sortBy === 'top-donations' && $key < 3) : ?>
                        <div class="givewp-campaign-donations-block__donation-ribbon" data-position="<?php
                        echo esc_attr($key + 1); ?>">
                            <img
                                src="<?php
                                echo esc_url(plugin_dir_url(__DIR__) . 'icons/ribbon.svg'); ?>"
                                alt="<?php
                                esc_attr_e('Ribbon', 'give'); ?>"
                            />
                        </div>
                    <?php
                    endif; ?>
                </li>
            <?php
            endforeach; ?>
        </ul>
    <?php
    endif; ?>
</div>

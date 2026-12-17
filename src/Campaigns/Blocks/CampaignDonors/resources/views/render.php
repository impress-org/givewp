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

$sortBy = $attributes['sortBy'] ?? 'top-donors';
$blockTitle = $sortBy === 'top-donors'
    ? __('Top Donors', 'give')
    : __('Recent Donors', 'give');
$donateButtonText = $attributes['donateButtonText'] ?? __('Join the list', 'give');

$blockInlineStyles = sprintf(
    '--givewp-primary-color: %s; --givewp-secondary-color: %s;',
    esc_attr($campaign->primaryColor ?? '#0b72d9'),
    esc_attr($campaign->secondaryColor ?? '#27ae60')
);
?>
<div
    <?php
    echo wp_kses_data(get_block_wrapper_attributes(['class' => 'givewp-campaign-donors-block'])); ?>
    style="<?php
    echo esc_attr($blockInlineStyles); ?>">
    <div class="givewp-campaign-donors-block__header">
        <h2 class="givewp-campaign-donors-block__title"><?php
            echo esc_html($blockTitle); ?></h2>
        <?php
        if ($attributes['showButton'] && ! empty($donors)) : ?>
            <div class="givewp-campaign-donors-block__donate-button">
                <?php
                echo wp_kses_post(give(RenderDonateButton::class)($campaign, $attributes, $donateButtonText));
                ?>
            </div>
        <?php
        endif; ?>
    </div>

    <?php
    if (empty($donors)) : ?>
        <div class="givewp-campaign-donors-block__empty-state">
            <h3 class="givewp-campaign-donors-block__empty-title">
                <?php
                $emptyStateTitle = $sortBy === 'top-donors'
                    ? __('No top donors listed yet.', 'give')
                    : __('No recent donors listed yet.', 'give');
                echo esc_html($emptyStateTitle);
                ?>
            </h3>
            <p class="givewp-campaign-donors-block__empty-description">
                <?php
                esc_html_e('Be one of the first to make an impact!', 'give'); ?>
            </p>

            <div class="givewp-campaign-donors-block__empty-icon">
                <img
                    src="<?php
                    echo esc_url(plugin_dir_url(__DIR__) . 'icons/empty-state.svg'); ?>"
                    alt="<?php
                    esc_attr_e('Empty state icon', 'give'); ?>"
                />
            </div>

            <?php
            if ($attributes['showButton']) : ?>
                <div class="givewp-campaign-donors-block__empty-button">
                    <?php
                    $firstDonationButtonText = __('Be the first donor', 'give');

                    echo wp_kses_post(give(RenderDonateButton::class)($campaign, $attributes, $firstDonationButtonText));
                    ?>
                </div>
            <?php
            endif; ?>
        </div>
    <?php
    else : ?>
        <ul class="givewp-campaign-donors-block__donors">
            <?php
            foreach ($donors as $key => $donor) : ?>
                <li class="givewp-campaign-donors-block__donor">
                    <?php
                    if ($attributes['showAvatar']) : ?>
                        <div class="givewp-campaign-donors-block__donor-avatar">
                            <img
                                src="<?php
                                echo esc_url($donor->avatarUrl); ?>"
                                alt="<?php
                                esc_attr_e('Donor avatar', 'give'); ?>"
                            />
                        </div>
                    <?php
                    endif; ?>

                    <div class="givewp-campaign-donors-block__donor-info">
                        <span class="givewp-campaign-donors-block__donor-name"><?php
                            echo give_encode_shortcode_brackets(esc_html(!$donor->isAnonymous ? $donor->name : __('Anonymous', 'give'))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with esc_html(), then the brackets are encoded. ?></span>

                        <?php
                        if ($sortBy === 'top-donors' && $key < 3) : ?>
                            <span class="givewp-campaign-donors-block__donor-ribbon" data-position="<?php
                            echo esc_attr($key + 1); ?>">
                                <img
                                    src="<?php
                                    echo esc_url(plugin_dir_url(__DIR__) . 'icons/ribbon.svg'); ?>"
                                    alt="<?php
                                    esc_attr_e('Ribbon', 'give'); ?>"
                                />
                            </span>
                        <?php
                        endif; ?>

                        <?php
                        if ($sortBy === 'recent-donors' && isset($donor->date)) : ?>
                            <span class="givewp-campaign-donors-block__donor-date"><?php
                                echo esc_html(
                                    sprintf(
                                        /* translators: %s: human-readable time difference */
                                        esc_html_x('%s ago', 'human-readable time difference', 'give'),
                                        $donor->date
                                    )
                                ); ?></span>
                        <?php
                        endif; ?>

                        <?php
                        if ($attributes['showCompanyName'] && isset($donor->company) && $donor->company) : ?>
                            <span class="givewp-campaign-donors-block__donor-company"><?php
                                echo give_encode_shortcode_brackets(esc_html($donor->company)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with esc_html(), then the brackets are encoded. ?></span>
                        <?php
                        endif; ?>
                    </div>
                    <div class="givewp-campaign-donors-block__donor-amount"><?php
                        echo esc_html($donor->amount->formatToLocale()); ?></div>
                </li>
            <?php
            endforeach; ?>
        </ul>
    <?php
    endif; ?>
</div>

<?php
/**
 * @since TBD Show cancelled and abandoned donations as unsuccessful.
 * @since 4.19.1 Escape output, including translated strings, and replace short echo tags with escaped echo.
 */

use Give\Donations\Models\Donation;
use Give\Framework\Receipts\Actions\GetUnsuccessfulReceiptContent;
use Give\Helpers\Form\Template as FormTemplateUtils;
use Give\Receipt\DonationReceipt;
use Give\Receipt\LineItem;
use Give\Receipt\Section;
use Give\Session\SessionDonation\DonationAccessor;
use Give\Views\Form\Templates\Sequoia\Sequoia;
use Give\Views\IframeContentView;
use Give_Payment as Payment;

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables; this file is included inside a function, so they are not globals.

$donationSessionAccessor = new DonationAccessor();
$donation = new Payment($donationSessionAccessor->getDonationId());
$options = FormTemplateUtils::getOptions();

/* @var Sequoia $sequoiaTemplate */
$sequoiaTemplate = Give()->templates->getTemplate();
$receipt = $sequoiaTemplate->getReceiptDetails($donation->ID);
$donationModel = Donation::find((int)$donation->ID);
$unsuccessfulContent = $donationModel ? (new GetUnsuccessfulReceiptContent())($donationModel->status) : null;

/* @var LineItem|null $pdfReceiptDownloadLinkDetailItem */
$pdfReceiptLinkDetailItem = null;

ob_start();
?>
    <div class="give-receipt-wrap give-embed-receipt">
        <div class="give-section receipt">
            <?php
            if ($unsuccessfulContent): ?>
                <div class="error_icon">
                    <i class="fas fa-times"></i>
                </div>
                <h2 class="headline">
                    <?php echo esc_html($unsuccessfulContent['heading']); ?>
                </h2>
                <p class="message">
                    <?php echo esc_html($unsuccessfulContent['description']); ?>
                </p>
            <?php
            else: ?>
                <?php if (!empty($options['thank-you']['image'])) : ?>
                    <div class="image">
                        <img src="<?php echo esc_url($options['thank-you']['image']); ?>"/>
                    </div>
                <?php else : ?>
                    <div class="checkmark">
                        <i class="fas fa-check"></i>
                    </div>
                <?php endif; ?>

                <h2 class="headline">
                    <?php echo esc_html($receipt->heading); ?>
                </h2>
                <p class="message">
                    <?php echo wp_kses_post($receipt->message); ?>
                </p>

                <?php require 'social-sharing.php'; ?>
            <?php endif; ?>

            <?php
            /* @var Section $section */
            foreach ($receipt as $section) {
                // Continue if section does not have line items.
                if (!$section->getLineItems()) {
                    continue;
                }

                if ('PDFReceipt' === $section->id) {
                    $pdfReceiptLinkDetailItem = $section['receiptLink'];
                    continue;
                }

                echo '<div class="details ' . esc_attr(sanitize_title($section->id)) . '-section">';
                if ($section->label) {
                    printf('<h3 class="headline">%1$s</h3>', esc_html($section->label));
                }
                echo '<div class="details-table">';

                /* @var LineItem $lineItem */
                foreach ($section as $lineItem) {
                    // Continue if line item does not have value.
                    if (!$lineItem->value) {
                        continue;
                    }

                    $detailRowClass = sanitize_title($lineItem->id) . '-row';
                    // This class is required to highlight total donation amount in receipt.
                    if (DonationReceipt::DONATIONSECTIONID === $section->id) {
                        $detailRowClass .= ('totalAmount' === $lineItem->id ? ' total' : '');
                    }

                    printf(
                        '<div class="details-row %1$s">%2$s<div class="detail">%3$s</div><div class="value">%4$s</div></div>',
                        esc_attr($detailRowClass),
                        $lineItem->icon, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $lineItem->icon is developer-authored markup set via the public Section::addLineItem() API (PHP code, never request input); wp_kses_post() would strip a custom SVG icon.
                        esc_html($lineItem->label),
                        wp_kses_post($lineItem->value)
                    );
                }
                echo '</div>';
                echo '</div>';
            }
            ?>

            <?php if ($pdfReceiptLinkDetailItem) : ?>
                <div class="give-btn download-btn">
                    <?php
                    echo wp_kses_post($pdfReceiptLinkDetailItem->value); ?>
                </div>
            <?php endif; ?>

        </div>
        <div class="form-footer">
            <div class="secure-notice">
                <i class="fas fa-lock"></i>
                <?php
                esc_html_e('Secure Donation', 'give'); ?>
            </div>
        </div>
    </div>

<?php

$pageId     = give_get_option('success_page');
$iframeView = new IframeContentView();
$iframeView = $iframeView->setTitle(esc_html__('Donation Receipt', 'give'))->setPostId($pageId)
                ->setBody(ob_get_clean());

echo $iframeView->renderBody(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderBody() returns the receipt markup captured above by ob_get_clean(), already escaped piece by piece; wp_kses_post() would strip the inline <svg>/<use> icons.

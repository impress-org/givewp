<?php

namespace Give\DonationForms\Blocks\DonationFormBlock\Controllers;

use Give\DonationForms\Actions\AddEmbedHomeUrlInlineScript;
use Give\DonationForms\Actions\GenerateDonationConfirmationReceiptViewRouteUrl;
use Give\DonationForms\Actions\GenerateDonationFormPageUrl;
use Give\DonationForms\Actions\GenerateDonationFormViewRouteUrl;
use Give\DonationForms\Actions\GetFormSkeletonData;
use Give\DonationForms\Actions\RenderFormSkeleton;
use Give\DonationForms\Blocks\DonationFormBlock\DataTransferObjects\BlockAttributes;
use Give\DonationForms\DataTransferObjects\DonationConfirmationReceiptViewRouteData;
use Give\DonationForms\Models\DonationForm;
use Give\Framework\EnqueueScript;
use Give\Framework\Routes\RouteListener;
use Give\Helpers\Language;

class BlockRenderController
{
    /**
     * @since 4.1.0
     */
    protected static int $embedInstance = 0;

    /**
     * @since 4.17.0 print a server-rendered skeleton of the form inside the root so it paints before any script runs.
     * @since 4.17.0 Build the form page URL through GenerateDonationFormPageUrl, shared with the external embed.
	 * @since 4.14.5 add escaping to the output.
     * @since 4.7.0 detach check for gutenberg editor to make this more reusable
     * @since 4.1.0 updated with embed ID instance fallback when block ID is not set.
     * @since 3.22.0 Add locale support
     * @since 3.2.0 include form url for new tab format.
     * @since 3.0.0
     *
     * @return string|null
     */
    public function render(array $attributes)
    {
        static::$embedInstance++;

        $blockAttributes = BlockAttributes::fromArray($attributes);

        if (!$blockAttributes->formId) {
            return null;
        }

        $this->loadEmbedScript();

        /** @var DonationForm $donationForm */
        $donationForm = DonationForm::find($blockAttributes->formId);

        $embedId = $blockAttributes->blockId ?? 'givewp-embed-' . static::$embedInstance;

        $locale = Language::getLocale();
        $viewUrl = $this->getViewUrl($donationForm, $embedId);
        $formUrl = (new GenerateDonationFormPageUrl())($blockAttributes->formId);
        $formViewUrl = $this->getFormViewUrl($donationForm);
        $colorSettings = $donationForm->getColorSettings();
        // The app treats every format it does not know as on-page, so the skeleton follows the same rule.
        $isOnPage = !in_array($blockAttributes->formFormat, ['modal', 'reveal', 'newTab'], true);
        $skeleton = $isOnPage ? $this->renderSkeleton($donationForm) : '';

        /**
         * Note: iframe-resizer uses querySelectorAll so using a data attribute makes the most sense to target.
         * It will also generate a dynamic ID - so when we have multiple embeds on a page there will be no conflict.
         */
        return sprintf(
            "<div class='root-data-givewp-embed' data-form-locale='%s' data-form-url='%s' data-form-view-url='%s' data-src='%s' data-givewp-embed-id='%s' data-form-format='%s' data-open-form-button='%s' style='--givewp-primary-color: %s; --givewp-secondary-color: %s;'>%s</div>",
            esc_attr($locale),
            esc_attr($formUrl),
            esc_attr($formViewUrl),
            esc_attr($viewUrl),
            esc_attr($embedId),
            esc_attr($blockAttributes->formFormat),
            esc_attr($blockAttributes->openFormButton),
            esc_attr($colorSettings['primaryColor']),
            esc_attr($colorSettings['secondaryColor']),
            $skeleton
        );
    }

    /**
     * The skeleton and its styles go inside the root so they paint as the page parses, before the
     * block's script or footer stylesheet arrives. The embed app reads them back out of the root
     * and keeps showing them until the form's handshake. An empty string means the design is one
     * the skeleton cannot sketch, and the app shows a spinner.
     *
     * @since 4.17.0
     */
    private function renderSkeleton(DonationForm $donationForm): string
    {
        $renderer = new RenderFormSkeleton();
        $markup = $renderer((new GetFormSkeletonData())($donationForm));

        if (!$markup) {
            return '';
        }

        return '<style class="givewp-embed-skeleton-styles">' . $renderer->css() . '</style>' . $markup;
    }

    /**
     * Return early if we're still inside the editor to avoid server side effects
     *
     * @since 4.7.0
     *
     * @return boolean
     */
    public function isGutenbergEditor(): bool
    {
        return !empty($_REQUEST['post']) || !empty($_REQUEST['action']) || !empty($_REQUEST['_locale']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check for the block editor; it only decides whether to skip rendering and saves nothing.
    }

    /**
     * If the page loads with our receipt route listener args then we need to render the receipt.
     *
     * @since 3.0.0
     */
    protected function shouldDisplayDonationConfirmationReceipt(string $embedId): bool
    {
        $routeListener = new RouteListener(
            'donation-completed',
            'show-donation-confirmation-receipt'
        );

        return $routeListener->isValid($_GET, function ($request) use ($embedId) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only param on a public page that may be cached; it saves nothing, and a nonce would expire in the cache.
            $isset = isset($request['givewp-embed-id'], $request['givewp-receipt-id']);

            return $isset && $request['givewp-embed-id'] === $embedId && DonationConfirmationReceiptViewRouteData::isReceiptIdValid(
                    $request['givewp-receipt-id']
                );
        });
    }

    /**
     * Get the iframe URL.
     * This could either be the donation form view or the donation confirmation receipt view.
     *
     * @since TBD Tell the form when the donor returned from a payment that did not go through.
     * @since 3.0.0
     */
    private function getViewUrl(DonationForm $donationForm, string $embedId): string
    {
        if ($this->shouldDisplayDonationConfirmationReceipt($embedId)) {
            $receiptId = give_clean($_GET['givewp-receipt-id']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- read-only param on a public page that may be cached; it saves nothing, and a nonce would expire in the cache. give_clean() unslashes and sanitizes with sanitize_text_field(), and drops serialized data.

            return (new GenerateDonationConfirmationReceiptViewRouteUrl())($receiptId);
        }

        return $this->getFormViewUrl($donationForm, $this->isFailedPaymentReturn($embedId));
    }

    /**
     * Whether the page loads with the args of DonateControllerData::getFailedUrl() for this embed.
     *
     * @since TBD
     */
    private function isFailedPaymentReturn(string $embedId): bool
    {
        $routeListener = new RouteListener('donation-failed', 'show-donation-form');

        return $routeListener->isValid($_GET, static function ($request) use ($embedId) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only param on a public page that may be cached; it only shows a message and saves nothing.
            return isset($request['givewp-embed-id']) && $request['givewp-embed-id'] === $embedId;
        });
    }

    /**
     * @since TBD Add the payment failed flag.
     * @since 3.4.0
     */
    private function getFormViewUrl(DonationForm $donationForm, bool $paymentFailed = false): string
    {
        return (new GenerateDonationFormViewRouteUrl())($donationForm->id, $paymentFailed);
    }

    /**
     *
     * Load embed givewp script to resize iframe
     * @see        https://github.com/davidjbradshaw/iframe-resizer
     *
     * @since 4.20.0.2 print the site's home URL so the embed script can validate the embed roots it reads.
     * @since 4.19.1 Set explicit versions on the enqueued assets.
     * @since 3.0.0
     */
    protected function loadEmbedScript()
    {
        (new EnqueueScript(
            'givewp-donation-form-embed-app',
            'build/donationFormBlockApp.js',
            GIVE_PLUGIN_DIR,
            GIVE_PLUGIN_URL,
            'give'
        ))
            ->dependencies(['jquery'])
            ->loadInFooter()
            ->enqueue();

        wp_enqueue_style(
            'givewp-donation-form-embed-app',
            GIVE_PLUGIN_URL . 'build/donationFormBlockApp.css',
            [],
            GIVE_VERSION
        );

        (new AddEmbedHomeUrlInlineScript())('givewp-donation-form-embed-app');
    }
}

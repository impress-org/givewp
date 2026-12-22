<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway;

use Exception;
use Give\Donations\Models\Donation;
use Give\Donations\Models\DonationNote;
use Give\Framework\Http\Response\Types\RedirectResponse;
use Give\Framework\PaymentGateways\CommandHandlers\PaymentFailedHandler;
use Give\Framework\PaymentGateways\Commands\GatewayCommand;
use Give\Framework\PaymentGateways\Commands\PaymentFailed;
use Give\Framework\PaymentGateways\Commands\PaymentRefunded;
use Give\Framework\PaymentGateways\Commands\RespondToBrowser;
use Give\Framework\PaymentGateways\Contracts\PaymentGatewayRefundable;
use Give\Framework\PaymentGateways\Exceptions\PaymentGatewayException;
use Give\Framework\PaymentGateways\Log\PaymentGatewayLog;
use Give\Framework\PaymentGateways\PaymentGateway;
use Give\Framework\Support\Scripts\Concerns\HasScriptAssetFile;
use Give\Helpers\Language;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\DataTransferObjects\StripeGatewayData;
use Stripe\Exception\ApiErrorException;

/**
 * @since 3.0.0
 */
class StripePaymentElementGateway extends PaymentGateway implements PaymentGatewayRefundable
{
    use StripePaymentElementRepository;
    use HasScriptAssetFile;

    /**
     * @since TBD
     *
     * @inheritDoc
     */
    public $secureRouteMethods = [
        'handlePaymentReturn',
    ];

    /**
     * @inheritDoc
     */
    public static function id(): string
    {
        return 'stripe_payment_element';
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return self::id();
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return __('Stripe - Payment Element', 'give');
    }

    /**
     * @inheritDoc
     */
    public function getPaymentMethodLabel(): string
    {
        return __('Stripe Payment Element', 'give');
    }

    /**
     * @since 3.1.0 set translations for script
     * @since 3.0.0
     */
    public function enqueueScript(int $formId)
    {
        $assets = $this->getScriptAsset(GIVE_PLUGIN_DIR . 'build/stripePaymentElementGateway.asset.php');
        $handle = $this::id();

        wp_enqueue_script(
            $handle,
            GIVE_PLUGIN_URL . 'build/stripePaymentElementGateway.js',
            $assets['dependencies'],
            $assets['version'],
            true
        );

        Language::setScriptTranslations($handle);
    }

    /**
     * @since 3.0.0
     */
    public function formSettings(int $formId): array
    {
        $this->setUpStripeAppInfo($formId);

        $stripePublishableKey = $this->getStripePublishableKey($formId);
        $stripeConnectedAccountKey = $this->getStripeConnectedAccountKey($formId);

        return [
            'formId' => $formId,
            'stripeKey' => $stripePublishableKey,
            'stripeConnectedAccountId' => $stripeConnectedAccountKey,
        ];
    }

    /**
     * @since TBD Send the donor back through handlePaymentReturn().
     * @since 3.12.1 updated to send billing address details to Stripe
     * @since 3.0.0
     * @inheritDoc
     * @throws ApiErrorException
     */
    public function createPayment(Donation $donation, $gatewayData): GatewayCommand
    {
        /**
         * Initialize the Stripe SDK using Stripe::setAppInfo()
         */
        $this->setUpStripeAppInfo($donation->formId);

        /**
         * Get data from client request
         */
        $stripeGatewayData = StripeGatewayData::fromRequest($gatewayData);

        /**
         * Get or create a Stripe customer
         */
        $customer = $this->getOrCreateStripeCustomerFromDonation(
            $stripeGatewayData->stripeConnectedAccountId,
            $donation
        );


        /**
         * Setup Stripe Payment Intent args
         */
        $intentData = $this->getPaymentIntentDataFromDonation(
            $donation,
            $customer
        );

        /**
         * Generate Payment Intent
         */
        $intent = $this->generateStripePaymentIntent(
            $stripeGatewayData->stripeConnectedAccountId,
            $intentData
        );

        /**
         * Update Donation Meta
         */
        $this->updateDonationMetaFromPaymentIntent($donation, $intent);

        /**
         * Return response to client.
         * 'clientSecret' is required to confirm payment intent on client side.
         * 'returnUrl' is where Stripe sends the donor back, paid or not.
         */
        return new RespondToBrowser([
            'clientSecret' => $intent->client_secret,
            'returnUrl' => $this->getPaymentReturnUrl($donation, $stripeGatewayData),
            'billingDetails' => [
                'name' => trim("$donation->firstName $donation->lastName"),
                'email' => $donation->email,
                'address' => [
                    'city' => $donation->billingAddress->city,
                    'country' => $donation->billingAddress->country,
                    'line1' => $donation->billingAddress->address1,
                    'line2' => $donation->billingAddress->address2,
                    'postal_code' => $donation->billingAddress->zip,
                    'state' => $donation->billingAddress->state,
                ],
            ],
        ]);
    }

    /**
     * The URL Stripe sends the donor back to. Stripe uses the same one whether the payment went through
     * or not, so it has to be a route that can tell them apart.
     *
     * @since TBD
     */
    public function getPaymentReturnUrl(Donation $donation, StripeGatewayData $stripeGatewayData): string
    {
        return $this->generateSecureGatewayRouteUrl('handlePaymentReturn', $donation->id, [
            'donation-id' => $donation->id,
            'success-url' => rawurlencode($stripeGatewayData->successUrl),
            'failed-url' => rawurlencode($stripeGatewayData->failedUrl),
        ]);
    }

    /**
     * Sends a donor who comes back from Stripe to the receipt, or to the form when the payment did not
     * go through. Completing the donation stays with the webhook.
     *
     * @since TBD
     *
     * @throws Exception
     */
    protected function handlePaymentReturn(array $queryParams): RedirectResponse
    {
        $donation = Donation::find((int)$queryParams['donation-id']);

        if (!$donation || !$this->hasReturnedPaymentFailed($donation)) {
            return new RedirectResponse(esc_url_raw($queryParams['success-url']));
        }

        $command = PaymentFailed::make($donation->gatewayTransactionId)
            ->setPaymentNotes(__('Payment failed in Stripe.', 'give'));

        (new PaymentFailedHandler($command))->handle($donation);

        return new RedirectResponse(esc_url_raw($queryParams['failed-url']));
    }

    /**
     * Stripe is asked only while the donation still waits for its payment; the webhook may have been
     * faster. When Stripe cannot be reached the webhook settles the donation later.
     *
     * @since TBD
     */
    private function hasReturnedPaymentFailed(Donation $donation): bool
    {
        if (!$donation->status->isPending() && !$donation->status->isProcessing()) {
            return $donation->status->isFailed();
        }

        try {
            return $this->hasStripePaymentFailed($donation);
        } catch (ApiErrorException $exception) {
            PaymentGatewayLog::error(
                'Could not read the payment of a donor returning from Stripe.',
                ['donationId' => $donation->id, 'error' => $exception->getMessage()]
            );

            return false;
        }
    }

    /**
     * @since 4.19.1 Escape exception message. Add translators comments.
     * @since 4.7.0
     *
     * @throws Exception
     */
    public function refundDonation(Donation $donation): PaymentRefunded
    {
        try {
            $this->setUpStripeAppInfo($donation->formId);
            $refund = $this->refundStripePayment($donation);

            if ($refund->status !== 'succeeded') {
                throw new Exception(__('Refund failed. Please check the Stripe dashboard for more details.', 'give'));
            }

            DonationNote::create([
                'donationId' => $donation->id,
                'content' => sprintf(
                    /* translators: %s: Stripe transaction ID */
                    __('Donation refunded in Stripe for transaction ID: %s', 'give'),
                    $donation->gatewayTransactionId
                ),
            ]);

            return new PaymentRefunded();
        } catch (Exception $e) {
            DonationNote::create([
                'donationId' => $donation->id,
                'content' => sprintf(
                    /* translators: %s: Donation ID */
                    __(
                        'Error! Donation %s was NOT refunded. Find more details on the error in the logs at Donations > Tools > Logs. To refund the donation, use the Stripe dashboard tools.',
                        'give'
                    ),
                    $donation->id
                ),
            ]);

            /* translators: %s: Error message */
            throw new PaymentGatewayException(sprintf(__('Stripe API error: %s', 'give'), $e->getMessage())); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stripe API text shown on the donation form as JSON/text (HandleHttpResponses); esc_html() here would double-encode quotes.
        }
    }
}


<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway;

use Exception;
use Give\Donations\Models\Donation;
use Give\Donations\Models\DonationNote;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Http\Response\Types\RedirectResponse;
use Give\Framework\PaymentGateways\CommandHandlers\PaymentFailedHandler;
use Give\Framework\PaymentGateways\Commands\GatewayCommand;
use Give\Framework\PaymentGateways\Commands\PaymentFailed;
use Give\Subscriptions\Models\Subscription;
use Give\Framework\PaymentGateways\Commands\PaymentRefunded;
use Give\Framework\PaymentGateways\Commands\RespondToBrowser;
use Give\Framework\PaymentGateways\Contracts\PaymentGatewayRefundable;
use Give\Framework\PaymentGateways\Exceptions\PaymentGatewayException;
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
    public $secureRouteMethods = ['handlePaymentReturn'];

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
     * @since TBD Return the donor through a signed route that checks the payment first.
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
         * 'returnUrl' is where Stripe sends the donor, whether the payment went through or not.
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
     * Having this method makes the base class report subscription support, so it is only true when
     * a subscription module is attached.
     *
     * @since TBD
     */
    public function supportsSubscriptions(): bool
    {
        return isset($this->subscriptionModule);
    }

    /**
     * The first donation of a subscription pays through the same Stripe return as a single donation.
     *
     * @since TBD
     *
     * @inheritDoc
     */
    public function createSubscription(Donation $donation, Subscription $subscription, $gatewayData)
    {
        $stripeGatewayData = StripeGatewayData::fromRequest($gatewayData);
        $gatewayData['successUrl'] = rawurlencode($this->getPaymentReturnUrl($donation, $stripeGatewayData));

        return parent::createSubscription($donation, $subscription, $gatewayData);
    }

    /**
     * The URLs go in as they are: the route encodes its own args, and encoding them twice breaks
     * addresses with non-Latin characters.
     *
     * @since TBD
     */
    protected function getPaymentReturnUrl(Donation $donation, StripeGatewayData $stripeGatewayData): string
    {
        // The route only sends donors to this site, so a form embedded on another site returns directly.
        if (!wp_validate_redirect($stripeGatewayData->failedUrl)) {
            return $stripeGatewayData->successUrl;
        }

        return $this->generateSecureGatewayRouteUrl('handlePaymentReturn', $donation->id, [
            'donation-id' => $donation->id,
            'givewp-success-url' => $stripeGatewayData->successUrl,
            'givewp-failed-url' => $stripeGatewayData->failedUrl,
        ]);
    }

    /**
     * Stripe has one return URL for every result, so the result is read from Stripe here. The query
     * args Stripe adds, such as redirect_status, are not signed and are not used.
     *
     * @since TBD
     *
     * @throws Exception
     */
    protected function handlePaymentReturn(array $queryParams): RedirectResponse
    {
        $donation = Donation::find((int)$queryParams['donation-id']);

        if (!$donation || !$this->hasPaymentFailed($donation)) {
            return new RedirectResponse(esc_url_raw($queryParams['givewp-success-url']));
        }

        $command = PaymentFailed::make($donation->gatewayTransactionId)
            ->setPaymentNotes(__('Payment failed in Stripe.', 'give'));

        (new PaymentFailedHandler($command))->handle($donation);

        return new RedirectResponse(esc_url_raw($queryParams['givewp-failed-url']));
    }

    /**
     * Only an unpaid donation needs an answer from Stripe. This also keeps a reopened link from
     * sending a request each time.
     *
     * @since TBD
     */
    private function hasPaymentFailed(Donation $donation): bool
    {
        if ($donation->gatewayId !== self::id()) {
            return false;
        }

        if ($donation->status->isOneOf(DonationStatus::PENDING(), DonationStatus::PROCESSING())) {
            return $this->hasStripePaymentFailed($donation);
        }

        return $donation->status->isFailed();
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


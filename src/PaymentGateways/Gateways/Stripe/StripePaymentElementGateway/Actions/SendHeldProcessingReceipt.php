<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Actions;

use DateTime;
use Give\Donations\Models\Donation;
use Give\Email\Notifications\DonationProcessingReceipt;
use Give\Log\Log;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Listeners\StripeWebhookListenerRepository;
use Stripe\Exception\ApiErrorException;
use Stripe\HttpClient\CurlClient;
use Stripe\PaymentIntent;
use Throwable;

/**
 * @since TBD
 */
class SendHeldProcessingReceipt
{
    use StripeWebhookListenerRepository;

    private const TIMEOUT_IN_SECONDS = 10;

    private const RETURN_WINDOW = '-7 days';

    /**
     * Next actions that the donor completes later, away from the donation form. Redirects and card
     * authentication are not here: until they finish, nothing is on its way.
     */
    private const DELAYED_NEXT_ACTIONS = [
        'verify_with_microdeposits',
        'boleto_display_details',
        'konbini_display_details',
        'multibanco_display_details',
        'oxxo_display_details',
        'display_bank_transfer_instructions',
    ];

    /**
     * Send the held receipt once Stripe has accepted the payment. The state is read from Stripe:
     * webhooks can arrive late and the return URL is public.
     *
     * @since TBD
     *
     * @throws ApiErrorException
     */
    public function __invoke(Donation $donation): void
    {
        $hold = give(HoldProcessingReceipt::class);

        if (!$this->isWaiting($donation, $hold)) {
            return;
        }

        $paymentIntent = $this->retrievePaymentIntent($donation);

        if (!$this->isAccepted($paymentIntent)) {
            return;
        }

        // Read again: the success webhook may have completed the donation during the Stripe request.
        $current = Donation::find($donation->id);

        if (
            !$current
            || !$current->status->isProcessing()
            || !$this->matchesDonationAmount($paymentIntent, $current)
            || !$hold->release($current->id)
        ) {
            return;
        }

        DonationProcessingReceipt::get_instance()->sendHeldReceipt($current->id);
    }

    /**
     * A left checkout stays held for good, so old receipt pages do not ask Stripe anymore. The
     * receipt page must render even when Stripe or the email fails.
     *
     * @since TBD
     */
    public function onDonorReturn(Donation $donation): void
    {
        if ($donation->createdAt < new DateTime(self::RETURN_WINDOW)) {
            return;
        }

        try {
            $this($donation);
        } catch (Throwable $exception) {
            Log::warning('The held Donation Processing Receipt was not sent', [
                'donationId' => $donation->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @since TBD
     */
    private function isWaiting(Donation $donation, HoldProcessingReceipt $hold): bool
    {
        return $this->shouldProcessDonation($donation)
            && $donation->gatewayTransactionId
            && $donation->status->isProcessing()
            && $hold->isHeld($donation->id);
    }

    /**
     * The gateway creates the PaymentIntent from the donation amount, so any difference means the
     * PaymentIntent is not the one this donation was charged with.
     *
     * @since TBD
     */
    private function matchesDonationAmount(PaymentIntent $paymentIntent, Donation $donation): bool
    {
        return (int)$paymentIntent->amount === (int)$donation->amount->formatToMinorAmount()
            && strtoupper((string)$paymentIntent->currency) === $donation->amount->getCurrency()->getCode();
    }

    /**
     * @since TBD
     */
    private function isAccepted(PaymentIntent $paymentIntent): bool
    {
        if (in_array($paymentIntent->status, [PaymentIntent::STATUS_PROCESSING, PaymentIntent::STATUS_SUCCEEDED], true)) {
            return true;
        }

        return $paymentIntent->status === PaymentIntent::STATUS_REQUIRES_ACTION
            && in_array($paymentIntent->next_action->type ?? null, self::DELAYED_NEXT_ACTIONS, true);
    }

    /**
     * @since TBD
     *
     * @throws ApiErrorException
     */
    protected function retrievePaymentIntent(Donation $donation): PaymentIntent
    {
        give_stripe_set_app_info($donation->formId);

        $client = CurlClient::instance();
        $previousTimeout = $client->getTimeout();
        $client->setTimeout(self::TIMEOUT_IN_SECONDS);

        try {
            return PaymentIntent::retrieve(
                $donation->gatewayTransactionId,
                $this->getStripeRequestOptions($donation->formId)
            );
        } finally {
            $client->setTimeout($previousTimeout);
        }
    }
}

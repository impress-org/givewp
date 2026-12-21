<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Actions;

use DateTime;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Email\Notifications\DonationProcessingReceipt;
use Give\Log\Log;
use Give\PaymentGateways\Gateways\Stripe\Actions\PaymentIntentMatchesDonation;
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
            || !give(PaymentIntentMatchesDonation::class)($paymentIntent, $current)
            || !$hold->release($current->id)
        ) {
            return;
        }

        // A status saved before the release finds no hold, so read it once more. Failed and the like
        // send nothing. Complete still gets the receipt, as nothing else will send it now.
        $released = Donation::find($current->id);

        if (!$released || !($released->status->isProcessing() || $released->status->isComplete())) {
            return;
        }

        DonationProcessingReceipt::get_instance()->sendHeldReceipt($released);
    }

    /**
     * The hold ends when the donation leaves Processing. A completed donation still gets the receipt,
     * so a success webhook that beats the donor's return does not swallow it.
     *
     * The parameters have no types: Give lets a URL trigger this hook.
     *
     * @since TBD
     */
    public function onStatusChange($donationId, $newStatus = '', $oldStatus = ''): void
    {
        if ($oldStatus !== DonationStatus::PROCESSING || !give(HoldProcessingReceipt::class)->release((int)$donationId)) {
            return;
        }

        $donation = Donation::find((int)$donationId);

        if ($newStatus === DonationStatus::COMPLETE && $donation) {
            DonationProcessingReceipt::get_instance()->sendHeldReceipt($donation);
        }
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

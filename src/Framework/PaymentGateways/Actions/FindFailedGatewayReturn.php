<?php

namespace Give\Framework\PaymentGateways\Actions;

use Give\Donations\Models\Donation;
use Give\Framework\PaymentGateways\Contracts\PaymentGatewayReturnVerifiable;
use Give\Log\Log;
use Throwable;

/**
 * @since TBD
 */
class FindFailedGatewayReturn
{
    /**
     * @since TBD
     *
     * @return Donation|null The donation of a return whose payment attempt failed.
     */
    public function __invoke(array $queryParams): ?Donation
    {
        foreach ($this->getReturnVerifiableGateways() as $gateway) {
            $donation = $gateway->findReturnedDonation($queryParams);

            if ($donation && $donation->gatewayId === $gateway::id()) {
                return $this->hasFailed($gateway, $donation) ? $donation : null;
            }
        }

        return null;
    }

    /**
     * @since TBD
     *
     * @return PaymentGatewayReturnVerifiable[]
     */
    private function getReturnVerifiableGateways(): array
    {
        $verifiableClasses = array_filter(give()->gateways->getPaymentGateways(), static function (string $class) {
            return is_subclass_of($class, PaymentGatewayReturnVerifiable::class);
        });

        return array_map(static function (string $class) {
            return give($class);
        }, array_values($verifiableClasses));
    }

    /**
     * Never throws: this runs on the page a donor lands on after paying.
     *
     * @since TBD
     */
    private function hasFailed(PaymentGatewayReturnVerifiable $gateway, Donation $donation): bool
    {
        $status = $donation->status;

        // A stored failure is verified too: anyone holding the return URL can get here, and a failure puts the subscription on hold.
        if (!$status->isPending() && !$status->isProcessing() && !$status->isFailed()) {
            return false;
        }

        try {
            return $gateway->hasPaymentAttemptFailed($donation);
        } catch (Throwable $exception) {
            Log::error('Gateway return: could not check the payment', [
                'donation' => $donation->id,
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}

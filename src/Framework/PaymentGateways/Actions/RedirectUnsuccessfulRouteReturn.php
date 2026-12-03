<?php

namespace Give\Framework\PaymentGateways\Actions;

use Give\Donations\Models\Donation;
use Give\Framework\Http\Response\Types\RedirectResponse;
use Give\Framework\PaymentGateways\DataTransferObjects\GatewayRouteData;
use Give\Framework\PaymentGateways\PaymentGateway;

/**
 * @since TBD
 */
class RedirectUnsuccessfulRouteReturn
{
    /**
     * @since TBD
     *
     * @param mixed $response What the gateway's route method returned.
     *
     * @return mixed The same response, or a redirect to the Failure Page.
     */
    public function __invoke($response, PaymentGateway $gateway, GatewayRouteData $data)
    {
        if (!$response instanceof RedirectResponse || !$this->isSignedRoute($gateway, $data)) {
            return $response;
        }

        $donation = $this->findUnsuccessfulDonation($gateway, (int)$data->routeSignatureId);

        if (!$donation) {
            return $response;
        }

        $failurePageUrl = (new GetPublishedFailurePageUrl())();

        if (!$failurePageUrl) {
            return $response;
        }

        return new RedirectResponse($this->filterUrl($failurePageUrl, $donation, $response));
    }

    /**
     * Only a signed route tells us reliably which donation the donor is returning from.
     *
     * @since TBD
     */
    private function isSignedRoute(PaymentGateway $gateway, GatewayRouteData $data): bool
    {
        return in_array($data->gatewayMethod, $gateway->secureRouteMethods, true);
    }

    /**
     * @since TBD
     */
    private function findUnsuccessfulDonation(PaymentGateway $gateway, int $donationId): ?Donation
    {
        $donation = Donation::find($donationId);

        if (!$donation || $donation->gatewayId !== $gateway::id()) {
            return null;
        }

        $status = $donation->status;

        return $status->isFailed() || $status->isCancelled() || $status->isAbandoned() ? $donation : null;
    }

    /**
     * @since TBD
     */
    private function filterUrl(string $failurePageUrl, Donation $donation, RedirectResponse $response): string
    {
        /**
         * Return the gateway's own URL to keep the donor going there. An empty or non-string value does the same.
         *
         * @since TBD
         *
         * @param string   $failurePageUrl
         * @param Donation $donation
         * @param string   $gatewayUrl     Where the gateway wanted to send the donor.
         */
        $url = apply_filters(
            'givewp_unsuccessful_donation_redirect_url',
            $failurePageUrl,
            $donation,
            $response->getTargetUrl()
        );

        return is_string($url) && $url !== '' ? $url : $response->getTargetUrl();
    }
}

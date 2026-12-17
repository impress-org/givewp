<?php

namespace Give\Framework\PaymentGateways\Routes;

use Give\Framework\PaymentGateways\Actions\RedirectUnsuccessfulRouteReturn;
use Give\Framework\PaymentGateways\DataTransferObjects\GatewayRouteData;
use Give\Framework\PaymentGateways\Exceptions\PaymentGatewayException;
use Give\Framework\PaymentGateways\Log\PaymentGatewayLog;
use Give\Framework\PaymentGateways\PaymentGateway;
use Give\Framework\PaymentGateways\PaymentGatewayRegister;
use Give\Framework\PaymentGateways\Traits\HandleHttpResponses;

use function Give\Framework\Http\Response\response;

/**
 * @since 2.18.0
 */
class GatewayRoute
{
    use HandleHttpResponses;

    /**
     * This is our entry point into the Gateway Routing system.
     *
     * @since 4.21.0.2 ask the gateway which route methods are secure, including those of its subscription module
     * @since 2.19.0 - validate secureRouteMethods
     * @since 2.18.0
     *
     * @return void
     *
     * @throws PaymentGatewayException
     */
    public function __invoke()
    {
        if ($this->isValidListener()) {
            /** @var PaymentGatewayRegister $paymentGatewaysRegister */
            $paymentGatewaysRegister = give(PaymentGatewayRegister::class);

            // get all registered gateways
            $paymentGateways = $paymentGatewaysRegister->getPaymentGateways();

            // get all registered gateway ids
            $gatewayIds = array_keys($paymentGateways);

            // make sure required params are valid
            if (!$this->isValidRequest($gatewayIds)) {
                throw new PaymentGatewayException('This route is not valid.');
            }

            // create DTO from GET request
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- gateway return and callback route; secure methods are verified by validateSignature() and the rest cannot send a WordPress nonce.
            $data = GatewayRouteData::fromRequest(give_clean($_GET));

            /**
             * Get the PaymentGateway instance
             *
             * @var PaymentGateway $gateway
             */
            $gateway = give($paymentGateways[$data->gatewayId]);

            if (!$gateway->supportsMethodRoute($data->gatewayMethod)) {
                throw new PaymentGatewayException('The gateway method does not exist.');
            }

            if ($gateway->isSecureRouteMethod($data->gatewayMethod)) {
                $this->validateSignature($data->routeSignature, $data);
            }

            // Navigate to our payment gateway api to handle calling the gateway's method
            $this->handleGatewayRouteMethod($gateway, $data);

            exit;
        }
    }

    /**
     * Check if the request is valid
     *
     * @since 2.19.0 remove required check give-donation-id
     *
     * @since 2.18.0
     *
     * @param array $gatewayIds
     *
     * @return bool
     *
     * @example ?give-listener=give-gateway&give-gateway-id=test-gateway&give-donation-id=1&give-gateway-method=returnFromOffsiteRedirect
     *
     */
    private function isValidRequest($gatewayIds)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- gateway return and callback route; secure methods are verified by validateSignature() and the rest cannot send a WordPress nonce.
        $isset = isset($_GET['give-gateway-id'], $_GET['give-gateway-method']);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same gateway route request as the line above.
        $idValid = in_array($_GET['give-gateway-id'], $gatewayIds, true);

        return $isset && $idValid;
    }

    /**
     * Check if the listener is valid
     *
     * @since 2.18.0
     *
     * @return bool
     */
    private function isValidListener()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- gateway return and callback route; secure methods are verified by validateSignature() and the rest cannot send a WordPress nonce.
        return isset($_GET['give-listener']) && $_GET['give-listener'] === 'give-gateway';
    }

    /**
     * Validate signature using nonces
     *
     * @since 4.16.8 verify the route's own query args against the signature
     * @since 2.19.5 replace nonce with hash
     * @since 2.19.4 replace RouteSignature args with unique donationId
     * @since 2.19.0
     *
     * @param string $routeSignature
     * @param GatewayRouteData $data
     *
     * @return void
     */
    private function validateSignature($routeSignature, GatewayRouteData $data)
    {
        $signature = RouteSignature::fromRouteData($data);

        if (!$signature->isValid($routeSignature)) {
            PaymentGatewayLog::error(
                'Invalid Secure Route',
                [
                    'routeSignature' => $routeSignature,
                    'signature' => $signature,
                    'signatureString' => $signature->toString(),
                    'signatureHash' => $signature->toHash(),
                    'signatureExpiration' => $signature->expiration,
                    'data' => $data
                ]
            );

            wp_die('Forbidden', 403);
        }
    }

    /**
     * Handle gateway route method
     *
     * @since TBD Send a failed or cancelled donor to the Failure Page.
     * @since 2.19.0 - replace $donationId with $queryParams array
     * @since 2.19.0 Record gateway id, callback method name and query params in log.
     * @since 2.18.0
     */
    private function handleGatewayRouteMethod(PaymentGateway $gateway, GatewayRouteData $data)
    {
        try {
            $this->handleResponse($this->getRouteResponse($gateway, $data));
        } catch (PaymentGatewayException $paymentGatewayException) {
            $this->handleResponse(response()->json($paymentGatewayException->getMessage()));
        } catch (\Exception $exception) {
            $this->handleUnexpectedError($exception, $gateway, $data);
        }
    }

    /**
     * @since TBD
     *
     * @throws \Exception
     */
    private function getRouteResponse(PaymentGateway $gateway, GatewayRouteData $data)
    {
        $response = $gateway->callRouteMethod($data->gatewayMethod, $data->queryParams);

        return (new RedirectUnsuccessfulRouteReturn())($response, $gateway, $data);
    }

    /**
     * @since TBD
     */
    private function handleUnexpectedError(\Exception $exception, PaymentGateway $gateway, GatewayRouteData $data): void
    {
        PaymentGatewayLog::error(
            $exception->getMessage(),
            [
                'Payment Gateway' => $gateway::id(),
                'Payment Gateway Method' => $data->gatewayMethod,
                'Query Params' => $data->queryParams,
            ]
        );

        $this->handleResponse(
            response()->json(
                __(
                    'An unexpected error occurred while processing your donation.  Please try again or contact us to help resolve.',
                    'give'
                )
            )
        );
    }
}

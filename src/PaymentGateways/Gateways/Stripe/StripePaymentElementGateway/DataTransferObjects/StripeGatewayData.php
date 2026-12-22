<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\DataTransferObjects;

class StripeGatewayData
{
    /**
     * @var string
     */
    public $stripeConnectedAccountId;
    /**
     * @var string
     */
    public $successUrl;
    /**
     * @var string
     */
    public $failedUrl;
    /**
     * @var string
     */
    public $stripePaymentMethod;
    /**
     * @var bool
     */
    public $stripePaymentMethodIsCreditCard;

    /**
     * @since TBD Add the failed URL.
     * @since 3.0.0
     *
     * @param array{stripeConnectedAccountId: string, stripePaymentMethod: string, stripePaymentMethodIsCreditCard: bool, successUrl: string, failedUrl?: string} $request
     * @return StripeGatewayData
     */
    public static function fromRequest(array $request): StripeGatewayData
    {
        $self = new self();
        $self->stripePaymentMethod = $request['stripePaymentMethod'];
        $self->stripePaymentMethodIsCreditCard = $request['stripePaymentMethodIsCreditCard'];
        $self->stripeConnectedAccountId = $request['stripeConnectedAccountId'];
        $self->successUrl = rawurldecode($request['successUrl']);
        // Only data built outside a donation form has no failed URL.
        $self->failedUrl = isset($request['failedUrl'])
            ? rawurldecode($request['failedUrl'])
            : give_get_failed_transaction_uri();

        return $self;
    }
}
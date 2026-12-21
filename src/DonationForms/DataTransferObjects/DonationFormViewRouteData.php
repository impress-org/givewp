<?php

namespace Give\DonationForms\DataTransferObjects;

/**
 * @since 3.0.0
 */
class DonationFormViewRouteData
{
    /**
     * @var int
     */
    public $formId;

    /**
     * @since TBD
     *
     * @var bool Whether the donor returned from a payment that did not go through.
     */
    public $paymentFailed = false;

    /**
     * @since TBD Read the payment-failed flag.
     * @since 3.0.0
     */
    public static function fromRequest(array $request): self
    {
        $self = new self();

        $self->formId = (int)$request['form-id'];
        $self->paymentFailed = !empty($request['payment-failed']);

        return $self;
    }
}

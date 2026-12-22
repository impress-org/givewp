<?php

namespace Give\DonationForms\Actions;


use Give\Framework\Routes\Route;

/**
 * @since 3.0.0
 */
class GenerateDonationFormViewRouteUrl
{
    /**
     * @since TBD Add the option to show that the donor's payment did not go through.
     * @since 3.0.0
     */
    public function __invoke(int $formId, bool $paymentFailed = false): string
    {
        $args = [
            'form-id' => $formId
        ];

        if ($paymentFailed) {
            $args['payment-failed'] = 1;
        }

        return esc_url_raw(Route::url('donation-form-view', $args));
    }
}

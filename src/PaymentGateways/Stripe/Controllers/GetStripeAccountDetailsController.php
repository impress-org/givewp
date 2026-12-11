<?php

namespace Give\PaymentGateways\Stripe\Controllers;

use Give\Framework\Exceptions\Primitives\InvalidArgumentException;
use Give\PaymentGateways\Stripe\DataTransferObjects\GetStripeAccountDetailsDto;
use Give\PaymentGateways\Stripe\Repositories\AccountDetail;
use Give\PaymentGateways\Stripe\SecretKeys\SecretKeyStorage;

/**
 * Class GetStripeAccountDetailsController
 * @package Give\PaymentGateways\Stripe\Controllers
 *
 * @since 2.13.0
 */
class GetStripeAccountDetailsController
{
    /**
     * @var AccountDetail
     */
    private $accountDetailServiceProvider;

    /**
     * @since 2.13.3
     *
     * @param AccountDetail $accountDetailServiceProvider
     */
    public function __construct(AccountDetail $accountDetailServiceProvider)
    {
        $this->accountDetailServiceProvider = $accountDetailServiceProvider;
    }

    /**
     * @since 4.21.0.1 Return the secret keys masked.
     * @since 2.13.3
     */
    public function __invoke()
    {
        $this->validateRequest();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only admin AJAX behind manage_give_settings; it returns account details with the secret keys masked and changes nothing.
        $requestedData = GetStripeAccountDetailsDto::fromArray(give_clean($_POST));

        try {
            $accountDetail = $this->accountDetailServiceProvider
                ->getAccountDetailBySlug($requestedData->accountSlug)
                ->toArray();
        } catch (InvalidArgumentException $e) {
            wp_send_json_error();

            return;
        }

        foreach (SecretKeyStorage::FIELDS as $field) {
            $accountDetail[$field] = SecretKeyStorage::mask($accountDetail[$field]);
        }

        wp_send_json_success($accountDetail);
    }

    /**
     * @since 2.13.0
     */
    private function validateRequest()
    {
        if ( ! current_user_can('manage_give_settings')) {
            die();
        }
    }
}

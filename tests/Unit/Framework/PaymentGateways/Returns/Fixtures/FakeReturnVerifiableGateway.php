<?php

namespace Give\Tests\Unit\Framework\PaymentGateways\Returns\Fixtures;

use Exception;
use Give\Donations\Models\Donation;
use Give\Framework\PaymentGateways\Contracts\PaymentGatewayReturnVerifiable;
use Give\PaymentGateways\Gateways\TestGateway\TestGateway;

/**
 * @since TBD
 */
class FakeReturnVerifiableGateway extends TestGateway implements PaymentGatewayReturnVerifiable
{
    /**
     * @var bool|Exception What the provider answers.
     */
    public static $providerAnswer = true;

    /**
     * @var int
     */
    public static $providerCalls = 0;

    /**
     * @var callable|null Runs while the provider is asked, to act as a request arriving at that moment.
     */
    public static $duringProviderCall;

    /**
     * @since TBD
     */
    public static function id(): string
    {
        return 'fake-return-gateway';
    }

    /**
     * @since TBD
     */
    public function getId(): string
    {
        return self::id();
    }

    /**
     * @since TBD
     */
    public function findReturnedDonation(array $queryParams): ?Donation
    {
        return isset($queryParams['fake-donation']) ? Donation::find((int)$queryParams['fake-donation']) : null;
    }

    /**
     * @since TBD
     *
     * @throws Exception
     */
    public function hasPaymentAttemptFailed(Donation $donation): bool
    {
        self::$providerCalls++;

        if (self::$duringProviderCall) {
            (self::$duringProviderCall)($donation);
        }

        if (self::$providerAnswer instanceof Exception) {
            throw self::$providerAnswer;
        }

        return self::$providerAnswer;
    }
}

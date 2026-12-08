<?php

namespace Give\Tests\Unit\DonationForms\Rules;

use Give\DonationForms\Rules\LevelAmount;
use Give\Tests\TestCase;
use Give\Tests\Unit\DonationForms\TestTraits\HasValidationRules;

/**
 * @since 4.20.0.2
 * @covers Give\DonationForms\Rules\LevelAmount
 */
class TestLevelAmountRule extends TestCase
{
    use HasValidationRules;

    /**
     * @since 4.20.0.2
     */
    public function testPassesWhenAmountMatchesTheClaimedLevelsPrice(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0]);

        self::assertValidationRulePassed($rule, 100, 'amount', ['currency' => 'USD', 'levelId' => '3']);
        self::assertValidationRulePassed($rule, '10.00', 'amount', ['currency' => 'USD', 'levelId' => '0']);
    }

    /**
     * @since 4.20.0.2
     */
    public function testFailsWhenAmountDoesNotMatchTheClaimedLevelsPrice(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0]);

        self::assertValidationRuleFailed($rule, 10.01, 'amount', ['currency' => 'USD', 'levelId' => '3']);
    }

    /**
     * @since 4.20.0.2
     */
    public function testFailsWhenTheClaimedLevelIdDoesNotExist(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0]);

        self::assertValidationRuleFailed($rule, 10.0, 'amount', ['currency' => 'USD', 'levelId' => '9']);
    }

    /**
     * @since 4.20.0.2
     */
    public function testPassesWhenLevelIdIsCustomAndCustomAmountsAreEnabled(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0], true);

        self::assertValidationRulePassed($rule, 10.01, 'amount', ['currency' => 'USD', 'levelId' => 'custom']);
    }

    /**
     * @since 4.20.0.2
     */
    public function testFailsWhenLevelIdIsCustomAndCustomAmountsAreDisabled(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0], false);

        self::assertValidationRuleFailed($rule, 10.01, 'amount', ['currency' => 'USD', 'levelId' => 'custom']);
    }
}

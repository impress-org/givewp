<?php

namespace Give\Tests\Unit\DonationForms\Rules;

use Give\DonationForms\Rules\LevelAmount;
use Give\Tests\TestCase;
use Give\Tests\Unit\DonationForms\TestTraits\HasValidationRules;

/**
 * @since TBD
 * @covers Give\DonationForms\Rules\LevelAmount
 */
class TestLevelAmountRule extends TestCase
{
    use HasValidationRules;

    /**
     * @since TBD
     */
    public function testPassesWhenAmountMatchesTheClaimedLevelsPrice(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0]);

        self::assertValidationRulePassed($rule, 100, 'amount', ['currency' => 'USD', 'levelId' => '3']);
        self::assertValidationRulePassed($rule, '10.00', 'amount', ['currency' => 'USD', 'levelId' => '0']);
    }

    /**
     * @since TBD
     */
    public function testFailsWhenAmountDoesNotMatchTheClaimedLevelsPrice(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0]);

        self::assertValidationRuleFailed($rule, 10.01, 'amount', ['currency' => 'USD', 'levelId' => '3']);
    }

    /**
     * @since TBD
     */
    public function testFailsWhenTheClaimedLevelIdDoesNotExist(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0]);

        self::assertValidationRuleFailed($rule, 10.0, 'amount', ['currency' => 'USD', 'levelId' => '9']);
    }

    /**
     * @since TBD
     */
    public function testPassesWhenLevelIdIsCustomAndCustomAmountsAreEnabled(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0], true);

        self::assertValidationRulePassed($rule, 10.01, 'amount', ['currency' => 'USD', 'levelId' => 'custom']);
    }

    /**
     * @since TBD
     */
    public function testFailsWhenLevelIdIsCustomAndCustomAmountsAreDisabled(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0], false);

        self::assertValidationRuleFailed($rule, 10.01, 'amount', ['currency' => 'USD', 'levelId' => 'custom']);
    }
}

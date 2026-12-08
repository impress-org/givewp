<?php

namespace Give\Tests\Unit\DonationForms\Rules;

use Give\DonationForms\Rules\LevelAmount;
use Give\Framework\FieldsAPI\Properties\DonationForm\CurrencySwitcherSetting;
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

    /**
     * @since TBD
     */
    public function testFailsWhenAmountIsBelowTheClaimedLevelsPriceInTheBaseCurrency(): void
    {
        $rule = new LevelAmount([10.0, 25.0, 50.0, 100.0]);

        self::assertValidationRuleFailed($rule, '99.99', 'amount', ['currency' => 'USD', 'levelId' => '3']);
    }

    /**
     * @since TBD
     */
    public function testAcceptsTheConvertedPriceWithinOneMinorUnit(): void
    {
        $rule = $this->ruleWithSwitcher([10.0], new CurrencySwitcherSetting('EUR', 0.92));

        self::assertValidationRulePassed($rule, '9.2', 'amount', ['currency' => 'EUR', 'levelId' => '0']);
        self::assertValidationRulePassed($rule, '9.19', 'amount', ['currency' => 'EUR', 'levelId' => '0']);
        self::assertValidationRuleFailed($rule, '9.18', 'amount', ['currency' => 'EUR', 'levelId' => '0']);
        self::assertValidationRuleFailed($rule, '10', 'amount', ['currency' => 'EUR', 'levelId' => '0']);
    }

    /**
     * @since TBD
     */
    public function testAcceptsTheUnroundedConvertedPriceTheBrowserSubmits(): void
    {
        $rule = $this->ruleWithSwitcher([3.0], new CurrencySwitcherSetting('EUR', 1.1));

        self::assertValidationRulePassed($rule, '3.3000000000000003', 'amount', ['currency' => 'EUR', 'levelId' => '0']);
    }

    /**
     * @since TBD
     */
    public function testConvertsToACurrencyWithoutDecimals(): void
    {
        $rule = $this->ruleWithSwitcher([12.5], new CurrencySwitcherSetting('JPY', 151.234, [], 3));

        self::assertValidationRulePassed($rule, '1890', 'amount', ['currency' => 'JPY', 'levelId' => '0']);
        self::assertValidationRuleFailed($rule, '1888', 'amount', ['currency' => 'JPY', 'levelId' => '0']);
    }

    /**
     * @since TBD
     */
    public function testFailsForANonBaseCurrencyWithoutAnExchangeRate(): void
    {
        $rule = $this->ruleWithSwitcher([10.0, 25.0, 50.0, 100.0], new CurrencySwitcherSetting('JPY', 0));

        self::assertValidationRuleFailed($rule, '100', 'amount', ['currency' => 'JPY', 'levelId' => '3']);
    }

    /**
     * @since TBD
     */
    public function testAsksTheDonorToReloadTheFormWhenAConvertedPriceDoesNotMatch(): void
    {
        $rule = $this->ruleWithSwitcher([10.0, 25.0], new CurrencySwitcherSetting('EUR', 0.92));

        self::assertStringContainsString('reload the form', $this->failureMessage($rule, '9.00', 'EUR'));
    }

    /**
     * @since TBD
     */
    public function testKeepsThePriceMessageForTheBaseCurrencyAndFormsWithoutCurrencySwitcher(): void
    {
        $withSwitcher = $this->ruleWithSwitcher([10.0, 25.0], new CurrencySwitcherSetting('EUR', 0.92));
        $withoutSwitcher = new LevelAmount([10.0, 25.0]);

        self::assertStringContainsString('must match the price', $this->failureMessage($withSwitcher, '9.00', 'USD'));
        self::assertStringContainsString('must match the price', $this->failureMessage($withoutSwitcher, '9.00', 'USD'));
    }

    /**
     * @since TBD
     */
    public function testRequiresTheExactBasePriceWhenTheBaseCurrencySettingHoldsARateOfOne(): void
    {
        $rule = $this->ruleWithSwitcher(
            [10.0, 25.0, 50.0, 100.0],
            new CurrencySwitcherSetting('USD', 1),
            new CurrencySwitcherSetting('EUR', 0.92)
        );

        self::assertValidationRulePassed($rule, '100', 'amount', ['currency' => 'USD', 'levelId' => '3']);
        self::assertValidationRuleFailed($rule, '99.99', 'amount', ['currency' => 'USD', 'levelId' => '3']);
    }

    /**
     * @since TBD
     */
    public function testRequiresTheExactBasePriceForTheBaseCurrencySetting(): void
    {
        $rule = $this->ruleWithSwitcher(
            [10.0, 25.0, 50.0, 100.0],
            new CurrencySwitcherSetting('USD', 0),
            new CurrencySwitcherSetting('EUR', 0.92)
        );

        self::assertValidationRulePassed($rule, '100', 'amount', ['currency' => 'USD', 'levelId' => '3']);
        self::assertValidationRuleFailed($rule, '99.99', 'amount', ['currency' => 'USD', 'levelId' => '3']);
        self::assertValidationRuleFailed($rule, '10.01', 'amount', ['currency' => 'USD', 'levelId' => '3']);
    }

    /**
     * @since TBD
     */
    public function testRequiresTheExactBasePriceForACurrencyWithoutASetting(): void
    {
        $rule = $this->ruleWithSwitcher([10.0, 25.0, 50.0, 100.0], new CurrencySwitcherSetting('EUR', 0.92));

        self::assertValidationRulePassed($rule, '100', 'amount', ['currency' => 'GBP', 'levelId' => '3']);
        self::assertValidationRuleFailed($rule, '99.99', 'amount', ['currency' => 'GBP', 'levelId' => '3']);
    }

    /**
     * @since TBD
     */
    public function testWithCurrencySwitcherSettingsDoesNotChangeTheOriginalRule(): void
    {
        $rule = new LevelAmount([10.0]);

        $rule->withCurrencySwitcherSettings('USD', new CurrencySwitcherSetting('EUR', 0.92));

        self::assertValidationRuleFailed($rule, '9.2', 'amount', ['currency' => 'EUR', 'levelId' => '0']);
        self::assertValidationRulePassed($rule, '10', 'amount', ['currency' => 'EUR', 'levelId' => '0']);
    }

    /**
     * @since TBD
     *
     * @param float[] $levels
     */
    private function ruleWithSwitcher(array $levels, CurrencySwitcherSetting ...$settings): LevelAmount
    {
        return (new LevelAmount($levels))->withCurrencySwitcherSettings('USD', ...$settings);
    }

    /**
     * The message the rule fails with for a level 0 claim.
     */
    private function failureMessage(LevelAmount $rule, string $amount, string $currency): string
    {
        $message = '';

        $rule($amount, static function (string $error) use (&$message) {
            $message = $error;
        }, 'amount', ['currency' => $currency, 'levelId' => '0']);

        return $message;
    }
}

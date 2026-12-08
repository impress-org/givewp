<?php

namespace Give\DonationForms\Rules;

use Closure;
use Give\DonationForms\Rules\Concerns\ParsesAmountAsMoney;
use Give\Framework\FieldsAPI\Properties\DonationForm\CurrencySwitcherSetting;
use Give\Vendors\StellarWP\Validation\Contracts\ValidationRule;

use function is_numeric;

/**
 * Requires the submitted amount to match the price of the donation level the submitted levelId identifies,
 * for a donation amount block configured with preset levels. In the base currency the match must be exact.
 * When the form uses Currency Switcher, the price is the level price converted with the exchange rate of the
 * submitted currency, matched within one minor unit of that currency. When the block allows custom amounts,
 * submitting levelId "custom" leaves the amount unconstrained by this rule, since that value identifies a
 * donor-entered amount rather than a claim on one of the preset levels. When it does not, "custom" is not a
 * valid level and must match a preset price too.
 *
 * @since 4.20.0.2
 */
class LevelAmount implements ValidationRule
{
    use ParsesAmountAsMoney;

    /**
     * @var float[] Level index => price, as configured on the block.
     */
    protected $levels;

    /**
     * @var bool Whether the block lets the donor enter a custom amount.
     */
    protected $customAmountEnabled;

    /**
     * @var string The form's base currency, the one the level prices are in.
     */
    protected $baseCurrency = '';

    /**
     * @var CurrencySwitcherSetting[] Currency code => Currency Switcher setting.
     */
    protected $currencySettings = [];

    /**
     * @since 4.20.0.2
     *
     * @param float[] $levels Level index => price, as configured on the block.
     * @param bool $customAmountEnabled Whether the block lets the donor enter a custom amount.
     */
    public function __construct(array $levels, bool $customAmountEnabled = false)
    {
        $this->levels = $levels;
        $this->customAmountEnabled = $customAmountEnabled;
    }

    /**
     * @inheritDoc
     */
    public static function id(): string
    {
        return 'levelAmount';
    }

    /**
     * @inheritDoc
     */
    public static function fromString(?string $options = null): ValidationRule
    {
        return new self([]);
    }

    /**
     * Returns a copy of the rule that converts the level prices with the form's Currency Switcher exchange rates.
     *
     * @since TBD
     *
     * @param string $baseCurrency The form's base currency, the one the level prices are in.
     */
    public function withCurrencySwitcherSettings(string $baseCurrency, CurrencySwitcherSetting ...$settings): self
    {
        $rule = clone $this;
        $rule->baseCurrency = $baseCurrency;
        $rule->currencySettings = [];

        foreach ($settings as $setting) {
            $rule->currencySettings[$setting->getId()] = $setting;
        }

        return $rule;
    }

    /**
     * @since 4.20.0.2 Compare with the level price converted to the submitted currency when the form uses Currency Switcher,
     *                 and ask the donor to reload the form when a converted price does not match.
     */
    public function __invoke($value, Closure $fail, string $key, array $values)
    {
        $levelId = $values['levelId'] ?? null;

        if (!is_numeric($value) || ($levelId === 'custom' && $this->customAmountEnabled)) {
            return;
        }

        $currency = $this->submittedCurrency($values);

        if (!$this->matchesClaimedLevel((string)$value, $levelId, $currency)) {
            $fail($this->failureMessage($currency));
        }
    }

    /**
     * A converted price depends on an exchange rate that can be updated while the donor fills in the form, so
     * the donor is told to reload the form instead of being shown a message about a price they cannot see.
     *
     * @since TBD
     */
    protected function failureMessage(string $currency): string
    {
        if ($this->isConvertedCurrency($currency)) {
            return __('The exchange rate for the selected currency may have changed. Please reload the form and try again.', 'give');
        }

        /* translators: %s: Field label */
        return sprintf(__('%s must match the price of the selected donation level', 'give'), '{field}');
    }

    /**
     * @since TBD
     *
     * @param mixed $levelId
     */
    protected function matchesClaimedLevel(string $amount, $levelId, string $currency): bool
    {
        if (!is_numeric($levelId) || !array_key_exists((int)$levelId, $this->levels)) {
            return false;
        }

        $submitted = $this->parseAmountInMinorUnits($amount, $currency);
        $expected = $this->expectedPriceInMinorUnits((float)$this->levels[(int)$levelId], $currency);

        if ($submitted === null || $expected === null) {
            return false;
        }

        return abs($submitted - $expected) <= $this->allowedDifferenceInMinorUnits($currency);
    }

    /**
     * The level price in the minor units of the currency, or null when the currency has no usable price.
     *
     * @since TBD
     */
    protected function expectedPriceInMinorUnits(float $levelPrice, string $currency): ?int
    {
        $exchangeRate = $this->exchangeRate($currency);

        if ($exchangeRate === null) {
            return null;
        }

        // number_format keeps the digits a plain string cast would round away on PHP 7.4.
        return $this->parseAmountInMinorUnits(number_format($levelPrice * $exchangeRate, 8, '.', ''), $currency);
    }

    /**
     * The rate that converts a level price to the currency. It is 1 for the base currency and for a currency
     * without a Currency Switcher setting, and null for a non-base currency whose setting has no rate.
     *
     * @since TBD
     */
    protected function exchangeRate(string $currency): ?float
    {
        if ($this->isConvertedCurrency($currency)) {
            return $this->currencySettings[$currency]->getExchangeRate();
        }

        if (!isset($this->currencySettings[$currency]) || $currency === $this->baseCurrency) {
            return 1.0;
        }

        return null;
    }

    /**
     * A converted price may differ by one minor unit, since the browser does not round it. A base price must match.
     *
     * @since TBD
     */
    protected function allowedDifferenceInMinorUnits(string $currency): int
    {
        return $this->isConvertedCurrency($currency) ? 1 : 0;
    }

    /**
     * Whether the level prices are converted to the currency: it has a Currency Switcher exchange rate and is
     * not the base currency, whose prices are never converted, whatever rate its setting holds.
     *
     * @since TBD
     */
    protected function isConvertedCurrency(string $currency): bool
    {
        return $currency !== $this->baseCurrency
            && isset($this->currencySettings[$currency])
            && $this->currencySettings[$currency]->getExchangeRate() > 0;
    }
}

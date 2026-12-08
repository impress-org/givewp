<?php

namespace Give\DonationForms\Rules;

use Closure;
use Give\DonationForms\Rules\Concerns\ParsesAmountAsMoney;
use Give\Vendors\StellarWP\Validation\Contracts\ValidationRule;

use function is_numeric;

/**
 * Requires the submitted amount to exactly match the price of the donation level the submitted
 * levelId identifies, for a donation amount block configured with preset levels. When the block
 * allows custom amounts, submitting levelId "custom" leaves the amount unconstrained by this rule,
 * since that value identifies a donor-entered amount rather than a claim on one of the preset
 * levels. When it does not, "custom" is not a valid level and must match a preset price too.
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
     * @since 4.20.0.2
     */
    public function __invoke($value, Closure $fail, string $key, array $values)
    {
        $levelId = $values['levelId'] ?? null;

        if (!is_numeric($value) || ($levelId === 'custom' && $this->customAmountEnabled)) {
            return;
        }

        $amount = $this->parseAmount((string)$value, $this->submittedCurrency($values));

        if ($amount === null
            || !is_numeric($levelId)
            || !array_key_exists((int)$levelId, $this->levels)
            || $amount !== (float)$this->levels[(int)$levelId]
        ) {
            /* translators: %s: Field label */
            $fail(sprintf(__('%s must match the price of the selected donation level', 'give'), '{field}'));
        }
    }
}

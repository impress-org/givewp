<?php

namespace Give\DonationForms\Actions;

use Give\Framework\FieldsAPI\Amount;
use Give\Framework\FieldsAPI\DonationForm as DonationFormNode;
use Give\Framework\Support\ValueObjects\Money;

/**
 * Works out the donation level from the submitted amount, so the level recorded on a donation never
 * depends on the level id sent by the browser. The submitted level id is only kept when its price is
 * the amount submitted, which keeps two levels with the same price apart.
 *
 * @since TBD
 */
class ResolveDonationLevelId
{
    /**
     * @since TBD
     *
     * @param float|string $amount The submitted amount, before anything is added to the donation.
     * @param mixed $submittedLevelId
     *
     * @return mixed The level index, "custom" when no level has that price, or an empty string when
     *               the amount field has no levels. The submitted value when the form has no amount field.
     */
    public function __invoke(DonationFormNode $form, $amount, string $currency, $submittedLevelId)
    {
        $amountNode = $form->getNodeByName('amount');

        if (!$amountNode instanceof Amount) {
            return $submittedLevelId;
        }

        $levels = $amountNode->getLevels();

        if (!$levels) {
            return '';
        }

        $exchangeRate = $this->exchangeRate($form, $currency);
        $paid = $this->minorUnits($amount, $currency);
        $matches = [];

        foreach ($levels as $index => $level) {
            $price = (float)($level['value'] ?? 0) * ($exchangeRate ?: 1);

            /*
             * The browser submits a converted price without rounding it, so a converted price may
             * differ by one minor unit. An unconverted price must match.
             */
            if (abs($paid - $this->minorUnits(number_format($price, 8, '.', ''), $currency)) <= ($exchangeRate ? 1 : 0)) {
                $matches[] = (string)$index;
            }
        }

        if (is_scalar($submittedLevelId) && in_array((string)$submittedLevelId, $matches, true)) {
            return (string)$submittedLevelId;
        }

        return $matches[0] ?? 'custom';
    }

    /**
     * The rate the form converts its level prices with, matching what the form displays: none when
     * the form offers a single currency or the currency has no rate.
     *
     * @since TBD
     */
    private function exchangeRate(DonationFormNode $form, string $currency): float
    {
        $settings = $form->getCurrencySwitcherSettings();

        if (count($settings) <= 1) {
            return 0;
        }

        foreach ($settings as $setting) {
            if ($setting->getId() === $currency) {
                return $setting->getExchangeRate();
            }
        }

        return 0;
    }

    /**
     * @since TBD
     *
     * @param float|string $amount
     */
    private function minorUnits($amount, string $currency): int
    {
        return (int)Money::fromDecimal($amount, $currency)->formatToMinorAmount();
    }
}

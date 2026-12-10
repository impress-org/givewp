<?php

namespace Give\Framework\ListTable\Formatting;

use Give\Framework\ListTable\Views\Placeholder;
use Give\Framework\Support\Currencies\GiveCurrencies;
use Give\Framework\Support\ValueObjects\Money;
use Money\Currencies\AggregateCurrencies;
use Money\Currencies\BitcoinCurrencies;
use Money\Currencies\ISOCurrencies;
use Money\Currency;
use Money\Exception\UnknownCurrencyException;
use NumberFormatter;
use Throwable;

/**
 * The one way list tables write money. It follows the currency settings of the site, the same way
 * receipts and reports do. When a column passes the browser's locale and "Auto-format currency" is on, it
 * follows that locale instead.
 *
 * @since 4.21.0
 */
final class MoneyFormatter
{
    /**
     * @var AggregateCurrencies|null
     */
    private static $currencies;

    /**
     * Writes the amount as text. A missing amount comes back as the dash placeholder, which is an HTML
     * string, so use the result in HTML cells and not as plain text (a CSV, an aria-label).
     *
     * @since 4.21.0
     *
     * @param string $locale The browser's language, for the columns that format by it.
     */
    public static function format(?Money $amount, string $locale = ''): string
    {
        if ($amount === null) {
            return Placeholder::dash(__('No amount', 'give'));
        }

        if ($locale !== '' && give_get_option('auto_format_currency') && class_exists(NumberFormatter::class)) {
            try {
                return $amount->formatToLocale($locale);
            } catch (Throwable $error) {
                // The locale comes from the request: one PHP rejects falls back to the site settings below.
            }
        }

        $code = $amount->getCurrency()->getCode();

        // Format the size of the amount, then put the minus sign in front. Give's own helpers drop the sign
        // or put it after the currency symbol, depending on the amount. The decimal text is already clean, so
        // it must not be sanitized again: with "." as the thousands separator, "12.50" would be read as 1250.
        $decimal = $amount->formatToDecimal();
        $isNegative = strpos($decimal, '-') === 0;

        $text = give_currency_filter(
            give_format_amount(ltrim($decimal, '-'), ['currency' => $code, 'sanitize' => false]),
            ['currency_code' => $code, 'decode_currency' => true]
        );

        return $isNegative ? '-' . $text : $text;
    }

    /**
     * Like format(), for a decimal amount. A missing amount comes back as the dash placeholder (HTML).
     *
     * @since 4.21.0
     *
     * @param string|int|float|null $amount A decimal amount such as "12.50", or a number.
     * @param string|null $currency Defaults to the currency of the site.
     * @param string $locale The browser's language, for the values that format by it.
     */
    public static function fromDecimal($amount, ?string $currency = null, string $locale = ''): string
    {
        if ($amount === null || $amount === '') {
            return Placeholder::dash(__('No amount', 'give'));
        }

        $currency = $currency ?: give_get_currency();

        if (is_float($amount)) {
            $amount = self::floatToDecimalString($amount, $currency);
        }

        try {
            return self::format(Money::fromDecimal($amount, $currency), $locale);
        } catch (UnknownCurrencyException $exception) {
            // A stored code that none of the sets know must not fail a whole response: use Give's own text.
            $decimal = is_float($amount) ? number_format($amount, (int) give_get_price_decimals($currency), '.', '') : (string) $amount;
            $isNegative = strpos($decimal, '-') === 0;

            // Give has no symbol for this code, and its currency helper would swap in the site currency. So the
            // number is written like format() writes it (no sanitizing, sign in front) and the stored code follows.
            $text = give_format_amount(ltrim($decimal, '-'), ['currency' => $currency, 'sanitize' => false])
                . ' ' . esc_html($currency);

            return $isNegative ? '-' . $text : $text;
        }
    }

    /**
     * Writes a float as a plain decimal string, like "1234.50": a dot for the decimal point, no
     * thousands separator, and as many decimals as the currency has. A plain (string) cast is not
     * safe here, because on PHP 7.4 it follows the server locale and can write "1234,5".
     *
     * @since 4.21.0
     */
    private static function floatToDecimalString(float $amount, string $currency): string
    {
        try {
            $decimals = self::currencies()->subunitFor(new Currency($currency));
        } catch (UnknownCurrencyException $exception) {
            // A stored code that none of the sets know must not fail a whole response.
            $decimals = (int) give_get_price_decimals($currency);
        }

        return number_format($amount, $decimals, '.', '');
    }

    /**
     * The currency sets are built once, not once for every cell.
     */
    private static function currencies(): AggregateCurrencies
    {
        if (self::$currencies === null) {
            self::$currencies = new AggregateCurrencies([
                new GiveCurrencies(),
                new ISOCurrencies(),
                new BitcoinCurrencies(),
            ]);
        }

        return self::$currencies;
    }

    /**
     * The "rawValues" entry for a decimal amount that may be a float, such as a revenue total. A float is
     * written as a plain decimal first (see floatToDecimalString()), so a server locale that writes "12,5"
     * cannot break the parsing.
     *
     * @since 4.21.0
     *
     * @param string|int|float|null $amount
     * @param string|null $currency Defaults to the currency of the site.
     *
     * @return array{amount: string, currency: string}|null
     */
    public static function rawFromDecimal($amount, ?string $currency = null): ?array
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        $currency = $currency ?: give_get_currency();

        if (is_float($amount)) {
            $amount = self::floatToDecimalString($amount, $currency);
        }

        return self::raw(Money::fromDecimal($amount, $currency));
    }

    /**
     * The unformatted amount for a row's "rawValues" key: ['amount' => '1331.28', 'currency' => 'USD'].
     *
     * @since 4.21.0
     *
     * @return array{amount: string, currency: string}|null
     */
    public static function raw(?Money $amount): ?array
    {
        if ($amount === null) {
            return null;
        }

        return [
            'amount' => $amount->formatToDecimal(),
            'currency' => $amount->getCurrency()->getCode(),
        ];
    }
}

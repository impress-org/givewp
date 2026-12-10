<?php

namespace Give\Tests\Unit\Framework\ListTable\Formatting;

use Give\Framework\ListTable\Formatting\MoneyFormatter;
use Give\Framework\Support\ValueObjects\Money;
use Give\Tests\TestCase;

/**
 * @since 4.21.0
 */
class MoneyFormatterTest extends TestCase
{
    /**
     * @since 4.21.0
     */
    public function tearDown(): void
    {
        foreach (['currency', 'thousands_separator', 'decimal_separator', 'currency_position', 'auto_format_currency'] as $key) {
            give_delete_option($key);
        }

        parent::tearDown();
    }

    /**
     * @since 4.21.0
     */
    public function testFormatsWithTheSiteCurrencySettings(): void
    {
        $this->assertSame('$1,331.28', MoneyFormatter::format(new Money(133128, 'USD')));
    }

    /**
     * @since 4.21.0
     */
    public function testFollowsCommaDecimalSettingsWithoutMisreadingTheStoredDecimal(): void
    {
        give_update_option('currency', 'EUR');
        give_update_option('thousands_separator', '.');
        give_update_option('decimal_separator', ',');
        give_update_option('currency_position', 'after');

        $this->assertSame('1.331,28€', MoneyFormatter::format(new Money(133128, 'EUR')));
    }

    /**
     * @since 4.21.0
     */
    public function testUsesTheAmountsOwnCurrency(): void
    {
        // Give formats euros with the euro's own separators (comma decimal), whatever the site currency is.
        $this->assertSame('€100,00', MoneyFormatter::format(new Money(10000, 'EUR')));
    }

    /**
     * @since 4.21.0
     */
    public function testZeroDecimalCurrencyHasNoDecimals(): void
    {
        $this->assertSame('¥1,000', MoneyFormatter::format(new Money(1000, 'JPY')));
    }

    /**
     * @since 4.21.0
     */
    public function testIgnoresTheAutoFormatSetting(): void
    {
        give_update_option('auto_format_currency', 'on');

        $this->assertSame('$1,331.28', MoneyFormatter::format(new Money(133128, 'USD')));
    }

    /**
     * @since 4.21.0
     */
    public function testFromDecimalUsesTheSiteCurrency(): void
    {
        $this->assertSame('$12.50', MoneyFormatter::fromDecimal('12.5'));
    }

    /**
     * A float total, like a SUM() from the database, reads the same as its decimal string.
     *
     * @since 4.21.0
     */
    public function testFromDecimalAcceptsFloats(): void
    {
        $this->assertSame('$12.50', MoneyFormatter::fromDecimal(12.5));
        $this->assertSame('$1,234.50', MoneyFormatter::fromDecimal(1234.5));
        $this->assertSame('$0.30', MoneyFormatter::fromDecimal(0.1 + 0.2));
        $this->assertSame('¥1,000', MoneyFormatter::fromDecimal(1000.4, 'JPY'));
    }

    /**
     * @since 4.21.0
     */
    public function testNegativeAmountsKeepTheirSign(): void
    {
        $this->assertSame('-$12.50', MoneyFormatter::fromDecimal(-12.5));
        $this->assertSame('-$1,234.50', MoneyFormatter::fromDecimal('-1234.50'));
    }

    /**
     * With "." as the thousands separator and no decimals, the text "12.50" must not be read as 1250.
     *
     * @since 4.21.0
     */
    public function testAlreadyCleanDecimalsAreNotSanitizedAgain(): void
    {
        give_update_option('thousands_separator', '.');
        give_update_option('decimal_separator', ',');
        $noDecimals = static function () {
            return 0;
        };
        add_filter('give_sanitize_amount_decimals', $noDecimals);

        try {
            $this->assertSame('$13', MoneyFormatter::fromDecimal('12.50'));
            $this->assertSame('-$13', MoneyFormatter::fromDecimal('-12.50'));
            $this->assertSame('$1.235', MoneyFormatter::fromDecimal('1234.50'));
        } finally {
            remove_filter('give_sanitize_amount_decimals', $noDecimals);
        }
    }

    /**
     * On PHP 7.4, casting a float to a string follows LC_NUMERIC, so a comma locale writes "12,5".
     * The formatter must not depend on that.
     *
     * @since 4.21.0
     */
    public function testFromDecimalWithFloatIgnoresTheNumericLocale(): void
    {
        $previous = setlocale(LC_NUMERIC, '0');
        $commaLocale = setlocale(LC_NUMERIC, 'de_DE.UTF-8', 'de_DE.utf8', 'de_DE', 'pt_BR.UTF-8', 'pt_BR.utf8', 'fr_FR.UTF-8');

        if ($commaLocale === false) {
            $this->markTestSkipped('No locale with a comma decimal point is installed.');
        }

        try {
            $this->assertSame('$1,234.50', MoneyFormatter::fromDecimal(1234.5));
        } finally {
            setlocale(LC_NUMERIC, $previous);
        }
    }

    /**
     * @since 4.21.0
     */
    public function testMissingAmountIsTheDash(): void
    {
        $this->assertStringContainsString('givewp-list-table-dash', MoneyFormatter::format(null));
        $this->assertStringContainsString('No amount', MoneyFormatter::fromDecimal(null));
    }

    /**
     * A currency code that none of the currency sets know must not fail the response, and the sign stays in front.
     *
     * @since 4.21.0
     */
    public function testAnUnknownCurrencyDoesNotThrowAndKeepsTheSign(): void
    {
        $text = MoneyFormatter::fromDecimal('-12.5', 'ZZZ');

        $this->assertStringStartsWith('-', $text);
        $this->assertStringContainsString('12.50', $text);
        $this->assertStringEndsWith(' ZZZ', $text);
        $this->assertStringContainsString('12.50', MoneyFormatter::fromDecimal(12.5, 'ZZZ'));
    }

    /**
     * A float revenue total becomes a plain decimal string in the raw value, with the decimals of the currency.
     *
     * @since 4.21.0
     */
    public function testRawFromDecimalAcceptsAFloat(): void
    {
        $this->assertSame(['amount' => '12.50', 'currency' => 'USD'], MoneyFormatter::rawFromDecimal(12.5, 'USD'));
        $this->assertNull(MoneyFormatter::rawFromDecimal(null));
    }

    /**
     * @since 4.21.0
     */
    public function testFollowsTheBrowserLocaleOnlyWhenAutoFormatIsOn(): void
    {
        $money = new Money(1234567890, 'USD');

        give_update_option('auto_format_currency', 'on');
        $this->assertStringContainsString('๑๒,๓๔๕,๖๗๘.๙๐', MoneyFormatter::format($money, 'en-US-u-nu-thai'));
        $this->assertStringContainsString('๑๒,๓๔๕,๖๗๘.๙๐', MoneyFormatter::fromDecimal('12345678.90', null, 'en-US-u-nu-thai'));
        $this->assertSame('$12,345,678.90', MoneyFormatter::format($money, ''));

        give_update_option('auto_format_currency', '');
        $this->assertSame('$12,345,678.90', MoneyFormatter::format($money, 'en-US-u-nu-thai'));
    }

    /**
     * The locale comes from the request, so a value PHP rejects must not break the response.
     *
     * @since 4.21.0
     */
    public function testALocalePhpRejectsFallsBackToTheSiteSettings(): void
    {
        give_update_option('auto_format_currency', 'on');
        $money = new Money(133128, 'USD');

        $this->assertSame('$1,331.28', MoneyFormatter::format($money, str_repeat('a', 5000)));
    }
}

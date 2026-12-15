<?php

namespace Give\Tests\Unit\Donations\ListTable\Columns;

use DateTime;
use DateTimeZone;
use Give\Donations\ListTable\Columns\AmountColumn;
use Give\Donations\ListTable\Columns\CreatedAtColumn;
use Give\Donations\ListTable\Columns\StatusColumn;
use Give\Donations\Models\Donation;
use Give\Framework\Support\ValueObjects\Money;
use Give\Tests\TestCase;

/**
 * @since 4.21.0
 */
class DonationColumnsFormattingTest extends TestCase
{
    /**
     * @since 4.21.0
     */
    public function setUp(): void
    {
        parent::setUp();

        update_option('date_format', 'F j, Y');
        update_option('time_format', 'g:i a');
        update_option('timezone_string', 'UTC');
        foreach (
            [
                'currency' => 'USD',
                'currency_position' => 'before',
                'thousands_separator' => ',',
                'decimal_separator' => '.',
                'number_decimals' => 2,
                'auto_format_currency' => 'on',
            ] as $key => $value
        ) {
            give_update_option($key, $value);
        }
    }

    /**
     * @since 4.21.0
     */
    public function tearDown(): void
    {
        foreach (['date_format', 'time_format', 'timezone_string'] as $option) {
            delete_option($option);
        }

        foreach (['currency', 'currency_position', 'thousands_separator', 'decimal_separator', 'number_decimals', 'auto_format_currency'] as $key) {
            give_delete_option($key);
        }

        parent::tearDown();
    }

    /**
     * @since 4.21.0
     */
    public function testAmountFollowsTheBrowserLocaleWhenAutoFormatIsOn(): void
    {
        give_update_option('auto_format_currency', 'on');
        $donation = new Donation(['amount' => new Money(1234567890, 'USD')]);
        $column = new AmountColumn();

        $cell = html_entity_decode($column->getCellValue($donation, 'en-US-u-nu-thai'));

        $this->assertStringContainsString('๑๒,๓๔๕,๖๗๘.๙๐', $cell);
        $this->assertSame(['amount' => '12345678.90', 'currency' => 'USD'], $column->getRawValue($donation));
        $this->assertSame('money', $column->getKind());
    }

    /**
     * @since 4.21.0
     */
    public function testAmountFollowsSiteSettingsWhenAutoFormatIsOff(): void
    {
        give_update_option('auto_format_currency', '');
        $donation = new Donation(['amount' => new Money(133128, 'USD')]);

        $this->assertStringContainsString('$1,331.28', (new AmountColumn())->getCellValue($donation, 'pt-BR'));
    }

    /**
     * @since 4.21.0
     */
    public function testCreatedAtUsesTheSharedDateShape(): void
    {
        $donation = new Donation([
            'createdAt' => new DateTime('2025-11-29 16:16:00', new DateTimeZone('UTC')),
        ]);
        $column = new CreatedAtColumn();

        $this->assertSame('November 29, 2025 at 4:16 pm', $column->getCellValue($donation));
        $this->assertSame('2025-11-29T16:16:00Z', $column->getRawValue($donation));
        $this->assertSame('date', $column->getKind());
    }

    /**
     * @since 4.21.0
     */
    public function testStatusColumnIsAStatusKind(): void
    {
        $this->assertSame('status', (new StatusColumn())->getKind());
    }
}

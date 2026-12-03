<?php

namespace Give\Tests\Unit\Donations\Repositories;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationMetaKeys;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Support\ValueObjects\Money;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

/**
 * Covers how the recovered fee is stored when a donation is saved, for currencies that use a
 * period as the thousands separator.
 *
 * @since TBD
 */
final class TestDonationFeeAmountRecoveredMeta extends TestCase
{
    use RefreshDatabase;

    /**
     * @since TBD
     */
    public function setUp(): void
    {
        parent::setUp();

        give_update_option('currency', 'IDR');
        give_update_option('thousands_separator', '.');
        give_update_option('decimal_separator', ',');
        give_update_option('number_decimals', 0);
    }

    /**
     * @since TBD
     */
    public function testKeepsTheFeeAmountWhenTheDonationIsUpdated(): void
    {
        $donation = Donation::factory()->create([
            'status' => DonationStatus::PROCESSING(),
            'amount' => Money::fromDecimal(100000, 'IDR'),
            'feeAmountRecovered' => Money::fromDecimal(4000, 'IDR'),
        ]);

        $donation->status = DonationStatus::COMPLETE();
        $donation->save();

        $storedFee = give_get_meta($donation->id, DonationMetaKeys::FEE_AMOUNT_RECOVERED, true);

        $this->assertEquals(4000, give_maybe_sanitize_amount($storedFee, ['currency' => 'IDR', 'number_decimals' => 0]));
        $this->assertSame('4000.000000', $storedFee);
        $this->assertEquals(4000, Donation::find($donation->id)->feeAmountRecovered->formatToDecimal());
    }
}

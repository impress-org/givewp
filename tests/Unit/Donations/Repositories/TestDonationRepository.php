<?php

namespace Give\Tests\Unit\Donations\Repositories;

use DateTime;
use Exception;
use Give\Campaigns\Models\Campaign;
use Give\Donations\Models\Donation;
use Give\Donations\Repositories\DonationRepository;
use Give\Donations\ValueObjects\DonationMetaKeys;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Donations\ValueObjects\DonationType;
use Give\Donors\Models\Donor;
use Give\Framework\Database\DB;
use Give\Framework\Exceptions\Primitives\InvalidArgumentException;
use Give\Framework\Support\Facades\DateTime\Temporal;
use Give\Framework\Support\ValueObjects\Money;
use Give\PaymentGateways\Gateways\TestGateway\TestGateway;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

/**
 * @coversDefaultClass DonationRepository
 */
final class TestDonationRepository extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 2.19.6
     *
     * @return void
     *
     * @throws Exception
     */
    public function testGetByIdShouldReturnDonation()
    {
        $donationFactory = Donation::factory()->create();
        $repository = new DonationRepository();

        $donation = $repository->getById($donationFactory->id);

        $this->assertInstanceOf(Donation::class, $donation);
        $this->assertEquals($donationFactory->id, $donation->id);
    }

    /**
     * @since 2.19.6
     *
     * @return void
     *
     * @throws Exception
     */
    public function testInsertShouldAddDonationToDatabase()
    {
        $donation = new Donation(Donation::factory()->definition());

        $repository = new DonationRepository();

        $repository->insert($donation);

        /** @var Donation $query */
        $query = $repository->getById($donation->id);

        $this->assertEquals($query->getAttributes(), $donation->getAttributes());
    }

    /**
     * @since 2.19.6
     *
     * @return void
     *
     * @throws Exception
     */
    public function testInsertShouldFailValidationWhenMissingKeyAndThrowException()
    {
        $this->expectException(InvalidArgumentException::class);

        $donationMissingAmount = new Donation([
            'createdAt' => Temporal::getCurrentDateTime(),
            'status' => DonationStatus::PENDING(),
            'gatewayId' => TestGateway::id(),
            'donorId' => 1,
            'firstName' => 'Bill',
            'lastName' => 'Murray',
            'email' => 'billMurray@givewp.com',
        ]);

        $repository = new DonationRepository();

        $repository->insert($donationMissingAmount);
    }

    /**
     * @since 2.19.6
     *
     * @return void
     *
     * @throws Exception
     */
    public function testInsertShouldFailValidationWhenDonorDoesNotExistAndThrowException()
    {
        $this->expectException(InvalidArgumentException::class);

        $donationWithInvalidDonor = new Donation([
            'createdAt' => Temporal::getCurrentDateTime(),
            'status' => DonationStatus::PENDING(),
            'gateway' => TestGateway::id(),
            'currency' => 'USD',
            'amount' => 50,
            'formId' => 1,
            'donorId' => 2,
            'firstName' => 'Bill',
            'lastName' => 'Murray',
            'email' => 'billMurray@givewp.com',
        ]);

        $repository = new DonationRepository();

        $repository->insert($donationWithInvalidDonor);
    }

    /**
     * @since 2.19.6
     *
     * @return void
     *
     * @throws Exception
     */
    public function testUpdateShouldFailValidationAndThrowException()
    {
        $this->expectException(InvalidArgumentException::class);

        $donationMissingAmount = new Donation([
            'createdAt' => Temporal::getCurrentDateTime(),
            'status' => DonationStatus::PENDING(),
            'gatewayId' => TestGateway::id(),
            'donorId' => 1,
            'firstName' => 'Bill',
            'lastName' => 'Murray',
            'email' => 'billMurray@givewp.com',
        ]);

        $repository = new DonationRepository();

        $repository->update($donationMissingAmount);
    }

    /**
     * @since 3.2.0 added honorific property
     * @since 2.23.1 add company to test to catch cases where missing meta was not updated
     * @since 2.19.6
     *
     * @return void
     *
     * @throws Exception
     */
    public function testUpdateShouldUpdateDonationValuesInTheDatabase()
    {
        /** @var Donor $donor */
        $donor = Donor::factory()->create();

        /** @var Donation $donation */
        $donation = Donation::factory()->create(['donorId' => $donor->id]);

        $repository = new DonationRepository();

        // update donation values
        $donation->amount = new Money(10000, 'USD');
        $donation->honorific = "Mr.";
        $donation->firstName = "Ron";
        $donation->lastName = "Swanson";
        $donation->company = 'Very Good Building';
        $donation->email = "ron@swanson.com";

        // call update method
        $repository->update($donation);

        /** @var object $query */
        $query = $repository->prepareQuery()
            ->where('ID', $donation->id)
            ->get();

        // assert updated values from the database
        $this->assertNotEquals(50, $query->amount);
        $this->assertMoneyEquals(new Money(10000, 'USD'), $query->amount);
        $this->assertSame('Mr.', $query->honorific);
        $this->assertEquals('Ron', $query->firstName);
        $this->assertEquals('Swanson', $query->lastName);
        $this->assertEquals('ron@swanson.com', $query->email);
        $this->assertSame('Very Good Building', $query->company);
    }

    /**
     * @since 2.19.6
     *
     * @return void
     *
     * @throws Exception
     */
    public function testDeleteShouldRemoveDonationFromTheDatabase()
    {
        /** @var Donor $donor */
        $donor = Donor::factory()->create();

        /** @var Donation $donation */
        $donation = Donation::factory()->create(['donorId' => $donor->id]);

        $repository = new DonationRepository();

        $repository->delete($donation);

        $donationQuery = $repository->prepareQuery()
            ->where('ID', $donation->id)
            ->get();

        $donationCoreMetaQuery =
            DB::table('give_donationmeta')
                ->where('donation_id', $donation->id)
                ->getAll();

        $this->assertNull($donationQuery);
        $this->assertEmpty($donationCoreMetaQuery);
    }

    /**
     * @since 2.19.6
     *
     * @return void
     *
     * @throws Exception
     */
    public function testFirstDonationLatestDonationSortOrder()
    {
        $this->refreshDatabase();
        Donation::factory()->create(['createdAt' => new DateTime('2022-10-20 00:00:00')]);
        Donation::factory()->create(['createdAt' => new DateTime('2022-10-21 00:00:00')]);

        $repository = new DonationRepository();
        $firstDonationId = $repository->getFirstDonation()->id;
        $lastDonationId = $repository->getLatestDonation()->id;

        $this->assertGreaterThan($firstDonationId, $lastDonationId);
    }

    /**
     * @since 2.25.0
     *
     * @see https://github.com/impress-org/givewp/issues/6654
     *
     * @return void
     *
     * @throws Exception
     */
    public function testUpdateDonationShouldClearPostCache()
    {
        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'gatewayTransactionId' => 'gateway-transaction-id',
            'status' => DonationStatus::PENDING(),
            'type' => DonationType::SINGLE(),
        ]);

        $donation->status = DonationStatus::COMPLETE();
        $donation->save();

        $donationStatus = $donation->status->getValue();
        $postStatus = get_post_status($donation->id);

        $this->assertEquals($donationStatus, $postStatus);
    }

    /**
     * @since 3.20.0
     * @throws \Give\Framework\Exceptions\Primitives\Exception
     */
    public function testInsertShouldSafelyStoreMetaValues(): void
    {
        $name = (object)['first' => 'Jon', 'last' => 'Doe'];

        $serializedFirstName = serialize($name);

        $donation = new Donation(array_merge(Donation::factory()->definition(), [
            'firstName' => $serializedFirstName,
        ]));

        $repository = new DonationRepository();

        $repository->insert($donation);

        $metaValue = give()->payment_meta->get_meta($donation->id, DonationMetaKeys::FIRST_NAME, true);
        $metaQuery = DB::table('give_donationmeta')
            ->where('donation_id', $donation->id)
            ->where('meta_key', DonationMetaKeys::FIRST_NAME)
            ->get();

        $this->assertSame($serializedFirstName, $metaValue);
        $this->assertSame(serialize($serializedFirstName), $metaQuery->meta_value);
    }

    /**
     * @since 4.8.1
     */
    public function testInsertShouldSetCampaignIdIfNull()
    {
        $campaign = Campaign::factory()->create();
        $donation = Donation::factory()->create([
            'campaignId' => null,
            'formId' => $campaign->defaultFormId,
        ]);

        $repository = new DonationRepository();
        $repository->insert($donation);
        $campaign = give()->campaigns->getByFormId($donation->formId);

        $this->assertNotNull($donation->campaignId);
        $this->assertSame($campaign->id, $donation->campaignId);
    }

    /**
     * @since 4.12.0
     *
     * @throws Exception
     */
    public function testTrashShouldMoveDonationToTrash(): void
    {
        /** @var Donor $donor */
        $donor = Donor::factory()->create();

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'donorId' => $donor->id,
            'status' => DonationStatus::COMPLETE(),
        ]);

        $repository = new DonationRepository();

        $repository->trash($donation);

        $postStatus = DB::table('posts')
            ->where('ID', $donation->id)
            ->value('post_status');

        $trashMetaStatus = give()->payment_meta->get_meta($donation->id, '_wp_trash_meta_status', true);
        $trashMetaTime = give()->payment_meta->get_meta($donation->id, '_wp_trash_meta_time', true);

        $this->assertEquals('trash', $postStatus);
        $this->assertEquals(DonationStatus::COMPLETE, $trashMetaStatus);
        $this->assertNotEmpty($trashMetaTime);
    }

    /**
     * @since 4.12.0
     *
     * @throws Exception
     */
    public function testUnTrashShouldRestorePreviousStatus(): void
    {
        /** @var Donor $donor */
        $donor = Donor::factory()->create();

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'donorId' => $donor->id,
            'status' => DonationStatus::PENDING(),
        ]);

        $repository = new DonationRepository();

        // First trash the donation
        $repository->trash($donation);

        // Then untrash it
        $repository->unTrash($donation);

        $postStatus = DB::table('posts')
            ->where('ID', $donation->id)
            ->value('post_status');

        $this->assertEquals(DonationStatus::PENDING, $postStatus);
    }

    /**
     * @since 4.12.0
     *
     * @throws Exception
     */
    public function testUnTrashShouldDefaultToCompleteWhenNoPreviousStatus(): void
    {
        /** @var Donor $donor */
        $donor = Donor::factory()->create();

        /** @var Donation $donation */
        $donation = Donation::factory()->create([
            'donorId' => $donor->id,
            'status' => DonationStatus::COMPLETE(),
        ]);

        // Manually set the post status to trash without using the trash method
        // This simulates a donation that was trashed without the proper meta being saved
        DB::table('posts')
            ->where('ID', $donation->id)
            ->update(['post_status' => 'trash']);

        $repository = new DonationRepository();

        $repository->unTrash($donation);

        $postStatus = DB::table('posts')
            ->where('ID', $donation->id)
            ->value('post_status');

        $this->assertEquals(DonationStatus::COMPLETE, $postStatus);
    }

    /**
     * Currencies that use a period as the thousands separator would read a two-decimal fee such
     * as 4000.00 as 400000, so the fee is stored in the database amount format.
     *
     * @since TBD
     */
    public function testUpdateShouldKeepTheFeeAmountForPeriodThousandsSeparatorCurrencies(): void
    {
        $this->withGiveSettings(
            ['currency' => 'IDR', 'thousands_separator' => '.', 'decimal_separator' => ',', 'number_decimals' => 0],
            function () {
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
        );
    }

    /**
     * The fee is stored with its own currency's precision and separators, not the site's.
     *
     * @since TBD
     */
    public function testUpdateShouldStoreTheFeeAmountWithItsOwnCurrency(): void
    {
        $this->withGiveSettings(
            ['currency' => 'EUR', 'thousands_separator' => '.', 'decimal_separator' => ',', 'number_decimals' => 2],
            function () {
                $donation = Donation::factory()->create([
                    'amount' => Money::fromDecimal('0.001', 'XBT'),
                    'feeAmountRecovered' => Money::fromDecimal('0.00012345', 'XBT'),
                ]);

                $donation->save();

                $this->assertSame(
                    '0.0001234500',
                    give_get_meta($donation->id, DonationMetaKeys::FEE_AMOUNT_RECOVERED, true)
                );
            }
        );
    }

    /**
     * A currency registered with more decimal places than the database format keeps all of them,
     * even when it uses a period as the thousands separator.
     *
     * @since TBD
     */
    public function testUpdateShouldKeepEveryDecimalPlaceOfTheFeeAmount(): void
    {
        $registerCurrency = static function (array $currencies): array {
            $currencies['ETH'] = [
                'admin_label' => 'Ether (ETH)',
                'symbol' => 'ETH',
                'setting' => [
                    'currency_position' => 'before',
                    'thousands_separator' => '.',
                    'decimal_separator' => ',',
                    'number_decimals' => 18,
                ],
            ];

            return $currencies;
        };

        add_filter('give_currencies', $registerCurrency);
        \Give_Cache_Setting::get_instance()->setup_currencies_list();

        try {
            $donation = Donation::factory()->create([
                'amount' => Money::fromDecimal('0.001', 'ETH'),
                'feeAmountRecovered' => Money::fromDecimal('0.00012345', 'ETH'),
            ]);

            $donation->save();

            $this->assertSame(
                '0.000123450000000000',
                give_get_meta($donation->id, DonationMetaKeys::FEE_AMOUNT_RECOVERED, true)
            );
            $this->assertSame(
                '0.000123450000000000',
                Donation::find($donation->id)->feeAmountRecovered->formatToDecimal()
            );
        } finally {
            remove_filter('give_currencies', $registerCurrency);
            \Give_Cache_Setting::get_instance()->setup_currencies_list();
        }
    }

    /**
     * Runs a test with GiveWP settings changed, then puts them back. The settings cache keeps
     * updated options after the database rollback, so they have to be restored by hand.
     *
     * @since TBD
     */
    private function withGiveSettings(array $settings, callable $test): void
    {
        $originals = [];

        foreach ($settings as $key => $value) {
            $originals[$key] = give_get_option($key);
            give_update_option($key, $value);
        }

        try {
            $test();
        } finally {
            foreach ($originals as $key => $value) {
                give_update_option($key, $value);
            }
        }
    }
}

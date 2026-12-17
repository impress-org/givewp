<?php

namespace Give\Tests\Unit\Donations\Endpoints;

use DateTime;
use Exception;
use Give\Campaigns\Models\Campaign;
use Give\Donations\Endpoints\ListDonations;
use Give\Donations\ListTable\DonationsListTable;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationMetaKeys;
use Give\Donations\ValueObjects\DonationMode;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Donations\ValueObjects\DonationType;
use Give\Framework\Database\DB;
use Give\Framework\ListTable\ModelColumn;
use Give\Framework\Support\ValueObjects\Money;
use Give\Subscriptions\Models\Subscription;
use Give\Subscriptions\ValueObjects\SubscriptionMode;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use WP_REST_Request;
use WP_REST_Server;

class TestListDonations extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 4.10.0
     */
    public function setUp(): void
    {
        parent::setUp();

        Donation::query()->delete();

        DB::query("DELETE FROM " . DB::prefix('give_subscriptions'));
    }

    /**
     * @since 2.25.0
     *
     * @return void
     * @throws Exception
     */
    public function testShouldReturnListWithSameSize()
    {
        $campaign = Campaign::factory()->create();
        $donations = Donation::factory()->count(5)->create([
            'campaignId' => $campaign->id
        ]);

        $mockRequest = $this->getMockRequest();
        // set_params
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('status', [DonationStatus::PENDING]);

        $listDonations = give(ListDonations::class);

        $response = $listDonations->handleRequest($mockRequest);

        $this->assertSameSize($donations, $response->data['items']);
    }

    /**
     * @since 2.25.0
     *
     * @return void
     * @throws Exception
     */
    public function testShouldReturnListWithSameData()
    {
        $campaign = Campaign::factory()->create();
        $donations = Donation::factory()->count(5)->create([
            'campaignId' => $campaign->id
        ]);
        $sortDirection = ['asc', 'desc'][round(rand(0, 1))];
        $mockRequest = $this->getMockRequest();
        // set_params
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('sortColumn', 'id');
        $mockRequest->set_param('sortDirection', $sortDirection);
        $mockRequest->set_param('testMode', true);

        $expectedItems = $this->getMockColumns($donations, $sortDirection);

        $listDonations = give(ListDonations::class);

        $response = $listDonations->handleRequest($mockRequest);

        $this->assertSame($expectedItems, $response->data['items']);
    }

    /**
     * @since 4.10.0
     */
    public function testShouldFilterDonationsByDateRange()
    {
        $campaign = Campaign::factory()->create();

        // Create donations with specific dates
        $donation1 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-01-15 10:00:00')
        ]);
        $donation2 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-02-15 10:00:00')
        ]);
        $donation3 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-03-15 10:00:00')
        ]);

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('status', [DonationStatus::PENDING]);
        $mockRequest->set_param('start', '2023-02-01');
        $mockRequest->set_param('end', '2023-02-28');

        $listDonations = give(ListDonations::class);
        $response = $listDonations->handleRequest($mockRequest);

        // Should only return donation2 (created in February 2023)
        $this->assertEquals(1, $response->data['totalItems']);
        $this->assertCount(1, $response->data['items']);
    }

    /**
     * @since 4.10.0
     */
    public function testShouldFilterDonationsByStartDateOnly()
    {
        $campaign = Campaign::factory()->create();

        // Create donations with specific dates
        $donation1 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-01-15 10:00:00')
        ]);
        $donation2 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-02-15 10:00:00')
        ]);
        $donation3 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-03-15 10:00:00')
        ]);

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('status', [DonationStatus::PENDING]);
        $mockRequest->set_param('start', '2023-02-01');

        $listDonations = give(ListDonations::class);
        $response = $listDonations->handleRequest($mockRequest);

        // Should return donation2 and donation3 (created on or after February 1, 2023)
        $this->assertEquals(2, $response->data['totalItems']);
        $this->assertCount(2, $response->data['items']);
    }

    /**
     * @since 4.10.0
     */
    public function testShouldFilterDonationsByEndDateOnly()
    {
        $campaign = Campaign::factory()->create();

        // Create donations with specific dates
        $donation1 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-01-15 10:00:00')
        ]);
        $donation2 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-02-15 10:00:00')
        ]);
        $donation3 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-03-15 10:00:00')
        ]);

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('status', [DonationStatus::PENDING]);
        $mockRequest->set_param('end', '2023-02-28');

        $listDonations = give(ListDonations::class);
        $response = $listDonations->handleRequest($mockRequest);

        // Should return donation1 and donation2 (created on or before February 28, 2023)
        $this->assertEquals(2, $response->data['totalItems']);
        $this->assertCount(2, $response->data['items']);
    }

    /**
     * @since 4.10.0
     */
    public function testShouldFilterDonationsByExactDateRange()
    {
        $campaign = Campaign::factory()->create();

        // Create donations with specific dates
        $donation1 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-02-01 09:00:00')
        ]);
        $donation2 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-02-15 10:00:00')
        ]);
        $donation3 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-02-28 00:00:00')
        ]);
        $donation4 = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-03-01 00:00:00')
        ]);

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('status', [DonationStatus::PENDING]);
        $mockRequest->set_param('start', '2023-02-01');
        $mockRequest->set_param('end', '2023-02-28');

        $listDonations = give(ListDonations::class);
        $response = $listDonations->handleRequest($mockRequest);

        // Should return all 3 donations
        $this->assertEquals(3, $response->data['totalItems']);
        $this->assertCount(3, $response->data['items']);
    }

    /**
     * @since 4.10.0
     */
    public function testShouldReturnEmptyResultsForDateRangeWithNoDonations()
    {
        $campaign = Campaign::factory()->create();

        // Create donations outside the date range
        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-01-15 10:00:00')
        ]);
        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-03-15 10:00:00')
        ]);

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('status', [DonationStatus::PENDING]);
        $mockRequest->set_param('start', '2023-02-01');
        $mockRequest->set_param('end', '2023-02-28');

        $listDonations = give(ListDonations::class);
        $response = $listDonations->handleRequest($mockRequest);

        // Should return no donations
        $this->assertEquals(0, $response->data['totalItems']);
        $this->assertCount(0, $response->data['items']);
    }

    /**
     * @since 4.10.0
     */
    public function testShouldFilterDonationsByDateWithMixedDonationTypes()
    {
        $campaign = Campaign::factory()->create();

        // Create one-time donations
        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-02-15 10:00:00')
        ]);
        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2023-03-15 10:00:00')
        ]);

        // Create subscription donations
        $this->createSubscription($campaign->id, new DateTime('2023-02-20 10:00:00'));
        $this->createSubscription($campaign->id, new DateTime('2023-03-20 10:00:00'));

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('status', [DonationStatus::COMPLETE, DonationStatus::PENDING]);
        $mockRequest->set_param('start', '2023-02-01');
        $mockRequest->set_param('end', '2023-02-28');

        $listDonations = give(ListDonations::class);
        $response = $listDonations->handleRequest($mockRequest);

        // Should return 2 donations (1 one-time + 1 subscription) created in February
        $this->assertEquals(2, $response->data['totalItems']);
        $this->assertCount(2, $response->data['items']);
    }


    /**
     * @since 4.17.0 Declare the nullable parameter explicitly.
     * @since 4.10.0
     */
    private function createSubscription(int $campaignId, ?DateTime $donationDate = null): Subscription
    {
        $donationData = [
            'campaignId' => $campaignId
        ];

        if ($donationDate !== null) {
            $donationData['createdAt'] = $donationDate;
        }

        return Subscription::factory()->createWithDonation([], $donationData);
    }

    /**
     * The live-mode filter is an OR expression; ungrouped it overrode every other WHERE clause
     * and let trash donations through.
     *
     * @since 4.18.0
     */
    public function testLiveModeListingExcludesTrashAndTestDonations()
    {
        $campaign = Campaign::factory()->create();
        $live = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'mode' => DonationMode::LIVE(),
            'status' => DonationStatus::COMPLETE(),
        ]);
        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'mode' => DonationMode::LIVE(),
            'status' => DonationStatus::TRASH(),
        ]);
        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'mode' => DonationMode::TEST(),
            'status' => DonationStatus::COMPLETE(),
        ]);

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', false);

        $response = give(ListDonations::class)->handleRequest($mockRequest);

        $this->assertCount(1, $response->data['items']);
        $this->assertEquals($live->id, $response->data['items'][0]['id']);
        $this->assertEquals(1, $response->data['totalItems']);
    }

    /**
     * Name search is an OR over first and last name; ungrouped it leaked rows excluded by status.
     *
     * @since 4.18.0
     */
    public function testNameSearchRespectsOtherFilters()
    {
        $campaign = Campaign::factory()->create();
        $match = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'firstName' => 'Zedrick',
            'lastName' => 'Alpha',
            'status' => DonationStatus::COMPLETE(),
        ]);
        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'firstName' => 'Beta',
            'lastName' => 'Zedrick',
            'status' => DonationStatus::TRASH(),
        ]);
        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'firstName' => 'Gamma',
            'lastName' => 'Delta',
            'status' => DonationStatus::COMPLETE(),
        ]);

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('search', 'Zedrick');

        $response = give(ListDonations::class)->handleRequest($mockRequest);

        $this->assertCount(1, $response->data['items']);
        $this->assertEquals($match->id, $response->data['items'][0]['id']);
    }

    /**
     * @since 4.18.0
     */
    public function testShouldFilterDonationsByFormId()
    {
        $campaign = Campaign::factory()->create();
        $match = Donation::factory()->create(['campaignId' => $campaign->id, 'formId' => 101]);
        Donation::factory()->create(['campaignId' => $campaign->id, 'formId' => 202]);

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('formId', $match->formId);

        $response = give(ListDonations::class)->handleRequest($mockRequest);

        $this->assertCount(1, $response->data['items']);
        $this->assertEquals($match->id, $response->data['items'][0]['id']);
        $this->assertEquals(1, $response->data['totalItems']);
    }

    /**
     * @since 4.19.0
     */
    public function testTotalItemsCountsEveryMatchingDonation()
    {
        $campaign = Campaign::factory()->create();
        Donation::factory()->count(3)->create([
            'campaignId' => $campaign->id,
            'mode' => DonationMode::LIVE(),
            'status' => DonationStatus::COMPLETE(),
        ]);
        Donation::factory()->count(2)->create([
            'campaignId' => $campaign->id,
            'mode' => DonationMode::TEST(),
            'status' => DonationStatus::COMPLETE(),
        ]);

        $live = $this->getMockRequest();
        $live->set_param('page', 1);
        $live->set_param('perPage', 30);
        $live->set_param('locale', 'en-US');
        $live->set_param('testMode', false);

        $test = $this->getMockRequest();
        $test->set_param('page', 1);
        $test->set_param('perPage', 30);
        $test->set_param('locale', 'en-US');
        $test->set_param('testMode', true);

        $this->assertEquals(3, give(ListDonations::class)->handleRequest($live)->data['totalItems']);
        $this->assertEquals(2, give(ListDonations::class)->handleRequest($test)->data['totalItems']);
    }

    /**
     * Sorting by a meta-backed column must survive the ID-first pagination.
     *
     * @since 4.18.0
     */
    public function testSortsByAmountAcrossPages()
    {
        $campaign = Campaign::factory()->create();
        $byAmount = [];
        foreach ([500, 100, 900, 300, 700] as $cents) {
            $byAmount[$cents] = Donation::factory()->create([
                'campaignId' => $campaign->id,
                'mode' => DonationMode::TEST(),
                'amount' => new Money($cents, 'USD'),
            ])->id;
        }
        krsort($byAmount);

        $ids = [];
        foreach ([1, 2, 3] as $page) {
            $request = $this->getMockRequest();
            $request->set_param('page', $page);
            $request->set_param('perPage', 2);
            $request->set_param('locale', 'en-US');
            $request->set_param('testMode', true);
            $request->set_param('sortColumn', 'amount');
            $request->set_param('sortDirection', 'desc');

            $response = give(ListDonations::class)->handleRequest($request);
            foreach ($response->data['items'] as $item) {
                $ids[] = (int)$item['id'];
            }
        }

        $this->assertSame(array_values($byAmount), $ids);
    }

    /**
     * Add-ons register sortable columns through givewp_donations_list_table, so any donation meta
     * key has to be sortable, not only the ones core columns use.
     *
     * @since 4.18.0
     */
    public function testSortsByAddOnColumnOnAnyMetaKey()
    {
        $listTable = give(DonationsListTable::class);
        $listTable->addColumn(new class extends ModelColumn {
            protected $sortColumn = 'company';

            public static function getId(): string
            {
                return 'company';
            }

            public function getLabel(): string
            {
                return 'Company';
            }

            public function getCellValue($model): string
            {
                return (string)$model->company;
            }
        });

        $expected = [];
        foreach (['Zebra', 'Apple', 'Mango'] as $company) {
            $expected[$company] = Donation::factory()->create([
                'mode' => DonationMode::TEST(),
                'company' => $company,
            ])->id;
        }
        ksort($expected);

        $request = $this->getMockRequest();
        $request->set_param('page', 1);
        $request->set_param('perPage', 10);
        $request->set_param('locale', 'en-US');
        $request->set_param('testMode', true);
        $request->set_param('sortColumn', 'company');
        $request->set_param('sortDirection', 'asc');

        $response = (new ListDonations($listTable))->handleRequest($request);
        $listTable->removeColumn('company');

        $this->assertSame(array_values($expected), array_map('intval', array_column($response->data['items'], 'id')));
    }

    /**
     * @since 4.18.0
     */
    public function testShouldFilterDonationsWithNoCampaign()
    {
        $campaign = Campaign::factory()->create();
        Donation::factory()->create(['campaignId' => $campaign->id]);
        $standalone = Donation::factory()->create(['campaignId' => null, 'formId' => 999999]);

        $mockRequest = $this->getMockRequest();
        $mockRequest->set_param('page', 1);
        $mockRequest->set_param('perPage', 30);
        $mockRequest->set_param('locale', 'en-US');
        $mockRequest->set_param('testMode', true);
        $mockRequest->set_param('campaignId', 'none');

        $response = give(ListDonations::class)->handleRequest($mockRequest);

        $this->assertCount(1, $response->data['items']);
        $this->assertEquals($standalone->id, $response->data['items'][0]['id']);
    }

    /**
     * @since 4.19.0
     */
    public function testFiltersByCampaignWithTestModeOff()
    {
        $campaignA = Campaign::factory()->create();
        $campaignB = Campaign::factory()->create();
        $wanted = Donation::factory()->create([
            'campaignId' => $campaignA->id,
            'mode' => DonationMode::LIVE(),
            'status' => DonationStatus::COMPLETE(),
        ]);
        Donation::factory()->create([
            'campaignId' => $campaignB->id,
            'mode' => DonationMode::LIVE(),
            'status' => DonationStatus::COMPLETE(),
        ]);
        Donation::factory()->create([
            'campaignId' => $campaignA->id,
            'mode' => DonationMode::TEST(),
            'status' => DonationStatus::COMPLETE(),
        ]);

        $request = $this->getMockRequest();
        $request->set_param('page', 1);
        $request->set_param('perPage', 30);
        $request->set_param('locale', 'en-US');
        $request->set_param('testMode', false);
        $request->set_param('campaignId', $campaignA->id);

        $response = give(ListDonations::class)->handleRequest($request);

        $this->assertCount(1, $response->data['items']);
        $this->assertEquals($wanted->id, $response->data['items'][0]['id']);
        $this->assertEquals(1, $response->data['totalItems']);
    }

    /**
     * @since 4.21.0
     */
    public function testFiltersByTwoCampaigns()
    {
        $campaignA = Campaign::factory()->create();
        $campaignB = Campaign::factory()->create();
        $campaignC = Campaign::factory()->create();
        $a = Donation::factory()->count(2)->create(['campaignId' => $campaignA->id]);
        $b = Donation::factory()->create(['campaignId' => $campaignB->id]);
        Donation::factory()->create(['campaignId' => $campaignC->id]);

        $response = $this->listDonations(['campaignId' => $campaignA->id . ',' . $campaignB->id]);

        $expected = array_merge(array_column($a, 'id'), [$b->id]);
        $this->assertEqualsCanonicalizing($expected, array_map('intval', array_column($response->data['items'], 'id')));
        $this->assertSame(3, $response->data['totalItems']);
    }

    /**
     * @since 4.21.0
     */
    public function testSingleCampaignIdKeepsItsResult()
    {
        $campaignA = Campaign::factory()->create();
        $campaignB = Campaign::factory()->create();
        Donation::factory()->count(2)->create(['campaignId' => $campaignA->id]);
        Donation::factory()->create(['campaignId' => $campaignB->id]);

        $response = $this->listDonations(['campaignId' => (string)$campaignA->id]);

        $this->assertCount(2, $response->data['items']);
        $this->assertSame(2, $response->data['totalItems']);
    }

    /**
     * @since 4.21.0
     */
    public function testNoCampaignStillWorks()
    {
        $campaign = Campaign::factory()->create();
        Donation::factory()->create(['campaignId' => $campaign->id]);
        $standalone = Donation::factory()->create(['campaignId' => null, 'formId' => 999999]);

        $response = $this->listDonations(['campaignId' => 'none']);

        $this->assertCount(1, $response->data['items']);
        $this->assertEquals($standalone->id, $response->data['items'][0]['id']);
        $this->assertSame(1, $response->data['totalItems']);
    }

    /**
     * @since 4.21.0
     */
    public function testFiltersByTwoForms()
    {
        $campaign = Campaign::factory()->create();
        $formFive = Donation::factory()->create(['campaignId' => $campaign->id, 'formId' => 5]);
        $formNine = Donation::factory()->create(['campaignId' => $campaign->id, 'formId' => 9]);
        Donation::factory()->create(['campaignId' => $campaign->id, 'formId' => 11]);

        $response = $this->listDonations(['formId' => [5, 9]]);

        $this->assertEqualsCanonicalizing(
            [$formFive->id, $formNine->id],
            array_map('intval', array_column($response->data['items'], 'id'))
        );
        $this->assertSame(2, $response->data['totalItems']);
    }

    /**
     * @since 4.21.0
     */
    public function testSingleFormIdKeepsItsResult()
    {
        $campaign = Campaign::factory()->create();
        $match = Donation::factory()->create(['campaignId' => $campaign->id, 'formId' => 5]);
        Donation::factory()->create(['campaignId' => $campaign->id, 'formId' => 9]);

        $response = $this->listDonations(['formId' => 5]);

        $this->assertCount(1, $response->data['items']);
        $this->assertEquals($match->id, $response->data['items'][0]['id']);
        $this->assertSame(1, $response->data['totalItems']);
    }

    /**
     * @since 4.21.0
     */
    public function testFiltersRecurringDonations()
    {
        $campaign = Campaign::factory()->create();
        $first = $this->createRecurringDonation($campaign->id);
        $renewal = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'type' => DonationType::RENEWAL(),
            'subscriptionId' => $first->subscriptionId,
            'mode' => DonationMode::TEST(),
        ]);
        Donation::factory()->create(['campaignId' => $campaign->id, 'subscriptionId' => 0]);

        $response = $this->listDonations(['donationType' => 'recurring']);

        $this->assertEqualsCanonicalizing(
            [$first->id, $renewal->id],
            array_map('intval', array_column($response->data['items'], 'id'))
        );
        $this->assertSame(2, $response->data['totalItems']);
    }

    /**
     * @since 4.21.0
     */
    public function testFiltersOneTimeDonationsIncludingRowsWithoutSubscriptionMeta()
    {
        $campaign = Campaign::factory()->create();
        $this->createRecurringDonation($campaign->id);
        $zero = Donation::factory()->create(['campaignId' => $campaign->id, 'subscriptionId' => 0]);
        $withoutMeta = Donation::factory()->create(['campaignId' => $campaign->id, 'subscriptionId' => 0]);

        DB::table('give_donationmeta')
            ->where('donation_id', $withoutMeta->id)
            ->where('meta_key', DonationMetaKeys::SUBSCRIPTION_ID)
            ->delete();

        $this->assertSame(
            0,
            DB::table('give_donationmeta')
                ->where('donation_id', $withoutMeta->id)
                ->where('meta_key', DonationMetaKeys::SUBSCRIPTION_ID)
                ->count()
        );

        $response = $this->listDonations(['donationType' => 'one-time']);

        $this->assertEqualsCanonicalizing(
            [$zero->id, $withoutMeta->id],
            array_map('intval', array_column($response->data['items'], 'id'))
        );
        $this->assertSame(2, $response->data['totalItems']);
    }

    /**
     * @since 4.21.0
     */
    public function testAcceptsStartAndEndWithoutOffset()
    {
        $response = $this->dispatch([
            'start' => '2026-09-01T00:00:00',
            'end' => '2026-09-15T23:59:59',
        ]);

        $this->assertSame(200, $response->get_status());
    }

    /**
     * @since 4.21.0
     */
    public function testEndBoundIncludesTheWholeLastDay()
    {
        $campaign = Campaign::factory()->create();
        $inside = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2026-09-15 23:30:00', wp_timezone()),
        ]);
        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'createdAt' => new DateTime('2026-09-16 00:00:00', wp_timezone()),
        ]);

        $response = $this->listDonations([
            'start' => '2026-09-01T00:00:00',
            'end' => '2026-09-15T23:59:59',
        ]);

        $this->assertCount(1, $response->data['items']);
        $this->assertEquals($inside->id, $response->data['items'][0]['id']);
        $this->assertSame(1, $response->data['totalItems']);
    }

    /**
     * @since 4.21.0
     */
    public function testFiftyCampaignIdsAreAccepted()
    {
        $ids = implode(',', range(1001, 1050));

        $response = $this->dispatch(['campaignId' => $ids]);

        $this->assertSame(200, $response->get_status());
    }

    /**
     * @since 4.21.0
     */
    public function testFiftyFormIdsAreAccepted()
    {
        $response = $this->dispatch(['formId' => implode(',', range(1001, 1050))]);

        $this->assertSame(200, $response->get_status());
    }

    /**
     * @since 4.21.0
     *
     * @dataProvider invalidParamsProvider
     */
    public function testRejectsInvalidValues(array $params)
    {
        $response = $this->dispatch($params);

        $this->assertSame(400, $response->get_status());
        $this->assertSame('rest_invalid_param', $response->get_data()['code']);
    }

    /**
     * @since 4.21.0
     */
    public function invalidParamsProvider(): array
    {
        return [
            'non-numeric campaign' => [['campaignId' => 'abc']],
            'non-numeric campaign in a list' => [['campaignId' => '1,abc']],
            'none inside a list' => [['campaignId' => 'none,1']],
            'non-numeric form' => [['formId' => 'abc']],
            'unknown donation type' => [['donationType' => 'x']],
            'fifty-one campaigns' => [['campaignId' => implode(',', range(1001, 1051))]],
            'fifty-one forms' => [['formId' => implode(',', range(1001, 1051))]],
        ];
    }

    /**
     * @since 4.21.0
     */
    private function createRecurringDonation(int $campaignId): Donation
    {
        $subscription = Subscription::factory()->createWithDonation(
            ['mode' => SubscriptionMode::TEST()],
            ['campaignId' => $campaignId, 'mode' => DonationMode::TEST()]
        );

        return Donation::find($subscription->initialDonation()->id);
    }

    /**
     * Calls the endpoint class directly with already-parsed params.
     *
     * @since 4.21.0
     */
    private function listDonations(array $params): \WP_REST_Response
    {
        $request = $this->getMockRequest();
        $request->set_param('page', 1);
        $request->set_param('perPage', 30);
        $request->set_param('locale', 'en-US');
        $request->set_param('testMode', true);

        foreach ($params as $key => $value) {
            $request->set_param($key, $value);
        }

        return give(ListDonations::class)->handleRequest($request);
    }

    /**
     * Sends the request through the REST server, so the route schema validates it.
     *
     * @since 4.21.0
     */
    private function dispatch(array $params): \WP_REST_Response
    {
        wp_set_current_user($this->factory()->user->create(['role' => 'administrator']));

        $request = new WP_REST_Request(WP_REST_Server::READABLE, '/give-api/v2/admin/donations');
        $request->set_query_params(array_merge(['testMode' => 'true'], $params));

        return rest_do_request($request);
    }

    /**
     *
     * @since 2.25.0
     */
    public function getMockRequest(): WP_REST_Request
    {
        return new WP_REST_Request(
            WP_REST_Server::READABLE,
            '/wp/v2/admin/donations'
        );
    }

    /**
     * @since 4.21.0 Include the raw values of each column.
     *
     * @param string $sortDirection
     *
     * @return array
     */
    public function getMockColumns(array $donations, string $sortDirection = 'desc'): array
    {
        $listTable = new DonationsListTable();
        $columns = $listTable->getColumns();

        $expectedItems = [];
        foreach ($donations as $donation) {
            $expectedItem = [];
            $expectedRawValues = [];
            foreach ($columns as $column) {
                $expectedItem[$column::getId()] = $column->getCellValue($donation, 'en-US');
                $rawValue = $column->getRawValue($donation);

                if ($rawValue !== null) {
                    $expectedRawValues[$column::getId()] = $rawValue;
                }
            }

            if ($expectedRawValues) {
                $expectedItem['rawValues'] = $expectedRawValues;
            }
            $expectedItems[] = $expectedItem;
        }

        if ($sortDirection === 'desc') {
            $expectedItems = array_reverse($expectedItems);
        }

        return $expectedItems;
    }
}

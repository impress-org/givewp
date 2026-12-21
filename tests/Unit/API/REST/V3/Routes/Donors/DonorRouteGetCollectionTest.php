<?php

namespace Unit\API\REST\V3\Routes\Donors;

use Exception;
use Give\API\REST\V3\Routes\Donors\ValueObjects\DonorRoute;
use Give\Campaigns\Models\Campaign;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationMetaKeys;
use Give\Donations\ValueObjects\DonationMode;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Donors\Models\Donor;
use Give\Framework\Database\DB;
use Give\Framework\Support\Facades\Str;
use Give\Framework\Support\ValueObjects\Money;
use Give\Tests\RestApiTestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use WP_REST_Request;
use WP_REST_Server;

/**
 * @since 4.0.0
 */
class DonorRouteGetCollectionTest extends RestApiTestCase
{
    use RefreshDatabase;

    /**
     * @since 4.0.0
     */
    public function testGetDonorsShouldReturnAllModelProperties()
    {
        $newAdminUser = $this->factory()->user->create(
            [
                'role' => 'administrator',
                'user_login' => 'testGetDonorsShouldReturnAllModelProperties',
                'user_pass' => 'testGetDonorsShouldReturnAllModelProperties',
                'user_email' => 'testGetDonorsShouldReturnAllModelProperties@test.com',
            ]
        );
        wp_set_current_user($newAdminUser);

        /** @var  Donor $donor */
        $donor = Donor::factory()->create();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
                'includeSensitiveData' => true,
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $dataJson = json_encode($response->get_data());
        $data = json_decode($dataJson, true);

        // Remove additional property add by the prepare_response_for_collection() method
        unset($data[0]['_links']);

        // TODO: show shape of DateTime objects
        $createdAtJson = json_encode($data[0]['createdAt']);

        $this->assertEquals(200, $status);
        $this->assertEquals([
            'id' => $donor->id,
            'userId' => $donor->userId,
            'createdAt' => json_decode($createdAtJson, true),
            'name' => $donor->name,
            'firstName' => $donor->firstName,
            'lastName' => $donor->lastName,
            'email' => $donor->email,
            'phone' => $donor->phone,
            'prefix' => $donor->prefix,
            'additionalEmails' => $donor->additionalEmails,
            'avatarId' => $donor->avatarId,
            'company' => $donor->company,
            'addresses' => array_map(fn ($address) => $address->toArray(), $donor->addresses),
            'avatarUrl' => null,
            'customFields' => [],
            'wpUserPermalink' => $donor->userId ? get_edit_user_link($donor->userId) : null,
            'totalAmountDonated' => $donor->totalAmountDonated->toArray(),
            'totalNumberOfDonations' => $donor->totalNumberOfDonations,
        ], $data[0]);
    }

    /**
     * @since 4.4.0
     */
    public function testGetDonorsShouldReturnSelfLink()
    {
        /** @var  Donor $donor */
        $donor = Donor::factory()->create();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        //The $response->get_data() method do not include _links data
        $data = $this->responseToData($response, true);

        $this->assertEquals(200, $status);
        $this->assertEquals($donor->id, $data[0]['id']);
        $this->assertArrayHasKey('_links', $data[0]);
        $this->assertArrayHasKey('self', $data[0]['_links']);
    }

    /**
     * @since 4.4.0
     */
    public function testGetDonorsShouldReturnStatisticsLink()
    {
        /** @var  Donor $donor */
        $donor = Donor::factory()->create();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        //The $response->get_data() method do not include _links data
        $data = $this->responseToData($response, true);

        $this->assertEquals(200, $status);
        $this->assertEquals($donor->id, $data[0]['id']);
        $this->assertArrayHasKey('_links', $data[0]);
        $this->assertArrayHasKey('givewp:statistics', $data[0]['_links']);
    }

    /**
     * @since 4.14.0 name and lastName should return only the first letter of the last name when sensitive data is not included
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsShouldNotIncludeSensitiveData()
    {
        $donor = Donor::factory()->create();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $sensitiveProperties = [
            'userId',
            'email',
            'phone',
            'additionalEmails',
            'addresses',
        ];

        $this->assertEquals(200, $status);
        $this->assertEmpty(array_intersect_key($data[0], $sensitiveProperties));

        // lastName should return only the first letter when sensitive data is not included
        $this->assertEquals(Str::substr($donor->lastName, 0, 1), $data[0]['lastName']);

        // name should return the full name and the first letter of the last name
        $this->assertEquals($donor->firstName . ' ' . Str::substr($donor->lastName, 0, 1), $data[0]['name']);
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsShouldIncludeSensitiveData()
    {
        $newAdminUser = $this->factory()->user->create(
            [
                'role' => 'administrator',
                'user_login' => 'testGetDonorsShouldIncludeSensitiveData',
                'user_pass' => 'testGetDonorsShouldIncludeSensitiveData',
                'user_email' => 'testGetDonorsShouldIncludeSensitiveData@test.com',
            ]
        );
        wp_set_current_user($newAdminUser);

        Donor::factory()->create();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
                'includeSensitiveData' => true,
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $sensitiveProperties = [
            'userId',
            'email',
            'phone',
            'additionalEmails',
            'lastName',
            'addresses',
        ];

        $this->assertEquals(200, $status);
        $this->assertNotEmpty(array_intersect_key($data[0], array_flip($sensitiveProperties)));
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsShouldReturn403ErrorWhenNotAdminUserIncludeSensitiveData()
    {
        $newSubscriberUser = $this->factory()->user->create(
            [
                'role' => 'subscriber',
                'user_login' => 'testGetDonorsShouldReturn403ErrorSensitiveData',
                'user_pass' => 'testGetDonorsShouldReturn403ErrorSensitiveData',
                'user_email' => 'testGetDonorsShouldReturn403ErrorSensitiveData@test.com',
            ]
        );
        wp_set_current_user($newSubscriberUser);

        Donor::factory()->create();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
                'includeSensitiveData' => true,
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();

        $this->assertEquals(403, $status);
    }

    /**
     * @since 4.19.2.1
     *
     * @throws Exception
     */
    public function testGetDonorsShouldReturn403WhenDonorOwnerIncludesSensitiveData()
    {
        $user = $this->factory()->user->create(['role' => 'subscriber']);
        /** @var Donor $ownDonor */
        $ownDonor = Donor::factory()->create(['userId' => $user]);
        Donor::factory()->create();
        wp_set_current_user($user);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'id' => $ownDonor->id,
                'onlyWithDonations' => false,
                'includeSensitiveData' => true,
            ]
        );

        $response = $this->dispatchRequest($request);

        $this->assertEquals(403, $response->get_status());
    }

    /**
     * @since 4.19.2.1
     *
     * @throws Exception
     */
    public function testGetDonorsShouldReturn403WhenDonorOwnerIncludesAnonymousDonors()
    {
        $user = $this->factory()->user->create(['role' => 'subscriber']);
        /** @var Donor $ownDonor */
        $ownDonor = Donor::factory()->create(['userId' => $user]);
        $this->createDonor1WithDonation(0, true);
        wp_set_current_user($user);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'id' => $ownDonor->id,
                'anonymousDonors' => 'include',
            ]
        );

        $response = $this->dispatchRequest($request);

        $this->assertEquals(403, $response->get_status());
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsShouldReturnOnlyDonorsWithDonations()
    {
        DB::query("DELETE FROM " . DB::prefix('give_donors'));

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = Donor::factory()->create();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => true,
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(1, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsShouldReturnDonorsWithOrWithoutDonations()
    {
        DB::query("DELETE FROM " . DB::prefix('give_donors'));

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = Donor::factory()->create();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
                'direction' => 'ASC',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(2, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
        $this->assertEquals($donor2->id, $data[1]['id']);
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsWithPagination()
    {
        DB::query("DELETE FROM " . DB::prefix('give_donors'));

        /** @var  Donor $donor1 */
        $donor1 = Donor::factory()->create();

        /** @var  Donor $donor2 */
        $donor2 = Donor::factory()->create();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);

        $request->set_query_params(
            [
                'onlyWithDonations' => false,
                'page' => 1,
                'per_page' => 1,
                'direction' => 'ASC',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();
        $headers = $response->get_headers();

        $this->assertEquals(200, $status);
        $this->assertEquals(1, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
        $this->assertEquals(2, $headers['X-WP-Total']);
        $this->assertEquals(2, $headers['X-WP-TotalPages']);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
                'page' => 2,
                'per_page' => 1,
                'direction' => 'ASC',
            ]
        );
        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();
        $headers = $response->get_headers();

        $this->assertEquals(200, $status);
        $this->assertEquals(1, count($data));
        $this->assertEquals($donor2->id, $data[0]['id']);
        $this->assertEquals(2, $headers['X-WP-Total']);
        $this->assertEquals(2, $headers['X-WP-TotalPages']);
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsByCampaignId()
    {
        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = $this->createDonor2WithDonation($campaign->id);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'campaignId' => $campaign->id,
                'direction' => 'ASC',
            ]
        );
        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(2, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
        $this->assertEquals($donor2->id, $data[1]['id']);
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsShouldNotIncludeAnonymousDonors()
    {
        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = $this->createDonor2WithDonation($campaign->id, true);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(1, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
    }

    /**
     * @since 4.19.0.1
     *
     * @throws Exception
     */
    public function testGetDonorsShouldNotIncludeAnonymousDonorsWhenOnlyWithDonationsIsFalse()
    {
        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $this->createDonor2WithDonation($campaign->id, true);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
                'direction' => 'ASC',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(1, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
    }

    /**
     * @since 4.19.2.1
     *
     * @throws Exception
     */
    public function testGetDonorsShouldNotIncludeAnonymousDonorsWhenSearchMatchesTheirName()
    {
        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = $this->createDonor2WithDonation($campaign->id, true);

        $donor1->email = 'donorone@example.com';
        $donor1->save();
        $donor2->email = 'donortwo@example.com';
        $donor2->save();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'search' => 'B',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(0, count($data));
    }

    /**
     * @since 4.19.2.1
     *
     * @throws Exception
     */
    public function testGetDonorsShouldNotIncludeAnonymousDonorsWhenSearchMatchesTheirNameAndOnlyWithDonationsIsFalse()
    {
        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = $this->createDonor2WithDonation($campaign->id, true);

        $donor1->email = 'donorone@example.com';
        $donor1->save();
        $donor2->email = 'donortwo@example.com';
        $donor2->save();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'search' => 'B',
                'onlyWithDonations' => false,
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(0, count($data));
    }

    /**
     * @since 4.19.2.1
     *
     * @throws Exception
     */
    public function testGetDonorsWithSearchShouldStillReturnNonAnonymousDonors()
    {
        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = $this->createDonor2WithDonation($campaign->id, true);

        $donor1->email = 'donorone@example.com';
        $donor1->save();
        $donor2->email = 'donortwo@example.com';
        $donor2->save();

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'search' => 'A',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(1, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
    }

    /**
     * @since 4.21.0.2
     *
     * @throws Exception
     */
    public function testGetDonorsSearchShouldNotMatchEmailWhenUserCannotViewDonors()
    {
        Donation::query()->delete();

        $donor1 = $this->createDonor1WithDonation();
        $donor1->email = 'zebra.walker@example.com';
        $donor1->save();

        $this->assertCount(0, $this->searchDonors('zebra'));
        $this->assertCount(0, $this->searchDonors('zebra.walker@example.com'));

        $data = $this->searchDonors('A');
        $this->assertCount(1, $data);
        $this->assertEquals($donor1->id, $data[0]['id']);
        $this->assertEquals('', $data[0]['email']);
    }

    /**
     * @since 4.21.0.2
     *
     * @throws Exception
     */
    public function testGetDonorsSearchShouldNotMatchEmailForSubscriber()
    {
        wp_set_current_user($this->factory()->user->create(['role' => 'subscriber']));

        Donation::query()->delete();

        $donor1 = $this->createDonor1WithDonation();
        $donor1->email = 'zebra.walker@example.com';
        $donor1->save();

        $this->assertCount(0, $this->searchDonors('zebra'));
    }

    /**
     * @since 4.21.0.2
     *
     * @throws Exception
     */
    public function testGetDonorsSearchShouldMatchEmailWhenUserCanViewDonors()
    {
        wp_set_current_user($this->factory()->user->create(['role' => 'administrator']));

        Donation::query()->delete();

        $donor1 = $this->createDonor1WithDonation();
        $donor1->email = 'zebra.walker@example.com';
        $donor1->save();
        $donor2 = $this->createDonor2WithDonation();
        $donor2->email = 'donortwo@example.com';
        $donor2->save();

        $data = $this->searchDonors('zebra');
        $this->assertCount(1, $data);
        $this->assertEquals($donor1->id, $data[0]['id']);
    }

    /**
     * @since 4.21.1.1
     * @since 4.21.0.2
     *
     * @throws Exception
     */
    public function testGetDonorsSearchShouldTreatPercentAndUnderscoreAsPlainCharacters()
    {
        Donation::query()->delete();

        $donor1 = $this->createDonor1WithDonation();
        $donor1->email = 'donorone@example.com';
        $donor1->save();
        $donor2 = $this->createDonor2WithDonation();
        $donor2->firstName = 'B_%B';
        $donor2->name = 'B_%B';
        $donor2->email = 'donortwo@example.com';
        $donor2->save();

        foreach (['%', '_'] as $search) {
            $data = $this->searchDonors($search);
            $this->assertCount(1, $data, "Search: $search");
            $this->assertEquals($donor2->id, $data[0]['id'], "Search: $search");
        }

        wp_set_current_user($this->factory()->user->create(['role' => 'administrator']));

        foreach (['%', '_'] as $search) {
            $data = $this->searchDonors($search);
            $this->assertCount(1, $data, "Admin search: $search");
            $this->assertEquals($donor2->id, $data[0]['id'], "Admin search: $search");
        }
    }

    /**
     * @since 4.21.0.2
     *
     * @throws Exception
     */
    public function testGetDonorsSearchShouldNotMatchRedactedAnonymousDonorsWhenUserCannotViewDonors()
    {
        Donation::query()->delete();

        $donor1 = $this->createDonor1WithDonation();
        $donor1->email = 'donorone@example.com';
        $donor1->save();
        $donor2 = $this->createDonor2WithDonation(0, true);
        $donor2->email = 'donortwo@example.com';
        $donor2->save();

        $this->assertCount(2, $this->searchDonors('', ['anonymousDonors' => 'redact']));
        $this->assertCount(0, $this->searchDonors('B', ['anonymousDonors' => 'redact']));

        $data = $this->searchDonors('A', ['anonymousDonors' => 'redact']);
        $this->assertCount(1, $data);
        $this->assertEquals($donor1->id, $data[0]['id']);

        wp_set_current_user($this->factory()->user->create(['role' => 'administrator']));

        $data = $this->searchDonors('B', ['anonymousDonors' => 'redact']);
        $this->assertCount(1, $data);
        $this->assertEquals(__('anonymous', 'give'), $data[0]['name']);
    }

    /**
     * @since 4.21.0.2
     *
     * @throws Exception
     */
    public function testGetDonorsSearchShouldNotMatchRedactedAnonymousDonorsWhenOnlyWithDonationsIsFalse()
    {
        Donation::query()->delete();

        $donor1 = $this->createDonor1WithDonation();
        $donor1->email = 'donorone@example.com';
        $donor1->save();
        $donor2 = $this->createDonor2WithDonation(0, true);
        $donor2->email = 'donortwo@example.com';
        $donor2->save();

        $params = ['anonymousDonors' => 'redact', 'onlyWithDonations' => false];

        $ids = array_column($this->getDonors($params), 'id');
        $this->assertContains($donor1->id, $ids);
        $this->assertContains(0, $ids);
        $this->assertCount(0, $this->searchDonors('B', $params));

        $data = $this->searchDonors('A', $params);
        $this->assertCount(1, $data);
        $this->assertEquals($donor1->id, $data[0]['id']);
    }

    /**
     * @since 4.19.0.1
     *
     * @throws Exception
     */
    public function testGetDonorsShouldIncludeAnonymousDonorsWhenOnlyWithDonationsIsFalse()
    {
        $newAdminUser = $this->factory()->user->create(
            [
                'role' => 'administrator',
                'user_login' => 'testIncludeAnonDonorsNoWithDonations',
                'user_pass' => 'testIncludeAnonDonorsNoWithDonations',
                'user_email' => 'testIncludeAnonDonorsNoWithDonations@test.com',
            ]
        );
        wp_set_current_user($newAdminUser);

        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = $this->createDonor2WithDonation($campaign->id, true);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'onlyWithDonations' => false,
                'anonymousDonors' => 'include',
                'direction' => 'ASC',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(2, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
        $this->assertEquals($donor2->id, $data[1]['id']);
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsShouldIncludeAnonymousDonors()
    {
        $newAdminUser = $this->factory()->user->create(
            [
                'role' => 'administrator',
                'user_login' => 'testGetDonorsShouldIncludeAnonymousDonors',
                'user_pass' => 'testGetDonorsShouldIncludeAnonymousDonors',
                'user_email' => 'testGetDonorsShouldIncludeAnonymousDonors@test.com',
            ]
        );
        wp_set_current_user($newAdminUser);

        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = $this->createDonor2WithDonation($campaign->id, true);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'anonymousDonors' => 'include',
                'direction' => 'ASC',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(2, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
        $this->assertEquals($donor2->id, $data[1]['id']);
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsShouldReturn403ErrorWhenNotAdminUserIncludeAnonymousDonors()
    {
        $newSubscriberUser = $this->factory()->user->create(
            [
                'role' => 'subscriber',
                'user_login' => 'testGetDonorsShouldReturn403ErrorAnonymousDonors',
                'user_pass' => 'testGetDonorsShouldReturn403ErrorAnonymousDonors',
                'user_email' => 'testGetDonorsShouldReturn403ErrorAnonymousDonors@test.com',
            ]
        );
        wp_set_current_user($newSubscriberUser);

        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $this->createDonor1WithDonation($campaign->id);
        $this->createDonor2WithDonation($campaign->id, true);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'anonymousDonors' => 'include',
                'direction' => 'ASC',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();

        $this->assertEquals(403, $status);
    }

    /**
     * @since 4.0.0
     *
     * @throws Exception
     */
    public function testGetDonorsShouldRedactAnonymousDonors()
    {
        Donation::query()->delete();

        /** @var Campaign $campaign */
        $campaign = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign->id);
        $donor2 = $this->createDonor2WithDonation($campaign->id, true);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params(
            [
                'anonymousDonors' => 'redact',
                'direction' => 'ASC',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(2, count($data));
        $this->assertEquals($donor1->id, $data[0]['id']);
        $this->assertEquals(0, $data[1]['id']);

        $anonymousDataRedacted = [
            'name',
            'firstName',
            'lastName',
            'prefix',
        ];

        foreach ($anonymousDataRedacted as $property) {
            $this->assertEquals(__('anonymous', 'give'), $data[1][$property]);
        }
    }

    /**
     * @since 4.21.0 Add test-mode donations so MariaDB plans the campaign filter the same way on every run.
     * @since 4.14.0 Update createdAt comparison to expect string format instead of DateTime object
     * @since 4.0.0
     *
     * @dataProvider sortableColumnsDataProvider
     *
     * @throws Exception
     */
    public function testGetDonorsSortedByColumns($sortableColumn)
    {
        $newAdminUser = $this->factory()->user->create(
            [
                'role' => 'administrator',
                'user_login' => $sortableColumn . 'testGetDonorsSortedByColumns',
                'user_pass' => $sortableColumn . 'testGetDonorsSortedByColumns',
                'user_email' => $sortableColumn . 'testGetDonorsSortedByColumns@test.com',
            ]
        );
        wp_set_current_user($newAdminUser);

        DB::query("DELETE FROM " . DB::prefix('give_donors'));

        /** @var Campaign $campaign1 */
        $campaign1 = Campaign::factory()->create();

        /** @var Campaign $campaign2 */
        $campaign2 = Campaign::factory()->create();

        $donor1 = $this->createDonor1WithDonation($campaign1->id);
        $donor2 = $this->createDonor2WithDonation($campaign1->id);
        $donor3 = $this->createDonor3WithDonation($campaign2->id);

        /*
         * With only three donors, MariaDB can plan the campaign filter as a semi-join that drops a
         * donor, so the test failed at random. Test-mode donations are left out of this live-mode
         * list but give MariaDB enough rows to choose its usual plan.
         */
        $this->createTestModeDonations($campaign1->id, 20);

        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);

        /**
         * Ascendant Direction
         */
        $request->set_query_params(
            [
                'includeSensitiveData' => true,
                'page' => 1,
                'per_page' => 30,
                'sort' => $sortableColumn,
                'direction' => 'ASC',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(3, count($data));

        // Format createdAt as string for comparison if it's a DateTime object
        $expected1 = $sortableColumn === 'createdAt' && $donor1->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor1->{$sortableColumn}->format('c'))
            : $donor1->{$sortableColumn};
        $expected2 = $sortableColumn === 'createdAt' && $donor2->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor2->{$sortableColumn}->format('c'))
            : $donor2->{$sortableColumn};
        $expected3 = $sortableColumn === 'createdAt' && $donor3->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor3->{$sortableColumn}->format('c'))
            : $donor3->{$sortableColumn};

        $this->assertEquals($expected1, $data[0][$sortableColumn]);
        $this->assertEquals($expected2, $data[1][$sortableColumn]);
        $this->assertEquals($expected3, $data[2][$sortableColumn]);

        $request->set_query_params(
            [
                'includeSensitiveData' => true,
                'page' => 1,
                'per_page' => 30,
                'sort' => $sortableColumn,
                'direction' => 'ASC',
                'campaignId' => $campaign1->id, // Filtering by campaignId
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(2, count($data));

        // Format createdAt as string for comparison if it's a DateTime object
        $expected1 = $sortableColumn === 'createdAt' && $donor1->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor1->{$sortableColumn}->format('c'))
            : $donor1->{$sortableColumn};
        $expected2 = $sortableColumn === 'createdAt' && $donor2->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor2->{$sortableColumn}->format('c'))
            : $donor2->{$sortableColumn};

        $this->assertEquals($expected1, $data[0][$sortableColumn]);
        $this->assertEquals($expected2, $data[1][$sortableColumn]);

        /**
         * Descendant Direction
         */
        $request->set_query_params(
            [
                'includeSensitiveData' => true,
                'page' => 1,
                'per_page' => 3,
                'sort' => $sortableColumn,
                'direction' => 'DESC',
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(3, count($data));
        // Format createdAt as string for comparison if it's a DateTime object
        $expected3 = $sortableColumn === 'createdAt' && $donor3->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor3->{$sortableColumn}->format('c'))
            : $donor3->{$sortableColumn};
        $expected2 = $sortableColumn === 'createdAt' && $donor2->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor2->{$sortableColumn}->format('c'))
            : $donor2->{$sortableColumn};
        $expected1 = $sortableColumn === 'createdAt' && $donor1->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor1->{$sortableColumn}->format('c'))
            : $donor1->{$sortableColumn};

        $this->assertEquals($expected3, $data[0][$sortableColumn]);
        $this->assertEquals($expected2, $data[1][$sortableColumn]);
        $this->assertEquals($expected1, $data[2][$sortableColumn]);

        $request->set_query_params(
            [
                'includeSensitiveData' => true,
                'page' => 1,
                'per_page' => 30,
                'sort' => $sortableColumn,
                'direction' => 'DESC',
                'campaignId' => $campaign1->id, // Filtering by campaignId
            ]
        );

        $response = $this->dispatchRequest($request);

        $status = $response->get_status();
        $data = $response->get_data();

        $this->assertEquals(200, $status);
        $this->assertEquals(2, count($data));

        // Format createdAt as string for comparison if it's a DateTime object
        $expected2 = $sortableColumn === 'createdAt' && $donor2->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor2->{$sortableColumn}->format('c'))
            : $donor2->{$sortableColumn};
        $expected1 = $sortableColumn === 'createdAt' && $donor1->{$sortableColumn} instanceof \DateTime
            ? mysql_to_rfc3339($donor1->{$sortableColumn}->format('c'))
            : $donor1->{$sortableColumn};

        $this->assertEquals($expected2, $data[0][$sortableColumn]);
        $this->assertEquals($expected1, $data[1][$sortableColumn]);
    }

    /**
     * @since 4.0.0
     */
    public function sortableColumnsDataProvider(): array
    {
        return [
            ['id'],
            ['createdAt'],
            ['name'],
            ['firstName'],
            ['lastName'],
            ['totalAmountDonated'],
            ['totalNumberOfDonations'],
        ];
    }

    /**
     * @since 4.13.1 updated amount
     * @since 4.0.0
     *
     * @throws Exception
     */
    private function createDonor1WithDonation(int $campaignId = 0, bool $anonymous = false): Donor
    {
        /** @var  Donation $donation1 */
        $donation1 = Donation::factory()->create([
            'status' => DonationStatus::COMPLETE(),
            'anonymous' => $anonymous,
            'mode' => DonationMode::LIVE(),
        ]);
        $donor1 = $donation1->donor;

        $donor1->firstName = 'A';
        $donor1->lastName = 'A';
        $donor1->name = 'A A';
        $donor1->totalAmountDonated = Money::fromDecimal(90.99, 'USD');
        $donor1->totalNumberOfDonations = 1;
        $donor1->save();

        give()->payment_meta->update_meta($donation1->id, DonationMetaKeys::DONOR_ID, $donor1->id);

        if ($campaignId) {
            give()->payment_meta->update_meta($donation1->id, DonationMetaKeys::CAMPAIGN_ID, $campaignId);
        }

        return Donor::find($donor1->id);
    }

    /**
     * @since 4.13.1 updated amount
     * @since 4.0.0
     *
     * @throws Exception
     */
    private function createDonor2WithDonation(int $campaignId = 0, bool $anonymous = false): Donor
    {
        /** @var  Donation $donation2 */
        $donation2 = Donation::factory()->create([
            'status' => DonationStatus::COMPLETE(),
            'anonymous' => $anonymous,
            'mode' => DonationMode::LIVE(),
        ]);
        $donor2 = $donation2->donor;

        $donor2->firstName = 'B';
        $donor2->lastName = 'B';
        $donor2->name = 'B B';
        $donor2->totalAmountDonated = Money::fromDecimal(189.00, 'USD');
        $donor2->totalNumberOfDonations = 2;
        $donor2->save();

        give()->payment_meta->update_meta($donation2->id, DonationMetaKeys::DONOR_ID, $donor2->id);

        if ($campaignId) {
            give()->payment_meta->update_meta($donation2->id, DonationMetaKeys::CAMPAIGN_ID, $campaignId);
        }

        return Donor::find($donor2->id);
    }

    /**
     * @since 4.13.1 updated amount
     * @since 4.0.0
     *
     * @throws Exception
     */
    private function createDonor3WithDonation(int $campaignId = 0, bool $anonymous = false): Donor
    {
        /** @var  Donation $donation3 */
        $donation3 = Donation::factory()->create([
            'status' => DonationStatus::COMPLETE(),
            'anonymous' => $anonymous,
            'mode' => DonationMode::LIVE(),
        ]);
        $donor3 = $donation3->donor;

        $donor3->firstName = 'C';
        $donor3->lastName = 'C';
        $donor3->name = 'C C';
        $donor3->totalAmountDonated = Money::fromDecimal(289.00, 'USD');
        $donor3->totalNumberOfDonations = 3;
        $donor3->save();

        give()->payment_meta->update_meta($donation3->id, DonationMetaKeys::DONOR_ID, $donor3->id);

        if ($campaignId) {
            give()->payment_meta->update_meta($donation3->id, DonationMetaKeys::CAMPAIGN_ID, $campaignId);
        }

        return Donor::find($donor3->id);
    }

    /**
     * @since 4.21.0.2
     */
    private function searchDonors(string $search, array $params = []): array
    {
        return $this->getDonors(array_merge($search === '' ? [] : ['search' => $search], $params));
    }

    /**
     * @since 4.21.0.2
     */
    private function getDonors(array $params): array
    {
        $route = '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE;
        $request = new WP_REST_Request(WP_REST_Server::READABLE, $route);
        $request->set_query_params($params);

        $response = $this->dispatchRequest($request);
        $this->assertEquals(200, $response->get_status());

        return $response->get_data();
    }

    /**
     * @since 4.21.0
     */
    private function createTestModeDonations(int $campaignId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            Donation::factory()->create([
                'campaignId' => $campaignId,
                'mode' => DonationMode::TEST(),
                'status' => DonationStatus::COMPLETE(),
            ]);
        }
    }

    /**
     * @dataProvider searchTerms
     *
     * @since 4.21.1.1
     */
    public function testSearchMatchesTheNameTheUserCanSee(string $role, string $term, int $expected)
    {
        Donation::query()->delete();
        Donor::factory()->create([
            'firstName' => 'Alice',
            'lastName' => 'Marlowe',
            'name' => 'Alice Marlowe',
            'email' => 'donor@example.com',
        ]);
        // Matches none of the terms, so a total that ignores the search would count two.
        Donor::factory()->create([
            'firstName' => 'Bob',
            'lastName' => 'Quimby',
            'name' => 'Bob Quimby',
            'email' => 'other@test.org',
        ]);

        $request = new WP_REST_Request(WP_REST_Server::READABLE, '/' . DonorRoute::NAMESPACE . '/' . DonorRoute::BASE);
        $request->set_query_params(['search' => $term, 'onlyWithDonations' => false]);
        wp_set_current_user($role ? self::factory()->user->create(['role' => $role]) : 0);

        $response = $this->dispatchRequest($request);

        $this->assertCount($expected, $response->get_data());
        $this->assertEquals($expected, $response->get_headers()['X-WP-Total']);
    }

    /**
     * @since 4.21.1.1
     */
    public function searchTerms(): array
    {
        return [
            'visitor, first name' => ['', 'alice', 1],
            'visitor, name as shown' => ['', 'Alice M', 0],
            'visitor, last initial' => ['', ' M', 0],
            'visitor, more of the last name' => ['', 'Alice Ma', 0],
            'visitor, last name' => ['', 'Marlowe', 0],
            'visitor, email' => ['', 'donor@', 0],
            'visitor, wildcard' => ['', 'Alice _a', 0],
            'administrator, last name' => ['administrator', 'Marlowe', 1],
            'administrator, email' => ['administrator', 'donor@', 1],
        ];
    }

    /**
     * @since 4.21.1.1
     */
    public function testSearchByVisitorUsesTheNameThatIsShownWhenTheFullNameDiffers()
    {
        Donation::query()->delete();
        $donor = Donor::factory()->create(['firstName' => 'Alice', 'lastName' => 'Marlowe', 'name' => 'Old Name']);
        wp_set_current_user(0);

        $params = ['onlyWithDonations' => false];

        $this->assertSame([$donor->id], array_column($this->searchDonors('Alice', $params), 'id'));
        $this->assertCount(0, $this->searchDonors('Old', $params));
    }

    /**
     * @dataProvider nameSorts
     *
     * @since 4.21.1.1
     */
    public function testSortUsesOnlyTheNameTheUserCanSee(string $role, string $sort, array $expected)
    {
        Donation::query()->delete();
        DB::query('DELETE FROM ' . DB::prefix('give_donors'));
        // The hidden parts sort in the reverse order of the first names.
        foreach ([['Anna', 'Zimmer', 'Zed'], ['Bob', 'Young', 'Yan'], ['Carl', 'Adams', 'Abe']] as [$first, $last, $full]) {
            Donor::factory()->create(['firstName' => $first, 'lastName' => $last, 'name' => "$full $last"]);
        }
        wp_set_current_user($role ? self::factory()->user->create(['role' => $role]) : 0);

        $data = $this->getDonors(['sort' => $sort, 'direction' => 'ASC', 'onlyWithDonations' => false]);

        $this->assertSame($expected, array_column($data, 'firstName'));
    }

    /**
     * @since 4.21.1.1
     */
    public function nameSorts(): array
    {
        return [
            'visitor, last name' => ['', 'lastName', ['Anna', 'Bob', 'Carl']],
            'visitor, full name' => ['', 'name', ['Anna', 'Bob', 'Carl']],
            'administrator, last name' => ['administrator', 'lastName', ['Carl', 'Bob', 'Anna']],
            'administrator, full name' => ['administrator', 'name', ['Carl', 'Bob', 'Anna']],
        ];
    }

    /**
     * @since 4.21.1.1
     */
    public function testSortByNameDoesNotOrderRedactedDonorsByTheirHiddenName()
    {
        Donation::query()->delete();
        DB::query('DELETE FROM ' . DB::prefix('give_donors'));
        $shown = $this->createDonor1WithDonation();
        $shown->firstName = 'Zoe';
        $shown->save();
        $redacted = $this->createDonor2WithDonation(0, true);
        $redacted->firstName = 'Aaron';
        $redacted->save();
        wp_set_current_user(0);

        foreach (['name', 'firstName', 'lastName'] as $sort) {
            $data = $this->getDonors(['anonymousDonors' => 'redact', 'sort' => $sort, 'direction' => 'ASC']);

            $this->assertSame([$shown->id, 0], array_column($data, 'id'), $sort);
        }
    }
}

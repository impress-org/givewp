<?php

namespace Give\Tests\Unit\API\REST\V3\Routes\Campaigns;

use Give\API\REST\V3\Routes\Campaigns\ValueObjects\CampaignRoute;
use Give\Campaigns\Models\Campaign;
use Give\Campaigns\ValueObjects\CampaignStatus;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Support\ValueObjects\Money;
use Give\Tests\RestApiTestCase;
use Give\Tests\TestTraits\HasDefaultWordPressUsers;
use Give\Tests\TestTraits\RefreshDatabase;
use WP_REST_Server;

/**
 * @since 4.13.1
 */
final class CampaignCommentsControllerTest extends RestApiTestCase
{
    use RefreshDatabase;
    use HasDefaultWordPressUsers;

    /**
     * @since 4.20.0.2 Renamed from testReturnsCommentsIncludingAnonymousByDefault; anonymous donations
     *   are now always excluded, for both a logged-out and an administrator request.
     * @since 4.13.1
     *
     * @dataProvider userRoleDataProvider
     */
    public function testExcludesAnonymousDonations(string $userRole): void
    {
        $campaign = Campaign::factory()->create();

        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(1000, 'USD'),
            'comment' => 'Great work!',
            'anonymous' => false,
            'firstName' => 'John',
            'lastName' => 'Doe',
            'email' => 'john.doe@example.com',
        ]);

        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(2000, 'USD'),
            'comment' => 'Keep it up!',
            'anonymous' => true,
            'firstName' => 'Jane',
            'lastName' => 'Smith',
            'email' => 'jane.smith@example.com',
        ]);

        $route = '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments';
        $request = $this->createRequest('GET', $route, [], $userRole);
        $request->set_param('id', $campaign->id);
        $request->set_param('anonymous', true);

        $response = $this->dispatchRequest($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();

        $this->assertCount(1, $data);
        $this->assertEquals('Great work!', $data[0]['comment']);
        $this->assertFalse($data[0]['anonymous']);
        $this->assertIsString($data[0]['date']);
        $this->assertArrayHasKey('donorName', $data[0]);
    }

    /**
     * @since 4.20.0.2
     */
    public function userRoleDataProvider(): array
    {
        return [
            'logged out' => ['anonymous'],
            'administrator' => ['administrator'],
        ];
    }

    /**
     * The anonymous param is kept for backward compatibility with saved block/shortcode
     * attributes, but it no longer has any effect: anonymous donations are always excluded.
     *
     * @since 4.20.0.2
     * @since 4.13.1
     */
    public function testExcludesAnonymousWhenAnonymousParamFalse(): void
    {
        $campaign = Campaign::factory()->create();

        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(1000, 'USD'),
            'comment' => 'Visible comment',
            'anonymous' => false,
            'firstName' => 'Alice',
            'lastName' => 'Walker',
        ]);

        Donation::factory()->create([
            'campaignId' => $campaign->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(2000, 'USD'),
            'comment' => 'Hidden anonymous',
            'anonymous' => true,
            'firstName' => 'Bob',
            'lastName' => 'Marley',
        ]);

        $route = '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments';
        $request = $this->createRequest('GET', $route);
        $request->set_param('id', $campaign->id);
        $request->set_param('anonymous', false);

        $response = $this->dispatchRequest($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();

        $this->assertCount(1, $data);
        $this->assertEquals('Visible comment', $data[0]['comment']);
        $this->assertFalse($data[0]['anonymous']);
    }

    /**
     * A donation with no anonymous meta row at all (legacy data) must still be returned.
     *
     * @since 4.20.0.2
     */
    public function testKeepsCommentsOfDonationsWithoutAnonymousFlag(): void
    {
        $campaign = Campaign::factory()->create();

        $donation = Donation::factory()->create([
            'campaignId' => $campaign->id,
            'status' => DonationStatus::COMPLETE(),
            'amount' => new Money(1000, 'USD'),
            'comment' => 'No anonymous flag at all',
            'anonymous' => false,
            'firstName' => 'Carol',
            'lastName' => 'King',
        ]);

        give()->payment_meta->delete_meta($donation->id, '_give_anonymous_donation');

        $route = '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments';
        $request = $this->createRequest('GET', $route);
        $request->set_param('id', $campaign->id);

        $response = $this->dispatchRequest($request);

        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();

        $this->assertCount(1, $data);
        $this->assertEquals('No anonymous flag at all', $data[0]['comment']);
    }

    /**
     * @since 4.15.0
     */
    public function testUnauthenticatedUserCannotViewCommentsOnDraftCampaign(): void
    {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT()]);

        $request = $this->createRequest(WP_REST_Server::READABLE, '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments');
        $request->set_param('id', $campaign->id);

        $response = $this->dispatchRequest($request);

        $this->assertEquals(401, $response->get_status());
        $this->assertErrorResponse('rest_forbidden', $response, 401);
    }

    /**
     * @since 4.15.0
     */
    public function testUnauthenticatedUserCannotViewCommentsOnArchivedCampaign(): void
    {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::ARCHIVED()]);

        $request = $this->createRequest(WP_REST_Server::READABLE, '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments');
        $request->set_param('id', $campaign->id);

        $response = $this->dispatchRequest($request);

        $this->assertEquals(401, $response->get_status());
        $this->assertErrorResponse('rest_forbidden', $response, 401);
    }

    /**
     * @since 4.15.0
     */
    public function testAuthenticatedNonAdminCannotViewCommentsOnDraftCampaign(): void
    {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT()]);

        $request = $this->createRequest(WP_REST_Server::READABLE, '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments', [], 'subscriber');
        $request->set_param('id', $campaign->id);

        $response = $this->dispatchRequest($request);

        $this->assertEquals(403, $response->get_status());
        $this->assertErrorResponse('rest_forbidden', $response, 403);
    }

    /**
     * @since 4.15.0
     */
    public function testAuthenticatedNonAdminCannotViewCommentsOnArchivedCampaign(): void
    {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::ARCHIVED()]);

        $request = $this->createRequest(WP_REST_Server::READABLE, '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments', [], 'subscriber');
        $request->set_param('id', $campaign->id);

        $response = $this->dispatchRequest($request);

        $this->assertEquals(403, $response->get_status());
        $this->assertErrorResponse('rest_forbidden', $response, 403);
    }

    /**
     * @since 4.15.0
     */
    public function testAdminCanViewCommentsOnDraftCampaign(): void
    {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT()]);

        $request = $this->createRequest(WP_REST_Server::READABLE, '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments', [], 'administrator');
        $request->set_param('id', $campaign->id);

        $this->assertEquals(200, $this->dispatchRequest($request)->get_status());
    }

    /**
     * @since 4.15.0
     */
    public function testAdminCanViewCommentsOnArchivedCampaign(): void
    {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::ARCHIVED()]);

        $request = $this->createRequest(WP_REST_Server::READABLE, '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments', [], 'administrator');
        $request->set_param('id', $campaign->id);

        $this->assertEquals(200, $this->dispatchRequest($request)->get_status());
    }

    /**
     * @since 4.15.0
     */
    public function testAnyoneCanViewCommentsOnActiveCampaign(): void
    {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::ACTIVE()]);

        $request = $this->createRequest(WP_REST_Server::READABLE, '/' . CampaignRoute::NAMESPACE . '/campaigns/' . $campaign->id . '/comments');
        $request->set_param('id', $campaign->id);

        $this->assertEquals(200, $this->dispatchRequest($request)->get_status());
    }
}

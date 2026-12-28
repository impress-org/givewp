<?php

namespace Give\Tests\Unit\FormBuilder\EmailPreview\Routes;

use Give\Donations\Models\Donation;
use Give\Tests\RestApiTestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use WP_REST_Request;

/**
 * The Form Builder email previews show sample data or the current user's own data.
 *
 * @since 4.21.1.1
 */
class EmailPreviewRoutesTest extends RestApiTestCase
{
    use RefreshDatabase;

    /**
     * @var string[] Messages handed to wp_mail() during the test.
     */
    private $sentMessages = [];

    /**
     * The mailer settings before the test: previews change them on the shared mailer.
     *
     * @var array
     */
    private $mailerState = [];

    /**
     * @var \Closure Stops mail during the test and records it.
     */
    private $mailFilter;

    /**
     * @since 4.21.1.1
     */
    public function setUp(): void
    {
        parent::setUp();

        foreach (['template', 'content_type', 'html', 'heading'] as $property) {
            $reflection = new \ReflectionProperty(get_class(Give()->emails), $property);
            $reflection->setAccessible(true);
            $this->mailerState[$property] = $reflection->getValue(Give()->emails);
        }

        $this->sentMessages = [];
        $this->mailFilter = function ($return, $atts) {
            $this->sentMessages[] = $atts['message'];

            return true;
        };
        add_filter('pre_wp_mail', $this->mailFilter, 10, 2);

        wp_set_current_user(self::factory()->user->create(['role' => 'give_worker']));
    }

    /**
     * @since 4.21.1.1
     */
    public function tearDown(): void
    {
        foreach ($this->mailerState as $property => $value) {
            Give()->emails->__set($property, $value);
        }

        $_GET = [];
        remove_filter('pre_wp_mail', $this->mailFilter);

        parent::tearDown();
    }

    /**
     * @since 4.21.1.1
     */
    public function testTestEmailShowsTheCurrentUserAndSampleData()
    {
        $donation = Donation::factory()->create(['email' => 'donor@example.org']);

        $response = $this->sendTestEmail();

        $this->assertSame(200, $response->get_status());
        $this->assertCount(1, $this->sentMessages);
        $this->assertStringContainsString(wp_get_current_user()->user_email, $this->sentMessages[0]);
        $this->assertStringNotContainsString($donation->email, $this->sentMessages[0]);
    }

    /**
     * @since 4.21.1.1
     *
     * @dataProvider recordArguments
     */
    public function testRoutesDoNotAcceptADonationOrDonorInTheUrl(string $argument)
    {
        $donation = Donation::factory()->create(['email' => 'donor@example.org']);
        $_GET[$argument] = (string)$donation->id;

        $response = $this->sendTestEmail();

        $this->assertSame(403, $response->get_status());
        $this->assertCount(0, $this->sentMessages);

        foreach (['show', 'send'] as $route) {
            $this->assertFalse($this->isAllowed($route), $route);
        }
    }

    /**
     * @since 4.21.1.1
     */
    public function testRoutesAllowFormEditors()
    {
        foreach (['show', 'send'] as $route) {
            $this->assertTrue($this->isAllowed($route), $route);
        }
    }

    /**
     * @since 4.21.1.1
     */
    public function recordArguments(): array
    {
        return [
            'donation' => ['preview_id'],
            'user' => ['user_id'],
            'fundraiser' => ['new_fundraiser_joined_user_id'],
        ];
    }

    /**
     * @since 4.21.1.1
     */
    private function sendTestEmail(): \WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/givewp/form-builder/email-preview/send');
        $request->set_query_params($_GET);
        $request->set_body_params([
            'form_id' => '1',
            'email_type' => 'donation-receipt',
            'email_address' => wp_get_current_user()->user_email,
            'email_subject' => 'Test',
            'email_heading' => 'Test',
            'email_message' => '{user_email} {receipt_link}',
            'email_template' => 'default',
            'email_content_type' => 'text/html',
        ]);

        return $this->dispatchRequest($request);
    }

    /**
     * Asks the permission callback only: the show route ends the request after printing the preview.
     *
     * @since 4.21.1.1
     */
    private function isAllowed(string $route): bool
    {
        $handlers = $this->server->get_routes()["/givewp/form-builder/email-preview/$route"];

        return call_user_func($handlers[0]['permission_callback'], new WP_REST_Request('POST'));
    }
}

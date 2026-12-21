<?php

namespace Give\Tests\Unit\FormBuilder\EmailPreview;

use Give\Tests\RestApiTestCase;
use Give\Tests\TestTraits\HasDefaultGiveWPUsers;
use Give\Tests\TestTraits\HasDefaultWordPressUsers;
use Give\Tests\TestTraits\RefreshDatabase;
use WP_REST_Response;
use WP_REST_Server;

/**
 * @since 4.21.1.1
 */
class SendEmailPreviewTest extends RestApiTestCase
{
    use RefreshDatabase;
    use HasDefaultWordPressUsers;
    use HasDefaultGiveWPUsers;

    /**
     * @since 4.21.1.1
     */
    public function setUp(): void
    {
        parent::setUp();

        reset_phpmailer_instance();
        Give()->emails->__set('from_name', '');
        Give()->emails->__set('from_address', '');

        give_update_option('from_name', 'Example Charity');
        give_update_option('from_email', 'donations@example.org');
    }

    /**
     * @since 4.21.1.1
     *
     * @dataProvider settingsManagerRoles
     */
    public function testSettingsManagersCanSendToAnyAddress(string $role): void
    {
        $response = $this->sendTestEmail($role, 'someone@example.net');

        $this->assertSame(200, $response->get_status());
        $this->assertTrue($response->get_data());
        $this->assertSame(['someone@example.net'], $this->getSentRecipients());
        $this->assertSentFromSiteSender();
    }

    /**
     * @since 4.21.1.1
     */
    public function settingsManagerRoles(): array
    {
        return [
            ['administrator'],
            ['give_manager'],
        ];
    }

    /**
     * @since 4.21.1.1
     */
    public function testFormEditorCanSendToTheirOwnAddress(): void
    {
        $ownEmail = get_userdata(self::$users['give_worker'])->user_email;

        $response = $this->sendTestEmail('give_worker', strtoupper($ownEmail));

        $this->assertSame(200, $response->get_status());
        $this->assertTrue($response->get_data());
        $this->assertSame([$ownEmail], $this->getSentRecipients());
        $this->assertSentFromSiteSender();
    }

    /**
     * @since 4.21.1.1
     *
     * @dataProvider otherAddresses
     */
    public function testFormEditorCannotSendToOtherAddresses(string $address): void
    {
        $ownEmail = get_userdata(self::$users['give_worker'])->user_email;

        $response = $this->sendTestEmail('give_worker', sprintf($address, $ownEmail));

        $this->assertSame(403, $response->get_status());
        $this->assertSame('givewp_email_preview_recipient_not_allowed', $response->get_data()['code']);
        $this->assertNotEmpty($response->get_data()['message']);
        $this->assertFalse(tests_retrieve_phpmailer_instance()->get_sent());
    }

    /**
     * @since 4.21.1.1
     */
    public function otherAddresses(): array
    {
        return [
            'another address' => ['someone@example.net'],
            'empty' => [''],
            'comma list' => ['%s,someone@example.net'],
            'semicolon list' => ['%s;someone@example.net'],
            'line breaks' => ["%s\r\nBcc: someone@example.net"],
            'display name' => ['%s <someone@example.net>'],
        ];
    }

    /**
     * @since 4.21.1.1
     */
    public function testExtraRequestParametersDoNotChangeRecipientsOrSender(): void
    {
        $ownEmail = get_userdata(self::$users['give_worker'])->user_email;

        $response = $this->sendTestEmail('give_worker', $ownEmail, [
            'email_recipient' => ['someone@example.net'],
            'recipient' => 'someone@example.net',
            'to' => 'someone@example.net',
            'headers' => 'Bcc: someone@example.net',
            'email_headers' => 'Cc: someone@example.net',
            'email_from_name' => 'Someone',
            'email_from_email' => 'someone@example.net',
            'email_subject' => "Subject\r\nBcc: someone@example.net",
        ]);

        $this->assertSame(200, $response->get_status());
        $this->assertSame([$ownEmail], $this->getSentRecipients());
        $this->assertSentFromSiteSender();
    }

    /**
     * @since 4.21.1.1
     */
    private function sendTestEmail(string $role, string $address, array $params = []): WP_REST_Response
    {
        $request = $this->createRequest(
            WP_REST_Server::CREATABLE,
            '/givewp/form-builder/email-preview/send',
            [],
            $role
        );

        $request->set_body_params(array_merge([
            'form_id' => 1,
            'email_type' => 'donation-receipt',
            'email_address' => $address,
            'email_subject' => 'Subject',
            'email_heading' => 'Heading',
            'email_message' => 'Message',
            'email_template' => 'default',
            'email_content_type' => 'text/html',
        ], $params));

        return $this->dispatchRequest($request);
    }

    /**
     * Every address the message was sent to, including copies.
     *
     * @since 4.21.1.1
     */
    private function getSentRecipients(): array
    {
        $sent = tests_retrieve_phpmailer_instance()->get_sent();

        return array_column(array_merge($sent->to, $sent->cc, $sent->bcc), 0);
    }

    /**
     * @since 4.21.1.1
     */
    private function assertSentFromSiteSender(): void
    {
        $mailer = tests_retrieve_phpmailer_instance();

        $this->assertSame('donations@example.org', $mailer->From);
        $this->assertSame('Example Charity', $mailer->FromName);
    }
}

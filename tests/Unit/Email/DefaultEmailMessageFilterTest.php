<?php

namespace Give\Tests\Unit\Email;

use Give\Tests\TestCase;
use Give_Email_Access_Email;
use Give_Email_Notification;
use Give_Failed_Donation_Email;
use Give_New_Donation_Email;
use Give_New_Donor_Register_Email;
use Give_New_Offline_Donation_Email;

/**
 * @since 4.21.0
 */
class DefaultEmailMessageFilterTest extends TestCase
{
    /**
     * @since 4.21.0
     */
    public function emailProvider(): array
    {
        return [
            'new offline donation' => [Give_New_Offline_Donation_Email::class, 'new-offline-donation'],
            'new donor register' => [Give_New_Donor_Register_Email::class, 'new-donor-register'],
            'new donation' => [Give_New_Donation_Email::class, 'new-donation'],
            'failed donation' => [Give_Failed_Donation_Email::class, 'failed-donation'],
            'email access' => [Give_Email_Access_Email::class, 'email-access'],
        ];
    }

    /**
     * @since 4.21.0
     *
     * @dataProvider emailProvider
     */
    public function testDefaultMessageFilterAppliesOnceOutsideAdmin(string $class, string $id)
    {
        $this->assertFalse(is_admin());

        give_delete_option("{$id}_email_message");

        add_filter("give_{$id}_get_default_email_message", static function ($message) {
            return $message . ' QA-MARKER';
        });

        /** @var Give_Email_Notification $email */
        $email = new $class();
        $email->init();

        $this->assertSame(1, substr_count($email->get_email_message(), 'QA-MARKER'));
    }
}

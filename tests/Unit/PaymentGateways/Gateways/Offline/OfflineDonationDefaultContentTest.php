<?php

namespace Give\Tests\Unit\PaymentGateways\Gateways\Offline;

use Give\Tests\TestCase;

/**
 * @since TBD
 */
final class OfflineDonationDefaultContentTest extends TestCase
{
    /**
     * @since TBD
     */
    public function testEmailContentFilterLeavesTheInstructionsAlone(): void
    {
        $instructions = give_get_default_offline_donation_content();

        add_filter('give_default_offline_donation_email_content', [$this, 'replaceContent']);

        try {
            $this->assertSame('Filtered email', give_get_default_offline_donation_email_content());
            $this->assertSame($instructions, give_get_default_offline_donation_content());
        } finally {
            remove_filter('give_default_offline_donation_email_content', [$this, 'replaceContent']);
        }
    }

    /**
     * @since TBD
     */
    public function testInstructionsFilterStillChangesTheEmailContent(): void
    {
        add_filter('give_default_offline_donation_content', [$this, 'replaceContent']);

        try {
            $this->assertSame('Filtered email', give_get_default_offline_donation_email_content());
        } finally {
            remove_filter('give_default_offline_donation_content', [$this, 'replaceContent']);
        }
    }

    /**
     * @since TBD
     */
    public function replaceContent(): string
    {
        return 'Filtered email';
    }
}

<?php

namespace Give\Tests\Unit\DonationForms\Listeners;

use Give\DonationForms\DataTransferObjects\DonateControllerData;
use Give\DonationForms\Listeners\AddRedirectUrlsToGatewayData;
use Give\DonationForms\Models\DonationForm;
use Give\Donations\Models\Donation;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

/**
 * @since TBD
 */
class TestAddFailedUrlToGatewayData extends TestCase
{
    use RefreshDatabase;

    /**
     * @since TBD
     *
     * @dataProvider embedProvider
     */
    public function testShouldGiveGatewaysTheUrlBackToTheForm(?string $embedId, array $expectedArgs)
    {
        $form = DonationForm::factory()->create();
        $donation = Donation::factory()->create(['formId' => $form->id]);

        $formData = new DonateControllerData();
        $formData->formId = $form->id;
        $formData->originUrl = 'https://example.org/donate/?lang=nl';
        $formData->embedId = $embedId;
        $formData->isEmbed = $embedId !== null;

        (new AddRedirectUrlsToGatewayData())($formData, $donation);

        // The value passed in shows that the donor's request cannot replace the URL.
        $gatewayData = apply_filters(
            "givewp_create_payment_gateway_data_{$donation->gatewayId}",
            ['failedUrl' => 'https://evil.example'],
            $donation
        );

        $failedUrl = rawurldecode($gatewayData['failedUrl']);
        parse_str(parse_url($failedUrl, PHP_URL_QUERY), $args);

        $this->assertStringStartsWith('https://example.org/donate/?', $failedUrl);
        $this->assertSame($expectedArgs, $args);
    }

    /**
     * @since TBD
     */
    public function embedProvider(): array
    {
        $args = [
            'lang' => 'nl',
            'givewp-event' => 'donation-failed',
            'givewp-listener' => 'show-donation-form',
        ];

        return [
            'embedded form' => ['embed-1', $args + ['givewp-embed-id' => 'embed-1']],
            'form on its own page' => [null, $args],
        ];
    }
}

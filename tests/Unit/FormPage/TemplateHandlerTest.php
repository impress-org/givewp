<?php

namespace Give\Tests\Unit\FormPage;

use Give\DonationForms\FormPage\TemplateHandler;
use Give\DonationForms\Models\DonationForm;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

class TemplateHandlerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 4.21.0 Navigate to the form page so the request is a single form request.
     */
    public function testNextGenFormsShouldUseNextGenFormTemplate()
    {
        $donationForm = DonationForm::factory()->create();

        $this->go_to(get_permalink($donationForm->id));

        $templateHandler = new TemplateHandler(
            get_post($donationForm->id),
            'give-next-gen-form-template.php'
        );

        $this->assertEquals(
            $templateHandler->handle('legacy-form-template.php'),
            'give-next-gen-form-template.php'
        );
    }

    /**
     * @since 4.21.0
     */
    public function testNextGenFormsShouldNotOverrideTemplateOnNonFormRequests()
    {
        $donationForm = DonationForm::factory()->create();

        $this->go_to(home_url('/'));

        $templateHandler = new TemplateHandler(
            get_post($donationForm->id),
            'give-next-gen-form-template.php'
        );

        $this->assertEquals(
            'other-template.php',
            $templateHandler->handle('other-template.php')
        );
    }
}

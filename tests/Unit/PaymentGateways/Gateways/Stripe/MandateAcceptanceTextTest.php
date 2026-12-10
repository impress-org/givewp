<?php

namespace Give\Tests\Unit\PaymentGateways\Gateways\Stripe;

use Give\PaymentGateways\Gateways\Stripe\BECSGateway;
use Give\PaymentGateways\Gateways\Stripe\SEPAGateway;
use Give\Tests\Feature\Gateways\Stripe\TestTraits\HasMockStripeAccounts;
use Give\Tests\TestCase;

/**
 * @covers ::give_stripe_get_mandate_acceptance_text
 *
 * @since 4.21.0
 */
final class MandateAcceptanceTextTest extends TestCase
{
    use HasMockStripeAccounts;

    /**
     * @var callable|null
     */
    private $textFilter;

    /**
     * The SEPA and BECS fields, mandate text included, only render with a Stripe account.
     *
     * @since 4.21.0
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->addMockStripeAccounts();
    }

    /**
     * Remove the filter, and the accounts before the rollback so the settings cache reloads without them.
     *
     * @since 4.21.0
     */
    public function tearDown(): void
    {
        if ($this->textFilter) {
            remove_filter('give_stripe_get_mandate_acceptance_text', $this->textFilter, 10);
        }

        give_delete_option('_give_stripe_get_all_accounts');
        give_delete_option('_give_stripe_default_account');

        parent::tearDown();
    }

    /**
     * Calls written before the form ID was added still work.
     *
     * @since 4.21.0
     */
    public function testReturnsTheSavedTextWithoutArguments(): void
    {
        $this->assertSame(give_stripe_get_default_mandate_acceptance_text(), give_stripe_get_mandate_acceptance_text());
    }

    /**
     * @since 4.21.0
     */
    public function testSepaFormShowsTheTextFilteredForItsForm(): void
    {
        $this->filterTextForForm(123, 'sepa', 'Texte du mandat SEPA');

        $html = give(SEPAGateway::class)->getMandateFormHTML(123, []);
        $otherForm = give(SEPAGateway::class)->getMandateFormHTML(456, []);

        $this->assertStringContainsString('Texte du mandat SEPA', $html);
        $this->assertStringNotContainsString('Texte du mandat SEPA', $otherForm);
    }

    /**
     * @since 4.21.0
     */
    public function testBecsFormShowsTheTextFilteredForItsForm(): void
    {
        $this->filterTextForForm(123, 'becs', 'BECS mandate for this form');

        $html = give(BECSGateway::class)->getMandateFormHTML(123, []);

        $this->assertStringContainsString('BECS mandate for this form', $html);
    }

    /**
     * @since 4.21.0
     */
    private function filterTextForForm(int $formId, string $method, string $text): void
    {
        $this->textFilter = static function ($default, $filteredMethod, $filteredFormId) use ($formId, $method, $text) {
            return $filteredMethod === $method && $filteredFormId === $formId ? $text : $default;
        };

        add_filter('give_stripe_get_mandate_acceptance_text', $this->textFilter, 10, 3);
    }
}

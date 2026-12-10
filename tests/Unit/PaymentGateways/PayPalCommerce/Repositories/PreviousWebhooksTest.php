<?php

namespace Give\Tests\Unit\PaymentGateways\PayPalCommerce\Repositories;

use Give\PaymentGateways\PayPalCommerce\Repositories\PreviousWebhooks;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use stdClass;

/**
 * @since TBD
 *
 * @covers \Give\PaymentGateways\PayPalCommerce\Repositories\PreviousWebhooks
 * @covers \Give\PaymentGateways\PayPalCommerce\DataTransferObjects\PreviousWebhook
 */
class PreviousWebhooksTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since TBD
     */
    public function testKeptWebhooksAreUniqueNewestFirstAndPerMode(): void
    {
        $webhooks = new PreviousWebhooks('sandbox');

        foreach (range(1, 15) as $number) {
            $webhooks->add("WH-$number", 'merchant@example.org');
        }
        $webhooks->add('WH-10', 'merchant@example.org');

        $this->assertCount(15, $webhooks->ids());
        $this->assertSame(['WH-10', 'WH-15'], array_slice($webhooks->ids(), 0, 2));
        $this->assertSame('merchant@example.org', $webhooks->all()[0]->accountEmail);
        $this->assertGreaterThan(0, $webhooks->all()[0]->disconnectedAt);
        $this->assertSame([], (new PreviousWebhooks('live'))->all());
    }

    /**
     * @since TBD
     */
    public function testAWebhookCanBeRemoved(): void
    {
        $webhooks = new PreviousWebhooks('sandbox');
        $webhooks->add('WH-1', 'merchant@example.org');
        $webhooks->add('WH-2', 'merchant@example.org');

        $webhooks->remove('WH-1');

        $this->assertSame(['WH-2'], $webhooks->ids());
    }

    /**
     * @since TBD
     */
    public function testRecordingAnEventDatesOnlyAKeptWebhook(): void
    {
        $webhooks = new PreviousWebhooks('sandbox');
        $webhooks->add('WH-1', 'merchant@example.org');
        $this->assertNull($webhooks->all()[0]->lastEventAt);

        $webhooks->recordEvent('WH-1');
        $webhooks->recordEvent('WH-UNKNOWN');

        $this->assertGreaterThan(0, $webhooks->all()[0]->lastEventAt);
        $this->assertSame(['WH-1'], $webhooks->ids());
    }

    /**
     * The event handler reads the list, then asks PayPal for some seconds. WordPress keeps serving
     * the list it cached, so recording the event must not write the list back.
     *
     * @since TBD
     */
    public function testRecordingAnEventCannotRestoreARemovedWebhook(): void
    {
        global $wpdb;

        $option = 'give_paypal_commerce_sandbox_previous_webhooks';
        $webhooks = new PreviousWebhooks('sandbox');
        $webhooks->add('WH-REMOVED', 'merchant@example.org');
        $webhooks->ids();

        // Another request removes it: the database changes, this request's cache does not.
        $wpdb->update($wpdb->options, ['option_value' => serialize([])], ['option_name' => $option]);
        $webhooks->recordEvent('WH-REMOVED');
        wp_cache_delete($option, 'options');

        $this->assertSame([], $webhooks->ids());
    }

    /**
     * @since TBD
     */
    public function testAWebhookKeptAgainStartsWithoutALastEvent(): void
    {
        $webhooks = new PreviousWebhooks('sandbox');
        $webhooks->add('WH-1', 'merchant@example.org');
        $webhooks->recordEvent('WH-1');

        $webhooks->add('WH-1', 'merchant@example.org');

        $this->assertNull($webhooks->all()[0]->lastEventAt);
    }

    /**
     * @since TBD
     */
    public function testBrokenDetailsAreReadAsEmpty(): void
    {
        update_option('give_paypal_commerce_sandbox_previous_webhooks', [
            ['id' => 'WH-1', 'accountEmail' => new stdClass(), 'disconnectedAt' => new stdClass()],
        ]);
        update_option('give_paypal_commerce_sandbox_previous_webhook_events', ['WH-1' => new stdClass()]);

        $webhook = (new PreviousWebhooks('sandbox'))->all()[0];

        $this->assertSame('', $webhook->accountEmail);
        $this->assertSame(0, $webhook->disconnectedAt);
        $this->assertNull($webhook->lastEventAt);
    }

    /**
     * @since TBD
     */
    public function testAValueThatIsNotAListIsReadAsEmptyAndLogged(): void
    {
        update_option('give_paypal_commerce_sandbox_previous_webhooks', 'damaged-text');

        $this->assertSame([], (new PreviousWebhooks('sandbox'))->all());
        $this->assertSame(1, $this->countWarnings('damaged-text'));
    }

    /**
     * Rows with a usable ID are still accepted; only the others are left out.
     *
     * @since TBD
     */
    public function testBrokenRowsAreSkippedAndLogged(): void
    {
        update_option('give_paypal_commerce_sandbox_previous_webhooks', [
            ['id' => 'WH-GOOD'],
            ['accountEmail' => 'no-id@example.org'],
            ['id' => ['WH-ARRAY']],
            'broken-row',
        ]);
        $webhooks = new PreviousWebhooks('sandbox');

        $this->assertSame(['WH-GOOD'], $webhooks->ids());
        $this->assertSame(['WH-GOOD'], $webhooks->ids());
        $this->assertSame('', $webhooks->all()[0]->accountEmail);
        $this->assertSame(0, $webhooks->all()[0]->disconnectedAt);
        $this->assertNull($webhooks->all()[0]->lastEventAt);
        $this->assertSame(1, $this->countWarnings('broken-row'), 'Logged once per request, not on every read.');
    }

    /**
     * @since TBD
     */
    private function countWarnings(string $needle): int
    {
        global $wpdb;

        return (int)$wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}give_log WHERE log_type = 'warning' AND data LIKE %s",
                '%' . $wpdb->esc_like($needle) . '%'
            )
        );
    }

    /**
     * @since TBD
     */
    public function testShortIdShowsTheLastCharacters(): void
    {
        $webhooks = new PreviousWebhooks('sandbox');
        $webhooks->add('9HW355908U815621G', 'merchant@example.org');

        $this->assertSame('…15621G', $webhooks->all()[0]->getShortId());
    }
}

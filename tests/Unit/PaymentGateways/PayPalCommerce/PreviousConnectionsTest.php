<?php

namespace Give\Tests\Unit\PaymentGateways\PayPalCommerce;

use Give\PaymentGateways\PayPalCommerce\AdminSettingFields;
use Give\PaymentGateways\PayPalCommerce\AjaxRequestHandler;
use Give\PaymentGateways\PayPalCommerce\Models\WebhookConfig;
use Give\PaymentGateways\PayPalCommerce\Repositories\Webhooks;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use ReflectionMethod;
use WPDieException;

/**
 * The settings list of earlier PayPal connections and its "Stop accepting" request.
 *
 * @since TBD
 *
 * @covers \Give\PaymentGateways\PayPalCommerce\AjaxRequestHandler
 * @covers \Give\PaymentGateways\PayPalCommerce\AdminSettingFields
 */
class PreviousConnectionsTest extends TestCase
{
    use ConnectsPayPalAccount;
    use RefreshDatabase;

    /**
     * @since TBD
     */
    public function setUp(): void
    {
        parent::setUp();

        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler'], 11);
        add_filter('wp_die_json_handler', [$this, 'get_wp_die_handler'], 11);
        add_filter('wp_die_handler', [$this, 'get_wp_die_handler'], 11);
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    /**
     * @since TBD
     */
    public function tearDown(): void
    {
        $_POST = [];
        unset($_REQUEST['_ajax_nonce']);

        parent::tearDown();
    }

    /**
     * @since TBD
     */
    public function testForgetRemovesOnlyThatWebhook(): void
    {
        $this->remember('WH-AAAAAA', 'WH-BBBBBB');

        $response = $this->forget(['mode' => 'sandbox', 'webhook-id' => 'WH-AAAAAA']);

        $this->assertTrue($response['success']);
        $this->assertSame(['WH-BBBBBB'], $this->repository()->previous()->ids());
    }

    /**
     * @since TBD
     */
    public function testForgetRequiresTheNonce(): void
    {
        $this->remember('WH-AAAAAA');

        $this->forget(['mode' => 'sandbox', 'webhook-id' => 'WH-AAAAAA'], 'wrong-nonce');

        $this->assertSame(['WH-AAAAAA'], $this->repository()->previous()->ids());
    }

    /**
     * @since TBD
     */
    public function testForgetRequiresManageGiveSettings(): void
    {
        $this->remember('WH-AAAAAA');
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));

        $this->forget(['mode' => 'sandbox', 'webhook-id' => 'WH-AAAAAA']);

        $this->assertSame(['WH-AAAAAA'], $this->repository()->previous()->ids());
    }

    /**
     * @since TBD
     */
    public function testForgetRejectsAnUnknownIdOrMode(): void
    {
        $this->remember('WH-AAAAAA');

        $this->assertFalse($this->forget(['mode' => 'sandbox', 'webhook-id' => 'WH-OTHER'])['success']);
        $this->assertFalse($this->forget(['mode' => 'test', 'webhook-id' => 'WH-AAAAAA'])['success']);
        $this->assertSame(['WH-AAAAAA'], $this->repository()->previous()->ids());
    }

    /**
     * @since TBD
     */
    public function testSettingsListEachKeptWebhook(): void
    {
        $this->remember('WH-CURRENT', 'WH-AAAAAA', 'WH-BBBBBB');
        $this->connectPayPalAccount();
        $this->repository()->saveWebhookConfig(new WebhookConfig('WH-CURRENT', 'https://example.org', []));

        $html = $this->renderList(true);

        $this->assertSame(2, substr_count($html, 'js-givewp-paypal-forget-webhook'));
        // Once in the account cell and once in the name of the row's button.
        $this->assertSame(4, substr_count($html, 'shop+&lt;b&gt;@example.org'));
        $this->assertStringContainsString('events from shop+&lt;b&gt;@example.org, webhook …AAAAAA', $html);
        $this->assertStringContainsString('…AAAAAA', $html);
        $this->assertStringContainsString('data-webhook-id="WH-BBBBBB"', $html);
        $this->assertStringNotContainsString('data-webhook-id="WH-CURRENT"', $html);
        $this->assertGreaterThan(strpos($html, '</table>'), strpos($html, 'must be cancelled or paused'), 'Helper text goes below.');
        $this->assertStringContainsString(date_i18n(give_date_format(), time()), $html);
    }

    /**
     * @since TBD
     */
    public function testSettingsSayWhenKeptEventsAreAccepted(): void
    {
        $this->remember('WH-AAAAAA');

        $this->assertStringContainsString('Give still accepts PayPal events', $this->renderList(true));
        $disconnected = $this->renderList(false);
        $this->assertStringContainsString('once a PayPal account is connected again', $disconnected);
        $this->assertStringNotContainsString('Give still accepts', $disconnected);
    }

    /**
     * @since TBD
     */
    public function testSettingsShowTheLastEvent(): void
    {
        $this->remember('WH-AAAAAA');
        $this->assertStringContainsString('None recorded yet', $this->renderList(false));

        $this->repository()->previous()->recordEvent('WH-AAAAAA');

        $this->assertStringNotContainsString('None recorded yet', $this->renderList(false));
    }

    /**
     * @since TBD
     */
    public function testSettingsShowNothingWithoutHistory(): void
    {
        $this->assertSame('', trim($this->renderList(true)));
    }

    /**
     * @since TBD
     */
    private function repository(): Webhooks
    {
        return (clone give(Webhooks::class))->setMode('sandbox');
    }

    /**
     * @since TBD
     */
    private function remember(string ...$ids): void
    {
        foreach ($ids as $id) {
            $this->repository()->previous()->add($id, 'shop+<b>@example.org');
        }
    }

    /**
     * @since TBD
     */
    private function forget(array $post, string $nonce = ''): ?array
    {
        $_POST = $post;
        $_REQUEST['_ajax_nonce'] = $nonce ?: wp_create_nonce('give_paypal_commerce_forget_webhook');

        ob_start();
        try {
            give(AjaxRequestHandler::class)->forgetPreviousWebhook();
        } catch (WPDieException $exception) {
            // wp_send_json_* and a refused request both end here.
        }

        return json_decode(ob_get_clean(), true);
    }

    /**
     * @since TBD
     */
    private function renderList(bool $isConnected): string
    {
        $method = new ReflectionMethod(AdminSettingFields::class, 'printPreviousConnections');
        $method->setAccessible(true);

        ob_start();
        $method->invoke(give(AdminSettingFields::class), 'sandbox', $isConnected);

        return ob_get_clean();
    }
}

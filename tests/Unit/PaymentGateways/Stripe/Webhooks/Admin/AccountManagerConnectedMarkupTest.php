<?php

namespace Give\Tests\Unit\PaymentGateways\Stripe\Webhooks\Admin;

use Give\PaymentGateways\Stripe\Admin\AccountManagerSettingField;
use Give\PaymentGateways\Stripe\Controllers\NewStripeAccountOnBoardingController;
use Give\Tests\TestCase;
use ReflectionMethod;
use WP_Post;

/**
 * @since TBD
 */
final class AccountManagerConnectedMarkupTest extends TestCase
{
    /**
     * @since TBD
     */
    public function tearDown(): void
    {
        $_GET = [];
        unset($GLOBALS['post']);

        parent::tearDown();
    }

    /**
     * @since TBD
     */
    public function testConnectRedirectCarriesTheSlugOfTheNewAccount(): void
    {
        $method = new ReflectionMethod(NewStripeAccountOnBoardingController::class, 'getRedirectUrl');
        $method->setAccessible(true);

        $slug = 'acct_1NewlyConnectedB';

        $url = $method->invoke(give(NewStripeAccountOnBoardingController::class), 0, $slug);

        parse_str((string)wp_parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame('connected', $query['stripe_account']);
        $this->assertSame($slug, $query['stripe_account_slug']);
    }

    /**
     * @since TBD
     */
    public function testConnectedElementNamesTheNewAccount(): void
    {
        $slug = 'acct_1NewlyConnectedB';
        $_GET['stripe_account'] = 'connected';
        $_GET['stripe_account_slug'] = $slug;

        $this->assertStringContainsString('data-account="' . $slug . '"', $this->renderConnectedElement());
    }

    /**
     * @since TBD
     */
    public function testConnectedElementHasNoAccountWhenTheRedirectNamesNone(): void
    {
        $_GET['stripe_account'] = 'connected';

        $this->assertStringNotContainsString('data-account=', $this->renderConnectedElement());
    }

    /**
     * @since TBD
     */
    private function renderConnectedElement(): string
    {
        $method = new ReflectionMethod(AccountManagerSettingField::class, 'getStripeAccountOnBoardingModalMarkup');
        $method->setAccessible(true);

        /* Outside the global settings screen the field reads the form being edited. */
        $GLOBALS['post'] = new WP_Post((object)['ID' => 1]);

        ob_start();
        $method->invoke(give(AccountManagerSettingField::class));

        return (string)ob_get_clean();
    }
}

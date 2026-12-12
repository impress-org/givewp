import type {APIRequestContext, FrameLocator} from '@playwright/test';
import {expect} from '@wordpress/e2e-test-utils-playwright';
import {wp, wpEvalStdin} from './wp-cli';

/**
 * Pays through Stripe's sandbox with the Stripe Payment Element, the v3 forms' Stripe gateway.
 *
 * The keys come from `STRIPE_PUBLISHABLE_KEY` and `STRIPE_SECRET_KEY`: 1Password through `op run`
 * locally, GitHub environment secrets in CI. They never go on a command line, into a log line, a
 * file or a screen a test records. The site gets them over WP-CLI's STDIN (`wpEvalStdin()`), Stripe
 * gets the secret key in a request header sent from Node, and nothing here opens the Stripe settings
 * screen.
 */

export const STRIPE_PAYMENT_ELEMENT = 'stripe_payment_element';

// The account slug the sandbox keys are saved under while a spec runs.
const ACCOUNT = 'givewp_e2e_stripe_sandbox';

// The site option holding the settings connectStripeSandbox() replaced, until the restore puts them back.
const BACKUP_OPTION = 'givewp_e2e_stripe_sandbox_backup';

// The GiveWP settings connectStripeSandbox() changes.
const SETTINGS = ['_give_stripe_get_all_accounts', '_give_stripe_default_account', 'gateways_v3', 'test_mode'];

/**
 * The sandbox keys from the environment. Fails naming a variable that is unset, and refuses
 * anything but test-mode keys, so a live key can never be used by mistake.
 */
function sandboxKeys(): {publishableKey: string; secretKey: string} {
    const publishableKey = process.env.STRIPE_PUBLISHABLE_KEY ?? '';
    const secretKey = process.env.STRIPE_SECRET_KEY ?? '';

    for (const [name, value, prefix] of [
        ['STRIPE_PUBLISHABLE_KEY', publishableKey, /^pk_test_/],
        ['STRIPE_SECRET_KEY', secretKey, /^(sk|rk)_test_/],
    ] as const) {
        if (!value) {
            throw new Error(`${name} is not set. Run with the Stripe sandbox keys as described in docs/testing.md.`);
        }

        if (!prefix.test(value)) {
            throw new Error(`${name} is not a Stripe test-mode key. Only sandbox keys may be used here.`);
        }
    }

    return {publishableKey, secretKey};
}

// A PHP single-quoted string literal, in which only the backslash and the quote need escaping.
function phpString(value: string): string {
    return `'${value.replace(/[\\']/g, '\\$&')}'`;
}

/**
 * Calls the Stripe API with the sandbox secret key and returns the response body.
 *
 * Node's fetch rather than Playwright's request fixture, because that fixture records its requests,
 * headers included, in the trace. A failure names Stripe's error type and code but not its message,
 * which can quote part of the key.
 */
export async function stripeApi<T = any>(path: string): Promise<T> {
    const response = await fetch(`https://api.stripe.com/v1/${path}`, {
        headers: {Authorization: `Bearer ${sandboxKeys().secretKey}`},
    });
    const body = await response.json();

    if (!response.ok) {
        throw new Error(
            `Stripe answered ${response.status} (${body?.error?.type ?? 'unknown'}: ${body?.error?.code ?? 'no code'}) to GET /v1/${path.split('?')[0]}.` +
                (response.status === 401 ? ' It does not accept STRIPE_SECRET_KEY.' : '')
        );
    }

    return body;
}

/**
 * Saves the sandbox keys as the site's default Stripe account, enables the Stripe Payment Element for
 * v3 forms and puts the site in test mode. Returns a function that puts back the settings it changed.
 *
 * The keys go in through `give_update_option()`, which encrypts the secret key the way a key saved in
 * the settings screen is. The settings they replace are kept in a site option, not in Node, so a
 * developer's own Stripe account never crosses to the test runner, and the restore needs no secret on
 * its command line. A backup left by an earlier run that never restored is kept, because it holds the
 * site's real settings and the current ones are this helper's.
 *
 * @since TBD
 */
export function connectStripeSandbox(): () => void {
    const {publishableKey, secretKey} = sandboxKeys();

    wpEvalStdin(
        `<?php
        try {
            $settings = (array) get_option('give_settings', []);

            if (false === get_option('${BACKUP_OPTION}')) {
                $backup = [];
                foreach ([${SETTINGS.map(phpString).join(', ')}] as $name) {
                    $backup[$name] = array_key_exists($name, $settings) ? ['value' => $settings[$name]] : null;
                }
                add_option('${BACKUP_OPTION}', $backup, '', false);
            }

            give_update_option('_give_stripe_get_all_accounts', [
                '${ACCOUNT}' => [
                    'type' => 'manual',
                    'account_name' => 'E2E Stripe sandbox',
                    'account_slug' => '${ACCOUNT}',
                    'account_email' => '',
                    'account_country' => '',
                    'account_id' => '',
                    'live_secret_key' => '',
                    'live_publishable_key' => '',
                    'test_secret_key' => ${phpString(secretKey)},
                    'test_publishable_key' => ${phpString(publishableKey)},
                ],
            ]);
            give_update_option('_give_stripe_default_account', '${ACCOUNT}');
            give_update_option('gateways_v3', array_merge((array) give_get_option('gateways_v3', []), ['${STRIPE_PAYMENT_ELEMENT}' => 1]));
            give_update_option('test_mode', 'enabled');
        } catch (\\Throwable $e) {
            // The class and message only: a stack trace prints the arguments, and one of them is the key.
            fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }`,
        [publishableKey, secretKey]
    );

    return () => {
        wp(
            'eval',
            `$backup = get_option('${BACKUP_OPTION}');
            if (is_array($backup)) {
                foreach ($backup as $name => $saved) {
                    $saved ? give_update_option($name, $saved['value']) : give_delete_option($name);
                }
                delete_option('${BACKUP_OPTION}');
            }`
        );
    };
}

/**
 * Pays with Stripe's 4242 test card in the Payment Element, which renders in an iframe of Stripe's
 * own inside the form's iframe.
 *
 * @since TBD
 */
export async function fillStripeTestCard(form: FrameLocator): Promise<void> {
    const stripe = form.frameLocator('iframe[title="Secure payment input frame"]');

    // An account with more payment methods than cards shows them as tabs; cards is the one this pays with.
    const cardTab = stripe.getByRole('tab', {name: /card/i});
    if (await cardTab.isVisible()) {
        await cardTab.click();
    }

    await stripe.locator('[name="number"]').fill('4242 4242 4242 4242');
    await stripe.locator('[name="expiry"]').fill(`12 / ${(new Date().getFullYear() + 5) % 100}`);
    await stripe.locator('[name="cvc"]').fill('123');

    // Stripe asks for a postal code only for some countries, and picks the country from the donor's IP.
    const country = stripe.locator('[name="country"]');
    if (await country.isVisible()) {
        await country.selectOption('US');
    }

    const postalCode = stripe.locator('[name="postalCode"]');
    if (await postalCode.isVisible()) {
        await postalCode.fill('10001');
    }
}

/**
 * Delivers Stripe's `payment_intent.succeeded` event for `paymentIntentId` to the site's webhook
 * listener, which is what completes a Payment Element donation.
 *
 * Stripe cannot reach a wp-env site, so the event is fetched from Stripe and posted to the listener
 * here, as a webhook delivery would. The listener only trusts the event id: it fetches the event
 * from Stripe again with the site's own decrypted key before acting on it, so this also proves the
 * key the site stored can be read back. Stripe records the event a moment after the payment, so it
 * is looked up until it shows.
 *
 * @since TBD
 */
export async function deliverPaymentSucceededEvent(request: APIRequestContext, paymentIntentId: string): Promise<void> {
    let event: {id: string} | undefined;

    await expect
        .poll(
            async () => {
                const {data} = await stripeApi<{data: {id: string; data: {object: {id: string}}}[]}>(
                    'events?type=payment_intent.succeeded&limit=100'
                );
                event = data.find((candidate) => candidate.data.object.id === paymentIntentId);

                return Boolean(event);
            },
            {message: `Stripe should record payment_intent.succeeded for ${paymentIntentId}`, timeout: 30_000}
        )
        .toBe(true);

    const response = await request.post('/?give-listener=stripe', {data: event});

    expect(response.ok(), `The webhook listener answered ${response.status()}: ${await response.text()}`).toBe(true);
}

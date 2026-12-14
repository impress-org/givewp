import type {APIRequestContext, FrameLocator} from '@playwright/test';
import {expect} from '@wordpress/e2e-test-utils-playwright';
import {requireEnv} from './environment';
import {CHECK_WRITE, wp, wpEvalStdin} from './wp-cli';

/**
 * Pays through Stripe's sandbox with the Stripe Payment Element, the v3 forms' Stripe gateway.
 *
 * The account comes from the `GIVE_E2E_STRIPE_PUBLISHABLE_KEY`, `GIVE_E2E_STRIPE_SECRET_KEY` and
 * `GIVE_E2E_STRIPE_ACCOUNT_ID` environment variables of the Playwright process; docs/testing.md says
 * where to get them. They never go on a command line, into a log line, a file or a screen a test
 * records. The site gets them over WP-CLI's STDIN (`wpEvalStdin()`), Stripe gets the secret key in a
 * request header sent from Node, and nothing here opens the Stripe settings screen.
 */

export const STRIPE_PAYMENT_ELEMENT = 'stripe_payment_element';

// The account slug the sandbox keys are saved under while a spec runs.
const ACCOUNT = 'givewp_e2e_stripe_sandbox';

// The site option holding the settings connectStripeSandbox() replaced, until the restore puts them back.
const BACKUP_OPTION = 'givewp_e2e_stripe_sandbox_backup';

// The Give settings connectStripeSandbox() changes.
const SETTINGS = ['_give_stripe_get_all_accounts', '_give_stripe_default_account', 'gateways_v3', 'test_mode'];

/**
 * The sandbox account from the environment: a Give Connect account's id, and its test-mode access
 * token and publishable key. Fails naming the variables that are unset, and refuses anything but
 * test-mode keys, so a live key can never be used by mistake.
 */
function sandboxAccount(): {publishableKey: string; secretKey: string; accountId: string} {
    requireEnv(['GIVE_E2E_STRIPE_PUBLISHABLE_KEY', 'GIVE_E2E_STRIPE_SECRET_KEY', 'GIVE_E2E_STRIPE_ACCOUNT_ID']);

    const publishableKey = process.env.GIVE_E2E_STRIPE_PUBLISHABLE_KEY ?? '';
    const secretKey = process.env.GIVE_E2E_STRIPE_SECRET_KEY ?? '';
    const accountId = process.env.GIVE_E2E_STRIPE_ACCOUNT_ID ?? '';

    for (const [name, value, prefix] of [
        ['GIVE_E2E_STRIPE_PUBLISHABLE_KEY', publishableKey, /^pk_test_/],
        ['GIVE_E2E_STRIPE_SECRET_KEY', secretKey, /^(sk|rk)_test_/],
        ['GIVE_E2E_STRIPE_ACCOUNT_ID', accountId, /^acct_/],
    ] as const) {
        if (!prefix.test(value)) {
            throw new Error(`${name} is not a Stripe sandbox value. Only test-mode keys and an acct_ id may be used here.`);
        }
    }

    return {publishableKey, secretKey, accountId};
}

// A PHP single-quoted string literal, in which only the backslash and the quote need escaping.
function phpString(value: string): string {
    return `'${value.replace(/[\\']/g, '\\$&')}'`;
}

/**
 * Calls the Stripe API as the sandbox account, the way the site does, and returns the response body.
 *
 * Node's fetch rather than Playwright's request fixture, because that fixture records its requests,
 * headers included, in the trace. A failure names Stripe's error type and code but not its message,
 * which can quote part of the key.
 *
 * Refuses to run with Node's certificate checks off, since the request carries the secret key and an
 * unchecked connection could hand it to anyone in between.
 *
 * @since TBD
 */
export async function stripeApi<T = any>(path: string): Promise<T> {
    if (process.env.NODE_TLS_REJECT_UNAUTHORIZED === '0') {
        throw new Error(
            'NODE_TLS_REJECT_UNAUTHORIZED=0 turns off certificate checks, and this request sends the Stripe secret key. ' +
                "Unset it, and trust a local site's certificate with NODE_EXTRA_CA_CERTS instead, as docs/testing.md describes."
        );
    }

    const {secretKey, accountId} = sandboxAccount();
    const response = await fetch(`https://api.stripe.com/v1/${path}`, {
        headers: {Authorization: `Bearer ${secretKey}`, 'Stripe-Account': accountId},
    });
    const body = await response.json();

    if (!response.ok) {
        throw new Error(
            `Stripe answered ${response.status} (${body?.error?.type ?? 'unknown'}: ${body?.error?.code ?? 'no code'}) to GET /v1/${path.split('?')[0]}.` +
                (response.status === 401 ? ' It does not accept GIVE_E2E_STRIPE_SECRET_KEY.' : '') +
                (response.status === 403 ? ' Check that GIVE_E2E_STRIPE_SECRET_KEY belongs to GIVE_E2E_STRIPE_ACCOUNT_ID.' : '')
        );
    }

    return body;
}

/**
 * Saves the sandbox account as the site's default Stripe account, enables the Stripe Payment Element
 * for v3 forms and puts the site in test mode. Returns a function that puts back the settings it
 * changed.
 *
 * The account is saved as a Give Connect account, the way `NewStripeAccountOnBoardingController`
 * saves one, because that is how real sites connect and the only kind Stripe takes Give's platform
 * fee on: Give adds the fee on unlicensed sites, and Stripe accepts it only on a payment made for a
 * connected account.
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
    const {publishableKey, secretKey, accountId} = sandboxAccount();

    wpEvalStdin(
        `<?php
        try {
            $settings = (array) get_option('give_settings', []);

            if (false === get_option('${BACKUP_OPTION}')) {
                $backup = [];
                foreach ([${SETTINGS.map(phpString).join(', ')}] as $name) {
                    $backup[$name] = array_key_exists($name, $settings) ? ['value' => $settings[$name]] : null;
                }
                if (!add_option('${BACKUP_OPTION}', $backup, '', false)) {
                    throw new RuntimeException('The backup of the Stripe settings could not be saved.');
                }
            }

            give_update_option('_give_stripe_get_all_accounts', [
                '${ACCOUNT}' => [
                    'type' => 'connect',
                    'account_name' => 'E2E Stripe sandbox',
                    'account_slug' => '${ACCOUNT}',
                    'account_email' => '',
                    'account_country' => '',
                    'account_id' => ${phpString(accountId)},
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
        [publishableKey, secretKey, accountId]
    );

    return restoreStripeSettings;
}

/**
 * Puts back the settings `connectStripeSandbox()` changed. Safe to call when it never ran or failed
 * partway: with no backup saved there is nothing to restore. Global setup calls it too, for a run
 * that was stopped before its own cleanup. A write that fails keeps the backup.
 *
 * @since TBD
 */
export function restoreStripeSettings(): void {
    wp(
        'eval',
        `${CHECK_WRITE}
        $backup = get_option('${BACKUP_OPTION}');
        if (is_array($backup)) {
            foreach ($backup as $name => $saved) {
                $checkWrite($saved ? give_update_option($name, $saved['value']) : give_delete_option($name), $name);
            }
            delete_option('${BACKUP_OPTION}');
        }`
    );
}

/**
 * Pays with Stripe's 4242 test card in the Payment Element, which renders in an iframe of Stripe's
 * own inside the form's iframe.
 *
 * @since TBD
 */
export async function fillStripeTestCard(form: FrameLocator): Promise<void> {
    /*
     * Every Stripe iframe on the form shares this title, and an account with bank payments or Link
     * adds more of them (bank search results, an accessory frame). The Payment Element itself is the
     * one Stripe serves from its elements-inner-payment page.
     */
    const stripe = form.frameLocator('iframe[title="Secure payment input frame"][src*="elements-inner-payment"]');

    // An account with more payment methods than cards shows them as tabs; cards is the one this pays with.
    const cardTab = stripe.getByRole('tab', {name: /card/i});
    const cardNumber = stripe.locator('[name="number"]');
    await cardNumber.or(cardTab).first().waitFor();
    if (await cardTab.isVisible()) {
        await cardTab.click();
    }

    await cardNumber.fill('4242 4242 4242 4242');
    await stripe.locator('[name="expiry"]').fill(`12 / ${(new Date().getFullYear() + 5) % 100}`);
    await stripe.locator('[name="cvc"]').fill('123');

    /*
     * Stripe asks for a postal code only for some countries, and picks the country from the donor's IP.
     * Choosing the US re-renders the fields with a postal code, so wait for it rather than checking once.
     */
    const country = stripe.locator('[name="country"]');
    const postalCode = stripe.locator('[name="postalCode"]');
    if (await country.isVisible()) {
        await country.selectOption('US');
        await postalCode.fill('10001');
    } else if (await postalCode.isVisible()) {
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

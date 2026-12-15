import type {APIRequestContext, Frame, FrameLocator, Locator, Page} from '@playwright/test';
import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {testCardExpiry} from './donation-form';
import {requireEnv} from './environment';
import {CHECK_WRITE, phpString, wp, wpEvalStdin} from './wp-cli';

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

// The v2 forms' Stripe gateways: card fields on the form, and the same card fields in Stripe Checkout's modal.
export const STRIPE_CREDIT_CARD = 'stripe';
export const STRIPE_CHECKOUT = 'stripe_checkout';

// The site option holding the settings connectStripeSandbox() replaced, until the restore puts them back.
const BACKUP_OPTION = 'givewp_e2e_stripe_sandbox_backup';

// The Give settings connectStripeSandbox() changes.
const SETTINGS = [
    '_give_stripe_get_all_accounts',
    '_give_stripe_default_account',
    'gateways',
    'gateways_v3',
    'stripe_checkout_type',
    'stripe_cc_fields_format',
    'test_mode',
];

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
 * A GET unless `method` says otherwise; `params` go in the form-encoded body Stripe takes, with nested
 * names written out (`items[0][price]`).
 *
 * @since 4.21.1
 */
export async function stripeApi<T = any>(
    path: string,
    {method = 'GET', params}: {method?: 'GET' | 'POST' | 'DELETE'; params?: Record<string, string>} = {}
): Promise<T> {
    if (process.env.NODE_TLS_REJECT_UNAUTHORIZED === '0') {
        throw new Error(
            'NODE_TLS_REJECT_UNAUTHORIZED=0 turns off certificate checks, and this request sends the Stripe secret key. ' +
                "Unset it, and trust a local site's certificate with NODE_EXTRA_CA_CERTS instead, as docs/testing.md describes."
        );
    }

    const {secretKey, accountId} = sandboxAccount();
    const response = await fetch(`https://api.stripe.com/v1/${path}`, {
        method,
        headers: {Authorization: `Bearer ${secretKey}`, 'Stripe-Account': accountId},
        body: params && new URLSearchParams(params),
    });
    const body = await response.json();

    if (!response.ok) {
        throw new Error(
            `Stripe answered ${response.status} (${body?.error?.type ?? 'unknown'}: ${body?.error?.code ?? 'no code'}) to ${method} /v1/${path.split('?')[0]}.` +
                (response.status === 401 ? ' It does not accept GIVE_E2E_STRIPE_SECRET_KEY.' : '') +
                (response.status === 403 ? ' Check that GIVE_E2E_STRIPE_SECRET_KEY belongs to GIVE_E2E_STRIPE_ACCOUNT_ID.' : '')
        );
    }

    return body;
}

/**
 * Whether Stripe's events reach the site by themselves, through `stripe listen` forwarding them to its
 * webhook listener. The runner that starts the forwarder sets GIVE_E2E_STRIPE_WEBHOOKS; tests tagged
 * @webhook skip without it, and the others then deliver the events they need themselves.
 */
export const STRIPE_WEBHOOKS_FORWARDED = Boolean(process.env.GIVE_E2E_STRIPE_WEBHOOKS);

export const STRIPE_WEBHOOKS_SKIP_REASON =
    'Needs Stripe events forwarded to the site with `stripe listen`, and GIVE_E2E_STRIPE_WEBHOOKS set. See docs/testing.md.';

/**
 * Saves the sandbox account as the site's default Stripe account, enables the Stripe Payment Element
 * for v3 forms and the card and Checkout gateways for v2 forms, and puts the site in test mode.
 * Returns a function that puts back the settings it changed.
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
 * Stripe Checkout opens as a modal on the form, and the card fields are separate number, expiry and
 * CVC fields, which are the defaults a site gets and what `fillStripeCardElement()` fills.
 *
 * @since 4.21.1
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
                ${phpString(accountId)} => [
                    'type' => 'connect',
                    'account_name' => 'E2E Stripe sandbox',
                    'account_slug' => ${phpString(accountId)},
                    'account_email' => '',
                    'account_country' => '',
                    'account_id' => ${phpString(accountId)},
                    'live_secret_key' => '',
                    'live_publishable_key' => '',
                    'test_secret_key' => ${phpString(secretKey)},
                    'test_publishable_key' => ${phpString(publishableKey)},
                ],
            ]);
            give_update_option('_give_stripe_default_account', ${phpString(accountId)});
            give_update_option('gateways_v3', array_merge((array) give_get_option('gateways_v3', []), ['${STRIPE_PAYMENT_ELEMENT}' => 1]));
            give_update_option('gateways', array_merge((array) give_get_option('gateways', []), ['${STRIPE_CREDIT_CARD}' => 1, '${STRIPE_CHECKOUT}' => 1]));
            give_update_option('stripe_checkout_type', 'modal');
            give_update_option('stripe_cc_fields_format', 'multi');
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
 * The settings are written into `give_settings` directly, because give_update_option() deletes a key
 * whose value is empty, so a saved 0 or '' would not come back. The backup holds them as they were
 * stored, keys already encrypted, so that write keeps them exactly as saved: the filter that encrypts
 * keys on save would swap a key it cannot decrypt for the readable sandbox key stored at the same slug.
 *
 * @since 4.21.1
 */
export function restoreStripeSettings(): void {
    wp(
        'eval',
        `${CHECK_WRITE}
        $backup = get_option('${BACKUP_OPTION}');
        if (is_array($backup)) {
            $settings = (array) get_option('give_settings', []);
            foreach ($backup as $name => $saved) {
                if ($saved) {
                    $settings[$name] = $saved['value'];
                } else {
                    unset($settings[$name]);
                }
            }
            $asSaved = function () use ($settings) {
                return $settings;
            };
            add_filter('pre_update_option_give_settings', $asSaved, PHP_INT_MAX);
            $checkWrite(update_option('give_settings', $settings), 'give_settings');
            remove_filter('pre_update_option_give_settings', $asSaved, PHP_INT_MAX);
            delete_option('${BACKUP_OPTION}');
        }`
    );
}

/**
 * Stripe's public test cards: one that pays, and one the issuer declines.
 */
export const STRIPE_TEST_CARD = '4242 4242 4242 4242';
export const STRIPE_DECLINED_CARD = '4000 0000 0000 0002';

/**
 * Pays with Stripe's 4242 test card in the Payment Element, which renders in an iframe of Stripe's
 * own inside the form's iframe.
 *
 * @since 4.21.1
 */
export async function fillStripeTestCard(form: FrameLocator): Promise<void> {
    return test.step('Enter the Stripe test card', async () => {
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

        await cardNumber.fill(STRIPE_TEST_CARD);
        await stripe.locator('[name="expiry"]').fill(testCardExpiry());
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
    });
}

/**
 * Fills the card fields of a v2 form, the separate number, expiry and CVC fields Stripe.js mounts in
 * an iframe each. `scope` is the form, or the Stripe Checkout modal that holds the same fields.
 *
 * @since 4.21.1
 */
export async function fillStripeCardElement(
    scope: FrameLocator | Page | Locator,
    card: string = STRIPE_TEST_CARD
): Promise<void> {
    return test.step('Enter the card in the Stripe card fields', async () => {
        /*
         * By title, not by the field that holds them: Stripe Link can add an iframe of its own to the card
         * number field, and then "the iframe in that field" is two.
         */
        const fill = async (title: string, input: string, value: string) => {
            const iframe = `iframe[title="${title}"]`;

            /*
             * Choosing the gateway can mount the fields again, and a value typed into an iframe that is
             * being replaced is lost, so the form says the card is incomplete. Stripe marks the field's
             * mount point complete once it accepts the value, so fill until it does.
             */
            await expect(async () => {
                await scope.frameLocator(iframe).locator(`input[name="${input}"]`).fill(value);
                await expect(scope.locator(`.StripeElement:has(${iframe})`)).toHaveClass(/StripeElement--complete/, {
                    timeout: 2_000,
                });
            }).toPass({timeout: 20_000});
        };

        await fill('Secure card number input frame', 'cardnumber', card);
        await fill('Secure expiration date input frame', 'exp-date', testCardExpiry());
        await fill('Secure CVC input frame', 'cvc', '123');

        // Typed rather than filled: Stripe Checkout's modal enables its Donate button on the name field's keyup.
        await scope.locator('input[name="card_name"]').pressSequentially('Ada Lovelace');
    });
}

/**
 * The frame the receipt rendered in.
 *
 * Stripe.js sends the donor on to the return URL from inside the form's iframe, so where the receipt
 * renders depends on how it follows that URL. Look in every frame rather than assume one.
 *
 * @since 4.21.1
 */
export async function receiptFrame(page: Page): Promise<Frame> {
    let receipt: Frame | undefined;

    await expect
        .poll(
            async () => {
                for (const frame of page.frames()) {
                    if (await frame.locator('.details-row--email-address').isVisible().catch(() => false)) {
                        receipt = frame;
                        return true;
                    }
                }

                return false;
            },
            {message: 'The donation receipt should show after Stripe confirms the payment', timeout: 60_000}
        )
        .toBe(true);

    return receipt!;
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
 * @since 4.21.1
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

/**
 * Delivers Stripe's `invoice.payment_succeeded` event for subscription `subscriptionId` to the site's
 * webhook listener, which is what completes a Stripe subscription's first donation:
 * `payment_intent.succeeded` does not. Looked up and posted the same way as
 * `deliverPaymentSucceededEvent()`.
 *
 * @since 4.21.1
 */
export async function deliverInvoicePaidEvent(request: APIRequestContext, subscriptionId: string): Promise<void> {
    type InvoiceEvent = {
        id: string;
        data: {object: {subscription?: string; parent?: {subscription_details?: {subscription?: string}}}};
    };
    let event: InvoiceEvent | undefined;

    await expect
        .poll(
            async () => {
                const {data} = await stripeApi<{data: InvoiceEvent[]}>('events?type=invoice.payment_succeeded&limit=100');
                // Newer Stripe API versions moved the subscription off the invoice and under its parent.
                event = data.find(({data: {object}}) =>
                    [object.subscription, object.parent?.subscription_details?.subscription].includes(subscriptionId)
                );

                return Boolean(event);
            },
            {message: `Stripe should record invoice.payment_succeeded for ${subscriptionId}`, timeout: 30_000}
        )
        .toBe(true);

    const response = await request.post('/?give-listener=stripe', {data: event});

    expect(response.ok(), `The webhook listener answered ${response.status()}: ${await response.text()}`).toBe(true);
}

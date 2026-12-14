import type {FrameLocator, Page} from '@playwright/test';
import {expect} from '@wordpress/e2e-test-utils-playwright';
import {testCardExpiry} from './donation-form';
import {CHECK_WRITE, phpString, wp, wpEvalStdin} from './wp-cli';

/**
 * Pays through PayPal's sandbox with PayPal Donations, Give's PayPal Commerce gateway.
 *
 * The account comes from the `GIVE_E2E_PAYPAL_CLIENT_ID`, `GIVE_E2E_PAYPAL_CLIENT_SECRET` and
 * `GIVE_E2E_PAYPAL_MERCHANT_ID` environment variables of the Playwright process: the REST app
 * credentials and merchant id of a PayPal sandbox business account that can take card payments.
 * docs/testing.md says where to get them. They reach the site over WP-CLI's STDIN (`wpEvalStdin()`),
 * never a command line, a log line or a screen a test records, and nothing here opens the PayPal
 * settings screen.
 */

export const PAYPAL_COMMERCE = 'paypal-commerce';

/**
 * PayPal's sandbox Visa test card, the one PayPal's sandbox approves without a 3D Secure challenge.
 */
export const PAYPAL_TEST_CARD = '4032 0392 6248 8788';

// The site options holding what connectPayPalSandbox() and enablePayPalStandard() replaced, until the restore puts them back.
const BACKUP_OPTION = 'givewp_e2e_paypal_sandbox_backup';
const STANDARD_BACKUP_OPTION = 'givewp_e2e_paypal_standard_backup';

// Where PayPal Donations keeps a connected sandbox account, and the transient it caches a card-field client token in.
const ACCOUNT_OPTION = 'give_paypal_commerce_sandbox_account';
const CLIENT_TOKEN_TRANSIENT = 'give_paypal_commerce_sandbox_client_token';

// Where PayPal Donations keeps the errors it last saw on the sandbox account, which the setup clears.
const ACCOUNT_ERRORS_OPTION = 'give_paypal_commerce_sandbox_account_errors';

// The Give settings connectPayPalSandbox() changes.
const SETTINGS = ['gateways', 'gateways_v3', 'paypal_payment_field_type', 'test_mode'];

/**
 * Whether the sandbox account is in the environment, for a spec's skip condition.
 *
 * @since TBD
 */
export function hasPayPalSandbox(): boolean {
    return Boolean(
        process.env.GIVE_E2E_PAYPAL_CLIENT_ID &&
            process.env.GIVE_E2E_PAYPAL_CLIENT_SECRET &&
            process.env.GIVE_E2E_PAYPAL_MERCHANT_ID
    );
}

/**
 * Saves the sandbox account as the site's connected PayPal Donations account, enables PayPal
 * Donations for v2 and v3 forms with its card fields, and puts the site in test mode. Returns
 * `restorePayPalSettings`, which puts back what it changed.
 *
 * Connecting through PayPal's onboarding needs a person at PayPal's screens, so the account is saved
 * the way `onBoardingRedirectHandler` saves one when the onboarding comes back: the account's email
 * and merchant id, the REST app credentials, an access token fetched with them, ready to take payments and able to take
 * cards on the site (`supportsCustomPayments`, PayPal's "PPCP" product). No webhook is registered,
 * because PayPal cannot reach a local site and a donation completes when its order is captured.
 *
 * The replaced settings are kept in a site option, not in Node, so a developer's own PayPal account
 * never crosses to the test runner, and the restore needs no secret on its command line.
 *
 * @since TBD
 */
export function connectPayPalSandbox(): () => void {
    const clientId = process.env.GIVE_E2E_PAYPAL_CLIENT_ID ?? '';
    const clientSecret = process.env.GIVE_E2E_PAYPAL_CLIENT_SECRET ?? '';
    const merchantId = process.env.GIVE_E2E_PAYPAL_MERCHANT_ID ?? '';

    if (!hasPayPalSandbox()) {
        throw new Error(
            'GIVE_E2E_PAYPAL_CLIENT_ID, GIVE_E2E_PAYPAL_CLIENT_SECRET and GIVE_E2E_PAYPAL_MERCHANT_ID must all be set.'
        );
    }

    wpEvalStdin(
        `<?php
        use Give\\PaymentGateways\\PayPalCommerce\\PayPalClient;
        use Give\\PaymentGateways\\PayPalCommerce\\Repositories\\PayPalAuth;
        use Give\\PaymentGateways\\PayPalCommerce\\Repositories\\MerchantDetails;
        use Give\\PaymentGateways\\PayPalCommerce\\Models\\MerchantDetail;

        try {
            $settings = (array) get_option('give_settings', []);

            if (false === get_option('${BACKUP_OPTION}')) {
                $backup = [
                    'settings' => [],
                    'account' => get_option('${ACCOUNT_OPTION}', null),
                    'account_errors' => get_option('${ACCOUNT_ERRORS_OPTION}', null),
                ];
                foreach ([${SETTINGS.map(phpString).join(', ')}] as $name) {
                    $backup['settings'][$name] = array_key_exists($name, $settings) ? ['value' => $settings[$name]] : null;
                }
                if (!add_option('${BACKUP_OPTION}', $backup, '', false)) {
                    throw new RuntimeException('The backup of the PayPal settings could not be saved.');
                }
            }

            give_update_option('test_mode', 'enabled');
            give_update_option('paypal_payment_field_type', 'auto');
            give_update_option('gateways', array_merge((array) give_get_option('gateways', []), ['${PAYPAL_COMMERCE}' => 1]));
            give_update_option('gateways_v3', array_merge((array) give_get_option('gateways_v3', []), ['${PAYPAL_COMMERCE}' => 1]));

            // The container resolved the client's mode when Give booted, before test mode was set here.
            $client = new PayPalClient();
            $client->setMode('sandbox');
            $auth = new PayPalAuth($client, give(Give\\Framework\\Http\\ConnectServer\\Client\\ConnectClient::class));

            $clientId = ${phpString(clientId)};
            $clientSecret = ${phpString(clientSecret)};
            $token = $auth->getTokenFromClientCredentials($clientId, $clientSecret);

            /*
             * Every order the site creates names the account's email as its payee, and onboarding is
             * where that email comes from. Without onboarding, PayPal tells it to the app's owner on
             * an order: this one is created and never paid, so it lapses on its own.
             */
            $order = wp_remote_post('https://api-m.sandbox.paypal.com/v2/checkout/orders', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $token['accessToken'],
                    'Content-Type' => 'application/json',
                    'Prefer' => 'return=representation',
                ],
                'body' => wp_json_encode([
                    'intent' => 'CAPTURE',
                    'purchase_units' => [['amount' => ['currency_code' => 'USD', 'value' => '1.00']]],
                ]),
            ]);
            $email = json_decode(wp_remote_retrieve_body($order), true)['purchase_units'][0]['payee']['email_address'] ?? '';

            if (!$email) {
                throw new RuntimeException('PayPal did not say which email the sandbox account takes payments to.');
            }

            $repository = give(MerchantDetails::class);
            $repository->setMode('sandbox');
            $repository->save(MerchantDetail::fromArray([
                'merchantId' => $email,
                'merchantIdInPayPal' => ${phpString(merchantId)},
                'clientId' => $clientId,
                'clientSecret' => $clientSecret,
                'token' => $token,
                'accountIsReady' => true,
                'supportsCustomPayments' => true,
                'accountCountry' => 'US',
            ]));
            $repository->deleteAccountErrors();
            delete_transient('${CLIENT_TOKEN_TRANSIENT}');
        } catch (\\Throwable $e) {
            // The class and message only: a stack trace prints the arguments, and one of them is the secret.
            fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }`,
        [clientId, clientSecret, merchantId]
    );

    return restorePayPalSettings;
}

/**
 * Puts back what `connectPayPalSandbox()` and `enablePayPalStandard()` changed. Safe to call when
 * neither ran or one failed partway: with no backup saved there is nothing to restore. Global setup
 * calls it too, for a run that was stopped before its own cleanup. A write that fails keeps the backups.
 *
 * The settings are written into `give_settings` directly, because give_update_option() deletes a key
 * whose value is empty, so a saved 0 or '' would not come back.
 *
 * @since TBD
 */
export function restorePayPalSettings(): void {
    wp(
        'eval',
        `${CHECK_WRITE}
        $settings = (array) get_option('give_settings', []);
        $restored = [];
        foreach (['${STANDARD_BACKUP_OPTION}', '${BACKUP_OPTION}'] as $option) {
            $backup = get_option($option);
            if (!is_array($backup)) {
                continue;
            }
            foreach ($backup['settings'] as $name => $saved) {
                if ($saved) {
                    $settings[$name] = $saved['value'];
                } else {
                    unset($settings[$name]);
                }
            }
            if (array_key_exists('account', $backup)) {
                $checkWrite(null === $backup['account'] ? delete_option('${ACCOUNT_OPTION}') : update_option('${ACCOUNT_OPTION}', $backup['account']), '${ACCOUNT_OPTION}');
                delete_transient('${CLIENT_TOKEN_TRANSIENT}');
            }
            if (array_key_exists('account_errors', $backup)) {
                $checkWrite(null === $backup['account_errors'] ? delete_option('${ACCOUNT_ERRORS_OPTION}') : update_option('${ACCOUNT_ERRORS_OPTION}', $backup['account_errors']), '${ACCOUNT_ERRORS_OPTION}');
            }
            $restored[] = $option;
        }
        if ($restored) {
            $checkWrite(update_option('give_settings', $settings), 'give_settings');
            array_map('delete_option', $restored);
        }`
    );
}

/**
 * Fills the card fields of a v2 form, which PayPal's hosted fields render in an iframe each.
 * `form` is the form's iframe, or the page for the legacy design.
 *
 * @since TBD
 */
export async function fillPayPalHostedFields(form: FrameLocator | Page): Promise<void> {
    await form
        .frameLocator('iframe[name="braintree-hosted-field-number"]')
        .locator('#credit-card-number')
        .fill(PAYPAL_TEST_CARD);
    await form
        .frameLocator('iframe[name="braintree-hosted-field-expirationDate"]')
        .locator('#expiration')
        .fill(testCardExpiry());
    await form.frameLocator('iframe[name="braintree-hosted-field-cvv"]').locator('#cvv').fill('123');
    await form.locator('input[name="card_name"]').fill('Ada Lovelace');
}

/**
 * Fills the card fields of a v3 form, which PayPal's card fields component renders in an iframe
 * each, titled for the field. A placeholder iframe whose title starts "prerender__" shows while each
 * one loads.
 *
 * @since TBD
 */
export async function fillPayPalCardFields(form: FrameLocator): Promise<void> {
    const field = (name: string) => form.frameLocator(`iframe[title="paypal_card_${name}_field"]`).locator('input');

    // Give asks the card fields form, not the fields, whether the card is complete when the donor submits.
    const isFormValid = () =>
        form.locator('body').evaluate(async (body, gatewayId) => {
            const gateway = (body.ownerDocument.defaultView as any).givewp.gateways.get(gatewayId);

            return (await gateway.payPalCardFieldsForm?.getState())?.isFormValid ?? false;
        }, PAYPAL_COMMERCE);

    /*
     * Typed at a person's pace rather than filled: the fields validate on key events, and a value
     * filled in at once shows in the field without PayPal ever accepting it.
     */
    for (const [name, value] of [
        ['name', 'Ada Lovelace'],
        ['number', PAYPAL_TEST_CARD.replace(/ /g, '')],
        ['expiry', testCardExpiry().replace(/\D/g, '')],
        ['cvv', '123'],
    ]) {
        await field(name).pressSequentially(value, {delay: 50});
    }

    // Each field reports itself to the form when it loses focus, the last one included.
    await field('cvv').press('Tab');

    await expect.poll(isFormValid, {message: 'PayPal should accept the card fields as complete'}).toBe(true);
}

export const PAYPAL_STANDARD = 'paypal';

/**
 * Enables PayPal Standard for v2 forms, paying to `email`, in test mode. Returns
 * `restorePayPalSettings`, which puts back what it changed.
 *
 * PayPal Standard needs no credentials: it sends the donor to PayPal with the business email on the
 * URL and learns the outcome from PayPal's IPN later. The email travels as a plain WP-CLI argument.
 * The settings it replaces stay on the site, in a backup option like `connectPayPalSandbox()`'s, so
 * global setup can put them back after a run that was stopped before its cleanup. A backup an
 * earlier run left is kept, because it holds the site's real settings.
 *
 * @since TBD
 */
export function enablePayPalStandard(email: string): () => void {
    wp(
        'eval',
        `$settings = (array) get_option('give_settings', []);
        if (false === get_option('${STANDARD_BACKUP_OPTION}')) {
            $backup = ['settings' => []];
            foreach (['gateways', 'paypal_email', 'test_mode'] as $name) {
                $backup['settings'][$name] = array_key_exists($name, $settings) ? ['value' => $settings[$name]] : null;
            }
            add_option('${STANDARD_BACKUP_OPTION}', $backup, '', false) || WP_CLI::error('Could not save the backup of the PayPal Standard settings.');
        }
        give_update_option('gateways', array_merge((array) give_get_option('gateways', []), ['${PAYPAL_STANDARD}' => 1]));
        give_update_option('paypal_email', ${phpString(email)});
        give_update_option('test_mode', 'enabled');`
    );

    return restorePayPalSettings;
}

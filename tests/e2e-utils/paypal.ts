import type {FrameLocator, Page} from '@playwright/test';
import {wp, wpEvalStdin} from './wp-cli';

/**
 * Pays through PayPal's sandbox with PayPal Donations, GiveWP's PayPal Commerce gateway.
 *
 * The account comes from `PAYPAL_CLIENT_ID`, `PAYPAL_CLIENT_SECRET` and `PAYPAL_MERCHANT_ID`: the
 * REST app credentials and merchant id of a PayPal sandbox business account that can take card
 * payments. They reach the site over WP-CLI's STDIN (`wpEvalStdin()`), never a command line, a log
 * line or a screen a test records, and nothing here opens the PayPal settings screen.
 */

export const PAYPAL_COMMERCE = 'paypal-commerce';

/**
 * PayPal's sandbox Visa test card, the one PayPal's sandbox approves without a 3D Secure challenge.
 */
export const PAYPAL_TEST_CARD = '4032 0392 6248 8788';

// The site option holding what connectPayPalSandbox() replaced, until the restore puts it back.
const BACKUP_OPTION = 'givewp_e2e_paypal_sandbox_backup';

// Where PayPal Donations keeps a connected sandbox account, and the transient it caches a card-field client token in.
const ACCOUNT_OPTION = 'give_paypal_commerce_sandbox_account';
const CLIENT_TOKEN_TRANSIENT = 'give_paypal_commerce_sandbox_client_token';

// The GiveWP settings connectPayPalSandbox() changes.
const SETTINGS = ['gateways', 'gateways_v3', 'paypal_payment_field_type', 'test_mode'];

/**
 * Whether the sandbox account is in the environment, for a spec's skip condition.
 */
export function hasPayPalSandbox(): boolean {
    return Boolean(process.env.PAYPAL_CLIENT_ID && process.env.PAYPAL_CLIENT_SECRET && process.env.PAYPAL_MERCHANT_ID);
}

// A PHP single-quoted string literal, in which only the backslash and the quote need escaping.
function phpString(value: string): string {
    return `'${value.replace(/[\\']/g, '\\$&')}'`;
}

/**
 * Saves the sandbox account as the site's connected PayPal Donations account, enables PayPal
 * Donations for v2 and v3 forms with its card fields, and puts the site in test mode. Returns
 * `restorePayPalSettings`, which puts back what it changed.
 *
 * Connecting through PayPal's onboarding needs a person at PayPal's screens, so the account is saved
 * the way `onBoardingRedirectHandler` saves one when the onboarding comes back: the merchant id, the
 * REST app credentials, an access token fetched with them, ready to take payments and able to take
 * cards on the site (`supportsCustomPayments`, PayPal's "PPCP" product). No webhook is registered,
 * because PayPal cannot reach a local site and a donation completes when its order is captured.
 *
 * The replaced settings are kept in a site option, not in Node, so a developer's own PayPal account
 * never crosses to the test runner, and the restore needs no secret on its command line.
 *
 * @since TBD
 */
export function connectPayPalSandbox(): () => void {
    const clientId = process.env.PAYPAL_CLIENT_ID ?? '';
    const clientSecret = process.env.PAYPAL_CLIENT_SECRET ?? '';
    const merchantId = process.env.PAYPAL_MERCHANT_ID ?? '';

    if (!hasPayPalSandbox()) {
        throw new Error('PAYPAL_CLIENT_ID, PAYPAL_CLIENT_SECRET and PAYPAL_MERCHANT_ID must all be set.');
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
                $backup = ['settings' => [], 'account' => get_option('${ACCOUNT_OPTION}', null)];
                foreach ([${SETTINGS.map(phpString).join(', ')}] as $name) {
                    $backup['settings'][$name] = array_key_exists($name, $settings) ? ['value' => $settings[$name]] : null;
                }
                add_option('${BACKUP_OPTION}', $backup, '', false);
            }

            give_update_option('test_mode', 'enabled');
            give_update_option('paypal_payment_field_type', 'auto');
            give_update_option('gateways', array_merge((array) give_get_option('gateways', []), ['${PAYPAL_COMMERCE}' => 1]));
            give_update_option('gateways_v3', array_merge((array) give_get_option('gateways_v3', []), ['${PAYPAL_COMMERCE}' => 1]));

            // The container resolved the client's mode when GiveWP booted, before test mode was set here.
            $client = new PayPalClient();
            $client->setMode('sandbox');
            $auth = new PayPalAuth($client, give(Give\\Framework\\Http\\ConnectServer\\Client\\ConnectClient::class));

            $clientId = ${phpString(clientId)};
            $clientSecret = ${phpString(clientSecret)};

            $repository = give(MerchantDetails::class);
            $repository->setMode('sandbox');
            $repository->save(MerchantDetail::fromArray([
                'merchantId' => '',
                'merchantIdInPayPal' => ${phpString(merchantId)},
                'clientId' => $clientId,
                'clientSecret' => $clientSecret,
                'token' => $auth->getTokenFromClientCredentials($clientId, $clientSecret),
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
 * Puts back what `connectPayPalSandbox()` changed. Safe to call when it never ran or failed partway:
 * with no backup saved there is nothing to restore.
 *
 * @since TBD
 */
export function restorePayPalSettings(): void {
    wp(
        'eval',
        `$backup = get_option('${BACKUP_OPTION}');
        if (is_array($backup)) {
            foreach ($backup['settings'] as $name => $saved) {
                $saved ? give_update_option($name, $saved['value']) : give_delete_option($name);
            }
            null === $backup['account'] ? delete_option('${ACCOUNT_OPTION}') : update_option('${ACCOUNT_OPTION}', $backup['account']);
            delete_transient('${CLIENT_TOKEN_TRANSIENT}');
            delete_option('${BACKUP_OPTION}');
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
        .fill(expiry());
    await form.frameLocator('iframe[name="braintree-hosted-field-cvv"]').locator('#cvv').fill('123');
    await form.locator('input[name="card_name"]').fill('Ada Lovelace');
}

/**
 * Fills the card fields of a v3 form, which PayPal's card fields component renders in an iframe
 * each, named for the field.
 *
 * @since TBD
 */
export async function fillPayPalCardFields(form: FrameLocator): Promise<void> {
    const field = (name: string) => form.frameLocator(`iframe[name*="paypal_card_${name}_field"]`).locator('input');

    await field('name').fill('Ada Lovelace');
    await field('number').fill(PAYPAL_TEST_CARD);
    await field('expiry').fill(expiry());
    await field('cvv').fill('123');
}

// Five years ahead, as MM / YY.
function expiry(): string {
    return `12 / ${(new Date().getFullYear() + 5) % 100}`;
}

export const PAYPAL_STANDARD = 'paypal';

/**
 * Enables PayPal Standard for v2 forms, paying to `email`, in test mode. Returns a function that
 * puts back what it changed.
 *
 * PayPal Standard needs no credentials: it sends the donor to PayPal with the business email on the
 * URL and learns the outcome from PayPal's IPN later. None of these settings is a secret, so they
 * travel as plain WP-CLI arguments.
 *
 * @since TBD
 */
export function enablePayPalStandard(email: string): () => void {
    const saved = wp(
        'eval',
        `$settings = (array) get_option('give_settings', []);
        $saved = [];
        foreach (['gateways', 'paypal_email', 'test_mode'] as $name) {
            $saved[$name] = array_key_exists($name, $settings) ? ['value' => $settings[$name]] : null;
        }
        echo base64_encode(wp_json_encode($saved));`
    );

    wp(
        'eval',
        `give_update_option('gateways', array_merge((array) give_get_option('gateways', []), ['${PAYPAL_STANDARD}' => 1]));
        give_update_option('paypal_email', ${phpString(email)});
        give_update_option('test_mode', 'enabled');`
    );

    return () => {
        wp(
            'eval',
            `foreach (json_decode(base64_decode('${saved}'), true) as $name => $saved) {
                $saved ? give_update_option($name, $saved['value']) : give_delete_option($name);
            }`
        );
    };
}

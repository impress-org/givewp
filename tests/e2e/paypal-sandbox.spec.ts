import type {Locator, Page} from '@playwright/test';
import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {donationForm, expectReceipt, fillDonorDetails, waitForForm} from '@givewp/e2e-utils/donation-form';
import {createLegacyForm} from '@givewp/e2e-utils/legacy-form';
import {latestDonationToForm, startLegacyDonation} from '@givewp/e2e-utils/legacy-donation';
import {
    connectPayPalSandbox,
    enablePayPalStandard,
    fillPayPalCardFields,
    fillPayPalHostedFields,
    hasPayPalSandbox,
    PAYPAL_COMMERCE,
    PAYPAL_STANDARD,
    restorePayPalSettings,
} from '@givewp/e2e-utils/paypal';

/**
 * Donations paid through PayPal: PayPal Donations against PayPal's sandbox, with card fields on v2
 * and v3 forms and with the PayPal button on a v3 form, and PayPal Standard's hand-off to PayPal.
 *
 * PayPal Donations takes the card in PayPal's own iframes, or the donor's approval in PayPal's popup,
 * the site creates and captures a PayPal order with the stored app credentials, and the donation
 * completes on the capture.
 */

test.use({
    // The donor is the public, not the admin the suite logs in as.
    storageState: {cookies: [], origins: []},
    /*
     * A trace keeps the page's HTML and network traffic, and the form carries the PayPal client id.
     * It is public by design, but no credential goes into an artifact.
     */
    trace: 'off',
    // PayPal's login popup shows the sandbox buyer's email, so nothing in this file is filmed or captured.
    video: 'off',
    screenshot: 'off',
});

test.describe('PayPal Donations', () => {
    test.skip(
        !hasPayPalSandbox(),
        'Needs a PayPal sandbox business account in GIVE_E2E_PAYPAL_CLIENT_ID, GIVE_E2E_PAYPAL_CLIENT_SECRET and GIVE_E2E_PAYPAL_MERCHANT_ID.'
    );

    test.beforeAll(() => {
        connectPayPalSandbox();
    });

    test.afterAll(() => {
        restorePayPalSettings();
    });

    for (const {ghostInspector, template, receipt} of [
        {ghostInspector: 'Classic PayPal Donations', template: 'classic', receipt: '.give-receipt-classic'},
        {ghostInspector: 'Legacy PayPal Donations', template: 'legacy', receipt: '#give_donation_receipt'},
        {ghostInspector: 'Multistep PayPal Donations', template: 'sequoia', receipt: '#give-receipt'},
    ] as const) {
        test(`${ghostInspector}: takes a card donation on a v2 form through to a completed donation`, async ({
            page,
        }) => {
            const {formId} = createLegacyForm({template, meta: {_give_payment_display: 'onpage'}});
            const form = await startLegacyDonation(page, template, formId, PAYPAL_COMMERCE);
            await fillPayPalHostedFields(form);
            await form.locator('#give-purchase-button').click();

            // The receipt for an embedded form loads in the form's iframe, so look for it there.
            const receiptFrame = template === 'legacy' ? page : page.frameLocator('iframe[name="give-embed-form"]');
            await expect(receiptFrame.locator(receipt)).toBeVisible({timeout: 60_000});

            expect(latestDonationToForm(formId)).toMatchObject({status: 'publish', gatewayId: PAYPAL_COMMERCE});
        });
    }

    /*
     * Ghost Inspector only paid a v3 form with a PayPal buyer login. The card fields are what a donor
     * without a PayPal account uses, and they are a different PayPal component from the v2 forms' ones.
     */
    test('takes a card donation on a v3 form through to a completed donation', async ({page, requestUtils}) => {
        const {campaignId, formId} = await createCampaignWithForm(requestUtils);

        await page.goto(`/?post_type=give_forms&p=${formId}`);

        const form = donationForm(page);
        await waitForForm(form);

        await form.getByRole('button', {name: 'Donate now'}).click();
        const email = await fillDonorDetails(form);
        await form.getByRole('button', {name: 'Continue'}).click();

        await form.locator(`input[type="radio"][value="${PAYPAL_COMMERCE}"]`).check();
        await fillPayPalCardFields(form);
        await form.getByRole('button', {name: 'Donate now'}).click();

        await expectReceipt(form, '$10.00', email);

        const [donation] = await requestUtils.rest<any[]>({
            path: `/givewp/v3/donations?campaignId=${campaignId}&mode=test`,
        });

        expect(donation).toMatchObject({status: 'publish', gatewayId: PAYPAL_COMMERCE});
    });

    // The PayPal button sends the donor to PayPal in a popup to log in and approve the payment.
    test.describe('with a PayPal buyer account', () => {
        test.skip(
            !process.env.GIVE_E2E_PAYPAL_BUYER_EMAIL || !process.env.GIVE_E2E_PAYPAL_BUYER_PASSWORD,
            'Needs a PayPal sandbox buyer in GIVE_E2E_PAYPAL_BUYER_EMAIL and GIVE_E2E_PAYPAL_BUYER_PASSWORD.'
        );
        test('New V3 Paypal Donations: pays a v3 form with the PayPal button', async ({page, requestUtils}) => {
            const {campaignId, formId} = await createCampaignWithForm(requestUtils);

            await page.goto(`/?post_type=give_forms&p=${formId}`);

            const form = donationForm(page);
            await waitForForm(form);

            await form.getByRole('button', {name: 'Donate now'}).click();
            const email = await fillDonorDetails(form);
            await form.getByRole('button', {name: 'Continue'}).click();

            await form.locator(`input[type="radio"][value="${PAYPAL_COMMERCE}"]`).check();

            const [paypal] = await Promise.all([
                page.waitForEvent('popup'),
                form
                    .frameLocator('iframe[name^="__zoid__paypal_buttons"]')
                    .locator('[data-funding-source="paypal"]')
                    .click(),
            ]);

            await logInToPayPal(paypal);
            await paypal.locator('[data-testid="submit-button-initial"]').click();

            // Approving closes the popup and the form submits itself with the approved order.
            await expectReceipt(form, '$10.00', email);

            const [donation] = await requestUtils.rest<any[]>({
                path: `/givewp/v3/donations?campaignId=${campaignId}&mode=test`,
            });

            expect(donation).toMatchObject({status: 'publish', gatewayId: PAYPAL_COMMERCE});
        });
    });
});

/**
 * Logs the sandbox buyer in on PayPal's login page, which asks for the email and the password on one
 * screen or on two.
 */
async function logInToPayPal(paypal: Page): Promise<void> {
    const email = paypal.locator('#email');
    await email.waitFor();
    await enterSecretly(email, process.env.GIVE_E2E_PAYPAL_BUYER_EMAIL!);

    const password = paypal.locator('#password');
    const next = paypal.locator('#btnNext');
    await password.or(next).first().waitFor();

    if (await next.isVisible()) {
        await next.click();
    }

    // The two-screen login keeps the password field in the page, hidden, until the email is accepted.
    await password.waitFor();
    await enterSecretly(password, process.env.GIVE_E2E_PAYPAL_BUYER_PASSWORD!);
    await paypal.locator('#btnLogin').click();
}

/*
 * Puts a value in an input without `fill()`, whose step title quotes the value ('Fill "..."') in
 * every HTML, JSON or blob report. An evaluate step's title is only "Evaluate". The value goes
 * through the input's native setter, so a framework that tracks the input sees it change, and then
 * the input and change events a person typing would fire.
 */
async function enterSecretly(input: Locator, value: string): Promise<void> {
    await input.evaluate((element: HTMLInputElement, secret) => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(element, secret);
        element.dispatchEvent(new Event('input', {bubbles: true}));
        element.dispatchEvent(new Event('change', {bubbles: true}));
    }, value);
}

/**
 * PayPal Standard sends the donor to PayPal and hears back over IPN, which cannot reach a local site,
 * so this covers the half the site owns: the pending donation and the hand-off carrying the business
 * email and the amount. PayPal's own page is not loaded. The form's custom fields in Ghost Inspector's
 * version come from the Form Field Manager add-on and are left to that add-on's tests.
 */
test.describe('PayPal Standard', () => {
    const businessEmail = 'givewp-e2e-business@example.test';
    let restoreSettings: (() => void) | undefined;

    test.beforeAll(() => {
        restoreSettings = enablePayPalStandard(businessEmail);
    });

    test.afterAll(() => {
        restoreSettings?.();
    });

    test('Legacy All Fields PayPal Standard: sends the donor to PayPal with a pending donation', async ({page}) => {
        const {formId} = createLegacyForm({template: 'legacy', meta: {_give_payment_display: 'onpage'}});
        const form = await startLegacyDonation(page, 'legacy', formId, PAYPAL_STANDARD);

        const paypal = /^https:\/\/www\.sandbox\.paypal\.com\//;
        await page.route(paypal, (route) => route.abort());

        const [request] = await Promise.all([
            page.waitForRequest(paypal, {timeout: 30_000}),
            form.locator('#give-purchase-button').click(),
        ]);
        await page.unrouteAll({behavior: 'ignoreErrors'});

        const handOff = new URL(request.url());
        expect(handOff.searchParams.get('business')).toBe(businessEmail);
        expect(handOff.searchParams.get('amount')).toBe('10.00');

        // Until PayPal's IPN says otherwise, the donation waits.
        expect(latestDonationToForm(formId)).toMatchObject({status: 'pending', gatewayId: PAYPAL_STANDARD});
    });
});

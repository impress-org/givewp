import type {Page} from '@playwright/test';
import {expect, RequestUtils, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {donationForm, fillDonorDetails, waitForForm} from '@givewp/e2e-utils/donation-form';
import {editForm} from '@givewp/e2e-utils/form';
import {createLegacyForm} from '@givewp/e2e-utils/legacy-form';
import {latestDonationToForm, startLegacyDonation} from '@givewp/e2e-utils/legacy-donation';
import {
    connectStripeSandbox,
    deliverPaymentSucceededEvent,
    restoreStripeSettings,
    fillStripeCardElement,
    fillStripeTestCard,
    receiptFrame,
    STRIPE_CHECKOUT,
    STRIPE_CREDIT_CARD,
    STRIPE_DECLINED_CARD,
    STRIPE_PAYMENT_ELEMENT,
    STRIPE_WEBHOOKS_FORWARDED,
    STRIPE_WEBHOOKS_SKIP_REASON,
    stripeApi,
} from '@givewp/e2e-utils/stripe';

/**
 * Donations paid through Stripe's sandbox: v3 forms with the Stripe Payment Element, and v2 forms
 * with Stripe's card fields and Stripe Checkout's modal.
 *
 * Every other donating spec pays with Test Donation, which never leaves the site. These go to a real
 * processor: Stripe.js collects the card in its own iframe, the site creates a PaymentIntent with the
 * stored secret key, and the donation completes when Stripe says the payment went through. A key that
 * no longer decrypts, a PaymentIntent built wrong, or a listener that stops matching the donation all
 * show up here and nowhere else.
 *
 * It needs a Stripe sandbox account in GIVE_E2E_STRIPE_PUBLISHABLE_KEY, GIVE_E2E_STRIPE_SECRET_KEY
 * and GIVE_E2E_STRIPE_ACCOUNT_ID, and fails without them. The @gateway tag keeps it out of
 * `npm run test:e2e`; `npm run test:e2e:stripe` runs it.
 */

test.use({
    // The donor is the public, not the admin the suite logs in as.
    storageState: {cookies: [], origins: []},
    /*
     * A trace keeps the page's HTML and network traffic, and the donation form carries the
     * publishable key. It is public by design, but no key goes into an artifact. Video and
     * screenshots show neither key.
     */
    trace: 'off',
});

test.beforeAll(async () => {
    // Fail on a bad key here, with Stripe's answer, before the site's settings change.
    await stripeApi('events?limit=1');

    connectStripeSandbox();
});

test.afterAll(() => {
    restoreStripeSettings();
});

/**
 * Pays a new v3 form on `designId` with the Payment Element through to a completed donation, and
 * returns the donation.
 *
 * The classic design shows every section on one page; the step designs put the donor's details and
 * the payment on steps of their own.
 */
async function donateWithPaymentElement(
    page: Page,
    request,
    requestUtils: RequestUtils,
    designId: string
): Promise<{id: number; gatewayTransactionId: string}> {
    const {campaignId, formId} = await createCampaignWithForm(requestUtils);

    await test.step(`Open the form in the ${designId} design`, async () => {
        await editForm(requestUtils, formId, (form) => {
            form.settings.designId = designId;
        });

        await page.goto(`/?post_type=give_forms&p=${formId}`);
    });

    const form = donationForm(page);
    await waitForForm(form);

    const steps = designId !== 'classic';

    await test.step('Donate $10 with the Stripe test card', async () => {
        if (steps) {
            await form.getByRole('button', {name: 'Donate now'}).click();
        }

        const email = await fillDonorDetails(form);

        if (steps) {
            await form.getByRole('button', {name: 'Continue'}).click();
        }

        await form.locator(`input[type="radio"][value="${STRIPE_PAYMENT_ELEMENT}"]`).check();
        await fillStripeTestCard(form);
        await form.getByRole('button', {name: 'Donate now'}).click();

        const receipt = await receiptFrame(page);
        await expect(receipt.locator('.details-row--email-address')).toContainText(email);
        await expect(receipt.locator('.details-row--donation-total')).toContainText('$10.00');
    });

    const donation = await test.step('The donation is processing with a Stripe payment', async () => {
        const [donation] = await requestUtils.rest<any[]>({
            path: `/givewp/v3/donations?campaignId=${campaignId}&mode=test&includeSensitiveData=true`,
        });

        expect(donation.gatewayId).toBe(STRIPE_PAYMENT_ELEMENT);
        expect(donation.gatewayTransactionId).toMatch(/^pi_/);

        /*
         * Until Stripe's event arrives the donation is processing; the event is what completes it. A run
         * that forwards Stripe's events can have it complete already.
         */
        expect(donation.status).toMatch(STRIPE_WEBHOOKS_FORWARDED ? /^(processing|publish)$/ : /^processing$/);

        return donation;
    });

    await test.step("Stripe's payment event completes the donation", async () => {
        /*
         * With Stripe's events forwarded, the event arrives by itself, and waiting for it means no late
         * copy of it lands after the test has moved on.
         */
        if (!STRIPE_WEBHOOKS_FORWARDED) {
            await deliverPaymentSucceededEvent(request, donation.gatewayTransactionId);
        }

        // A completed donation is stored with the status "publish".
        await expect
            .poll(
                async () =>
                    (
                        await requestUtils.rest<{status: string}>({path: `/givewp/v3/donations/${donation.id}`})
                    ).status,
                {message: 'The donation should complete once payment_intent.succeeded arrives', timeout: 60_000}
            )
            .toBe('publish');
    });

    return donation;
}

test.describe('Stripe Payment Element on v3 forms', {tag: ['@gateway', '@stripe']}, () => {
    for (const {ghostInspector, designId} of [
        {ghostInspector: 'V3 Classic - Stripe CC', designId: 'classic'},
        {ghostInspector: 'V3 Multi Step - Stripe CC', designId: 'multi-step'},
        {ghostInspector: 'V3 Two Panel - Stripe CC', designId: 'two-panel-steps'},
    ]) {
        test(`${ghostInspector}: takes a card donation through to a completed donation`, async ({
            page,
            request,
            requestUtils,
        }) => {
            await donateWithPaymentElement(page, request, requestUtils, designId);
        });
    }

    /*
     * The refund the donation's admin screen makes goes through this route, and the gateway is what
     * has to give the money back, so Stripe is asked whether it did.
     */
    test('refunds a card donation at Stripe', async ({page, request, requestUtils}) => {
        const donation = await donateWithPaymentElement(page, request, requestUtils, 'multi-step');

        await test.step('Refund the donation', async () => {
            const refunded = await requestUtils.rest<{status: string}>({
                method: 'POST',
                path: `/givewp/v3/donations/${donation.id}/refund`,
            });

            expect(refunded.status).toBe('refunded');
        });

        await test.step('Stripe shows the refund succeeded', async () => {
            const {data} = await stripeApi<{data: {status: string}[]}>(
                `refunds?payment_intent=${donation.gatewayTransactionId}`
            );

            expect(data.map((refund) => refund.status)).toEqual(['succeeded']);
        });
    });
});

/*
 * Changes made at Stripe, which only Stripe's events tell the site about. Stripe sends them to the
 * site's listener through `stripe listen`, as it would to a live site's endpoint, so these run only
 * where the runner forwards them.
 */
test.describe('Stripe webhooks', {tag: ['@gateway', '@stripe', '@webhook']}, () => {
    test.skip(!STRIPE_WEBHOOKS_FORWARDED, STRIPE_WEBHOOKS_SKIP_REASON);

    // A donation, then a wait of up to a minute for each event Stripe sends.
    test.setTimeout(180_000);

    test('marks a donation refunded when it is refunded in Stripe', async ({page, request, requestUtils}) => {
        const donation = await donateWithPaymentElement(page, request, requestUtils, 'classic');

        await test.step('Refund the payment in Stripe', async () => {
            await stripeApi('refunds', {method: 'POST', params: {payment_intent: donation.gatewayTransactionId}});
        });

        await test.step("Stripe's charge.refunded event marks the donation refunded", async () => {
            await expect
                .poll(
                    async () =>
                        (
                            await requestUtils.rest<{status: string}>({path: `/givewp/v3/donations/${donation.id}`})
                        ).status,
                    {message: 'The donation should be refunded once charge.refunded arrives', timeout: 60_000}
                )
                .toBe('refunded');
        });
    });
});

test.describe('Stripe card fields on v2 forms', {tag: ['@gateway', '@stripe']}, () => {
    for (const {ghostInspector, template, receipt} of [
        {ghostInspector: 'Classic Stripe CC', template: 'classic', receipt: '.give-receipt-classic'},
        {ghostInspector: 'Legacy Stripe CC', template: 'legacy', receipt: '#give_donation_receipt'},
        {ghostInspector: 'Multistep Stripe CC', template: 'sequoia', receipt: '#give-receipt'},
    ] as const) {
        test(`${ghostInspector}: takes a card donation through to a completed donation`, async ({page}) => {
            const {formId} = createLegacyForm({template, meta: {_give_payment_display: 'onpage'}});
            const form = await startLegacyDonation(page, template, formId, STRIPE_CREDIT_CARD);

            await test.step('Donate with the Stripe test card', async () => {
                await fillStripeCardElement(form);
                await form.locator('#give-purchase-button').click();
            });

            await test.step('The receipt shows', async () => {
                // The receipt for an embedded form loads in the form's iframe, so look for it there.
                const receiptFrame = template === 'legacy' ? page : page.frameLocator('iframe[name="give-embed-form"]');
                await expect(receiptFrame.locator(receipt)).toBeVisible({timeout: 30_000});
            });

            await test.step('The donation is completed through Stripe', async () => {
                // The card fields confirm the PaymentIntent on the spot, so no webhook is needed to complete it.
                expect(latestDonationToForm(formId)).toMatchObject({status: 'publish', gatewayId: STRIPE_CREDIT_CARD});
            });
        });
    }

    /*
     * The card passes Stripe.js and is declined when the site confirms the PaymentIntent, so it is the
     * site that has to send the donor back to the form with Stripe's reason.
     */
    test('shows the donor an error and completes nothing when the card is declined', async ({page}) => {
        const {formId} = createLegacyForm({template: 'classic'});
        const form = await startLegacyDonation(page, 'classic', formId, STRIPE_CREDIT_CARD);

        await test.step('Donate with a card Stripe declines', async () => {
            await fillStripeCardElement(form, STRIPE_DECLINED_CARD);
            await form.locator('#give-purchase-button').click();
        });

        await test.step('The form shows an error and no receipt', async () => {
            await expect(form.getByText('There was an issue with your donation transaction')).toBeVisible({
                timeout: 30_000,
            });
            await expect(form.locator('.give-receipt-classic')).toHaveCount(0);
        });

        await test.step('The donation is not completed', async () => {
            expect(latestDonationToForm(formId)?.status).not.toBe('publish');
        });
    });

    /*
     * The form's custom fields in Ghost Inspector's version come from the Form Field Manager add-on and
     * are left to that add-on's own tests; what core owns is the Checkout modal and its payment.
     */
    test('Classic All Fields Stripe Checkout: takes a donation through the Checkout modal', async ({page}) => {
        const {formId} = createLegacyForm({template: 'classic'});
        const form = await startLegacyDonation(page, 'classic', formId, STRIPE_CHECKOUT);
        const modal = await test.step('Open the Stripe Checkout modal and enter the test card', async () => {
            await form.locator('#give-purchase-button').click();

            const modal = form.locator('.give-stripe-checkout-modal');
            await expect(modal).toBeVisible();

            await fillStripeCardElement(modal);

            return modal;
        });

        /*
         * The modal is fixed inside the form's iframe, which grows to the form's full height, so
         * scrolling the button into view moves nothing and the page stays at the form's bottom with
         * the button above it. Scroll the page to the button, as a donor would.
         */
        await test.step('Donate from the modal', async () => {
            const donate = modal.locator('.give-stripe-checkout-modal-sequoia-donate-button');
            await expect(donate).toBeVisible();
            const {y} = (await donate.boundingBox())!;
            await page.evaluate((top) => window.scrollBy(0, top - 200), y);
            await donate.click();
        });

        await test.step('The receipt shows and the donation is completed through Stripe Checkout', async () => {
            await expect(form.locator('.give-receipt-classic')).toBeVisible({timeout: 30_000});

            // A modal payment is the card gateway's, made from the Checkout gateway's form.
            expect(latestDonationToForm(formId)).toMatchObject({status: 'publish', gatewayId: STRIPE_CHECKOUT});
        });
    });
});

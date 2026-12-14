import type {Frame, Page} from '@playwright/test';
import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {donationForm, fillDonorDetails, waitForForm} from '@givewp/e2e-utils/donation-form';
import {
    connectStripeSandbox,
    restoreStripeSettings,
    deliverPaymentSucceededEvent,
    fillStripeTestCard,
    STRIPE_PAYMENT_ELEMENT,
    stripeApi,
} from '@givewp/e2e-utils/stripe';

/**
 * A v3 donation paid through Stripe's sandbox with the Stripe Payment Element.
 *
 * Every other donating spec pays with Test Donation, which never leaves the site. This one goes to a
 * real processor: Stripe.js collects the card in its own iframe, the site creates a PaymentIntent
 * with the stored secret key, and the donation completes only when Stripe's event reaches the
 * webhook listener. A key that no longer decrypts, a PaymentIntent built wrong, or a listener that
 * stops matching the donation all show up here and nowhere else.
 *
 * It needs a Stripe sandbox account in GIVE_E2E_STRIPE_PUBLISHABLE_KEY, GIVE_E2E_STRIPE_SECRET_KEY
 * and GIVE_E2E_STRIPE_ACCOUNT_ID, so it skips without the secret key: the normal suite and pull
 * requests, which get no keys, are unaffected.
 */
test.skip(
    !process.env.GIVE_E2E_STRIPE_SECRET_KEY,
    'Needs a Stripe sandbox account in GIVE_E2E_STRIPE_PUBLISHABLE_KEY, GIVE_E2E_STRIPE_SECRET_KEY and GIVE_E2E_STRIPE_ACCOUNT_ID; see docs/testing.md.'
);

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

/**
 * The frame the receipt rendered in.
 *
 * Stripe.js sends the donor on to the return URL from inside the form's iframe, so where the receipt
 * renders depends on how it follows that URL. Look in every frame rather than assume one.
 */
async function receiptFrame(page: Page): Promise<Frame> {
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

test.describe('Stripe Payment Element', () => {
    let campaignId: number;
    let formId: number;

    test.beforeAll(async ({requestUtils}) => {
        // Fail on a bad key here, with Stripe's answer, before the site's settings change.
        await stripeApi('events?limit=1');

        connectStripeSandbox();
        ({campaignId, formId} = await createCampaignWithForm(requestUtils));
    });

    test.afterAll(() => {
        restoreStripeSettings();
    });

    test('takes a card donation through to a completed donation', async ({page, request, requestUtils}) => {
        await page.goto(`/?post_type=give_forms&p=${formId}`);

        const form = donationForm(page);
        await waitForForm(form);

        await form.getByRole('button', {name: 'Donate now'}).click();

        const email = await fillDonorDetails(form);
        await form.getByRole('button', {name: 'Continue'}).click();

        await form.locator(`input[type="radio"][value="${STRIPE_PAYMENT_ELEMENT}"]`).check();
        await fillStripeTestCard(form);
        await form.getByRole('button', {name: 'Donate now'}).click();

        const receipt = await receiptFrame(page);
        await expect(receipt.locator('.details-row--email-address')).toContainText(email);
        await expect(receipt.locator('.details-row--donation-total')).toContainText('$10.00');

        const [donation] = await requestUtils.rest<any[]>({
            path: `/givewp/v3/donations?campaignId=${campaignId}&mode=test&includeSensitiveData=true`,
        });

        expect(donation.gatewayId).toBe(STRIPE_PAYMENT_ELEMENT);
        expect(donation.gatewayTransactionId).toMatch(/^pi_/);

        // Until Stripe's event arrives the donation is processing; the event is what completes it.
        expect(donation.status).toBe('processing');

        await deliverPaymentSucceededEvent(request, donation.gatewayTransactionId);

        const completed = await requestUtils.rest<{status: string}>({path: `/givewp/v3/donations/${donation.id}`});

        // A completed donation is stored with the status "publish".
        expect(completed.status).toBe('publish');
    });
});

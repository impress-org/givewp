import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {editForm, section} from '@givewp/e2e-utils/form';
import {
    donationForm,
    expectReceipt,
    fillDonorDetails,
    payWithTestGateway,
    waitForForm,
} from '@givewp/e2e-utils/donation-form';
import {WP_BASE_URL} from '@givewp/e2e-utils/environment';

/**
 * A v3 donation form embedded on a non-WordPress site via donationFormExternalEmbed.js.
 *
 * There is no second server: navigation to a fictitious external origin is fulfilled with fixture
 * HTML that loads the real embed script and points at the real wp-env site. The iframe request
 * then crosses origins for real, which is the whole point - the SecurityError guards, the URL
 * parameter fallbacks, and the embed script itself only show their behavior cross-origin.
 */

// Match the WordPress protocol: an https fixture page loading an http embed
// script (CI runs wp-env on plain http) would be blocked as mixed content.
const EXTERNAL_ORIGIN = `${new URL(WP_BASE_URL).protocol}//external-site.test`;
const EXTERNAL_PAGE = `${EXTERNAL_ORIGIN}/donate`;

/*
 * The script is fetched from the plugin's own endpoint on the wp-env origin, exactly as a real
 * snippet would, so the suite covers the route as well as the web component.
 */
const EXTERNAL_SCRIPT_URL = `${WP_BASE_URL}/give/embed/donation-form/script.js`;

/*
 * The element learns everything about the WordPress site from the data the route prints ahead
 * of the script, so the snippet carries only the form id and per-embed choices.
 */
function externalPageHtml(formId: number, attributes: string = '', scriptUrl: string = EXTERNAL_SCRIPT_URL): string {
    return `<!DOCTYPE html>
<html>
<head><title>External donation page</title></head>
<body>
    <h1>Support our cause</h1>
    <givewp-donation-form form-id="${formId}" ${attributes}></givewp-donation-form>
    <script src="${scriptUrl}" defer></script>
</body>
</html>`;
}

/*
 * Donors on an external site are never logged into WordPress.
 *
 * Private Network Access checks are a test-environment artifact: the fixture page's public origin
 * requests wp-env, which resolves to 127.0.0.1, and Chrome blocks public-to-local requests. A real
 * embed talks to a public WordPress site, where PNA never applies.
 */
test.use({
    storageState: {cookies: [], origins: []},
    launchOptions: {
        args: [
            '--disable-features=LocalNetworkAccessChecks,PrivateNetworkAccessChecks,BlockInsecurePrivateNetworkRequests',
        ],
    },
});

test.describe('External donation form embeds', () => {
    let formId: number;

    test.beforeAll(async ({requestUtils}) => {
        ({formId} = await createCampaignWithForm(requestUtils));
    });

    test.beforeEach(async ({page}) => {
        await page.route(`${EXTERNAL_PAGE}*`, (route) =>
            route.fulfill({contentType: 'text/html', body: externalPageHtml(formId)})
        );
    });

    /*
     * The route prints the site's translated defaults ahead of the bundle as
     * window.givewpDonationFormEmbed. The key set is the contract with EmbedI18n
     * in externalEmbed/index.ts; a key missing on either side silently falls back
     * to the English literal.
     */
    test('serves the script with the localized default labels', async ({request}) => {
        const response = await test.step('Download the embed script', async () => {
            const response = await request.get(EXTERNAL_SCRIPT_URL);

            expect(response.ok()).toBe(true);
            expect(response.headers()['content-type']).toContain('javascript');

            return response;
        });

        await test.step('The script starts with the translated labels', async () => {
            const [prologue] = (await response.text()).split('\n', 1);
            const match = prologue.match(/^var givewpDonationFormEmbed = (.*);$/);
            expect(match).not.toBeNull();

            const data = JSON.parse(match![1]);
            expect(Object.keys(data.i18n).sort()).toEqual(['close', 'donate', 'formTitle', 'loading', 'openForm']);
            expect(data.skeletons).toEqual({});
        });
    });

    /*
     * Naming the form on the script URL, by query argument or by path segment, adds that form's
     * server-rendered skeleton to the data so the element can draw it before the form page answers.
     */
    test('carries the named form skeleton, by query argument or path segment', async ({request}) => {
        const skeletonsFrom = async (url: string) => {
            const response = await request.get(url);
            expect(response.ok()).toBe(true);
            const [prologue] = (await response.text()).split('\n', 1);
            return JSON.parse(prologue.match(/^var givewpDonationFormEmbed = (.*);$/)![1]).skeletons;
        };

        const byQuery = await test.step('The script names the form by query argument', async () => {
            const byQuery = await skeletonsFrom(`${EXTERNAL_SCRIPT_URL}?form-id=${formId}`);
            expect(byQuery[formId]).toContain('givewp-embed-skeleton--');

            return byQuery;
        });

        await test.step('The script names the form by path', async () => {
            const byPath = await skeletonsFrom(EXTERNAL_SCRIPT_URL.replace('/script.js', `/${formId}/script.js`));
            expect(byPath).toEqual(byQuery);
        });

        await test.step('A form that does not exist gets no skeleton', async () => {
            expect(await skeletonsFrom(`${EXTERNAL_SCRIPT_URL}?form-id=999999`)).toEqual({});
        });
    });

    test('renders the form cross-origin', async ({page}) => {
        await test.step('Open the external page and wait for the form', async () => {
            await page.goto(EXTERNAL_PAGE);

            /*
             * The form app mounting is the regression gate for every cross-origin guard: before them,
             * reading window.top at module scope threw a SecurityError that killed the whole bundle.
             */
            await waitForForm(donationForm(page));
        });

        await test.step('The form iframe is set up for payments', async () => {
            const iframe = page.locator('givewp-donation-form iframe');
            await expect(iframe).toHaveAttribute('title', 'Donation Form');
            await expect(iframe).toHaveAttribute('allow', 'payment');
            await expect(iframe).toHaveAttribute('src', /origin-url=/);
            await expect(iframe).toHaveAttribute('src', /embed-id=/);
        });
    });

    test('takes a guest donation through to the receipt', async ({page}) => {
        const form = await test.step('Open the external page and wait for the form', async () => {
            await page.goto(EXTERNAL_PAGE);

            const form = donationForm(page);
            await waitForForm(form);

            return form;
        });

        await test.step('Choose the amount', async () => {
            await form.getByRole('button', {name: 'Donate now'}).click();
        });

        await fillDonorDetails(form);

        await test.step('Donate $10 with Test Donation', async () => {
            await form.getByRole('button', {name: 'Continue'}).click();

            await payWithTestGateway(form);
            await form.getByRole('button', {name: 'Donate now'}).click();
        });

        await expectReceipt(form, '$10.00');
    });

    test('signs the donor in and completes a donation on a form that requires login', async ({page, requestUtils}) => {
        /*
         * The browser drops WordPress login cookies set from a cross-site iframe, so this only
         * passes if the auth token the login route returns is accepted on validate and donate.
         */
        const {formId: loginFormId} = await createCampaignWithForm(requestUtils);

        await test.step('Require login on the form and embed it on the external page', async () => {
            await editForm(requestUtils, loginFormId, (form) => {
                section(form, "Who's Giving Today?").innerBlocks.unshift({
                    name: 'givewp/login',
                    attributes: {required: true, loginRedirect: false},
                    innerBlocks: [],
                });
            });
            await page.route(`${EXTERNAL_PAGE}*`, (route) =>
                route.fulfill({contentType: 'text/html', body: externalPageHtml(loginFormId)})
            );
        });

        const form = await test.step('Open the external page and choose the amount', async () => {
            await page.goto(EXTERNAL_PAGE);

            const form = donationForm(page);
            await waitForForm(form);
            await form.getByRole('button', {name: 'Donate now'}).click();

            return form;
        });

        await test.step('Log in inside the form', async () => {
            await form.locator('input[name="login"]').fill(process.env.WP_USERNAME ?? 'admin');
            await form.locator('input[name="password"]').fill(process.env.WP_PASSWORD ?? 'password');
            await form.getByRole('button', {name: 'Log In'}).click();
            await expect(form.locator('input[name="login"]')).toBeHidden();
        });

        // The inline login locks the email field to the signed-in donor's own address.
        const email = await fillDonorDetails(form);

        await test.step('Donate $10 with Test Donation', async () => {
            await form.getByRole('button', {name: 'Continue'}).click();

            await payWithTestGateway(form);
            await form.getByRole('button', {name: 'Donate now'}).click();
        });

        await expectReceipt(form, '$10.00', email);
    });

    test('swaps to the receipt view when an offsite gateway returns', async ({page}) => {
        /*
         * Simulates the return leg: WordPress redirects the donor back to the external page with
         * the RouteListener args. The embed swaps its iframe to the receipt view route; whether a
         * given receipt id renders content is the server's business, covered elsewhere.
         */
        const receiptId = 'a'.repeat(32);
        const returnParams = new URLSearchParams({
            'givewp-event': 'donation-completed',
            'givewp-listener': 'show-donation-confirmation-receipt',
            'givewp-embed-id': 'givewp-embed-external-0',
            'givewp-receipt-id': receiptId,
        });

        await test.step('Come back to the external page from an offsite gateway', async () => {
            await page.goto(`${EXTERNAL_PAGE}?${returnParams}`);
        });

        await test.step('The form switches to the receipt', async () => {
            const iframe = page.locator('givewp-donation-form iframe');
            await expect(iframe).toHaveAttribute('src', /donation-confirmation-receipt-view/);
            await expect(iframe).toHaveAttribute('src', new RegExp(`receipt-id=${receiptId}`));
        });

        await test.step('The return details are cleared from the address bar', async () => {
            // The one-time return params are consumed and removed from the URL.
            await expect(page).toHaveURL(EXTERNAL_PAGE);
        });
    });

    test('shows the form with a message when an offsite payment fails', async ({page}) => {
        // The return leg of a failed Stripe payment: the receipt args, plus Stripe's own status.
        const returnParams = new URLSearchParams({
            'givewp-event': 'donation-completed',
            'givewp-listener': 'show-donation-confirmation-receipt',
            'givewp-embed-id': 'givewp-embed-external-0',
            'givewp-receipt-id': 'a'.repeat(32),
            redirect_status: 'failed',
        });

        await test.step('Come back to the external page from a failed payment', async () => {
            await page.goto(`${EXTERNAL_PAGE}?${returnParams}`);
        });

        await test.step('The form asks the donor to try again', async () => {
            const form = donationForm(page);
            await waitForForm(form);
            await expect(form.getByText('Your payment did not go through.')).toBeInViewport();
        });

        await test.step('The return details are cleared from the address bar', async () => {
            await expect(page).toHaveURL(`${EXTERNAL_PAGE}?redirect_status=failed`);
        });
    });

    test('shows the message and opens the overlay after a failed return through the signed route', async ({page}) => {
        // A page on an allowed host comes back with the args of DonateControllerData::getFailedUrl().
        const returnParams = new URLSearchParams({
            'givewp-event': 'donation-failed',
            'givewp-listener': 'show-donation-form',
            'givewp-embed-id': 'givewp-embed-external-0',
        });

        await test.step('Come back to a page that opens the form in an overlay', async () => {
            await page.route(`${EXTERNAL_PAGE}*`, (route) =>
                route.fulfill({
                    contentType: 'text/html',
                    body: externalPageHtml(formId, 'display-style="modal"'),
                })
            );

            await page.goto(`${EXTERNAL_PAGE}?${returnParams}`);
        });

        await test.step('The overlay is open and the form asks the donor to try again', async () => {
            const form = donationForm(page);
            await waitForForm(form);
            await expect(form.getByText('Your payment did not go through.')).toBeInViewport();
        });

        await test.step('The return details are cleared from the address bar', async () => {
            await expect(page).toHaveURL(EXTERNAL_PAGE);
        });
    });

    test('opens the form in an overlay with the modal display style', async ({page}) => {
        await test.step('Open an external page with a Give now button', async () => {
            await page.route(`${EXTERNAL_PAGE}*`, (route) =>
                route.fulfill({
                    contentType: 'text/html',
                    body: externalPageHtml(formId, 'display-style="modal" button-text="Give now"'),
                })
            );

            await page.goto(EXTERNAL_PAGE);
        });

        await test.step('Open and close the overlay without focusing anything', async () => {
            // A receipt return opens the overlay with nothing focused. The first
            // open here is programmatic for the same reason: a later real click
            // must still hand focus back to the button on close.
            await page.evaluate(() =>
                (document.querySelector('.givewp-donation-form-modal__open') as HTMLElement).click()
            );
            await expect(page.locator('.givewp-donation-form-modal__overlay')).toBeVisible();
            await page.locator('.givewp-donation-form-modal__close').click();
            await expect(page.locator('.givewp-donation-form-modal__overlay')).toBeHidden();
        });

        await test.step('Click Give now and the form opens in the overlay', async () => {
            await page.getByRole('button', {name: 'Give now'}).click();

            const form = donationForm(page);
            await waitForForm(form);
            await expect(page.locator('.givewp-donation-form-modal__overlay')).toBeVisible();
        });

        await test.step('Tabbing keeps focus inside the overlay', async () => {
            // Focus never leaves the dialog for the host page: backwards past the
            // close button, or forwards out the far side of the iframe.
            const focusIsInsideDialog = () =>
                page.evaluate(() => document.activeElement?.closest('.givewp-donation-form-modal') !== null);

            // Straight after opening, before the donor has focused anything themselves.
            await page.keyboard.press('Shift+Tab');
            expect(await focusIsInsideDialog()).toBe(true);

            await page.locator('.givewp-donation-form-modal__close').focus();
            await page.keyboard.press('Shift+Tab');
            expect(await focusIsInsideDialog()).toBe(true);

            await page.locator('.givewp-donation-form-modal iframe').focus();
            for (let i = 0; i < 30; i++) {
                await page.keyboard.press('Tab');
                expect(await focusIsInsideDialog()).toBe(true);
            }
        });

        await test.step('Close the overlay and focus goes back to Give now', async () => {
            await page.locator('.givewp-donation-form-modal__close').click();
            await expect(page.locator('.givewp-donation-form-modal__overlay')).toBeHidden();
            await expect(page.getByRole('button', {name: 'Give now'})).toBeFocused();
        });
    });

    test('shows the form skeleton inside the iframe before the app loads', async ({page}) => {
        await test.step('Open the external page with the form app held back', async () => {
            // Hold the app bundle so the window between the form view's HTML and the handshake is
            // wide enough to observe.
            await page.route(/build\/donationFormApp\.js/, async (route) => {
                await new Promise((resolve) => setTimeout(resolve, 2_000));
                await route.continue();
            });

            await page.goto(EXTERNAL_PAGE, {waitUntil: 'domcontentloaded'});
        });

        const skeleton = page.frameLocator('givewp-donation-form iframe').locator('.givewp-embed-skeleton');

        await test.step('The form skeleton shows in place of the spinner', async () => {
            const iframe = page.locator('givewp-donation-form iframe');

            // The shell message reveals the iframe with the skeleton in it and removes the spinner.
            await expect(skeleton).toBeVisible();
            await expect(iframe).toBeVisible();
            await expect(page.locator('givewp-donation-form .givewp-embed__spinner')).toHaveCount(0);
        });

        await test.step('The form replaces the skeleton once it loads', async () => {
            await waitForForm(donationForm(page));
            await expect(skeleton).toHaveCount(0);
        });
    });

    test('paints the form skeleton before the form page answers when the script names the form', async ({page}) => {
        await test.step('Open an external page whose script names the form, with the form held back', async () => {
            await page.route(`${EXTERNAL_PAGE}*`, (route) =>
                route.fulfill({
                    contentType: 'text/html',
                    body: externalPageHtml(formId, '', `${EXTERNAL_SCRIPT_URL}?form-id=${formId}`),
                })
            );

            // Hold the form page so the window before any iframe response is wide enough to observe.
            await page.route(/givewp-route=donation-form-view/, async (route) => {
                await new Promise((resolve) => setTimeout(resolve, 2_000));
                await route.continue();
            });

            await page.goto(EXTERNAL_PAGE, {waitUntil: 'domcontentloaded'});
        });

        const skeleton = page.locator('givewp-donation-form > .givewp-embed__loading .givewp-embed-skeleton');

        await test.step('The form skeleton shows on the page before the form', async () => {
            // The skeleton comes with the script, so it is on the host page with no spinner and the
            // iframe still hidden.
            await expect(skeleton).toBeVisible();
            await expect(page.locator('givewp-donation-form .givewp-embed__spinner')).toHaveCount(0);
            await expect(page.locator('givewp-donation-form iframe')).toBeHidden();
        });

        await test.step('The form replaces the skeleton once it loads', async () => {
            await waitForForm(donationForm(page));
            await expect(skeleton).toHaveCount(0);
        });
    });

    /*
     * Two forms mean two script tags, one per form id. The first defines the element and upgrades
     * both instances before the second script has run, so the second form's skeleton arrives late
     * and has to be handed to an element that is already waiting.
     */
    test('paints both skeletons when two scripts name two forms', async ({page, requestUtils}) => {
        const {formId: secondFormId} = await createCampaignWithForm(requestUtils);

        await test.step('Open an external page with two forms, with the forms held back', async () => {
            await page.route(`${EXTERNAL_PAGE}*`, (route) =>
                route.fulfill({
                    contentType: 'text/html',
                    body: `<!DOCTYPE html><html><body>
    <givewp-donation-form form-id="${formId}"></givewp-donation-form>
    <script src="${EXTERNAL_SCRIPT_URL}?form-id=${formId}" defer></script>
    <givewp-donation-form form-id="${secondFormId}"></givewp-donation-form>
    <script src="${EXTERNAL_SCRIPT_URL}?form-id=${secondFormId}" defer></script>
</body></html>`,
                })
            );
            await page.route(/givewp-route=donation-form-view/, async (route) => {
                await new Promise((resolve) => setTimeout(resolve, 2_000));
                await route.continue();
            });

            await page.goto(EXTERNAL_PAGE, {waitUntil: 'domcontentloaded'});
        });

        await test.step('Both form skeletons show', async () => {
            const skeletons = page.locator('givewp-donation-form > .givewp-embed__loading .givewp-embed-skeleton');
            await expect(skeletons).toHaveCount(2);
            await expect(skeletons.nth(0)).toBeVisible();
            await expect(skeletons.nth(1)).toBeVisible();
            await expect(page.locator('givewp-donation-form .givewp-embed__spinner')).toHaveCount(0);

            await expect(page.locator('givewp-donation-form iframe')).toHaveCount(2);
        });
    });

    test('degrades to a link when the form cannot load', async ({page}) => {
        await test.step('Open the external page with the form blocked', async () => {
            await page.route(`${EXTERNAL_PAGE}*`, (route) =>
                route.fulfill({contentType: 'text/html', body: externalPageHtml(formId)})
            );

            // The iframe request never completes, so the resizer handshake never
            // happens and the timeout runs: the shape of a blocked or offline site.
            await page.route(/givewp-route=donation-form-view/, (route) => route.abort('connectionfailed'));

            await page.goto(EXTERNAL_PAGE);
        });

        await test.step('An Open donation form link shows instead', async () => {
            const fallback = page.locator('givewp-donation-form a');
            await expect(fallback).toHaveText('Open donation form', {timeout: 15_000});
            await expect(fallback).toHaveAttribute('href', /post_type=give_forms&p=\d+/);
            await expect(page.locator('givewp-donation-form iframe')).toHaveCount(0);
        });
    });
});

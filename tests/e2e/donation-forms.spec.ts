import {expect, Page, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {editForm, section} from '@givewp/e2e-utils/form';
import {captureOffsiteRedirect, enableTestOffsiteGateway, signedReturnUrl} from '@givewp/e2e-utils/offsite-gateway';
import {
    DONOR,
    donationForm,
    expectReceipt,
    fillDonorDetails,
    payWithTestGateway,
    waitForForm,
} from '@givewp/e2e-utils/donation-form';
import {skipUnlessMailIsCaught, waitForMail} from '@givewp/e2e-utils/mail';
import {setGiveOption} from '@givewp/e2e-utils/wp-cli';
import {uniquePerson} from '@givewp/e2e-utils/donor';

/**
 * A v3 donation form on the front end - the donor's half of it.
 *
 * The form is a React app served on its own route and pulled onto the page inside an iframe, and
 * its two server routes - `validate` on each step, `donate` on submit - are signed `givewp-route`
 * requests rather than REST. None of that is reachable from PHPUnit, so a donation walked through
 * the real embed is the only place a broken signature, a step that no longer advances, or a form
 * that mounts empty shows up.
 */

/*
 * Donors are not logged in, and the form behaves differently for someone who is: the email field
 * comes prefilled from the account, and the donation attaches to that user. Run these as the
 * public, which is who they are about.
 */
test.use({storageState: {cookies: [], origins: []}});

test.describe('V3 donation forms', () => {
    test.describe('the default form', () => {
        let formId: number;

        test.beforeAll(async ({requestUtils}) => {
            ({formId} = await createCampaignWithForm(requestUtils));
        });

        test.beforeEach(async ({page}) => {
            await page.goto(`/?post_type=give_forms&p=${formId}`);
            await waitForForm(donationForm(page));
        });

        test('takes a donation through to the receipt', async ({page}) => {
            const form = donationForm(page);

            await test.step('Start with the default amount', async () => {
                /*
                 * Three steps: amount, donor, payment. The amount step opens with a level already
                 * selected, so it only needs the button. Each step posts to the `validate` route before
                 * advancing, which is why reaching the next step's fields proves that route answered.
                 */
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await test.step('Continue with the donor details', async () => {
                await fillDonorDetails(form);
                await form.getByRole('button', {name: 'Continue'}).click();
            });

            await test.step('Pay with Test Donation', async () => {
                await payWithTestGateway(form);
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await expectReceipt(form, '$10.00');
        });

        test('donates the level the donor picked', async ({page}) => {
            const form = donationForm(page);

            await test.step('Choose $50', async () => {
                await form.getByRole('radio', {name: '$50.00'}).click();
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await test.step('Continue with the donor details', async () => {
                await fillDonorDetails(form);
                await form.getByRole('button', {name: 'Continue'}).click();
            });

            await test.step('The summary shows $50', async () => {
                await expect(form.locator('.givewp-elements-donationSummary')).toContainText('$50.00');
            });

            await test.step('Pay with Test Donation', async () => {
                await payWithTestGateway(form);
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await expectReceipt(form, '$50.00');
        });

        test('donates a custom amount', async ({page}) => {
            const form = donationForm(page);

            await test.step('Enter a custom amount of $73', async () => {
                await form.getByLabel('Enter custom amount').fill('73');
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await test.step('Continue with the donor details', async () => {
                await fillDonorDetails(form);
                await form.getByRole('button', {name: 'Continue'}).click();
            });

            await test.step('Pay with Test Donation', async () => {
                await payWithTestGateway(form);
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await expectReceipt(form, '$73.00');
        });

        test('will not advance past the donor step without a name and email', async ({page}) => {
            const form = donationForm(page);

            await test.step('Continue without a name or email', async () => {
                await form.getByRole('button', {name: 'Donate now'}).click();
                await form.getByRole('button', {name: 'Continue'}).click();
            });

            await test.step('The form shows errors and stays on the donor step', async () => {
                await expect(form.locator('#givewp-field-error-firstName')).toBeVisible();
                await expect(form.locator('#givewp-field-error-email')).toBeVisible();

                // Still on the donor step rather than the payment step.
                await expect(form.getByLabel('First name')).toBeVisible();
            });
        });

        test('rejects a malformed email address', async ({page}) => {
            const form = donationForm(page);

            await test.step('Continue with a malformed email address', async () => {
                await form.getByRole('button', {name: 'Donate now'}).click();

                await form.getByLabel('First name').fill(DONOR.firstName);
                await form.getByLabel('Email Address').fill('ada@example');
                await form.getByRole('button', {name: 'Continue'}).click();
            });

            await test.step('The email field shows an error', async () => {
                await expect(form.locator('#givewp-field-error-email')).toBeVisible();
            });
        });

        test('keeps what the donor entered when they step back', async ({page}) => {
            const form = donationForm(page);

            await test.step('Go on to the payment step', async () => {
                await form.getByRole('button', {name: 'Donate now'}).click();

                await fillDonorDetails(form);
                await form.getByRole('button', {name: 'Continue'}).click();

                await expect(form.locator('.givewp-fields-gateways__list')).toBeVisible();
            });

            await test.step('Step back to the donor step', async () => {
                await form.getByRole('button', {name: 'Previous'}).click();
            });

            await test.step("The donor's name and email are still filled in", async () => {
                await expect(form.getByLabel('First name')).toHaveValue(DONOR.firstName);
                await expect(form.getByLabel('Email Address')).toHaveValue(DONOR.email);
            });
        });
    });

    /**
     * Each design is a separate React layout over the same form data. Classic renders every section
     * on one page rather than as steps, which is a different component tree reaching the same two
     * routes, so a donation is the only assertion that covers both halves of the difference.
     */
    test.describe('form designs', () => {
        test('classic renders every section on one page and donates', async ({page, requestUtils}) => {
            const {formId} = await createCampaignWithForm(requestUtils);

            await test.step('Switch the form to the Classic layout', async () => {
                await editForm(requestUtils, formId, (form) => {
                    form.settings.designId = 'classic';
                });
            });

            const form = await test.step('Open the form', async () => {
                await page.goto(`/?post_type=give_forms&p=${formId}`);

                const form = donationForm(page);
                await waitForForm(form);

                return form;
            });

            await test.step('Donate $10 with Test Donation on one page', async () => {
                await fillDonorDetails(form);
                await payWithTestGateway(form);
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await expectReceipt(form, '$10.00');
        });

        test('two-panel steps donates', async ({page, requestUtils}) => {
            const {formId} = await createCampaignWithForm(requestUtils);

            await test.step('Switch the form to the Two Panel Steps layout', async () => {
                await editForm(requestUtils, formId, (form) => {
                    form.settings.designId = 'two-panel-steps';
                });
            });

            const form = await test.step('Open the form', async () => {
                await page.goto(`/?post_type=give_forms&p=${formId}`);

                const form = donationForm(page);
                await waitForForm(form);

                return form;
            });

            await test.step('Donate $10 with Test Donation', async () => {
                await form.getByRole('button', {name: 'Donate now'}).click();

                await fillDonorDetails(form);
                await form.getByRole('button', {name: 'Continue'}).click();

                await payWithTestGateway(form);
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await expectReceipt(form, '$10.00');
        });
    });

    /**
     * The blocks a fundraiser can add to a form beyond the four it cannot do without. Each one is a
     * block the builder writes, a field the form renders, and a column on the donation, and only the
     * middle of those three is visible from the browser - so the donation is read back over the REST
     * API to prove what the donor typed actually landed.
     */
    test.describe('optional fields', () => {
        let campaignId: number;
        let formId: number;

        test.beforeAll(async ({requestUtils}) => {
            ({campaignId, formId} = await createCampaignWithForm(requestUtils));

            await editForm(requestUtils, formId, (form) => {
                section(form, "Who's Giving Today?").innerBlocks.push(
                    {name: 'givewp/company', attributes: {label: 'Company Name', isRequired: false}, innerBlocks: []},
                    {
                        name: 'givewp/donor-comments',
                        attributes: {label: 'Comment', description: 'Would you like to add a comment?'},
                        innerBlocks: [],
                    },
                    {
                        name: 'givewp/anonymous',
                        attributes: {label: 'Make this an anonymous donation.'},
                        innerBlocks: [],
                    }
                );

                section(form, 'Payment Details').innerBlocks.push({
                    name: 'givewp/terms-and-conditions',
                    attributes: {
                        useGlobalSettings: false,
                        checkboxLabel: 'I agree to the Terms and conditions.',
                        displayType: 'showFormTerms',
                        linkText: 'Show terms',
                        linkUrl: '',
                        agreementText: 'These are the terms.',
                        modalHeading: 'Do you consent to the following',
                        modalAcceptanceText: 'Accept',
                    },
                    innerBlocks: [],
                });
            });
        });

        test('will not submit until the terms are accepted', async ({page}) => {
            const form = await test.step('Open the form', async () => {
                await page.goto(`/?post_type=give_forms&p=${formId}`);

                const form = donationForm(page);
                await waitForForm(form);

                return form;
            });

            await test.step('Donate without accepting the terms', async () => {
                await form.getByRole('button', {name: 'Donate now'}).click();
                await fillDonorDetails(form);
                await form.getByRole('button', {name: 'Continue'}).click();

                await payWithTestGateway(form);
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await test.step('The terms show an error', async () => {
                await expect(form.locator('[id^="givewp-field-error-consent"]')).toBeVisible();
            });
        });

        test('records what the donor typed into them', async ({page, requestUtils}) => {
            const form = await test.step('Open the form', async () => {
                await page.goto(`/?post_type=give_forms&p=${formId}`);

                const form = donationForm(page);
                await waitForForm(form);

                return form;
            });

            await test.step('Fill in the company, a comment and anonymous', async () => {
                await form.getByRole('button', {name: 'Donate now'}).click();

                await fillDonorDetails(form);
                await form.getByLabel('Company Name').fill('Analytical Engines');
                await form.getByLabel('Comment').fill('Keep up the good work.');
                await form.getByLabel('Make this an anonymous donation.').check();
                await form.getByRole('button', {name: 'Continue'}).click();
            });

            await test.step('Accept the terms and pay with Test Donation', async () => {
                await payWithTestGateway(form);
                await form.getByLabel('I agree to the Terms and conditions.').check();
                await form.getByRole('button', {name: 'Donate now'}).click();
            });

            await expectReceipt(form, '$10.00');

            await test.step('The donation records the company, comment and anonymous', async () => {
                const [donation] = await requestUtils.rest<any[]>({
                    path: `/givewp/v3/donations?campaignId=${campaignId}&mode=test&anonymousDonations=include&includeSensitiveData=true`,
                });

                expect(donation).toMatchObject({
                    company: 'Analytical Engines',
                    comment: 'Keep up the good work.',
                    anonymous: true,
                });
            });
        });
    });

    /**
     * Settings that only change what the donor sees. They are read by the form app rather than by
     * the routes, so a rendered form is the only place they can be checked.
     */
    test.describe('form settings', () => {
        test('shows the heading, goal and donate button the form was given', async ({page, requestUtils}) => {
            const {formId} = await createCampaignWithForm(requestUtils);

            await test.step('Give the form a heading, a goal and a donate button caption', async () => {
                await editForm(requestUtils, formId, (form) => {
                    form.settings.showHeader = true;
                    form.settings.heading = 'Fund the difference engine';
                    form.settings.enableDonationGoal = true;
                    form.settings.donateButtonCaption = 'Give today';
                });
            });

            const form = await test.step('Open the form', async () => {
                await page.goto(`/?post_type=give_forms&p=${formId}`);

                const form = donationForm(page);
                await waitForForm(form);

                return form;
            });

            await test.step('The heading and goal show', async () => {
                /*
                 * A form with a header shows it as a step of its own, ahead of the amount step, so the
                 * donor passes through one more step than the default form has.
                 */
                await expect(form.getByText('Fund the difference engine')).toBeVisible();
                await expect(form.locator('.givewp-layouts-goal__progress__meter')).toBeVisible();
            });

            await test.step('Go on to the payment step', async () => {
                await form.getByRole('button', {name: 'Donate now'}).click();
                await form.getByRole('button', {name: 'Continue'}).click();

                await fillDonorDetails(form);
                await form.getByRole('button', {name: 'Continue'}).click();
            });

            await test.step('The donate button reads Give today', async () => {
                await expect(form.getByRole('button', {name: 'Give today'})).toBeVisible();
            });
        });
    });

    /**
     * How the form gets onto someone else's page. Each format is a different branch of the embed
     * app over the same iframe, and the shortcode is the path add-ons and older sites still use.
     */
    test.describe('embed formats', () => {
        let formId: number;

        test.beforeAll(async ({requestUtils}) => {
            ({formId} = await createCampaignWithForm(requestUtils));
        });

        test('a shortcode embeds the form on a page', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form shortcode', async () => {
                const post = await requestUtils.createPost({
                    title: 'Shortcode embed',
                    content: `[give_form id="${formId}"]`,
                    status: 'publish',
                });

                return post;
            });

            await test.step('The form shows on the page', async () => {
                await page.goto(post.link);

                await waitForForm(donationForm(page));
            });
        });

        test('the modal format opens the form in a dialog', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form in modal format', async () => {
                const post = await requestUtils.createPost({
                    title: 'Modal embed',
                    content: `[give_form id="${formId}" display_style="modal" continue_button_title="Donate now"]`,
                    status: 'publish',
                });

                return post;
            });

            await test.step('Open the page and click Donate now', async () => {
                await page.goto(post.link);

                // The launcher's accessible name is its visible label.
                await page.getByRole('button', {name: 'Donate now'}).click();
            });

            await test.step('The form opens', async () => {
                await waitForForm(donationForm(page));
            });
        });

        test('the new tab format links to the form page', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form in new tab format', async () => {
                const post = await requestUtils.createPost({
                    title: 'New tab embed',
                    content: `[give_form id="${formId}" display_style="newTab" continue_button_title="Donate now"]`,
                    status: 'publish',
                });

                return post;
            });

            await test.step('The page links to the form', async () => {
                await page.goto(post.link);

                await expect(page.locator('a.givewp-donation-form-link')).toHaveAttribute(
                    'href',
                    new RegExp(`p=${formId}`)
                );
            });
        });

        /*
         * The embed does not trust the iframe's `load` event, which fires for error pages too; the
         * form is ready when iframe-resizer completes its handshake. Holding the form route back
         * makes the window in between wide enough to observe.
         */
        test('holds a loading state until the form is ready', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form', async () => {
                const post = await requestUtils.createPost({
                    title: 'Loading embed',
                    content: `[give_form id="${formId}"]`,
                    status: 'publish',
                });

                return post;
            });

            await test.step('Slow the form down by 2 seconds', async () => {
                await page.route(/givewp-route=donation-form-view/, async (route) => {
                    await new Promise((resolve) => setTimeout(resolve, 2_000));
                    await route.continue();
                });
            });

            const loading = await test.step('Open the page, which shows a loading state', async () => {
                // The default `load` wait includes the iframe, which would land after the state has cleared.
                await page.goto(post.link, {waitUntil: 'domcontentloaded'});

                const loading = page.getByRole('status', {name: 'Loading donation form'});

                await expect(loading).toBeVisible();

                return loading;
            });

            await test.step('The form replaces the loading state', async () => {
                await waitForForm(donationForm(page));

                await expect(loading).toBeHidden();
                await expect(page.locator('iframe[title="Donation Form"]')).toBeVisible();
            });
        });

        test('holds a skeleton shaped like the form while it loads', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form', async () => {
                const post = await requestUtils.createPost({
                    title: 'Skeleton embed',
                    content: `[give_form id="${formId}"]`,
                    status: 'publish',
                });

                return post;
            });

            await test.step('Slow the form down by 2 seconds', async () => {
                await page.route(/givewp-route=donation-form-view/, async (route) => {
                    await new Promise((resolve) => setTimeout(resolve, 2_000));
                    await route.continue();
                });
            });

            const skeleton = await test.step('Open the page, which shows a skeleton and no spinner', async () => {
                await page.goto(post.link, {waitUntil: 'domcontentloaded'});

                const skeleton = page.locator('.givewp-embed-skeleton');

                await expect(skeleton).toBeVisible();
                await expect(page.locator('.givewp-embed-frame__spinner')).toHaveCount(0);

                return skeleton;
            });

            const height = (locator) => locator.evaluate((el: HTMLElement) => el.getBoundingClientRect().height);
            await test.step('The form replaces the skeleton at about the same height', async () => {
                const skeletonHeight = await height(skeleton);

                await waitForForm(donationForm(page));
                await expect(skeleton).toBeHidden();

                // The point of the skeleton is to reserve roughly the space the form will take. The
                // sketch is built from the form's settings and blocks, not measured, so allow for the
                // header copy and field chrome it cannot know about.
                const frame = page.locator('iframe[title="Donation Form"]');
                await expect.poll(() => height(frame)).toBeGreaterThan(200);
                const formHeight = await height(frame);

                expect(Math.abs(skeletonHeight - formHeight) / formHeight).toBeLessThan(0.35);
            });
        });

        test('falls back to a spinner for a design it does not know', async ({page, requestUtils}) => {
            const {formId: unknownDesignFormId} =
                await test.step('Create a form with a design Give does not know', async () => {
                    const {formId: unknownDesignFormId} = await createCampaignWithForm(requestUtils);
                    await editForm(requestUtils, unknownDesignFormId, (form) => {
                        form.settings.designId = 'some-add-on-design';
                    });

                    return {formId: unknownDesignFormId};
                });

            const post = await test.step('Publish a page with the form', async () => {
                const post = await requestUtils.createPost({
                    title: 'Unknown design embed',
                    content: `[give_form id="${unknownDesignFormId}"]`,
                    status: 'publish',
                });

                return post;
            });

            await test.step('Slow the form down by 2 seconds', async () => {
                await page.route(/givewp-route=donation-form-view/, async (route) => {
                    await new Promise((resolve) => setTimeout(resolve, 2_000));
                    await route.continue();
                });
            });

            await test.step('The page shows a spinner and no skeleton', async () => {
                await page.goto(post.link, {waitUntil: 'domcontentloaded'});

                await expect(page.locator('.givewp-embed-frame__spinner')).toBeVisible();
                await expect(page.locator('.givewp-embed-skeleton')).toHaveCount(0);
            });
        });

        test('offers a link to the form page when the form never loads', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form', async () => {
                const post = await requestUtils.createPost({
                    title: 'Failed embed',
                    content: `[give_form id="${formId}"]`,
                    status: 'publish',
                });

                return post;
            });

            await test.step('Make the form fail to load', async () => {
                await page.route(/givewp-route=donation-form-view/, (route) => route.abort());
            });

            await test.step('The page offers a link to the form page', async () => {
                await page.goto(post.link);

                const fallback = page.getByRole('link', {name: 'Open the form on its own page'});

                // The embed waits ten seconds for the handshake before offering the link. The iframe
                // and placeholder stay put, so a late handshake can still land.
                await expect(fallback).toBeVisible({timeout: 15_000});
                await expect(fallback).toHaveAttribute('href', new RegExp(`p=${formId}`));
                await expect(page.locator('iframe[title="Donation Form"]')).toHaveCount(1);
                await expect(page.locator('.givewp-embed-skeleton')).toBeVisible();
            });
        });

        test('still shows the form when the handshake arrives after the link', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form', async () => {
                const post = await requestUtils.createPost({
                    title: 'Slow embed',
                    content: `[give_form id="${formId}"]`,
                    status: 'publish',
                });

                return post;
            });

            await test.step('Slow the form down by 12 seconds', async () => {
                await page.route(/givewp-route=donation-form-view/, async (route) => {
                    await new Promise((resolve) => setTimeout(resolve, 12_000));
                    await route.continue();
                });
            });

            const fallback = await test.step('Open the page, which offers the link after a wait', async () => {
                await page.goto(post.link, {waitUntil: 'domcontentloaded'});

                const fallback = page.getByRole('link', {name: 'Open the form on its own page'});

                await expect(fallback).toBeVisible({timeout: 15_000});

                return fallback;
            });

            await test.step('The form replaces the link once it loads', async () => {
                await waitForForm(donationForm(page));

                await expect(fallback).toBeHidden();
                await expect(page.locator('iframe[title="Donation Form"]')).toBeVisible();
            });
        });

        test('the modal format offers the link when the form never loads', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form in modal format', async () => {
                const post = await requestUtils.createPost({
                    title: 'Failed modal embed',
                    content: `[give_form id="${formId}" display_style="modal" continue_button_title="Donate now"]`,
                    status: 'publish',
                });

                return post;
            });

            await test.step('Make the form fail to load', async () => {
                await page.route(/givewp-route=donation-form-view/, (route) => route.abort());
            });

            await test.step('Open the page and click Donate now', async () => {
                await page.goto(post.link);

                await page.getByRole('button', {name: 'Donate now'}).click();
            });

            await test.step('The dialog offers a link to the form page', async () => {
                const fallback = page.getByRole('dialog').getByRole('link', {name: 'Open the form on its own page'});

                await expect(fallback).toBeVisible({timeout: 15_000});
                await expect(fallback).toHaveAttribute('href', new RegExp(`p=${formId}`));
            });
        });

        /*
         * The embed app reads every `.root-data-givewp-embed` element in the page, not only the one
         * it rendered. A planted root with a `javascript:` address must not become an iframe `src`,
         * and the real form next to it must still mount.
         */
        test('ignores a planted embed root with a javascript: data-src', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form and a planted embed root', async () => {
                const post = await requestUtils.createPost({
                    title: 'Planted javascript embed root',
                    content:
                        `[give_form id="${formId}"]` +
                        '<div class="root-data-givewp-embed" data-src="javascript:window.plantedEmbedRan=true" ' +
                        'data-givewp-embed-id="planted-js" data-form-format="onpage"></div>',
                    status: 'publish',
                });

                return post;
            });

            await test.step('The real form shows on the page', async () => {
                await page.goto(post.link);

                // One bad root does not stop the real one from mounting.
                await waitForForm(donationForm(page));
            });

            await test.step('The planted root does not run', async () => {
                await expect(page.locator('iframe[src^="javascript:"]')).toHaveCount(0);
                expect(await page.evaluate(() => (window as any).plantedEmbedRan)).toBeUndefined();
            });
        });

        /*
         * A `data-src` can also point at another host entirely rather than run script. The
         * same-site check behind `isSiteUrl` has to reject that too, not only a non-http(s) scheme.
         */
        test('ignores a planted embed root with an off-site data-src', async ({page, requestUtils}) => {
            const post = await test.step('Publish a page with the form and a planted embed root', async () => {
                const post = await requestUtils.createPost({
                    title: 'Planted off-site embed root',
                    content:
                        `[give_form id="${formId}"]` +
                        '<div class="root-data-givewp-embed" data-src="https://evil.example/phish" ' +
                        'data-givewp-embed-id="planted-offsite" data-form-format="onpage"></div>',
                    status: 'publish',
                });

                return post;
            });

            await test.step('The real form shows on the page', async () => {
                await page.goto(post.link);

                await waitForForm(donationForm(page));
            });

            await test.step('No frame loads the off-site address', async () => {
                await expect(page.locator('iframe[src*="evil.example"]')).toHaveCount(0);
            });
        });
    });
    /*
     * An offsite gateway takes the donor away and brings them back on a signed return URL. The form's
     * half of that is a redirect out of the iframe, and the return URL it signs is the receipt route on
     * the page the form was embedded on, query string and all. See legacy-donation-forms.spec.ts for the
     * v2 form's version of the same trip.
     */
    test.describe('paying through an offsite gateway', () => {
        let formId: number;

        test.beforeAll(async ({requestUtils}) => {
            enableTestOffsiteGateway(3);
            ({formId} = await createCampaignWithForm(requestUtils));
        });

        test('takes the donation out to the gateway and back to the receipt', async ({page}) => {
            const form = await test.step('Open the form', async () => {
                await page.goto(`/?post_type=give_forms&p=${formId}`);

                const form = donationForm(page);

                await waitForForm(form);

                return form;
            });
            await test.step('Continue with the donor details', async () => {
                await form.getByRole('button', {name: 'Donate now'}).click();

                await fillDonorDetails(form);
                await form.getByRole('button', {name: 'Continue'}).click();
            });

            const offsiteUrl =
                await test.step('Pay with the offsite test gateway, which signs a return to the receipt', async () => {
                    await form.getByRole('radio', {name: 'Donate with Test Gateway (Offsite)'}).check();

                    const offsiteUrl = await captureOffsiteRedirect(page, async () => {
                        await form.getByRole('button', {name: 'Donate now'}).click();
                    });

                    const returnUrl = signedReturnUrl(offsiteUrl);

                    expect(returnUrl).toContain('givewp-event=donation-completed');
                    expect(returnUrl).toContain('givewp-receipt-id=');

                    return offsiteUrl;
                });

            await test.step('Come back from the gateway', async () => {
                // Back from the processor, in the donor's own window.
                await page.goto(offsiteUrl);

                await expect(page).toHaveURL(/givewp-event=donation-completed/);
            });
            await expectReceipt(donationForm(page), '$10.00');
        });
    });

    /**
     * Offline Donation completes no payment: the donation waits as pending until the admin marks it
     * paid, and the donor is told how to pay. It is enabled for v3 forms on a fresh install.
     */
    // Ports Ghost Inspector: "Offline Donations V3 One Time"
    test.describe('paying offline', () => {
        test('records a pending donation and shows the receipt', async ({page, requestUtils}) => {
            const {formId} = await createCampaignWithForm(requestUtils);
            const {email} = uniquePerson();

            await donate(page, formId, email, 'Donate with Offline Donation');

            await test.step('The receipt shows a pending $10 donation', async () => {
                const form = donationForm(page);
                await expect(form.locator('.details-row--email-address')).toContainText(email, {timeout: 30_000});
                await expect(form.locator('.details-row--payment-status')).toContainText('Pending');
                await expect(form.locator('.details-row--donation-total')).toContainText('$10.00');
            });
        });
    });

    /**
     * The emails a donation sends, read back from the mail catcher the E2E site loads. Each donation
     * has a donor address and a form of its own, so each test finds its own email among the rest.
     */
    // Ports Ghost Inspector: "01 - Do a test donation", "02 - Check Donation Receipt and New Donation emails", "Do an Offline Donation"
    test.describe('emails', () => {
        test.beforeEach(() => {
            skipUnlessMailIsCaught();
        });

        test('a donation emails the donor a receipt and the admin a notice', async ({page, requestUtils}) => {
            const {formId, title} = await createCampaignWithForm(requestUtils);
            const {email} = uniquePerson();

            await donate(page, formId, email, 'Donate with Test Donation');
            await expectReceipt(donationForm(page), '$10.00', email);

            await test.step('The donor gets a receipt email for $10', async () => {
                const receipt = await waitForMail(/^Donation Receipt$/, email);
                expect(receipt.message).toContain('$10.00');
                expect(receipt.message).toContain(title);
            });

            await test.step('The admin gets a new donation email', async () => {
                await waitForMail(/^New Donation - #\d+$/, title);
            });
        });

        test('an offline donation emails the donor how to pay and the admin a notice', async ({page, requestUtils}) => {
            /*
             * A site that has never saved its gateway settings starts both offline emails disabled:
             * their default is read on init -1, before the gateway list is set up on init 10. Turning
             * them on keeps the sending checked on every build, with or without that default.
             */
            const restoreEmails: (() => void)[] = [];
            let testError: unknown;

            try {
                restoreEmails.push(setGiveOption('new-offline-donation_notification', 'enabled'));
                restoreEmails.push(setGiveOption('offline-donation-instruction_notification', 'enabled'));

                const {formId, title} = await createCampaignWithForm(requestUtils);
                // The admin's notice names the donor but not the form, so the donor gets a name of their own.
                const {email, lastName} = uniquePerson('Offline');

                await donate(page, formId, email, 'Donate with Offline Donation', lastName);
                await test.step('The receipt shows the donation as pending', async () => {
                    await expect(donationForm(page).locator('.details-row--payment-status')).toContainText('Pending', {
                        timeout: 30_000,
                    });
                });

                await test.step('The donor gets an email on how to pay', async () => {
                    const instructions = await waitForMail(/Offline Donation Instructions$/, email);
                    expect(instructions.subject).toContain(title);
                });

                await test.step('The admin gets a new pending donation email', async () => {
                    await waitForMail(/^New Pending Donation$/, lastName);
                });
            } catch (error) {
                testError = error;
            }

            // Every restore runs even if the test or another restore failed.
            const restoreErrors = restoreEmails.reverse().flatMap((restore) => {
                try {
                    restore();
                    return [];
                } catch (error) {
                    return [error];
                }
            });

            if (testError) {
                for (const error of restoreErrors) {
                    test.info().annotations.push({type: 'restore failed', description: String(error)});
                }

                throw testError;
            }

            if (restoreErrors.length) {
                throw restoreErrors[0];
            }
        });
    });
});

/**
 * Walks the default form's three steps as a donor with `email`, and `lastName` when given, paying with
 * `gateway`. A site that has turned that gateway off skips the test rather than failing it.
 */
async function donate(page: Page, formId: number, email: string, gateway: string, lastName?: string): Promise<void> {
    await test.step(`Donate $10 with ${gateway.replace(/^Donate with /, '')}`, async () => {
        await page.goto(`/?post_type=give_forms&p=${formId}`);

        const form = donationForm(page);
        await waitForForm(form);
        await form.getByRole('button', {name: 'Donate now'}).click();

        await fillDonorDetails(form);
        await form.getByLabel('Email Address').fill(email);

        if (lastName) {
            await form.getByLabel('Last name').fill(lastName);
        }

        await form.getByRole('button', {name: 'Continue'}).click();

        await expect(form.locator('.givewp-fields-gateways__list')).toBeVisible();

        const radio = form.getByRole('radio', {name: gateway});

        if ((await radio.count()) === 0) {
            test.skip(true, `"${gateway}" is not enabled on this site.`);
        }

        await radio.check();
        await form.getByRole('button', {name: 'Donate now'}).click();
    });
}

/**
 * The `[data-tooltip]` handler in `give-hint.css.js` runs on every front-end page, not only one
 * with a donation form, so a post's own content can carry an icon class value it builds markup
 * from.
 */
test.describe('tooltip markup', () => {
    test.use({storageState: {cookies: [], origins: []}});

    test('does not turn a tooltip class value into markup', async ({page, requestUtils}) => {
        const post = await test.step('Publish a page with a malformed and a normal tooltip', async () => {
            const post = await requestUtils.createPost({
                title: 'Tooltip markup',
                content:
                    '<span data-tooltip="x" class="give-icon&quot;&gt;&lt;img&#9;src=x&#9;onerror=window.plantedTooltipRan=true&gt;">tooltip</span>' +
                    '<span data-tooltip="Help text" class="give-icon give-icon-question">tooltip control</span>',
                status: 'publish',
            });

            return post;
        });

        await test.step('Open the page', async () => {
            await page.goto(post.link);
        });

        await test.step('The malformed tooltip adds no markup', async () => {
            // The class value is never parsed as HTML: no injected <img>, and the icon handler leaves
            // the malformed value alone instead of throwing.
            await expect(page.locator('img[onerror]')).toHaveCount(0);
            expect(await page.evaluate(() => (window as any).plantedTooltipRan)).toBeUndefined();
        });

        await test.step('The normal tooltip gets its icon', async () => {
            // A legitimate icon class still gets its own <i> element alongside it.
            await expect(page.locator('span[data-tooltip="Help text"] > i.give-icon.give-icon-question')).toBeVisible();
        });
    });
});

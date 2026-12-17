import {expect, Page, test} from '@wordpress/e2e-test-utils-playwright';
import {
    createLegacyForm,
    LegacyTemplate,
    LEVELS_GOAL_AND_COMMENTS,
    openLegacyForm,
    TEMPLATES,
} from '@givewp/e2e-utils/legacy-form';
import {latestDonationToForm, startLegacyDonation} from '@givewp/e2e-utils/legacy-donation';
import {
    captureOffsiteRedirect,
    enableTestOffsiteGateway,
    signedReturnUrl,
    TEST_OFFSITE_GATEWAY,
} from '@givewp/e2e-utils/offsite-gateway';
import {debugLogEnd, expectNoGivewpErrors} from '@givewp/e2e-utils/php-errors';
import {wp} from '@givewp/e2e-utils/wp-cli';

/**
 * A legacy (v2) donation form on the front end, paid through an offsite gateway.
 *
 * The form posts to the legacy processor, the gateway redirects the donor away with a signed return
 * URL, and coming back lands on GatewayRoute, which checks the signature before completing the
 * donation. Every gateway that leaves the site rides this path on v2 forms, and none of it is
 * reachable from PHPUnit: the return URL is assembled by the legacy adapter from the page the form
 * was embedded on, so only a real embed produces the shape that broke.
 *
 * The legacy adapter hands the gateway that return URL raw, and it carries a query string of its own
 * because an embedded form's receipt is the form's page plus `giveDonationAction=showReceipt`. That is
 * the ampersand the signature has to survive.
 */

test.describe('Legacy donation forms', () => {
    // Donors are not logged in, and a logged-in admin's session would prefill and attach the donation.
    test.use({storageState: {cookies: [], origins: []}});

    let formId: number;

    test.beforeAll(() => {
        enableTestOffsiteGateway(2);
        ({formId} = createLegacyForm());
    });

    test('takes an offsite donation out to the gateway and back to the receipt', async ({page}) => {
        const multistep = TEMPLATES.find(({id}) => id === 'sequoia');
        const form = await openLegacyForm(page, multistep, formId, {toStep: 'details'});

        await test.step('Fill in the donor details and choose the offsite test gateway', async () => {
            await form.locator('#give-first').fill('Ada');
            await form.locator('#give-last').fill('Lovelace');
            await form.locator('#give-email').fill('ada@example.test');

            // The radio itself is hidden behind its styled label, and picking a gateway reloads its fields.
            await form.getByText('Donate with Test Gateway (Offsite)').click();
            await expect(form.locator('input[name="give-gateway"]')).toHaveValue(TEST_OFFSITE_GATEWAY);
        });

        const offsiteUrl = await test.step('Donate and get sent to the gateway', async () => {
            return captureOffsiteRedirect(page, async () => {
                await form.locator('#give-purchase-button').click();
            });
        });

        await test.step('The return URL leads back to the receipt', async () => {
            /*
             * Read whole off the route URL rather than in the pieces an unencoded ampersand would have left
             * behind. Without it the route sees a return URL cut off at the first argument and refuses the
             * signature, which is the failure this covers.
             */
            const returnUrl = signedReturnUrl(offsiteUrl);

            expect(returnUrl).toContain('giveDonationAction=showReceipt');
            expect(returnUrl).toContain(`payment-confirmation=${TEST_OFFSITE_GATEWAY}`);
        });

        await test.step('Come back from the gateway', async () => {
            // Back from the processor, in the donor's own window rather than in the form's iframe.
            await page.goto(offsiteUrl);

            // The receipt for an embedded form is the page the form was on, showing the form's iframe again.
            await expect(page).toHaveURL(new RegExp(`payment-confirmation=${TEST_OFFSITE_GATEWAY}`));
        });

        await test.step('The receipt shows the completed donation', async () => {
            const receipt = page.frameLocator('iframe[name="give-embed-form"]').locator('.give-receipt-wrap');

            await expect(receipt).toBeVisible({timeout: 30_000});
            await expect(receipt).toContainText('ada@example.test');
            await expect(receipt).toContainText('Complete');
        });
    });
});

/*
 * Each template draws the same form its own way: the legacy one straight into the page, the other two
 * inside an iframe, and each with its own markup for the goal. The multi-step template opens on an
 * introduction with the goal, shows the levels a step later and the donor fields after that, so those
 * are only checked to be there.
 */
const GOALS: Record<LegacyTemplate['id'], string> = {
    legacy: '.give-goal-progress',
    classic: '.give-form-stats-panel',
    sequoia: '.give-progress-bar',
};

// Ports Ghost Inspector: "Check Embedded Legacy Form", "Check Legacy Markup"
test.describe('Legacy donation form templates', () => {
    test.use({storageState: {cookies: [], origins: []}});

    for (const template of TEMPLATES) {
        test(`the ${template.name} template renders an embedded form with its goal, levels and comment field`, async ({
            page,
            admin,
            requestUtils,
        }) => {
            const post = await test.step(`Embed a ${template.name} form on a page`, async () => {
                const {formId} = createLegacyForm({template: template.id, ...LEVELS_GOAL_AND_COMMENTS});

                return requestUtils.createPost({
                    title: `Embedded ${template.name} form`,
                    content: `[give_form id="${formId}"]`,
                    status: 'publish',
                });
            });
            const isTestMode = wp('eval', 'echo (int) give_is_test_mode();') === '1';
            const logEnd = debugLogEnd();

            const form = await test.step('Open the page and see the goal', async () => {
                await page.goto(post.link);

                const form =
                    template.id === 'legacy' ? (page as Page) : page.frameLocator('iframe[name="give-embed-form"]');

                await expect(form.locator(GOALS[template.id]).first()).toBeVisible();

                return form;
            });

            await test.step('The form shows its levels, donor fields and comment field', async () => {
                if (template.id === 'sequoia') {
                    await form.locator('.give-section.introduction .advance-btn').click();
                }

                // Two levels and the custom amount button.
                await expect(form.locator('#give-donation-level-button-wrap .give-donation-level-btn')).toHaveCount(3);
                await expect(form.locator('#give-donation-level-button-wrap')).toBeVisible();

                await expect(form.locator('label[for="give-first"]')).toBeAttached();
                await expect(form.locator('#give-comment')).toBeAttached();
                await expect(form.locator('#give-purchase-button')).toBeAttached();
                await expect(form.locator('#give_error_test_mode')).toHaveCount(isTestMode ? 1 : 0);
            });

            await test.step('No PHP errors are logged', async () => {
                await expectNoGivewpErrors(admin, logEnd);
            });
        });
    }
});

// Ports Ghost Inspector: "Check V2 Form donation amount values"
test.describe('Legacy donation form editor', () => {
    test('shows the amounts the form was saved with', async ({page, admin}) => {
        await test.step('Open the v2 form in the editor', async () => {
            const {formId} = createLegacyForm({template: 'legacy', ...LEVELS_GOAL_AND_COMMENTS});

            await admin.visitAdminPage('post.php', `post=${formId}&action=edit`);
            await page.locator('a[href="#form_field_options"]').click();
        });

        await test.step('The levels show $10 and $25 with a $5 minimum', async () => {
            // Stored with six decimals, shown with the currency's two.
            await expect(page.locator('input[name="_give_donation_levels[0][_give_amount]"]')).toHaveValue('10.00');
            await expect(page.locator('input[name="_give_donation_levels[1][_give_amount]"]')).toHaveValue('25.00');
            await expect(page.locator('input[name="_give_custom_amount_range[minimum]"]')).toHaveValue('5.00');
            await expect(page.locator('input[name="_give_custom_amount_range[minimum]"]')).toBeVisible();
        });
    });
});

/*
 * A donor types their own amount over a v2 form's set $10, on the Classic template, and pays with the
 * Test Donation gateway, so it runs without gateway sandbox keys.
 */
// Ports Ghost Inspector: "Verify Custom Amount on Classic Template"
test.describe('Legacy donation form custom amount', () => {
    test.use({storageState: {cookies: [], origins: []}});

    test('takes a custom amount on the Classic template through to the receipt', async ({page}) => {
        // See docs/testing.md: a site with Test Donation turned off skips donation specs.
        test.skip(
            wp('eval', "echo (int) give_is_gateway_active('manual');") !== '1',
            'The Test Donation gateway is not enabled on this site.'
        );

        const {formId} = createLegacyForm({template: 'classic', meta: {_give_custom_amount: 'enabled'}});
        const form = await startLegacyDonation(page, 'classic', formId, 'manual');

        await test.step('Type $11 over the set $10 and donate', async () => {
            const amount = form.locator('#give-amount');
            await expect(amount).toHaveValue('10.00');
            // Without custom amounts the field is hidden and the set amount shows as text.
            await expect(amount).toBeVisible();

            await amount.fill('11');
            // The form formats the amount when the field loses focus.
            await amount.blur();
            await expect(amount).toHaveValue('11.00');

            await form.locator('#give-purchase-button').click();
        });

        await test.step('The receipt shows $11.00 for the amount and the total', async () => {
            await expect(form.locator('.give-receipt-classic')).toBeVisible({timeout: 30_000});
            await expect(form.locator('.details-row--amount dd')).toHaveText('$11.00');
            await expect(form.locator('.details-row--totalAmount dd')).toHaveText('$11.00');
        });

        await test.step('The donation is stored as $11.00', async () => {
            const donation = latestDonationToForm(formId);
            expect(donation).toMatchObject({status: 'publish', gatewayId: 'manual'});
            expect(wp('eval', `echo give()->donations->getById(${donation.id})->amount->formatToDecimal();`)).toBe(
                '11.00'
            );
        });
    });
});

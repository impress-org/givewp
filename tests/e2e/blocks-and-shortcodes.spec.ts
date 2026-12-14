import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {createDonation} from '@givewp/e2e-utils/donation';
import {createLegacyForm, LEVELS_GOAL_AND_COMMENTS} from '@givewp/e2e-utils/legacy-form';
import {debugLogEnd, expectNoGivewpErrors} from '@givewp/e2e-utils/php-errors';
import {failedCalls, restCallsAfter, watchRestCalls} from '@givewp/e2e-utils/rest';
import {wp} from '@givewp/e2e-utils/wp-cli';

/**
 * Give's blocks and shortcodes on the front end, each on a page of its own.
 *
 * Most of them render on the server from legacy code that PHPUnit reaches only in pieces, and the
 * campaign grid renders in the browser from a REST request. A page that shows the block's markup,
 * with no PHP error printed into it or logged, is what a site visitor needs from each one.
 */

type Case = {
    name: string;
    content: () => string;
    shows: string[];
    // The REST route a block that renders in the browser fetches its records from.
    rest?: string;
    fixme?: string;
    skip?: () => string | false;
};

// Visitors are not logged in, and a logged-in admin sees some of these differently.
test.use({storageState: {cookies: [], origins: []}});

// Ports Ghost Inspector: "Check Campaign Grid Block Page", "Check Campaign Grid Page", "Check Campaign Grid Shortcode Page", "Check Campaigns frontend for errors", "Check Donor Wall Block", "Check Form Grid", "Check Form Grid Shortcode", "Check Legacy Give Totals Shortcode", "Check Legacy Goal Shortcode", "Check Login Shortcode", "Check Multi-form Goal Shortcode", "AAA Check for Notices"
test.describe('Blocks and shortcodes', () => {
    let formId: number;

    test.beforeAll(async ({requestUtils}) => {
        // A campaign for the campaign grid, and a v2 form with a goal and a donation for the rest.
        await createCampaignWithForm(requestUtils);
        ({formId} = createLegacyForm({template: 'legacy', ...LEVELS_GOAL_AND_COMMENTS}));
        createDonation(formId);
    });

    const cases: Case[] = [
        {
            name: 'campaign grid block',
            content: () => '<!-- wp:givewp/campaign-grid /-->',
            shows: ['.givewp-campaign-grid'],
            rest: '/givewp/v3/campaigns',
        },
        {
            name: '[givewp_campaign_grid]',
            content: () => '[givewp_campaign_grid]',
            shows: ['.givewp-campaign-grid'],
            rest: '/givewp/v3/campaigns',
        },
        {name: 'donor wall block', content: () => '<!-- wp:give/donor-wall /-->', shows: ['.give-wrap .give-donor']},
        {name: '[give_donor_wall]', content: () => '[give_donor_wall]', shows: ['.give-wrap .give-donor']},
        {
            name: 'form grid block',
            content: () => '<!-- wp:give/donation-form-grid /-->',
            shows: ['.give-grid .give-card'],
        },
        {
            name: '[give_form_grid]',
            content: () => '[give_form_grid]',
            shows: ['.give-grid .give-card'],
            // The grid loads each v3 form for its modal, and every load logs that notice.
            fixme: 'DonationFormViewController calls ob_clean() with no buffer open and logs a PHP notice',
        },
        {
            name: '[give_totals]',
            content: () => `[give_totals ids="${formId}" total_goal="10000"]`,
            shows: ['.give-totals-shortcode-wrap .raised'],
        },
        {name: '[give_goal]', content: () => `[give_goal id="${formId}"]`, shows: ['.give-goal-progress .raised']},
        {
            name: '[give_multi_form_goal]',
            content: () => `[give_multi_form_goal ids="${formId}" goal="10000"]`,
            shows: ['.give-multi-form-goal-block__text', '.give-progress-bar-block'],
        },
        {name: '[give_login]', content: () => '[give_login]', shows: ['#give-login-form fieldset']},
        // With no donation in the session, the receipt asks the visitor to verify their email.
        {
            name: '[give_receipt]',
            content: () => '[give_receipt]',
            shows: ['#give-email-access-form'],
            skip: () =>
                wp('eval', "echo (int) give_is_setting_enabled(give_get_option('email_access'));") !== '1' &&
                'Email access is turned off on this site.',
        },
        {
            name: '[give_donor_dashboard]',
            content: () => '[give_donor_dashboard]',
            shows: ['iframe[name="give-embed-donor-profile"]'],
        },
    ];

    for (const {name, content, shows, rest, fixme, skip} of cases) {
        test(`${name} renders`, async ({page, admin, requestUtils}) => {
            test.fixme(Boolean(fixme), fixme);

            const skipReason = skip?.();
            test.skip(Boolean(skipReason), skipReason || undefined);

            const post = await test.step(`Publish a page with the ${name}`, async () => {
                return requestUtils.createPost({title: name, content: content(), status: 'publish'});
            });
            const logEnd = debugLogEnd();
            const calls = watchRestCalls(page);

            await test.step('Open the page as a visitor', async () => {
                await page.goto(post.link);
            });

            await test.step(`The ${name} shows on the page`, async () => {
                for (const selector of shows) {
                    await expect(page.locator(selector).first()).toBeVisible();
                }

                if (rest) {
                    expect(failedCalls(await restCallsAfter(calls, rest))).toEqual([]);
                }
            });

            await test.step('No Give errors are logged', async () => {
                await expectNoGivewpErrors(admin, logEnd);
            });
        });
    }

    test('a [give_form_grid] card opens its form in a modal', async ({page, requestUtils}) => {
        const post = await test.step('Publish a page with a form grid of one form', async () => {
            return requestUtils.createPost({
                title: 'Form grid',
                // Only this form, so newer forms on a developer's site cannot push its card off the first page.
                content: `[give_form_grid ids="${formId}"]`,
                status: 'publish',
            });
        });

        await test.step("Open the page and click the form's card", async () => {
            await page.goto(post.link);
            await page.locator(`#give-card-${formId}`).click();
        });

        await test.step('The form opens in a modal with its donate button', async () => {
            // The legacy template renders the form into the modal itself, with its donate button.
            const modal = page.locator('.mfp-content');
            await expect(modal.locator(`#give-form-${formId}-wrap, .give-form-wrap`).first()).toBeVisible();
            await expect(modal.locator('#give-purchase-button')).toBeVisible();
        });
    });
});

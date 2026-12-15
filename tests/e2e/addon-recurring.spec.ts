import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {donationForm, expectReceipt, fillDonorDetails, payWithTestGateway, waitForForm} from '@givewp/e2e-utils/donation-form';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {amountBlock, donate, recordedDonation, setLevels} from '@givewp/e2e-utils/donation-level';
import {editForm} from '@givewp/e2e-utils/form';
import {
    chip,
    expectListMounts,
    expectNoBrowserDialogs,
    expectStacksOnNarrowScreens,
    popover,
    visitList,
} from '@givewp/e2e-utils/list-table';
import {createStandaloneForm} from '@givewp/e2e-utils/standalone-form';
import {resetLayout} from '@givewp/e2e-utils/user';
import {isPluginActive, wp} from '@givewp/e2e-utils/wp-cli';

/**
 * The Recurring add-on, installed from its latest GitHub release by the E2E workflow.
 *
 * Like the Peer-to-Peer spec, this checks the add-on is really active and that the Subscriptions
 * screen it adds to the menu still mounts core's list table.
 * It also takes a subscription on a form with no campaign: Recurring creates subscriptions and
 * renewals through core, and core looks up the campaign on that path, so a standalone form is where
 * a lookup that returns nothing would show.
 */
const SLUG = 'give-recurring';
const SUBSCRIPTIONS = 'post_type=give_forms&page=give-subscriptions';

test.describe('Recurring add-on', () => {
    test.skip(!(process.env.E2E_ADDONS ?? '').split(/\s+/).includes(SLUG), `E2E_ADDONS does not name ${SLUG}`);

    test('is active', () => {
        expect(wp('plugin', 'get', SLUG, '--field=status')).toBe('active');
    });

    test('subscriptions admin page mounts', async ({page, admin}) => {
        await expectListMounts(page, admin, 'post_type=give_forms&page=give-subscriptions', 'Subscriptions');
    });

    test('a form with no campaign takes a monthly subscription', async ({page, admin, requestUtils}) => {
        const {formId} = await createStandaloneForm(page, admin);

        await test.step('Make the form take monthly donations only', async () => {
            // One billing period and no one-time option makes the donation recurring without a choice.
            await editForm(requestUtils, formId, (form) => {
                const amount = form.blocks
                    .flatMap((block) => block.innerBlocks ?? [])
                    .find((block) => block.name === 'givewp/donation-amount');

                Object.assign(amount.attributes, {
                    recurringEnabled: true,
                    recurringBillingPeriodOptions: ['month'],
                    recurringEnableOneTimeDonations: false,
                });
            });
        });

        await test.step('Open the form as a visitor', async () => {
            await page.context().clearCookies();
            await page.goto(`/?post_type=give_forms&p=${formId}`);
        });

        const form = donationForm(page);
        await waitForForm(form);

        await test.step('Donate $10 a month with Test Donation', async () => {
            await form.getByRole('button', {name: 'Donate now'}).click();
            await form.getByRole('button', {name: 'Continue'}).click();

            await fillDonorDetails(form);
            await form.getByRole('button', {name: 'Continue'}).click();

            await payWithTestGateway(form);
            await form.getByRole('button', {name: 'Donate now'}).click();
        });

        await expectReceipt(form, '$10.00');

        await test.step('An active subscription with no campaign is recorded', async () => {
            // The v3 donate route stores no campaign as NULL and the legacy one as 0, so read either as 0.
            const subscription = wp(
                'eval',
                `$subscription = \\Give\\Subscriptions\\Models\\Subscription::query()->where('product_id', ${formId})->get();
                echo $subscription ? $subscription->status->getValue() . ':' . (int) $subscription->campaignId : 'none';`
            );

            expect(subscription).toBe('active:0');
        });
    });

    test('a subscription records the level picked on its first donation', async ({page, requestUtils}) => {
        const formId = await test.step('Create a monthly form with $10, $25 and $50 levels', async () => {
            const {formId} = await createCampaignWithForm(requestUtils);

            await setLevels(requestUtils, formId, [{value: '10', checked: true}, {value: '25'}, {value: '50'}]);
            await editForm(requestUtils, formId, (form) => {
                Object.assign(amountBlock(form).attributes, {
                    recurringEnabled: true,
                    recurringBillingPeriodOptions: ['month'],
                    recurringEnableOneTimeDonations: false,
                });
            });

            return formId;
        });

        await test.step('Donate $25 a month as a visitor', async () => {
            await page.context().clearCookies();
            await donate(page, formId, (form) => form.getByRole('radio', {name: '$25.00'}).click());
        });

        await test.step('The first donation is recorded with the $25 level', async () => {
            expect(recordedDonation(formId)).toBe('1|25.00|USD');
        });
    });
});

/**
 * The shared list filters on Subscriptions. This needs Give Recurring active, not only named in
 * `E2E_ADDONS`, so it checks for the plugin itself and skips without it.
 */
test.describe('Subscriptions list filters @recurring', () => {
    expectNoBrowserDialogs();

    test('Status keeps Trash alone', async ({page, admin, requestUtils}) => {
        const plugins = (await requestUtils.rest({path: '/wp/v2/plugins', params: {status: 'active'}})) as Array<{
            plugin: string;
        }>;
        test.skip(
            !plugins.some((plugin) => plugin.plugin.startsWith('give-recurring/')),
            'Give Recurring is not active.'
        );

        await test.step('Open the Subscriptions list', async () => {
            await resetLayout(requestUtils, 'subscriptions');
            await visitList(page, admin, SUBSCRIPTIONS);
        });

        const first = popover(page)
            .locator('.givewp-options-filter-control__option')
            .filter({hasNotText: /^Trashed$/})
            .first()
            .getByRole('checkbox');

        await test.step('Tick a status, then Trashed, in the Status filter', async () => {
            await chip(page, 'Status').click();
            await first.check();
            await popover(page).getByRole('checkbox', {name: 'Trashed', exact: true}).check();
        });

        await test.step('Only Trashed stays ticked', async () => {
            await expect(first).not.toBeChecked();
            await expect(popover(page).getByRole('checkbox', {checked: true})).toHaveCount(1);
        });
    });
});

/**
 * The Subscriptions list on narrow screens. Like the filters above, this needs Give Recurring active.
 */
test.describe('Subscriptions blank slate on narrow screens @recurring', () => {
    expectNoBrowserDialogs();

    test('blank slate fits 782 px and 375 px with no page overflow', async ({page, admin, requestUtils}) => {
        test.skip(!isPluginActive(SLUG), 'Give Recurring is not active.');

        // A test site may have no subscriptions, and then shows a blank slate rather than cards.
        await expectStacksOnNarrowScreens(page, admin, requestUtils, {
            query: SUBSCRIPTIONS,
            key: 'subscriptions',
            hasRecords: false,
        });
    });
});

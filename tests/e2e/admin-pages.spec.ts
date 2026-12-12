import {Admin, expect, Page, test} from '@wordpress/e2e-test-utils-playwright';
import {expectListMounts, visitList} from '@givewp/e2e-utils/list-table';
import {debugLogEnd, expectNoGivewpErrors} from '@givewp/e2e-utils/php-errors';
import {restCallsAfter, watchRestCalls} from '@givewp/e2e-utils/rest';
import {isPluginActive, wp} from '@givewp/e2e-utils/wp-cli';

/**
 * Smoke coverage for the admin screens that mount a React app. These fail loudly when the build
 * output is missing, when an asset fails to enqueue, or when the v3 REST request behind a list
 * table errors - the three ways these pages break that PHPUnit cannot see.
 *
 * Assertions stay independent of the site's data so the suite passes against both a fresh CI
 * install and a developer's populated wp-env site.
 */
test.describe('GiveWP admin pages', () => {
    test('campaigns list table mounts', async ({page, admin}) => {
        await admin.visitAdminPage('edit.php', 'post_type=give_forms&page=give-campaigns');

        await expect(page.locator('#give-admin-campaigns-root')).toBeVisible();
        await expect(page.getByRole('heading', {level: 1, name: 'Campaigns'})).toBeVisible({timeout: 15_000});
    });

    test('donations list table mounts', async ({page, admin}) => {
        await admin.visitAdminPage('edit.php', 'post_type=give_forms&page=give-payment-history');

        await expect(page.locator('#give-admin-donations-root')).toBeVisible();
        await expect(page.getByRole('heading', {level: 1, name: 'Donations'})).toBeVisible({timeout: 15_000});
    });

    test('donors list table mounts', async ({page, admin}) => {
        await expectListMounts(page, admin, 'post_type=give_forms&page=give-donors', 'Donors');
    });

    test('event tickets list table mounts', async ({page, admin}) => {
        // Events is a beta feature; its screen is registered only when the feature is on.
        const isEnabled = wp('eval', 'echo (int) Give\\BetaFeatures\\Facades\\FeatureFlag::eventTickets();') === '1';
        test.skip(!isEnabled, 'The Events beta feature is off on this site');

        await expectListMounts(page, admin, 'post_type=give_forms&page=give-event-tickets', 'Events');
    });

    test('settings page renders the general tab', async ({page, admin}) => {
        await admin.visitAdminPage('edit.php', 'post_type=give_forms&page=give-settings');

        /*
         * The legacy settings API renders this select, then chosen-js hides it behind its own
         * markup, so assert it is in the DOM rather than visible.
         */
        await expect(page.locator('select#success_page')).toBeAttached();
    });
});

/*
 * Each screen is opened the way an admin opens it, then read for what PHP left behind. A React screen
 * is read only once it has its data, since a notice from the REST request behind it lands in the log
 * after the page itself has loaded.
 */
const SCREENS: {name: string; visit: (page: Page, admin: Admin) => Promise<unknown>; plugin?: string}[] = [
    {name: 'Campaigns', visit: (page, admin) => visitList(page, admin, 'post_type=give_forms&page=give-campaigns')},
    {
        name: 'Donations',
        visit: (page, admin) => visitList(page, admin, 'post_type=give_forms&page=give-payment-history'),
    },
    {name: 'Donors', visit: (page, admin) => visitList(page, admin, 'post_type=give_forms&page=give-donors')},
    {
        name: 'Subscriptions',
        plugin: 'give-recurring',
        visit: (page, admin) => visitList(page, admin, 'post_type=give_forms&page=give-subscriptions'),
    },
    {
        name: 'Settings',
        visit: (page, admin) => admin.visitAdminPage('edit.php', 'post_type=give_forms&page=give-settings'),
    },
    {
        name: 'Reports',
        visit: async (page, admin) => {
            const calls = watchRestCalls(page);
            await admin.visitAdminPage('edit.php', 'post_type=give_forms&page=give-reports');
            await restCallsAfter(calls, '/give-api/v2/reports/income?');
        },
    },
    {name: 'Tools', visit: (page, admin) => admin.visitAdminPage('edit.php', 'post_type=give_forms&page=give-tools')},
    {
        name: 'Add-ons',
        visit: (page, admin) => admin.visitAdminPage('edit.php', 'post_type=give_forms&page=give-add-ons'),
    },
];

// Ports Ghost Inspector: "AAA Check for Notices", "Check Campaign List Page"
test.describe('GiveWP admin pages raise no PHP errors', () => {
    for (const screen of SCREENS) {
        test(screen.name, async ({page, admin}) => {
            test.skip(Boolean(screen.plugin) && !isPluginActive(screen.plugin), `${screen.plugin} is not active`);

            const logEnd = debugLogEnd();

            await screen.visit(page, admin);

            await expectNoGivewpErrors(admin, logEnd);
        });
    }
});

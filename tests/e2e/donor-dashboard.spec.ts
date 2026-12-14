import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import type {Page} from '@playwright/test';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {createDonation} from '@givewp/e2e-utils/donation';
import {createDonorAccount, deleteDonorAccount, DonorAccount} from '@givewp/e2e-utils/donor';
import {skipUnlessMailIsCaught, waitForMail} from '@givewp/e2e-utils/mail';
import {failedCalls, restCallsAfter, watchRestCalls} from '@givewp/e2e-utils/rest';
import {wp} from '@givewp/e2e-utils/wp-cli';

/**
 * The donor dashboard, served on the front end at ?give-embed=donor-dashboard.
 *
 * It is the only GiveWP React app that runs outside wp-admin, and the embed template builds its
 * own document rather than calling wp_head() and wp_footer(), so what the page enqueues is
 * decided by GiveWP rather than by WordPress. That makes it the one screen where the REST client
 * can be correct and still never authenticate.
 */
test.describe('Donor dashboard', () => {
    /*
     * A rejected login is the cheapest way to prove the REST client end to end on any site: the
     * route answers 200 with the failure described in the body, so reaching the error message
     * means the request carried a valid nonce and the client read the body shape it expects.
     * Succeeding would need a donor account this suite has no way to assume.
     */
    test('front end reaches the login route', async ({page}) => {
        const calls = watchRestCalls(page);

        await test.step('Open the donor dashboard signed out', async () => {
            await page.context().clearCookies();
            await page.goto('/?give-embed=donor-dashboard');

            await expect(page.locator('#give-donor-dashboard')).toBeVisible();
        });

        /*
         * Email access and username login are separate settings and each renders its own form,
         * so the login form is the one holding a password field rather than the first one.
         */
        const loginForm = page.locator('.give-donor-dashboard__auth-modal-form').filter({
            has: page.locator('input[type="password"]'),
        });

        if ((await loginForm.count()) === 0) {
            test.skip(true, 'Donor dashboard login is disabled on this site.');
        }

        await test.step('Log in with a wrong username and password', async () => {
            await loginForm.locator('input[type="text"]').fill('not-a-donor');
            await loginForm.locator('input[type="password"]').fill('not-a-password');
            await loginForm.getByRole('button', {name: 'Log in'}).click();
        });

        await test.step('The dashboard shows a login error', async () => {
            await expect(page.locator('.give-donor-dashboard__auth-modal-error')).toBeVisible();

            /*
             * The route reports a rejected login in the body at HTTP 200, so a status here means the
             * request itself failed - a route that moved, or a nonce the embed template never supplied.
             */
            expect(failedCalls(await restCallsAfter(calls, '/give-api/v2/donor-dashboard/login'))).toEqual([]);
        });
    });
});

/*
 * The app swaps layouts at 920px wide, and the two reach the logout link differently: the desktop
 * layout shows the tab menu, the mobile one tucks it behind a hamburger toggle.
 */
const LAYOUTS = [
    {name: 'desktop', viewport: {width: 1280, height: 800}, openMenu: async (_page: Page) => {}},
    {
        name: 'mobile',
        viewport: {width: 390, height: 844},
        openMenu: async (page: Page) => page.locator('.give-donor-dashboard-mobile-menu__toggle').click(),
    },
];

test.describe('Donor dashboard logout', () => {
    // Signed in as the donor below, not as the suite's admin.
    test.use({storageState: {cookies: [], origins: []}});

    let donor: DonorAccount;

    test.beforeAll(() => {
        donor = createDonorAccount();
    });

    test.afterAll(() => {
        deleteDonorAccount(donor);
    });

    for (const layout of LAYOUTS) {
        test(`logs the donor out from the ${layout.name} layout`, async ({page}) => {
            await test.step('Log in as the donor', async () => {
                await page.setViewportSize(layout.viewport);

                await page.goto('/wp-login.php');
                await page.locator('#user_login').fill(donor.username);
                await page.locator('#user_pass').fill(donor.password);
                await Promise.all([
                    page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php')),
                    page.locator('#wp-submit').click(),
                ]);
            });

            await test.step(`Open the donor dashboard in the ${layout.name} layout`, async () => {
                await page.goto('/?give-embed=donor-dashboard');

                // The auth modal is absent before React mounts too, so the signed-in layout has to render first.
                await expect(page.locator(`.give-donor-dashboard-${layout.name}-layout`)).toBeVisible();
                await expect(page.locator('.give-donor-dashboard__auth-modal')).toHaveCount(0);
            });

            await test.step('Log out and confirm', async () => {
                await layout.openMenu(page);
                await page.locator('.give-donor-dashboard-logout').getByText('Logout').click();

                const dialog = page.getByRole('dialog', {name: 'Are you sure you want to logout?'});
                await expect(dialog).toBeVisible();

                // After the logout response the app navigates to the page URL without the embed query.
                const [logout] = await Promise.all([
                    page.waitForResponse((response) => response.url().includes('/give-api/v2/donor-dashboard/logout')),
                    page.waitForURL((url) => !url.searchParams.has('give-embed')),
                    dialog.getByRole('button', {name: 'Yes, logout'}).click(),
                ]);
                expect(logout.ok()).toBe(true);
            });

            await test.step('The dashboard asks the donor to log in again', async () => {
                // The session is gone once the dashboard asks the visitor to sign in again.
                await page.goto('/?give-embed=donor-dashboard');
                await expect(page.locator('.give-donor-dashboard__auth-modal')).toBeVisible();
            });
        });
    }
});

/**
 * Email access: a donor with no account asks for a link by email, and the link opens their dashboard.
 * It is on by default and is the only way into the dashboard for a donor who never made an account.
 */
// Ports Ghost Inspector: "03 - Test Email Access", "04 - Check Email Access email (needs repair)"
test.describe('Donor dashboard email access', () => {
    test.use({storageState: {cookies: [], origins: []}});

    test.beforeEach(() => {
        skipUnlessMailIsCaught();
        test.skip(
            wp('eval', "echo (int) give_is_setting_enabled(give_get_option('email_access'));") !== '1',
            'Email access is turned off on this site.'
        );
    });

    test('emails a donor a link that opens their dashboard', async ({page, requestUtils}) => {
        const email = await test.step('Create a donation for a new donor', async () => {
            const {formId} = await createCampaignWithForm(requestUtils);
            // The route leaves the donor's email out unless an admin asks for it.
            const {email} = await requestUtils.rest<{email: string}>({
                path: `/givewp/v3/donations/${createDonation(formId)}`,
                params: {includeSensitiveData: true},
            });

            return email;
        });

        await test.step("Ask for an access link with the donor's email", async () => {
            await page.goto('/?give-embed=donor-dashboard');

            // The email access form is the one whose field is named email; the login form's is not.
            const emailForm = page.locator('.give-donor-dashboard__auth-modal-form').filter({
                has: page.locator('input[name="email"]'),
            });
            await emailForm.locator('input[name="email"]').fill(email);
            await emailForm.getByRole('button', {name: 'Verify Email'}).click();
            await expect(emailForm.getByRole('button', {name: 'Email Sent'})).toBeVisible();
        });

        const link = await test.step('The email with the access link arrives', async () => {
            const mail = await waitForMail(/^Please confirm your email/, email);
            const link = mail.message.match(/href="([^"]*give_nl=[^"]*)"/)?.[1];
            expect(link, 'The email should carry an access link').toBeTruthy();

            return link;
        });

        await test.step('The link opens the donor dashboard signed in', async () => {
            // The link leads to the dashboard page, which embeds the dashboard app signed in as the donor.
            // The link sits in an HTML attribute, where WordPress writes an ampersand as either entity.
            await page.goto(link.replace(/&amp;|&#038;/g, '&'));

            const dashboard = page.frameLocator('iframe[name="give-embed-donor-profile"]');
            await expect(dashboard.locator('.give-donor-dashboard-desktop-layout')).toBeVisible({timeout: 15_000});
            await expect(dashboard.locator('.give-donor-dashboard__auth-modal')).toHaveCount(0);
        });
    });
});

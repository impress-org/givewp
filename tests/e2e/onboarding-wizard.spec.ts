import {expect, Page, test} from '@wordpress/e2e-test-utils-playwright';
import {saveOptions} from '@givewp/e2e-utils/wp-cli';

/**
 * The onboarding wizard a new site is sent to after activation.
 *
 * It is a React app on a page of its own that WordPress never renders, and each step saves through
 * the onboarding REST routes as the admin leaves it. Global setup spends the activation redirect so
 * it never lands in another spec, which leaves the wizard reachable only by its URL.
 */

// Ports Ghost Inspector: "New Onboarding Wizard Test"
test.describe('Onboarding wizard', () => {
    let restoreOptions: () => void = () => undefined;

    test.beforeEach(() => {
        // The wizard writes the admin's answers into the site's settings; put them back afterwards.
        restoreOptions = saveOptions('give_settings', 'give_onboarding');
    });

    test.afterEach(() => {
        restoreOptions();
    });

    test('walks every step and hands the admin to setup', async ({page, admin}) => {
        // Leaving the newsletter box ticked would subscribe the admin from a test run.
        await page.route('https://connect.givewp.com/**', (route) => route.abort());

        await admin.visitAdminPage('index.php', 'page=give-onboarding-wizard');

        await expect(page.getByRole('heading', {name: 'Welcome To GiveWP'})).toBeVisible({timeout: 15_000});

        // Starting makes the form the Preview step shows.
        await Promise.all([
            onboardingResponse(page, '/onboarding/form'),
            page.getByRole('button', {name: 'Start Setup'}).click(),
        ]);

        await expect(page.getByRole('heading', {name: /Tell us about your cause/})).toBeVisible();
        await page.getByLabel('Help us enhance your product experience').uncheck();
        await Promise.all([
            onboardingResponse(page, '/onboarding/settings/usage_tracking'),
            continueButton(page).click(),
        ]);

        await expect(page.getByRole('heading', {name: /Where are you fundraising/})).toBeVisible();
        for (const field of ['country-select', 'state-select', 'currency-select']) {
            await expect(page.locator(`[data-givewp-test="${field}"]`)).toBeVisible();
        }
        await continueButton(page).click();

        await expect(page.getByRole('heading', {name: 'What do you need in your first donation form?'})).toBeVisible();
        await expect(page.locator('.give-obw-card-input')).toBeVisible();
        await continueButton(page).click();

        await expect(page.getByRole('heading', {name: /Check out your first donation form/})).toBeVisible();
        // A hidden iframe loads the form and hands its markup to this one, which shows once it has it.
        await expect(page.locator('#donationFormPreview')).toBeVisible({timeout: 15_000});
        await page.getByLabel('Maximize your fundraising success').uncheck();
        await continueButton(page).click();

        await expect(page.getByRole('heading', {name: 'What else do you need to support your cause?'})).toBeVisible();
        await expect(page.locator('.give-obw-card-input')).toBeVisible();
        await continueButton(page).click();

        // The last step hands over to the setup page, or to the forms list when setup is turned off.
        await page.waitForURL(/page=give-(setup|forms)/);
    });
});

function continueButton(page: Page) {
    return page.locator('.give-obw-footer').getByRole('button', {name: 'Continue'});
}

async function onboardingResponse(page: Page, route: string): Promise<void> {
    const response = await page.waitForResponse((response) => response.url().includes(route));

    expect(response.ok(), `${route} should succeed`).toBe(true);
}

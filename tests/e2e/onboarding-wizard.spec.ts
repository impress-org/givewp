import {expect, Page, test} from '@wordpress/e2e-test-utils-playwright';
import {saveOptions, wp} from '@givewp/e2e-utils/wp-cli';

/**
 * The onboarding wizard a new site is sent to after activation.
 *
 * It is a React app on a page of its own that WordPress never renders, and each step saves through
 * the onboarding REST routes as the admin leaves it. Global setup spends the activation redirect so
 * it never lands in another spec, which leaves the wizard reachable only by its URL.
 */

// Ports Ghost Inspector: "New Onboarding Wizard Test"
test.describe('Onboarding wizard', () => {
    let cleanUp: () => void = () => undefined;

    test.beforeEach(() => {
        /*
         * The wizard sets up its own campaign, form and page the first time, and rewrites that form
         * every time after. A site that already has one would keep the rewrite, so only a site without
         * one runs this, and gets the campaign deleted again afterwards.
         */
        test.skip(
            onboardingFormId() !== 0,
            'This site already has an onboarding form, which the wizard would rewrite.'
        );

        // The wizard writes the admin's answers into the site's settings; put them back afterwards.
        const restoreOptions = saveOptions('give_settings', 'give_onboarding');

        cleanUp = () => {
            try {
                // Before the options are restored, which takes away the form id this reads.
                deleteOnboardingCampaign();
            } finally {
                restoreOptions();
            }
        };
    });

    test.afterEach(() => {
        cleanUp();
        cleanUp = () => undefined;
    });

    test('walks every step and hands the admin to setup', async ({page, admin}) => {
        // Leaving the newsletter box ticked would subscribe the admin from a test run.
        await page.route('https://connect.givewp.com/**', (route) => route.abort());

        await test.step('Open the wizard and start setup', async () => {
            await admin.visitAdminPage('index.php', 'page=give-onboarding-wizard');

            await expect(page.getByRole('heading', {name: 'Welcome To GiveWP'})).toBeVisible({timeout: 15_000});

            // Starting makes the form the Preview step shows.
            await Promise.all([
                onboardingResponse(page, '/onboarding/form'),
                page.getByRole('button', {name: 'Start Setup'}).click(),
            ]);
        });

        await test.step('Tell us about your cause', async () => {
            await expect(page.getByRole('heading', {name: /Tell us about your cause/})).toBeVisible();
            await page.getByLabel('Help us enhance your product experience').uncheck();
            await Promise.all([
                onboardingResponse(page, '/onboarding/settings/usage_tracking'),
                continueButton(page).click(),
            ]);
        });

        await test.step('Choose where you are fundraising', async () => {
            await expect(page.getByRole('heading', {name: /Where are you fundraising/})).toBeVisible();
            for (const field of ['country-select', 'state-select', 'currency-select']) {
                await expect(page.locator(`[data-givewp-test="${field}"]`)).toBeVisible();
            }
            await continueButton(page).click();
        });

        await test.step('Choose what the first form needs', async () => {
            await expect(
                page.getByRole('heading', {name: 'What do you need in your first donation form?'})
            ).toBeVisible();
            await expect(page.locator('.give-obw-card-input')).toBeVisible();
            await continueButton(page).click();
        });

        await test.step('Preview the first donation form', async () => {
            await expect(page.getByRole('heading', {name: /Check out your first donation form/})).toBeVisible();
            // A hidden iframe loads the form and hands its markup to this one, which shows once it has it.
            await expect(page.locator('#donationFormPreview')).toBeVisible({timeout: 15_000});
            await page.getByLabel('Maximize your fundraising success').uncheck();
            await continueButton(page).click();
        });

        await test.step('Finish the wizard and land on setup', async () => {
            await expect(
                page.getByRole('heading', {name: 'What else do you need to support your cause?'})
            ).toBeVisible();
            await expect(page.locator('.give-obw-card-input')).toBeVisible();
            await continueButton(page).click();

            // The last step hands over to the setup page, or to the forms list when setup is turned off.
            await page.waitForURL(/page=give-(setup|forms)/);
        });
    });
});

function continueButton(page: Page) {
    return page.locator('.give-obw-footer').getByRole('button', {name: 'Continue'});
}

async function onboardingResponse(page: Page, route: string): Promise<void> {
    const response = await page.waitForResponse((response) => response.url().includes(route));

    expect(response.ok(), `${route} should succeed`).toBe(true);
}

// The PHP that reads the onboarding form id the way the wizard does: unset, deleted or trashed is none.
const ONBOARDING_FORM_ID = `$id = (int) (((array) get_option('give_onboarding', []))['form_id'] ?? 0);
    $status = $id ? get_post_status($id) : false;
    $id = $status && $status !== 'trash' ? $id : 0;`;

function onboardingFormId(): number {
    return Number(wp('eval', `${ONBOARDING_FORM_ID} echo $id;`));
}

/**
 * Deletes the campaign the wizard set up, with its forms and page.
 */
function deleteOnboardingCampaign(): void {
    wp(
        'eval',
        `${ONBOARDING_FORM_ID}
        $campaign = $id ? Give\\Campaigns\\Models\\Campaign::findByFormId($id) : null;
        if ($campaign) {
            // Campaign::forms() returns the read-only v2 model, which cannot delete; the v3 one can.
            foreach ($campaign->forms()->getAll() ?: [] as $form) {
                $donationForm = Give\\DonationForms\\Models\\DonationForm::find($form->id);
                $donationForm ? $donationForm->delete() : wp_delete_post($form->id, true);
            }
            Give\\Framework\\Database\\DB::table('give_campaign_forms')->where('campaign_id', $campaign->id)->delete();
            if ($campaign->pageId) {
                wp_delete_post($campaign->pageId, true);
            }
            $campaign->delete();
        }`
    );
}

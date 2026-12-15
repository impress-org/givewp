import {expect, Page, test} from '@wordpress/e2e-test-utils-playwright';
import {chooseOption} from '@givewp/e2e-utils/async-select';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {createDonation} from '@givewp/e2e-utils/donation';
import {rowById, visitList} from '@givewp/e2e-utils/list-table';
import {debugLogEnd, expectNoGivewpErrors} from '@givewp/e2e-utils/php-errors';
import {failedCalls, watchRestCalls} from '@givewp/e2e-utils/rest';
import {createStandaloneForm} from '@givewp/e2e-utils/standalone-form';

/**
 * A donation's details page: the Records tab that moves it to another form, and the Overview tab
 * that says which campaign it belongs to.
 *
 * What the update does to the donation and its revenue is covered by PHPUnit. What is not is whether
 * the two pickers offer the right choices, whether Save reaches the donation route with what was
 * picked, and whether the page shows the result after a reload.
 */
test.describe('Donation details', () => {
    test('moves a donation from a campaign form to a standalone form', async ({page, admin, requestUtils}) => {
        const campaign = await createCampaignWithForm(requestUtils);
        const {title} = await createStandaloneForm(page, admin);
        const donation = createDonation(campaign.formId);

        const calls = watchRestCalls(page);
        await test.step("Open the donation's Records tab", async () => {
            await visitDonation(page, admin, donation, 'records');

            await expect(page.getByText(campaign.title, {exact: true}).first()).toBeVisible();
        });

        await test.step('Move the donation to the standalone form', async () => {
            // Choosing "No campaign" narrows the forms on offer to the ones with no campaign.
            await chooseOption(page, page.getByRole('combobox', {name: 'Select a campaign'}), 'No campaign');
            await chooseOption(page, page.getByRole('combobox', {name: 'Select a form'}), title);

            const saved = page.waitForResponse(
                (response) => /givewp\/v3\/donations\/\d+/.test(response.url()) && response.request().method() !== 'GET'
            );
            await page.getByRole('button', {name: 'Save changes'}).click();
            expect((await saved).ok(), 'Saving the donation should succeed').toBe(true);
        });

        await test.step('After a reload the donation shows the standalone form', async () => {
            // After a reload the page is reading what was stored, not what the pickers still hold.
            await page.reload();
            await expect(page.getByRole('button', {name: 'Save changes'})).toBeVisible();
            await expect(page.getByText(title, {exact: true}).first()).toBeVisible();
            await expect(page.getByText(campaign.title, {exact: true})).toHaveCount(0);
        });

        expect(failedCalls(calls)).toEqual([]);
    });

    test('says "No campaign" on the overview of a donation to a standalone form', async ({page, admin}) => {
        const {formId} = await createStandaloneForm(page, admin);
        const donation = createDonation(formId);

        await test.step("Open the donation's Overview tab", async () => {
            await visitDonation(page, admin, donation, 'overview');
        });

        await test.step('The campaign reads "No campaign"', async () => {
            await expect(page.getByText('Campaign name')).toBeVisible();
            await expect(page.getByText('No campaign', {exact: true})).toBeVisible();
        });
    });

    // Ports Ghost Inspector: "Check individual donation for errors"
    test('opens from the donations list, and its Records tab shows every section', async ({
        page,
        admin,
        requestUtils,
    }) => {
        const {formId, title} = await createCampaignWithForm(requestUtils);
        const donation = createDonation(formId);
        const calls = watchRestCalls(page);
        const logEnd = debugLogEnd();

        await test.step('Open the donation from the Donations list', async () => {
            // createDonation() makes a test donation, which the list shows only in test mode.
            await visitList(page, admin, 'post_type=give_forms&page=give-payment-history&give-test-mode=1');
            await rowById(page, donation).locator(`a[href*="id=${donation}"]`).first().click();
        });

        await test.step('The Overview tab shows the donation', async () => {
            await expect(page).toHaveURL(new RegExp(`page=give-payment-history&id=${donation}`));
            await expect(page.getByRole('tab', {name: 'Overview'})).toHaveAttribute('aria-selected', 'true');
            await expect(page.getByRole('heading', {name: title})).toBeVisible({timeout: 15_000});
        });

        await test.step('The Records tab shows every section', async () => {
            await page.getByRole('tab', {name: 'Records'}).click();

            for (const section of ['Donation details', 'Associated donor', 'Billing details']) {
                await expect(page.getByRole('heading', {name: section, exact: true})).toBeVisible();
            }
        });

        await test.step('The Additional Info tab shows the custom form fields', async () => {
            await page.getByRole('tab', {name: 'Additional Info'}).click();
            await expect(page.getByRole('heading', {name: 'Custom form fields', exact: true})).toBeVisible();
        });

        expect(failedCalls(calls)).toEqual([]);
        await expectNoGivewpErrors(admin, logEnd);
    });
});

async function visitDonation(page: Page, admin, id: number, tab: 'overview' | 'records'): Promise<void> {
    await admin.visitAdminPage('edit.php', `post_type=give_forms&page=give-payment-history&id=${id}&tab=${tab}`);
    await expect(page.getByRole('button', {name: 'Save changes'})).toBeVisible({timeout: 15_000});
}

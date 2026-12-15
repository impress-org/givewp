import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {createDonation} from '@givewp/e2e-utils/donation';
import {rowWithText, visitList} from '@givewp/e2e-utils/list-table';
import {debugLogEnd, expectNoGivewpErrors} from '@givewp/e2e-utils/php-errors';
import {failedCalls, watchRestCalls} from '@givewp/e2e-utils/rest';
import {createDonorWithRenewal} from '@givewp/e2e-utils/subscription';

/**
 * A donor's details page: the Recent Transactions panel on the Overview tab.
 *
 * The panel asks the donations route for the donor's five latest donations and labels each one
 * from a map in the React component. core-data drops a page that holds fewer rows than `per_page`
 * when the route's total says there are more, so a total that counts other donors' donations
 * leaves the panel empty with every request succeeding. The total is covered by PHPUnit. What is
 * not is whether the panel shows the rows, and what it calls a renewal.
 */
test.describe('Donor details', () => {
    test('lists a renewal as Completed in Recent Transactions', async ({page, admin, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);
        const donorId = createDonorWithRenewal(formId);

        // Another donor's donation, so the site holds more donations than this donor has.
        createDonation(formId);

        await test.step("Open the donor's Overview tab", async () => {
            await admin.visitAdminPage('edit.php', `post_type=give_forms&page=give-donors&view=overview&id=${donorId}`);
        });

        await test.step('Recent Transactions lists the renewal as Completed', async () => {
            const heading = page.getByRole('heading', {name: 'Recent Transactions'});
            await expect(heading).toBeVisible({timeout: 15_000});

            // The build hashes the panel's class names, so its rows are found from the heading.
            const transactions = heading.locator('xpath=ancestor::header/following-sibling::div[1]');

            // The first donation and the renewal.
            await expect(transactions.getByText('Completed', {exact: true})).toHaveCount(2);
            await expect(transactions.getByText('Pending', {exact: true})).toHaveCount(0);
        });
    });

    // Ports Ghost Inspector: "Check donor profile for errors"
    test('opens from the donors list, and its Profile tab shows every section', async ({page, admin, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);
        // The route leaves the donor's email out unless an admin asks for it.
        const {donorId, email} = await requestUtils.rest<{donorId: number; email: string}>({
            path: `/givewp/v3/donations/${createDonation(formId)}`,
            params: {includeSensitiveData: true},
        });
        const calls = watchRestCalls(page);
        const logEnd = debugLogEnd();

        await test.step('Open the donor from the Donors list', async () => {
            await visitList(page, admin, 'post_type=give_forms&page=give-donors');
            // The donors list has no ID column, so the row is found by the donor's address.
            await rowWithText(page, email).locator(`a[href*="id=${donorId}"]`).first().click();
        });

        await test.step('The Overview tab shows Recent Transactions', async () => {
            await expect(page).toHaveURL(new RegExp(`page=give-donors&id=${donorId}`));
            await expect(page.getByRole('tab', {name: 'Overview'})).toHaveAttribute('aria-selected', 'true');
            await expect(page.getByRole('heading', {name: 'Recent Transactions'})).toBeVisible({timeout: 15_000});
        });

        await test.step('The Profile tab shows every section', async () => {
            await page.getByRole('tab', {name: 'Profile'}).click();

            for (const section of ['Personal Details', 'Email Address', 'Address']) {
                await expect(page.getByRole('heading', {name: section, exact: true})).toBeVisible();
            }
            await expect(page.locator('#givewp-donor-upload-avatar')).toBeAttached();
        });

        expect(failedCalls(calls)).toEqual([]);
        await expectNoGivewpErrors(admin, logEnd);
    });
});

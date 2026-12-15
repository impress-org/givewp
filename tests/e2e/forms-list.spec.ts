import {expect, Locator, Page, test} from '@wordpress/e2e-test-utils-playwright';
import {chooseOption, openOptions, scrollMenuToEnd} from '@givewp/e2e-utils/async-select';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {createStandaloneForm} from '@givewp/e2e-utils/standalone-form';
import {
    expectLastColumnReachable,
    expectListMounts,
    expectNoBrowserDialogs,
    expectStacksOnNarrowScreens,
    listRows,
    listTable,
    rowById,
    rowWithText,
    runRowAction,
    visitList,
} from '@givewp/e2e-utils/list-table';
import {isLayoutWrite, resetLayout} from '@givewp/e2e-utils/user';

/**
 * Moving a form between campaigns, from the Forms list and from a campaign's Forms tab.
 *
 * `CampaignRepository` and the associate and detach routes are covered by PHPUnit; what is not is
 * whether the row menu action opens the modal, whether the picker reaches the route with the form and
 * campaign the admin chose, and whether the list shows the result. Every fixture is made inside the
 * test: a standalone form through the Add form button and campaigns over REST, so a run means the
 * same thing on a fresh install and on a developer site.
 */
const FORMS_LIST = 'post_type=give_forms&page=give-forms';

test.describe('Forms list', () => {
    test('renders through the list engine without errors', async ({page, admin}) => {
        await expectListMounts(page, admin, FORMS_LIST, 'Donation Forms');
    });

    test('assigns a form with no campaign to a campaign, then moves it to another', async ({
        page,
        admin,
        requestUtils,
    }) => {
        const first = await createCampaignWithForm(requestUtils);
        const second = await createCampaignWithForm(requestUtils);
        const {title} = await createStandaloneForm(page, admin);

        const row = await test.step('Open the Forms list', async () => {
            await admin.visitAdminPage('edit.php', FORMS_LIST);

            const row = formRow(page, title);
            await expect(row).toContainText('No campaign');

            return row;
        });

        await test.step('Assign the form to the first campaign', async () => {
            const assign = await openCampaignDialog(page, row, 'Assign campaign');
            await chooseOption(page, assign.getByRole('combobox', {name: 'Campaign'}), first.title);
            await assign.getByRole('button', {name: 'Assign campaign'}).click();

            await expect(assign.getByRole('status')).toContainText(`${title} now belongs to ${first.title}`);
            await assign.getByRole('button', {name: 'Done'}).click();
            await expect(row).toContainText(first.title);
        });

        await test.step('Move the form to the second campaign', async () => {
            const move = await openCampaignDialog(page, row, 'Change campaign');
            await expect(move).toContainText(`Current campaign${first.title}`);
            await chooseOption(page, move.getByRole('combobox', {name: 'Move to'}), second.title);
            await move.getByRole('button', {name: 'Move form'}).click();

            // The old campaign keeps what the form raised before the move, and the message says so.
            await expect(move.getByRole('status')).toContainText(`now belongs to ${second.title}`);
            await expect(move.getByRole('status')).toContainText(`past donations stay with ${first.title}`);
            await move.getByRole('button', {name: 'Done'}).click();

            await expect(row).toContainText(second.title);
            await expect(row).not.toContainText(first.title);
        });
    });

    test('removes a form from its campaign and leaves it standalone', async ({page, admin, requestUtils}) => {
        const campaign = await createCampaignWithForm(requestUtils);
        const {formId, title} = await createStandaloneForm(page, admin);

        await test.step('Add the form to the campaign', async () => {
            await requestUtils.rest({
                method: 'POST',
                path: '/givewp/v3/associate-forms-with-campaign',
                data: {campaignId: campaign.campaignId, formIDs: [formId]},
            });
        });

        const row = await test.step('Open the Forms list', async () => {
            await admin.visitAdminPage('edit.php', FORMS_LIST);

            const row = formRow(page, title);
            await expect(row).toContainText(campaign.title);

            return row;
        });

        await test.step('Remove the form from its campaign', async () => {
            const dialog = await openCampaignDialog(page, row, 'Change campaign');
            await dialog.getByRole('button', {name: 'Remove from campaign'}).click();

            // Removing is a confirmation step of its own, so a stray click does not detach a form.
            await expect(dialog).toContainText(`Remove ${title} from ${campaign.title}?`);
            await dialog.getByRole('button', {name: 'Remove from campaign'}).click();

            await expect(dialog.getByRole('status')).toContainText(`${title} is no longer part of ${campaign.title}`);
            await dialog.getByRole('button', {name: 'Done'}).click();

            await expect(row).toContainText('No campaign');
        });

        await test.step('The row menu offers Assign campaign again', async () => {
            // A standalone form is offered "Assign campaign" again, in the row's menu.
            await row.getByRole('button', {name: 'Actions', exact: true}).click();
            await expect(page.getByRole('menuitem', {name: 'Assign campaign'})).toBeVisible();
            await page.keyboard.press('Escape');
        });
    });

    test("will not move a campaign's default form", async ({page, admin, requestUtils}) => {
        const campaign = await createCampaignWithForm(requestUtils);
        const other = await createCampaignWithForm(requestUtils);

        const {row, dialog} = await test.step("Open Change campaign on the campaign's default form", async () => {
            await admin.visitAdminPage('edit.php', FORMS_LIST);

            // A campaign's default form is named for the campaign, so its row is the one with that title.
            const row = formRow(page, campaign.title);
            const dialog = await openCampaignDialog(page, row, 'Change campaign');

            return {row, dialog};
        });

        await test.step('The dialog offers no Remove from campaign button', async () => {
            // A default form cannot be removed either, only moved, and moving it is what is refused.
            await expect(dialog.getByRole('button', {name: 'Remove from campaign'})).toHaveCount(0);
        });

        await test.step('Moving the default form is refused', async () => {
            await chooseOption(page, dialog.getByRole('combobox', {name: 'Move to'}), other.title);
            await dialog.getByRole('button', {name: 'Move form'}).click();

            await expect(dialog).toContainText(`default form for the campaign "${campaign.title}"`);
            await expect(dialog).toContainText('Choose a new default form for that campaign first');
        });

        await test.step('Cancel leaves the form in its campaign', async () => {
            await dialog.getByRole('button', {name: 'Cancel'}).click();
            await expect(row).not.toContainText(other.title);
        });
    });

    test('offers neither an archived campaign nor the one the form is already in', async ({
        page,
        admin,
        requestUtils,
    }) => {
        const current = await createCampaignWithForm(requestUtils);
        const archived = await createCampaignWithForm(requestUtils);
        const open = await createCampaignWithForm(requestUtils);

        await test.step('Archive one campaign', async () => {
            await requestUtils.rest({
                method: 'PATCH',
                path: `/givewp/v3/campaigns/${archived.campaignId}`,
                data: {status: 'archived'},
            });
        });

        const {dialog, picker} = await test.step('Open Change campaign on the form', async () => {
            await admin.visitAdminPage('edit.php', FORMS_LIST);

            const dialog = await openCampaignDialog(page, formRow(page, current.title), 'Change campaign');
            const picker = dialog.getByRole('combobox', {name: 'Move to'});

            return {dialog, picker};
        });

        await test.step('The picker offers the open campaign', async () => {
            // The open campaign is offered, which is what makes the two empty searches below mean something. The
            // text is looked for among the menu's options: its own default form's row is on the page behind the dialog.
            await picker.fill(open.title);
            await expect(openOptions(page).filter({hasText: open.title})).toBeVisible();
        });

        await test.step('The picker offers neither the archived nor the current campaign', async () => {
            await picker.fill(archived.title);
            await expect(dialog.getByText('No options')).toBeVisible();

            await picker.fill(current.title);
            await expect(dialog.getByText('No options')).toBeVisible();
        });
    });

    test('loads the next page of campaigns into the picker as its menu scrolls', async ({
        page,
        admin,
        requestUtils,
    }) => {
        const prefix = `Paging campaign ${Date.now()}`;

        await test.step('Create 32 campaigns with the same prefix', async () => {
            // More than a page of campaigns share the prefix, so searching for it fills the first page.
            for (let i = 1; i <= 32; i++) {
                await requestUtils.rest({
                    method: 'POST',
                    path: '/givewp/v3/campaigns',
                    data: {title: `${prefix} ${String(i).padStart(2, '0')}`, goal: 1000, goalType: 'amount'},
                });
            }
        });

        // The form is moved out of a campaign on the first page, so the menu opens one short of a full page.
        const [current] = await requestUtils.rest<{title: string}[]>({
            path: '/givewp/v3/campaigns',
            params: {status: 'active,draft', search: prefix, per_page: 30, page: 1},
        });

        await test.step('Search the campaign picker for the prefix', async () => {
            await admin.visitAdminPage('edit.php', `${FORMS_LIST}&search=${encodeURIComponent(current.title)}`);

            const dialog = await openCampaignDialog(page, formRow(page, current.title), 'Change campaign');
            await dialog.getByRole('combobox', {name: 'Move to'}).fill(prefix);
        });

        await test.step('The picker lists the first page of campaigns', async () => {
            await expect(openOptions(page)).toHaveCount(29);
        });

        await test.step('Scrolling the menu loads the rest of the campaigns', async () => {
            await expect
                .poll(
                    async () => {
                        await scrollMenuToEnd(page);

                        return openOptions(page).count();
                    },
                    {message: 'Scrolling the menu to its end should load the rest of the campaigns'}
                )
                .toBe(31);
        });
    });

    test("moves a form from a campaign's Forms tab", async ({page, admin, requestUtils}) => {
        const from = await createCampaignWithForm(requestUtils);
        const to = await createCampaignWithForm(requestUtils);
        const {formId, title} = await createStandaloneForm(page, admin);

        await test.step('Add the form to the first campaign', async () => {
            await requestUtils.rest({
                method: 'POST',
                path: '/givewp/v3/associate-forms-with-campaign',
                data: {campaignId: from.campaignId, formIDs: [formId]},
            });
        });

        const row = await test.step("Open the campaign's Forms tab", async () => {
            await admin.visitAdminPage(
                'edit.php',
                `post_type=give_forms&page=give-campaigns&id=${from.campaignId}&tab=forms`
            );

            const row = formRow(page, title);
            await expect(row).toBeVisible();

            return row;
        });

        await test.step('Move the form to the other campaign', async () => {
            const dialog = await openCampaignDialog(page, row, 'Change campaign');
            await chooseOption(page, dialog.getByRole('combobox', {name: 'Move to'}), to.title);
            await dialog.getByRole('button', {name: 'Move form'}).click();

            await expect(dialog.getByRole('status')).toContainText(`now belongs to ${to.title}`);
            await dialog.getByRole('button', {name: 'Done'}).click();
        });

        await test.step('The form leaves the tab', async () => {
            // The form is no longer one of this campaign's, so its row leaves the tab.
            await expect(row).toHaveCount(0);
        });
    });
});

/**
 * The campaign Forms tab is the Forms list embedded in another page. It remembers its layout under
 * its own screen key, starts with the Campaign column hidden (every form there is the campaign's),
 * and never reads or writes the address, which belongs to the details page (`page`, `id`, `tab`).
 */
test.describe('Campaign Forms tab', () => {
    test.beforeEach(async ({requestUtils}) => {
        await resetLayout(requestUtils, 'campaign-forms');
    });

    test.afterEach(async ({requestUtils}) => {
        await resetLayout(requestUtils, 'campaign-forms');
    });

    test('marks the default form right after its name', async ({page, admin, requestUtils}) => {
        const campaign = await createCampaignWithForm(requestUtils);

        await test.step("Open the campaign's Forms tab at 1440 px", async () => {
            await page.setViewportSize({width: 1440, height: 900});
            await admin.visitAdminPage(
                'edit.php',
                `post_type=give_forms&page=give-campaigns&id=${campaign.campaignId}&tab=forms`
            );
        });

        await test.step('The Default tag sits on the title line', async () => {
            // The tag flows on the title line rather than on a line of its own.
            const row = rowById(page, campaign.formId);
            const title = row.locator('.interweave').first();
            const tag = row.locator('.givewp-default-form-pill');
            await expect(tag).toHaveText('Default');
            const titleBox = (await title.boundingBox())!;
            const tagBox = (await tag.boundingBox())!;
            expect(tagBox.y).toBeLessThan(titleBox.y + titleBox.height);
        });
    });

    test('hides the Campaign column by default and leaves the address untouched', async ({
        page,
        admin,
        requestUtils,
    }) => {
        const campaign = await createCampaignWithForm(requestUtils);
        const query = `post_type=give_forms&page=give-campaigns&id=${campaign.campaignId}&tab=forms`;

        const address = await test.step("Open the campaign's Forms tab", async () => {
            await admin.visitAdminPage('edit.php', query);
            await expect(listRows(page).first()).toBeVisible({timeout: 15_000});
            const address = page.url();

            return address;
        });

        await test.step('The Campaign column is hidden', async () => {
            await expect(page.locator('.dataviews-view-table thead th', {hasText: /^Campaign$/})).toHaveCount(0);
        });

        await test.step('Change the page size to 10', async () => {
            // A page size change is stored as the tab's layout, not as the standalone Forms list's.
            const stored = page.waitForResponse(
                (response) =>
                    response.url().includes('list-table-layouts/campaign-forms') && isLayoutWrite(response.request())
            );
            await listTable(page).getByRole('button', {name: 'View options', exact: true}).click();
            await page.getByRole('radio', {name: '10', exact: true}).click();
            await page.keyboard.press('Escape');
            expect((await stored).ok()).toBe(true);
        });

        await test.step('The address is unchanged', async () => {
            expect(page.url()).toBe(address);
            const params = new URL(page.url()).searchParams;
            expect(params.get('page')).toBe('give-campaigns');
            expect(params.get('id')).toBe(String(campaign.campaignId));
            expect(params.get('tab')).toBe('forms');
            expect(Array.from(params.keys()).filter((key) => key.startsWith('give-'))).toEqual([]);
        });
    });
});

test.describe('Forms list on wide and narrow screens', () => {
    expectNoBrowserDialogs();

    test('the last column is reachable at 1024 px', async ({page, admin, requestUtils}) => {
        await resetLayout(requestUtils, 'donation-forms');
        await createCampaignWithForm(requestUtils);

        await test.step('The last column can be reached at 1024 px', async () => {
            await expectLastColumnReachable(page, admin, FORMS_LIST);
        });
    });

    test('stacks as cards at 782 px and 375 px, with no page overflow', async ({page, admin, requestUtils}) => {
        await createCampaignWithForm(requestUtils);

        await test.step('The list stacks as cards at 782 px and 375 px', async () => {
            await expectStacksOnNarrowScreens(page, admin, requestUtils, {
                query: FORMS_LIST,
                key: 'donation-forms',
                hasRecords: true,
            });
        });
    });

    test('at 1440 px: campaign name on one line, no "Default" tag on the full list', async ({
        page,
        admin,
        requestUtils,
    }) => {
        await resetLayout(requestUtils, 'donation-forms');

        const longName = `E2E campaign with a long name ${Date.now()}`.padEnd(40, 'x').slice(0, 40);
        const named = await test.step('Open the Forms list at 1440 px with a long campaign name', async () => {
            const named = await createCampaignWithForm(requestUtils, {title: longName});
            await page.setViewportSize({width: 1440, height: 900});
            await visitList(page, admin, FORMS_LIST);

            return named;
        });

        await test.step('The campaign name is cut to one line', async () => {
            // The campaign name is cut to one line, with the full name in the title.
            const name = rowById(page, named.formId).locator('.givewp-truncated-text');
            await expect(name).toBeVisible();
            const {lines, cut} = await name.evaluate((element) => {
                const lineHeight = parseFloat(getComputedStyle(element).lineHeight);

                return {
                    lines: Math.round(element.getBoundingClientRect().height / lineHeight),
                    cut: element.scrollWidth > element.clientWidth || element.scrollHeight > element.clientHeight,
                };
            });
            expect(lines).toBe(1);
            expect(cut).toBe(true);
            await expect(name).toHaveAttribute('title', longName);
        });

        await test.step('The full list shows no Default tag', async () => {
            // "Default" is the default form of one campaign, so the full list does not mark it.
            await expect(rowById(page, named.formId).locator('.interweave').first()).toBeVisible();
            await expect(rowById(page, named.formId).locator('.givewp-default-form-pill')).toHaveCount(0);
        });
    });
});

/**
 * The list row for the form called `title`.
 */
function formRow(page: Page, title: string): Locator {
    return rowWithText(page, title);
}

/**
 * Opens the modal behind a row's campaign action - "Assign campaign" on a form with no campaign,
 * "Change campaign" on one with a campaign - from the row's menu, and returns it.
 */
async function openCampaignDialog(page: Page, row: Locator, action: string): Promise<Locator> {
    await runRowAction(page, row, action);

    const dialog = page.getByRole('dialog', {name: action});
    await expect(dialog).toBeVisible();

    return dialog;
}

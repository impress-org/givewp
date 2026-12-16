import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {donationForm, expectReceipt, fillDonorDetails, payWithTestGateway, waitForForm} from '@givewp/e2e-utils/donation-form';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {createDonation} from '@givewp/e2e-utils/donation';
import {editForm} from '@givewp/e2e-utils/form';
import {
    chip,
    expectCell,
    expectListMounts,
    expectNoBrowserDialogs,
    expectStacksOnNarrowScreens,
    filterBar,
    listRows,
    listTable,
    MONEY,
    nextListRequest,
    popover,
    rowById,
    selectionBar,
    visitList,
} from '@givewp/e2e-utils/list-table';
import {resetLayout, signedInAdminId} from '@givewp/e2e-utils/user';
import {saveUserMeta, wp} from '@givewp/e2e-utils/wp-cli';

const CAMPAIGNS = 'post_type=give_forms&page=give-campaigns';
const CAMPAIGNS_REQUEST = /givewp\/v3\/campaigns\/list-table\?/;
const FORMS_REQUEST = /give-api\/v2\/admin\/forms\?/;

/**
 * Creating a campaign, through the wizard a fundraiser actually uses.
 *
 * A campaign is where a v3 donation form comes from - `CreateDefaultCampaignForm` runs on
 * `givewp_campaign_created` - so the wizard is the first half of every donation the plugin takes.
 * The REST route behind it is covered by PHPUnit; what is not is whether the two-step modal reaches
 * that route with what the fundraiser typed, and whether the form it produces can take money.
 */
test.describe('Campaigns', () => {
    test('the list renders through the list engine without errors', async ({page, admin}) => {
        await expectListMounts(page, admin, 'post_type=give_forms&page=give-campaigns', 'Campaigns');
    });

    test('the wizard creates a campaign and opens its overview', async ({page, admin}) => {
        const title = `Wizard campaign ${Date.now()}`;

        await createCampaignThroughWizard(page, admin, title);

        await test.step('The overview shows the title, the $1,000 goal and the default form', async () => {
            await expect(page.getByRole('heading', {name: title})).toBeVisible();
            await expect(page.getByText('$1,000.00')).toBeVisible();

            // The overview names the form the campaign was given, which is what makes it able to fundraise.
            await expect(page.getByText('Default campaign form')).toBeVisible();
        });
    });

    test('the campaign it creates comes with a form that takes a donation', async ({page, admin}) => {
        const title = `Wizard campaign ${Date.now()}`;

        const campaignId = await createCampaignThroughWizard(page, admin, title);

        const formId = await test.step('The Forms tab lists a published form', async () => {
            /*
             * The campaign's Forms tab is where a fundraiser sees the form they just got, so read the
             * form's id back from the row rather than from the API - that way the test fails if the tab
             * stops listing it.
             */
            await page.getByText('Forms', {exact: true}).first().click();

            const formRow = page.getByRole('row', {name: new RegExp(title)});

            await expect(formRow).toContainText('Published');

            // The row's "Edit" is an action button now, so the id comes from the row's ID badge.
            const formId = Number(await formRow.locator('.idBadge').textContent());

            expect(formId, `Campaign ${campaignId} should list a default form`).toBeTruthy();

            return formId;
        });

        const form = await test.step('Open the form as a logged-out donor', async () => {
            // Donors are not logged in, and a logged-in donor gets a prefilled email and a linked account.
            await page.context().clearCookies();
            await page.goto(`/?post_type=give_forms&p=${formId}`);

            const form = donationForm(page);
            await waitForForm(form);

            return form;
        });

        await test.step('Donate $10 with Test Donation', async () => {
            await form.getByRole('button', {name: 'Donate now'}).click();

            await fillDonorDetails(form);
            await form.getByRole('button', {name: 'Continue'}).click();

            await payWithTestGateway(form);
            await form.getByRole('button', {name: 'Donate now'}).click();
        });

        await expectReceipt(form, '$10.00');
    });
});

/**
 * What a fundraiser does with a campaign once it exists: archive it from its overview, and send donors
 * to its page.
 */
// Ports Ghost Inspector: "Archiving a Campaign", "Donation on Campaign Page V3 Classic"
test.describe('Campaign details', () => {
    test('archives a campaign from its overview and moves it back to active', async ({page, admin, requestUtils}) => {
        const {campaignId, title} = await createCampaignWithForm(requestUtils);

        const badge = await test.step('Open the campaign overview, which shows it as Active', async () => {
            await admin.visitAdminPage('edit.php', `${CAMPAIGNS}&id=${campaignId}&tab=overview`);

            // The build hashes the header's class names, so the badge is found from the title it sits beside.
            const badge = page.getByRole('heading', {level: 1, name: title}).locator('xpath=following-sibling::div[1]');
            await expect(badge).toHaveText('Active', {timeout: 15_000});

            return badge;
        });

        /*
         * The menu button carries no label of its own, so it is found as the header's secondary
         * button. The header renders it twice and shows one.
         */
        const menu = page.locator('header button.button-secondary').filter({visible: true});
        const statusSaved = () =>
            page.waitForResponse(
                (response) =>
                    response.url().includes(`/givewp/v3/campaigns/${campaignId}`) &&
                    response.request().method() !== 'GET'
            );

        await test.step('Archive the campaign', async () => {
            await menu.click();
            await page.getByRole('link', {name: 'Archive Campaign'}).click();

            const saved = statusSaved();
            /*
             * The page opens two identical confirmation dialogs, one over the other, wired to the same
             * handler. The one on top is the last in the document.
             */
            await page.getByRole('button', {name: 'Archive campaign'}).last().click();
            expect((await saved).ok(), 'Archiving the campaign should succeed').toBe(true);
            await expect(badge).toHaveText('Archived');
        });

        await test.step('After a reload the campaign is still Archived', async () => {
            // After a reload the badge reads what was stored, not what the page still holds.
            await page.reload();
            await expect(badge).toHaveText('Archived', {timeout: 15_000});
        });

        await test.step('Move the campaign back to Active', async () => {
            await menu.click();
            const saved = statusSaved();
            await page.getByRole('link', {name: 'Move to Active'}).click();
            expect((await saved).ok(), 'Moving the campaign back to active should succeed').toBe(true);
            await expect(badge).toHaveText('Active');
        });
    });

    test('the campaign page opens its classic form from the donate button and takes a donation', async ({
        page,
        requestUtils,
    }) => {
        const {campaignId, formId} = await createCampaignWithForm(requestUtils);

        await test.step('Switch the form to the Classic layout', async () => {
            await editForm(requestUtils, formId, (form) => {
                form.settings.designId = 'classic';
            });
        });

        const campaignPage = await test.step('Publish the campaign page', async () => {
            // A new campaign's page is a draft until the fundraiser publishes it.
            const {pageId} = await requestUtils.rest<{pageId: number}>({path: `/givewp/v3/campaigns/${campaignId}`});
            const campaignPage = await requestUtils.rest<{link: string}>({
                method: 'POST',
                path: `/wp/v2/pages/${pageId}`,
                data: {status: 'publish'},
            });

            return campaignPage;
        });

        const form = await test.step('Open the campaign page as a logged-out donor and click Donate', async () => {
            // Donors are not logged in, and a logged-in donor gets a prefilled email and a linked account.
            await page.context().clearCookies();
            await page.goto(campaignPage.link);

            /*
             * With Elementor active the page is built from Elementor widgets instead of blocks, and
             * each layout labels its donate button differently. The button is the only one in
             * whichever donate area the page has.
             */
            await page
                .locator('.wp-block-givewp-campaign-donate-button, [data-widget_type^="givewp_donation_form."]')
                .getByRole('button')
                .click();

            const form = donationForm(page);
            await waitForForm(form);

            return form;
        });

        await test.step('Donate $10 with Test Donation', async () => {
            await fillDonorDetails(form);
            await payWithTestGateway(form);
            await form.getByRole('button', {name: 'Donate now'}).click();
        });

        await expectReceipt(form, '$10.00');
    });
});

/**
 * The shared list filters on Campaigns. Expected counts come from the v3 REST API, which does not
 * share the list endpoint's filter code. No test opens a browser dialog.
 */
test.describe('Campaigns list filters', () => {
    expectNoBrowserDialogs();

    test.beforeEach(async ({requestUtils}) => {
        await resetLayout(requestUtils, 'campaigns');
    });

    test('the Status filter offers the two statuses admins set, named as the badges name them', async ({
        page,
        admin,
    }) => {
        await test.step('Open the Campaigns list and the Status filter', async () => {
            await visitList(page, admin, CAMPAIGNS);
            await chip(page, 'Status').click();
        });

        await test.step('The filter offers Active and Archived', async () => {
            await expect(popover(page).getByRole('checkbox')).toHaveCount(2);

            for (const label of ['Active', 'Archived']) {
                await expect(popover(page).getByRole('checkbox', {name: label, exact: true})).toBeVisible();
            }
        });
    });
});

/**
 * The shared list filters on a campaign's Forms tab, where the campaign is fixed by the page.
 */
test.describe('Campaign Forms tab filters', () => {
    expectNoBrowserDialogs();

    test.beforeEach(async ({requestUtils}) => {
        await resetLayout(requestUtils, 'campaign-forms');
    });

    test('has no Campaign filter, and Reset keeps the campaign rows', async ({page, admin, requestUtils}) => {
        const {campaignId} = await createCampaignWithForm(requestUtils);
        const initial = await test.step("Open the campaign's Forms tab", async () => {
            const query = `${CAMPAIGNS}&id=${campaignId}&tab=forms`;
            // The rows come first and the total from its own request, so the first page's rows are counted.
            const first = nextListRequest(page, FORMS_REQUEST);
            await visitList(page, admin, query);
            const initial = ((await (await first).json()) as {items: unknown[]}).items.length;

            return initial;
        });

        await test.step('No Campaign filter is offered', async () => {
            // The bar is mounted once its Status chip shows, so the checks below do not pass on an empty bar.
            await expect(chip(page, 'Status')).toBeVisible();
            await expect(chip(page, 'Campaign')).toHaveCount(0);

            const addFilterButton = filterBar(page).getByRole('button', {name: 'Add filter'});

            if (await addFilterButton.isVisible()) {
                await addFilterButton.click();
                await expect(page.getByRole('menuitem', {name: 'Campaign', exact: true})).toHaveCount(0);
                await page.keyboard.press('Escape');
            }
        });

        await test.step('Filter by Trash, which keeps the campaign', async () => {
            await chip(page, 'Status').click();
            const trashed = nextListRequest(page, FORMS_REQUEST, (url) => url.searchParams.get('status') === 'trash');
            await popover(page).getByRole('checkbox', {name: 'Trash', exact: true}).check();
            expect(new URL((await trashed).url()).searchParams.get('campaignId')).toBe(String(campaignId));
            await page.keyboard.press('Escape');
        });

        await test.step("Reset brings back the campaign's forms", async () => {
            // The list may answer Reset from its cache, so the rows are what is checked, not a new request.
            await filterBar(page).getByRole('button', {name: 'Reset', exact: true}).click();

            await expect(chip(page, 'Status')).toHaveText('Status');
            await expect(listRows(page)).toHaveCount(Math.min(initial, 30));
            await expect(page.getByText(/match your search or filters/)).toHaveCount(0);
        });
    });
});

test.describe('Campaigns list money', () => {
    test.use({locale: 'pt-BR'});

    test('writes revenue and goal in the site format in a pt-BR browser', async ({page, admin, requestUtils}) => {
        expect(wp('eval', 'echo give_get_currency();'), 'This test expects a site in US dollars').toBe('USD');
        // A stored layout can reorder or hide the columns read below.
        await resetLayout(requestUtils, 'campaigns');

        const campaign = await test.step('Create a campaign with a donation and open the Campaigns list', async () => {
            const campaign = await createCampaignWithForm(requestUtils);
            createDonation(campaign.formId);

            await visitList(page, admin, CAMPAIGNS);

            return campaign;
        });
        await test.step('Revenue and goal are written in US dollars', async () => {
            const campaignRow = rowById(page, campaign.campaignId);
            await expectCell(campaignRow, 'Revenue', MONEY);
            await expectCell(campaignRow, 'Goal', /^\$[\d,]+\.\d{2} raised\s*\d+% reached|^\$[\d,]+\.\d{2} raised\s*Goal achieved/);
        });
    });
});

test.describe('Campaigns list notice', () => {
    expectNoBrowserDialogs();

    let restoreNotice: () => void = () => undefined;

    test.beforeEach(async ({requestUtils}) => {
        // The tip's dismissal is stored on the signed-in admin; clear it so the tip shows, and put it back after.
        const adminId = await signedInAdminId(requestUtils);
        restoreNotice = saveUserMeta(adminId, 'givewp_campaign_listtable_notice');
        wp('eval', `delete_user_meta(${adminId}, 'givewp_campaign_listtable_notice');`);
    });

    test.afterEach(() => {
        restoreNotice();
    });

    test('the tip leaves select-all, bulk actions and the first title usable', async ({page, admin, requestUtils}) => {
        await resetLayout(requestUtils, 'campaigns');

        const first = await test.step('Create two campaigns', async () => {
            const first = await createCampaignWithForm(requestUtils);
            await createCampaignWithForm(requestUtils);

            return first;
        });

        const tip = await test.step('Open the Campaigns list, which shows the tip', async () => {
            await visitList(page, admin, CAMPAIGNS);

            const tip = page.getByRole('group', {name: 'Campaign List'});
            await expect(tip).toBeVisible();

            return tip;
        });

        await test.step('Select all, open Merge, and deselect all', async () => {
            // A plain click fails when something covers the target, so each click proves it is reachable.
            await listTable(page).getByRole('checkbox', {name: 'Select all'}).first().click();
            await expect(selectionBar(page)).toBeVisible();

            await selectionBar(page).getByRole('button', {name: 'Merge'}).click();
            await expect(page.getByRole('dialog')).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(page.getByRole('dialog')).toHaveCount(0);

            await listTable(page).getByRole('checkbox', {name: 'Deselect all'}).first().click();
            await expect(tip).toBeVisible();
        });

        await test.step("The first campaign's title opens it", async () => {
            await rowById(page, first.campaignId).getByRole('link', {name: first.title}).first().click();
            await expect(page).toHaveURL(new RegExp(`id=${first.campaignId}`));
        });
    });
});

test.describe('Campaigns list on narrow screens', () => {
    expectNoBrowserDialogs();

    test('the list and the Forms tab stack as cards at 782 px and 375 px', async ({page, admin, requestUtils}) => {
        const campaign = await createCampaignWithForm(requestUtils);
        createDonation(campaign.formId);

        await test.step('The Campaigns list stacks as cards', async () => {
            await expectStacksOnNarrowScreens(page, admin, requestUtils, {
                query: CAMPAIGNS,
                key: 'campaigns',
                hasRecords: true,
            });
        });

        await test.step("The campaign's Forms tab stacks as cards", async () => {
            /*
             * `pageFits: false` checks only the list area. The campaign details page header (shared by every
             * details page, outside the list shell) keeps the campaign title and status badge on one line,
             * which is wider than 375 px for a long title.
             */
            await expectStacksOnNarrowScreens(page, admin, requestUtils, {
                query: `${CAMPAIGNS}&id=${campaign.campaignId}&tab=forms`,
                key: 'campaign-forms',
                hasRecords: true,
                pageFits: false,
            });
        });
    });
});

/**
 * Walks the two-step create-campaign modal and returns the id of the campaign it made.
 */
async function createCampaignThroughWizard(page, admin, title: string): Promise<number> {
    return test.step('Create a campaign with the wizard', async () => {
        await admin.visitAdminPage('edit.php', 'post_type=give_forms&page=give-campaigns');

        /*
         * The trigger is an anchor with no href, so it carries no link role to match on, and a site with
         * no campaigns yet offers a second one in the list's empty state. Both open the same modal.
         */
        await page.getByText('Create campaign', {exact: true}).first().click();

        const wizard = page.locator('form.givewp-campaigns__form');
        await wizard.waitFor();

        await wizard.getByRole('textbox').first().fill(title);
        await wizard.getByRole('button', {name: 'Continue'}).click();

        await wizard.getByRole('radio', {name: 'Amount raised', exact: true}).check();
        await wizard.getByPlaceholder(/e\.g\./).fill('1000');
        await wizard.getByRole('button', {name: 'Continue'}).click();

        // Submitting hands the fundraiser to the new campaign's overview, which is where its id is.
        await page.waitForURL(/page=give-campaigns&id=\d+/, {timeout: 30_000});

        return Number(new URL(page.url()).searchParams.get('id'));
    });
}

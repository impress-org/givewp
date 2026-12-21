import {expect, FrameLocator, Locator, RequestUtils, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {editForm, section} from '@givewp/e2e-utils/form';
import {createLegacyForm} from '@givewp/e2e-utils/legacy-form';
import {createDonorAccount, deleteDonorAccount, DonorAccount} from '@givewp/e2e-utils/donor';
import {logInAsDonor} from '@givewp/e2e-utils/donor-dashboard';
import {
    DONOR,
    donationForm,
    expectReceipt,
    fillDonorDetails,
    payWithTestGateway,
    waitForForm,
} from '@givewp/e2e-utils/donation-form';
import {captureOffsiteRedirect, enableTestOffsiteGateway, TEST_OFFSITE_GATEWAY} from '@givewp/e2e-utils/offsite-gateway';

/**
 * A signed-in donor donates with the email on their donor record, not one they type.
 *
 * The donor record and the WordPress account can carry different addresses, so the fixtures give
 * them separate emails. That is what makes these tests prove the form reads the donor record rather
 * than the WordPress user: a form that prefilled from the account would show the wrong address.
 */

test.use({storageState: {cookies: [], origins: []}});

test.describe('Logged-in donor email', () => {
    let donor: DonorAccount;
    let donorEmail: string;

    test.beforeAll(() => {
        const suffix = `${Date.now()}${Math.floor(Math.random() * 1000)}`;
        donorEmail = `logged-in-primary-${suffix}@example.test`;
        donor = createDonorAccount(donorEmail);
    });

    test.afterAll(() => {
        deleteDonorAccount(donor);
    });

    test('v3 form prefills, locks, and submits the donor primary email', async ({page, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);

        await logInAsDonor(page, {login: donor.username, password: donor.password, donorId: donor.donorId});

        const form = await test.step('Open the form and choose the amount', async () => {
            await page.goto(`/?post_type=give_forms&p=${formId}`);

            const form = donationForm(page);
            await waitForForm(form);
            await form.getByRole('button', {name: 'Donate now'}).click();

            return form;
        });

        await expectLockedEmail(form.getByLabel('Email Address'), donorEmail);

        await test.step('Fill in the donor name', async () => {
            await form.getByLabel('First name').fill(DONOR.firstName);
            await form.getByLabel('Last name').fill(DONOR.lastName);
        });

        await donateWithTestGateway(form);

        await expectReceipt(form, '$10.00', donorEmail);
    });

    test('v3 form rejects a tampered email on the server', async ({page, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);

        await logInAsDonor(page, {login: donor.username, password: donor.password, donorId: donor.donorId});

        const form = await test.step('Open the form and choose the amount', async () => {
            await page.goto(`/?post_type=give_forms&p=${formId}`);

            const form = donationForm(page);
            await waitForForm(form);
            await form.getByRole('button', {name: 'Donate now'}).click();

            return form;
        });

        await test.step('Change the email the form sends to another address', async () => {
            /*
             * The field is disabled in the browser, so changing the submitted body is what a client that
             * ignores the field would do. The signed route still has to refuse it.
             */
            const tamperedEmail = `tampered-${Date.now()}@example.test`;

            await page.route(/givewp-route=validate/, async (route) => {
                const body = route.request().postDataBuffer();

                if (!body || !body.includes(donorEmail)) {
                    await route.continue();
                    return;
                }

                await route.continue({postData: body.toString('utf8').replaceAll(donorEmail, tamperedEmail)});
            });
        });

        await test.step('Fill in the donor name and continue', async () => {
            await form.getByLabel('First name').fill(DONOR.firstName);
            await form.getByLabel('Last name').fill(DONOR.lastName);
            await form.getByRole('button', {name: 'Continue'}).click();
        });

        await test.step('The form asks for the primary email address', async () => {
            await expect(form.locator('#givewp-field-error-email')).toContainText('primary email address');
            await expect(form.getByLabel('First name')).toBeVisible();
        });
    });

    test('legacy form rejects a tampered email on the server', async ({page}) => {
        const {formId} = createLegacyForm();
        enableTestOffsiteGateway(2);

        await logInAsDonor(page, {login: donor.username, password: donor.password, donorId: donor.donorId});

        const form = await test.step('Open the v2 form and fill in the donor name', async () => {
            await page.goto(`/?post_type=give_forms&p=${formId}`);

            const form = page.frameLocator('iframe[name="give-embed-form"]');

            await form.locator('.give-section.introduction .advance-btn').click();
            await form.locator('.give-section.choose-amount .advance-btn').click();
            await form.locator('#give-first').fill(DONOR.firstName);
            await form.locator('#give-last').fill(DONOR.lastName);
            await form.getByText('Donate with Test Gateway (Offsite)').click();

            return form;
        });

        await test.step('Change the email the form sends to another address', async () => {
            await form.locator('input[type="hidden"][name="give_email"]').evaluate((input: HTMLInputElement) => {
                input.value = 'tampered@example.test';
            });
        });

        const response = await test.step('Donate', async () => {
            const [response] = await Promise.all([
                page.waitForResponse((response) => {
                    const request = response.request();
                    return (
                        request.url().includes('admin-ajax.php') &&
                        request.postData()?.includes('action=give_process_donation')
                    );
                }),
                form.locator('#give-purchase-button').click(),
            ]);

            return response;
        });

        await test.step('The donation is refused for not using the primary email', async () => {
            expect(await response.text()).toContain('must use your account primary email address');
        });
    });

    test('legacy form prefills, locks, and submits the donor primary email', async ({page}) => {
        const {formId} = createLegacyForm();
        enableTestOffsiteGateway(2);

        await logInAsDonor(page, {login: donor.username, password: donor.password, donorId: donor.donorId});

        const form = await test.step('Open the v2 form at the donor details', async () => {
            await page.goto(`/?post_type=give_forms&p=${formId}`);

            const form = page.frameLocator('iframe[name="give-embed-form"]');

            await form.locator('.give-section.introduction .advance-btn').click();
            await form.locator('.give-section.choose-amount .advance-btn').click();

            return form;
        });

        await expectLockedEmail(form.locator('#give-email'), donorEmail);

        await test.step("The form sends the donor's primary email", async () => {
            // The visible input is disabled and does not post, so this is the value the form sends.
            await expect(form.locator('input[type="hidden"][name="give_email"]')).toHaveAttribute('value', donorEmail);
        });

        await test.step('Fill in the donor name and choose the offsite test gateway', async () => {
            await form.locator('#give-first').fill(DONOR.firstName);
            await form.locator('#give-last').fill(DONOR.lastName);

            await form.getByText('Donate with Test Gateway (Offsite)').click();
            await expect(form.locator('input[name="give-gateway"]')).toHaveValue(TEST_OFFSITE_GATEWAY);
        });

        await test.step('Donate and come back from the gateway', async () => {
            const offsiteUrl = await captureOffsiteRedirect(page, async () => {
                await form.locator('#give-purchase-button').click();
            });

            await page.goto(offsiteUrl);
        });

        await test.step("The receipt shows the donor's primary email", async () => {
            const receipt = page.frameLocator('iframe[name="give-embed-form"]').locator('.give-receipt-wrap');
            await expect(receipt).toBeVisible({timeout: 30_000});
            await expect(receipt).toContainText(donorEmail);
            await expect(receipt).toContainText('Complete');
        });
    });

    test('locks the email field after an inline login and submits the donor primary email', async ({
        page,
        requestUtils,
    }) => {
        const {formId} = await createCampaignWithForm(requestUtils);
        await addLoginBlock(requestUtils, formId, "Who's Giving Today?");

        const form = await test.step('Open the form and choose the amount', async () => {
            await page.goto(`/?post_type=give_forms&p=${formId}`);

            const form = donationForm(page);
            await waitForForm(form);
            await form.getByRole('button', {name: 'Donate now'}).click();

            return form;
        });

        const email = form.getByLabel('Email Address');

        await test.step('The email field can be typed in', async () => {
            await expect(email).toBeEditable();
        });

        await logInOnForm(form, donor);

        await expectLockedEmail(email, donorEmail);

        await test.step('Fill in the donor name', async () => {
            await form.getByLabel('First name').fill(DONOR.firstName);
            await form.getByLabel('Last name').fill(DONOR.lastName);
        });

        await donateWithTestGateway(form);

        await expectReceipt(form, '$10.00', donorEmail);
    });

    test('locks the email field on a later step than the inline login', async ({page, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);
        await addLoginBlock(requestUtils, formId, 'How much would you like to donate today?');

        const form = await test.step('Open the form', async () => {
            await page.goto(`/?post_type=give_forms&p=${formId}`);

            const form = donationForm(page);
            await waitForForm(form);

            return form;
        });

        await logInOnForm(form, donor);

        await test.step('Choose the amount', async () => {
            await form.getByRole('button', {name: 'Donate now'}).click();
        });

        await expectLockedEmail(form.getByLabel('Email Address'), donorEmail);

        await test.step('Fill in the donor name', async () => {
            await form.getByLabel('First name').fill(DONOR.firstName);
            await form.getByLabel('Last name').fill(DONOR.lastName);
        });

        await donateWithTestGateway(form);

        await expectReceipt(form, '$10.00', donorEmail);
    });

    test('replaces a typed email on an earlier step after the inline login', async ({page, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);
        await addLoginBlock(requestUtils, formId, 'Payment Details');

        const form = await test.step('Open the form and choose the amount', async () => {
            await page.goto(`/?post_type=give_forms&p=${formId}`);

            const form = donationForm(page);
            await waitForForm(form);
            await form.getByRole('button', {name: 'Donate now'}).click();

            return form;
        });

        await fillDonorDetails(form);

        await test.step('Continue to the payment step', async () => {
            await form.getByRole('button', {name: 'Continue'}).click();
        });

        await logInOnForm(form, donor);

        await test.step('Go back to the donor details', async () => {
            /*
             * The donor step stays mounted while hidden and keeps its own values. Going back shows
             * whether it picked up the login, and continuing again sends those values forward.
             */
            await form.locator('.givewp-donation-form__steps-header-previous-button').click();
        });

        await expectLockedEmail(form.getByLabel('Email Address'), donorEmail);

        await test.step('Continue to the payment step again', async () => {
            await form.getByRole('button', {name: 'Continue'}).click();
        });

        // The payment step mounts again, and the login block keeps its signed-in state locally.
        await logInOnForm(form, donor);

        await test.step('Donate with Test Donation', async () => {
            await payWithTestGateway(form);
            await form.getByRole('button', {name: 'Donate now'}).click();
        });

        await expectReceipt(form, '$10.00', donorEmail);
    });
});

/**
 * Puts a required login block at the top of the named section, which decides the step it shows on.
 */
async function addLoginBlock(requestUtils: RequestUtils, formId: number, sectionTitle: string): Promise<void> {
    await test.step(`Add a required login block to the "${sectionTitle}" section`, async () => {
        await editForm(requestUtils, formId, (form) => {
            section(form, sectionTitle).innerBlocks.unshift({
                name: 'givewp/login',
                attributes: {required: true, loginRedirect: false},
                innerBlocks: [],
            });
        });
    });
}

async function logInOnForm(form: FrameLocator, account: DonorAccount): Promise<void> {
    await test.step('Log in inside the form', async () => {
        await form.locator('input[name="login"]').fill(account.username);
        await form.locator('input[name="password"]').fill(account.password);
        await form.getByRole('button', {name: 'Log In'}).click();

        await expect(form.locator('input[name="login"]')).toBeHidden();
    });
}

async function expectLockedEmail(email: Locator, value: string): Promise<void> {
    await test.step("The email field shows the donor's primary email and is locked", async () => {
        await expect(email).toHaveValue(value);
        await expect(email).toBeDisabled();
        await expect(email).toHaveJSProperty('readOnly', true);
    });
}

async function donateWithTestGateway(form: FrameLocator): Promise<void> {
    await test.step('Donate $10 with Test Donation', async () => {
        await form.getByRole('button', {name: 'Continue'}).click();

        await payWithTestGateway(form);
        await form.getByRole('button', {name: 'Donate now'}).click();
    });
}

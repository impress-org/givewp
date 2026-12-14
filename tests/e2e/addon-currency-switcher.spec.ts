import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {donate, recordedDonation, setLevels} from '@givewp/e2e-utils/donation-level';
import {editForm} from '@givewp/e2e-utils/form';
import {wp} from '@givewp/e2e-utils/wp-cli';

/**
 * The Currency Switcher add-on, installed from its latest GitHub release by the E2E workflow.
 *
 * In another currency the browser multiplies each level price by an exchange rate and submits the
 * result without rounding it. The server works the level out from that amount, so these donate in a
 * converted currency through the real form and check the donation is recorded with the level the
 * donor picked.
 */
const SLUG = 'give-currency-switcher';

const LEVELS = [{value: '10', checked: true}, {value: '25'}, {value: '50'}];

test.describe('Currency Switcher add-on', () => {
    test.skip(!(process.env.E2E_ADDONS ?? '').split(/\s+/).includes(SLUG), `E2E_ADDONS does not name ${SLUG}`);

    const OPTIONS = ['cs_status', 'cs_supported_currency', 'cs_exchange_rates', 'cs_payment_gateway'];
    let savedOptions: string;

    test.beforeAll(() => {
        savedOptions = wp(
            'eval',
            `$options = [];
            foreach (${JSON.stringify(OPTIONS)} as $key) { $options[$key] = give_get_option($key, null); }
            echo base64_encode(json_encode($options));`
        );

        // The add-on's daily cron replaces every rate not set manually with the live one, and it can
        // run on any page load of a test.
        wp(
            'eval',
            `give_update_option('cs_status', 'enabled');
            give_update_option('cs_supported_currency', ['USD', 'EUR', 'JPY']);
            give_update_option('cs_exchange_rates', [
                'EUR' => ['exchange_rate' => '0.9137', 'set_manually' => '1', 'rate_markup' => '0', 'number_decimal' => 2],
                'JPY' => ['exchange_rate' => '151.37', 'set_manually' => '1', 'rate_markup' => '0', 'number_decimal' => 0],
            ]);
            give_update_option('cs_payment_gateway', array_fill_keys(['USD', 'EUR', 'JPY'], ['manual', 'offline']));`
        );
    });

    test.afterAll(() => {
        wp(
            'eval',
            `foreach (json_decode(base64_decode('${savedOptions}'), true) as $key => $value) {
                $value === null ? give_delete_option($key) : give_update_option($key, $value);
            }`
        );
    });

    test('is active', () => {
        expect(wp('plugin', 'get', SLUG, '--field=status')).toBe('active');
    });

    test.describe('a form that offers several currencies', () => {
        let formId: number;

        test.use({storageState: {cookies: [], origins: []}});

        test.beforeAll(async ({requestUtils}) => {
            ({formId} = await createCampaignWithForm(requestUtils));

            await setLevels(requestUtils, formId, LEVELS);
        });

        test('records the level picked in the base currency', async ({page}) => {
            await donate(page, formId, (form) => form.getByRole('radio').nth(2).click());

            await test.step('The donation is recorded with the $50 level in US dollars', async () => {
                expect(recordedDonation(formId)).toBe('2|50.00|USD');
            });
        });

        test('records the level picked in a converted currency', async ({page}) => {
            await donate(page, formId, async (form) => {
                await form.locator('.givewp-fields-amount__currency-select').selectOption('EUR');
                await form.getByRole('radio').nth(1).click();
            });

            await test.step('The donation is recorded with the $25 level in euros', async () => {
                // 25 x 0.9137 = 22.8425, which the browser submits as it is.
                expect(recordedDonation(formId)).toMatch(/^1\|22\.8[45]\|EUR$/);
            });
        });

        test('records the default level after the donor only changes the currency', async ({page}) => {
            await donate(page, formId, (form) =>
                form.locator('.givewp-fields-amount__currency-select').selectOption('EUR').then(() => {})
            );

            await test.step('The donation is recorded with the default $10 level in euros', async () => {
                expect(recordedDonation(formId)).toMatch(/^0\|9\.1[34]\|EUR$/);
            });
        });

        test('records the level picked in a currency with no decimals', async ({page}) => {
            await donate(page, formId, async (form) => {
                await form.locator('.givewp-fields-amount__currency-select').selectOption('JPY');
                await form.getByRole('radio').nth(2).click();
            });

            await test.step('The donation is recorded with the $50 level in yen', async () => {
                expect(recordedDonation(formId)).toMatch(/^2\|756[89]\|JPY$/);
            });
        });

        // 50 is the price of a level in the base currency, but not in this one.
        test('records the base price of a level paid in a converted currency as custom', async ({page}) => {
            await donate(page, formId, async (form) => {
                await form.locator('.givewp-fields-amount__currency-select').selectOption('JPY');
                await form.getByLabel('Enter custom amount').fill('50');
            });

            await test.step('The donation is recorded as a custom amount of 50 yen', async () => {
                expect(recordedDonation(formId)).toBe('custom|50|JPY');
            });
        });

        test('records a typed amount in a converted currency as custom', async ({page}) => {
            await donate(page, formId, async (form) => {
                await form.locator('.givewp-fields-amount__currency-select').selectOption('EUR');
                await form.getByLabel('Enter custom amount').fill('37');
            });

            await test.step('The donation is recorded as a custom amount of 37 euros', async () => {
                expect(recordedDonation(formId)).toBe('custom|37.00|EUR');
            });
        });
    });

    test('a form limited to one currency records the level picked', async ({page, requestUtils}) => {
        const formId = await test.step('Create a form that accepts only euros', async () => {
            const {formId} = await createCampaignWithForm(requestUtils);

            await setLevels(requestUtils, formId, LEVELS);
            await editForm(requestUtils, formId, (form) => {
                form.settings.currencySwitcherSettings = {
                    enable: 'enabled',
                    supportedCurrencies: ['EUR'],
                    defaultCurrency: 'EUR',
                };
            });

            return formId;
        });

        await test.step('Donate the second level as a visitor', async () => {
            await page.context().clearCookies();
            await donate(page, formId, (form) => form.getByRole('radio').nth(1).click());
        });

        await test.step('The donation is recorded with the 25 euro level', async () => {
            // With a single currency the form shows the level prices as they are.
            expect(recordedDonation(formId)).toBe('1|25.00|EUR');
        });
    });
});

import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {donate, recordedDonation, setLevels} from '@givewp/e2e-utils/donation-level';
import {editForm, section} from '@givewp/e2e-utils/form';
import {wp} from '@givewp/e2e-utils/wp-cli';

/**
 * The Fee Recovery add-on, installed from its latest GitHub release by the E2E workflow.
 *
 * The fee is added to the donation after it is created, so the total no longer equals the price of
 * the level the donor picked. The level is worked out from the amount the donor chose, before the
 * fee, and this checks a donation with a fee is still recorded with that level.
 */
const SLUG = 'give-fee-recovery';

test.describe('Fee Recovery add-on', () => {
    test.skip(!(process.env.E2E_ADDONS ?? '').split(/\s+/).includes(SLUG), `E2E_ADDONS does not name ${SLUG}`);

    test('is active', () => {
        expect(wp('plugin', 'get', SLUG, '--field=status')).toBe('active');
    });

    test('a donation with a fee records the level picked', async ({page, requestUtils}) => {
        const formId = await test.step('Create a form that always adds a 10% fee', async () => {
            const {formId} = await createCampaignWithForm(requestUtils);

            await setLevels(requestUtils, formId, [{value: '10', checked: true}, {value: '25'}, {value: '50'}]);
            await editForm(requestUtils, formId, (form) => {
                // No opt-in, so the fee is always added and the donor has nothing to tick.
                section(form, 'Payment Details').innerBlocks.unshift({
                    name: 'givewp-fee-recovery/fee-recovery',
                    attributes: {
                        useGlobalSettings: false,
                        feeSupportForAllGateways: true,
                        perGatewaySettings: {},
                        feePercentage: 10,
                        feeBaseAmount: 0,
                        maxFeeAmount: 0,
                        includeInDonationSummary: true,
                        donorOptIn: false,
                        defaultDonorOptIn: false,
                        feeCheckboxLabel: 'Cover the fee of {fee_amount}.',
                        feeMessage: 'Plus {fee_amount} to cover fees.',
                    },
                    innerBlocks: [],
                });
            });

            return formId;
        });

        await test.step('Donate $50 as a visitor', async () => {
            await page.context().clearCookies();
            await donate(page, formId, (form) => form.getByRole('radio', {name: '$50.00'}).click());
        });

        await test.step('The donation is recorded with the $50 level plus the fee', async () => {
            // 10% of the total, so the charity is left with the $50.00 the donor picked.
            expect(recordedDonation(formId)).toBe('2|55.56|USD');
        });
    });
});

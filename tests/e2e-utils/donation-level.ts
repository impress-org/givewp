import {expect, Page, RequestUtils, test} from '@wordpress/e2e-test-utils-playwright';
import {donationForm, fillDonorDetails, payWithTestGateway, waitForForm} from './donation-form';
import {editForm, FormBlock, FormDefinition} from './form';
import {wp} from './wp-cli';

/**
 * The level a donation is recorded with is not on the receipt, so these read it off the donation.
 */

export type Level = {value: string; label?: string; checked?: boolean};

export function amountBlock(form: FormDefinition): FormBlock {
    return form.blocks
        .flatMap((block) => block.innerBlocks ?? [])
        .find((block) => block.name === 'givewp/donation-amount');
}

/**
 * Gives the form these levels, in this order. The position of a level is its level id.
 */
export async function setLevels(
    requestUtils: RequestUtils,
    formId: number,
    levels: Level[],
    attributes: Record<string, unknown> = {}
): Promise<void> {
    await editForm(requestUtils, formId, (form) => {
        Object.assign(amountBlock(form).attributes, {
            priceOption: 'multi',
            customAmount: true,
            descriptionsEnabled: levels.some((level) => level.label),
            levels: levels.map((level) => ({label: '', checked: false, ...level})),
            ...attributes,
        });
    });
}

/**
 * Walks the multi-step form to a completed donation. `pick` chooses the amount on the first step.
 */
export async function donate(page: Page, formId: number, pick: (form: ReturnType<typeof donationForm>) => Promise<void>) {
    return test.step('Donate through the form', async () => {
        await page.goto(`/?post_type=give_forms&p=${formId}`);

        const form = donationForm(page);
        await waitForForm(form);

        await pick(form);
        await form.getByRole('button', {name: 'Donate now'}).click();

        await fillDonorDetails(form);
        await form.getByRole('button', {name: 'Continue'}).click();

        await payWithTestGateway(form);
        await form.getByRole('button', {name: 'Donate now'}).click();

        await expect(form.locator('.details-row--payment-status')).toContainText('Completed', {timeout: 30_000});
    });
}

/**
 * The latest donation on the form, as `<level id>|<amount>|<currency>`.
 */
export function recordedDonation(formId: number): string {
    return wp(
        'eval',
        `global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare("SELECT donation_id FROM {$wpdb->donationmeta} WHERE meta_key = '_give_payment_form_id' AND meta_value = %d ORDER BY donation_id DESC LIMIT 1", ${formId}));
        $donation = \\Give\\Donations\\Models\\Donation::find((int)$id);
        echo $donation->levelId . '|' . $donation->amount->formatToDecimal() . '|' . $donation->amount->getCurrency()->getCode();`
    );
}

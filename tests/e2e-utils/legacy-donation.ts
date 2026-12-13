import type {FrameLocator, Page} from '@playwright/test';
import {expect} from '@wordpress/e2e-test-utils-playwright';
import type {LegacyTemplate} from './legacy-form';
import {wp} from './wp-cli';

/**
 * Steps and lookups for donating through a v2 form with a real gateway.
 */

/**
 * Opens v2 form `formId`, picks gateway `gatewayId` and fills the donor's details, and returns the
 * form: its iframe for the classic and multi-step designs, or the page for the legacy design, which
 * renders straight into it. The multi-step design asks for all of this two steps in.
 *
 * The gateway comes first because picking one reloads the donor's fields along with the gateway's
 * over AJAX, which empties anything already typed. The label is what a donor clicks: on the
 * multi-step design the radio is hidden behind it.
 *
 * @since TBD
 */
export async function startLegacyDonation(
    page: Page,
    template: LegacyTemplate,
    formId: number,
    gatewayId: string
): Promise<FrameLocator | Page> {
    await page.goto(`/?post_type=give_forms&p=${formId}`);

    const form = template === 'legacy' ? page : page.frameLocator('iframe[name="give-embed-form"]');

    if (template === 'sequoia') {
        await form.locator('.give-section.introduction .advance-btn').click();
        await form.locator('.give-section.choose-amount .advance-btn').click();
    }

    // A gateway that is already the selected one is not reloaded.
    if (!(await form.locator(`#give-gateway-${gatewayId}-${formId}-1`).isChecked())) {
        await Promise.all([
            page.waitForResponse((response) =>
                (response.request().postData() ?? '').includes('action=give_load_gateway')
            ),
            form.locator(`label[for="give-gateway-${gatewayId}-${formId}-1"]`).click(),
        ]);
    }

    await expect(form.locator('input[name="give-gateway"]')).toHaveValue(gatewayId);
    await expect(form.locator('#give_purchase_form_wrap .blockUI')).toHaveCount(0);

    await form.locator('#give-first').fill('Ada');
    await form.locator('#give-last').fill('Lovelace');
    await form.locator('#give-email').fill('ada@example.test');

    return form;
}

/**
 * The newest donation to v2 form `formId`, or null when there is none.
 *
 * v2 forms belong to no campaign, so the v3 REST API, which filters donations by campaign or donor,
 * cannot find one by its form. The model can, over WP-CLI. A completed donation has the status
 * "publish".
 *
 * @since TBD
 */
export function latestDonationToForm(formId: number): {id: number; status: string; gatewayId: string} | null {
    const json = wp(
        'eval',
        `$donation = give()->donations->prepareQuery()
            ->where('give_donationmeta_attach_meta_formId.meta_value', ${formId})
            ->orderBy('id', 'DESC')
            ->get();
        echo wp_json_encode($donation
            ? ['id' => $donation->id, 'status' => $donation->status->getValue(), 'gatewayId' => $donation->gatewayId]
            : null);`
    );

    return JSON.parse(json || 'null');
}

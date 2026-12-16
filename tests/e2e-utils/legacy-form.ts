import type {FrameLocator, Page} from '@playwright/test';
import {test} from '@wordpress/e2e-test-utils-playwright';
import {wp} from './wp-cli';

/**
 * Fixtures for the legacy (v2) donation form, which has no REST route and cannot be created in
 * wp-admin any more - the classic "Add New" screen redirects to campaigns.
 */

export type LegacyTemplate = {name: string; id: 'legacy' | 'classic' | 'sequoia'};

/**
 * The three v2 form templates, named as the form editor names them.
 *
 * @since 4.21.1
 */
export const TEMPLATES: LegacyTemplate[] = [
    {name: 'Legacy', id: 'legacy'},
    {name: 'Classic', id: 'classic'},
    {name: 'Multistep', id: 'sequoia'},
];

export type LegacyFormOptions = {
    // Defaults to the multi-step (Sequoia) template.
    template?: LegacyTemplate['id'];
    // Donation levels shown as buttons, the first picked by default. Without them the form asks a set $10.
    levels?: number[];
    // Further form meta, written in the shape the form editor saves it. It wins over the defaults above.
    meta?: Record<string, unknown>;
};

/**
 * Two donation levels shown as buttons, a custom amount of at least $5, a $1,000 goal and the comment
 * field: the parts of a v2 form its templates each draw their own way.
 *
 * @since 4.21.1
 */
export const LEVELS_GOAL_AND_COMMENTS: LegacyFormOptions = {
    levels: [10, 25],
    meta: {
        _give_custom_amount: 'enabled',
        _give_custom_amount_range: {minimum: '5.000000', maximum: '999999.990000'},
        _give_goal_option: 'enabled',
        _give_goal_format: 'amount',
        _give_set_goal: '1000.000000',
        _give_donor_comment: 'enabled',
    },
};

/**
 * Creates a published v2 form and returns its title and id: by default on the multi-step (Sequoia)
 * template with one set amount.
 *
 * The template matters: the multi-step form embeds in an iframe and builds its success URL from the
 * page it is on, which is how a return URL ends up carrying a query string of its own.
 *
 * @since 4.21.1 Take the template, donation levels and further form meta as options, and save the template's settings as the editor does.
 */
export function createLegacyForm({template = 'sequoia', levels, meta = {}}: LegacyFormOptions = {}): {
    title: string;
    formId: number;
} {
    const title = `E2E legacy form ${Date.now()}`;
    const price = levels
        ? {
              _give_price_option: 'multi',
              _give_display_style: 'buttons',
              _give_donation_levels: levels.map((amount, index) => ({
                  _give_id: {level_id: index + 1},
                  _give_amount: amount.toFixed(6),
                  _give_text: '',
                  ...(index === 0 ? {_give_default: 'default'} : {}),
              })),
          }
        : {_give_price_option: 'set', _give_set_price: '10.00'};

    const formId = Number(
        wp(
            'post',
            'create',
            '--post_type=give_forms',
            '--post_status=publish',
            `--post_title=${title}`,
            `--meta_input=${JSON.stringify({
                _give_form_template: template,
                ...price,
                // Without this the donor fields are not rendered at all; the editor saves it as 'none' by default.
                _give_show_register_form: 'none',
                ...meta,
            })}`,
            '--porcelain'
        )
    );

    if (!formId) {
        throw new Error('WP-CLI did not return the id of the legacy form it was asked to create.');
    }

    /*
     * The editor saves the template's settings, at their defaults until an admin changes them, with
     * every form it publishes, and the classic and multi-step templates read them without a fallback.
     * Some defaults come from the form itself, which the template reads off the global post. Settings
     * passed in `meta` win over the defaults, as the rest of `meta` does, and a template passed in `meta`
     * is the one whose settings are saved.
     */
    const formTemplate = String(meta._give_form_template ?? template);
    wp(
        'eval',
        `$GLOBALS['post'] = get_post(${formId});
        $key = '_give_${formTemplate}_form_template_settings';
        $settings = [];
        foreach (Give()->templates->getTemplate('${formTemplate}')->getOptionsConfig() as $section => $config) {
            foreach ($config['fields'] as $field) {
                $settings[$section][$field['id']] = $field['default'] ?? '';
            }
        }
        give_update_meta(${formId}, $key, array_replace_recursive($settings, (array) (give_get_meta(${formId}, $key, true) ?: [])));`
    );

    return {title, formId};
}

/**
 * Opens a v2 form as a visitor and returns where its fields are: the page itself for the Legacy
 * template, which renders inline, and the embed iframe for the others.
 *
 * The Multistep template opens on an introduction, so it is walked to the amount step, or on to the
 * donor's details with `toStep: 'details'`.
 *
 * @since 4.21.1
 */
export async function openLegacyForm(
    page: Page,
    template: LegacyTemplate,
    formId: number,
    {toStep = 'amount'}: {toStep?: 'amount' | 'details'} = {}
): Promise<Page | FrameLocator> {
    return test.step(`Open the v2 form (${template.name} template)`, async () => {
        await page.goto(`/?post_type=give_forms&p=${formId}`);

        if (template.id === 'legacy') {
            return page;
        }

        const form = page.frameLocator('iframe[name="give-embed-form"]');

        if (template.id === 'sequoia') {
            await form.locator('.give-section.introduction .advance-btn').click();

            if (toStep === 'details') {
                await form.locator('.give-section.choose-amount .advance-btn').click();
            }
        }

        return form;
    });
}

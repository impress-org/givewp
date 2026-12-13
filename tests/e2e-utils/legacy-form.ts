import {wp} from './wp-cli';

/**
 * Fixtures for the legacy (v2) donation form, which has no REST route and cannot be created in
 * wp-admin any more - the classic "Add New" screen redirects to campaigns.
 */

/**
 * The three designs a v2 form can be given. Classic and multi-step (`sequoia`) render inside an
 * iframe; the legacy design renders straight into the page.
 */
export type LegacyTemplate = 'legacy' | 'classic' | 'sequoia';

/**
 * Form meta for two donation levels shown as buttons, a custom amount of at least $5, a $1,000 goal
 * and the comment field: the parts of a v2 form its templates each draw their own way.
 */
export const LEVELS_GOAL_AND_COMMENTS = {
    _give_price_option: 'multi',
    _give_display_style: 'buttons',
    _give_donation_levels: [
        {_give_id: {level_id: '0'}, _give_amount: '10.000000', _give_text: '', _give_default: 'default'},
        {_give_id: {level_id: '1'}, _give_amount: '25.000000', _give_text: ''},
    ],
    _give_custom_amount: 'enabled',
    _give_custom_amount_range: {minimum: '5.000000', maximum: '999999.990000'},
    _give_goal_option: 'enabled',
    _give_goal_format: 'amount',
    _give_set_goal: '1000.000000',
    _give_donor_comment: 'enabled',
};

/**
 * Creates a published v2 form with one set amount, on the multi-step (Sequoia) template unless
 * `template` says otherwise. `meta` is added to the form's meta, and wins over the defaults.
 *
 * The template matters: the multi-step form embeds in an iframe and builds its success URL from the
 * page it is on, which is how a return URL ends up carrying a query string of its own.
 *
 * @since TBD Take the template and extra meta, and save the template's settings as the editor does.
 */
export function createLegacyForm({
    template = 'sequoia',
    meta = {},
}: {template?: LegacyTemplate; meta?: Record<string, unknown>} = {}): {title: string; formId: number} {
    const title = `E2E legacy form ${Date.now()}`;

    const formId = Number(
        wp(
            'post',
            'create',
            '--post_type=give_forms',
            '--post_status=publish',
            `--post_title=${title}`,
            `--meta_input=${JSON.stringify({
                _give_form_template: template,
                _give_price_option: 'set',
                _give_set_price: '10.00',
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
     * Some defaults come from the form itself, which the template reads off the global post.
     */
    wp(
        'eval',
        `$GLOBALS['post'] = get_post(${formId});
        $settings = [];
        foreach (Give()->templates->getTemplate('${template}')->getOptionsConfig() as $section => $config) {
            foreach ($config['fields'] as $field) {
                $settings[$section][$field['id']] = $field['default'] ?? '';
            }
        }
        give_update_meta(${formId}, '_give_${template}_form_template_settings', $settings);`
    );

    return {title, formId};
}

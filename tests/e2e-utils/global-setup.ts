import {RequestUtils} from '@wordpress/e2e-test-utils-playwright';
import {STORAGE_STATE_PATH, WP_BASE_URL} from './environment';
import {restorePayPalSettings} from './paypal';
import {restoreStripeSettings} from './stripe';
import {restoreLeftoverBackups, wp} from './wp-cli';

const GIVEWP_REST_NAMESPACE = 'givewp/v3';
const WHERE_TO_POINT_IT = 'Start wp-env, or point the run at the right environment with WP_BASE_URL.';

/**
 * Logs in once as the wp-env admin and writes the session to disk. Every spec reuses that state
 * through `storageState` in playwright.config.ts, so no test pays for a login round trip.
 *
 * @since 4.21.1 Put back the gateway settings an interrupted Stripe or PayPal run left on the site.
 * @since 4.21.1 Put back the settings an interrupted run left in its save helpers' backups.
 */
async function globalSetup(): Promise<void> {
    const requestUtils = await RequestUtils.setup({
        baseURL: WP_BASE_URL,
        storageStatePath: STORAGE_STATE_PATH,
    });

    await requestUtils.setupRest();

    /*
     * GiveWP sends the first authenticated admin request after activation to the onboarding wizard
     * and then clears the flag. Spend it here so the redirect never lands in the middle of a spec.
     */
    await requestUtils.request.get(`${WP_BASE_URL}/wp-admin/`);

    await assertGiveWpIsActive(requestUtils);
    restoreLeftoverBackups();

    /*
     * A Stripe or PayPal run stopped before its cleanup leaves the sandbox credentials on the site,
     * the Stripe secret key among them. Both restores do nothing when no backup is waiting.
     */
    restoreStripeSettings();
    restorePayPalSettings();
    dismissFormBuilderTours();
}

/*
 * The form builder opens a guided tour over itself the first time a user reaches each of its two
 * editor modes, which on a fresh install is every run and which covers the canvas the builder specs
 * click into. The tour is the product's, not the suite's, and marking it seen is what the builder
 * does when a person finishes it.
 *
 * The builder's AJAX handler wants a nonce that only the builder page prints, so this sets the same
 * user meta the handler sets, through WP-CLI. A failure here says the tour is still armed, which is
 * worth knowing directly rather than through builder specs timing out on a canvas behind a modal.
 */
function dismissFormBuilderTours(): void {
    for (const mode of ['design', 'schema']) {
        try {
            const completedAt = String(Math.floor(Date.now() / 1000));

            wp('user', 'meta', 'update', '1', `givewp-form-builder-${mode}-tour-completed`, completedAt);
        } catch (error) {
            const reason = error instanceof Error ? error.message : String(error);

            throw new Error(
                `Could not mark the form builder's ${mode} tour as seen: ${reason}. ` +
                    'The builder specs will be blocked by the tour modal.'
            );
        }
    }
}

/*
 * A WordPress install answering on the expected port is not necessarily the one under test. Another
 * wp-env environment can hold the port, in which case every spec would run green against a site
 * that has nothing to do with this branch. Fail here instead, where the message can say so.
 */
async function assertGiveWpIsActive(requestUtils: RequestUtils): Promise<void> {
    let index;

    try {
        /*
         * `rest()` goes through the REST root discovered during setup rather than assuming
         * /wp-json/, which a site with a custom prefix or one installed in a subdirectory does not
         * serve, and it throws on a non-2xx response instead of handing back a body to misread.
         */
        index = await requestUtils.rest({path: '/'});
    } catch (error) {
        // `rest()` rejects with the parsed error body rather than an Error, so interpolating it directly reads as [object Object].
        const reason = error instanceof Error ? error.message : JSON.stringify(error);

        throw new Error(`Could not read the REST API index at ${WP_BASE_URL}: ${reason}. ${WHERE_TO_POINT_IT}`);
    }

    if (!Array.isArray(index?.namespaces) || !index.namespaces.includes(GIVEWP_REST_NAMESPACE)) {
        throw new Error(
            `GiveWP is not active at ${WP_BASE_URL}. The REST API there does not expose ` +
                `"${GIVEWP_REST_NAMESPACE}", so this is either the wrong site or the plugin failed ` +
                `to load. ${WHERE_TO_POINT_IT}`
        );
    }
}

export default globalSetup;

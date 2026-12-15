import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {deleteUser, signInNewUser, SignedInUser} from '@givewp/e2e-utils/user';
import {isPluginActive} from '@givewp/e2e-utils/wp-cli';

/**
 * What Give's roles reach in wp-admin. The capabilities are PHP, but which menu a role is shown is
 * decided as wp-admin renders, by Give's own menu registration as much as by WordPress.
 */

// Ports Ghost Inspector: "GiveWP Donor Role should only be able to access Profile and Dashboard in the backend"
test.describe('Give Donor role', () => {
    let donor: SignedInUser;

    test.beforeEach(async ({browser, requestUtils}) => {
        // WooCommerce sends users who cannot edit posts from wp-admin to its My Account page.
        test.skip(isPluginActive('woocommerce'), 'WooCommerce keeps this role out of wp-admin altogether.');

        donor = await signInNewUser(browser, requestUtils, 'give_donor');
    });

    test.afterEach(async ({requestUtils}) => {
        if (donor) {
            await deleteUser(requestUtils, donor);
        }
    });

    test('sees only Dashboard and Profile in wp-admin', async () => {
        await test.step('The admin menu shows only Dashboard and Profile', async () => {
            await donor.page.goto('/wp-admin/');

            const menu = donor.page.locator('#adminmenu > li.menu-top > a .wp-menu-name');
            await expect(menu).toHaveText(['Dashboard', 'Profile']);
            await expect(donor.page.locator('#menu-posts-give_forms')).toHaveCount(0);
        });

        await test.step('Opening the Donations page directly is refused', async () => {
            // A Give screen asked for by its URL is refused, not just left out of the menu.
            const response = await donor.page.goto('/wp-admin/edit.php?post_type=give_forms&page=give-payment-history');
            expect(response?.status()).toBe(403);
        });
    });
});

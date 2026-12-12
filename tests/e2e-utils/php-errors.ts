import {Admin, expect} from '@wordpress/e2e-test-utils-playwright';
import {wp} from './wp-cli';

/**
 * Checks for the PHP errors and database errors GiveWP raises while a page renders.
 *
 * A notice printed into a page is the visible half, and it shows only while `WP_DEBUG_DISPLAY` is on.
 * CI turns that off when it installs add-ons, because an add-on's notice inside a REST response
 * breaks every spec. `.wp-env.json` turns `WP_DEBUG_LOG` on, so the log catches them either way.
 */

/**
 * Where the site's debug.log ends now. Read it before the steps under test and pass it to
 * `expectNoGivewpErrors` after them.
 */
export function debugLogEnd(): number {
    return Number(wp('eval', "$log = ini_get('error_log'); echo $log && is_readable($log) ? filesize($log) : 0;"));
}

/**
 * Fails on a PHP error displayed on the page, a database error shown on it, or a line GiveWP's own
 * code wrote to debug.log after `logEnd`. Other plugins' lines are left out: they are findings for
 * those plugins, not for GiveWP.
 */
export async function expectNoGivewpErrors(admin: Admin, logEnd: number): Promise<void> {
    expect(await admin.getPageError(), 'The page should show no PHP error').toBeNull();
    await expect(admin.page.locator('body')).not.toContainText('WordPress database error');
    expect(givewpLogLinesSince(logEnd), 'GiveWP should log no errors while the page renders').toEqual([]);
}

function givewpLogLinesSince(logEnd: number): string[] {
    const json = wp(
        'eval',
        `$log = ini_get('error_log');
        $lines = $log && is_readable($log) ? explode("\\n", (string) file_get_contents($log, false, null, ${logEnd})) : [];
        echo wp_json_encode(array_values(array_filter($lines, function ($line) {
            return strpos($line, GIVE_PLUGIN_DIR) !== false || strpos($line, 'WordPress database error') !== false;
        })));`
    );

    return JSON.parse(json || '[]');
}

import {Admin, expect, test} from '@wordpress/e2e-test-utils-playwright';
import {wp} from './wp-cli';

/**
 * Checks for the PHP errors and database errors GiveWP raises while a page renders.
 *
 * A notice printed into a page is the visible half, and it shows only while `WP_DEBUG_DISPLAY` is on.
 * CI turns that off when it installs add-ons, because an add-on's notice inside a REST response
 * breaks every spec. `.wp-env.json` turns `WP_DEBUG_LOG` on, so the log catches them either way.
 */

/**
 * Messages that are GiveWP's own even though WordPress logs them against `wp-includes`: the
 * translation-loading notice for the `give` text domain, and `_give_deprecated_function()`.
 */
const GIVEWP_MESSAGE = /<code>give<\/code>|since GiveWP version/;

/**
 * WordPress core's own cron race: two requests rescheduling the same event at once fail to save
 * the cron option and log it. It says nothing about the page under test.
 */
const WORDPRESS_CRON_RACE = /Cron (?:reschedule|unschedule) event error for hook/;

/**
 * Where the site's debug.log ends now. Read it before the steps under test and pass it to
 * `expectNoGivewpErrors` after them.
 *
 * A site that logs nowhere readable returns -1: `expectNoGivewpErrors` then checks only the page
 * and notes on the test that the log went unchecked, rather than skipping the page checks too.
 */
export function debugLogEnd(): number {
    const end = Number(
        wp(
            'eval',
            `$log = (string) ini_get('error_log');
            if (strpos($log, '/') === false) { echo -1; return; }
            echo file_exists($log) ? (is_readable($log) ? filesize($log) : -1) : 0;`
        )
    );

    if (end < 0) {
        test.info().annotations.push({
            type: 'debug.log not checked',
            description: 'This site logs PHP errors nowhere readable; turn WP_DEBUG_LOG on to check the log too.',
        });
    }

    return end;
}

/**
 * Fails on a PHP error displayed on the page, a database error shown on it, or a line written to
 * debug.log after `logEnd`.
 *
 * With no add-ons active every new line counts. With add-ons (`E2E_ADDONS`) only GiveWP's lines do:
 * those from its own files or with its own messages, so an add-on's notice stays a finding for that
 * add-on. Database errors count either way.
 */
export async function expectNoGivewpErrors(admin: Admin, logEnd: number): Promise<void> {
    expect(await admin.getPageError(), 'The page should show no PHP error').toBeNull();
    await expect(admin.page.locator('body')).not.toContainText('WordPress database error');

    if (logEnd < 0) {
        return;
    }

    const {size, text, givewpDir} = JSON.parse(
        wp(
            'eval',
            `$log = ini_get('error_log');
            clearstatcache();
            $size = file_exists($log) ? filesize($log) : 0;
            echo wp_json_encode([
                'size' => $size,
                'text' => $size > ${logEnd} ? (string) file_get_contents($log, false, null, ${logEnd}) : '',
                'givewpDir' => GIVE_PLUGIN_DIR,
            ]);`
        )
    ) as {size: number; text: string; givewpDir: string};

    expect(size, 'debug.log shrank while the page rendered, so what it logged cannot be read').toBeGreaterThanOrEqual(
        logEnd
    );

    const hasAddons = (process.env.E2E_ADDONS ?? '').trim() !== '';
    const lines = text.split('\n').filter((line) => line.trim() !== '' && !WORDPRESS_CRON_RACE.test(line));
    const counted = hasAddons
        ? lines.filter(
              (line) =>
                  line.includes(givewpDir) || GIVEWP_MESSAGE.test(line) || line.includes('WordPress database error')
          )
        : lines;

    expect(counted, 'Nothing should be logged while the page renders').toEqual([]);
}

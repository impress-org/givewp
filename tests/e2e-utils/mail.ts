import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {wp} from './wp-cli';

/**
 * Reads the emails the site sent, which `mu-plugins/givewp-e2e-mail-catcher.php` keeps in an option
 * instead of sending.
 *
 * `.wp-env.json` maps that folder over the E2E site's mu-plugins. A site without it has nowhere to
 * read email from, so the tests that need it skip rather than fail.
 */

export type Mail = {to: string[]; subject: string; message: string};

/**
 * Skips the test when the site does not catch email.
 */
export function skipUnlessMailIsCaught(): void {
    test.skip(
        wp('eval', "echo (int) defined('GIVEWP_E2E_MAIL_CATCHER');") !== '1',
        'This site does not catch email: tests/e2e-utils/mu-plugins/givewp-e2e-mail-catcher.php is not in its mu-plugins.'
    );
}

/**
 * Waits for an email whose subject matches `subject` and that mentions `needle`, in its recipients or
 * its body, and returns it.
 *
 * Give sends its emails in the request that completes the donation, but that request can still be
 * running when the browser shows the receipt, so this polls. A donor's receipt is found by the
 * donor's address and an admin notice by something only that donation has, such as its form's title,
 * which keeps one test from reading another's email without clearing anything.
 */
export async function waitForMail(subject: RegExp, needle: string): Promise<Mail> {
    let found: Mail | undefined;

    await expect
        .poll(
            () => {
                found = mailMentioning(needle).find((mail) => subject.test(mail.subject));

                return found !== undefined;
            },
            {message: `Expected an email mentioning ${needle} with a subject matching ${subject}`, timeout: 20_000}
        )
        .toBe(true);

    return found as Mail;
}

/**
 * The caught emails that mention `needle`, filtered on the site so a long run's mail is not all read
 * back through WP-CLI.
 */
function mailMentioning(needle: string): Mail[] {
    const json = wp(
        'eval',
        `$needle = base64_decode('${Buffer.from(needle).toString('base64')}');
        echo wp_json_encode(array_values(array_filter(
            (array) get_option('givewp_e2e_mail', []),
            function ($mail) use ($needle) {
                return in_array($needle, $mail['to'], true) || strpos($mail['message'], $needle) !== false;
            }
        )));`
    );

    return JSON.parse(json || '[]');
}

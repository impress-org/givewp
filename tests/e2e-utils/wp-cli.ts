import {randomUUID} from 'crypto';
import {spawnSync} from 'child_process';
import type {SpawnSyncReturns} from 'child_process';

/**
 * Runs a WP-CLI command in the wp-env site this checkout started and returns its last line of output.
 *
 * Some fixtures have no REST route: a legacy (v2) donation form is a post with protected meta, and
 * Give's settings are one option nobody exposes. WP-CLI is what wp-env offers for those, and it
 * talks to the environment `npm run env:start` created here - not to whatever `WP_BASE_URL` points
 * at. `WP_ENV_CONFIG` names another wp-env config, such as the `.wp-env.json` give-qe writes for a
 * stack, for a run against a site this checkout did not start.
 *
 * @since TBD Try again when wp-env stops before the command because it cannot reach api.wordpress.org.
 * @since 4.21.1 Read WP_ENV_CONFIG to reach a wp-env site started from another config.
 */
export function wp(...args: string[]): string {
    const result = runWpEnv(args);
    process.stderr.write(result.stderr);

    if (result.status !== 0) {
        throw new Error(`Command failed: npx ${wpEnvArgs(args).join(' ')}`);
    }

    return lastLine(result.stdout);
}

/**
 * Runs PHP code with `wp eval-file -`, which reads it from STDIN, and returns its last line of output.
 *
 * `wp()` puts its code on the command line, where the process list shows it and wp-env prints it in
 * its "Starting 'wp ...'" line. Code that carries a secret, such as a gateway's sandbox key, goes
 * through here instead: wp-env hands its STDIN to `docker compose exec`, so the code reaches WP-CLI
 * without appearing in an argument or a log line. Output is captured rather than passed through, and
 * an error has every one of `secrets` blanked out, so a PHP failure cannot print one.
 *
 * @since 4.21.1
 */
export function wpEvalStdin(php: string, secrets: string[] = []): string {
    const result = runWpEnv(['eval-file', '-'], php);

    if (result.status === 0) {
        return lastLine(result.stdout);
    }

    const redacted = secrets
        .filter(Boolean)
        .reduce((text, secret) => text.split(secret).join('[redacted]'), `${result.stdout}\n${result.stderr}`);

    throw new Error(`wp eval-file - failed:\n${redacted.trim()}`);
}

/**
 * Runs a WP-CLI command through wp-env, trying again when wp-env failed before it started the command.
 *
 * Before every command, wp-env asks api.wordpress.org for the latest WordPress version, even with
 * `core` set in .wp-env.json, and stops with a RequestError when that request fails. Nothing has
 * run on the site then, so another try is safe. A command that ran and failed is never repeated.
 *
 * @since TBD
 */
function runWpEnv(args: string[], input?: string): SpawnSyncReturns<string> {
    for (let attempt = 1; ; attempt++) {
        const result = spawnSync('npx', wpEnvArgs(args), {
            encoding: 'utf8',
            input,
            stdio: [input === undefined ? 'ignore' : 'pipe', 'pipe', 'pipe'],
        });

        if (result.error) {
            throw result.error;
        }

        if (result.status === 0 || attempt === 3 || !result.stderr.includes('RequestError')) {
            return result;
        }

        process.stderr.write(`wp-env could not reach api.wordpress.org, trying again (${attempt} of 3 failed).\n`);
        // A blocking pause: the helpers are synchronous.
        Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 2000);
    }
}

function wpEnvArgs(args: string[]): string[] {
    const config = process.env.WP_ENV_CONFIG ? ['--config', process.env.WP_ENV_CONFIG] : [];

    return ['wp-env', ...config, 'run', 'cli', 'wp', ...args];
}

// wp-env wraps the command in status lines of its own; the command's result is the last line that is not one.
function lastLine(output: string): string {
    const lines = output.split('\n').filter((line) => line.trim() && !/^[✔✖ℹ]/.test(line.trim()));

    return lines.pop()?.trim() ?? '';
}

/**
 * `value` as a PHP single-quoted string literal, in which only the backslash and the quote need
 * escaping, for code passed to `wp()` or `wpEvalStdin()`.
 *
 * @since 4.21.1
 */
export function phpString(value: string): string {
    return `'${value.replace(/[\\']/g, '\\$&')}'`;
}

/**
 * Whether the plugin with this slug is active on the wp-env site.
 */
export function isPluginActive(slug: string): boolean {
    // wp() keeps only the last line of output, so the slugs must come back on one line.
    const active = wp('eval', `echo implode(' ', array_map('dirname', (array) get_option('active_plugins', [])));`);

    return active.split(/\s+/).includes(slug);
}

/**
 * Whether the Event Tickets beta feature is turned on.
 */
export function isEventTicketsEnabled(): boolean {
    return wp('eval', 'echo (int) Give\\BetaFeatures\\Facades\\FeatureFlag::eventTickets();') === '1';
}

/*
 * The save helpers below keep what they saved on the site, in an option of their own, rather than
 * reading it out and sending it back: wp-env prints every command it starts, and a saved setting
 * can hold an encrypted gateway key. Each call gets its own option, so tests running at once in
 * other workers never restore each other's values. Each backup also says which helper wrote it and
 * what it covers, so one a run left behind when it was interrupted can be put back without the
 * function that would have restored it.
 */
const BACKUP_PREFIX = 'givewp_e2e_backup_';

function backupOptionName(): string {
    return `${BACKUP_PREFIX}${randomUUID().replace(/-/g, '')}`;
}

/**
 * PHP that defines `$checkWrite($result, $what)`, which stops WP-CLI with an error when an option or
 * meta write failed, so the code that would delete a backup after it never runs and the next global
 * setup can try again. update_option(), delete_option() and the meta functions also return false
 * when there was nothing to change, so only a database error counts as a failed write.
 *
 * @since 4.21.1
 */
export const CHECK_WRITE = `$checkWrite = function ($result, $what) {
    global $wpdb;
    if (false === $result && $wpdb->last_error) {
        WP_CLI::error("Could not write {$what}. Its backup is kept for the next run to put back.");
    }
};`;

/*
 * PHP that defines `$restoreBackup($name)`, which puts back what one backup option recorded and then
 * deletes it. A Give setting is written into `give_settings` directly rather than through
 * give_update_option(), which deletes the key when the value is empty, so a saved 0, '' or false
 * would not come back. update_option() still runs the `pre_update_option_give_settings` filter that
 * keeps Stripe keys encrypted.
 */
const RESTORE_BACKUP = `${CHECK_WRITE}
$restoreBackup = function ($name) use ($checkWrite) {
    $backup = get_option($name);
    switch (is_array($backup) ? ($backup['kind'] ?? '') : '') {
        case 'options':
            foreach ($backup['options'] as $option => $saved) {
                $checkWrite($saved['exists'] ? update_option($option, $saved['value']) : delete_option($option), $option);
            }
            break;
        case 'give_setting':
            $settings = (array) get_option('give_settings', []);
            if ($backup['exists']) {
                $settings[$backup['name']] = $backup['value'];
            } else {
                unset($settings[$backup['name']]);
            }
            $checkWrite(update_option('give_settings', $settings), 'give_settings');
            break;
        case 'user_meta':
            $checkWrite(delete_user_meta($backup['user_id'], $backup['key']), $backup['key']);
            foreach ($backup['exists'] ? (array) $backup['values'] : [] as $value) {
                $checkWrite(add_user_meta($backup['user_id'], $backup['key'], $value), $backup['key']);
            }
            break;
    }
    delete_option($name);
};`;

/**
 * Puts back every backup a save helper left on the site, newest first so the oldest, which holds
 * the value from before any of those runs, is the one that stays.
 *
 * A run stopped before its cleanup leaves its backups behind, and one of them can hold encrypted
 * Stripe keys. Global setup calls this before any worker starts, so no running test's backup is
 * touched.
 *
 * @since 4.21.1
 */
export function restoreLeftoverBackups(): void {
    wp(
        'eval',
        `${RESTORE_BACKUP}
        global $wpdb;
        $names = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC",
            $wpdb->esc_like('${BACKUP_PREFIX}') . '%'
        ));
        foreach ($names as $name) {
            $restoreBackup($name);
        }`
    );
}

function restoreBackup(backup: string): void {
    wp('eval', `${RESTORE_BACKUP} $restoreBackup('${backup}');`);
}

/**
 * Saves the site options `names` as they are now, and returns a function that puts them back:
 * the old value for an option that was set, and no option at all for one that was not.
 *
 * A test that changes site options calls this first and the returned function in its cleanup, so
 * a developer site keeps its own settings after a run.
 *
 * @since 4.21.1 Keep the saved values on the site, in a backup global setup can restore after an interrupted run.
 */
export function saveOptions(...names: string[]): () => void {
    const list = names.map((name) => `'${name}'`).join(', ');
    const backup = backupOptionName();
    wp(
        'eval',
        `$saved = [];
        foreach ([${list}] as $name) {
            $value = get_option($name, null);
            $saved[$name] = $value === null ? ['exists' => false] : ['exists' => true, 'value' => $value];
        }
        add_option('${backup}', ['kind' => 'options', 'options' => $saved], '', false) || WP_CLI::error('Could not save the backup ${backup}.');`
    );

    return () => restoreBackup(backup);
}

/**
 * Sets the Give setting `name`, one key of the `give_settings` option, to `value`, and returns a
 * function that puts it back: the old value, or no key at all when it was not set.
 *
 * One WP-CLI call each way, where `saveOptions('give_settings')` and a write would take two: every
 * call starts a container and boots WordPress, which on a slow runner costs seconds. The old value
 * is kept on the site, in an option of its own, so it never travels on a command line: wp-env
 * prints every command it starts. The new value does, so this is not for credentials; those go
 * through `wpEvalStdin`. The value is written into `give_settings` directly, for the same reason
 * the restore is: give_update_option() would delete the key for 0, '', [] or false.
 *
 * @since 4.21.1
 */
export function setGiveOption(name: string, value: unknown): () => void {
    const backup = backupOptionName();
    // Base64 keeps quotes in the value out of the PHP string it is read from.
    const json = Buffer.from(JSON.stringify(value)).toString('base64');

    wp(
        'eval',
        `${CHECK_WRITE}
        $settings = (array) get_option('give_settings', []);
        add_option('${backup}', ['kind' => 'give_setting', 'name' => '${name}'] + (array_key_exists('${name}', $settings)
            ? ['exists' => true, 'value' => $settings['${name}']]
            : ['exists' => false]), '', false) || WP_CLI::error('Could not save the backup ${backup}.');
        $settings['${name}'] = json_decode(base64_decode('${json}'), true);
        $checkWrite(update_option('give_settings', $settings), 'give_settings');`
    );

    return () => restoreBackup(backup);
}

/**
 * Saves user `userId`'s meta under `key` as it is now, and returns a function that puts it back:
 * every old value, or no meta at all when there was none.
 *
 * @since 4.21.1 Keep the saved values on the site, in a backup global setup can restore after an interrupted run.
 */
export function saveUserMeta(userId: number, key: string): () => void {
    const backup = backupOptionName();
    wp(
        'eval',
        `add_option('${backup}', ['kind' => 'user_meta', 'user_id' => ${userId}, 'key' => '${key}'] + (metadata_exists('user', ${userId}, '${key}')
            ? ['exists' => true, 'values' => get_user_meta(${userId}, '${key}', false)]
            : ['exists' => false]), '', false) || WP_CLI::error('Could not save the backup ${backup}.');`
    );

    return () => restoreBackup(backup);
}

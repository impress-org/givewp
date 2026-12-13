import {randomUUID} from 'crypto';
import {execFileSync} from 'child_process';

/**
 * Runs a WP-CLI command in the wp-env site this checkout started and returns its last line of output.
 *
 * Some fixtures have no REST route: a legacy (v2) donation form is a post with protected meta, and
 * Give's settings are one option nobody exposes. WP-CLI is what wp-env offers for those, and it
 * talks to the environment `npm run env:start` created here - not to whatever `WP_BASE_URL` points
 * at. `WP_ENV_CONFIG` names another wp-env config, such as the `.wp-env.json` give-qa writes for a
 * stack, for a run against a site this checkout did not start.
 *
 * @since TBD Read WP_ENV_CONFIG to reach a wp-env site started from another config.
 */
export function wp(...args: string[]): string {
    return lastLine(
        execFileSync('npx', wpEnvArgs(args), {
            encoding: 'utf8',
            stdio: ['ignore', 'pipe', 'inherit'],
        })
    );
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
 * @since TBD
 */
export function wpEvalStdin(php: string, secrets: string[] = []): string {
    try {
        return lastLine(execFileSync('npx', wpEnvArgs(['eval-file', '-']), {encoding: 'utf8', input: php, stdio: 'pipe'}));
    } catch (error: any) {
        const output = `${error.stdout ?? ''}\n${error.stderr ?? ''}`;
        const redacted = secrets.filter(Boolean).reduce((text, secret) => text.split(secret).join('[redacted]'), output);

        throw new Error(`wp eval-file - failed:\n${redacted.trim()}`);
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
 * @since TBD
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
 * other workers never restore each other's values.
 */
function backupOptionName(): string {
    return `givewp_e2e_backup_${randomUUID().replace(/-/g, '')}`;
}

/**
 * Saves the site options `names` as they are now, and returns a function that puts them back:
 * the old value for an option that was set, and no option at all for one that was not.
 *
 * A test that changes site options calls this first and the returned function in its cleanup, so
 * a developer site keeps its own settings after a run.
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
        add_option('${backup}', $saved, '', false);`
    );

    return () => {
        wp(
            'eval',
            `foreach ((array) get_option('${backup}', []) as $name => $option) {
                $option['exists'] ? update_option($name, $option['value']) : delete_option($name);
            }
            delete_option('${backup}');`
        );
    };
}

/**
 * Sets the GiveWP setting `name`, one key of the `give_settings` option, to `value`, and returns a
 * function that puts it back: the old value, or no key at all when it was not set.
 *
 * One WP-CLI call each way, where `saveOptions('give_settings')` and a write would take two: every
 * call starts a container and boots WordPress, which on a slow runner costs seconds. The old value
 * is kept on the site, in an option of its own, so it never travels on a command line: wp-env
 * prints every command it starts. The new value does, so this is not for credentials; those go
 * through `wpEvalStdin`.
 *
 * @since TBD
 */
export function setGiveOption(name: string, value: unknown): () => void {
    const backup = backupOptionName();
    // Base64 keeps quotes in the value out of the PHP string it is read from.
    const json = Buffer.from(JSON.stringify(value)).toString('base64');

    wp(
        'eval',
        `$settings = (array) get_option('give_settings', []);
        add_option('${backup}', array_key_exists('${name}', $settings) ? ['exists' => true, 'value' => $settings['${name}']] : ['exists' => false], '', false);
        give_update_option('${name}', json_decode(base64_decode('${json}'), true));`
    );

    return () => {
        wp(
            'eval',
            `$old = get_option('${backup}');
            if (is_array($old)) {
                $old['exists'] ? give_update_option('${name}', $old['value']) : give_delete_option('${name}');
                delete_option('${backup}');
            }`
        );
    };
}

/**
 * Saves user `userId`'s meta under `key` as it is now, and returns a function that puts it back:
 * every old value, or no meta at all when there was none.
 */
export function saveUserMeta(userId: number, key: string): () => void {
    const backup = backupOptionName();
    wp(
        'eval',
        `add_option('${backup}', metadata_exists('user', ${userId}, '${key}')
            ? ['exists' => true, 'values' => get_user_meta(${userId}, '${key}', false)]
            : ['exists' => false], '', false);`
    );

    return () => {
        wp(
            'eval',
            `$saved = get_option('${backup}');
            if (is_array($saved)) {
                delete_user_meta(${userId}, '${key}');
                foreach ($saved['exists'] ? (array) $saved['values'] : [] as $value) {
                    add_user_meta(${userId}, '${key}', $value);
                }
                delete_option('${backup}');
            }`
        );
    };
}

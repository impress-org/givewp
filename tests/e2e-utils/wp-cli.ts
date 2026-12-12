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

/**
 * Saves the site options `names` as they are now, and returns a function that puts them back:
 * the old value for an option that was set, and no option at all for one that was not.
 *
 * A test that changes site options calls this first and the returned function in its cleanup, so
 * a developer site keeps its own settings after a run.
 */
export function saveOptions(...names: string[]): () => void {
    const list = names.map((name) => `'${name}'`).join(', ');
    const saved = wp(
        'eval',
        `$saved = [];
        foreach ([${list}] as $name) {
            $value = get_option($name, null);
            $saved[$name] = $value === null ? ['exists' => false] : ['exists' => true, 'value' => $value];
        }
        echo base64_encode(serialize($saved));`
    );

    return () => {
        wp(
            'eval',
            `foreach (unserialize(base64_decode('${saved}')) as $name => $option) {
                $option['exists'] ? update_option($name, $option['value']) : delete_option($name);
            }`
        );
    };
}

/**
 * Saves user `userId`'s meta under `key` as it is now, and returns a function that puts it back:
 * every old value, or no meta at all when there was none.
 */
export function saveUserMeta(userId: number, key: string): () => void {
    const saved = wp(
        'eval',
        `echo base64_encode(serialize(metadata_exists('user', ${userId}, '${key}')
            ? get_user_meta(${userId}, '${key}', false)
            : null));`
    );

    return () => {
        wp(
            'eval',
            `$values = unserialize(base64_decode('${saved}'));
            delete_user_meta(${userId}, '${key}');
            foreach ((array) $values as $value) {
                add_user_meta(${userId}, '${key}', $value);
            }`
        );
    };
}

import {existsSync, readFileSync} from 'fs';
import path from 'path';

/**
 * The URL wp-env is serving on.
 *
 * This suite is written for CI, where the workflow starts wp-env on the port declared in
 * `.wp-env.json` and nothing else is in play. Reading that port here rather than hardcoding it
 * keeps the two from drifting apart. `WP_BASE_URL` overrides everything, which is what a local
 * run against a different port, host, or TLS proxy uses. `WP_ENV_CONFIG` names the config the
 * WP-CLI fixtures run through, so its port is read too: the browser and the fixtures then reach
 * the same site.
 */
function resolveBaseUrl(): string {
    if (process.env.WP_BASE_URL) {
        return process.env.WP_BASE_URL;
    }

    const configPath = process.env.WP_ENV_CONFIG ?? path.join(process.cwd(), '.wp-env.json');
    const port = existsSync(configPath) ? JSON.parse(readFileSync(configPath, 'utf8'))?.port : null;

    return `http://localhost:${port ?? 8888}`;
}

export const WP_BASE_URL = resolveBaseUrl();

/*
 * `@wordpress/e2e-test-utils-playwright` reads `WP_BASE_URL` off the environment once, at module
 * load, and otherwise defaults to wp-env's tests environment on port 8889. The `baseURL` passed to
 * `RequestUtils.setup()` does not reach it, so REST API discovery would go to 8889 no matter what
 * the rest of the suite is pointed at. Write the resolved URL back so both agree. Playwright loads
 * playwright.config, which imports this module, before any spec in every process.
 */
process.env.WP_BASE_URL = WP_BASE_URL;

/*
 * Node keeps certificate checks on for every request the suite makes, local runs included.
 * `RequestUtils` builds its own request context with no way to pass `ignoreHTTPSErrors`, so a local
 * TLS proxy with a self-signed certificate needs Node to trust its root certificate through
 * NODE_EXTRA_CA_CERTS, as add-on CI does. Turning verification off for the process instead would
 * also turn it off for the gateway helpers, which send sandbox secret keys to the processors' APIs.
 */

/**
 * Fails naming every variable in `names` that is not set, for a gateway sandbox test that cannot run
 * without them.
 *
 * @since TBD
 */
export function requireEnv(names: readonly string[]): void {
    const missing = names.filter((name) => !process.env[name]);

    if (missing.length) {
        throw new Error(
            `Missing ${missing.join(', ')}. Set them in .env.e2e or the environment, as "Gateway sandbox tests" in docs/testing.md describes.`
        );
    }
}

export const STORAGE_STATE_PATH =
    process.env.STORAGE_STATE_PATH ?? path.join(process.cwd(), 'artifacts/storage-states/admin.json');

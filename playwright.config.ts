import {existsSync} from 'fs';
import {defineConfig, devices} from '@playwright/test';
import {STORAGE_STATE_PATH, WP_BASE_URL} from './tests/e2e-utils/environment';

/*
 * Gateway sandbox credentials can live in a gitignored .env.e2e (see .env.e2e.example). Node does not
 * overwrite a variable the environment already has, so a value from the shell or CI wins.
 */
if (existsSync('.env.e2e')) {
    process.loadEnvFile('.env.e2e');
}

// Tests that pay through a real gateway sandbox carry this tag and run only in the gateways project.
const GATEWAY = /@gateway/;

/*
 * A run that holds gateway sandbox credentials records no video, screenshot or trace: the uploaded
 * failure artifacts of a public repository are readable by anyone, and a page that shows a stored
 * key would put it in them.
 */
const RECORDS_PAGES = !Object.entries(process.env).some(
    ([name, value]) =>
        value &&
        /^(GIVE_E2E_)?(STRIPE|PAYPAL|SQUARE|GOCARDLESS|PAYSTACK|PAYFAST|RAZORPAY|AUTHNET|PLAID|BRAINTREE|BLINK)_/.test(name)
);

export default defineConfig({
    testDir: './tests/e2e',
    timeout: 60_000,
    retries: process.env.CI ? 2 : 0,
    /*
     * GiveWP's admin screens share one site's options and database, so parallel workers would see
     * each other's state. Revisit per-worker isolation when the suite grows enough to need it.
     */
    workers: 1,
    reporter: process.env.CI ? 'github' : 'list',
    globalSetup: './tests/e2e-utils/global-setup.ts',
    outputDir: './artifacts/test-results',
    use: {
        baseURL: WP_BASE_URL,
        // Local environments that terminate TLS in front of wp-env use a self-signed certificate.
        ignoreHTTPSErrors: true,
        storageState: STORAGE_STATE_PATH,
        /*
         * retain-on-failure still records every test and discards the passing ones, which costs
         * CPU on a runner where WordPress is the bottleneck. on-first-retry records only the rerun
         * of a test that already failed, and CI retries twice, so failures still ship a video and trace.
         */
        video: RECORDS_PAGES ? 'on-first-retry' : 'off',
        screenshot: RECORDS_PAGES ? 'only-on-failure' : 'off',
        trace: RECORDS_PAGES ? 'on-first-retry' : 'off',
    },
    projects: [
        {
            name: 'chromium',
            grepInvert: GATEWAY,
            use: {...devices['Desktop Chrome']},
        },
        {
            name: 'headed',
            grepInvert: GATEWAY,
            use: {...devices['Desktop Chrome'], headless: false, launchOptions: {slowMo: 800}},
        },
        {
            // Each test makes a real sandbox payment, so this runs in one browser only.
            name: 'gateways',
            grep: GATEWAY,
            use: {...devices['Desktop Chrome']},
        },
    ],
});

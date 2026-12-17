# Testing

GiveWP has two test suites. They cover different failure modes and neither replaces the other.

| Suite | Runs | Command | CI |
|:--|:--|:--|:--|
| PHPUnit | PHP, in-process, against the WordPress test library | `composer test` | `.github/workflows/wordpress.yml` |
| Playwright | A real browser against a real WordPress install | `npm run test:e2e` | `.github/workflows/tests-e2e.yml` |

## PHPUnit

The bulk of the coverage. Models, repositories, actions, REST routes, migrations — anything whose
behavior can be asserted without a browser belongs here, because it runs in seconds and fails with
a stack trace pointing at the line.

Setup and conventions are in [tests/README.md](../tests/README.md).

`composer test` runs the suite through [paratest](https://github.com/paratestphp/paratest), one
worker per CPU core. Each worker bootstraps WordPress under its own table prefix (`wptests1_`,
`wptests2_`, ...) taken from the `TEST_TOKEN` environment variable paratest sets, so workers never
see each other's rows. Two things follow from that: every test file must contain a class whose name
matches the file name, because PHPUnit's single-file loader is strict about it, and anything that
hardcodes `wptests_` must use `$wpdb->prefix` instead. `composer test:serial` runs plain PHPUnit in
one process; use it with `--filter`, which paratest does not support in this mode, and when debugging.

The host run uses WordPress trunk from the `wordpress/wordpress` dev dependency, which is
`wordpress-develop`. `composer.json` declares it as an inline package pointing at the zip of one
commit, because the alternatives cost more than they give: a `git` repository clones the full
history, about a gigabyte, in every CI job, and a `vcs` one needs a GitHub token for any
`composer require` or `composer update`. To move to a newer trunk, change the commit hash in both
places in that package definition and run `composer update wordpress/wordpress`.

### Running in wp-env

`npm run test:php` and `npm run test:php:serial` run the same two commands inside a wp-env `cli`
container, on its PHP, its database and its WordPress. The host still needs `composer install` and
`npm install` to have been run, and Docker, but no database and no WordPress checkout of its own.
The serial script passes its arguments on to PHPUnit, apart from the few wp-env claims for itself
(`--debug`, `--config`, `--help`, `--version`):

```bash
npm run env:test:start
npm run test:php
npm run test:php:serial -- --filter TestDonationRepository
```

The tests get a wp-env instance of their own, described by `.wp-env.test.json` and reached through
`npm run env:test -- <command>`. wp-env keeps a separate set of containers per config file, so this
one starts, stops and changes version without touching the development site from `.wp-env.json`.
It mounts the checkout at `wp-content/plugins/give` and does not activate it: the test bootstrap
loads GiveWP itself, and the fixed path keeps the scripts independent of what the checkout
directory is called.

`tests/bootstrap.php` picks the environment by what exists on disk. Inside the container
`/wordpress-phpunit`, the test library wp-env downloads for the WordPress version it installed, is
present, so `Give\Tests\Config\WpEnv` wins and loads `tests/wp-tests-config.wp-env.php`. That file
is committed rather than copied from a template, and it is not the `wp-tests-config.php` wp-env
writes itself, which has one table prefix for every process where paratest needs one per worker.

The credentials and paths in that file are written out, not read from the container's environment.
Paratest starts its workers with only the variables it sets itself, so anything read with `getenv()`
is there in a serial run and gone in a parallel one.

The container fixes what the host leaves to chance. PHP is wp-env's, not whatever the host has
drifted to, and it is one variable away from the oldest version GiveWP supports:

```bash
WP_ENV_PHP_VERSION=7.4 npm run env:test:start
WP_ENV_CORE=https://wordpress.org/wordpress-6.9.zip npm run env:test:start
```

The test library follows the WordPress version. Start again without the variable to go back.
`npm run env:test -- start --xdebug` turns on step debugging.

The `afterStart` script in `.wp-env.test.json` sets `innodb_flush_log_at_trx_commit=2`, which stops
InnoDB syncing its log to disk after every transaction. The database is disposable and the suite
commits thousands of times; the setting took the parallel run from about 85 seconds to about 75.

Only core is mounted, as in CI, so the tests that need an add-on beside it skip themselves. To run
them, or an add-on's own suite, mount the whole plugins directory from a gitignored
`.wp-env.test.override.json`:

```json
{"mappings": {"wp-content/plugins": "../"}}
```

`@wordpress/env` is pinned to an exact version. The images it builds are part of the test
environment, and versions before 11.15.0 can no longer build the PHP 7.4 image now that Debian
bullseye has left the main mirrors.

The database is whatever wp-env ships, currently `mariadb:lts`, with no option to change it.

### CI

`.github/workflows/wordpress.yml` runs the suite twice over. `test` runs it on the runner against
MySQL 5.7 and 8.0 service containers. `test-mariadb` runs `npm run test:php` in wp-env, which is
both the MariaDB coverage and the check that the local command keeps working. Each crosses PHP 7.4
and 8.4 with two WordPress versions: `latest`, and `minimum`, which both jobs read from the
"Requires at least" line of `readme.txt`. Raising that line is all it takes to move the floor.

Both jobs build `vendor/` with Composer on PHP 7.4, the release PHP, and cache it. The key is
`composer.json`, `composer.lock` and `bin/strauss-installar.sh`, so a cache hit skips the PHP 7.4
setup and the install. `test-mariadb` then rebuilds Composer's class map in the container, because
the cached one lists the classes of the commit that saved it.

Add-ons run this same suite against core: an add-on's `tests/bootstrap.php` requires GiveWP's
autoloader from the sibling directory and hands its main plugin file to
`Give\Tests\Framework\Addons\Bootstrap`, which loads the add-on on `muplugins_loaded` and then
defers to core's `tests/bootstrap.php`. In CI the shared
`impress-org/givewp-github-actions/.github/workflows/addon-tests.yml` workflow checks out the
GiveWP branch named by its `givewp_branch` input, so an add-on can be tested against `develop`
before core ships.

## Playwright

E2E tests live in `tests/e2e/` and run against a WordPress install started by
[`wp-env`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/).

**This suite is written for CI.** It exists to catch what PHPUnit structurally cannot see: assets
that fail to enqueue, React apps that fail to mount, and v3 REST requests that error only once a
real browser makes them with a real nonce. Running it locally is supported and useful while writing
a spec, but the environment it is designed against is the clean install the workflow builds.

Keep the specs thin. A browser test that asserts something a PHPUnit test could have asserted is a
slow test with a worse failure message.

### Layout

**One spec file per screen**, named for the screen, holding everything that screen is covered for:
`campaigns.spec.ts`, `donation-details.spec.ts`, `donation-forms.spec.ts`, `donations-list.spec.ts`,
`donor-dashboard.spec.ts`, `donor-details.spec.ts`, `donors-list.spec.ts`, `form-builder.spec.ts`, `forms-list.spec.ts`,
`legacy-donation-forms.spec.ts`, `onboarding-wizard.spec.ts`, `reports.spec.ts`, `tools-logs.spec.ts`,
`tools-migrations.spec.ts`. `blocks-and-shortcodes.spec.ts` holds the front-end pages that show one block or
shortcode each, and `roles.spec.ts` what each Give role reaches in wp-admin.
The shared list filters follow the same rule: each screen's filter tests sit in that screen's file.

A v3 donation form is two screens, not one: the form builder that edits it in wp-admin and the
form itself on the front end. They share a subject and nothing else - different apps, different
users, different failures - so they get a file each.

New coverage goes in the file for the screen it exercises. Grouping by the kind of assertion
instead — every screen's mount check in one file, every screen's REST check in another — puts one
screen's coverage in as many files as there are kinds of assertion, so nothing tells you what a
screen is actually covered for, and each new kind adds a file that re-lists every screen.
`test.describe` already groups within a file, which is where that grouping belongs.

`admin-pages.spec.ts` is the deliberate exception. It is a breadth-first smoke suite — each admin
screen that mounts a React app, one assertion each — and its job is to be pointed at environments
core does not control, which is what the add-on plan below builds on. Screens with a spec file of
their own are not repeated in it.

Shared helpers live in `tests/e2e-utils/`, the `@givewp/e2e-utils` package, which specs import as `@givewp/e2e-utils/<file>`. `e2e-utils/campaign.ts` creates a campaign over the v3 REST
API and hands back the donation form that came with it, so a spec that needs a v3 form makes its own
rather than depending on what a site already has. `e2e-utils/form.ts` reads and writes that form over
`givewp/v3/form/<id>` - the same route the builder saves through - which is how a donor-facing spec
sets up the variation it needs without driving the builder to get there. `e2e-utils/donation-form.ts`
holds the embed iframe locator and the steps every donating spec repeats. `e2e-utils/rest.ts` records the REST calls a page makes and
asserts it reached the route it owns with nothing failing. `e2e-utils/legacy-form.ts` creates a v2 form
and enables a gateway for it through `e2e-utils/wp-cli.ts`, because neither has a REST route: a v2 form
is a post with protected meta, and Give's settings are one option. `e2e-utils/donation.ts` records a
completed test donation the same way, because the REST route that creates one wants a donor and no
route creates a donor; the list and details specs use it so they do not drive the donate flow for each
donation they need. `e2e-utils/subscription.ts` records a donor with a subscription and one renewal, for
the screens that have to label a renewal. `e2e-utils/async-select.ts` picks an option from the admin's searchable dropdowns,
whose options carry no `role=option`. `e2e-utils/list-table.ts` finds the rows, chips and popovers of the
admin list screens and holds the list filter helpers their specs share. WP-CLI runs in the wp-env this
checkout started, so those fixtures assume `WP_BASE_URL` points at it. Assert on that traffic rather than on
rendered records: a wrong route, a missing nonce, or a response shape the client no longer unwraps
all produce a page that builds and mounts cleanly and then shows nothing.

### Donations need the Test Donation gateway

Every spec that completes a donation pays with Test Donation (`manual`), the only gateway that can
finish one without an account somewhere else. It is enabled on a fresh install, so CI has it. A
developer site that has turned it off skips those tests rather than failing them - the message says
so. Turn it back on under Give > Settings > Payment Gateways to run them locally.

The offsite path is different: the donor leaves the site and comes back to a signed gateway route,
and no gateway that ships enabled does that. `legacy-donation-forms.spec.ts` pays with Test Gateway
(Offsite), whose "offsite" page is the return route itself. It only registers when
`GIVEWP_ENABLE_TEST_OFFSITE_GATEWAY` is defined, which `.wp-env.json` does for the environment the
suite runs against and nothing else should.

### Email and PHP errors

wp-env has no mail server. `.wp-env.json` maps `tests/e2e-utils/mu-plugins` over the site's
mu-plugins. The mail catcher there keeps each email in an option instead of sending it, and
`e2e-utils/mail.ts` reads them back. A site without the file skips the email tests. Each test finds
its own email by something only its donation has, such as the donor's address or the form's title,
so nothing is cleared between tests.

**`npm run env:start` catches all of the site's mail too**, since it uses the same `.wp-env.json`. The
catcher answers `pre_wp_mail`, which returns before `phpmailer_init`, so an SMTP plugin or a Mailpit
setup you point the site at receives nothing. To send mail again, set the constant in your
`.wp-env.override.json` and restart wp-env; the email tests then skip:

```json
{"config": {"GIVEWP_E2E_SEND_MAIL": true}}
```

If your override maps a folder of your own over `wp-content/mu-plugins`, it replaces that folder and
the email tests skip. Copy `tests/e2e-utils/mu-plugins/givewp-e2e-mail-catcher.php` into your folder
to keep them. The catcher sits in a folder of its own, not mapped in as a single file, because Docker
Desktop on macOS refuses to mount a file inside wp-env's WordPress folder, and wp-env then fails to
start.

A PHP notice shows on the page only while `WP_DEBUG_DISPLAY` is on, and CI turns that off when it
installs add-ons. `.wp-env.json` turns `WP_DEBUG_LOG` on, so a local site's `wp-content/debug.log` grows
as you use it; set `"WP_DEBUG_LOG": false` in your override's `config` to stop it. `e2e-utils/php-errors.ts`
reads what was logged while a page rendered: with no add-ons active every new line fails the test;
with add-ons (`E2E_ADDONS`) only Give's lines do, meaning lines from its files, the `give` text
domain's too-early translation notice and its own deprecation notices. A database error fails the
test either way. On a site that logs nowhere readable, only the page is checked, and the test notes that the log was not.

### Gateway sandbox tests

A few specs pay through a real gateway's sandbox instead of Test Donation. They carry the
`@gateway` tag and run only in the `gateways` Playwright project, so `npm run test:e2e` never lists
them and never needs a key.

Each also carries the tag of its gateway, and each gateway has its own script:

```bash
npm run test:e2e:stripe     # tests tagged @stripe
npm run test:e2e:paypal     # tests tagged @paypal
npm run test:e2e:gateways   # all of them
```

They run in Chrome only, since every test makes a real sandbox payment, and need only the variables
of the gateway they pay through. A bare `npx playwright test` runs every project, the gateways one
included. A test whose variables are missing fails with their names instead of skipping. CI does not
run them yet.

The variables:

- `GIVE_E2E_STRIPE_ACCOUNT_ID`: the Stripe account connected through Give Connect, `acct_...`.
- `GIVE_E2E_STRIPE_PUBLISHABLE_KEY`: its test-mode publishable key, `pk_test_...`.
- `GIVE_E2E_STRIPE_SECRET_KEY`: its test-mode access token, `sk_test_...` or `rk_test_...`.
- `GIVE_E2E_PAYPAL_CLIENT_ID` and `GIVE_E2E_PAYPAL_CLIENT_SECRET`: the REST app credentials of a
  PayPal sandbox business account that can take card payments.
- `GIVE_E2E_PAYPAL_MERCHANT_ID`: that account's merchant id.
- `GIVE_E2E_PAYPAL_BUYER_EMAIL` and `GIVE_E2E_PAYPAL_BUYER_PASSWORD`: a PayPal sandbox personal
  account, which the PayPal button test logs in with at PayPal.

Provide them in one of three ways. With a site running (see "Running locally" below, or a give-qe
site with `WP_BASE_URL` and `WP_ENV_CONFIG` set as in "Using the helpers outside this suite"):

1. Copy `.env.e2e.example` to `.env.e2e` at the repository root and fill it in. It is gitignored,
   and the suite loads it when it exists. A variable already set in the environment
   wins over the file.
2. Export them in your shell. Keys typed on a command line stay in your shell history, so prefer an
   env file your shell loads, such as `set -a; . ~/give-e2e.env; set +a`, kept out of the repository.
3. On the Give team, the values live in the 1Password vault `Give QA sandboxes`, and give-qe's
   `sandbox.env.tpl` maps them to these names. With the 1Password CLI signed in:

   ```bash
   op run --env-file <give-qe>/sandbox.env.tpl -- npm run test:e2e:stripe
   ```

The helpers refuse live keys, and refuse to send a secret key to a processor with
`NODE_TLS_REJECT_UNAUTHORIZED=0`; a local HTTPS site is trusted with `NODE_EXTRA_CA_CERTS` instead,
as "Running locally" describes.

#### Stripe

`stripe-sandbox.spec.ts` pays v3 forms with Stripe's 4242 test card in the Stripe Payment Element,
through to a completed donation, and v2 forms with Stripe's card fields and Stripe Checkout's modal.

It takes a Give Connect account, not plain API keys, because that is how real sites connect and the
only kind Stripe takes Give's platform fee on: Give adds the fee on unlicensed sites, and Stripe
rejects it on a payment that is not made for a connected account.

`e2e-utils/stripe.ts` saves the account as the site's default Stripe account, enables the Payment Element
for v3 forms, and puts every setting it changed back after the run. Global setup puts them back too,
for a run that was stopped before its cleanup. The keys never go on a command
line: wp-env prints every WP-CLI command it starts, so they reach PHP over the STDIN of
`wp eval-file -` (`wpEvalStdin()`), never through `wp()`. They are saved with `give_update_option()`,
which encrypts the secret key as the settings screen does. Nothing opens the Stripe settings screen,
and the spec records no trace, because a trace keeps the page's HTML and the form carries the
publishable key. Stripe cannot reach a local site, so the spec fetches the `payment_intent.succeeded`
event from Stripe and posts it to the webhook listener itself; the listener fetches the event again
with the site's own key before it completes the donation. The v2 card fields and Checkout modal
confirm the PaymentIntent while the form submits, so they complete without the webhook.

Tests tagged `@webhook` change something at Stripe, such as a refund made in Stripe, and wait for
Stripe's own event to reach the site. They skip unless `GIVE_E2E_STRIPE_WEBHOOKS` is set, which says
the Stripe CLI is forwarding the account's events to the site's listener. The listener trusts only
the event id and checks no signature, so the CLI's signing secret is not needed. Locally, start the
forwarder in one terminal, with a test-mode key of the account itself in `STRIPE_API_KEY` (the CLI
reads it there, so it stays off the command line; Stripe refuses it the Give Connect access token), and the events Give subscribes an endpoint to (`WebhookTarget::REQUIRED_EVENTS`;
`tests-e2e.yml` has the list):

```bash
stripe listen --events charge.refunded,payment_intent.succeeded,invoice.payment_succeeded \
    --forward-to 'http://localhost:8888/?give-listener=stripe'
```

Once it prints `Ready!`, run the tests in a second terminal:

```bash
GIVE_E2E_STRIPE_WEBHOOKS=1 npm run test:e2e:stripe
```

With the forwarder on, the other Stripe tests wait for Stripe's events to complete their donations
instead of posting the events themselves.

#### PayPal

`paypal-sandbox.spec.ts` pays v2 and v3 forms with PayPal Donations' card fields, and a v3 form with
the PayPal button.

Its PayPal Standard test is the exception: it needs no account, carries no tag and runs in
`npm run test:e2e`. It stops the donor at the hand-off to PayPal and checks what the site sent.

`e2e-utils/paypal.ts` saves the account the way PayPal's onboarding does when it returns to the
site, over `wpEvalStdin()` like the Stripe keys, because onboarding itself needs a person at PayPal's
screens. Onboarding is also where the site learns the account's email, which every order names as
its payee, so the helper reads it off an order it creates and never pays. The spec records no video
or screenshot, because PayPal's popup shows the buyer's email.

### CI

`.github/workflows/tests-e2e.yml` installs Composer and npm dependencies, runs `npm run build`,
starts wp-env on the port in `.wp-env.json`, and runs the suite. On pull requests and pushes the
suite is split over five shards (`--shard=1/5` and so on), each on its own runner with its own
site, because the tests on one site run one at a time. A job named `e2e`, which the branch ruleset
requires, passes only when every shard does. Failure artifacts (screenshot, video, trace) upload
on failure. Open a trace with `npx playwright show-trace <path to trace.zip>`.

### Running locally

```bash
# First time only
npm install
composer install
npx playwright install chromium

npm run build       # the admin screens under test are React apps served from build/
npm run env:start
npm run test:e2e
```

`npm run test:e2e:headed` opens a visible Chrome window with each action slowed to 800ms.
`npm run test:e2e:ui` opens Playwright's time-travel viewer, which lets you step through a run and
see a screenshot at every action.

If your wp-env is not on the port in `.wp-env.json` — a `.wp-env.override.json`, a TLS proxy in
front of it, `--auto-port` picking something else — point the run at it:

```bash
WP_BASE_URL=https://give.wpenv.net:9443 npm run test:e2e
```

Over HTTPS with a certificate from a local CA, also point `NODE_EXTRA_CA_CERTS` at that CA's root
certificate. The browser ignores certificate errors, but `RequestUtils` builds its own request
context with no way to pass `ignoreHTTPSErrors`, so without it the login fails before any spec runs.
The suite never turns Node's certificate check off, because the gateway helpers send sandbox secret
keys to the processors' APIs from the same process. Add-on CI trusts its proxy's root certificate
the same way (below). For Caddy's local CA on macOS:

```bash
NODE_EXTRA_CA_CERTS="$HOME/Library/Application Support/Caddy/pki/authorities/local/root.crt" \
    WP_BASE_URL=https://give.wpenv.net:9443 npm run test:e2e
```

### Two things the setup handles for you

- `@wordpress/e2e-test-utils-playwright` reads `WP_BASE_URL` from the environment once at module
  load and otherwise defaults to `http://localhost:8889`, wp-env's tests environment. The `baseURL`
  passed to `RequestUtils.setup()` never reaches it, so REST API discovery would go to 8889
  regardless of what the rest of the suite targets. `tests/e2e-utils/environment.ts` writes the resolved
  URL back into `process.env` to keep the two in agreement.
- A WordPress install answering on the expected port is not necessarily the one under test. If
  another wp-env environment holds the port, every spec would run green against an unrelated site.
  `global-setup.ts` checks that the REST API exposes the `givewp/v3` namespace and fails with that
  explanation if it does not. Seeing that error means `npm run env:start` picked a different port —
  `env:start` passes `--auto-port` so it can step aside from a busy one — and the run needs
  `WP_BASE_URL`.

### Writing tests

Specs use `@wordpress/e2e-test-utils-playwright`, which supplies the `admin`, `page`, and
`requestUtils` fixtures. `tests/e2e-utils/global-setup.ts` logs in once and saves the session to
`artifacts/storage-states/admin.json`, so no spec pays for a login.

Assertions should not depend on the site's data. CI runs against a fresh install; a developer runs
against whatever their wp-env site accumulated. Assert on structure — a root element, a page
heading, a form field — not on a row count or an empty state, unless the test seeds that state
itself through `requestUtils.rest()`.

## Playground previews

Every pull request gets a "WordPress Playground Preview" comment from
`.github/workflows/playground-preview.yml`. Its links open a throwaway WordPress in the browser,
running the pull request's build, logged in and opened on the Campaigns screen. The preview is rebuilt
on every push, and the build takes several minutes.

The workflow is a short caller of the shared one in
[stellarwp/plugin-toolbox](https://github.com/stellarwp/plugin-toolbox/blob/main/.github/workflows/playground-preview.yml).
The zip is the same dev build the packaging bot makes: the shared StellarWP `zip.yml` workflow
builds it with pup and puts it in the public zip bucket, and the links' blueprint points at that
file through the same `evnt.is/test-zip` link the bot posts to Slack. Nothing is hosted anywhere
new, and a branch the bot already packaged is not built twice. Pull requests from forks get no
preview, because they cannot see the bucket credentials. The caller passes the bucket secrets one by
one, because `secrets: inherit` does not work across organizations. The toolbox's
[playground-preview README](https://github.com/stellarwp/plugin-toolbox/blob/main/.github/actions/playground-preview/README.md)
describes every input and the blueprint rules. The caller pins a toolbox
commit, like GiveWP's other toolbox calls, so a toolbox change reaches GiveWP when that commit is
bumped.

While the zip builds, the same comment says "building", so the links of an older push are never left
on the pull request. If the build fails, it says "failed" with a link to the run. When the build is
done, the comment is a short list with icons: a heading with the commit, a time badge, and three
links: an empty site, a site with sample data, and the zip.

The two sites are two blueprint files in `.github/playground/`, one link each. The caller lists them
in `blueprints:`, `{{ZIP_URL}}` in each file becomes the link to the pull request's zip, and
`meta.title` is the link's label. `blueprint-sample-data.json` also installs the
[Give Data Generator](https://github.com/impress-org/give-data-generator) release and runs
`wp give-data donations 100 --campaigns=3` before opening, with the site switched to test mode so
the Donations and Donors screens show what it made. It takes a few minutes longer to open. To
change what a preview does, edit these files; to try one, paste its JSON, with `{{ZIP_URL}}`
replaced by a zip link and the `meta` object removed (Playground's schema wants an `author` in it),
into the [Playground Blueprint Builder](https://playground.wordpress.net/builder/builder.html).

`.wordpress-org/blueprints/blueprint.json` is the same blueprint pointed at the WordPress.org
release. It gives the plugin page its Live Preview button.

Playground runs on SQLite, not MySQL, with no cron, email or outside payment gateways. The core
flows work there: the Playwright specs for campaigns, donation forms and the admin screens pass
against it. It is for looking at a change, not for gateway or database work.

## Plugin Check

`.github/workflows/plugin-check.yml` runs WordPress.org's Plugin Check on every pull request with
[`wordpress/plugin-check-action`](https://github.com/WordPress/plugin-check-action), against the
plugin as the release ships it: pup builds and packages the zip with `.puprc` and `.distignore`,
and the action checks the unzipped `give` folder. Every category runs, except the five runtime checks
(in `performance`). They boot WordPress with a scratch table prefix, GiveWP's custom tables do not
exist under it, and the whole run dies with `Error: Database Query` (SOFT-4567). The five are listed in
`.plugin-check.json`, which CI and a local run both read. Remove them there once that is solved.

The workflow is a short caller of the shared one in
[stellarwp/plugin-toolbox](https://github.com/stellarwp/plugin-toolbox/blob/main/.github/workflows/plugin-check.yml),
so the build, the check, the comment and the baseline logic are the same for every plugin. What is
GiveWP's own is in the caller's `with:`: the plugin folder `give`, the pup version, the runner and the
webpack cache path. The excluded checks are in `.plugin-check.json`. The toolbox's
[plugin-check-report README](https://github.com/stellarwp/plugin-toolbox/blob/main/.github/actions/plugin-check-report/README.md)
describes every input, and how the comparison and the baseline work. The caller pins a toolbox
commit, like GiveWP's other toolbox calls, so a toolbox change reaches GiveWP when that commit is
bumped.

The shared workflow has these jobs. They show in GiveWP as `plugin-check / Plugin Check start`,
`plugin-check / Plugin Check plan`, `plugin-check / Plugin Check run (head)` and
`plugin-check / Plugin Check`. With no baseline file there is also
`plugin-check / Plugin Check run (base)`:

- **Plugin Check start** posts the "in progress" comment.
- **Plugin Check plan** decides whether the target branch has to be built too (see below).
- **Plugin Check run (head)** builds the zip and runs the action. It has a read-only token, because it runs
  a third-party action. The action also tries to post its own comment, and with this token that
  fails (the log shows "Failed to post PR comment"), so the only comment is the shared workflow's.
- **Plugin Check** (the check to watch) compares the results with the baseline and replaces the
  comment with the result.

GiveWP still has known problems, fixed ticket by ticket, and the action fails on any error. So the
last job counts instead: it counts errors and warnings per rule code and compares them with the
baseline:

- a rule with more errors than the baseline fails the check;
- a rule with more warnings only gets a notice;
- a rule with fewer errors or warnings passes.

On pull requests from this repository the comment is short: totals, the top rules that went up, and
links. Pull requests from forks get no comment (their token is read-only), but the job summary shows
the same text. The full results are in the `plugin-check-report` artifact (the raw results and a
`baseline.json` made from them).

**The baseline** is `.plugin-check-baseline.json` at the root: a count for each rule code, with no
file names or line numbers, so it only changes when a rule gains or loses an error somewhere.

- A **pull request** is compared with the file in its own checkout, so a pull request that fixes
  errors lowers the file in the same diff, and one that adds an error on purpose raises it in the
  same diff, where a reviewer sees it. The comment says so when the pull request changes the file.
- A **push** to `develop` or `master` is compared with the file at that commit. Two pull requests
  can each pass on their own and still add errors together once both are merged; this is where that
  shows up, as a failed check on the branch.
- With **no baseline file**, a pull request builds and checks the target branch too and compares
  with that, which is slower, and the comment says to commit the file. A push with no file passes
  with a warning.
- A file that is not valid fails the check with the reason.

To make or lower the file, download the `plugin-check-report` artifact of a run on the branch and copy
its `baseline.json` to `.plugin-check-baseline.json` (the job summary shows the command with the run
number filled in), or run `update` locally, as in the toolbox's
[README](https://github.com/stellarwp/plugin-toolbox/blob/main/.github/actions/plugin-check-report/README.md#running-it-locally).
The workflow never commits the file itself. After errors are fixed, lower the file in the same pull
request: when counts go down and the file is not updated, the check passes with a notice and the
comment asks for the update. If two pull requests change the same count, git reports a conflict:
merge the target branch, then make the file again from the new run instead of merging the numbers
by hand.

There is no switch to accept new errors beyond changing the baseline. Fix them, or, when a finding
is a false positive, add a `phpcs:ignore` comment for that rule with the reason, as the existing
code does.

**Running it by hand.** In the Actions tab, pick "Plugin Check", then "Run workflow". `Branch to
check` is what gets built and checked. `Branch to compare with` is where the baseline comes from: its
`.plugin-check-baseline.json`. There is no pull request, so no comment is written. The result is in
the run's summary page and in the `plugin-check-report` artifact, and the run fails by the same rule
as a pull request. From the terminal:
`gh workflow run plugin-check.yml -f head-ref=my-branch -f base-ref=develop`.

**Plugin Check version.** The action always installs the latest Plugin Check, so a new release can
add rules and raise counts with no code change. The check then fails on the new rules. Make the
baseline file again from a fresh run on the branch.

Once every error count is zero, add `mode: strict` to the caller's `with:`. The check then fails on
any error, with no baseline.

### Using the helpers outside this suite

`@givewp/e2e-utils` is a package so add-on repositories and give-qe can drive a Give site with
the same fixtures and steps core uses, instead of copying them. It is not published to npm yet.
Add-on CI (`addon-e2e-tests.yml` in impress-org/givewp-github-actions) checks out Give, copies the
add-on's specs into its `tests/e2e/`, and runs them with core's Playwright config, so they import
`@givewp/e2e-utils/<file>` exactly as core's specs do and share core's `node_modules`. Run an
add-on's specs locally the same way: copy them into a Give checkout's `tests/e2e/`.

Add-on CI serves the site over HTTPS by default, at `https://localhost:8443`, because some gateways
refuse plain HTTP: Square shows no card fields unless `is_ssl()`, and Authorize.net's Accept.js stops
on an `http:` page. Caddy terminates TLS with its own local CA in front of wp-env, an mu-plugin gives
WordPress that URL and trusts the proxy's scheme, and `NODE_EXTRA_CA_CERTS` makes Node trust Caddy's
root certificate, so REST calls keep certificate checks on. WP-CLI fixtures do not go through the
proxy. A caller that needs plain HTTP sets the workflow's `https` input to `false`.

Three environment variables point the helpers at a site other than the one core's `.wp-env.json`
starts: `WP_BASE_URL` for the browser and REST calls, `WP_ENV_CONFIG` for the wp-env config WP-CLI
fixtures run through (give-qe writes one per stack, in `.sites/<stack>/.wp-env.json`; its port is
used when `WP_BASE_URL` is not set), and `STORAGE_STATE_PATH` for the saved login.

## Add-on smoke tests in CI

`.github/workflows/tests-e2e.yml` installs the latest GitHub release of add-ons from the catalog in
the private `impress-org/give-qe` repository next to core before starting wp-env, so the whole
Playwright suite runs with them active. Pull requests and pushes install the add-ons the catalog
marks `tier: pr`. A nightly run on develop installs every add-on CI can install, in one job per kind
(feature, gateway, integration), so a red job names a smaller set to look through. Legacy add-ons
that only work with v2 forms (the catalog marks them `forms: v2`) run in a fourth job, `legacy`,
which runs only the v2 donation spec and the admin screens spec, since the rest of the suite drives
v3 forms they never touch. Three more nightly jobs run the pull request add-ons on other WordPress
versions: the newest release of the previous major, worked out from WordPress's version API at run
time, the minimum version in readme.txt (as `wordpress.yml` does for PHPUnit), and WordPress
nightly. The nightly WordPress job is early warning only and can go red without failing the run.
Run any of these from a branch with the workflow's `addons` and `wordpress` inputs.

The gateway sandbox tests, the Playwright tests tagged `@gateway`, run apart from this suite in
`.github/workflows/tests-e2e-gateways.yml`. It decides which gateway to run and calls
`tests-e2e.yml` with it, which runs one job, `e2e (stripe sandbox)`, `e2e (paypal sandbox)` or
`e2e (gateways sandbox)` for both, with `npm run test:e2e:stripe`, `test:e2e:paypal` or
`test:e2e:gateways`. It is the only job that names an environment, so only it can read the sandbox
secrets, `GIVE_E2E_STRIPE_*` and `GIVE_E2E_PAYPAL_*`. It runs:

- every gateway nightly on `develop`, with the `qa-sandbox-nightly` environment, which serves
  `develop` alone;
- every gateway on each push to a `release/**` branch, with `qa-sandbox-pr`;
- on a pull request from this repository, with `qa-sandbox-pr`:
  - Stripe when it carries the `e2e-stripe` label or changes Stripe code (`src/PaymentGateways/Stripe/`,
    `src/PaymentGateways/Gateways/Stripe/`, `includes/gateways/stripe/`, the Stripe helper or spec);
  - PayPal when it carries the `e2e-paypal` label or changes PayPal Commerce code, the same way;
  - both when it changes other gateway code: the rest of `src/PaymentGateways/` and
    `includes/gateways/`, or `playwright.config.ts`.

Adding a label starts a run for that label's gateway alone. A manual run runs every gateway, with
`qa-sandbox-nightly` on `develop` and `qa-sandbox-pr` anywhere else. `qa-sandbox-pr` runs without
an approval step: only people who can push to this repository reach it, and its keys are test-mode
keys of their own, apart from `develop`'s, so a leaked one is rotated and costs nothing. Pull
requests from forks never run it, and adding a label never
re-runs the normal suite. A missing secret of the gateway that runs fails the job before anything is
built, and a branch without the gateway's script fails it too. The Stripe and both-gateways jobs
start `stripe listen` before the tests when the environment has `GIVE_E2E_STRIPE_CLI_KEY`, so the
`@webhook` tests run there. It is a test-mode secret or restricted key of the sandbox account
itself: Stripe refuses a CLI session to the Give Connect access token in
`GIVE_E2E_STRIPE_SECRET_KEY` (`oauth_not_supported`). Without it the job says so and those tests
skip.

A red nightly job opens an issue in this repository labelled `nightly-e2e`, titled after the job,
or comments on the one already open; when the job passes again the issue is closed. The issue
holds the run link and the failing test titles only, since the repository is public. A manual
`nightly` run prints what it would file instead of filing it.

A fatal on activation, a filter typed against the wrong model, an asset that 404s: the core
specs see all of it. Each `tests/e2e/addon-<slug>.spec.ts` adds what they cannot: that the add-on
really is active, so a failed download cannot pass as a green run, and that its own admin screen
still mounts. `addon-recurring.spec.ts` also takes a subscription on a form with no campaign,
because Recurring reaches core's campaign lookup on that path and a standalone form is where an
empty lookup would show. It also holds the Subscriptions list filter test, which skips unless Give
Recurring is active.

### Add-ons come from their release zips, not from source

Every add-on publishes a zip on its GitHub release, built by the shared `givewp-release.yml`
workflow. It is what customers install: `vendor/` is there, assets are compiled, and everything is
wrapped in one directory, so it unzips straight into `addons/`. That skips the per-add-on
`composer install` and `npm run build` a source checkout would need, and tests the artifact people
actually run.

The asset and the directory are usually the repository name, but not always:
`give-authorize-gateway` ships `give-authorize-net.zip`. give-qe's `fetch` command reads the asset
name from the catalog, also installs any wordpress.org plugin the add-on needs (WooCommerce for the
upsells add-on), and prints the directory each zip unpacked to. The workflow uses that output
rather than assuming names.

`.wp-env.override.json` is gitignored and outranks `.wp-env.json`, so the job writes one naming
core plus each unpacked add-on. Core goes in through a symlink named `give`, because an add-on that
declares `Requires Plugins: give` will not activate next to a folder named anything else. wp-env
activates every plugin it names but exits 0 when one fails, so the job activates them again after
it starts and fails naming the plugin. The override maps a folder holding give-qe's mu-plugins, which
keep WooCommerce's setup wizard redirect from swallowing the next WP-CLI command, and the mail
catcher, since that mapping replaces the one in `.wp-env.json`. It also raises `WP_MEMORY_LIMIT` to
256M, what most hosts give a site, since a dozen add-ons with WooCommerce run out of wp-env's 128M. The override also turns `WP_DEBUG_DISPLAY` off: an add-on's PHP deprecation
notice printed into a REST response breaks its JSON and with it every spec, which is a finding for
the add-on, not for this suite. The job then exports `E2E_ADDONS` for the specs.

`addons/` is gitignored too, so reproducing a CI failure locally takes a give-qe checkout:

```sh
GIVE_QE=../give-qe   # a clone of impress-org/give-qe, after npm install
ADDONS=$(node $GIVE_QE/bin/give-qe.ts addons --tier pr)   # or --kind gateway, or a slug
TMP=$(mktemp -d) && ln -s "$PWD" "$TMP/give"   # add-ons that require Give look for a folder named give
mkdir "$TMP/mu-plugins" && cp -R "$GIVE_QE/mu-plugins/." tests/e2e-utils/mu-plugins/. "$TMP/mu-plugins"
node $GIVE_QE/bin/give-qe.ts fetch $ADDONS --dir "$PWD/addons" > "$TMP/plugins.txt"
jq -R . "$TMP/plugins.txt" | jq -s --arg give "$TMP/give" --arg mu "$TMP/mu-plugins" \
    '{plugins: ([$give] + .), config: {WP_DEBUG_DISPLAY: false, WP_MEMORY_LIMIT: "256M"}, mappings: {"wp-content/mu-plugins": $mu}}' \
    > .wp-env.override.json
npm run env:start
npx wp-env run cli wp plugin activate $(xargs -n 1 basename < "$TMP/plugins.txt")
E2E_ADDONS="$ADDONS" npm run test:e2e
```

### The token

The add-on repositories are private and `GITHUB_TOKEN` is scoped to this repository, so the job
mints an installation token with `actions/create-github-app-token` from the
`givewp-ci-add-on-reader` GitHub App, installed with `Contents: read` and nothing else on the
repositories the tests read. Two organization secrets carry it, `ADDONS_APP_ID` and
`ADDONS_APP_PRIVATE_KEY`, shared only with the repositories that run these tests: any workflow in a
repository that can see the private key can mint a token for every repository the App can read. An
App rather than a personal token because it belongs to the organization, not to whoever created it,
and each run's token expires in an hour.

The installation is organization-wide on purpose, so adding an add-on never needs an org owner.
The workflow mints two tokens: one narrowed to `give-qe` to read the catalog, then one narrowed to
the add-on repositories the catalog named, so the wide installation does not widen what a run can
read.

Pull requests from forks and Dependabot's runs get no Actions secrets. The add-on steps skip,
`E2E_ADDONS` stays unset, the add-on specs skip themselves, and the suite runs against core alone.
Those are the only cases that skip: on any other trigger a missing secret fails the token step, so
a deleted secret cannot quietly turn the suite into a core-only run.

### Adding an add-on

Every add-on in give-qe's `catalog.yml` already runs nightly. To run one on every pull request:

1. Run the suite locally with it (commands above, `fetch` with its slug). Every core spec now runs
   with the add-on active, and whatever breaks is a finding for the add-on or for core, so sort it
   out first.
2. Copy `tests/e2e/addon-peer-to-peer.spec.ts` to `addon-<slug>.spec.ts`, change `SLUG`, and point
   the admin page test at the add-on's own screen. Two assertions is the target: it is active, and
   its admin screen mounts. Add-on features get their own tests only when a core change has to be
   checked against them. Merge it: the spec skips itself until the add-on is installed.
3. Set `tier: pr` on its entry in give-qe's `catalog.yml`. It takes effect on the next run of
   every branch, which is why the spec lands first. The "Install the latest add-on releases" step
   log shows the override each run wrote.

Nothing else. No secret, no App change, no override file in the repository.

### The other direction

Running this from each add-on's own repository needs no new secrets at all: the add-on's
`GITHUB_TOKEN` checks out the add-on, and GiveWP core is public so the same token checks that out
too. That mirrors the PHPUnit setup already in place — a reusable `addon-e2e-tests.yml` beside
`addon-tests.yml` in `impress-org/givewp-github-actions`, taking the same `givewp_branch` input.

It catches an add-on change breaking against core. It does not catch a core change breaking an
add-on, which is the direction that needs the token above.

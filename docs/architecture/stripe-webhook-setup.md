# Stripe webhook setup

GiveWP creates, checks and deletes the Stripe webhook endpoint of each saved Stripe account, so the admin does
not have to add it in the Stripe Dashboard.

## The rule

The site sends an endpoint request only to a Stripe account saved in Give, using the key saved for
that account and mode. A health check never writes.

Two consequences:

- Every request goes through one of the endpoint actions (list, create, update, delete). No other
  code calls `WebhookEndpoint` directly.
- A setup run covers the mode the site is in (test or live) and no other. A test-mode site does not
  create endpoints on a live Stripe account, such as the production account a staging copy still holds
  the live token of. The setup modal says which mode it set up and that the other mode needs **Set up
  webhooks** after the switch. Disconnecting is the exception: it deletes in both modes.

## Where it runs

| Trigger | What it does | Writes to Stripe |
|:--|:--|:--|
| Account added (Connect, or manual keys from the give-stripe add-on) | The settings page reloads with `stripe_account=connected` and `stripe_account_slug=<new account>`. The modal shows a loader and calls the AJAX action with that account, so the other accounts' endpoints are not touched. Without a slug (the add-on's manual-keys redirect), setup runs for every account. | Yes |
| **Set up webhooks** button (Stripe settings, Webhooks group) | Runs the same AJAX action and shows the same modal. | Yes |
| Daily cron `give_daily_scheduled_events` | Lists the endpoints of every account and emails the site administrator when one has a problem. | No |
| **Webhook Status** field of each account (Manage Accounts) | Page load reads every account's state (AJAX `status`, no write). The status button runs setup for that one account. **Edit** opens the endpoint modal. | Button and modal actions: yes. Page load: no |
| Account disconnected (AJAX `disconnect_stripe_account`) | Removes the account from Give, then deletes this site's endpoint from the account. | Yes (delete) |

The AJAX action `givewp_stripe_ensure_webhook_endpoints` is registered only on `wp_ajax_`, checks a
nonce, and requires `manage_give_settings`.

### Manage Accounts page

Each account card on the global Stripe settings page (not the per-form page) has a **Webhook Status**
field. `AccountManagerSettingField::getWebhookStatusMarkup()` renders it in a loading state, and
`webhook-endpoints.js` asks `ManageWebhookEndpointsController` for the state of every account with one
`status` request. That request lists the endpoints of each account on Stripe, so each page view makes
one request per account.

| State | Button | Starts |
|:--|:--|:--|
| `healthy` | Active | Reads the states again |
| `missing`, `disabled`, `missing_events` | Set up webhook, Enable webhook, Add missing events | `EnsureWebhookEndpointsController` with the `account` field, so only that account is set up |
| `error` | Check again | Reads the states again |
| `unavailable` (no key for the current mode) | No key for this mode, disabled | Nothing |

**Edit** opens a modal with the endpoints of the account (`WebhookEndpointsModalView`): URL, enabled
state, how many required events it sends, mode, creation time, a form to change URL, status and required
events, a delete button, and a form to add an endpoint. Events outside `WebhookTarget::REQUIRED_EVENTS`
are not shown and are kept on save. An endpoint that sends `*` shows every event checked with a hint that
GiveWP does not change its event list, and its event list is not changed. A new endpoint gets the required
events checked, `EnsureWebhookEndpoint::API_VERSION`
and the description `GiveWP`. API version, description and metadata are not shown.

The modal lists only endpoints whose URL has a `give-listener` query argument
(`WebhookTarget::onlyListeners()`), whichever site they deliver to, so an admin cannot edit an endpoint
that belongs to another application on the same Stripe account. Other endpoints still count toward
Stripe's limit of 16 per account, so the create check counts the unfiltered list. The same unfiltered
list is checked for an endpoint that already delivers to the submitted URL (an identical URL, or a
listener URL that `WebhookTarget::matches()` accepts for this site), and `create` refuses it, because
Stripe sends each event once per endpoint. The notice says to edit the endpoint when the modal lists it,
and to use the Stripe Dashboard when it does not (no `give-listener` argument). The `update`
and `delete` operations look the endpoint up in the filtered list and answer "The webhook endpoint was
not found." for a hidden endpoint id; `delete` makes one extra list call for that.

The modal also shows a warning notice when the account has endpoints and none of them sends events to
this site's listener URL, and with zero endpoints the add form renders expanded with an
"Add your first endpoint" button.

The modal JS (`webhook-endpoints.js`) locks the content while an operation runs (all buttons disabled,
`aria-busy`, a spinner on the submit button, a busy notice), opens one form at a time, and moves the
keyboard focus to the notice after every content swap. A failed request never wipes the list: the JS
prepends an error notice, reopens the form the operation came from, and puts the submitted values back
into it — the refreshed markup holds what Stripe has stored, not what the admin typed. Delete runs
through a two-step inline confirm built from the form's `data-confirm` attribute; Cancel, Escape, or a
click outside reverts it.

`ManageWebhookEndpointsController` (`givewp_stripe_manage_webhook_endpoints`, own nonce,
`manage_give_settings`) takes `operation` = `status`, `list`, `create`, `update` or `delete`, plus
`account` and `endpoint_id`. The account must be one that `GetStripeAccountsForMode` returns for the
current mode. The last three operations return the refreshed modal HTML with a success or error notice,
and the state for the status button. Changes are logged at info level, failures at warning level.

When the endpoint list cannot be read, the controller returns `notices` and no `html`, because an
empty list would read as an account with no endpoints. For `list`, the modal shows Stripe's error and
a **Try again** button. After a change, the notices go above the current content and the form stays.

### Disconnecting an account

`DisconnectStripeAccountController` reads the account and its key, calls
`give_stripe_disconnect_account()`, then runs `DeleteSiteWebhookEndpoint` with the key it read. The
account is removed first because each Stripe request can take up to 80 seconds, and a PHP, AJAX or
proxy deadline that ends the request during the delete would otherwise leave the account connected.
Every account, Connect or manual, is disconnected through this AJAX action, so the give-stripe add-on
needs no hook. Code that calls `give_stripe_disconnect_account()` directly skips the delete.

For each mode where the account holds a key, it lists the endpoints, deletes each one whose URL
matches this site's listener URL, and leaves every other endpoint alone. A 404 on delete counts as
deleted. The result per mode is `deleted`, `nothing_matched`, `kept` or `failed`.

Two saved records can belong to one Stripe account: the legacy manual-key migration stores
`account_1` with an empty `account_id`, and a later Connect registration of the same account is saved
under its own slug. Before deleting a site endpoint, the action lists the endpoints of every other
saved record that holds a key for the mode and keeps any endpoint one of them also lists, because an
endpoint id is unique to its Stripe account. Two records with known, different `account_id` values
are told apart without a request. The same known `account_id`, or another record whose endpoints
cannot be read, keeps every endpoint of this site (`kept`).

A Stripe failure never stops the disconnect. A revoked OAuth token, a restricted key without write
access and a network error are logged with `give_record_gateway_error()` as `Stripe Webhook
Disconnect`, and the account is removed anyway. The AJAX response is still a success, and its
`webhookWarning` field tells the admin to delete the endpoint in the Stripe Dashboard. The settings page
shows that warning in a modal and reloads when the modal closes. The endpoint stays on Stripe until the
admin deletes it.

## What setup decides

`EnsureWebhookEndpoint` runs once per account and mode:

1. List every endpoint of the account (`ListWebhookEndpoints`, 100 per page, auto-paged).
2. Find the endpoint whose URL is this site's listener URL (see below). If several match, it prefers
   one that is enabled and has every required event.
3. Branch:
   - No match, fewer than 16 endpoints: create one with the required events, the API version
     below, and the description `GiveWP`. Result `created`.
   - No match, 16 endpoints: throw `WebhookEndpointLimitReached`. Nothing is created.
   - Match, enabled, every required event (or `*`): change nothing. Result `found`.
   - Match, disabled or missing events: update it. The request carries only what changed:
     `disabled=false`, and `enabled_events` as the existing events plus the missing ones. Extra
     events already on the endpoint are kept. Result `enabled` when only `disabled=false` was sent,
     `events_added` when only events were sent, `updated` when both were. If Stripe refuses the update,
     `IncompleteWebhookEndpoint` is thrown.

The required events are the thirteen events in `WebhookTarget::REQUIRED_EVENTS`. Eleven of them are
events that the Stripe listeners in GiveWP and Give Recurring act on. `payment_intent.processing` and
`customer.subscription.paused` have no listener yet; they are subscribed in advance so endpoints
already send them when their listeners ship. The webhook listener
answers 200 to event types it does not handle, so Stripe does not retry them. It answers 503 only
when fetching a handled event back from Stripe fails for a temporary reason (connection error, 429,
5xx), so Stripe redelivers it; a 404 for the event is final and still gets 200.

Adding an event to the list makes every existing endpoint `missing_events`. Nothing adds the event
automatically: it is added when an admin runs setup again, from the setup modal or the **Add missing
events** button on the Manage Accounts page. Until then the health email reports the endpoint.

`CheckWebhookEndpointHealth` runs the same list and match steps and returns `healthy`, `missing`,
`disabled` or `missing_events` without writing.

### The listener URL

`WebhookTarget::url()` returns `https://{base}/?give-listener=stripe`. The base is
`GIVEWP_GATEWAY_ROUTE_BASE_URL` when that constant is defined, and `home_url()` otherwise, which is
the same fallback `GenerateGatewayRouteUrl` uses. The scheme is always `https`.

`WebhookTarget::matches()` compares host (case-insensitive), port, path without a trailing slash,
and `give-listener=stripe`. It ignores the scheme and extra query arguments. It accepts both the
base above and `site_url()`, because the Stripe settings page told admins to use the `site_url()`
form before this feature existed.

## Result statuses and the modal

`WebhookSetupStatus::fromException()` maps an exception to a status. The order matters because
`RateLimitException` extends `InvalidRequestException`.

| Status | Cause | What the modal tells the admin |
|:--|:--|:--|
| `found`, `created`, `enabled`, `events_added`, `updated` | Success | Success message per account |
| `incomplete` | A matching endpoint exists and the update failed | Lists the required events and links to the Stripe Dashboard |
| `limit_reached` | 16 endpoints and none matches | The maximum is 16; delete an endpoint and try again |
| `authorization` | Stripe 401 or 403 | Connect: disconnect and connect again. Manual key: give the restricted key write access to Webhook Endpoints |
| `rate_limited` | Stripe 429 | Wait and try again |
| `connection` | The request never reached Stripe | Check outgoing HTTPS from the server |
| `invalid_request` | Other Stripe 4xx | Shows Stripe's message, escaped |
| `unknown` | Anything else | The manual steps, with a link to the Webhooks group |

`WebhookSetupNotice::build()` turns the per-account results into `{level, title, body, retry}`.
One `unknown` result, or no accounts, makes the whole modal the manual-steps message. Otherwise the
level is `success` when every account succeeded and `warning` when any did not. `retry` adds a
**Try again** button that repeats the request.

`assets/src/js/admin/stripe-admin.js` (`giveStripeSetUpWebhooks`) opens a loader, posts the request,
and renders the result. If the request itself fails, it falls back to the content of the old modal
from the `data-*` attributes of `#give-stripe-connected`. If the admin closes the loader before the
response arrives, the result is not opened.

## Credentials

The endpoint actions read the key saved in `_give_stripe_get_all_accounts`:

- Connect accounts: `live_secret_key` and `test_secret_key` hold the OAuth access token that
  connect.givewp.com returned. The token is sent as the `api_key` option of each SDK call, so the
  endpoint belongs to the connected account.
- Manual accounts (give-stripe add-on): the same fields hold a restricted key (`rk_`). The
  add-on rejects `sk_` keys. An account can hold the key of one mode only, and `account_id`,
  `account_email` and `account_country` can be empty. `GetStripeAccountsForMode` skips an account
  that has no key for the requested mode.

`PreparesWebhookEndpointRequests::requestOptions()` refuses an empty key, and a key that contains
the marker of the other mode (`_test_` in live mode, `_live_` in test mode).

## Stripe constraints

- `api_version` is required when an endpoint is created on a connected account, and it cannot be
  changed afterwards. `EnsureWebhookEndpoint::API_VERSION` is `2026-09-30.endive`. GiveWP's own
  Stripe API calls stay pinned to `2019-05-16`. Moving an endpoint to another version means creating
  a second endpoint, switching to it, and disabling the first.
- Stripe renders an event's data with the endpoint's version and never re-renders it, so retrieving
  the event under `2019-05-16` does not return the old shape. Listeners that read a field the newer
  version removed re-fetch the object under the pinned version when the field is null:
  `invoice.payment_intent` in GiveWP's `InvoicePaymentSucceeded` (Payment Element) and
  `invoice.charge` in Give Recurring's `InvoicePaymentSucceeded`. Without those fallbacks,
  `invoice.payment_succeeded` from an endpoint this feature creates carries no transaction ID.
- An account can have at most 16 endpoints.
- The signing secret (`whsec_`) is in the response of the create request only. The code
  discards it, so the receiver cannot verify signatures.

## Health email

`WebhookHealthMonitor` runs on `give_daily_scheduled_events`, the daily event that `Give_Cron`
schedules and `uninstall.php` clears. It reads the endpoints of
every account for the current mode and sends one email listing the accounts with a problem.

- The recipient is `RECOVERY_MODE_EMAIL` when it is a valid address, and the `admin_email` option
  otherwise. That is the address WordPress sends fatal error emails to.
- The setting `stripe_webhook_health_email` (Stripe settings, Webhooks group) turns the email off.
  It defaults to `enabled`.
- The option `givewp_stripe_webhook_health_notified` stores the mode and the problem lines of the
  last email, so the same problems are not emailed every day. It is stored only after `wp_mail()`
  succeeds, and deleted when a run checks every account and finds no problems.
- A connection error or a 429 skips the account, because it says nothing about the endpoint. A run
  that skipped an account leaves the stored problems as they are and sends an email only when it
  found a problem the last email did not list. Other Stripe errors, such as a rejected token, are
  reported.

## Logging

Entries go to the Give log (GiveWP > Tools > Logs) through `WebhookLogger`, with category `Payment`
and source `Stripe Webhooks`. The context holds the account slug, the account type, the mode and the
Stripe identifiers, and never a key or a signing secret.

| Event | Level |
|:--|:--|
| Setup failed with a status that is not `unknown` (limit, authorization, rate limit, connection, invalid request, incomplete) | warning |
| Setup failed with `unknown` | error |
| Disconnect could not delete the endpoint | warning |
| Health problems found (logged once per change in the problems) | warning |
| Health email could not be sent | error |
| Endpoint created, updated or deleted on disconnect, health problems resolved, health email sent | info |
| Health check skipped an account because of a connection error or a 429 | debug |

A failure entry carries `stripe_http_status`, `stripe_error_type` and `stripe_request_id`. The request
id (`req_...`) finds the call in the Stripe Dashboard logs.

The `Log` facade stores `error` and `warning` entries always. It stores `info` only when `WP_DEBUG_LOG`
or `GIVE_DEBUG` is on, and `debug` only when `GIVE_DEBUG` is on. On a production site the record of
which endpoints GiveWP created or deleted is therefore not kept by default.

## Structure

- `src/PaymentGateways/Stripe/Webhooks/Actions/` — `ListWebhookEndpoints`, `CreateWebhookEndpoint`,
  `UpdateWebhookEndpoint`, `DeleteWebhookEndpoint`, `EnsureWebhookEndpoint`,
  `CheckWebhookEndpointHealth`, `DeleteSiteWebhookEndpoint`, `GetStripeAccountsForMode`
- `src/PaymentGateways/Stripe/Webhooks/` — `WebhookTarget`, `WebhookSetupNotice`,
  `WebhookHealthMonitor`, `WebhookLogger`
- `src/PaymentGateways/Stripe/Webhooks/Controllers/EnsureWebhookEndpointsController.php` — the setup
  AJAX action (every account, or one with `account`)
- `src/PaymentGateways/Stripe/Webhooks/Controllers/ManageWebhookEndpointsController.php` and
  `WebhookEndpointsModalView.php` — the Webhook Status field and the endpoint modal
- `src/PaymentGateways/resources/js/stripe-account-manager/webhook-endpoints.js` — status button, modal
- `src/PaymentGateways/Stripe/Controllers/DisconnectStripeAccountController.php` — removes the
  account, then calls `DeleteSiteWebhookEndpoint`
- `src/PaymentGateways/Stripe/Webhooks/ValueObjects/`, `DataTransferObjects/`, `Exceptions/`,
  `Traits/` — statuses, `WebhookEndpointDto`, `WebhookEndpointException` (carries the Stripe HTTP
  status, error type and request id), `WebhookEndpointLimitReached`, `IncompleteWebhookEndpoint`
- `src/PaymentGateways/Stripe/Admin/WebhookSettingsFields.php` — the button and the email setting
- `assets/src/js/admin/stripe-admin.js` — `giveStripeSetUpWebhooks()`, the loader and result modal
- `src/ServiceProviders/PaymentGateways.php` — `registerStripeWebhookHooks()`
- `includes/gateways/stripe/includes/admin/class-give-stripe-admin-settings.php` — registers the
  `webhooks` group
- `src/PaymentGateways/Stripe/Admin/AccountManagerSettingField.php` — renders `#give-stripe-connected`
  with the nonce for the AJAX action
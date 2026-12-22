# Payment gateways

The Gateway API connects donation forms to payment processors. It has a PHP half
(`src/Framework/PaymentGateways/`) and a JavaScript half (a registered gateway object on the v3
form), and the boundary between them is a security boundary. Most of this document is about that
boundary.

## The rule

**Funds are never collected on the client. The capture happens server-side, or it doesn't happen.**

This is the anchor. The client is allowed to set up a payment — build an order, tokenize a card,
collect an authorization from the donor. What it must never do is complete the transaction. The
step that actually moves money runs on the server, inside the gateway's `createPayment()`, after
the form has been validated and the payment object has been checked against what the server
expects.

Two supporting rules follow from it:

- **Nothing reaches the processor until the server has validated the complete form.** Client-side
  validation is UX. A browser can skip it, and several field types have rules that exist only
  server-side.
- **Data arriving from the processor is a claim, not a fact.** Whether it's an order the client
  handed you or a webhook the processor sent you, verify it against server-held state before
  acting.

All three have been the subject of fixes. None is theoretical.

## The lifecycle

A v3 form donation runs through these steps:

1. `beforeCreatePayment(values)` — JS, optional. Prepares client-side state and returns extra data
   to merge into the request. **This is not a validation gate.**
2. The form POSTs to the donate route (`Routes/DonateRoute.php`, signed — see
   `DonateRouteSignature`), which runs full server-side validation and then calls the gateway's
   PHP `createPayment()` / `createSubscription()`. The gateway returns a command, and the framework
   turns it into a status change and a response. See [Commands and handlers](#commands-and-handlers).
3. `afterCreatePayment(response)` — JS, optional. Completes whatever the server started, using
   values the server returned.
4. The donor comes back, if the processor took them to another page. See
   [Donors coming back from the processor](#donors-coming-back-from-the-processor).

Step 2 is where money moves. Whatever the client did in step 1, the transaction is completed by
the PHP gateway during the server-side donate request.

Stripe: `beforeCreatePayment` calls `elements.submit()` to collect card data and returns settings.
The server validates the form and creates the PaymentIntent, returning a `clientSecret`.
`afterCreatePayment` calls `stripe.confirmPayment()` with that secret — confirming an intent the
server created and owns.

PayPal Commerce: the order is created and approved through PayPal's client checkout flow, and the
donor authorizes it in PayPal's own UI. **None of that captures funds.** The capture happens in
`PayPalCommerce::createPayment()` on the server — see below.

### What Processing means

A Processing donation is waiting for the processor's final answer. It does not mean the donor was
charged. The Stripe Payment Element sets it as soon as the server creates the PaymentIntent, before the
donor confirms, and the webhook later marks the donation complete or failed. A donor who leaves before
confirming may trigger no webhook, and the weekly job that abandons old donations only looks at Pending
ones, so that donation stays Processing.

**[Judgement]** Setting Processing this early is intended, even when the card is then declined. Don't
add code to one gateway to delay the status or hide it until the donor confirms.

## Commands and handlers

A gateway method says what happened by returning a command, such as `PaymentComplete`,
`PaymentProcessing` or `RedirectOffsite`. `HandleGatewayPaymentCommand` and
`HandleGatewaySubscriptionCommand` pick the handler. The payment handlers set the donation's status and
transaction id and add the notes, so a gateway that returns one of those commands does not do it again.

- **`RedirectOffsite` and `RespondToBrowser` only send a response.** They leave the donation alone. A
  gateway that needs a status or transaction id stored before the donor leaves must store it itself, as
  the Stripe Payment Element does when it creates the PaymentIntent.
- **Route methods do not run commands.** Creating, refunding and syncing do. A route method returns a
  response. A command returned from one is ignored without an error, and the donor sees a blank page.
  To change a status there, run the handler, then return the redirect:
  `PaymentCompleteHandler::make(PaymentComplete::make($transactionId))->handle($donation)`.
- **Payment handlers do not check the current status.** They write the new one over whatever is stored.
  Where two requests can report the same payment, such as a return and a webhook, check the stored
  donation first.
- **`UpdateDonationStatus` belongs to the webhook events.** Their background jobs call it to change the
  status, add a note and write a log entry. It does not set the transaction id or check the current
  status. **[Judgement]** Don't call it from a gateway, as some Stripe webhook listeners do: run a
  command's handler in a route method, and use `$this->webhook->events` in a webhook.

**[Judgement]** When an outcome has no command, add a command and a handler to the framework, and a
branch for it in `HandleGatewayPaymentCommand`, which throws on a command it doesn't know. Don't write a
separate status-change path for one gateway: the next gateway will need the same outcome. Some older
route methods and webhook listeners set the status themselves. Don't copy that into new code.

## Donors coming back from the processor

Every v3 donation adds `successUrl` and `cancelUrl` to the gateway's `$gatewayData`
(`AddRedirectUrlsToGatewayData`). `successUrl` leads to the receipt and already accounts for embeds and
the confirmation page setting. `cancelUrl` leads back to the page the donor gave from. Use them rather
than building a URL.

Processors differ in how they send donors back:

- **A separate URL for each result**, as with PayPal Standard. Give each one its own signed route.
- **One URL for every result**, as with Stripe's `return_url`. **[Judgement]** Give the processor a
  signed route, not `successUrl`. The route method asks the processor what happened to the payment,
  then redirects. With `successUrl`, a donor whose payment failed lands on the receipt. The Stripe
  Payment Element still passes `successUrl` directly, so don't copy that part of it.

`TestOffsiteGateway` is the smallest example of a signed return.

**[Judgement]** A return that changes a donation always goes through a signed route. Don't handle it in
a `template_redirect` or `init` listener: that request is unsigned, so nothing proves the link was made
for the donation it names, and the gateway ends up building its own protection around it.

### Signed routes

Gateway route methods reached by redirect are signed: use `generateSecureGatewayRouteUrl()` rather
than `generateGatewayRouteUrl()` for anything that mutates state, and see `supportsMethodRoute()`
and `callRouteMethod()` for how they dispatch. `isSecureRouteMethod()` decides which requests must
carry a signature: a method in the gateway's or its subscription module's `secureRouteMethods`, or in
neither one's `routeMethods`.

The signature covers the args you pass to `generateSecureGatewayRouteUrl()`, so a route method can
trust the `$queryParams` it declared — the ids it reads to decide which record to act on, and the
return URLs it redirects to. Editing or dropping one invalidates the signature. Anything the
processor appends to the return URL on the way back was never signed and is ignored, so read those
as untrusted input and validate them like any other processor claim. Args may be passed raw or
rawurlencoded: they are normalized to what the route will receive, signed, and written to the URL
encoded, so a return URL carrying its own query string survives the round trip either way.

A signature is refused unless its id and expiration are all digits.

**The framework owns this check, not the gateway.** `GatewayRoute` verifies the signature before a secure
method runs. A method reads its signed `$queryParams` as it would its own arguments: it doesn't compare
them to the signature id, rehash them or check them again some other way. If signing ever turns out to be
weak, fix it in `RouteSignature` or `GatewayRoute`, where the fix covers every gateway and add-on at once.
Don't fix it in the route methods of whichever gateway the report names. The method keeps only what it
alone knows: whether the record it found may make the requested change. For example, a cancel return acts
only on a pending donation of its own gateway.

## When the SDK owns the button

PayPal Commerce can't use the flow above, because PayPal's own React buttons intercept the click
and open PayPal's popup directly. Left alone, the donor would be inside PayPal's checkout before
GiveWP's form validation ever ran — and an order would exist on PayPal's side for a donation the
server would have rejected.

So the gateway rebuilds the gate manually, in the buttons' `onClick`, before allowing PayPal to
proceed (`src/PaymentGateways/Gateways/PayPalCommerce/payPalCommerceGateway.tsx`):

1. Check gateway/subscription compatibility → `actions.reject()`
2. Client-side validation via react-hook-form `trigger()` → `actions.reject()`
3. **Server-side validation** — `handleValidationRequest()` POSTs the whole form to
   `DonationForms/Routes/ValidationRoute.php` → `actions.reject()`
4. Only then `actions.resolve()`

The in-code comment explains why step 3 is not redundant with step 2, and it's worth repeating
because it's the part that looks removable:

> *Ideally, the client-side validations should be enough. However, in some cases, these
> validations are reached later when the donation is already created on the PayPal side… #1 -
> Billing Address Block: depending on the selected country, the city, state, and zip fields can be
> required or not and there are custom validation rules on the server side. #2 - Gift Aid Block:
> when users opt-in… required fields… the validation rules for it live only on the server.*

Only then does PayPal's SDK invoke its `createOrder` callback. That callback doesn't call PayPal
directly either — `createOrder.tsx` POSTs the complete form values plus the gateway's own keys to
the `give_paypal_commerce_create_order` AJAX action, and `AjaxRequestHandler::createOrder()` makes
the API call and returns an order id. The card-fields flow (`beforeCreatePayment` →
`cardFieldsForm.submit()`) reaches the same handler without passing through the `onClick` gate, and
the action is registered on `wp_ajax_nopriv` behind a page-rendered nonce, so the handler cannot
rely on anything upstream having validated the request. It does not trust it:

- `validateFrontendRequest()` — form id and donation form nonce
- `ValidateDonationFormRequest` (`src/DonationForms/Actions/`) — the posted values are held to the
  form's own rules through the same validator the validate route uses (v3: the fields-API rules on
  every posted field — amount minimum/maximum when custom amounts are on, required fields, honeypot;
  v2: `give_donation_form_validate_fields()` followed by `give_checkout_error_checks`, the same
  sequence `give_process_donation_form()` runs, which is where the level check and add-on rules
  hang). The gateway never learns form configuration; it asks the form layer and acts on the
  verdict. This is the seam to reuse if another gateway ever has to call its processor before the
  donate route runs.
- for v3 forms, the total sent to PayPal (`give-amount`, fee recovery included) must be at least
  the `amount` the form validated; `createPayment()` reconciles the order to the donation before
  capture, so that is the only bound the handler needs
- for v2 forms, the final amount after the `give_donation_total` filter is checked again for being
  positive. It is not held to the form's maximum: the form layer already holds the posted amount to
  it, and fee recovery adds its fee in that filter, so a donation at the maximum plus a fee is valid
  here as it is on the donate route

The donor then approves the order inside PayPal's UI. **At this point no money has moved.** An
approved PayPal order is an authorization, not a payment.

### Where the funds are actually collected

`onApprove` stores the order id and clicks the form's real submit button, which runs the normal
signed donate route → full server-side validation → `PayPalCommerce::createPayment()`.

That method is where money moves, and it verifies before it does:

1. Fetch the order from PayPal by id — the server asks PayPal for the order's state rather than
   trusting what the client reported.
2. Branch on status. `COMPLETED` means it was already captured; `APPROVED`/`CREATED` means it
   still needs capturing. Anything else throws.
3. `validate3dSecure()`, and `updateOrderFromDonation()` if `shouldUpdateOrder()` finds the order
   no longer matches the donation.
4. `approveOrder($payPalOrderId)` — despite the name, this issues PayPal's `OrdersCaptureRequest`.
   **This is the capture.**
5. `validatePayPalOrder()` — the capture exists, isn't `DECLINED`, and carries no error details.
6. Return `PaymentComplete::make($transactionId)` using the real capture id.

So the client's entire contribution is an order id. Everything that binds that id to money happens
server-side, after validation, with the order re-fetched from PayPal rather than taken on the
client's word.

The v2/legacy path still exposes capture through the `give_paypal_commerce_approve_order` AJAX
action (`AjaxRequestHandler::approveOrder()`) — a client-triggerable capture endpoint, registered on
both `wp_ajax` and `wp_ajax_nopriv`, that the v2 scripts (`SmartButtons.js`,
`AdvancedCardFields.js`) call right after PayPal's `onApprove` and before the form is submitted. So
on v2, capture happens before the donation record exists and before `give_process_donation` has run.
`approveOrder()` and `updateOrderAmount()` refuse v3 forms outright, which is what makes the rule
above hold without exception on v3. For v2 they run the legacy validator
(`give_donation_form_validate_fields()`, through `ValidateDonationFormRequest`) first, but they still
capture.

**[Judgement]** `createPayment()` already handles `APPROVED` orders and already receives
`payPalOrderId` from the legacy processing path, so it is the natural home for v2 capture too. Until
that moves, treat the v3 shape as the model and the v2 endpoint as legacy.

### Don't generalize the PayPal shape

`handleValidationRequest` is called from exactly two places: the PayPal Commerce gateway and the
multi-step form's `NextButton`. It is a workaround for SDKs that seize the submit, not the house
style. A gateway that submits through the normal donate route already gets server-side validation
for free and should not add a second round trip.

## Webhooks and inbound data

Anything the processor sends you is attacker-reachable. `PayPalStandardWebhook::verifyEventData()`
is the reference for what verification means in practice — it checks, before processing:

- **merchant identity** — `receiver_email` matches the site's configured account
- **amount and currency** — match what the processor was asked to charge (the gross `amount`, fees included)
- **record linkage** — for refunds and reversals, the parent transaction id matches the record being refunded

Verifying the notification's *signature* is not sufficient. A signature proves the message came
from the processor; it does not prove the message is about a donation on this site, for this
amount, in this currency. Check the payload against your own records.

Stripe webhook listeners live in
`Gateways/Stripe/StripePaymentElementGateway/Webhooks/Listeners/` — one class per event.

The framework also has shared webhook events: `$this->webhook->events->donationCompleted()` and its
siblings queue a background job that finds the donation, changes its status and adds a note. The call
returns before the status changes, so don't rely on the new status in the same request.

The jobs do not protect a completed donation: a late "failed" event changes it to failed. Checking the
stored status before you queue the event catches a donation that is already complete, but not one that
completes before the job runs. **[Judgement]** Closing that gap means checking in the shared job, where
the status is written, not in one gateway.

## Stripe secret keys are stored encrypted

The secret key of each Stripe account (for Stripe Connect, the OAuth access token) is stored in
`give_settings` encrypted, as `give_encrypted_v1:` followed by the ciphertext. The traps:

- **Raw reads return ciphertext.** `give_get_settings()`, `get_option('give_settings')` and the
  `Give_Cache_Setting` cache hold the stored form. Read the keys through
  `give_stripe_get_all_accounts()` or `give_get_option()`, whose filters decrypt them, and send
  `AccountDetail::secretKey()` or `give_stripe_get_secret_key()` to Stripe. Those two return an
  empty string for a key that cannot be decrypted, where the raw value would be sent to Stripe as
  the key and fail after the donor has entered a card.
- **Writes must pass through `update_option('give_settings')`.** The `pre_update_option` filter
  is what encrypts. A direct database write stores plaintext until the next admin page load or
  daily scheduled event encrypts it.
- **The masked value keeps the stored key.** The account details request returns `********` and
  the last four characters, never the key. A submitted value that starts with `********` keeps the
  stored key; anything else is saved as given. An older give-stripe posts the mask back on every
  edit, and its controller ignores the result, so rejecting it would lose the key silently.
- **An unreadable key is never blanked or overwritten by an unreadable value.** Accounts are saved
  as a whole array, so a blank written back over the ciphertext would make restoring the salts
  pointless. A key that cannot be decrypted is kept as stored, Stripe is removed from the forms
  that use it, and the admin gets a notice and one email.
- **The key depends on wp-config.php.** It comes from `GIVE_ENCRYPTION_KEY` when defined, else the
  logged-in key and salt. Adding the constant is safe: stored keys are encrypted again with it.
  Changing or removing the constant, or changing the salts (copying a staging database to
  production, a security plugin regenerating salts), makes stored keys unreadable. To rotate
  safely, define `GIVE_DISABLE_ENCRYPTION`, load an admin page so the keys are stored decrypted,
  change the salts or key, then remove the constant and load an admin page again.
- **Downgrading needs the same step first.** Versions before encryption send the stored value to
  Stripe as the key. Define `GIVE_DISABLE_ENCRYPTION` and load an admin page before rolling back.
- **Nothing here may stop a donation.** The filters run while donations and renewals are
  processed, so each catches every error and falls back to the stored value, and a newly encrypted
  value is stored only after it decrypts back to the key.

## Structure

- `src/Framework/PaymentGateways/` — `PaymentGateway` abstract class, `PaymentGatewayInterface`,
  `PaymentGatewayRegister`, `SubscriptionModule`
- `src/PaymentGateways/Gateways/TestGateway/` — the minimal implementation, start here
- `src/PaymentGateways/Gateways/Stripe/StripePaymentElementGateway/` — full-featured reference
- `src/PaymentGateways/Gateways/PayPalCommerce/` — the SDK-owns-the-button case
- Subscription modes: `src/Subscriptions/ValueObjects/SubscriptionMode.php`

Capability flags on the abstract class tell the rest of the plugin what a gateway can do —
`supportsSubscriptions()`, `supportsRefund()`, `supportsFormVersions()`, `canPauseSubscription()`,
`canUpdateSubscriptionAmount()`, and friends. Declare them honestly; the admin UI and the
subscription code branch on them.

Public docs:
https://givewp.com/documentation/developers/how-to-build-a-gateway-add-on-for-givewp/

## Checklist for a new or changed gateway

- **Can the client complete a transaction on its own?** If any code path lets the browser capture,
  charge, or otherwise finalize payment without the server, that's the bug. Setup and
  authorization on the client are fine; collection is not.
- Does the server re-fetch the payment object from the processor before capturing, rather than
  trusting the id and amounts the client reported?
- If the SDK takes over the submit button, does the pre-flight run server-side validation, not
  just client-side?
- Does the webhook handler verify merchant identity, amount, currency, and record linkage — not
  just the signature?
- Are state-changing gateway routes generated with `generateSecureGatewayRouteUrl()`, with every
  arg the route method reads passed through it rather than appended to the URL separately?
- Does a secure route method trust its signed args and leave the signature to the framework, checking
  only that the record it acts on can take the change?
- Do status changes go through a command and its handler, or the shared webhook events, rather than a
  path of the gateway's own?
- If the processor has one return URL for every result, does it get a signed route that checks the
  payment, rather than `successUrl`?
- Are the `supports*` / `can*` flags accurate?
- Is anything sensitive being logged? `Log::redact()` strips keys containing `card`, `password`,
  `secret`, `token` (filterable via `give_log_redaction_list`) — but only keys it recognizes.

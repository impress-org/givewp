# Product guide

What Give is for, what its words mean, and which decisions are already made. Read this before you decide
what to build, or whether something is a bug. The [architecture docs](architecture/) cover how the code
works.

Lines marked **[Judgement]** are team positions, not facts you can check in the code. If you disagree
with one, raise it with a maintainer instead of working around it.

## Who we build for

- **Donors** want to give once, quickly, and know whether it worked. Most of them never see WordPress,
  and they may not come back after a confusing error.
- **Nonprofit admins** run the site, often without a developer. They need correct totals, a record of
  every donation, and settings they understand.
- **Add-on and site developers** build on Give's hooks, models and Gateway API. Their code runs on sites
  we can't see.

**[Judgement]** When their needs conflict, protect the donor's money and trust first, then the admin's
records, then developer convenience.

## Promises we keep

**[Judgement]**

- **Tell donors the truth about their payment.** Never show success for a payment that failed, or
  failure for one that worked. If we don't know yet, say so.
- **Don't let a side task stop a donation.** An email, a log entry or a cache refresh can fail without
  failing the donation.
- **Never lose a donation record.** A failed donation stays in the admin. Deleting the plugin keeps all
  data unless the admin chose to remove it.
- **Show donor details only where an admin chose to.** The donor's anonymous choice always wins. See
  [pii.md](architecture/pii.md).
- **Don't break add-ons silently.** Existing hooks, filters and stored data are a public contract, even
  when they look unused here.

## What the words mean

**Give** is the product name to use in anything people read. `GiveWP`, `givewp_` and `give_` stay in
code, packages and repository names.

**A campaign** is the fundraising effort: it has the goal, the page and the totals. **A form** collects
donations. A form belongs to one campaign at most, and can also stand alone with its own goal.

**A v3 form** is built in the visual form builder. **A v2 form** is an older option-based form. Many
sites still run both, so ask which one a report is about.

**A donor** is a person who gave, and needs no WordPress account.

**A subscription** is the recurring agreement. It isn't a donation, but it produces them:

- The first payment is a donation of type `subscription`.
- Each later payment is its own donation, of type `renewal`.
- A one-time gift is type `single`.

The Recurring Donations add-on provides recurring giving. Core holds the models and the gateway contract.

**The amount** is what the donor was charged. **The intended amount** leaves out any fee the donor chose
to cover. Campaign totals use the intended amount.

**Test mode** donations are real records but not real money. Campaign totals count only donations made in
the site's current mode.

**Donation statuses** that are easy to misread:

| Status | What it means |
|:--|:--|
| Pending | Nothing is confirmed yet. An offline donation stays here until an admin marks it paid. |
| Processing | Payment has started and we're waiting for the processor's answer. It does not mean the donor was charged. If the donor leaves before confirming, it can stay here. |
| Completed | The money was received. Stored as `publish`. |
| Failed | The payment didn't go through. The donor can try again, which makes a new donation. |
| Abandoned | Pending for over a week, then changed by a weekly job. Offline donations are skipped. |

## Where new work goes

**[Judgement]**

- **Forms:** new features go into v3 forms. v2 forms get bug fixes and migration steps only.
- **Gateways:** new work goes through the Gateway API. Older gateways outside it get bug fixes only. See
  [payment-gateways.md](architecture/payment-gateways.md).
- **Shared behavior:** put it in the framework so every form or gateway gets it, not in the one that
  happened to be reported.

## Working as designed

People report these as bugs. Don't "fix" one without a maintainer's decision.

- **A donation shows Processing before the donor finishes paying.** The payment has started and the
  webhook brings the final answer. **[Judgement]** The wording of a message may need work. The status
  doesn't. A donation that stays Processing because the donor left is a known gap, not part of the design.
- **A failed attempt stays in the donations list.** Trying again creates a new donation. Admins need the
  failed one to help a donor or spot fraud.
- **Donor names appear on public pages.** The Donor Wall and campaign blocks exist for this. The admin
  turns them on, and anonymous donors stay anonymous.
- **Moving a form to another campaign leaves its past donations behind.** A donation belongs to the
  campaign it was given to.
- **v3 forms have no setting for decimals.** Amounts follow the currency
  ([#6544](https://github.com/impress-org/givewp/issues/6544)).
- **Error logs include what the donor submitted.** Often it's the only evidence of what went wrong. By
  default, only values whose key contains `card`, `password`, `secret` or `token` are redacted, so a log
  can still hold donor details. Don't share one publicly. This is the decision for now: the preferred next step is a
  limit on how long logs are kept, not removing the data
  ([#8482](https://github.com/impress-org/givewp/pull/8482)).

When a maintainer settles another one, add it here with the reason.

## Before you build

**[Judgement]** Answer these first. If you can't, ask.

1. **Who has this problem, and what happens to them?** Name the donor, admin or developer. "The code
   could be cleaner" isn't a person.
2. **Is it a bug, or is it on the list above?**
3. **How often does it happen, and how bad is it?** A rare case that an admin can correct doesn't need
   the same answer as one that takes money twice.
4. **Does a setting, filter or existing feature already solve it?**
5. **Is the fix about the size of the problem?** If a small bug needs a new system, the fix is probably
   in the wrong place.
6. **Who else does it touch?** Check v2 and v3 forms, one-time and recurring, embeds, test mode and
   add-ons.

Closing a ticket with a clear explanation can be the right result. Suggest it and say why. A maintainer
decides.

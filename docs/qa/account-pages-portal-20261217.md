# QA: signed-in /account/* pages under the portal split, and a route coverage guard

17 Dec 2026. Branch `claude/account-pages-portal-20261217`. Sandbox only: nothing
deployed, no migration, no live change.

## What this batch is

Two things, one cause.

1. A **guard** that asks the portal boundary, for every registered route at once,
   whether any kind of host would serve it when the portals are split.
2. The **first gap that guard found**: seven signed-in `/account/*` pages that
   reach no host at all.

## Why a guard

`RaPortalBoundary` is prepended to the global middleware stack, so it judges every
request the app can receive. With `RA_PORTAL_SEPARATION` on it serves a path only
if that path matches one of its allow-lists — the operator portal (`admin/*`), the
staff portal (`pos/*` and the paths beside it), a service origin (`api/v1/*`,
`payments/*`, the named machine endpoints), or one of the narrow public exceptions.
A path on none of those lists reaches no host and 404s everywhere.

That has now happened five times. The first four were each found by reading routes
by hand: the free-trial pages, two public customer links, the Zapier app API and the
WhatsApp webhook. With well over a thousand routes across about 150 route files,
hand-reading is not a check that holds, and the failure is quiet — a stranded path
looks fine until the day someone follows the link.

`pos/tests/Feature/RaPortalRouteCoverageTest.php` runs the real middleware against
every route, on each kind of host, with every path-opening flag on, and fails with
the list of paths that no host serves. It calls the middleware directly rather than
issuing requests: the question is only which host the boundary admits a path on, not
what the controller behind it does.

Two details keep it honest rather than merely green:

- A shop-branded storefront address is a fifth kind of host, and its requests are
  served before the portal check runs. The guard asks the production helper
  `RaDedicatedStorefront::isCustomerPath()` whether a path belongs to a shop's own
  address instead of rebuilding that branch, so removing a path from that helper
  shows up here.
- Paths that are stranded **on purpose** sit in a `KNOWN_STRANDED` list, each with a
  reason and whose decision it is. A third test asserts every entry is still a
  registered route and still unreachable, so the list cannot quietly start excusing
  something it no longer describes.

## The gap it found

Seven paths, all `auth`-protected account self-service, all at `/account/*` rather
than under `pos/` or `admin/`:

| Path | Method | Route file |
|---|---|---|
| `account/devices` | GET | `ra_identity.php` |
| `account/devices/{id}/revoke` | POST | `ra_identity.php` |
| `account/sign-out-everywhere` | POST | `ra_identity.php` |
| `account/phones` | GET | `ra_mobile_staff.php` |
| `account/phones/{id}/sign-out` | POST | `ra_mobile_staff.php` |
| `account/two-step/later` | POST | `ra_identity.php` |
| `account/till-pin` | GET, POST | `ra_desktop_devices.php` |

The boundary's `identityPath()` admits `account/two-step`, `account/two-step/setup`,
`account/two-step/codes`, `account/sign-in-emails` and the password-reset paths.
These seven were never added to it. `account/two-step/later` is the clearest case: it
is defined in the same route group, three lines from `account/two-step/setup`, and it
is what the "later" button on the two-step prompt posts to.

**This is not latent.** The portals are split on live, so a signed-in member of staff
on the staff address gets a 404 from "your sign-in devices", "your phones", "sign out
everywhere", the offline till PIN form, and the "later" button on the two-step prompt.
It needs the product owner's attention sooner than the previous four fixes did, which
were all inert behind integration flags that are still off.

## The fix

New flag `RA_ACCOUNT_PAGES_ON_PORTAL_HOSTS` (`ra_portals.account_pages_on_portal_hosts`),
**off by default**. With it on:

- The six session and two-step paths are **common to both portals**, served on the
  staff and operator addresses alike. They sit beside the two-step and sign-in-email
  pages, which both portals already serve, and a Super Admin manages their own
  two-step and devices on the operator portal exactly as they do today at
  `/account/two-step`.
- `account/till-pin` is served on the **staff address only**. The offline till PIN is
  a POS concept — the operator portal has no till — so it is not common to both.

The paths are named explicitly (`account/devices`, `account/phones`, a numeric id on
the two revoke paths), never `account/*`. A boundary should name what it opens.

With the flag unset, every one of these paths falls through exactly as it does today,
so the production diff is inert until someone sets the flag.

Access is not widened. Every path keeps its own `auth` middleware and its own feature
gate: `account/devices` and `account/phones` still need their features on,
`account/till-pin` still answers 404 unless `RA_DESKTOP_DEVICES_ENABLED` is on, and
every one of them still redirects an unauthenticated caller to sign in. The flag only
decides which host answers.

## Tests

Full suite, `RA_FINANCIAL_ACTIONS_ENABLED=true php artisan test`: see the commit
message for the count on this branch.

New:

- `pos/tests/Feature/RaPortalAccountPagesTest.php`, 12 tests. Each of the six common
  paths served on the staff and operator addresses, refused on a service origin and an
  unknown host, still refused with the flag off, and unchanged when the portals are not
  split. Till PIN served on staff, refused on operator, refused elsewhere, refused with
  the flag off. Scope: no other `/account/` path opened, no cross-portal path opened,
  and the revoke paths not widened to a non-numeric id.
- `pos/tests/Feature/RaPortalRouteCoverageTest.php`, 3 tests. The sweep sees the whole
  route table (a floor, so a silently empty sweep cannot pass), every route is reachable
  on some host, and every `KNOWN_STRANDED` entry is still a real unreachable route.

The behaviour tests tell a boundary 404 from the app's own answer by status code: a path
the boundary serves redirects an unauthenticated caller to sign in (302), so "served"
means the request really reached the app rather than returning 404 by another route.

No migration, no schema change, no new route, no permission change. The MySQL migration
checks (long auto-generated index names, more than one `TIMESTAMP NOT NULL` without a
default) do not apply: there is no migration in this batch.

## Tenant, role and branch checks

Nothing in this batch reads or writes shop, branch or user data. The boundary decides
which host serves a path, before any controller, and the change adds no query and no
permission check. Tenant isolation on these pages is unchanged: each controller still
scopes to the signed-in user, and `RaDedicatedStorefront::staffMaySignIn()` still binds a
shop-branded address to its own shop. The operator/staff split is tested directly above —
`/admin/*` stays refused on the staff address and `/pos/*` on the operator address with
the flag on.

## Rollback

Unset `RA_ACCOUNT_PAGES_ON_PORTAL_HOSTS` (or set it to false) and
`php artisan optimize:clear`. That restores today's behaviour with no code change. To
back the code out entirely, revert the branch: three production files
(`config/ra_portals.php`, `app/Support/RaPortalHosts.php`,
`app/Http/Middleware/RaPortalBoundary.php`) and two test files. No migration to reverse.

## Still open, recorded in KNOWN_STRANDED

- `s/{slug}` — the customer-app short link, generated on the staff address and 404ing
  there. Which address should serve it is a product decision, reported 17 Dec.
- `features`, `pricing`, `demo` — this app's copies of the sales-site pages. The static
  sales site answers these on the apex, which is what `RA_PUBLIC_SITE_HOST` exists to
  point at. Nothing to fix.
- The Theme Store preview and demo paths (`storefront-preview/{token}*`,
  `theme-demo/*`, `website-media/{shop}/{file}`). These are meant for the wildcard demo
  and shop-site hosts, which are not provisioned — that DNS and wildcard HTTPS is the
  hosting work still waiting on the product owner. **Once those hosts exist they need a
  rule in the boundary in the same shape as the `api/v1` one, or the Theme Store will
  launch 404ing.** Raised 17 Dec; no code written, because the hosts are not decided.

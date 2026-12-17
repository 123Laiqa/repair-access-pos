# QA evidence — links that point at a host the page is not on, 17 Dec 2026

Branch: `claude/cross-host-links-portal-20261217` (pushed, **not merged, not deployed**).
Based on `claude/theme-media-paths-portal-20261217`.
Sandbox proof only. No live server, database, DNS or `.env` was touched by this batch.

## How these were found

`RaPortalRouteCoverageTest` (previous run) asks whether each **route** reaches some host. That is a
different question from whether each **link** works: a route can be perfectly reachable on the
operator portal while the only page linking to it is served on the staff portal, so the link 404s for
everyone who clicks it. That is exactly how the free-trial pages' Features/Pricing/See-a-demo links
broke, and it was found by hand after it was live.

This run swept all 1,183 routes against every Blade view: for each view, which route names it prints,
and which hosts the real middleware serves each of those on. Three cases came out, below.

## 1. The Super Admin image review shows broken images — live defect

`admin/wholesale/image-reviews` (operator portal) renders every submitted photo with
`<img src="{{ route('ra.wholesale.images.file', …) }}"`, which is `/wholesale/verified-image/{id}` —
a **staff-only** path in the boundary's allow-list. With the portals split, every photo on the one
page a reviewer approves or rejects from is a broken image. The staff pages that show the same photo
(wholesale product details, the supplier's own submission history) are fine.

**Fix.** `RA_VERIFIED_IMAGES_ON_PORTAL_HOSTS` (off by default): the path is served on **both** portal
addresses, following the `website-media/*` precedent from the previous batch. With the flag off the
staff allow-list still serves it, exactly as today. The controller keeps its own signed-in role check
(super admin, the submitting supplier, or a buyer of an approved image) and its strict storage-name
and existence checks, so nothing is validated twice and no access is widened — the flag decides only
which host answers.

## 2. Provider webhook addresses printed wrong — latent, breaks when payments go on

Two places print a webhook address for an operator to paste into a provider's own dashboard:

| Page | Host it is read on | Address printed | Who calls it |
|---|---|---|---|
| Super Admin → Online platforms (`admin/platform/store`) | operator | `payments/platform/stripe/webhook` | Stripe |
| POS → Settings → Card terminals (`pos/settings/card-terminals`) | staff | `payments/terminals/dojo/{token}` | Dojo |

Both are `payments/*` paths, which with the portals split are served **only** on a `RA_SERVICE_HOSTS`
origin. `route()` builds them on whichever portal address is being read, so the address on screen is
one the provider will get a 404 from. The Stripe notice only appears while the keys are missing —
precisely when someone is setting it up and will copy that address.

This is latent today because platform billing and live payments are off, and that is the point: it
breaks silently the moment they are switched on, and a dropped `checkout.session.completed` or
`invoice.paid` is money, not cosmetics.

**Fix.** `RA_PROVIDER_WEBHOOK_URLS_ON_SERVICE_HOST` (off by default): both addresses are printed on
the first configured service host, via a new `RaPortalHosts::serviceUrl($path, $fallback)`. It falls
back to the in-app URL when the portals are not split, the flag is off, or `RA_SERVICE_HOSTS` is
unset or malformed, so a single-host install is unchanged and a half-written value cannot produce a
plausible-looking but wrong address. **This changes only the address shown.** It opens no route and
moves no endpoint; a check asserts the endpoint is still served on the service origin alone.

## 3. The app's own sales home page — consistency, not a live defect

`resources/views/ra/site/home.blade.php` still printed `route('ra.site.demo')` and
`route('ra.site.pricing')` in the page body while the shared layout had been moved to
`RaPortalHosts::salesUrl()` in the previous batch. Checked before fixing: `ra.site.home` renders only
when the request belongs to **no** portal, which under the split 404s before the controller runs, so
the page cannot currently be reached and the links cannot currently break. Wrapped in the same helper
anyway, for consistency with the layout and so the new guard reads honestly. Inert while
`RA_PUBLIC_SITE_HOST` is unset. **No live defect is being claimed for this one.**

## Reported, deliberately not fixed — needs the product owner

Four views print a genuine cross-portal navigation link: a Super Admin page linking to a `pos/` page
or a staff page linking to an `admin/` page. Clicking it 404s today.

- `ra/trade/admin_jobs.blade.php` → `pos/trade/operations-report`
- `ra/trade/ops_report.blade.php` → `admin/trade/jobs`
- `ra/trade/commission_settings.blade.php` → `pos/trade/jobs`
- `ra/wholesale/w68-admin-images.blade.php` → the pos-side wholesale pages

These are not a code fix. The sessions are now **separate per portal**, so sending a reader from one
portal to the other lands them on a sign-in page for a session they may not hold — and whether a
Super Admin should be navigated into the POS at all is a product decision. Recorded in the guard's
`KNOWN_CROSS_PORTAL` list with the reason, so the suite stays green on what is understood and red on
anything new, and flagged to the product owner. `ra/layout.blade.php` also mixes both, but it is the
shared shell and prints one navigation or the other by role, so it is listed as legitimate.

## Tests

- New: `pos/tests/Feature/RaPortalViewLinkCoverageTest.php` — 5 tests. The sweep itself is checked for
  not being vacuous (300+ views, 500+ routes, 200+ views that link somewhere). Then: every link a view
  prints must reach a browser-facing host; no view may link to a staff-only and an operator-only path
  at once; every route name excused as "handled by a helper" must actually be wrapped in that helper
  in the view that prints it; and both known lists must still describe real cases, so a fixed entry
  cannot sit there excusing something that no longer matches its comment.
- New: `pos/tests/Feature/RaPortalCrossHostLinksTest.php` — 12 tests. Each flag on and off, on each
  kind of host; the image flag opens only that exact path shape (a POST, a non-numeric id, a deeper
  path, the bare prefix and a sibling path are all refused) and does not reach a service or unknown
  host; the webhook helper falls back when the flag is off, when no service host is set, and for five
  malformed values; the first of several hosts is used and matched case-insensitively; a single-host
  install is unchanged in both; and printing the address does not change which host serves the
  endpoint.
- **Regression proof:** reverting the Dojo fix in the view makes
  `RaPortalViewLinkCoverageTest` fail with the exact file and route name. Verified this run.
- Full suite: **2,284 passed (12,469 assertions)**, 0 failures,
  `RA_FINANCIAL_ACTIONS_ENABLED=true php artisan test`. 2,267 before, so 17 added.

## Tenant, role and branch checks

No change to any of them. The image keeps its per-actor check (super admin, submitting supplier, or a
buyer of an approved image, scoped by `supplier_shop_id` and approval state). The webhook change
prints a string and touches no request handling. No new route, no new permission, no migration, no
schema change.

## MySQL migration checks

Not applicable: **this batch adds no migration.** The two checks that the in-memory SQLite suite
cannot catch — auto-generated index names over 64 characters, and more than one `TIMESTAMP NOT NULL`
without a default in one table — have nothing to apply to.

## Rollback

Code only, and inert as delivered: both flags default to off and the sales-site helper is inert while
`RA_PUBLIC_SITE_HOST` is unset. Revert the commit, or simply leave the two flags unset — with them
unset every path and every printed address behaves exactly as it does now.

## Still needed from the product owner

1. Review and merge. The branch queue is now **seven** deep; see the run report.
2. To take effect on live, in the live `.env`: `RA_VERIFIED_IMAGES_ON_PORTAL_HOSTS=true` for the
   reviewer's broken images, and `RA_PROVIDER_WEBHOOK_URLS_ON_SERVICE_HOST=true` before Stripe or Dojo
   webhooks are configured. Both are live changes and are not made from a scheduled run.
3. A decision on the four cross-portal navigation links above.

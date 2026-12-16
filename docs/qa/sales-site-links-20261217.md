# QA evidence — trial-page links to the sales site, 17 Dec 2026

Branch: `claude/trial-links-and-backlog-reconcile-20261217` (not merged, not deployed).
Sandbox proof only. No live server, database, DNS or `.env` was touched by this batch.

## What it fixes

After the 16 Dec portal split, the free-trial pages are served by the staff POS address.
`RaPortalBoundary` returns 404 for `/features`, `/pricing` and `/demo` on that address —
those pages are static files on the sales site — but the trial layout
(`resources/views/ra/site/layout.blade.php`) still linked to them with `route()`, so the
header and footer links on the sign-up pages led to 404s. The brand logo also pointed back
at the staff address rather than the sales site.

## Change

- `config/ra_portals.php`: new `public_site_host` (`RA_PUBLIC_SITE_HOST`), **empty by default**.
- `App\Support\RaPortalHosts::salesSiteBase()` / `::salesUrl()`: return an `https://` base for
  the configured sales host, or null when it is unset, malformed, or is the host being served.
  `salesUrl()` falls back to the in-app URL, so a single-host install is unchanged.
- The trial layout uses those for Features, Pricing, See a demo (header and footer) and the
  brand link. Nothing else in the layout changed.

No migration, no schema change, no new route, no new permission. Tenant and role behaviour is
untouched: these are links on a public, unauthenticated page and the boundary still decides
what each host may serve.

## Tests

- New: `pos/tests/Feature/RaSalesSiteLinksTest.php` — 5 tests, 29 assertions.
  Covers: links point at the sales site when configured; links stay local when it is not
  (regression guard for single-host installs); the sales host keeps its own links; malformed
  or empty values are ignored; the host is matched case-insensitively.
- Full suite: **2,213 passed (12,193 assertions)**, `RA_FINANCIAL_ACTIONS_ENABLED=true php artisan test`
  (PHPUnit, SQLite in memory, synthetic data).

## Rollback

Code only. Revert the commit, or leave `RA_PUBLIC_SITE_HOST` unset — with it unset the pages
render exactly as they do now, so the flag can be reverted without a deploy.

## Still needed from the owner

To use it on live, `RA_PUBLIC_SITE_HOST` must be set to the sales-site host in the live `.env`.
That is a live change and is not done from a scheduled run.

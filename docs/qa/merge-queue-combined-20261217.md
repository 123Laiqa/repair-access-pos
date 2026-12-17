# The merge queue, combined into one branch — 17 Dec 2026

Branch: `claude/merge-queue-combined-20261217`. Pushed, not merged, no PR opened.
Nothing here is deployed. No live `.env` was touched and no flag was switched on.

## Why this branch exists

By 17 Dec the review queue was nine branches deep and the oldest of them was the
change actually running on live, so `main` did not match live. Reviewing nine
branches in dependency order is most of the cost. This branch is all of that work
merged once, tested together, for a single review.

It took **two** merges, because the queue was not one stack. It was two lines that
had diverged:

- **Line A — PR 100** (`claude/go-live-bundle-20261216`), 14 commits off `main`:
  trade website batches 1 and 2, trial auto-setup, the portal split itself, the
  draft legal pages, the multibuy amount-due fix, and the strict-MySQL migration CI.
- **Line B — the portal-split link fixes**, 8 commits, also off `main`: the
  free-trial hotfix now on live, then one fix per stranded path.

Both lines independently implemented "let the free-trial sign-up run on the staff
address" — Line A as `cc5803a`, Line B as `1498cef` (the one on live). That overlap
is why the two lines conflict and why neither could simply be merged after the other.

## The conflicts, and how they were resolved

Three files, all in the portal-split core:

| File | What happened | Resolution |
|---|---|---|
| `pos/config/ra_portals.php` | Line A added `trial_on_staff_host`; Line B added the same key plus 8 more | Union. Line B's key list is a strict superset, so no key is duplicated or lost. |
| `pos/app/Support/RaPortalHosts.php` | Line A added `TRIAL_KEY`, `trialOnStaffHost()`, `trialPath()`; Line B added those plus 14 more helpers | Union. Checked for duplicate function definitions: none. |
| `pos/app/Http/Middleware/RaPortalBoundary.php` | Both define `$trial` identically (git auto-merged it, one copy); the two `abort_unless` lines conflicted | Kept Line B's, which is Line A's condition plus `$customer` and `$verifiedImage`. One `abort_unless` remains. |

Checks run on the resolved files: no conflict markers, `php -l` clean on all three,
no duplicate function names in `RaPortalHosts`, no duplicate keys in `ra_portals.php`,
exactly one `abort_unless($common` in the boundary.

**Nothing was dropped from either line.** The resolution is additive in all three files.

## Duplicate work, to be dropped not merged

`claude/trial-footer-links-20261217` is `918adf9` on top of PR 100. That commit and
Line B's `b0a263e` are the same fix — both add `RA_PUBLIC_SITE_HOST`, `salesSiteBase()`
and `salesUrl()`, and both repoint the trial pages' Features, Pricing and Demo links.
Two sessions did the work in parallel. `b0a263e` is the one in this branch: it also
carries an 82-line test file and a QA note, where `918adf9` carries 21 test lines.

`claude/trial-footer-links-20261217` can be deleted unmerged. Its only unique content
is that duplicate. The one thing it had that Line B lacked — the `.env.example`
entries — is included here (below).

## Added in this branch, beyond the merges

`pos/.env.example` documented 1 of the 9 new portal flags. The other 8 existed only in
`config/ra_portals.php` comments, so anyone configuring a host had no list of them.
All 9 are now in `.env.example`, each `false`, with a line saying what it serves and
where. No behaviour change — `.env.example` is not read at runtime.

## Tests

`RA_FINANCIAL_ACTIONS_ENABLED=true php artisan test`, full suite, on the merged tree:

**2,312 passed, 12,686 assertions, 0 failures.** (Line B alone was 2,284; PR 100 adds 28.)

The suite is SQLite in-memory, so the three migrations Line A brings were also checked
by hand against the live server's `NO_ZERO_DATE` and `STRICT_TRANS_TABLES`:

- `2026_12_16_170000_create_ra_hosting_setups.php`
- `2026_12_16_180000_trade_website_accounts_orders.php`
- `2026_12_16_200000_create_ra_website_sections.php`

Every index, unique and foreign key has an explicit short name (longest auto-generated
name is `ra_website_sections_ra_shop_id_foreign`, 38 characters, well inside 64). No
table has a second `TIMESTAMP NOT NULL` without a default: the extra date columns are
all `dateTime()->nullable()`. Line A's `b186a9c` also adds strict MySQL 8 and MariaDB
migration runs to CI, which is the durable version of this check.

## Review order, if the branches are reviewed separately instead

PR 100 first, then Line B in this order: `1498cef`, `b0a263e`, `fe60ec5`, `29512a5`,
`944dbe5`, `1b65007`, `9eb8e78`, `53a2292`. The same three conflicts appear at the
Line B boundary either way.

## Flags this branch adds — all default off

Merging changes no behaviour. Each needs a live `.env` change to take effect, none
made here:

| Flag | Fixes |
|---|---|
| `RA_TRIAL_ON_STAFF_HOST` | free-trial sign-up on the staff address (**already true on live**) |
| `RA_PUBLIC_SITE_HOST` | trial pages' Features / Pricing / Demo links |
| `RA_CUSTOMER_LINKS_ON_STAFF_HOST` | newsletter unsubscribe, trade invites |
| `RA_MACHINE_ENDPOINTS_ON_SERVICE_HOSTS` | Zapier API, WhatsApp webhook |
| `RA_ACCOUNT_PAGES_ON_PORTAL_HOSTS` | the seven signed-in `/account/*` pages |
| `RA_WEBSITE_MEDIA_ON_PORTAL_HOSTS` | shop logo, favicon, banner |
| `RA_THEME_PAGES_ON_PORTAL_HOSTS` | Theme Store demos and storefront preview |
| `RA_VERIFIED_IMAGES_ON_PORTAL_HOSTS` | Super Admin image review's photos |
| `RA_PROVIDER_WEBHOOK_URLS_ON_SERVICE_HOST` | the Stripe and Dojo addresses shown on screen |

Set the last one **before** configuring either provider's webhook. While it is off, the
address printed for an operator to paste into Stripe's or Dojo's dashboard is one the
provider will get a 404 from.

## Rollback

Revert the merge commit (`-m 1`) and `main` is back at `3654422`. Because every flag
defaults to off, a merge alone is inert: the rollback that matters is unsetting a flag
in the live `.env`, which takes effect on the next request and needs no deploy.

## Still needs a decision, not code

- The four cross-portal navigation links (Super Admin → POS and back) recorded in
  `RaPortalViewLinkCoverageTest`'s `KNOWN_CROSS_PORTAL` list.
- `s/{slug}`, the customer-app short link: which address serves it.
- The wildcard `*.sites.` shop-site hosts, for the Theme Store plan.

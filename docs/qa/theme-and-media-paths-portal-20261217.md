# QA: shop images and Theme Store pages under the portal split

17 Dec 2026. Branch `claude/theme-media-paths-portal-20261217`, based on
`claude/account-pages-portal-20261217`. Sandbox only: nothing deployed, no
migration, no schema change, no live change.

## What this batch is

Three more paths stranded by the portal split, found by the route coverage guard
added in the previous batch rather than by reading routes. All three are
**live-affecting with `RA_THEMES_ENABLED` on**, and all three are the pages the
Theme Store launch depends on:

| Path | Who links to it | What happens today |
|---|---|---|
| `website-media/{shop}/{file}` | Website settings (logo/favicon preview), Theme gallery branding bar and cards, and the website API payload handed to a shop's storefront | every one of those images 404s |
| `theme-demo/*` | "Live demo" in the shop gallery, "Open demo" in Super Admin → Theme catalogue | the demo page 404s |
| `storefront-preview/{token}/*` | "open your website preview" in Website Management | the preview 404s (staging flag, so latent) |

The previous run recorded these in the guard's `KNOWN_STRANDED` list on the
grounds that they were meant for the wildcard `*.demo.` / `*.sites.` hosts that
are not provisioned. Re-reading how the app builds the links shows that is only
half true, and that the half that matters is decided already:

- `RaThemeShop::demoUrl()` uses `https://<slug>.<demo_domain><path>` **when
  `RA_THEME_DEMO_DOMAIN` is set, and `url($path)` — the current host — when it is
  not**. It is not set, so the demo link the gallery renders today points at the
  portal host the gallery is being viewed on.
- `RaStorefrontPreview::url()` is `url('/storefront-preview/<token>')`, likewise
  the current host, and the link lives on a `pos/*` page.
- `website-media` URLs are built with `url()` wherever the shop's logo is shown,
  including inside the `api/v1` website payload, where the current host is the
  service origin.

So the question "which host answers these" is answered by the app's own link
building, not by a hosting decision. The wildcard shop-site hosts (`*.sites.`)
remain a genuine open decision and are untouched here.

## The change

Two flags, both **off by default**, so the diff is inert until set. They are
separate because they carry different risk: the images are a plain live defect to
fix, the demo and preview pages open two public pages.

`RA_WEBSITE_MEDIA_ON_PORTAL_HOSTS`
: `website-media/{shop}/{file}` follows the same rule as `storage/*` — served on
  either portal address or on a `RA_SERVICE_HOSTS` origin, 404 elsewhere. GET and
  HEAD only. The boundary matches a numeric shop and a single plain filename
  segment; the controller keeps its own strict filename pattern and existence
  check, so the boundary recognises the shape of the path and validates nothing
  twice.

`RA_THEME_PAGES_ON_PORTAL_HOSTS`
: `theme-demo/*` is served on **both** portal addresses, because both the shop
  gallery and the Super Admin theme catalogue link to it, and additionally on a
  host under `RA_THEME_DEMO_DOMAIN` when that is configured — the exact address
  `demoUrl()` builds. `storefront-preview/*` is served on the **staff address
  only**: it is a shop's own preview, linked from a POS page, and the operator
  portal has no use for it.

No new route, no migration, no permission change, no change to any controller.
Every page keeps its own feature gate (`RA_THEMES_ENABLED`,
`RA_THEME_SHOP_ENABLED`, `RA_STOREFRONT_PREVIEW_ENABLED`) and the preview keeps
its signed-token check. The flags decide which host answers, nothing else.

MySQL migration checks (long auto-generated index names; more than one
`TIMESTAMP NOT NULL` without a default in one table) do not apply: there is no
migration in this batch.

## Tests

Full suite, `RA_FINANCIAL_ACTIONS_ENABLED=true php artisan test`: 2,267 passed,
12,413 assertions, 0 failures (2,254 before this batch, so 13 added).

New: `pos/tests/Feature/RaPortalThemeAndMediaPathsTest.php`, 13 tests, 123
assertions with the coverage guard.

- Images served on staff, operator and a service origin; refused on an unknown
  host; refused with the flag off on every host; served end to end through
  boundary, route, controller and a real uploaded file, and 404 end to end with
  the flag off.
- Demos served on both portals; refused on a service origin and an unknown host;
  refused with the flag off; served on a host under a configured demo domain and
  refused on that host while the domain is unset, on the demo domain itself, and
  on a host that merely ends with the same letters; a malformed or empty demo
  domain opens nothing.
- Preview served on the staff address and refused on the operator address, a
  service origin and an unknown host; refused with the flag off.
- Nothing changes when `RA_PORTAL_SEPARATION` is off.

Scope checks, so the flags do not become a way past the boundary for anything
else: a non-numeric shop segment, a traversal attempt, a nested path, the bare
prefix and a POST to an image are all refused.

The ten `KNOWN_STRANDED` entries for these paths are removed from
`RaPortalRouteCoverageTest`, which now proves they are reachable; its third test
would fail if any entry still listed a route that is served. `s/{slug}` and the
app's three sales-site pages remain the only stranded entries.

## Tenant, role and branch checks

- `website-media` is scoped by the shop id in the path and was already public and
  unauthenticated; the controller resolves the file inside that shop's own
  directory only. The flag adds no cross-shop read: a request for shop A's image
  returns shop A's image on either portal, exactly as on a single host.
- The theme demos use sample data only and carry no shop, branch or session.
- `storefront-preview` resolves its shop from the signed token
  (`hash_hmac(... , app.key)`); serving it on the staff address does not widen
  which shop a token resolves to, and an unsigned or altered token still 404s.
- No role or permission check is touched. A signed-in actor's portal is still
  decided by `RaPortalHosts::allowsActor()`.

## Rollback

Leave both flags unset, or remove them from the live `.env`: every one of these
paths falls through to exactly today's behaviour. To revert the code, revert the
branch; it touches `config/ra_portals.php`, `app/Support/RaPortalHosts.php`,
`app/Http/Middleware/RaPortalBoundary.php` and the two test files, and nothing
else.

## Live readiness (separate from the sandbox proof above)

Not verified live and not deployed. To take effect on the live portals this
branch needs merging and `RA_WEBSITE_MEDIA_ON_PORTAL_HOSTS=true` (and, when the
Theme Store demos are wanted, `RA_THEME_PAGES_ON_PORTAL_HOSTS=true`) in the live
`.env`. Both are product-owner actions in a chat session; nothing here touches the
live server.

Check after it goes live: the logo and favicon previews on POS Admin → Website
Management → Website settings display instead of showing a broken image, and a
shop storefront that reads its logo from the website API shows it again.

# Shop-hosted website with the POS as backend (split hosting)

The shop's own cPanel serves the website files. Five storefront paths are forwarded,
signed, to the Repair Access POS by a small bridge, so the browser only ever talks to
the shop's own address: no CORS, first-party session cookie, and the signing key
stays in a PHP file the web server refuses to serve.

| Path (same origin) | Method | Purpose |
|---|---|---|
| `/shop-catalogue.php` | GET | Published catalogue, home sections, shop profile and fulfilment options |
| `/shop-postcode.php?postcode=` | GET | Postcode check (throttled) |
| `/shop-request.php` | POST, JSON | Customer requests. Refused unless `Origin` is exactly the site's own address |
| `/shop-paid.php?ref=` | GET | Back from Stripe's payment page (retail website checkout); asks Stripe, never trusts the URL |
| `/retail-account.js` | GET | Customer account script |
| `/storefront/account/*` | GET/POST | Customer account (`session` returns the CSRF token for later POSTs) |

Setup (Super Admin):

1. Website Domains (in the shop's POS): add the address with the shop's main branch.
   Needed for `/storefront/account/*`.
2. Super Admin > Frontend sites: add the same address for the shop, choose the branch,
   tick "storefront", download the install package.
3. In the address's document root: upload `ra-config.php`, upload the package's
   `index.php` renamed to `ra-bridge.php`, and use `storefront-only.htaccess` as `.htaccess`.
   Remove any older `shop-catalogue.php` / `shop-request.php` bridge files.
4. Check `/shop-catalogue.php` returns the right shop name and `/ra-config.php` returns 403.

Covered by `RaFrontendSitesTest::test_split_host_storefront_reads_only_its_own_shop_and_checks_origin`.

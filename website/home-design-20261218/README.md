# Repair Access home page design, 18 Dec 2026

Approved by the product owner on 18 Dec 2026 (call). Not merged, not deployed.

`index.html` is the whole page in one file: HTML, CSS and JavaScript, no build step and no
third-party requests apart from Google Fonts. `src/p1.html` to `src/p6.html` are the same page
in parts (concatenate them in order to get `index.html`):

- `p1.html` head, base styles, nav dropdown styles
- `p2.html` POS booking demo and Repair Agent video styles
- `p3.html` IMEI, website, theme store, integrations, pages, footer styles
- `p4.html` header, hero, Repair Agent video, POS booking demo markup
- `p5.html` IMEI, website, features, integrations, modes, wallpaper, theme store, footer markup
- `p6.html` all JavaScript and the data (themes, integrations, features, apps, devices)

    cat src/p1.html src/p2.html src/p3.html src/p4.html src/p5.html src/p6.html > index.html

## What it contains

- Nav dropdowns for Theme store, Features, Mobile and Integrations (hover on desktop, accordions on phones).
- A page for every dropdown item, as hash routes: `#/features/<name>`, `#/apps/<name>`,
  `#/integrations` and `#/integrations/<group>`.
- Theme store: search, filters (Retail, Trade, Buy, Sell, Accessories, Parts, Free, Premium) and
  phone-size previews; a theme opens as a full sample page in a new tab.
- Integrations section: 66 integrations in 10 groups, from `competitor-integrations.md`
  (what the top 20 repair POS systems offer).
- Repair Agent video: a scripted, simulated screen recording (sample customer, fictional trade sellers).
- POS booking demo: search first, device type, model, repair, name and phone, job done, booking list. No time slots.

## Before it goes live

- The integrations and apps pages show integrations and apps that are not built or not switched on yet
  (only SumUp, Worldpay and Stripe payments are built; Xero and QuickBooks are simulated; marketplaces
  are on hold). The `posweb` rule is "only features the POS has today", so the owner should confirm this
  wording, or the pages should be marked "coming soon", before release.
- Log in, Start free trial and Contact links point to `#top` placeholders. Point them at the POS
  subdomain the way `website/posweb/build.py` does.
- The existing sales site in `website/posweb` is not changed by this folder.

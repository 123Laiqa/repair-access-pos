# SPT Manchester theme contract (preview engine)

Each design is a folder `themes/<slug>/` with three files. `python3 build.py <slug>` bundles the shared
engine (`engine/`) with the theme into `dist/<slug>.html`.

The engine already does every page and feature: live stock badges, exact-model compatibility, search with
type-ahead, listing with filters, product page, Quick Order, basket, checkout, trade sign-in / apply /
account, price locking (prices only for approved trade accounts), the preview panel and toasts.
A theme only replaces: the **header**, the **parts home page** (`#/`), the **accessories home page**
(`#/accessories`) and the **footer**, plus a CSS file that restyles everything (shared pages included).
Do NOT edit anything in `engine/`.

## theme.json
```json
{ "slug": "mobilefun", "name": "Gadget Store", "inspiredBy": "Mobile Fun", "testweb": "testweb2",
  "fonts": "https://fonts.googleapis.com/css2?family=...&display=swap",
  "description": "One line for the Theme Store." }
```
`name` is an original design name for the Theme Store (not the reference site's name or brand).

## theme.js
```js
window.SPT_THEME = {
  id: 'mobilefun',                 // body gets class theme-mobilefun
  header(c) { return `...`; },      // HTML string for <header id="site-header">
  partsHome(c) { return `...`; },   // HTML string for #/  (parts department home)
  accHome(c) { return `...`; },     // HTML string for #/accessories
  footer(c) { return `...`; },      // HTML string for <footer id="site-footer">
  afterHeader(c) {}, afterHome(c) {} // optional: bind extra JS (carousels, tabs)
};
```
`c` (context) gives: `D` (data: brands, models, partCategories, accessoryCategories, products, deliveryTypes),
`API`, `icon(name, cls)`, `esc`, `gbp`, `modelName(id)`, `catOf(p)`, `thumb(p, size)` (size '', 'sm', 'lg', 'xs'),
`stockBadge(v)`, `compatChips(p)`, `priceBlock(v)`, `partRow(p)`, `accCard(p)` (ready-made product row/card
HTML with working variant select, stock, locked/visible price and Add button), `products([ids])`,
`dept` ('parts' | 'accessories'), `user`, `userState` ('visitor'|'unverified'|'pending'|'approved'),
`canSeePrices`, `acctLabel`, `acctSub`, `acctHref`, `cats` (categories of the current dept), `searchPlaceholder`.

Icons available for `icon()`: search cart user lock check x screen battery port back camera tool case shield
plug cable speaker headphones bolt truck list menu chevron alert phone box.

### Header MUST contain (the engine binds these)
- `<form id="search" role="search" autocomplete="off">` with `<input id="q" name="q" type="search">`, a submit
  button and `<div class="suggest" id="suggest" hidden></div>` inside the form (the type-ahead dropdown).
  The form must have `position: relative` so `.suggest` drops below it.
- A basket link `href="#/basket"` containing `<i data-basket-count hidden>0</i>`. Optional `<span data-basket-total></span>`
  is filled with the basket total for approved accounts (empty otherwise).
- An account link `href="${c.acctHref}"` showing `${c.acctLabel}` / `${c.acctSub}`.
- Links to `#/` (Parts) and `#/accessories` (Accessories) so both departments are reachable, the current one
  marked (`c.dept`), and a link to `#/quick-order` (Quick Order).
- Category links for the current dept: `c.cats.map(x => href "#/c/${c.dept}/${x.id}")`.
- A small "PREVIEW · sample data" flag somewhere in the header.

### Home pages
- Parts home: include a device finder form so trade buyers can jump to exact-fit parts:
  `<form id="finder" data-dept="parts">` with `<select name="brand">` (options from `c.D.brands`),
  `<select name="model">` (left empty; the engine fills it), optional `<select name="cat">` (part categories),
  and a submit button. The engine binds it. Use `data-dept="accessories"` for an accessories finder.
- Use `c.partRow(p)` / `c.accCard(p)` for any product you show so Add-to-basket, stock and price locking work.
  Products on home pages: e.g. `c.products(['scr-iphone-14-pro-max','bat-iphone-13','chg-iphone-15','scr-galaxy-s23','bat-iphone-14-pro-max'])`
  for parts; accessories ids: spt-chr-20w-pd, spt-chr-65w-gan, spt-cbl-cc-1m, spt-cbl-cl-1m, spt-pwb-10k,
  spt-pwb-20k-pd, spt-spk-mini, spt-spk-party, spt-hp-tws-pro, spt-hp-over-bt, spt-hp-wired-c,
  case-CLR-iphone-15-pro-max, case-ARM-iphone-15, tg-iphone-15-pro-max, tg-iphone-14.
- Model search links: `#/search?dept=parts&q=${encodeURIComponent(c.modelName(id))}`. Model ids: iphone-15-pro-max,
  iphone-15-pro, iphone-15, iphone-14-pro-max, iphone-14-pro, iphone-14, iphone-13, iphone-12, galaxy-s24-ultra,
  galaxy-s23, galaxy-a54, pixel-8-pro, pixel-8. Category links: `#/c/parts/<id>` / `#/c/accessories/<id>`.
- No real photos are available: use CSS shapes, gradients, icons and `c.thumb()` placeholders. No external images.
- Copy: SPT Manchester is a UK trade supplier of mobile phone parts and accessories in Manchester, trade only,
  prices for verified accounts, order by 4pm for next-day UK dispatch, trade counter collection in Manchester.
  Do not invent phone numbers, addresses, ratings, review counts, awards or customer names. Plain British English.

### Footer
Columns of links using only routes that exist: `#/`, `#/accessories`, `#/quick-order`, `#/signin`, `#/apply`,
`#/account`, `#/contact`, `#/delivery`, `#/basket`. End with "Private preview build · sample data · not the live site".

## theme.css
- Override the engine's tokens in `:root` (`--blue` is the primary/brand action colour, `--blue-700` its hover,
  `--ink`, `--muted`, `--line`, `--bg`, `--card`, `--radius`, `--font`, `--font-logo`, `--tint-blue`) so the shared
  pages (listing, product, basket, checkout, account) pick up the theme's look automatically.
- Style your own header/home/footer classes. Prefix new classes with a short theme prefix (e.g. `mf-`) to avoid
  clashing with engine classes. Engine classes you may restyle: `.btn`, `.btn.primary`, `.card`, `.row`, `.thumb`,
  `.stock`, `.price`, `.chip`, `.panel`, `.crumbs`, `.filters`, `.list-head`, `.summary`, `.suggest`, `.sg`.
- Must work from 360px to 1440px wide (header collapses sensibly on mobile; no horizontal scroll).
- Keep contrast readable (WCAG AA for text).

## Look
Follow the reference site's layout, hierarchy, colour mood and density closely enough that the owner recognises
"the Mobile Fun style" etc., but make it SPT's own: SPT logo/wordmark ("SPT" mark + "Smart Part Traders"),
no copied logos, brand names, slogans, photos or text from the reference site.

## Sections and admin switches (added 18 Dec, 13:10)
The shop admin can switch each section of the site on or off: Parts, Accessories and, for themes that have it, Phones.
- In theme.js set `sections: ['parts', 'accessories']` (or `['parts', 'accessories', 'phones']`), in the order the theme
  presents them. Default is parts + accessories.
- `c.sections` is the list of sections switched ON right now, in theme order: `[{ id, label, href, icon, on }]`
  (`on` = current department; hrefs are `#/`, `#/accessories`, `#/phones`). `c.sectionOn('parts')` etc. tells you
  whether a section is on.
- The header's department tabs/links MUST be built from `c.sections`, never hard-coded, so a switched-off section
  disappears. Any home-page block, mega-menu, footer column or link that points into another section
  (`#/c/parts/...`, `#/search?dept=accessories...`, "Need parts too?" cards, etc.) must be wrapped in `c.sectionOn(...)`.
- If Parts is switched off, `#/` shows the first section that is on, so the logo can keep linking to `#/`.
- Phones department: categories `c.D.phoneCategories` (iphone, galaxy, pixel), products with ids `ph-<model id>`
  (e.g. `ph-iphone-15-pro-max`, `ph-galaxy-s24-ultra`, `ph-pixel-8`), variants are storage and condition
  (Brand new sealed / Refurbished Grade A / Grade B). Show them with `c.phoneCard(p)` (same as accCard).
  Routes: `#/phones`, `#/c/phones/<cat>`, `#/search?dept=phones&q=...`. Finder: `<form id="finder" data-dept="phones">`.
  A theme with phones provides `phonesHome(c)`; otherwise the engine's plain phones page is used.

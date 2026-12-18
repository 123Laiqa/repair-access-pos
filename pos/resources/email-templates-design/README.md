# Customer email designs (design files only)

30 customer emails, each in 4 designs (Classic, Modern, Minimal, Bold): 120 email-safe,
Blade-ready HTML files with PNG previews. Built 18 Dec 2026.

**Status: design files only.** Nothing here is wired into the app, routed, sent or live.
The app does not load anything from this folder. Wiring it in is a separate, approved step
behind a feature switch (see the spec).

## Folder layout

| Path | What it is |
|---|---|
| `classic/`, `modern/`, `minimal/`, `bold/` | One folder per design. Each holds `<template_key>.html` (Blade-ready) and `<template_key>.png` (preview with sample data). 30 of each. |
| `contact-sheet-<design>.png` | All 30 emails of one design on one sheet. |
| `tests/` | Proof that swaps don't break the layout: `sheet-<design>-logo-contact.png` (wide logo, tall logo, no logo with a very long shop name, long address with 3 phone numbers) and `sheet-<design>-colours.png` (navy, teal, red, orange, yellow, black), plus the single previews behind them. |
| `templates.json` | Every template: key, name, group, tone, marketing flag, subject, preheader and the variables it uses. |
| `SPEC-pos-admin-email-designs.md` | Spec for the POS admin picker (Settings > Customer emails), data table, defaults, colour helper in PHP, and test plan. |
| `generator/` | The Python scripts that built the HTML and previews (`python3 build.py all`, then `python3 tests.py`). Output defaults to this folder; set `EMAIL_DESIGN_OUT` to write elsewhere. Needs WeasyPrint, pypdfium2, Pillow and numpy. |

## The HTML

- 600 px wide, `role="presentation"` tables, inline CSS, `bgcolor` attributes,
  bulletproof buttons with an Outlook (MSO) fallback, a hidden preheader, and one small
  `<style>` block for mobile tweaks only. Don't run them through a CSS inliner.
- To use one in Laravel, copy it to
  `resources/views/emails/designs/<design>/<template_key>.blade.php` unchanged
  (only the extension changes). The view name is then `emails.designs.{design}.{key}`.

## Placeholders

Standard Blade: `{{ $var }}` for values, `@if(!empty($var)) ... @endif` around anything
optional, `@foreach` for lists. Every optional row is wrapped, so a missing value hides
its row instead of leaving a gap.

Shared variables in every email:

- Shop: `$shop_name`, `$shop_tagline`, `$shop_address`, `$shop_email`, `$shop_website`,
  `$shop_website_url`, `$footer_note`
- Logo: `$shop_logo_url`, `$logo_width`, `$logo_height`, `$show_shop_name_with_logo`
- Phones: `$shop_phones` (list of `label`, `number`, `tel`, any length)
- Hours: `$opening_hours` (list of `days`, `times`)
- Customer: `$customer_first_name` (fall back to `there`)
- Links: `$review_url`, `$unsubscribe_url` (marketing emails only)
- Colour: `$brand_color`, `$brand_on_color`, `$brand_ink`, `$brand_soft`
- Lists where used: `$items` (`name`, `meta`, `total`), `$totals` (`label`, `value`),
  `$articles` (`title`, `summary`, `url`)

Each template's own variables (for example `$device_name`, `$job_number`,
`$quote_total`) are listed per template in `templates.json`. Subjects in
`templates.json` use the same placeholders.

## Colour option rules

- Each email has its own colour. Default is the shop's brand colour; the shop can pick
  any custom colour.
- The POS works out three helper colours from the one picked (PHP `emailColours()` in
  the spec), so any colour stays readable:
  - `brand_on_color`: white or near-black, whichever reads better on the colour
    (light colours such as yellow get dark text automatically).
  - `brand_ink`: the colour darkened until it passes WCAG AA (4.5:1) on white, used for
    coloured text and links.
  - `brand_soft`: a 10% tint for light backgrounds.
- Status badges keep fixed meaning colours (green done, blue info, amber needs action,
  red overdue, grey neutral) whatever the shop colour.

## Logo and contact details

- The logo sits in a fixed 200 x 52 px box. The POS scales it to fit, keeping its shape,
  and passes `$logo_width` / `$logo_height`. Never pass the original size.
- On coloured headers (Classic, Bold) the logo sits on a small white pad so dark or
  transparent logos stay visible.
- Wide wordmark logos hide the duplicate shop name; square and tall logos show it beside
  them; no logo shows the name as text.
- Long names, addresses, emails and websites wrap; phones are a list of any length.

## Still to check before go-live

- **Real inbox rendering still needs checking.** The previews were drawn with a PDF engine
  (WeasyPrint), not a mail app. Send each design to Gmail (web and app), Outlook (desktop
  Windows and web), Apple Mail (iPhone and Mac) and Yahoo before going live. Outlook
  desktop shows square corners instead of rounded ones.
- Compile check with real Laravel Blade (the previews used a small Blade-subset renderer).
- Marketing emails (`review_request`, `loyalty_offer`, `promotion_giveaway`,
  `we_miss_you`, `newsletter`) must only go to customers who opted in, and always carry
  the unsubscribe link.

All sample data in the previews is made up.

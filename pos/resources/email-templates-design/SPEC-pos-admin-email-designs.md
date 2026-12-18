# Repair Access POS: customer email designs, spec for the POS build

Design work only. Nothing here is wired into the app or live. Built 18 Dec 2026.

## What's in this folder

| Path | What it is |
|---|---|
| `classic/`, `modern/`, `minimal/`, `bold/` | 30 email templates per design: `<template_key>.html` (Blade-ready) and `<template_key>.png` (preview with sample data) |
| `contact-sheet-<design>.png` | All 30 emails of one design on one sheet |
| `tests/sheet-<design>-colours.png` | Same email in 6 colours (navy, teal, red, orange, yellow, black) |
| `tests/sheet-<design>-logo-contact.png` | Wide logo, tall logo, no logo with a very long shop name, long address with 3 phone numbers |
| `templates.json` | Every template: key, name, group, tone, marketing flag, subject, preheader, and the variables it uses |
| `generator/` | The Python scripts that built the HTML and previews |

The four designs:
- **Classic**: shop colour header with logo, status badge, details box, full-width button, grey footer. Closest to the approved sample.
- **Modern**: thin colour bar, light tinted hero card, stacked details, rounded pill button, dark footer.
- **Minimal**: white page, serif heading, hairline rows, small square button, plain footer.
- **Bold**: big colour hero with large heading, heavy black-bordered details, black uppercase button, black footer.

## The 30 templates (key: name)

Repairs: `booking_confirmed`, `device_checked_in`, `quote_ready`, `repair_in_progress`, `parts_delayed`, `ready_for_collection`, `collection_reminder`, `repair_completed`
Sales: `order_receipt`, `order_shipped`, `click_collect_ready`, `refund_issued`
Trade: `trade_account_approved`, `trade_order_confirmed`, `trade_invoice`, `payment_overdue`
Buyback: `buyback_offer`, `device_received`, `buyback_payment_sent`
Appointments: `appointment_reminder`, `appointment_changed`
Customer care and marketing: `review_request`, `thank_you`, `loyalty_offer`, `promotion_giveaway`, `we_miss_you`, `newsletter`
Account: `welcome`, `password_reset`, `invoice_statement`

Marketing emails (`review_request`, `loyalty_offer`, `promotion_giveaway`, `we_miss_you`, `newsletter`) show an Unsubscribe line and must only go to customers who agreed to marketing (UK PECR/GDPR).

## Adding them to the Laravel app

1. Copy each file to `resources/views/emails/designs/<design>/<template_key>.blade.php` (rename `.html` to `.blade.php`, content unchanged).
2. One Mailable (or a trait) picks the view: `emails.designs.{design}.{key}`, falling back to `classic` if the file is missing.
3. Subject: use `subject` from `templates.json` (it holds the same `{{ $var }}` placeholders), rendered with `Blade::render()`.
4. Pass the shared variables below plus the template's own variables listed in `templates.json`. Every details row is wrapped in `@if(!empty(...))`, so a missing value hides its row instead of breaking the layout.
5. Keep CSS inline. Don't run the views through a CSS inliner that rewrites them; they are already inlined. The one `<style>` block only holds mobile tweaks.

### Shared variables (every email)

| Variable | Source / rule |
|---|---|
| `$shop_name`, `$shop_tagline` | Shop settings. Tagline optional. |
| `$shop_logo_url` | Absolute https URL. Empty = shop name shown in text instead. |
| `$logo_width`, `$logo_height` | POS scales the logo to fit inside a **200 x 52 px** box, keeping its shape, and passes the result. Never pass the original size. |
| `$show_shop_name_with_logo` | Default: true when the logo is roughly square or tall (width / height < 2.5), false for wide wordmark logos. Shop can override. |
| `$shop_address`, `$shop_email`, `$shop_website`, `$shop_website_url` | Shop settings. Long values wrap. |
| `$shop_phones` | Array of `['label' => 'Shop', 'number' => '01282 000 000', 'tel' => '+441282000000']`. Label optional. Any number of phones. |
| `$opening_hours` | Array of `['days' => 'Mon to Sat', 'times' => '9:30 AM to 6 PM']`. |
| `$footer_note` | Optional, e.g. company number and VAT number. |
| `$review_url`, `$unsubscribe_url` | Review link (hidden when empty); unsubscribe link for marketing emails. |
| `$customer_first_name` | Fall back to `there` when unknown, so headings read "Good news, there!". |
| `$brand_color`, `$brand_on_color`, `$brand_ink`, `$brand_soft` | Colour for this email, worked out as below. |
| `$items`, `$totals` | For receipts, orders, invoices, statements: items `['name','meta','total']`, totals `['label','value']` (last total is shown bold). |
| `$articles` | Newsletter: `['title','summary','url']`. |

### Colour option (per template)

The shop picks one colour per email (default: the shop's brand colour). The POS works out three helper colours so any colour stays readable, light yellow included:

```php
function emailColours(string $hex): array
{
    [$r, $g, $b] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
    $lum = function ($r, $g, $b) {
        $c = fn ($v) => ($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        return 0.2126 * $c($r) + 0.7152 * $c($g) + 0.0722 * $c($b);
    };
    $contrast = fn ($a, $b) => (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    $L = $lum($r, $g, $b);
    // text on the colour: white or near-black, whichever reads better
    $on = $contrast($L, 1.0) >= $contrast($L, $lum(17, 17, 17)) ? '#FFFFFF' : '#111111';
    // the colour used as text on white: darkened until it passes WCAG AA (4.5:1)
    $t = 0; [$ir, $ig, $ib] = [$r, $g, $b];
    while ($contrast($lum($ir, $ig, $ib), 1.0) < 4.5 && $t < 1) {
        $t += 0.05; [$ir, $ig, $ib] = [$r * (1 - $t), $g * (1 - $t), $b * (1 - $t)];
    }
    $hexOf = fn ($r, $g, $b) => sprintf('#%02X%02X%02X', round($r), round($g), round($b));
    // light tint for backgrounds: 10% colour, 90% white
    $soft = $hexOf($r * 0.1 + 229.5, $g * 0.1 + 229.5, $b * 0.1 + 229.5);
    return [
        'brand_color' => strtoupper('#' . ltrim($hex, '#')),
        'brand_on_color' => $on,
        'brand_ink' => $hexOf($ir, $ig, $ib),
        'brand_soft' => $soft,
    ];
}
```

Status badges keep fixed meaning colours (green done, blue info, amber needs action, red overdue, grey neutral), so they never clash with the shop colour.

### Logo and contact details can't break the layout

- The logo always sits in a fixed 200 x 52 px box. On coloured headers (Classic, Bold) it sits on a small white pad, so dark or transparent logos stay visible on any colour.
- Wide wordmark logos hide the duplicate shop name; square and tall logos show it beside them; no logo shows the name in text.
- Long names, addresses, emails and websites wrap. Phones are a list of any length.
- Tested combinations are in `tests/`.

## POS admin: Settings > Customer emails

**List page**
- The 30 emails grouped as above. Each row: name, on/off switch, current design name and a colour dot, "Edit".
- Top bar: "Apply one design to all emails" (pick design, confirm) and "Reset all to default".

**Edit page (one email)**
- Design picker: 4 cards (Classic, Modern, Minimal, Bold), each with a thumbnail of *this* email.
- Colour: "Use my brand colour" (default) or "Custom colour" with a picker and 8 swatches. No contrast warning is needed, because the helper colours keep text readable.
- Live preview on the right, built from the real view with sample data and the shop's own logo, colour and contact details. Desktop / mobile toggle (600 px and 375 px wide).
- "Send a test email" to the signed-in admin's address (or one typed address), using sample data.
- Save / Cancel / Reset this email to default.
- Marketing emails show a note: only sent to customers who opted in.

**Defaults for a new shop**
- Design: Classic for all 30. Colour: shop brand colour.
- Transactional emails on. Marketing emails off until the shop switches them on.

**Data**
- Table `shop_email_settings`: `id`, `shop_id`, `template_key` (one of the 30), `design` (`classic|modern|minimal|bold`), `color` (hex, nullable = brand colour), `enabled` (bool), `updated_by`, timestamps. Unique on (`shop_id`, `template_key`).
- Missing row = defaults. Cache per shop; clear on save.
- Super Admin: can see which designs shops pick, and can turn a design off platform-wide if ever needed.

**Behind a feature switch**, off until approved, like other new POS features.

## Testing before go-live

- Send each design to Gmail (web and app), Outlook (desktop Windows and web), Apple Mail (iPhone and Mac), Yahoo.
- Outlook desktop ignores rounded corners and shows square ones; nothing else changes.
- The preview PNGs here were drawn with a PDF engine, not a real mail app, so a real-inbox check is still needed.
- Check the colour helper with very light and very dark shop colours.
- Check marketing emails are never sent to customers without consent and always carry the unsubscribe link.

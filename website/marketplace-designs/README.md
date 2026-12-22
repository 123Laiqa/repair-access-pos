# Marketplace design previews (static)

Three clickable designs for the Repair Access multi-vendor marketplace, built by Claude
from the product owner's brief (18 to 22 Dec 2026). Each folder is a self-contained static
site: `index.html`, `data.js` (sample shops and phones), `flow.js` (postcode, delivery
options, checkout), `pages.js` (find a shop, shop page, sell my phone, account).

| Folder | Design | Subdomain |
|---|---|---|
| `market/` | Design 3, Back Market style (main pick, 22 Dec) | `market.` |
| `market1/` | Design 1, Big Phone Store style | `market1.` |
| `market2/` | Design 2, Fonehouse style | `market2.` |

All data is sample data. Checkout and sell my phone are previews: no orders, payments,
emails or bookings are made, and nothing is stored on the server (browser storage only).
Pages carry `noindex` and a "Design preview" banner.

## Deploy

Product owner approved going live on 22 Dec 2026, 12:23 PM PKT, on three subdomains of the
test shop domain. Create the three subdomains in cPanel (document roots separate from the
POS website, which stays untouched on the main domain), upload each folder's four files to
its document root, and check each loads over HTTPS. Rollback: remove the subdomains.

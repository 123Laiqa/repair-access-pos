# Competitor POS integrations: 20 phone repair / retail POS products

Researched 18 Dec 2026.

**Method.** For each product I read the vendor's own integrations, apps or marketplace page where one exists, and otherwise its home page, features, pricing or sub-processor pages. When the vendor named nothing, I checked Capterra, GetApp or partner pages, and I say so where I did. This was read-only research: no sign-ins and no forms. "Coming soon" means the vendor lists the integration but says it isn't live yet. Those are shown in each section but are **not counted** in the combined table, which has its own column for them. A generic feature with no named provider (for example "your existing card machine", "SMS notifications" or "IMEI check") is noted, but it isn't counted as an integration. For the big platforms (Epos Now, Square, Shopify POS, Lightspeed, SumUp, Zettle) only the headline or featured apps are listed, plus the marketplace size where the vendor states it.

**Caveats.** Small vendors change their sites often. Some pages (the Square UK App Marketplace, Lightspeed's X-Series and R-Series lists) load with scripts and couldn't be read in full, so those lists are partial. No vendor names a UK IMEI provider such as CheckMEND. The only named device-check integration found is M360 (RepairDesk).

---

## 1. Mobile POS (mobilepos.uk)
Sources: https://mobilepos.uk/ , https://mobilepos.uk/imei-stock-management
- **E-commerce:** WordPress / WooCommerce. Syncs stock and prices with a WooCommerce shop and imports web orders as sales.
- **Payments:** none named. No card terminal is required.
- **Messaging:** a WhatsApp link to contact the vendor only. Customer notifications are mentioned but no provider is named.
- **Device checks/IMEI:** IMEI stock management is built in. No check provider is named.
- **Not named:** accounting, parts suppliers, marketplaces. The site says it doesn't calculate or submit VAT returns.

## 2. Fixory (fixory.co.uk)
Sources: https://fixory.co.uk/ , https://fixory.co.uk/features , https://fixory.co.uk/pricing
- **Accounting:** Xero (Fixory Pro)
- **Payments:** Stripe (Fixory Pro). Otherwise it records payments taken on the shop's existing card machine.
- **E-commerce/marketplaces:** Shopify, eBay (Fixory Pro)
- **Device checks/IMEI:** records the IMEI and stolen-check result at trade-in. No provider is named.
- **Messaging:** email quotes and updates. The pricing page says SMS isn't included yet.
- **Note:** the pricing page also says "connections to other accounting, payment or e-commerce services" aren't included yet, which conflicts with the Pro listing above. Treat these four as unconfirmed.

## 3. SlickCell (slickcell.com)
Sources: https://slickcell.com/ , https://slickcell.com/integrations
- **Other:** Google account sign-in for staff. This is the only named third party on the integrations page.
- **Generic only:** any existing card machine; CSV/PDF accountant exports; suppliers "on SlickCell" or by PDF email; SMS and email with no provider named; USB/camera barcode scanning; CSV stock import.

## 4. Nox (noxpos.com)
Sources: https://noxpos.com/ , https://www.noxpos.com/sub-processors
- **Payments:** Stripe (Stripe Connect, QR payments at the counter, Stripe Checkout for the online store)
- **Messaging/SMS/email:** The SMS Works (customer SMS), Resend (transactional email). Both are named as sub-processors.
- **Other:** a print agent for thermal printers and cash drawers (no brand named). Hosting is AWS and Vultr; analytics is PostHog and GTM on the marketing site only. These are infrastructure, not shop integrations.
- **Not named:** accounting, parts suppliers, IMEI.

## 5. RepairKeeper (repairkeeper.co.uk)
Source: https://repairkeeper.co.uk/
- **Payments:** Stripe (Stripe Connect for online card payments on invoices and deposits)
- **Calendar/booking:** Google Calendar (publishes appointments and checks busy times), iCal sync
- **Automation:** Zapier, Make, n8n (through its REST API and webhooks). AI agents (Claude, GPT) via the API.
- **Messaging:** custom SMTP for email. No SMS provider is named.
- **Generic only:** accounting CSV export, supplier reorder links, couriers.

## 6. Manage Repairs (managerepairs.com)
Source: https://managerepairs.com/en-gb/integrations
- **Payments:** Square (incl. Square Terminal), Stripe. *Coming soon:* PayPal
- **Messaging:** email updates (built in)
- *Coming soon:* Shopify, WooCommerce (e-commerce); Squarespace (website); Mailchimp (marketing); QuickBooks, Xero (accounting); Zapier (automation)
- **Generic only:** IMEI checks and SMS automation, with no provider named.

## 7. RepairDesk (repairdesk.co)
Sources: https://www.repairdesk.co/integration , https://help.repairdesk.co/portal/en/kb/integrations , https://feedback.repairdesk.co/updates/april-2025-updates
- **Payments:** RepairDesk Payments (own), Square, PayPal, Stripe, Paymentsense, Tyro
- **Accounting:** QuickBooks, Xero. **Tax:** Avalara.
- **E-commerce:** WooCommerce, Shopify, STACKS
- **Parts suppliers/trade:** Injured Gadgets, MobileSentrix (incl. MobileSentrix UK via OrderSync, Apr 2025), Phone LCD Parts, Wholesale Gadget Parts, Parts4Cell, Nexus Cellular, Balaji Wireless, Mobilenzo, One Source Suppliers, Reusely (buyback/trade-in)
- **Messaging/SMS/phone:** RepairDesk SMS (own), Clickatell, SMS Broadcast, SMS Global, 3CX VoIP phone system
- **Marketing:** Mailchimp, Campaigner
- **Shipping:** ShipStation
- **Device checks/IMEI:** M360 (diagnostics, IMEI network/blacklist check, data erasure)
- **Calendar/booking:** Google Calendar, appointment booking widget (own)
- **Automation/other:** Zapier, Integrately, internal wiki. Own widgets: customer portal, self check-in, buyback widget, repair tracker, customer-facing display.
- The help centre also has Insurance and Membership Plans categories, with no third-party names shown.

## 8. RepairFlow (repairflow.app)
Source: https://repairflow.app/
- **Messaging:** WhatsApp and SMS through click-to-send messages with pre-filled text from the staff member's own device. Not an API integration.
- **Other:** Excel / Google Sheets / CSV import; free migration from RepairDesk, RepairShopr and Orderry exports. Runs on Google Cloud / Firebase.
- The REST API and custom integrations are listed as "Coming soon". No named payment, accounting, e-commerce, parts or IMEI integrations.
- A Shopify App Store listing named "RepairFlow" turned up in search, but I didn't confirm it's the same product, so it isn't counted.

## 9. Orderry (orderry.com)
Source: https://orderry.com/integrations/
- **Payments:** Square, Stripe, SumUp. *Coming soon:* PayPal POS (ex Zettle), Mercado Pago.
- **Accounting:** QuickBooks, Xero
- **VoIP:** Twilio Voice, Zadarma, Aircall. *Coming soon:* CloudTalk.
- **Email & SMS:** Gmail, Outlook, BulkSMS, Twilio, Zadarma SMS
- **Messengers:** WhatsApp Business, Facebook Messenger, Instagram Direct. *Coming soon:* WhatsApp Business API.
- **Social:** Instagram, Facebook. *Coming soon:* TikTok.
- **Marketing:** *Coming soon:* Mailchimp
- **Calendar/booking:** online booking (own). *Coming soon:* Google Calendar.
- **E-commerce:** Shopify, WooCommerce, Etsy, OpenCart. *Coming soon:* Amazon, ShipStation.
- **Device checks/IMEI:** IMEI Lookup, VIN Lookup, HIN Lookup. The provider isn't named.
- **Analytics:** Looker Studio, Power BI
- **Automation:** Zapier, Make, n8n, API, webhooks, MCP
- **Hardware:** Sunmi. **Widget:** work order status widget.

## 10. Epos Now (eposnow.com/uk, App Store)
Sources: https://www.eposnow.com/uk/store/software/ , https://www.eposnow.com/uk/store/software/apps/zapier/
- **Marketplace size:** "130+ apps and integrations" (the FAQ on the same page says 100+)
- **Accounting:** Xero, QuickBooks, Sage
- **Payments:** Paymentsense, Apple Pay / Google Pay. Epos Now also has its own payments, not counted.
- **E-commerce:** Shopify, Epos Now Online (own)
- **Marketing/loyalty:** Mailchimp, Loyalzoo, LoyaltyDog, Epos Now Loyalty (own)
- **Booking/hospitality:** OpenTable, Epos Now Delivery, Order & Pay, kitchen display (own)
- **Staff:** Deputy, Workforce.com
- **Automation:** Zapier
- **Finance:** Epos Now Capital, My Business (own)

## 11. Square for Retail (squareup.com/gb, App Marketplace)
Sources: https://squareup.com/gb/en/point-of-sale/retail/features , https://squareup.com/gb/en/software , https://squareup.com/gb/en/partnerships , UK app pages for Xero, KashFlow and QuickFile (squareup.com/gb/en/app-marketplace/app/...) found in search, https://squareup.com/us/en/press/partner-ecosystem
- **Marketplace size:** the UK marketplace page couldn't be read (it loads with scripts). Square's 2026 press release says "nearly 1,000" partners in its ecosystem worldwide. The UK app count isn't stated.
- **Accounting:** Xero, QuickBooks, Sage (Square app on the Sage UK marketplace), KashFlow, QuickFile, BookKeep
- **E-commerce:** WooCommerce, Wix
- **Payments:** Clearpay (buy now, pay later), Acceptcards (partner)
- **Shipping:** Shippo
- **Booking/social:** Instagram and Facebook booking (Square Appointments), Appointedd
- **Other:** Printful, Fresh KDS
- **Repair-specific:** RepairQ is listed on Square's App Marketplace (Canada listing).
- An AU Square article names more marketplace apps (BigCommerce, Ecwid, Magento, GoDaddy, ShipBob, Easyship, IFTTT, Domo, Shopventory, SKU IQ). Those weren't confirmed on the UK site, so they aren't counted.

## 12. Shopify POS (shopify.com/uk/pos)
Sources: https://www.shopify.com/uk/retail/pos-integrations , https://www.shopify.com/uk/blog/pos-integrations , https://apps.shopify.com/collections/shopify-pos-apps
- **Marketplace size:** Shopify's curated "Works with Shopify POS" collection lists 89 apps. The wider App Store is far larger, but no number is stated on the pages read. Payments are built in (Shopify Payments / Shop Pay Installments).
- **Inventory:** Inventory Planner by Sage, Stocky, Stock Take
- **Email marketing:** Klaviyo, Seguno, Shopify Messaging (own)
- **Loyalty:** Smile, Marsello, LoyaltyLion, BON Loyalty, Growave, Rivo
- **Bundles/discounts:** Bundler, Simple Bundles & Kits, Frequently Bought Together
- **Staff/payroll:** Easyteam, Homebase, ClockedIn
- **Fulfilment/shipping:** Veeqo (Amazon), Zapiet, Pickeasy
- **Returns:** Narvar
- **Reporting:** Better Reports
- **Receipts/invoices:** Order Printer Pro, Vify, Invoice Falcon
- **Feedback:** Grapevine, POWR, LoudHippo
- **Booking:** ointo, BTA Appointment Booking
- **Other:** Gift Card Hero, Ordersify, Depo (deposits / part payments)
- Only a representative subset of these is used in the combined table.

## 13. Lightspeed Retail (lightspeedhq.com/uk)
Sources: https://www.lightspeedhq.com/uk/integrations/ , https://www.lightspeedhq.com/uk/partners/integrate/ . The X-Series list page wouldn't load.
- **Marketplace size:** not stated. The UK directory covers all Lightspeed products (Retail, Restaurant, eCom, Golf), so not all of these are confirmed for Retail.
- **Accounting:** Xero, QuickBooks, Sage Intacct, NetSuite, SAP Business One, Twinfield
- **Payments:** PayPal Reader, Tyro (Lightspeed Payments is its own)
- **E-commerce:** Shopify, BigCommerce, WooCommerce, Ecwid, ShopWired
- **Delivery/marketplaces:** Uber Eats, Uber Direct, Deliverect, UrbanPiper
- **Shipping:** ShipStation, Shipday
- **Marketing:** Mailchimp, Klaviyo, Uberall, Meta Offline Conversions
- **Loyalty:** Perkville, Loyal2, Como, Leat, TapMango
- **Inventory:** Cin7, Linnworks, SkuVault, Unleashed, Apicbase
- **BI:** Tenzo, Blent, Beesly
- Separate UK integration pages also exist for "Workshop" and "TIDE" (search results, not opened).

## 14. SumUp (sumup.com/en-gb)
Sources: https://www.sumup.com/en-gb/point-of-sale-overview/pos-pro/integrations/ , https://www.sumup.com/en-gb/sumup-pos/
- **Marketplace size:** no total stated. The POS Pro integrations page lists 28. On the standard SumUp POS, accounting integrations come with POS Plus.
- **Accounting:** Xero, QuickBooks, FreeAgent, Sage
- **Delivery/online ordering:** Otter, Uber Eats, Deliveroo, Urban Piper
- **Hospitality management:** Opsyte, Nory, KitchenCut, Tenzo, MarketMan
- **Reservations/ticketing:** ResDiary, SimpleERB, VisitOne
- **Staff:** RotaCloud, Planday, Fourth, Rotaready
- **Loyalty/marketing:** Yoyo, Pepper, Mailchimp
- **E-commerce:** WooCommerce, Shopify
- **Payments/tips:** TipJAR, Zettle, Paymentsense
- **Automation:** Zapier

## 15. RepairQ (repairq.io)
Sources: https://www.repairq.io/zapier/ , https://www.repairq.io/?p=10041 , https://squareup.com/ca/en/app-marketplace/app/repairq , https://birdeye.com/uk/integration/repairq/
- **Payments:** Square (payments and customer records, via the Square App Marketplace)
- **Marketing/reviews:** Birdeye (sends review and survey requests after a sale; collects Google and Facebook reviews). This is from Birdeye's own site.
- **Automation:** Zapier (Professional plan), webhooks. RepairQ promotes these apps through Zapier, not as direct integrations: Google Calendar, Chili Piper, monday, HubSpot, Zoho, Salesforce, Google Workspace, Microsoft Office, Facebook, Google, Mailchimp, Typeform, Instagram, Pinterest, Twitter. Only Zapier is counted.
- **Generic only:** SMS/email notifications with no provider named.

## 16. RepairsBook (repairsbook.co.uk)
Source: https://repairsbook.co.uk/
- **Calendar/booking:** Google Calendar
- **Payments:** PayPal (buyback payouts / POS payment option)
- **Other:** RepairDesk (its "Unified Communication Ecosystem" for calls, email, text, web and social messages is integrated with RepairDesk)
- **Generic only:** SMS/email notifications and online payments, with no provider named. There's no integrations page.

## 17. CellSmart POS (cellsmartpos.com)
Sources: https://www.cellsmartpos.com/ , https://www.cellsmartpos.com/payments , https://www.cellsmartpos.com/imei2 , https://www.capterra.com/p/150535/CellSmart-POS/ (Capterra checked as a fallback)
- **Payments:** CellSmart Payments (own) with Apple Pay / Google Pay. Also Access Capital (own financing).
- **Device checks/IMEI:** a built-in IMEI checker. The provider isn't named.
- **Other features:** bill payment (US carriers), auto text alerts, day-end email. No providers named.
- "Integration" appears in the site menu with no page behind it. Capterra lists only generic integration features (accounting, API, CRM, e-commerce) with no names. **Named integrations: not found.**

## 18. CellStore (cellstore.co)
Sources: https://cellstore.co/ , https://www.getapp.co.uk/software/2059719/cellstore (GetApp checked as a fallback)
- **Named integrations: not found.** The site mentions only generic hardware (receipt printers, cash drawers, scanners, payment terminals) and embedding in a website by iframe or widget.

## 19. RepairShopr (repairshopr.com)
Sources: https://www.repairshopr.com/integrations , https://www.repairshopr.com/features
- **Accounting:** QuickBooks Desktop / Online, Xero
- **Payments:** Worldpay (incl. ACH), Recur, Square, PayPal, Stripe, Authorize.net
- **Calendar:** Google Calendar, Office 365, appointment booking (own)
- **Messaging/notifications:** Twilio, Flowroute (SMS), Slack, Microsoft Teams, Pushover, postal mail service (unnamed)
- **Parts suppliers:** Mobile Defenders, Wholesale Gadget Parts, iFixit, vendor catalogues
- **Shipping:** ShipRush, ShipStation
- **Marketing/web:** Mailchimp, Formstack, WooCommerce
- **MSP/RMM tools:** IT Glue, SolarWinds N-Central / RMM, Ninja, Kabuto, ScreenConnect, TeamViewer, Watchman Monitoring, d7/dSS, RepairTech, ConnectWise importer
- **Storage/other:** Dropbox, CloudBerry, Toggl, Domo, Google Maps
- **Automation:** Zapier

## 20. PayPal Zettle / PayPal POS (UK)
Sources: https://www.zettle.com/gb/integrations , https://paypal.com/uk/cshelp/article/integrations-with-zettle-pos-help611
- **Marketplace size:** 36 integrations listed on the UK page (no total stated)
- **Accounting:** QuickBooks Online, Xero, ANNA, Tenzo
- **E-commerce:** Shopify, WooCommerce, BigCommerce, Adobe Commerce, PrestaShop, Shopware, CubeCart, ePages, nopCommerce
- **POS software that uses Zettle for card payments:** Epos Now, Lightspeed, Vend, Loyverse, Goodtill, AirPOS, AccentPOS, Baemingo, Ebizmarts, ExtendaGO, Hike, MobiPOS, plentyPOS, SalesVu, Shopwave, Sitoo, Tabology, TicketCo
- **Other:** Starling (bank), Tanda, Timely, Vita Mojo, Wil-u, NearSt
- Only the accounting, e-commerce, main POS and other entries are used in the combined table.

---

## Combined list

Counts include live integrations only. "Coming soon" entries are shown in the last column and aren't counted. Own-brand features (e.g. RepairDesk SMS, Epos Now Loyalty) and generic unnamed providers are excluded. For the big platforms, only the headline apps above are counted, so their real coverage is wider.

| Integration | Category | Count (of 20) | Which competitors | Also listed as coming soon |
|---|---|---|---|---|
| Xero | Accounting | 9 | Fixory, RepairDesk, Orderry, Epos Now, Square, Lightspeed Retail, SumUp, RepairShopr, PayPal Zettle | Manage Repairs |
| QuickBooks | Accounting | 8 | RepairDesk, Orderry, Epos Now, Square, Lightspeed Retail, SumUp, RepairShopr, PayPal Zettle | Manage Repairs |
| WooCommerce | E-commerce/marketplaces | 8 | Mobile POS, RepairDesk, Orderry, Square, Lightspeed Retail, SumUp, RepairShopr, PayPal Zettle | Manage Repairs |
| Shopify | E-commerce/marketplaces | 7 | Fixory, RepairDesk, Orderry, Epos Now, Lightspeed Retail, SumUp, PayPal Zettle | Manage Repairs |
| Stripe | Payments/card terminals | 7 | Fixory, Nox, RepairKeeper, Manage Repairs, RepairDesk, Orderry, RepairShopr |  |
| Zapier | Automation/other | 7 | RepairKeeper, RepairDesk, Orderry, Epos Now, SumUp, RepairQ, RepairShopr | Manage Repairs |
| Mailchimp | Marketing/reviews | 5 | RepairDesk, Epos Now, Lightspeed Retail, SumUp, RepairShopr | Manage Repairs, Orderry |
| Square | Payments/card terminals | 5 | Manage Repairs, RepairDesk, Orderry, RepairQ, RepairShopr |  |
| Google Calendar | Calendar/booking | 4 | RepairKeeper, RepairDesk, RepairsBook, RepairShopr | Orderry |
| PayPal | Payments/card terminals | 4 | RepairDesk, Lightspeed Retail, RepairsBook, RepairShopr | Manage Repairs |
| Paymentsense | Payments/card terminals | 3 | RepairDesk, Epos Now, SumUp |  |
| Sage | Accounting | 3 | Epos Now, Square, SumUp |  |
| ShipStation | Shipping/delivery | 3 | RepairDesk, Lightspeed Retail, RepairShopr | Orderry |
| Tenzo | Automation/other | 3 | Lightspeed Retail, SumUp, PayPal Zettle |  |
| Apple Pay / Google Pay | Payments/card terminals | 2 | Epos Now, CellSmart POS |  |
| BigCommerce | E-commerce/marketplaces | 2 | Lightspeed Retail, PayPal Zettle |  |
| Facebook / Instagram | Marketing/reviews | 2 | Orderry, Square |  |
| Klaviyo | Marketing/reviews | 2 | Shopify POS, Lightspeed Retail |  |
| Make | Automation/other | 2 | RepairKeeper, Orderry |  |
| n8n | Automation/other | 2 | RepairKeeper, Orderry |  |
| Outlook / Office 365 | Messaging/SMS/email | 2 | Orderry, RepairShopr |  |
| Twilio | Messaging/SMS/email | 2 | Orderry, RepairShopr |  |
| Tyro | Payments/card terminals | 2 | RepairDesk, Lightspeed Retail |  |
| Uber Eats | E-commerce/marketplaces | 2 | Lightspeed Retail, SumUp |  |
| WhatsApp | Messaging/SMS/email | 2 | RepairFlow, Orderry |  |
| Wholesale Gadget Parts | Parts suppliers/trade | 2 | RepairDesk, RepairShopr |  |
| 3CX | Messaging/SMS/email | 1 | RepairDesk |  |
| Acceptcards | Payments/card terminals | 1 | Square |  |
| Adobe Commerce | E-commerce/marketplaces | 1 | PayPal Zettle |  |
| Aircall | Messaging/SMS/email | 1 | Orderry |  |
| AirPOS | Automation/other | 1 | PayPal Zettle |  |
| ANNA | Accounting | 1 | PayPal Zettle |  |
| Appointedd | Calendar/booking | 1 | Square |  |
| Authorize.net | Payments/card terminals | 1 | RepairShopr |  |
| Avalara | Accounting | 1 | RepairDesk |  |
| Balaji Wireless | Parts suppliers/trade | 1 | RepairDesk |  |
| Better Reports | Automation/other | 1 | Shopify POS |  |
| Birdeye | Marketing/reviews | 1 | RepairQ |  |
| BookKeep | Accounting | 1 | Square |  |
| BulkSMS | Messaging/SMS/email | 1 | Orderry |  |
| Campaigner | Marketing/reviews | 1 | RepairDesk |  |
| Cin7 | Automation/other | 1 | Lightspeed Retail |  |
| Clearpay | Payments/card terminals | 1 | Square |  |
| Clickatell | Messaging/SMS/email | 1 | RepairDesk |  |
| CloudBerry | Automation/other | 1 | RepairShopr |  |
| Como | Marketing/reviews | 1 | Lightspeed Retail |  |
| ConnectWise | Automation/other | 1 | RepairShopr |  |
| CubeCart | E-commerce/marketplaces | 1 | PayPal Zettle |  |
| Deliverect | E-commerce/marketplaces | 1 | Lightspeed Retail |  |
| Deliveroo | E-commerce/marketplaces | 1 | SumUp |  |
| Deputy | Automation/other | 1 | Epos Now |  |
| Domo | Automation/other | 1 | RepairShopr |  |
| Dropbox | Automation/other | 1 | RepairShopr |  |
| Easyteam | Automation/other | 1 | Shopify POS |  |
| eBay | E-commerce/marketplaces | 1 | Fixory |  |
| Ecwid | E-commerce/marketplaces | 1 | Lightspeed Retail |  |
| ePages | E-commerce/marketplaces | 1 | PayPal Zettle |  |
| Epos Now | Automation/other | 1 | PayPal Zettle |  |
| Etsy | E-commerce/marketplaces | 1 | Orderry |  |
| Facebook Messenger | Messaging/SMS/email | 1 | Orderry |  |
| Flowroute | Messaging/SMS/email | 1 | RepairShopr |  |
| Formstack | Marketing/reviews | 1 | RepairShopr |  |
| FreeAgent | Accounting | 1 | SumUp |  |
| Gmail | Messaging/SMS/email | 1 | Orderry |  |
| Goodtill | Automation/other | 1 | PayPal Zettle |  |
| Google sign-in | Automation/other | 1 | SlickCell |  |
| Homebase | Automation/other | 1 | Shopify POS |  |
| iCal | Calendar/booking | 1 | RepairKeeper |  |
| iFixit | Parts suppliers/trade | 1 | RepairShopr |  |
| Injured Gadgets | Parts suppliers/trade | 1 | RepairDesk |  |
| Instagram Direct | Messaging/SMS/email | 1 | Orderry |  |
| Integrately | Automation/other | 1 | RepairDesk |  |
| Inventory Planner (Sage) | Automation/other | 1 | Shopify POS |  |
| IT Glue | Automation/other | 1 | RepairShopr |  |
| Kabuto | Automation/other | 1 | RepairShopr |  |
| KashFlow | Accounting | 1 | Square |  |
| Lightspeed | Automation/other | 1 | PayPal Zettle |  |
| Linnworks | Automation/other | 1 | Lightspeed Retail |  |
| Looker Studio | Automation/other | 1 | Orderry |  |
| Loyal2 | Marketing/reviews | 1 | Lightspeed Retail |  |
| LoyaltyDog | Marketing/reviews | 1 | Epos Now |  |
| LoyaltyLion | Marketing/reviews | 1 | Shopify POS |  |
| Loyalzoo | Marketing/reviews | 1 | Epos Now |  |
| Loyverse | Automation/other | 1 | PayPal Zettle |  |
| M360 | Device checks/IMEI | 1 | RepairDesk |  |
| Marsello | Marketing/reviews | 1 | Shopify POS |  |
| Meta Offline Conversions | Marketing/reviews | 1 | Lightspeed Retail |  |
| Microsoft Teams | Messaging/SMS/email | 1 | RepairShopr |  |
| Mobile Defenders | Parts suppliers/trade | 1 | RepairShopr |  |
| Mobilenzo | Parts suppliers/trade | 1 | RepairDesk |  |
| MobileSentrix | Parts suppliers/trade | 1 | RepairDesk |  |
| NearSt | E-commerce/marketplaces | 1 | PayPal Zettle |  |
| NetSuite | Accounting | 1 | Lightspeed Retail |  |
| Nexus Cellular | Parts suppliers/trade | 1 | RepairDesk |  |
| Ninja | Automation/other | 1 | RepairShopr |  |
| nopCommerce | E-commerce/marketplaces | 1 | PayPal Zettle |  |
| Nory | Automation/other | 1 | SumUp |  |
| One Source Suppliers | Parts suppliers/trade | 1 | RepairDesk |  |
| OpenCart | E-commerce/marketplaces | 1 | Orderry |  |
| OpenTable | Calendar/booking | 1 | Epos Now |  |
| Order Printer Pro | Automation/other | 1 | Shopify POS |  |
| Otter | E-commerce/marketplaces | 1 | SumUp |  |
| Parts4Cell | Parts suppliers/trade | 1 | RepairDesk |  |
| Pepper | Marketing/reviews | 1 | SumUp |  |
| Perkville | Marketing/reviews | 1 | Lightspeed Retail |  |
| Phone LCD Parts | Parts suppliers/trade | 1 | RepairDesk |  |
| Planday | Automation/other | 1 | SumUp |  |
| Power BI | Automation/other | 1 | Orderry |  |
| PrestaShop | E-commerce/marketplaces | 1 | PayPal Zettle |  |
| Printful | E-commerce/marketplaces | 1 | Square |  |
| Pushover | Messaging/SMS/email | 1 | RepairShopr |  |
| QuickFile | Accounting | 1 | Square |  |
| Recur | Payments/card terminals | 1 | RepairShopr |  |
| RepairDesk | Automation/other | 1 | RepairsBook |  |
| RepairTech | Automation/other | 1 | RepairShopr |  |
| ResDiary | Calendar/booking | 1 | SumUp |  |
| Resend | Messaging/SMS/email | 1 | Nox |  |
| Reusely | Parts suppliers/trade | 1 | RepairDesk |  |
| RotaCloud | Automation/other | 1 | SumUp |  |
| Sage Intacct | Accounting | 1 | Lightspeed Retail |  |
| SAP Business One | Accounting | 1 | Lightspeed Retail |  |
| ScreenConnect | Automation/other | 1 | RepairShopr |  |
| Shipday | Shipping/delivery | 1 | Lightspeed Retail |  |
| Shippo | Shipping/delivery | 1 | Square |  |
| ShipRush | Shipping/delivery | 1 | RepairShopr |  |
| Shopware | E-commerce/marketplaces | 1 | PayPal Zettle |  |
| ShopWired | E-commerce/marketplaces | 1 | Lightspeed Retail |  |
| SkuVault | Automation/other | 1 | Lightspeed Retail |  |
| Slack | Messaging/SMS/email | 1 | RepairShopr |  |
| Smile | Marketing/reviews | 1 | Shopify POS |  |
| SMS Broadcast | Messaging/SMS/email | 1 | RepairDesk |  |
| SMS Global | Messaging/SMS/email | 1 | RepairDesk |  |
| Solarwinds | Automation/other | 1 | RepairShopr |  |
| STACKS | E-commerce/marketplaces | 1 | RepairDesk |  |
| Starling | Payments/card terminals | 1 | PayPal Zettle |  |
| SumUp | Payments/card terminals | 1 | Orderry |  |
| Sunmi | Automation/other | 1 | Orderry |  |
| Tanda | Automation/other | 1 | PayPal Zettle |  |
| TeamViewer | Automation/other | 1 | RepairShopr |  |
| The SMS Works | Messaging/SMS/email | 1 | Nox |  |
| Timely | Automation/other | 1 | PayPal Zettle |  |
| TipJAR | Payments/card terminals | 1 | SumUp |  |
| Toggl | Automation/other | 1 | RepairShopr |  |
| Twinfield | Accounting | 1 | Lightspeed Retail |  |
| Uberall | Marketing/reviews | 1 | Lightspeed Retail |  |
| Unleashed | Automation/other | 1 | Lightspeed Retail |  |
| Urban Piper | E-commerce/marketplaces | 1 | SumUp |  |
| Veeqo | Shipping/delivery | 1 | Shopify POS |  |
| Vend | Automation/other | 1 | PayPal Zettle |  |
| Watchman Monitoring | Automation/other | 1 | RepairShopr |  |
| Wix | E-commerce/marketplaces | 1 | Square |  |
| WordPress | E-commerce/marketplaces | 1 | Mobile POS |  |
| Workforce.com | Automation/other | 1 | Epos Now |  |
| Worldpay | Payments/card terminals | 1 | RepairShopr |  |
| Yoyo | Marketing/reviews | 1 | SumUp |  |
| Zadarma | Messaging/SMS/email | 1 | Orderry |  |
| Zapiet | Shipping/delivery | 1 | Shopify POS |  |
| Zettle | Payments/card terminals | 1 | SumUp | Orderry |

# Mobile test builds (iPhone and Android)

Internal test builds only. Nothing here submits to the App Store or Google Play, and nothing buys anything.
Every test build talks to the **staging** POS with synthetic data. No real orders, payments, messages or stock changes.

| App | Folder | `APP_VARIANT` | Bundle / package ID |
|---|---|---|---|
| POS Staff (staging-locked) | `staff` | `staging` | `uk.co.repairaccess.staff.staging` |
| Super Admin | `admin` | – | `uk.co.repairaccess.superadmin` |
| CRM Staff | `crm-staff` | – | `uk.co.softaccess.crm.staff` |
| Retail, shared | `customer` | `market` | `uk.co.repairaccess.market` |
| Retail, standalone (synthetic Northside shop) | `customer` | `northside` | `uk.co.repairaccess.shop.northside` |
| Trade buyer, shared | `trade` | `trade` | `uk.co.repairaccess.trade` |
| Trade buyer, standalone (synthetic Sample Parts Supply) | `trade` | `samplesupply` | `uk.co.repairaccess.trade.samplesupply` |

## Why the builds are not made in GitHub Actions

This repository is public, so Actions artifacts would be public too, and a test build carries the staging address.
`.github/workflows/mobile-build-check.yml` only proves that each app compiles (Android APK and iPhone simulator,
with a placeholder address) and uploads nothing. The real builds are made with Expo EAS from the owner's Mac, and the
install links stay in the owner's Expo account.

## On the owner's Mac

Needs Node 22, the repository checked out, an Expo account, and (for iPhones) an Apple Developer Program membership.
You type every sign-in into the terminal yourself; the script never sees or stores a password, code or key.

```
RA_SERVER_URL=https://<staging host> RA_TRADE_SUPPLIER_ID=<staging supplier shop ID> bash mobile/scripts/test-builds.sh setup   # Expo sign-in, one EAS project per app
bash mobile/scripts/test-builds.sh sim       # iPhone simulator builds (no Apple account needed)
bash mobile/scripts/test-builds.sh device    # register each test iPhone: open the link it shows on that iPhone
bash mobile/scripts/test-builds.sh phone     # ad hoc iPhone builds; the first one asks for your Apple sign-in
bash mobile/scripts/test-builds.sh android   # the 3 new Android APKs
```

Add one app's name after `sim` or `phone` to build only that one (`staff admin crm customer customer-northside trade
trade-samplesupply`). An iPhone registered after a build needs that build made again.

**Installing:** each finished EAS build prints a link and a QR code. On a registered iPhone, open it in Safari and
tap Install (then Settings > General > VPN & Device Management if iOS asks you to trust it; on iOS 16+ also turn on
Developer Mode). On Android, open the link and allow installing from the browser. Simulator builds are opened with
`npx eas-cli build:run -p ios --latest` on a Mac with Xcode.

## Server side the Trade and staging Staff apps need

- Trade buyer API `/api/v1/staff/trade/*` (`RaMobileTradeApiController`): needs `RA_MOBILE_STAFF_API_ENABLED` and the
  trade buying flags on staging. Owners and managers of an invited shop only; one supplier per order; retries return
  the first order; no stock movement.
- Staging-only password sign-in for the one disposable fixture account (Dot's 16 Dec brief): honoured only when
  `APP_ENV=staging` and the account's email is listed in `RA_MOBILE_STAFF_STAGING_PASSWORD_ONLY` and it has no
  authenticator. It is refused in production and in every other environment, and for every other account.

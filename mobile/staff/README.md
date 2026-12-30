# Repair Access Staff (POS staff app): internal pilot

React Native with Expo (Q-MOB-3). One app per platform for retail and trade staff.
The shop's mode comes from the server, and each staff account belongs to one shop in this pilot (Q-MOB-1/2).

**Internal pilot only.** There is no store listing and no public submission. Push notifications and offline cash sales are built but stay off until their server switches are turned on.

## Screens
- **Sign in:** POS address, email and password, then the authenticator code. Two-step sign-in is required for every role on the phone; staff without it are told to set it up on the web first. While `RA_MFA_SKIPS_ENABLED` is on, a shop owner or manager may skip that at three sign-ins, counted with the web; the screen says how many are left.
- **Branch:** only branches the person is assigned to.
- **Home:** today's figures for the branch. Money is shown only to owners and managers, and stays hidden until tapped.
- **Repairs:** search and filter at the branch. Technicians see only jobs assigned to them.
  - The repair detail shows the history and lets staff change the status. This goes through the same server rules and audit as the web POS.
  - Collection stays on the counter's verified handover.
- **Stock:** look up an item by name, SKU or barcode, or scan the barcode with the camera. The quantity shown is for the current branch; cost is shown only to owners and managers.
- **Account:** switch branch, see your signed-in phones and sign them out, and sign out of this phone.

The token is stored in the Keychain (iOS) or Keystore (Android) via `expo-secure-store`.

## Admin phone app additions (One-go list 5, 19 Dec)
- **Sell (cash, works offline):** owners, managers and cashiers can take a cash sale on the phone. With no signal, the sale is kept on the phone (`src/offline.js`) and sent to the till when back online. Card payments are never taken offline. Each sale carries its own id, so sending it again is safe. The server refuses sales older than 72 hours. Server switch: `RA_MOBILE_OFFLINE_SALES` (off).
- **Take photo** on a stock item (owners and managers): the photo goes to the shop's image storage. This needs `RA_IMAGE_STORAGE` and the ImageKit keys.
- **Push notifications** (`src/push.js`): new repairs, low stock and trade orders go to owners and managers through Expo's push service. Server switch: `RA_MOBILE_PUSH` (off). It also needs the Expo project ID, which an admin saves in Super Admin › Accounts › Expo (never in the app or chat). The server sends it to the app, and the app asks for push permission only once it has one.
- **Printing** (`src/escpos.js`, `src/printing.js`):
  - Receipts and repair tickets use ESC/POS (58 mm and 80 mm), with an optional cash drawer kick. Barcode labels use ZPL (Zebra) or TSPL (TSC/Xprinter).
  - Run `node --test test/escpos.test.mjs` to test the byte formats without a printer.
  - Sending over Bluetooth uses `react-native-ble-plx` (in the app since 19 Dec). It works in the full app on Android and iPhone, but not in Expo Go or on the web.
  - **Account › Printers:** find Bluetooth printers nearby, pick the receipt and label printers, set the paper width (58 or 80 mm) and the label language (ZPL or TSPL), choose whether the drawer opens after cash sales, and print a test or open the drawer. Settings stay on the phone.
  - **Sell** prints the receipt after a cash sale and opens the drawer if that's set. **Stock** has a *Print label* button.
  - Server switch: `RA_MOBILE_PRINTING` (off). While it's off, none of this shows.
- **Android and iPhone:** every item above is built once in shared code and works on both phones. Checks done on 19 Dec:
  - `expo export --platform android` and `--platform ios` both compile.
  - `expo prebuild --platform all` generates both native projects.
  - iPhone: the camera permission text covers barcode scanning and stock photos; the push entitlement is added; alerts show while the app is open.
  - Android: alerts use the "Shop alerts" channel (`shop-alerts`), which the server's push messages target. Unused storage and overlay permissions are blocked.
  - Both phones still need a store build (EAS) and an Expo project ID before release. Store submission is held.
- **Card readers and Tap to Pay** (`src/CardPay.js`, 19 Dec call):
  - Uses the Stripe Terminal React Native SDK (`@stripe/stripe-terminal-react-native` 6.0.0) on the shop's own Stripe account, through the shop's Stripe terminal in the POS (Settings › Card terminals). That terminal needs a **location ID** (`tml_…`).
  - Sell › *Take card*: choose *Tap to Pay on this phone* or a *Bluetooth card reader* (Stripe M2, WisePad 3). The server makes the payment, and the phone collects the card.
  - The phone never decides that a card was paid. The server asks Stripe, and only then records the sale on the till, using the till's own checks. The amount must match the basket, and each payment can be used once. A phone payment never cancels the counter's smart reader.
  - Server switches: `RA_MOBILE_CARD_PAYMENTS` and `RA_STRIPE_TERMINAL`, both off. These take real card payments, so they stay off until the owner says yes. Test keys (`sk_test_`/`rk_test_`) use Stripe's simulated reader.
  - Still needed before it works on real phones:
    - Apple's Tap to Pay on iPhone entitlement, requested from the Apple developer account. Once Apple grants it, add `com.apple.developer.proximity-reader.payment.acceptance` to `ios.entitlements` (deliberately not added yet).
    - Stripe live-mode approval for Tap to Pay.
    - An Android phone with NFC (Android 11 or later, not rooted).
    - A native EAS build (it does not run in Expo Go).
- **Brother and DYMO:** no supported phone SDK is wired in. Brother's Print SDK needs a custom native module and its licence accepting. DYMO has no phone SDK. Both work from the Windows/Mac desktop till through the computer's printer driver (`desktop/`, *Printers and cash drawer…*).
- **Not in this batch:** themes and email templates as phone previews.

## Eva, the AI view and the everyday view (26 Dec, `RA_MOBILE_APP_PAGES_SHOPS`)

**From 1.2.0 the Android app has Eva and asks for the microphone (`RA_MOBILE_ANDROID_EVA_SHOPS`); 1.1.0, the first public version, has neither.** See `docs/play/staff-app-listing.md`.
- Owners and managers of the shops named get the approved everyday view (`src/retail/RetailApp.js`) on their real records. A shop with its own dashboard keeps `src/desk`.
- `src/web/PosPage.js` opens the POS's own pages inside the app, with a one-use pass from `POST /api/v1/staff/web-pass`. The page's session ends with the phone's sign-in.
- `src/web/WithEva.js` is the Classic view / AI view switch. AI view is the POS's `/pos/agent` page, with Eva. Leaving it, or leaving the app, hangs up. The microphone is asked for at the first call.
- In a look-only shop (`RA_MOBILE_READ_ONLY_SHOPS`) the server refuses every save from these pages, Eva's included.
- Not in these pages: printing from the page, and connecting a Google account (Google refuses sign-in inside apps). Use a computer for those.

## The full app (front end for review)
`src/full/` is the full POS app: all 288 pages of the web POS, with a made-up shop and **no server behind it yet**. It is the real app code, so an
approved screen is connected where it is, not drawn again. It is only built with `EXPO_PUBLIC_FULL_APP=1`; every other build is still the app above.

- `npm run build:review` makes one HTML file, `deploy/admin-app-review/index.html`. It sends nothing anywhere.
- The app fits the shop: `src/full/kind.js` says which pages, words and sample data go with repairs, phones, parts and accessories, and `src/full/look.js`
  brings over the web POS's layouts (`php scripts/pos-layouts.php > src/full/layouts.data.js` after they change). Try one with `?shop=mix&layout=workshop`.
- `src/full/screens/Desk.js` and `desk.data.js` are the shop's own customer app and website (orders, approvals, customers, tickets), as in the web POS's Old dashboard.
- `node test/full-app-press.cjs parts` presses every button on every page (or `repair`, `phones`, `mix`; add `more` for every extra tool, `sideways` for a phone on its side). `node test/full-app-jobs.cjs` does whole jobs.
  Both need Playwright.
- `src/full/pages.data.js` has the ordinary pages, one line for each part. Bigger screens are in `src/full/screens/`.
- Eva's screen is there to look at. Its buttons do nothing.
- The app turns with the phone (`app.json`, orientation `default`).

## API
Everything lives under `/api/v1/staff/*` and answers 404 unless `RA_MOBILE_STAFF_API_ENABLED=true` on the server.

## Building
```bash
npm install
```

```bash
npx expo export --platform web   # a quick web build of the same screens, used for the staging e2e
```

```bash
npx expo prebuild --platform android && cd android && ./gradlew assembleRelease   # needs the Android SDK
```

iOS needs a Mac with Xcode (`npx expo prebuild --platform ios`, then build in Xcode). Installing on an iPhone needs an Apple Developer account: either ad-hoc with registered device UDIDs, or TestFlight internal testing.

## Test builds on GitHub (no store upload)

Actions > **App builds** > Run workflow (choose the app; Android is ticked by default). Each run produces downloadable
files under the run's **Artifacts**, kept for 14 days. Nothing is sent to Google Play or TestFlight unless `send_to_testing`
is ticked, and never to the public: see `docs/play/store-setup.md`.

- **Android:** an `.apk` signed with the build's own test key. Install it on your own phone by opening the file and allowing
  "Install unknown apps". No account is needed. For a Play-ready signed build later, add these repository secrets:
  `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`.
- **iPhone:** needs the Apple Developer Program. Until then the run only builds for the simulator, which proves the app
  compiles. Once these secrets exist it makes a signed `.ipa` (ad-hoc for registered devices, or app-store for TestFlight
  uploaded by hand): `APPLE_TEAM_ID`, `IOS_DIST_CERT_P12_BASE64`, `IOS_DIST_CERT_PASSWORD`, `IOS_PROVISION_PROFILE_BASE64`.
- **Mac desktop till:** an unsigned test zip. Signing and notarising later need `MAC_CERT_P12_BASE64`,
  `MAC_CERT_PASSWORD`, `APPLE_ID`, `APPLE_APP_SPECIFIC_PASSWORD` and `APPLE_TEAM_ID`.

Secrets are added by the owner in GitHub > Settings > Secrets and variables > Actions. They are never put in chat or in the code.

## The dashboard app (`src/desk`)

After sign-in the app asks the POS (`GET /setup`) what the shop is. A shop with its own customer app gets `src/desk/DeskApp.js`, the approved screens on that shop's real records;
every other login, and everyone while `RA_MOBILE_FULL_APP` is off, gets the staff app. It shares only colours, icons and building blocks with `src/full`, never the made-up shop.
Check it against a local POS with `test/desk-connected.cjs`.

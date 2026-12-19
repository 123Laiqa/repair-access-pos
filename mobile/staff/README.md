# Repair Access Staff (POS staff app): internal pilot

React Native with Expo (Q-MOB-3). One app per platform for retail and trade staff.
The shop's mode comes from the server, and each staff account belongs to one shop in this pilot (Q-MOB-1/2).

**Internal pilot only.** There is no store listing and no public submission. Push notifications and offline cash sales are built but stay off until their server switches are turned on.

## Screens
- **Sign in:** POS address, email and password, then the authenticator code. Two-step sign-in is required for every role on the phone; staff without it are told to set it up on the web first.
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
- **Push notifications** (`src/push.js`): new repairs, low stock and trade orders go to owners and managers through Expo's push service. Server switch: `RA_MOBILE_PUSH` (off). It also needs the app's Expo project ID in `app.json` → `extra.eas.projectId`.
- **Printing** (`src/escpos.js`, `src/printing.js`):
  - Receipts and repair tickets use ESC/POS (58 mm and 80 mm), with an optional cash drawer kick. Barcode labels use ZPL (Zebra) or TSPL (TSC/Xprinter).
  - Run `node --test test/escpos.test.mjs` to test the byte formats without a printer.
  - Sending over Bluetooth needs a native build with `react-native-ble-plx` (not in Expo Go or on the web), so `printing.js` is not wired into a screen yet.
  - Brother and DYMO need their own SDKs, and are not covered yet.
- **Android and iPhone:** every item above is built once in shared code and works on both phones. Checks done on 19 Dec:
  - `expo export --platform android` and `--platform ios` both compile.
  - `expo prebuild --platform all` generates both native projects.
  - iPhone: the camera permission text covers barcode scanning and stock photos; the push entitlement is added; alerts show while the app is open.
  - Android: alerts use the "Shop alerts" channel (`shop-alerts`), which the server's push messages target. Unused storage, overlay and microphone permissions are blocked.
  - Both phones still need a store build (EAS) and an Expo project ID before release. Store submission is held.
- **Not in this batch:** card readers and tap-to-pay in the app (each provider's mobile SDK and account), Windows printing, and themes and email templates as phone previews.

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

# Repair Access Staff (POS staff app): internal pilot

React Native with Expo (Q-MOB-3). One app per platform for retail and trade staff.
The shop's mode comes from the server, and each staff account belongs to one shop in this pilot (Q-MOB-1/2).

**Internal pilot only.** There is no store listing, no public submission, no push notifications and no offline writes.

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

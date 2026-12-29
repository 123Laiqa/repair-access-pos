# SPT trade app

The new version of SPT Manchester's own app (`com.spt.app`, on Google Play and the App Store as "SPT"), for its trade customers.
It uses the same server addresses as sptmanchester.co.uk and needs no server change. It does not talk to Repair Access.

- **Browse:** Displays, Parts, Accessories (a section with nothing in it is hidden) > brand > model > parts. Search goes straight to a model.
- **Prices** are shown to everyone; ordering needs an SPT account. Same sign-in as before, with the emailed code on a new phone.
- **Basket and checkout:** price and stock are read again before paying, and any change is shown first. SPT's server sets the amount. Stripe's own card screen takes the card.
- **Orders, contact, account deletion request.**

**Why it is quick:** SPT's server needs 12 to 18 seconds to send every product at once, and about a second for one model. This app only asks
for one model at a time, shows its kept copy while it checks for news, and asks the picture host for small pictures.

**Tests:** `npm test`. **Builds:** Actions > App builds > `spt-trade`. Only a store build on its own (`android_store` without `android`, or
`ios_export` = app-store) gets SPT's public Stripe key; test copies cannot take payments.
A test copy is called **SPT Test** and has its own id, so it sits beside the SPT app already on a phone. A build with `android_store` is opened on
emulated phones and walked through as a signed-out customer (`tools/app-check/trade.py`: it only reads).

**Before it can replace the current app**
1. Price alerts: written (`src/alerts.js`) but off until `extra.expoProjectId` is set in app.json, and not yet tried on a phone. SPT's server already has everything (checked in its code, 22 December): `POST /push/register` with
   `expoPushToken`, `platform`, `deviceId`, and the sign-in if there is one; `/push/unlink` on sign-out. It then sends price changes, new products,
   adverts and admin broadcasts through Expo. A phone registered without an `expoProjectId` still gets them, so this app can use its own Expo project.
   Needed: that Expo project, a Firebase project for Android, and an Apple push key from the Apple account that owns the app. Never call `/push/test`: it messages every phone.
2. Signing: an update must be signed with SPT's own Android upload key (`SPT_ANDROID_KEYSTORE_BASE64`, `SPT_ANDROID_KEYSTORE_PASSWORD`), and be sent
   from the accounts that hold the current app.
3. The version number: the Android build number must be higher than the one on Google Play (builds here start above 1000).
4. A real sign-in and a real order on a phone, by SPT.

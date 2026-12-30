// Permissions this app must not ask for, whatever its libraries say (app.json lists them). From 1.2.0 the microphone is
// asked for, for calls with Eva; 1.1.0, the first public version, had neither. Card readers and Bluetooth printing are off on the server, so no Bluetooth, location, NFC or phone state either.
// tools:node="remove" also takes out the copies that arrive from inside the libraries when the file is built. A library may ask as
// <uses-permission> or as <uses-permission-sdk-23>, so both are covered.
// Listed first in app.json: Expo runs the first plugin's change last, after every library has added its own.
// Before switching card readers or printing on (RA_MOBILE_CARD_PAYMENTS, RA_MOBILE_PRINTING), take their permissions off this list and build
// again. Location then needs care: Google Play refuses a file that asks for it both ways (git history: one-location-permission.js).
const { withAndroidManifest, AndroidConfig } = require('expo/config-plugins');

module.exports = (config, { permissions }) => withAndroidManifest(config, (c) => {
  AndroidConfig.Manifest.ensureToolsAvailable(c.modResults);
  const m = c.modResults.manifest;
  for (const tag of ['uses-permission', 'uses-permission-sdk-23']) {
    m[tag] = [
      ...(m[tag] ?? []).filter((p) => !permissions.includes(p.$['android:name'])),
      ...permissions.map((name) => ({ $: { 'android:name': name, 'tools:node': 'remove' } })),
    ];
  }
  return c;
});

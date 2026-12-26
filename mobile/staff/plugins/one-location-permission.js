// Google Play refuses a file that asks for the same permission twice with different limits. The card reader library asks for
// location as <uses-permission>. The Bluetooth library, and a library inside it, ask again as <uses-permission-sdk-23>.
// The app needs Android 8 or newer, where both mean the same, so only the <uses-permission> lines are kept:
// tools:node="remove" also takes out the copies that arrive from inside the libraries when the file is built.
// Listed first in app.json: Expo runs the first plugin's change last, after both libraries have added theirs.
const { withAndroidManifest, AndroidConfig } = require('expo/config-plugins');

module.exports = (config) => withAndroidManifest(config, (c) => {
  AndroidConfig.Manifest.ensureToolsAvailable(c.modResults);
  const m = c.modResults.manifest;
  const name = (p) => p.$['android:name'];
  const location = ['android.permission.ACCESS_COARSE_LOCATION', 'android.permission.ACCESS_FINE_LOCATION'];
  const asked = new Set((m['uses-permission'] ?? []).map(name));
  for (const p of location) if (!asked.has(p)) throw new Error(`${p} is no longer asked for as <uses-permission>: check plugins/one-location-permission.js`);
  m['uses-permission-sdk-23'] = [
    ...(m['uses-permission-sdk-23'] ?? []).filter((p) => !location.includes(name(p))),
    ...location.map((p) => ({ $: { 'android:name': p, 'tools:node': 'remove' } })),
  ];
  return c;
});

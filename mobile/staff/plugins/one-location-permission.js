// Google Play refuses a file that asks for the same permission twice with different limits. The Bluetooth library writes its
// location lines as <uses-permission-sdk-23>, the card reader library as <uses-permission>. The app needs Android 8 or newer,
// where both mean the same, so the card reader's lines are kept and the Bluetooth library's copies go.
// Listed first in app.json: Expo runs the first plugin's change last, after both libraries have added theirs.
const { withAndroidManifest } = require('expo/config-plugins');

module.exports = (config) => withAndroidManifest(config, (c) => {
  const m = c.modResults.manifest;
  const name = (p) => p.$['android:name'];
  const asked = new Set((m['uses-permission'] ?? []).map(name));
  const left = (m['uses-permission-sdk-23'] ?? []).filter((p) => !asked.has(name(p)));
  if (left.length) m['uses-permission-sdk-23'] = left;
  else delete m['uses-permission-sdk-23'];
  return c;
});

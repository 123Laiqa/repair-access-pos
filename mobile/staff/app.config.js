// Two builds from one codebase:
//   default (APP_VARIANT unset): the pilot app, where staff type the POS address.
//   APP_VARIANT=staging: the staging-locked test app (Dot's 16 Dec brief). Its POS address is fixed at build time from
//   RA_SERVER_URL (https only, kept out of the repository) and cannot be changed in the app, by a deep link or by
//   saved settings. It has its own app ID and label, so it installs next to the pilot app and never shares its storage.
const staging = process.env.APP_VARIANT === 'staging';
if (process.env.APP_VARIANT && !staging) throw new Error('Unknown APP_VARIANT');
const lockedServer = staging ? String(process.env.RA_SERVER_URL || '').trim().replace(/\/+$/, '') : '';
if (staging && !/^https:\/\/[a-z0-9.-]+(:\d+)?$/i.test(lockedServer)) {
  throw new Error('The staging build needs RA_SERVER_URL set to the staging POS origin, e.g. https://host (no path).');
}
const id = staging ? 'uk.co.repairaccess.staff.staging' : 'uk.co.repairaccess.staff';


// EAS project (for iPhone test builds): `eas init` writes the ID into app.json for one variant at a time and
// mobile/scripts/test-builds.sh copies it into eas-projects.json, keyed by variant. IDs are not secret.
const easProject = (variant, config) => {
  const fromInit = config && config.extra && config.extra.eas && config.extra.eas.projectId;
  let saved = {};
  try { saved = require('./eas-projects.json')[variant] || {}; } catch (e) { /* none yet */ }
  return { projectId: fromInit || saved.projectId, owner: (config && config.owner) || saved.owner };
};

module.exports = ({ config } = {}) => {
  const eas = easProject(staging ? 'staging' : 'pilot', config);
  return {
  expo: {
    ...(eas.owner ? { owner: eas.owner } : {}),
    name: staging ? 'RA Staff Staging' : 'Repair Access Staff',
    slug: staging ? 'repair-access-staff-staging' : 'repair-access-staff',
    version: '0.1.0',
    orientation: 'portrait',
    icon: './assets/icon.png',
    userInterfaceStyle: 'light',
    splash: { image: './assets/splash-icon.png', resizeMode: 'contain', backgroundColor: staging ? '#fff4df' : '#f4f8fd' },
    ios: {
      supportsTablet: true,
      bundleIdentifier: id,
      infoPlist: { NSCameraUsageDescription: 'Scan product barcodes to look up stock at your branch.', ITSAppUsesNonExemptEncryption: false },
    },
    android: {
      package: id,
      adaptiveIcon: { foregroundImage: './assets/android-icon-foreground.png', backgroundImage: './assets/android-icon-background.png', monochromeImage: './assets/android-icon-monochrome.png' },
      permissions: ['android.permission.CAMERA'],
      blockedPermissions: ['android.permission.RECORD_AUDIO'],
      // The staging build talks to one https origin only.
      usesCleartextTraffic: false,
    },
    web: { favicon: './assets/favicon.png' },
    plugins: [
      'expo-secure-store',
      ['expo-camera', { cameraPermission: 'Scan product barcodes to look up stock at your branch.', microphonePermission: false, recordAudioAndroid: false }],
    ],
    extra: { eas: eas.projectId ? { projectId: eas.projectId } : {}, serverUrl: lockedServer, locked: staging, variant: staging ? 'staging' : 'pilot' },
  },
};
};

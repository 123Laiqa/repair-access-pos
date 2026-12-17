// One codebase, two kinds of build:
//   shared marketplace app (default)       APP_VARIANT unset
//   standalone shop-branded app            APP_VARIANT=<key in variants below>
// The server address comes from RA_SERVER_URL at build time (kept out of the repository).
// A branded build is locked to one seller: it never lists or searches other shops.
const variants = {
  market: { name: 'Repair Access Market', slug: 'repair-access-market', id: 'uk.co.repairaccess.market', seller: null,
    brand: { primary: '#2583eb', dark: '#1370de', tint: '#eaf4ff' } },
  // Internal pilot using the synthetic "Northside Sample Repairs" shop on staging. Not a real shop.
  northside: { name: 'Northside Repairs', slug: 'northside-repairs-pilot', id: 'uk.co.repairaccess.shop.northside', seller: 'northside',
    brand: { primary: '#0f766e', dark: '#115e59', tint: '#e6f6f4' } },
};
const v = variants[process.env.APP_VARIANT || 'market'];
if (!v) throw new Error('Unknown APP_VARIANT');


// EAS project (for iPhone test builds): `eas init` writes the ID into app.json for one variant at a time and
// mobile/scripts/test-builds.sh copies it into eas-projects.json, keyed by variant. IDs are not secret.
const easProject = (variant, config) => {
  const fromInit = config && config.extra && config.extra.eas && config.extra.eas.projectId;
  let saved = {};
  try { saved = require('./eas-projects.json')[variant] || {}; } catch (e) { /* none yet */ }
  return { projectId: fromInit || saved.projectId, owner: (config && config.owner) || saved.owner };
};

module.exports = ({ config } = {}) => {
  const eas = easProject(process.env.APP_VARIANT || 'market', config);
  return {
  expo: {
    ...(eas.owner ? { owner: eas.owner } : {}),
    name: v.name,
    slug: v.slug,
    version: '0.1.0',
    orientation: 'portrait',
    icon: './assets/icon.png',
    userInterfaceStyle: 'light',
    splash: { image: './assets/splash-icon.png', resizeMode: 'contain', backgroundColor: '#ffffff' },
    ios: { supportsTablet: true, bundleIdentifier: v.id },
    android: {
      package: v.id,
      adaptiveIcon: { foregroundImage: './assets/android-icon-foreground.png', backgroundImage: './assets/android-icon-background.png', monochromeImage: './assets/android-icon-monochrome.png', backgroundColor: v.brand.primary },
      blockedPermissions: ['android.permission.RECORD_AUDIO', 'android.permission.CAMERA'],
    },
    web: { favicon: './assets/favicon.png' },
    extra: { eas: eas.projectId ? { projectId: eas.projectId } : {}, serverUrl: process.env.RA_SERVER_URL || '', variant: process.env.APP_VARIANT || 'market', seller: v.seller || '', appName: v.name, brand: v.brand },
  },
};
};

// Trade buyer app: one codebase, two kinds of build (Dot's 17 Dec brief).
//   shared (APP_VARIANT unset or "trade"): a verified trade shop buys from every supplier linked to it, stock labelled by supplier.
//   standalone (APP_VARIANT=<key below>): one supplier's own app. Fixed supplier and server, separate bundle ID, nothing
//   from other suppliers. The supplier ID and server come from RA_TRADE_SUPPLIER_ID and RA_SERVER_URL at build time
//   (kept out of the repository); the server still checks that the supplier has approved the shop on every call.
// Both reuse the POS backend and staff sign-in (password + authenticator). No separate database.
const variants = {
  trade: { name: 'Repair Access Trade', slug: 'repair-access-trade', id: 'uk.co.repairaccess.trade', standalone: false,
    brand: { primary: '#2583eb', dark: '#1370de', tint: '#eaf4ff' } },
  // Synthetic supplier for internal tests only. Not a real business, and not SPT's published apps.
  samplesupply: { name: 'Sample Parts Supply', slug: 'sample-parts-supply-trade', id: 'uk.co.repairaccess.trade.samplesupply', standalone: true,
    brand: { primary: '#7c3aed', dark: '#6d28d9', tint: '#f3edff' } },
};
const key = process.env.APP_VARIANT || 'trade';
const v = variants[key];
if (!v) throw new Error('Unknown APP_VARIANT');
const server = String(process.env.RA_SERVER_URL || '').trim().replace(/\/+$/, '');
const supplier = v.standalone ? Number(process.env.RA_TRADE_SUPPLIER_ID || 0) : 0;
if (v.standalone && (process.env.RA_STRICT_CONFIG === '1' || process.env.EAS_BUILD === 'true')) {
  if (!/^https:\/\/[a-z0-9.-]+(:\d+)?$/i.test(server)) throw new Error('A standalone Trade build needs RA_SERVER_URL (https origin).');
  if (!(supplier > 0)) throw new Error('A standalone Trade build needs RA_TRADE_SUPPLIER_ID.');
}


// EAS project (for iPhone test builds): `eas init` writes the ID into app.json for one variant at a time and
// mobile/scripts/test-builds.sh copies it into eas-projects.json, keyed by variant. IDs are not secret.
const easProject = (variant, config) => {
  const fromInit = config && config.extra && config.extra.eas && config.extra.eas.projectId;
  let saved = {};
  try { saved = require('./eas-projects.json')[variant] || {}; } catch (e) { /* none yet */ }
  return { projectId: fromInit || saved.projectId, owner: (config && config.owner) || saved.owner };
};

module.exports = ({ config } = {}) => {
  const eas = easProject(key, config);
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
    ios: { supportsTablet: true, bundleIdentifier: v.id, infoPlist: { ITSAppUsesNonExemptEncryption: false } },
    android: {
      package: v.id,
      adaptiveIcon: { foregroundImage: './assets/android-icon-foreground.png', backgroundImage: './assets/android-icon-background.png', monochromeImage: './assets/android-icon-monochrome.png', backgroundColor: v.brand.primary },
      blockedPermissions: ['android.permission.RECORD_AUDIO', 'android.permission.CAMERA'],
    },
    web: { favicon: './assets/favicon.png' },
    plugins: ['expo-secure-store'],
    extra: { eas: eas.projectId ? { projectId: eas.projectId } : {}, serverUrl: server, variant: key, standalone: v.standalone, supplierId: supplier, appName: v.name, brand: v.brand },
  },
};
};

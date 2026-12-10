import Constants from 'expo-constants';
const x = (Constants.expoConfig && Constants.expoConfig.extra) || {};
export const cfg = { serverUrl: x.serverUrl || '', seller: typeof x.seller === 'string' && x.seller ? x.seller : null, appName: x.appName || 'Repair Access Market', brand: x.brand || { primary: '#2583eb', dark: '#1370de', tint: '#eaf4ff' } };
export const locked = !!cfg.seller;

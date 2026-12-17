import Constants from 'expo-constants';
const x = (Constants.expoConfig && Constants.expoConfig.extra) || {};
export const cfg = {
  serverUrl: x.serverUrl || '', appName: x.appName || 'Repair Access Trade', standalone: x.standalone === true,
  supplierId: Number(x.supplierId) || 0, brand: x.brand || { primary: '#2583eb', dark: '#1370de', tint: '#eaf4ff' },
};

// Price and new-product alerts. SPT's server already sends them to every phone that has registered; this registers the
// phone. Off until app.json has extra.expoProjectId (SPT's own free Expo project, with its Firebase and Apple push keys).
import { Platform } from 'react-native';
import Constants from 'expo-constants';
import * as api from './api';

const projectId = ((Constants.expoConfig && Constants.expoConfig.extra) || {}).expoProjectId || '';
export const on = Platform.OS !== 'web' && !!projectId;
let mine = null;

/** Asks for permission (the phone asks once) and tells SPT's server where to send alerts. Never stops the app working. */
export async function start() {
  if (!on) return false;
  try {
    const N = require('expo-notifications');
    N.setNotificationHandler({ handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: false, shouldSetBadge: false }) });
    // The channel name SPT's server sends to.
    if (Platform.OS === 'android') await N.setNotificationChannelAsync('spt_updates', { name: 'Prices and new products', importance: N.AndroidImportance.HIGH });
    const now = await N.getPermissionsAsync();
    if (!now.granted && !(await N.requestPermissionsAsync()).granted) return false;
    mine = (await N.getExpoPushTokenAsync({ projectId })).data;
    await api.alertsOn(mine, Platform.OS);
    return true;
  } catch (e) { return false; }
}
/** Signing out: this phone no longer belongs to that customer. Call before the sign-in is forgotten. */
export async function unlink() { if (on && mine) await api.alertsUnlink(mine).catch(() => {}); }

/** Calls back with the item an alert was about when the customer taps it, also when the tap opened the app. */
export function whenTapped(fn) {
  if (!on) return () => {};
  const N = require('expo-notifications');
  const go = r => { const d = r && r.notification.request.content.data; if (d && d.productId && d.itemType !== 'Accessory') fn(String(d.productId)); };
  N.getLastNotificationResponseAsync().then(go).catch(() => {});
  const s = N.addNotificationResponseReceivedListener(go);
  return () => s.remove();
}

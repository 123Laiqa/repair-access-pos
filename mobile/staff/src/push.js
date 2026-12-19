// Push notifications (One-go list 5, server switch RA_MOBILE_PUSH): new repair, low stock and trade orders reach
// owners and managers. Asks the phone's permission once; nothing happens if the person says no or the server is off.
import { Platform } from 'react-native';
import Constants from 'expo-constants';
import * as api from './api';

export async function register() {
  if (Platform.OS === 'web') return false;
  let Notifications;
  try { Notifications = require('expo-notifications'); } catch (e) { return false; }
  // iPhone: show alerts while the app is open too. Android 8+: alerts need a channel, created before asking.
  Notifications.setNotificationHandler({ handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }) });
  if (Platform.OS === 'android') {
    await Notifications.setNotificationChannelAsync('shop-alerts', { name: 'Shop alerts', importance: Notifications.AndroidImportance.HIGH });
  }
  const current = await Notifications.getPermissionsAsync();
  const granted = current.granted || (await Notifications.requestPermissionsAsync()).granted;
  if (!granted) return false;
  const projectId = Constants.expoConfig && Constants.expoConfig.extra && Constants.expoConfig.extra.eas && Constants.expoConfig.extra.eas.projectId;
  try {
    const { data } = await Notifications.getExpoPushTokenAsync(projectId ? { projectId } : undefined);
    await api.pushToken(data);
    return true;
  } catch (e) { return false; } // server switch off (404) or no Expo project yet
}

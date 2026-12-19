// Push notifications (One-go list 5, server switch RA_MOBILE_PUSH): new repair, low stock and trade orders reach
// owners and managers on Android and iPhone. The Expo project ID comes from the server (Super Admin → Accounts → Expo)
// and is null while push is off, so the phone asks for permission only once push can actually work.
import { Platform } from 'react-native';
import Constants from 'expo-constants';
import * as api from './api';

export async function register(serverProjectId) {
  if (Platform.OS === 'web') return false;
  const eas = Constants.expoConfig && Constants.expoConfig.extra && Constants.expoConfig.extra.eas;
  const projectId = serverProjectId || (eas && eas.projectId);
  if (!projectId) return false;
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
  try {
    const { data } = await Notifications.getExpoPushTokenAsync({ projectId });
    await api.pushToken(data);
    return true;
  } catch (e) { return false; }
}

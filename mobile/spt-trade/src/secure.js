// The sign-in key is kept in the phone's own secure storage.
import * as S from 'expo-secure-store';

export const get = k => S.getItemAsync(k).catch(() => null);
export const set = (k, v) => S.setItemAsync(k, v);
export const del = k => S.deleteItemAsync(k).catch(() => {});

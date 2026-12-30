import { Image } from 'expo-image';
import React, { useState } from 'react';
import { ActivityIndicator, Pressable, Text, TextInput, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { money, picture, priceOf, stockOf } from './rules';

export const c = { brand: '#2563eb', deep: '#123a78', tint: '#eef5ff', ink: '#14233a', muted: '#66758a', line: '#e2e9f2', bg: '#f5f8fc', paper: '#ffffff', ok: '#1d7a48', okBg: '#e5f7ed', warn: '#8a5a05', warnBg: '#fff4dc', bad: '#b02a2a', badBg: '#ffecec' };
const PATHS = {
  home: 'M4 11 12 4l8 7v8.5a.5.5 0 0 1-.5.5H15v-6H9v6H4.5a.5.5 0 0 1-.5-.5Z',
  orders: 'M3.5 7.8 12 3.5l8.5 4.3v8.4L12 20.5l-8.5-4.3ZM3.5 7.8 12 12l8.5-4.2M12 12v8.5',
  basket: 'M3 4.5h2.3l2.3 10.6h10l2-7.6H6.1M9 19.5h.01M16.5 19.5h.01',
  more: 'M4 7h16M4 12h16M4 17h16',
  search: 'M11 4.5a6.5 6.5 0 1 0 0 13 6.5 6.5 0 0 0 0-13ZM20 20l-4.2-4.2',
  next: 'm9.5 6 6 6-6 6', back: 'm14.5 6-6 6 6 6', close: 'M6.5 6.5l11 11M17.5 6.5l-11 11', check: 'm5 12.5 4.5 4.5L19 7.5',
  eye: 'M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12ZM12 14.8a2.8 2.8 0 1 0 0-5.6 2.8 2.8 0 0 0 0 5.6',
  eyeOff: 'M4 4l16 16M9.9 5.7A9 9 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-3 3.7M6.3 7.3A16.5 16.5 0 0 0 2.5 12S6 18.5 12 18.5a9 9 0 0 0 4.2-1M9.9 9.9a2.8 2.8 0 0 0 4 4',
  screen: 'M8 3h8a1.5 1.5 0 0 1 1.5 1.5v15A1.5 1.5 0 0 1 16 21H8a1.5 1.5 0 0 1-1.5-1.5v-15A1.5 1.5 0 0 1 8 3ZM10.5 18h3',
};
export const Icon = ({ n, size = 22, color = c.ink, width = 1.8 }) => <Svg width={size} height={size} viewBox="0 0 24 24" fill="none"><Path d={PATHS[n]} stroke={color} strokeWidth={width} strokeLinecap="round" strokeLinejoin="round" /></Svg>;

export const card = { backgroundColor: c.paper, borderColor: c.line, borderWidth: 1, borderRadius: 14, padding: 16, marginBottom: 12 };
export const H1 = ({ children }) => <Text accessibilityRole="header" style={{ fontSize: 22, fontWeight: '800', color: c.ink, marginBottom: 8 }}>{children}</Text>;
export const H2 = ({ children }) => <Text accessibilityRole="header" style={{ fontSize: 16, fontWeight: '800', color: c.ink, marginBottom: 10 }}>{children}</Text>;
export const Muted = ({ children, style }) => <Text style={[{ color: c.muted, fontSize: 14, lineHeight: 20 }, style]}>{children}</Text>;

export function Button({ title, onPress, soft, busy, disabled, style }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={title} onPress={onPress} disabled={busy || disabled}
      style={({ pressed }) => [{ minHeight: 48, borderRadius: 12, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 18, backgroundColor: soft ? c.tint : c.brand, opacity: disabled ? 0.5 : pressed ? 0.85 : 1 }, style]}>
      {busy ? <ActivityIndicator color={soft ? c.brand : '#fff'} /> : <Text style={{ color: soft ? c.brand : '#fff', fontWeight: '700', fontSize: 16 }}>{title}</Text>}
    </Pressable>
  );
}
export const Link = ({ title, onPress }) => <Pressable accessibilityRole="button" onPress={onPress} style={{ minHeight: 44, justifyContent: 'center', alignItems: 'center' }}><Text style={{ color: c.brand, fontWeight: '700', fontSize: 15 }}>{title}</Text></Pressable>;
export function Field({ label, style, secureTextEntry, ...p }) {
  const [shown, setShown] = useState(false); // a password box gets an eye
  const box = (
    <TextInput accessibilityLabel={label} placeholderTextColor="#94a2b5" {...p} secureTextEntry={!!secureTextEntry && !shown}
      style={[{ minHeight: 48, borderWidth: 1, borderColor: '#cbd7e6', borderRadius: 12, paddingHorizontal: 14, fontSize: 16, color: c.ink, backgroundColor: '#fff' }, secureTextEntry && { paddingRight: 50 }, style]} />
  );
  return (
    <View style={{ marginBottom: 12 }}>
      <Text style={{ fontSize: 13, fontWeight: '700', color: c.ink, marginBottom: 6 }}>{label}</Text>
      {secureTextEntry ? <View>{box}<Pressable accessibilityRole="button" accessibilityLabel={shown ? 'Hide password' : 'Show password'} onPress={() => setShown(!shown)}
        style={{ position: 'absolute', right: 0, top: 0, bottom: 0, width: 48, alignItems: 'center', justifyContent: 'center' }}><Icon n={shown ? 'eyeOff' : 'eye'} color={c.muted} /></Pressable></View> : box}
    </View>
  );
}
export function Notice({ text, tone = 'bad' }) {
  if (!text) return null;
  const t = { bad: [c.badBg, c.bad], ok: [c.okBg, c.ok], warn: [c.warnBg, c.warn] }[tone];
  return <View accessibilityRole="alert" style={{ backgroundColor: t[0], borderRadius: 12, padding: 12, marginBottom: 12 }}><Text style={{ color: t[1], fontSize: 14, lineHeight: 20 }}>{text}</Text></View>;
}
export function Pill({ text, tone = 'info' }) {
  const t = { info: [c.tint, c.brand], ok: [c.okBg, c.ok], warn: [c.warnBg, c.warn], bad: [c.badBg, c.bad] }[tone];
  return <View style={{ backgroundColor: t[0], borderRadius: 99, paddingHorizontal: 10, paddingVertical: 3, alignSelf: 'flex-start' }}><Text style={{ color: t[1], fontSize: 12, fontWeight: '700' }}>{text}</Text></View>;
}
export const StockPill = ({ p }) => { const n = stockOf(p); return <Pill text={n < 1 ? 'Out of stock' : n < 10 ? 'Only ' + n + ' left' : 'In stock'} tone={n < 1 ? 'bad' : n < 10 ? 'warn' : 'ok'} />; };
export const Price = ({ p, size = 17 }) => <Text style={{ fontSize: size, fontWeight: '800', color: c.brand }}>{priceOf(p) ? money(priceOf(p)) : 'Ask us'}</Text>;

/** A small copy of the picture, kept on the phone after the first look; the full one if the small one is refused. */
export function Pic({ url, size, width, height, fit = 'contain', label }) {
  const w = width || size, h = height || size;
  const [step, setStep] = useState(0);
  const src = step === 0 ? picture(url, Math.ceil((typeof w === 'number' ? w : 400) * 2)) : step === 1 ? url : null;
  if (!src) return <View style={{ width: w, height: h, borderRadius: 10, backgroundColor: c.tint, alignItems: 'center', justifyContent: 'center' }}><Icon n="screen" color="#8fb2ea" size={Math.min(48, h * 0.5)} /></View>;
  return <Image source={{ uri: src }} style={{ width: w, height: h, borderRadius: 10 }} contentFit={fit} cachePolicy="memory-disk" transition={120} recyclingKey={url} accessibilityLabel={label} onError={() => setStep(s => s + 1)} />;
}
export function Row({ title, sub, pic, onPress, right }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={title} onPress={onPress} style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 64, paddingHorizontal: 14, paddingVertical: 8, backgroundColor: pressed ? c.tint : c.paper, borderBottomWidth: 1, borderBottomColor: c.line })}>
      {pic !== undefined ? <Pic url={pic} size={46} /> : null}
      <View style={{ flex: 1 }}><Text style={{ fontSize: 16, fontWeight: '600', color: c.ink }}>{title}</Text>{sub ? <Muted style={{ fontSize: 13 }}>{sub}</Muted> : null}</View>
      {right || <Icon n="next" size={18} color="#9fb0c5" />}
    </Pressable>
  );
}
/** Loading, problem or nothing-here, in one place. */
export function State({ list, empty }) {
  if (list.error && !list.data) return <View style={{ padding: 24 }}><Notice text={list.error} /><Button soft title="Try again" onPress={list.reload} /></View>;
  if (!list.data) return <View style={{ padding: 14 }}>{[0, 1, 2, 3, 4].map(i => <View key={i} style={{ height: 56, borderRadius: 12, backgroundColor: '#e9eff7', marginBottom: 10 }} />)}</View>;
  return list.data.length ? null : <Muted style={{ padding: 28, textAlign: 'center' }}>{empty}</Muted>;
}

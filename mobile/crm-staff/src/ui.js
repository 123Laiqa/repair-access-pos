import React, { useState } from 'react';
import { ActivityIndicator, Pressable, Text, TextInput, View } from 'react-native';
import { c } from './theme';

export const H1 = ({ children, style }) => <Text style={[{ fontSize: 26, fontWeight: '800', color: c.dark, letterSpacing: -0.6, marginBottom: 6 }, style]}>{children}</Text>;
export const H2 = ({ children, style }) => <Text style={[{ fontSize: 17, fontWeight: '800', color: c.dark, marginBottom: 10 }, style]}>{children}</Text>;
export const Eyebrow = ({ children }) => <Text style={{ color: c.brand, fontSize: 11, fontWeight: '800', letterSpacing: 1.6, textTransform: 'uppercase' }}>{children}</Text>;
export const Muted = ({ children, style }) => <Text style={[{ color: c.muted, fontSize: 13, lineHeight: 19 }, style]}>{children}</Text>;
export const Label = ({ children }) => <Text style={{ fontSize: 12, fontWeight: '700', color: '#475569', marginBottom: 6 }}>{children}</Text>;

/** A password box gets a Show/Hide button at its right edge. */
export function Field({ label, secureTextEntry, ...props }) {
  const [shown, setShown] = useState(false);
  const box = (
    <TextInput placeholderTextColor="#a3afbc" {...(secureTextEntry ? { autoCapitalize: 'none', autoCorrect: false, spellCheck: false } : null)} {...props} secureTextEntry={!!secureTextEntry && !shown} accessibilityLabel={label || props.placeholder}
      style={[{ borderWidth: 1, borderColor: '#cbd5e1', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 11, fontSize: 16, color: c.dark, backgroundColor: '#fff' }, secureTextEntry && { paddingRight: 70 }, props.style]} />
  );
  return (
    <View style={{ marginBottom: 14 }}>
      {label ? <Label>{label}</Label> : null}
      {secureTextEntry ? <View>{box}<ShowPassword shown={shown} onPress={() => setShown(!shown)} /></View> : box}
    </View>
  );
}
const ShowPassword = ({ shown, onPress }) => (
  <Pressable accessibilityRole="button" accessibilityLabel={shown ? 'Hide password' : 'Show password'} onPress={onPress}
    style={{ position: 'absolute', right: 0, top: 0, bottom: 0, width: 64, alignItems: 'center', justifyContent: 'center' }}>
    <Text style={{ color: c.brand, fontWeight: '700', fontSize: 14 }}>{shown ? 'Hide' : 'Show'}</Text>
  </Pressable>
);

export function Button({ title, onPress, kind = 'primary', busy, disabled, small, style }) {
  const look = { primary: { bg: c.brand, fg: '#fff', bd: c.brand }, soft: { bg: '#eef2ff', fg: '#4338ca', bd: '#c7d2fe' },
    light: { bg: '#fff', fg: c.ink, bd: c.stroke }, danger: { bg: '#fff2f2', fg: c.bad, bd: '#f9c6c6' } }[kind];
  return (
    <Pressable accessibilityRole="button" onPress={onPress} disabled={disabled || busy}
      style={({ pressed }) => [{ backgroundColor: look.bg, borderColor: look.bd, borderWidth: 1, borderRadius: 11, paddingVertical: small ? 8 : 13, paddingHorizontal: small ? 12 : 16,
        alignItems: 'center', opacity: disabled ? 0.5 : pressed ? 0.85 : 1 }, style]}>
      {busy ? <ActivityIndicator color={look.fg} /> : <Text style={{ color: look.fg, fontWeight: '700', fontSize: small ? 13 : 15 }}>{title}</Text>}
    </Pressable>
  );
}

export function Pill({ text, tone = 'info' }) {
  const t = { info: [c.sky, '#4338ca'], ok: [c.okBg, c.ok], warn: [c.warnBg, c.warn], bad: [c.badBg, c.bad] }[tone];
  return <View style={{ backgroundColor: t[0], borderRadius: 999, paddingHorizontal: 9, paddingVertical: 3, alignSelf: 'flex-start' }}><Text style={{ color: t[1], fontSize: 11, fontWeight: '800' }}>{text}</Text></View>;
}

export const Notice = ({ text, tone = 'bad' }) => text ? (
  <View accessibilityRole="alert" style={{ backgroundColor: tone === 'bad' ? '#fff0f0' : '#e9f8ef', borderColor: tone === 'bad' ? '#f3b3b3' : '#9fd9b5', borderWidth: 1, borderRadius: 10, padding: 11, marginBottom: 14 }}>
    <Text style={{ color: tone === 'bad' ? '#9b2c2c' : '#1d6b40' }}>{text}</Text>
  </View>
) : null;

export const statusTone = s => (['done', 'resolved', 'closed'].includes(s) ? 'ok' : ['blocked', 'urgent'].includes(s) ? 'bad' : ['review', 'waiting', 'paused', 'high'].includes(s) ? 'warn' : 'info');

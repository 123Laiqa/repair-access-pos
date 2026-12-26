import React from 'react';
import { View } from 'react-native';
import { T } from '../kit';

// Eva's screen, to look at only. She is not connected here, so nothing on it can be pressed.
const Say = ({ who, t, children }) => <View style={{ marginBottom: 13 }}><T b="800" size={13.5}>{who}</T><View style={{ backgroundColor: '#fff', borderRadius: 14, padding: 13, marginTop: 4 }}><T size={15}>{t}</T>{children}</View></View>;
const Key = ({ t, bg, fg = '#122640' }) => <View accessibilityRole="button" accessibilityState={{ disabled: true }} aria-disabled style={{ flex: 1, minHeight: 48, borderRadius: 12, backgroundColor: bg, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 10, opacity: 0.6 }}><T b size={15} color={fg}>{t}</T></View>;
export function Eva() {
  return (
    <View style={{ margin: -16, backgroundColor: '#e3e9ef', minHeight: '100%' }}>
      <View style={{ backgroundColor: '#122640', padding: 16, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}><T b="800" size={18} color="#fff">Eva</T><T size={13} color="#c4d2e1">Not switched on yet</T></View>
      <View style={{ backgroundColor: '#ffc833', paddingHorizontal: 16, paddingVertical: 11 }}><T b color="#122640">This is how Eva will look. She is not live in this version, so the buttons do nothing.</T></View>
      <View style={{ padding: 16 }}>
        <Say who="You" t="How did we do this week?" />
        <Say who="Eva" t="You took £5,432.85 from 114 sales. Thursday was the best day." />
        <Say who="You" t="Put iPhone 16 battery up to £85" />
        <Say who="Eva" t="iPhone 16 battery goes from £79 to £85. Shall I change it?"><View style={{ flexDirection: 'row', gap: 8, marginTop: 11 }}><Key t="Yes, do it" bg="#1370de" fg="#fff" /><Key t="No" bg="#e8eef5" /></View></Say>
      </View>
      <View style={{ backgroundColor: '#122640', padding: 16, gap: 10 }}><View style={{ backgroundColor: '#fff', borderRadius: 12, minHeight: 46, justifyContent: 'center', paddingHorizontal: 13, opacity: 0.6 }}><T size={16} color="#5d7188">Ask Eva anything</T></View><View style={{ flexDirection: 'row', gap: 10 }}><Key t="Hold to talk" bg="#ffc833" /><Key t="Call Eva" bg="#a8e8c5" /></View></View>
    </View>
  );
}

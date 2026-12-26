import React from 'react';
import { View } from 'react-native';
import { act, go, say } from '../shop';
import { PRODUCTS } from '../sample';
import { K, shopName } from '../kind';
import { Btn, Btns, Card, Muted, T, money } from '../kit';

const LOOK = { 'Phone Lab blue': ['#1370de', '#fff', '#eaf4ff'], 'Bright counter': ['#ffc833', '#122c49', '#fff8e2'], 'Night market': ['#14172b', '#fff', '#e9eaf4'], 'Design 1': ['#0f5c4d', '#fff', '#e6f3f0'], 'Design 2': ['#b3261e', '#fff', '#fdeeed'] };
export function ThemePreview({ P }) {
  const [bg, fg, soft] = LOOK[P.name] || LOOK['Phone Lab blue'];
  return <View><Card style={{ padding: 0, overflow: 'hidden' }}><View style={{ backgroundColor: bg, padding: 20 }}><T b color={fg}>{shopName()}</T><T b="800" size={26} color={fg} style={{ marginTop: 16 }}>{K.rep ? 'Phone broken? We fix it today.' : K.parts ? 'Phone parts, next day.' : 'New cases are in.'}</T><View style={{ backgroundColor: fg, alignSelf: 'flex-start', borderRadius: 10, paddingHorizontal: 16, paddingVertical: 11, marginTop: 14 }}><T b color={bg}>{K.rep ? 'Book a repair' : 'Shop now'}</T></View></View><View style={{ backgroundColor: soft, padding: 16, gap: 8 }}>{(K.rep ? [['iPhone 13 screen', '£149'], ['iPhone 13 battery', '£45'], ['Clear case', '£13']] : PRODUCTS.slice(0, 3).map(p => [p.n, money(p.price)])).map(x => <View key={x[0]} style={{ backgroundColor: '#fff', borderRadius: 10, padding: 12, flexDirection: 'row', justifyContent: 'space-between' }}><T b>{x[0]}</T><T b>{x[1]}</T></View>)}</View></Card>
    <Muted style={{ marginBottom: 12 }}>A small picture of the design, with your shop's name and prices.</Muted><Btns><Btn t="Use this theme" on={act(() => say(P.name + ' chosen. Test it before you go live.'))} /><Btn t="All themes" kind="light" on={act(() => go('ra.website.themes'))} /></Btns></View>;
}

import React from 'react';
import { View } from 'react-native';
import { S, act, flip, isOn, say, setLayout, setShop, sheet, shut, useShop } from '../shop';
import { K, MORE, SELLS, SERVES, TYPES, typeOf } from '../kind';
import { layout, layouts, tabs, ink } from '../look';
import { Head } from '../sheets';
import { Btn, Card, Chips, Cols, Full, H2, Lab, Muted, Pick, Seg, T, Toggle } from '../kit';

const Types = ({ done }) => TYPES.map((t, i) => <Pick key={t.key} first={!i} n={t.n} s={t.s} picked={(typeOf() || {}).key === t.key} onPick={act(() => { setShop(t); if (done) done(); say('The app now fits: ' + t.n.toLowerCase()); })} />);
export const TypeSheet = () => <View><Head t="Whose app do you want to see?" s="Everyone gets the same app. The account they sign in with decides what they see." /><Types done={shut} /></View>;

// Plugins: what the shop does comes first, because it decides which pages, prices and buttons the app has.
const last = k => K[k] && SELLS.filter(([x]) => K[x]).length < 2;
const Parts = () => SELLS.map(([k, n, s], i) => <Toggle key={k} first={!i} n={n} s={s} v={!!K[k]} on={act(() => { if (last(k)) say('Keep at least one part on'); else { setShop({ ...K, [k]: K[k] ? 0 : 1 }); say(n + (K[k] ? ' are on' : ' are off')); } })} />);
export function Plugins() {
  useShop();
  return <Cols><Card><H2>What your shop does</H2><Muted>The app shows only what you need.</Muted>{K.dash ? null : <Types />}{K.dash ? <Parts /> : null}</Card>
    {K.dash ? null : <Card><H2>Switch each part</H2><Parts /></Card>}
    <Card><H2>Who you sell to</H2><Seg list={SERVES} on={K.to} pick={act(to => { setShop({ ...K, to }); say(to === 'public' ? 'One price for everyone' : 'Trade prices are on'); })} /><Muted>Other shops pay your trade prices.</Muted></Card>
    {K.dash ? <Card><H2>More from the POS</H2><Muted>Off until you want them. Their pages then show in Menu.</Muted>{MORE.map(([k, n, s], i) => <Toggle key={k} first={!i} n={n} s={s} v={!!K.more[k]} on={act(() => { const on = K.more[k] ? 0 : 1; setShop({ ...K, more: { ...K.more, [k]: on } }); say(n + (on ? ': on' : ': off')); })} />)}</Card> : <Card><H2>Extras</H2>{['Checkout', 'Damaged stock', 'Expenses', 'Gift cards', 'Loyalty points', 'Staff hours', 'Estimates and leads', 'Repeat bills', 'Trade credit', 'Sound alerts'].map((n, i) => <Toggle key={n} first={!i} n={n} v={isOn('pl' + i, i < 6)} on={act(() => flip('pl' + i, i < 6))} />)}</Card>}</Cols>;
}

const Small = ({ l }) => { const [bar = '#ffffff', accent = '#1370de', link = '#1370de', page = '#f4f8fd'] = l.look[0] ? l.look : [];
  return <View style={{ borderWidth: 1, borderColor: '#cfdae6', borderRadius: 14, overflow: 'hidden', backgroundColor: page, marginBottom: 12 }}><View style={{ backgroundColor: bar, padding: 11 }}><T b="800" color={ink(bar)}>{l.n}</T></View>
    <View style={{ padding: 11, gap: 8 }}><View style={{ height: 26, borderRadius: 8, backgroundColor: '#fff' }} /><View style={{ backgroundColor: accent, borderRadius: 9, paddingVertical: 9, alignItems: 'center' }}><T b color={ink(accent)}>Take payment</T></View></View>
    <View style={{ backgroundColor: '#fff', flexDirection: 'row', paddingVertical: 9 }}>{tabs(l.key).map(([p, t], i) => <T key={p} b size={11.5} color={i ? '#566a80' : link} style={{ flex: 1, textAlign: 'center' }}>{t}</T>)}</View></View>; };
const LaySheet = ({ l }) => <View><Head t={l.n} s={l.s} /><Small l={l} /><Btn t={S.layout === l.key ? 'Your shop uses this one' : 'Use this one'} off={S.layout === l.key} on={act(() => { setLayout(l.key); say(l.n + ' is on, here and in the POS'); })} /></View>;
export function Layouts() {
  useShop();
  const all = layouts(), kinds = K.rep ? ['All', 'Repairs', 'Selling'] : [], f = K.rep ? S.lf || 'All' : 'All', L = all.filter(l => f === 'All' || l.type === 'any' || l.type === (f === 'Repairs' ? 'repair' : 'shop')), now = layout(S.layout);
  return <Cols><Full><Card><H2>{now.n}</H2><Muted style={{ marginBottom: 12 }}>{now.s}</Muted><Small l={now} /><Lab>The POS and this app share one layout. Change it in either.</Lab></Card></Full>{kinds.length ? <Full><Chips list={kinds} on={f} pick={act(k => { S.lf = k; })} /></Full> : null}
    <Full><Card><H2>{L.length} layouts</H2><Cols>{L.map((l, i) => <Pick key={l.key} first={!i} n={l.n} s={l.s} picked={S.layout === l.key} on={l.look[0] ? <View style={{ flexDirection: 'row' }}>{l.look.slice(0, 2).map((x, j) => <View key={j} style={{ width: 16, height: 26, backgroundColor: x, borderWidth: 1, borderColor: '#cfdae6' }} />)}</View> : null} onPick={act(() => sheet(LaySheet, { l }))} />)}</Cols></Card></Full></Cols>;
}

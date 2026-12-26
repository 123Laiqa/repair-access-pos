import React, { useState } from 'react';
import { Pressable, View } from 'react-native';
import { S, act, go, openDrive, priceOf, redraw, replace, say, sheet, shut, useShop } from '../shop';
import { PRICES } from '../sample';
import { Head } from '../sheets';
import { Bad, Btn, Card, Chips, Grow, H2, Input, Lab, Line, Muted, Seg, Strip, T, Table, Toggle, c } from '../kit';

function PriceSheet({ tab, r, i }) {
  const D = PRICES[tab], v = D.rows[r][i], key = r + '-' + i, [mid] = useState(typeof v === 'number' ? v : 60), [x, setX] = useState(typeof v === 'number' ? String(v) : ''), [quote, setQuote] = useState(v === 'q'), [hide, setHide] = useState(!!(D.hide && D.hide[key])), [err, setErr] = useState(null);
  const save = () => {
    if (!quote && !(+x > 0)) return setErr('Type a price, or switch on Ask for quote.');
    D.rows[r][i] = quote ? 'q' : +x; (D.hide ||= {})[key] = hide; shut(); say(`${D.rows[r][0]}, ${D.cols[i - 1]}: saved`); return redraw();
  };
  return <View><Head t={D.cols[i - 1]} s={D.rows[r][0]} /><Input label="Your price £" number value={quote ? '' : x} editable={!quote} placeholder={quote ? 'Ask for quote' : '0'} onChangeText={t => { setX(t); setErr(null); }} /><Lab>Suggested prices (examples)</Lab>
    <View style={{ flexDirection: 'row', gap: 9, marginBottom: 12 }}>{[['Low', 0.88], ['Medium', 1], ['High', 1.13]].map(([t, m]) => { const p = Math.round(mid * m), on = !quote && +x === p; return <Pressable key={t} accessibilityRole="button" aria-pressed={on} onPress={() => { setX(String(p)); setQuote(false); setErr(null); }} style={{ flex: 1, alignItems: 'center', paddingVertical: 10, borderRadius: 13, borderWidth: 2, borderColor: on ? c.brandDark : c.stroke, backgroundColor: on ? c.sky : '#fff' }}><T b size={12.5} color={c.muted}>{t}</T><T b="800" size={17}>£{p}</T></Pressable>; })}</View>
    <Toggle first n="Ask for quote" s={'Customers see "Ask for quote", not a price'} v={quote} on={() => { setQuote(!quote); setErr(null); }} /><Toggle n="Hide" s="Hide it from my website" v={hide} on={() => setHide(!hide)} /><Bad t={err} /><Btn t="Save" style={{ marginTop: 8 }} on={save} /></View>;
}
const PAGE = { repairs: 'ra.grid.repairs', buy: 'ra.grid.devices', sell: 'ra.grid.devices', acc: 'ra.grid.accessories' };
export function Prices({ a }) {
  useShop();
  const p = S.price, tab = a !== 'buy' ? a : p.tab === 'sell' ? 'sell' : 'buy', D = PRICES[tab], m = Math.min(p.tab === tab ? p.m : 0, D.rows.length - 1);
  const set = act((t, n = 0) => { S.price = { tab: t, m: n }; if (t !== tab) replace(PAGE[t]); }); // the page name changes with the tab
  const cell = (r, i) => { const v = D.rows[r][i], hid = D.hide && D.hide[r + '-' + i]; return <Pressable accessibilityRole="button" accessibilityLabel={`${D.rows[r][0]}, ${D.cols[i - 1]}: ${priceOf(v) || 'no price'}${hid ? ', hidden' : ''}`} onPress={act(() => sheet(PriceSheet, { tab, r, i }))} style={{ minWidth: 80, minHeight: 42, justifyContent: 'center', borderWidth: 1, borderColor: '#cddbe9', borderRadius: 10, paddingHorizontal: 11, backgroundColor: hid ? '#eef2f7' : '#fff' }}><T b color={hid ? '#66788b' : v === 'q' || v === '' ? c.deep : c.dark} style={hid ? { textDecorationLine: 'line-through' } : null}>{priceOf(v) || 'Add'}</T></Pressable>; };
  return <View><Seg list={[['repairs', 'Repairs'], ['buy', 'Buy'], ['sell', 'Sell'], ['acc', 'Accessories']]} on={tab} pick={t => set(t)} />{tab === 'buy' ? <Strip t="Buy: customers are buying from you" /> : tab === 'sell' ? <Strip sell t="Sell: customers are selling to you" /> : null}
    {S.land ? <Card><Table cols={['Model', ...D.cols]} rows={D.rows} height={54} cell={cell} /></Card> : <><Chips list={D.rows.map(r => r[0])} on={D.rows[m][0]} pick={n => set(tab, D.rows.findIndex(r => r[0] === n))} /><Card><H2>{D.rows[m][0]}</H2>{D.cols.map((n, j) => <Line key={n} first={!j}><Grow><T b>{n}</T></Grow>{cell(m, j + 1)}</Line>)}</Card><Muted style={{ textAlign: 'center', marginBottom: 12 }}>Turn the phone sideways to see every model in one table.</Muted></>}
    <Btn kind="light" t={S.drive ? 'Open in Google Drive' : 'Connect Google Drive'} on={act(() => (S.drive ? openDrive('prices:' + tab) : go('ra.google-drive')))} /></View>;
}

import React from 'react';
import { View } from 'react-native';
import { BRANCHES, S, act, customer, go, list, newBooking, newTill, say, sheet, shut, stockHere, useShop } from '../shop';
import { CUSTOMERS, PRODUCTS, TICKETS } from '../sample';
import { K, trade } from '../kind';
import { CallSheet, CameraSheet, FormSheet, Head } from '../sheets';
import { newCustomer, tone } from './Repairs';
import { chooseItem, isTrade } from './Till';
import { Btn, Btns, Card, Cols, Good, Grow, H1, H2, IconBtn, Li, Line, Muted, Pill, Search, Stack, Stat, Stats, T, Toggle, money } from '../kit';

function ProductSheet({ p }) {
  const move = n => act(() => { p.q[S.branch] = Math.max(0, p.q[S.branch] + n); });
  return <View><Head t={p.n} s={`${p.sku}${p.code ? ' · ' + p.code : ''} · cost ${money(p.cost)}`} /><Stats>{BRANCHES.map((b, i) => <Stat key={b} l={b} v={String(p.q[i])} />)}<Stat l="Price" v={money(p.price)} />{trade() ? <Stat l="Trade price" v={money(p.trade)} /> : null}</Stats>
    <Stack><Btn t="Add it to a sale" on={act(() => { if (S.till.step !== 'shop') S.till = newTill(); go('ra.checkout'); chooseItem(p); })} /><Btns style={{ marginBottom: 0 }}><Btn small kind="soft" t="+1 here" on={move(1)} /><Btn small kind="soft" t="−1 here" on={move(-1)} /><Btn small kind="soft" t="Change price" on={act(() => sheet(FormSheet, { t: 'Change price', s: p.n, fields: [{ l: 'Price £', v: '#' + (p.price / 100).toFixed(2) }, ...(trade() ? [{ l: 'Trade price £', v: '#' + (p.trade / 100).toFixed(2) }] : [])], button: 'Save price', send: v => { p.price = Math.round(v[0] * 100); if (v[1]) p.trade = Math.round(v[1] * 100); say('Price saved'); } }))} /><Btn small kind="soft" t="Take a photo" on={act(() => sheet(CameraSheet, { what: p.n, send: () => say('Photo saved') }))} /><Btn small kind="soft" t="Print a label" on={act(() => { shut(); say('Label sent to the printer'); })} /><Btn small kind="soft" t="Log damaged" on={act(() => go('ra.damaged-stock.index'))} /></Btns></Stack></View>;
}
export function Products() {
  useShop();
  const q = (S.pq || '').toLowerCase(), L = PRODUCTS.filter(p => (p.n + p.sku + p.code).toLowerCase().includes(q));
  return <View><Btns><Btn t="+ Add stock" on={act(() => go('ra.stock-wizard'))} /><Btn small kind="light" t="Damaged" on={act(() => go('ra.damaged-stock.index'))} /><Btn small kind="light" t="Stocktake" on={act(() => go('ra.stocktake.index'))} /></Btns><Search value={S.pq || ''} set={act(v => { S.pq = v; })} ph="Item name, SKU or barcode" scan={act(() => sheet(CameraSheet, { scan: true, send: () => { const p = PRODUCTS.find(x => x.id === 3) || PRODUCTS.find(x => x.code); S.pq = p.code; say('Scanned: ' + p.n); } }))} />
    <Card><Cols>{L.map((p, i) => <Li key={p.id} first={!i} n={p.n} s={p.sku + ' · ' + money(p.price) + (trade() ? ' · trade ' + money(p.trade) : '')} right={<Pill t={stockHere(p) + ' here'} tone={stockHere(p) > 2 ? 'o' : stockHere(p) ? 'w' : 'b'} />} on={act(() => sheet(ProductSheet, { p }))} />)}</Cols>{L.length ? null : <Muted>Nothing matches.</Muted>}</Card></View>;
}
export function Count() {
  useShop();
  const n = p => S.on['n' + p.id] ?? stockHere(p), L = PRODUCTS.filter(p => /Cases|Protectors|Chargers/.test(p.cat)).concat(PRODUCTS.filter(p => /^P/.test(p.cat) && !p.imei)).slice(0, 5);
  return <Card><H2>Count: {BRANCHES[S.branch]}, wall hooks</H2>{L.map((p, i) => <Line key={p.id} first={!i}><Grow><T b>{p.n}</T><Muted>Should be {stockHere(p)}</Muted></Grow><IconBtn text="−" label={'One less ' + p.n} off={!n(p)} on={act(() => { S.on['n' + p.id] = Math.max(0, n(p) - 1); })} /><T b style={{ minWidth: 26, textAlign: 'center' }}>{n(p)}</T><IconBtn text="+" label={'One more ' + p.n} on={act(() => { S.on['n' + p.id] = n(p) + 1; })} /></Line>)}<Good t={S.flash.cnt} />
    <Btn t="Finish the count" on={act(() => { let d = 0; L.forEach(p => { if (n(p) !== stockHere(p)) d++; p.q[S.branch] = n(p); delete S.on['n' + p.id]; }); S.flash = { cnt: d ? d + (d === 1 ? ' number' : ' numbers') + ' corrected.' : 'Everything matched.' }; })} /></Card>;
}
export function Customers() {
  useShop();
  const q = (S.cq || '').toLowerCase(), L = CUSTOMERS.filter(x => (x.n + x.ph).toLowerCase().includes(q));
  return <View><Btn t="+ Add a customer" style={{ marginBottom: 12 }} on={act(() => newCustomer(x => go('customer', x.id)))} /><Search value={S.cq || ''} set={act(v => { S.cq = v; })} ph="Name or phone number" />
    <Card><Cols>{L.map((x, i) => <Li key={x.id} first={!i} n={x.n} s={x.ph} right={<Pill t={x.v + (K.rep ? ' repair' : ' order') + (x.v === 1 ? '' : 's')} />} on={act(() => go('customer', x.id))} />)}</Cols>{L.length ? null : <Muted>Nobody matches.</Muted>}</Card></View>;
}
export function Customer({ a }) {
  useShop();
  const x = customer(a), first = x.n.split(' ')[0], T0 = TICKETS.filter(t => t.c === first), R = list('ra.invoices.index').rows.filter(r => r.n.includes(x.n) || r.n.endsWith('· ' + first)), sw = i => S.on[`c${x.id}-${i}`] ?? !i;
  return <Cols><Card><H1>{x.n}</H1><Muted>{x.ph} · spent {x.sp}{isTrade(x.n) ? ' · trade prices' : ''}</Muted><Btns style={{ marginTop: 12, marginBottom: 0 }}><Btn small kind="soft" t="Call" on={act(() => sheet(CallSheet, { n: x.n, ph: x.ph }))} /><Btn small kind="soft" t="WhatsApp" on={act(() => sheet(FormSheet, { t: 'WhatsApp ' + x.n, fields: [{ l: 'Message', v: `*Hi ${first}, ` }], button: 'Send', send: () => say('Message sent to ' + x.n) }))} />{K.rep ? <Btn small kind="soft" t="Book a repair" on={act(() => { S.book = { ...newBooking(), cust: x.id }; go('ra.fast_repair'); })} /> : null}<Btn small kind="soft" t="Start a sale" on={act(() => { S.till = { ...newTill(), who: x.n, list: isTrade(x.n) ? 'trade' : 'shop' }; go('ra.checkout'); })} /><Btn small kind="soft" t="Edit" on={act(() => sheet(FormSheet, { t: 'Edit customer', fields: [{ l: 'Name', v: x.n }, { l: 'Phone', v: x.ph }], button: 'Save', send: v => { [x.n, x.ph] = v; say('Saved'); } }))} /></Btns></Card>
    <Card><H2>History</H2>{T0.map((t, i) => <Li key={t.id} first={!i} n={`#${t.id} · ${t.d}`} s={t.f} right={<Pill t={t.s} tone={tone(t.s)} />} on={act(() => go('ticket', t.id))} />)}{R.map((r, i) => <Li key={r.n} first={!i && !T0.length} n={'Receipt ' + r.n.split(' ')[0]} s={r.s} right={<T b>{r.p}</T>} on={act(() => go('ra.invoices.index'))} />)}{T0.length + R.length ? null : <Muted>Nothing yet.</Muted>}</Card>
    <Card><H2>Their choices</H2>{[K.rep ? 'Repair updates by text' : 'Order updates by text', 'Offers by email'].map((n, i) => <Toggle key={n} first={!i} n={n} v={sw(i)} on={act(() => { S.on[`c${x.id}-${i}`] = !sw(i); })} />)}</Card></Cols>;
}

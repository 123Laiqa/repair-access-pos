import React, { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { S, act, addCustomer, customer, go, newBooking, newTill, replace, say, sheet, useShop, who } from '../shop';
import { CUSTOMERS, PRICES, STATUS, TICKETS } from '../sample';
import { AskSheet, CallSheet, CameraSheet, FormSheet, PickSheet, SignSheet } from '../sheets';
import { Bad, Btn, Btns, Card, Chips, Choice, Cols, Good, H1, H2, Input, Li, Line, Muted, Pick, Pill, Row, Search, Steps, T, Toggle, c, money } from '../kit';
import { Pressable } from 'react-native';

export const tone = s => (/^(Ready|Completed|Collected)/.test(s) ? 'o' : s === 'Cancelled' ? 'b' : /^(Await|Wait)/.test(s) ? 'w' : 'i');
const closed = t => /Completed|Cancelled/.test(t.s);
const TicketCard = ({ t }) => <Pressable accessibilityRole="button" onPress={act(() => go('ticket', t.id))} style={({ pressed }) => ({ opacity: pressed ? 0.7 : 1 })}><Card><Row><T b style={{ flexShrink: 1 }}>#{t.id} · {t.d}</T><Pill t={t.s} tone={tone(t.s)} /></Row><Muted>{t.c}{t.a ? ' · ' + t.a : ''} · {t.f}</Muted></Card></Pressable>;

export function Repairs() {
  useShop();
  const f = S.rf || 'Open', q = (S.sq || '').toLowerCase();
  const L = TICKETS.filter(t => f === 'All' || (f === 'Ready' ? t.s === 'Ready' : !closed(t) && t.s !== 'Ready')).filter(t => (t.d + t.c + t.id).toLowerCase().includes(q));
  return <View><Btns><Btn t="+ Book a repair" on={act(() => go('ra.fast_repair'))} /><Btn t="Board" small kind="light" on={act(() => go('ra.repair_board'))} /><Btn t="Calendar" small kind="light" on={act(() => go('ra.tickets.calendar'))} /></Btns>
    <Search value={S.sq || ''} set={act(v => { S.sq = v; })} ph="Ticket, device or customer" /><Chips list={['Open', 'Ready', 'All']} on={f} pick={act(k => { S.rf = k; })} /><Cols>{L.map(t => <TicketCard key={t.id} t={t} />)}</Cols>{L.length ? null : <Muted>No repairs match.</Muted>}</View>;
}
const LISTS = { 'Due today': t => t.due === 0 && !closed(t) && t.s !== 'Ready', Overdue: t => t.due < 0 && !closed(t) && t.s !== 'Ready', 'Waiting for parts': t => t.s === 'Waiting for parts', 'Waiting for approval': t => t.s === 'Awaiting approval', 'Ready, not collected': t => t.s === 'Ready', 'No technician': t => !t.a, 'No quote yet': t => !t.q, 'Unpaid and ready': t => t.s === 'Ready' && !t.paid };
export function Worklist({ P }) {
  useShop();
  const L = LISTS[P.name] ? TICKETS.filter(LISTS[P.name]) : [];
  return <Cols>{L.map(t => <TicketCard key={t.id} t={t} />)}{L.length ? null : <Muted>{P.name === 'Finished this week' ? 'Finished repairs show here once the app is connected to the POS.' : 'No repairs in this list.'}</Muted>}</Cols>;
}
export function Board() {
  useShop();
  return <ScrollView horizontal style={{ marginHorizontal: -16 }} contentContainerStyle={{ gap: 10, paddingHorizontal: 16, paddingBottom: 8 }}>{STATUS.slice(0, 6).map(s => { const L = TICKETS.filter(t => t.s === s); return (
    <View key={s} style={{ width: 225, backgroundColor: '#e6eef7', borderRadius: 16, padding: 10 }}><Row style={{ marginBottom: 8, paddingHorizontal: 4 }}><T b="800" size={13.5}>{s}</T><T b="800" size={13.5}>{L.length}</T></Row>
      {L.map(t => <Pressable key={t.id} accessibilityRole="button" onPress={act(() => go('ticket', t.id))}><Card style={{ padding: 11, marginBottom: 8 }}><T b>#{t.id} {t.d}</T><Muted>{t.c}{t.a ? ' · ' + t.a : ''}</Muted></Card></Pressable>)}{L.length ? null : <Muted style={{ padding: 4 }}>Nothing here</Muted>}</View>); })}</ScrollView>;
}
export function Calendar() {
  useShop();
  const due = d => TICKETS.filter(t => t.due + 26 === d && !closed(t));
  const cell = { width: '14.285%', padding: 2 };
  return <Card><H2>December 2026</H2><View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>{['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(d => <View key={d} style={cell}><T b size={12.5} color={c.muted} style={{ textAlign: 'center' }}>{d}</T></View>)}<View style={cell} />
    {Array.from({ length: 31 }, (_, i) => { const L = due(i + 1); return <View key={i} style={cell}><Pressable accessibilityRole="button" accessibilityLabel={`${i + 1} December, ${L.length} due`} onPress={act(() => (L.length ? sheet(PickSheet, { t: i + 1 + ' December', list: L.map(t => [`#${t.id} · ${t.d}`, t.c + ' · ' + t.s, t.id]), pick: id => go('ticket', id) }) : say('No repairs due on ' + (i + 1) + ' December')))} style={{ minHeight: 48, borderRadius: 10, paddingVertical: 5, paddingHorizontal: i === 25 ? 2 : 4, backgroundColor: L.length ? c.sky : '#f4f8fd', borderWidth: i === 25 ? 2 : 0, borderColor: c.brand }}><T b size={13} color={L.length ? c.deep : c.dark}>{i + 1}</T>{L.length ? <T size={11.5} color={c.deep}>{L.length} due</T> : null}</Pressable></View>; })}</View></Card>;
}

export function newCustomer(done) {
  sheet(FormSheet, { t: 'New customer', fields: [{ l: 'Name', v: '' }, { l: 'Phone', v: '07700 900188' }, { l: 'Email', v: '', may: 1 }], button: 'Save customer', send: v => { const x = addCustomer(v[0].trim(), v[1]); say(x.n + ' added'); done(x); } });
}
export function Book() {
  useShop();
  const b = S.book, other = b.d === 'Another device', row = PRICES.repairs.rows.find(r => r[0] === b.d) || [b.d, ...PRICES.repairs.cols.map(() => 'q')], cols = PRICES.repairs.cols;
  const price = i => (row[i + 1] === 'q' ? 'Quote' : '£' + row[i + 1]), total = b.r.reduce((t, i) => t + (+row[i + 1] || 0), 0), name = other ? b.other : b.d;
  const step = n => act(() => { S.flash = {}; if (n > b.step && !b.step) { if (other && !b.other.trim()) { S.flash.book = 'Type the device first.'; return; } if (!b.r.length) { S.flash.book = 'Choose at least one repair.'; return; } } b.step = n; });
  if (b.step === 0) return <View><Steps n={0} of={3} /><H2>1. What needs fixing?</H2><Chips list={[...PRICES.repairs.rows.map(r => r[0]), 'Another device']} on={b.d} pick={act(d => { b.d = d; b.r = []; })} />
    {other ? <Input label="Which device?" value={b.other} onChangeText={act(v => { b.other = v; })} placeholder="Galaxy S23, iPad Air, laptop" /> : null}
    <Card><H2>{b.d}</H2><Cols>{cols.map((n, i) => (row[i + 1] === '' ? null : <Toggle key={n} first={!i} n={n} s={row[i + 1] === 'q' ? 'Ask for a quote' : price(i)} v={b.r.includes(i)} on={act(() => { const k = b.r.indexOf(i); if (k < 0) b.r.push(i); else b.r.splice(k, 1); S.flash = {}; })} />))}</Cols></Card><Bad t={S.flash.book} /><Btn t={total ? 'Next · £' + total : 'Next'} on={step(1)} /></View>;
  if (b.step === 1) return <View><Steps n={1} of={3} /><H2>2. Whose is it?</H2><Cols><Card>{CUSTOMERS.slice(0, 5).map((x, i) => <Pick key={x.id} first={!i} n={x.n} s={x.ph} picked={b.cust === x.id} onPick={act(() => { b.cust = x.id; })} />)}<Btn t="+ New customer" kind="soft" style={{ marginTop: 10 }} on={act(() => newCustomer(x => { b.cust = x.id; }))} /></Card>
    <Card><Input label="IMEI or serial" value={b.imei ?? '350000000000177'} onChangeText={act(v => { b.imei = v; })} /><Choice label="Technician" list={['Jamie Cole', 'Alex Reed', 'Choose later']} value={b.tech} pick={act(v => { b.tech = v; })} /><Input long label="Notes" value={b.note ?? 'Small crack by the camera'} onChangeText={act(v => { b.note = v; })} /></Card></Cols><Btns><Btn t="Next" on={step(2)} /><Btn t="Back" kind="light" on={step(0)} /></Btns></View>;
  const done = act(() => {
    const id = Math.max(...TICKETS.map(t => t.id)) + 1;
    TICKETS.unshift({ id, d: name, c: customer(b.cust).n.split(' ')[0], s: 'Booked in', a: b.tech === 'Choose later' ? '' : b.tech, f: b.r.map(i => cols[i]).join(', '), q: total * 100, due: 1, ev: [['Booked in', 'Now', who()]] });
    customer(b.cust).v++; S.book = newBooking(); replace('ticket', id); S.flash = { tk: 'Booked in. The customer gets an email and a text.' };
  });
  return <View><Steps n={2} of={3} /><H2>3. Check and book</H2><Cols><Card><T b>{name}</T>{b.r.map(i => <Row key={i} style={{ paddingVertical: 7 }}><Muted>{cols[i]}</Muted><T b>{price(i)}</T></Row>)}<Row style={{ paddingTop: 9, borderTopWidth: 1, borderColor: c.stroke }}><T b>Total</T><T b>{total ? '£' + total : 'Quote'}</T></Row><Muted style={{ marginTop: 6 }}>For {customer(b.cust).n}</Muted></Card>
    <Card><H2>How will we get it?</H2>{['Shop drop off', 'Postal repair', 'Fix at my address'].map((h, i) => <Pick key={h} first={!i} n={h} picked={b.how === h} onPick={act(() => { b.how = h; })} />)}</Card></Cols><Btns><Btn t="Confirm booking" on={done} /><Btn t="Back" kind="light" on={step(1)} /></Btns></View>;
}

export function Ticket({ a }) {
  useShop();
  const t = TICKETS.find(x => x.id === +a), note = m => { t.ev.unshift([m, 'Now', who()]); S.flash = { tk: m + '.' }; };
  const set = s => { t.s = s; t.ev.unshift([s, 'Now', who()]); S.flash = { tk: 'Status changed to ' + s + (s === 'Ready' ? '. ' + t.c + ' gets a text.' : '.') }; };
  const more = [
    ['Give it to a technician', t.a || 'Nobody yet', () => sheet(PickSheet, { t: 'Who will fix it?', list: ['Jamie Cole', 'Alex Reed', 'Kit Lawson'].map(n => { const k = TICKETS.filter(x => x.a === n && !closed(x)).length; return [n, k + (k === 1 ? ' open job' : ' open jobs')]; }), pick: n => { t.a = n; note('Given to ' + n); } })],
    ['Take photos of the device', '', () => sheet(CameraSheet, { what: t.d, send: () => note('Photo added') })],
    ['Add a note', '', () => sheet(FormSheet, { t: 'Add a note', fields: [{ l: 'Note', v: '*' }], button: 'Save note', send: v => note('Note: ' + v[0]) })],
    ['Send a quote', '', () => sheet(FormSheet, { t: 'Send a quote', s: `#${t.id} · ${t.d}`, fields: [{ l: 'Price £', v: '#' + (t.q / 100).toFixed(2) }, { l: 'What is included', v: '*' + t.f }, { l: 'Send by', v: 'Email and text^Email^Text' }], button: 'Send quote', send: v => { t.q = Math.round(v[0] * 100); note('Quote of ' + money(t.q) + ' sent'); } })],
    ['Text the customer', t.c, () => sheet(FormSheet, { t: 'Text ' + t.c, fields: [{ l: 'Message', v: `*Hi ${t.c}, an update on your ${t.d}: ` }], button: 'Send text', send: () => note('Text sent to ' + t.c) })],
    ['Call the customer', '', () => sheet(CallSheet, { n: t.c, ph: (CUSTOMERS.find(x => x.n.startsWith(t.c)) || {}).ph || '07700 900199', after: () => note('Called ' + t.c) })],
    ['Take payment', t.paid ? 'Paid' : money(t.q), () => { if (t.paid) { say('This repair is already paid'); return; } if (!t.q) { say('Add a price first. Tap Send a quote.'); return; } S.till = { ...newTill(), step: 'pay', cart: [{ id: 'r' + t.id, ticket: t.id, nm: `Repair #${t.id} ${t.d}`, price: t.q, n: 1 }], who: t.c }; go('ra.checkout'); }],
    ['Print the ticket', '', () => say('Ticket sent to the printer')],
    ['Ask for a signature', '', () => sheet(SignSheet, { who: t.c, send: () => note('Signature saved') })],
    ['Hand it back to the customer', '', () => { if (!t.paid && t.q) { sheet(AskSheet, { t: 'Not paid yet', s: money(t.q) + ' is still to pay.', yes: 'Hand it back anyway', no: 'Go back', send: () => sheet(SignSheet, { who: t.c, t: 'Collected by', send: () => set('Completed') }) }); } else sheet(SignSheet, { who: t.c, t: 'Collected by', send: () => set('Completed') }); }],
  ];
  return <View><Good t={S.flash.tk} /><Cols><Card><Row><T b>Ticket #{t.id}</T><Pill t={t.s} tone={tone(t.s)} /></Row><H1 style={{ marginVertical: 4 }}>{t.d}</H1><Muted>{t.c} · {t.a || 'No technician yet'}</Muted><T style={{ marginVertical: 8 }}>{t.f}</T><Row><Muted>{t.paid ? 'Paid' : 'Price'}</Muted><T b>{t.q ? money(t.q) : 'No quote yet'}</T></Row></Card>
    <Card><H2>Change status</H2><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{STATUS.filter(s => s !== t.s && s !== 'Completed').map(s => <Btn key={s} small t={s} kind={s === 'Ready' ? 'main' : s === 'Cancelled' ? 'danger' : 'soft'} on={act(() => (s === 'Cancelled' ? sheet(AskSheet, { t: 'Cancel this repair?', s: `#${t.id} · ${t.d}`, yes: 'Yes, cancel it', send: () => set(s) }) : set(s)))} />)}</View></Card>
    <Card><H2>Do more</H2>{more.map((m, i) => <Li key={m[0]} first={!i} n={m[0]} s={m[1]} on={act(m[2])} />)}</Card>
    <Card><H2>History</H2>{t.ev.map((e, i) => <Line key={i} first={!i}><View><T b>{e[0]}</T><Muted>{e[1]} · {e[2]}</Muted></View></Line>)}</Card></Cols></View>;
}

export function Calc() {
  const [v, set] = useState({ p: '38.50', l: '25', m: '40' }), t = (+v.p + +v.l) * (1 + v.m / 100), ok = Number.isFinite(t);
  return <Cols><Card>{[['Part cost £', 'p'], ['Work £', 'l'], ['Add on top %', 'm']].map(([l, k]) => <Input key={k} label={l} number value={v[k]} onChangeText={x => set({ ...v, [k]: x })} />)}<Btn t="Send as a quote" kind="soft" on={act(() => go('ra.repair_quotes.index'))} /></Card>
    <Card><H2>Charge the customer</H2><T b="800" size={32}>{ok ? '£' + t.toFixed(2) : '£ …'}</T><Muted>{ok ? `Before VAT. You keep £${(t - v.p).toFixed(2)} after the part.` : 'Type numbers only.'}</Muted></Card></Cols>;
}

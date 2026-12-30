import React, { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import { Btn, C, Card, Chips, Fact, Grow, H2, Ic, Input, Mut, Note, Page, Row, SheetHead, Stat, T, Two, Wait, useGet, useGo } from './kit';
import { addDays, count, say, today } from './sums';

export const QUICK = [['New sale', 'cart', 'sale'], ['Bulk return', 'ret', 'return', 'customer'], ['Trade-in', 'swap', 'tradein'], ['New repair', 'tool', 'repairnew'], ['Receive payment', 'coin', 'pay', { way: 'in' }]];
const needs = { return: 'returns', pay: 'accounts' };

function Sales({ over, title }) {
  const [on, setOn] = useState(over.length - 1), most = Math.max(1, ...over.map(x => x[1])), now = over[Math.min(on, over.length - 1)];
  return <Card><H2 style={{ marginBottom: 0 }}>{title}</H2><Mut style={{ marginBottom: 10 }}>{now[0]}: {say(now[1])}, {count(now[2], 'sale')}</Mut>
    <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 6, height: 130, borderBottomWidth: 1, borderColor: C.edge }}>{over.map((x, i) => <Pressable key={x[0] + i} accessibilityRole="button" accessibilityLabel={`${x[0]}: ${say(x[1])}, ${count(x[2], 'sale')}`} accessibilityState={{ selected: i === on }} onPress={() => setOn(i)} style={{ flex: 1, height: 130, justifyContent: 'flex-end' }}><View style={{ height: x[1] ? Math.max(4, Math.round((x[1] / most) * 122)) : 2, backgroundColor: i === on ? C.acc : '#8fc3b9', borderTopLeftRadius: 4, borderTopRightRadius: 4 }} /></Pressable>)}</View>
    <View style={{ flexDirection: 'row', gap: 6, marginTop: 5 }}>{over.map((x, i) => <Grow key={i}><Mut size={12} style={{ textAlign: 'center' }} numberOfLines={1}>{x[0].slice(0, 3)}</Mut></Grow>)}</View></Card>;
}

export function Home() {
  const go = useGo(), t = today(), [from, setFrom] = useState(6), x = useGet('home', { from: addDays(t, -from), to: t }, go.tick), money = useGet('day', null, go.tick), d = x.d;
  const quick = QUICK.filter(q => !needs[q[2]] || go.may[needs[q[2]]]);
  const top = <><Card><H2>Quick links</H2><View style={{ flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -4 }}>{quick.map(([w, i, p, a]) => <View key={w} style={{ width: '33.333%', padding: 4 }}><Pressable accessibilityRole="button" accessibilityLabel={w} onPress={() => go.to(p, a)} style={({ pressed }) => ({ backgroundColor: C.soft, borderRadius: 14, minHeight: 84, alignItems: 'center', justifyContent: 'center', gap: 6, padding: 6, opacity: pressed ? 0.7 : 1 })}><Ic n={i} size={25} color={C.acc} /><T b size={13} color={C.acc} style={{ textAlign: 'center' }}>{w}</T></Pressable></View>)}</View></Card></>;
  if (!d) return <Page>{top}<Wait x={x} /></Page>;
  const last = d.over[d.over.length - 1] || ['', 0, 0], all = d.over.reduce((s, o) => s + o[1], 0), n = d.over.reduce((s, o) => s + o[2], 0), place = d.place || {}, most = Math.max(1, ...d.top.map(o => o.n));
  const took = money.d ? Object.values(money.d.rows) : null, at = took && money.d.branches.length > 1 ? (money.d.branches.find(b => b.id === money.d.branch) || {}).name : null;
  return <Page>
    {go.onEva ? <Pressable accessibilityRole="button" accessibilityLabel="Ask Eva" onPress={go.onEva} style={{ backgroundColor: C.eva, borderRadius: 16, padding: 14, marginBottom: 12, flexDirection: 'row', gap: 12, alignItems: 'center' }}><Ic n="mic" size={26} color={C.yel} /><Grow><T b size={16} color="#fff">Ask Eva</T><T size={13} color="#c9d6ea">Stock, prices, or who owes you money.</T></Grow></Pressable> : null}
    {top}
    <Two style={{ marginBottom: 12 }}><Stat l="Today" v={say(last[1])} h={count(last[2], 'sale')} on={() => go.to('sales')} /><Stat l={`${from + 1} days`} v={say(all)} h={count(n, 'sale')} on={() => setFrom(from === 6 ? 29 : 6)} /></Two>
    {d.over.length > 1 ? <Sales key={from} over={d.over} title="Sales" /> : null}
    <Card><H2>Top sellers</H2>{d.top.slice(0, 5).map(o => <View key={o.name} style={{ marginBottom: 9 }}><View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 8 }}><T b="600" style={{ flexShrink: 1 }}>{o.name}</T><T b>{o.n}</T></View><View style={{ height: 8, borderRadius: 4, backgroundColor: '#e3eeeb', marginTop: 4 }}><View style={{ height: 8, borderRadius: 4, width: `${(o.n / most) * 100}%`, backgroundColor: C.acc }} /></View></View>)}{d.top.length ? null : <Mut>Nothing sold in these days.</Mut>}</Card>
    <Card><H2>Shop repairs today</H2><View style={{ flexDirection: 'row', flexWrap: 'wrap', margin: -4 }}>{d.repairs.map(([w, v]) => <View key={w} style={{ width: '50%', padding: 4 }}><Stat l={w} v={v} on={() => go.to('repairs')} /></View>)}</View></Card>
    {took ? <Two style={{ marginBottom: 12 }}><Stat l="Payments taken today" v={say(took.reduce((s, r) => s + r[0] + r[1], 0))} h={at} on={() => go.to('day')} /><Stat l="Refunds paid today" v={say(took.reduce((s, r) => s + r[2], 0))} h={at} on={() => go.to('day')} /></Two> : null}
    <Card list><H2 style={{ marginTop: 11, marginBottom: 0 }}>Phones, step by step</H2>{STEPS.map(([k, w], i) => <Row key={k} first={!i} n={w} right={<T b size={18}>{place[k] || 0}</T>} on={() => go.root('stock', k)} />)}</Card>
    <Two><Stat l="Accessories in stock" v={d.other} on={() => go.open('/pos/inventory')} /><Stat l="Returned in these days" v={d.returned} on={() => go.open('/pos/phones/returns?kind=customer')} /></Two>
  </Page>;
}
export const STEPS = [['unprocessed', 'Unprocessed'], ['technician', 'Repair'], ['qc', 'QC'], ['in_stock', 'Stock']];

// The shop's own menu, the same sections in the same order as on the web.
const MARK = { home: 'grid', stock: 'box', costs: 'tag', trade: 'sheet', alert: 'low', accounts: 'coin', places: 'pin', items: 'sheet', buying: 'truck', sales: 'cart', repairs: 'tool', moves: 'move', people: 'team', more: 'gear' };
export function Menu() {
  const go = useGo(), [q, setQ] = useState(''), [open, setOpen] = useState(null), w = q.trim().toLowerCase();
  const got = w ? go.setup.trade.menu.map(g => ({ ...g, items: g.items.filter(i => i.to && (i.words + ' ' + g.title).toLowerCase().includes(w)) })).filter(g => g.items.length) : go.setup.trade.menu;
  return <Page><Input value={q} set={setQ} placeholder="Search the menu" />
    {got.map(g => { const on = !!w || open === g.key; return <Card key={g.key} list><Pressable accessibilityRole="button" accessibilityLabel={g.title} accessibilityState={{ expanded: on }} aria-expanded={on} onPress={() => setOpen(on ? null : g.key)} style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 50 }}><Ic n={MARK[g.key]} color={C.acc} /><T b size={16} style={{ flex: 1 }}>{g.title}</T><View style={{ transform: [{ rotate: on ? '180deg' : '0deg' }] }}><Ic n="down" size={16} color={C.mut} w={2.4} /></View></Pressable>
      {on ? g.items.map((i, n) => (i.head ? <Mut key={n} b style={{ paddingTop: 12, paddingBottom: 2 }}>{i.head}</Mut> : <Row key={n} n={i.words} on={() => go.open(i.to, i.words)} />)) : null}</Card>; })}
    {got.length ? null : <Mut style={{ marginBottom: 12 }}>Nothing in the menu has that name.</Mut>}
    <Card list>{go.pages.map(([k, t], i) => <Row key={k} first={!i} n={t} on={() => go.to(k)} />)}</Card></Page>;
}

export function Alerts() {
  const go = useGo(), r = useGet('repairs', { show: 'pending' }), o = useGet(go.may.accounts ? 'accounts' : null, { show: 'owe_us' }), v = useGet('deliveries', { state: 'open' });
  const rows = [r.d && r.d.rows.filter(x => /ready/i.test(x.status)).length && [count(r.d.rows.filter(x => /ready/i.test(x.status)).length, 'repair') + ' ready to hand over', 'repairs'], v.d && v.d.count && [`${v.d.count} open ${v.d.count === 1 ? 'delivery' : 'deliveries'}`, 'deliveries'], o.d && o.d.owed && ['Customers owe you ' + say(o.d.owed), 'owing']].filter(Boolean);
  return <View><SheetHead t="Alerts" />{r.d || r.err ? rows.length ? rows.map(([t, p], i) => <Row key={t} first={!i} n={t} on={() => go.to(p)} />) : <Mut>Nothing is waiting.</Mut> : <Mut>Loading…</Mut>}</View>;
}

export function Settings() {
  const go = useGo(), b = go.ctx.branches.find(x => x.id === go.ctx.active_branch_id);
  return <Page><Card><Fact first l="Signed in as" v={go.setup.person.name} />{b ? <Fact l="Branch" v={b.name} /> : null}</Card><Card list>{go.pages.map(([k, t], i) => <Row key={k} first={!i} n={t} on={() => go.to(k)} />)}{go.setup.trade.menu.flatMap(g => g.items).filter(i => ['/pos/phones/settings', '/pos/accounts/wording'].includes(i.to)).map(i => <Row key={i.to} n={i.words} on={() => go.open(i.to)} />)}</Card><Note tone="i" t="Labels print from the shop's computer, not from a phone." /></Page>;
}

// One finished sale.
export function Done({ a }) {
  const go = useGo(), x = useGet('sales', { 'f[id]': a.id }), s = x.d && x.d.rows.find(r => r.id === a.id), web = '/pos/sales/' + a.id + '?web=1';
  return <Page><Card style={{ alignItems: 'center', paddingVertical: 20 }}>{a.fresh ? <View style={{ width: 58, height: 58, borderRadius: 29, backgroundColor: C.okB, alignItems: 'center', justifyContent: 'center', marginBottom: 10 }}><Ic n="tick" size={32} color={C.ok} w={3} /></View> : null}<T b size={20}>{a.fresh ? 'Sale saved' : 'Sale ' + a.id}</T>{s ? <><T b size={30}>{say(s.total)}</T><Mut>{[a.fresh ? 'Sale ' + a.id : null, s.company || 'Walk-in', count(Number(s.items), 'item')].filter(Boolean).join(' · ')}</Mut></> : null}</Card>
    {s ? <Card><Fact first l="Paid by" v={s.pay} /><Fact l="Left to pay" v={say(s.due)} />{s.discount ? <Fact l="Discount" v={say(s.discount)} /> : null}<Fact l="Sale type" v={s.type || 'Shop'} /><Fact l="Sold by" v={s.person || ''} />{s.note ? <Fact l="Note" v={s.note} /> : null}</Card> : <Wait x={x} />}
    <Two style={{ marginBottom: 10 }}><Btn t="Receipt" kind="soft" on={() => go.open(web, 'Sale ' + a.id)} /><Btn t="A4 invoice" kind="soft" on={() => go.open(`/pos/accounts/sales/${a.id}/pdf`, 'Invoice')} /></Two>
    <Two style={{ marginBottom: 10 }}><Btn t="Email" kind="soft" on={() => go.sheet(Email, { id: a.id, to: (s && s.email) || '', es: !!s && s.language === 'es' })} /><Btn t="WhatsApp" kind="soft" on={() => go.sheet(WhatsApp, { id: a.id, phone: (s && s.phone) || '' })} /></Two>
    <Mut style={{ marginBottom: 12 }}>Receipt lists every phone. Email sends the invoice, the Excel file with the IMEIs, or both.</Mut>
    {a.fresh ? <Btn t="Start another sale" on={() => go.swap('sale')} /> : go.may.returns ? <Btn t="Return phones" kind="light" on={() => go.to('return', 'customer')} /> : null}</Page>;
}
// The same words the web's box starts with.
function Email({ id, to, es }) {
  const go = useGo(), [n, setN] = useState(to), [f, setF] = useState('pdf'), [err, setErr] = useState(null), [key] = useState(go.key);
  const [w, setW] = useState((es ? `Hola:\n\nLe enviamos su factura #${id}.\n\nGracias,\n` : `Hello,\n\nHere is your invoice #${id}.\n\nThank you,\n`) + go.ctx.shop.name);
  const send = async () => { setErr(null); try { const j = await go.send('email/' + id, { to: n.trim(), words: w, files: f, request_key: key }, { quiet: true }); go.shut(); go.say(j.message || 'Invoice emailed.'); } catch (e) { setErr(e.message); } };
  return <View><SheetHead t="Send by email" s={'Invoice for sale ' + id} /><Note tone="b" t={err} /><Input label="Email to" value={n} set={setN} inputMode="email" autoCapitalize="none" /><Chips list={[['pdf', 'PDF invoice'], ['excel', 'Excel with IMEIs'], ['both', 'Both']]} on={f} pick={setF} /><Input label="Message" value={w} set={setW} long /><Btn t="Send email" busy={go.busy} off={!n.trim() || !w.trim()} on={send} /></View>;
}
function WhatsApp({ id, phone }) {
  const go = useGo(), [n, setN] = useState(phone), [err, setErr] = useState(null), [key] = useState(go.key);
  const send = async () => { setErr(null); try { const j = await go.send('whatsapp/' + id, { phone: n, request_key: key }); go.shut(); if (j.open) Linking.openURL(j.open).catch(() => go.say('WhatsApp did not open on this phone.')); } catch (e) { setErr(e.message); } };
  return <View><SheetHead t="Send by WhatsApp" s="WhatsApp opens with the invoice link typed in. You press send there." /><Note tone="b" t={err} /><Input label="Mobile number" value={n} set={setN} inputMode="tel" /><Btn t="Open WhatsApp" busy={go.busy} off={!n.trim()} on={send} /></View>;
}

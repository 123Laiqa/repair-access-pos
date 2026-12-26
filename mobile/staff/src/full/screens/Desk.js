import React, { useState } from 'react';
import { View } from 'react-native';
import { S, act, go, inShop, openPrices, redraw, replace, say, sheet, shut, useShop } from '../shop';
import { DESK, LISTS, ORDER_ST, TICKET_ST, listName } from '../desk.data';
import { AskSheet, CallSheet, FormSheet, Head } from '../sheets';
import { Bar, Btn, Btns, Card, Chips, Choice, Cols, Fact, Full, H2, Input, Li, Muted, Pill, Search, Seg, Stack, Stat, Stats, T, c } from '../kit';

// Orders, approvals, app customers and tickets: the shop's own customer app and website, as in the old dashboard.
const TONE = { Pending: 'w', Processing: 'i', Shipped: 'i', Delivered: 'o', Cancelled: 'b', Paid: 'o', Failed: 'b', Accepted: 'o', Approved: 'o', Rejected: 'b', Expired: 'i', Suspended: 'b', Open: 'w', 'In progress': 'i', Resolved: 'o' };
const total = o => '£' + (o.items.reduce((t, x) => t + x[1] * x[2], 0) + o.fee).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const pieces = o => { const n = o.items.reduce((t, x) => t + x[1], 0); return n + (n === 1 ? ' item' : ' items'); };
export const waiting = { orders: () => DESK.orders.filter(o => o.st === 'Pending').length, verify: () => DESK.verify.filter(v => v.st === 'Pending').length, logins: () => DESK.logins.filter(v => v.st === 'Pending').length, tickets: () => DESK.tickets.filter(t => t.wait).length };
export const badge = page => (page === 'ra.spt.orders' ? waiting.orders() : page === 'ra.spt.business-verification' ? waiting.verify() + waiting.logins() : 0);
const Tag = ({ t }) => <View style={{ marginBottom: 12, flexDirection: 'row' }}><Pill t={t} tone={TONE[t]} /></View>;
const Lists = ({ v, pick }) => <Choice label="Price list" list={LISTS.slice(0, 3).map(l => l[1])} value={listName(v)} pick={n => pick(LISTS.find(l => l[1] === n)[0])} />;

const NEXT = { Pending: ['Processing', 'Start packing'], Processing: ['Shipped', 'Mark as shipped'], Shipped: ['Delivered', 'Mark as delivered'] };
function OrderSheet({ r }) {
  const set = act(st => { const go1 = () => { r.st = st; say(`${r.id} is now ${st.toLowerCase()}`); }; if (st === 'Cancelled' && r.st !== st) sheet(AskSheet, { t: 'Cancel this order?', s: `${r.id} · ${r.n}`, yes: 'Yes, cancel it', send: go1 }); else go1(); }), n = NEXT[r.st];
  return <View><Head t={r.id} s={r.n} /><Tag t={r.st} />{r.items.map(x => <Fact key={x[0]} l={`${x[1]} × ${x[0]}`} v={'£' + (x[1] * x[2]).toFixed(2)} />)}<Fact l={r.send} v={'£' + r.fee.toFixed(2)} /><Fact l="Total" v={total(r)} /><Fact l="Payment" v={r.pay === 'Paid' ? 'Paid, ' + r.how : r.pay === 'Failed' ? 'Failed, ' + r.how : 'Not paid yet'} /><Fact l="Ordered" v={r.when} />
    <Stack style={{ marginTop: 12, marginBottom: 12 }}>{n ? <Btn t={n[1]} on={() => set(n[0])} /> : null}<Btn t="Call the shop" kind="soft" on={act(() => sheet(CallSheet, { n: r.n }))} /></Stack><Choice label="Or change the status" list={ORDER_ST} value={r.st} pick={set} /></View>;
}
function VerifySheet({ r }) {
  const [list, setList] = useState(r.list || 'w'), who = () => DESK.people.find(p => p.mail === r.mail);
  const save = act(() => { const was = r.st, p = who(); r.st = 'Accepted'; r.list = list; if (p) Object.assign(p, { ver: 'Approved', list }); shut(); say(`${r.n} ${was === 'Pending' ? 'is approved, on' : 'now has'} ${listName(list)} prices`); });
  return <View><Head t={r.n} s={r.type} /><Tag t={r.st} /><Fact l="Owner" v={r.own} /><Fact l="Email" v={r.mail} /><Fact l="Phone" v={r.ph} /><Fact l="Address" v={r.ad} /><Fact l="Asked" v={r.when} /><View style={{ height: 10 }} /><Lists v={list} pick={setList} />
    <Stack><Btn t={r.st === 'Pending' ? 'Approve' : 'Save price list'} on={save} /><Btn t={'Call ' + r.own.split(' ')[0]} kind="soft" on={act(() => sheet(CallSheet, { n: r.own, ph: r.ph }))} /></Stack></View>;
}
const LoginSheet = ({ r }) => <View><Head t={r.n} s={r.mail} /><Tag t={r.st} /><Fact l="Signing in on" v={r.dev} /><Fact l="Asked" v={r.when} /><Fact l={r.st === 'Expired' ? 'Ran out' : 'Runs out'} v={r.exp} />{r.st === 'Pending' ? <><Muted style={{ marginVertical: 10 }}>If you approve it, this customer can always sign in on this device.</Muted><Stack><Btn t="Approve" on={act(() => { r.st = 'Approved'; shut(); say(`${r.n} can sign in on the ${r.dev}`); })} /><Btn t="Reject" kind="danger" on={act(() => sheet(AskSheet, { t: 'Reject this sign-in?', s: `${r.n}, ${r.dev}`, yes: 'Yes, reject', send: () => { r.st = 'Rejected'; say('Sign-in rejected'); } }))} /></Stack></> : null}</View>;
const state = p => (p.on ? p.ver : 'Suspended');
function PersonSheet({ r }) {
  const ask = DESK.verify.find(v => v.mail === r.mail && v.st === 'Pending'), orders = DESK.orders.filter(o => o.n === r.n);
  const discount = act(() => sheet(FormSheet, { t: 'Discount', s: r.n, fields: [{ l: 'Kind', v: 'Percent off^Pounds off^No discount' }, { l: 'How much', v: '#5' }], button: 'Save discount', send: v => { r.off = v[0][0] === 'N' || !+v[1] ? '' : v[0][1] === 'e' ? +v[1] + '% off' : '£' + +v[1] + ' off'; say(r.off ? `${r.n}: ${r.off}` : `${r.n}: no discount`); } }));
  const stop = act(() => (r.on ? sheet(AskSheet, { t: `Suspend ${r.n}?`, s: 'They cannot sign in or order until you reactivate them.', yes: 'Yes, suspend', send: () => { r.on = 0; say(r.n + ' is suspended'); } }) : (r.on = 1, say(r.n + ' is active again'))));
  return <View><Head t={r.n} s={r.mail} /><Tag t={state(r)} /><Fact l="Phone" v={r.ph} /><Fact l="Price list" v={r.list ? listName(r.list) : 'None yet'} /><Fact l="Discount" v={r.off || 'No discount'} /><Fact l="Orders" v={String(orders.length)} /><View style={{ height: 10 }} />
    {r.ver === 'Approved' ? <Lists v={r.list} pick={act(l => { r.list = l; say(`${r.n} now has ${listName(l)} prices`); })} /> : null}
    <Stack>{ask ? <Btn t="Check and approve" on={act(() => sheet(VerifySheet, { r: ask }))} /> : null}{orders.length ? <Btn t="See their orders" kind="soft" on={act(() => { go('ra.spt.orders'); S.dq = { orders: r.n }; S.df = {}; })} /> : null}<Btn t="Discount" kind="soft" on={discount} /><Btn t="Call" kind="soft" on={act(() => sheet(CallSheet, { n: r.n, ph: r.ph }))} /><Btn t={r.on ? 'Suspend' : 'Reactivate'} kind={r.on ? 'danger' : 'main'} on={stop} /></Stack></View>;
}
function TicketSheet({ r }) {
  const [x, setX] = useState('');
  const send = act(() => { if (!x.trim()) return say('Type your reply first'); r.talk.push(['you', x.trim()]); r.wait = 0; if (r.st === 'Open') r.st = 'In progress'; r.when = 'Just now'; setX(''); return say('Reply sent'); });
  return <View><Head t={r.subj} s={`${r.id} · ${r.n}`} />{r.talk.map(([w, t], i) => <View key={i} style={{ alignSelf: w === 'you' ? 'flex-end' : 'flex-start', maxWidth: '88%', backgroundColor: w === 'you' ? c.sky : '#f0f3f7', borderRadius: 14, padding: 11, marginBottom: 8 }}><T>{t}</T><Muted>{w === 'you' ? 'You' : r.n}</Muted></View>)}<Input label="Your reply" long value={x} onChangeText={setX} /><Btn t="Send reply" on={send} style={{ marginBottom: 14 }} /><Choice label="Status" list={TICKET_ST} value={r.st} pick={act(v => { r.st = v; if (/Res|Clo/.test(v)) r.wait = 0; say(`${r.id} is ${v.toLowerCase()}`); })} /></View>;
}

const KIND = {
  orders: { st: ORDER_ST, of: r => r.st, ph: 'Order number or customer', Open: OrderSheet, n: r => `${r.id} · ${r.n}`, s: r => `${total(r)} · ${pieces(r)} · ${r.pay === 'Paid' ? 'paid' : r.pay === 'Failed' ? 'payment failed' : 'not paid'}\n${r.when}` },
  verify: { st: ['Pending', 'Accepted'], of: r => r.st, ph: 'Shop, owner, email or phone', Open: VerifySheet, n: r => r.n, s: r => `${r.type} · asked ${r.when}${r.list ? ' · ' + listName(r.list) : ''}` },
  logins: { st: ['Pending', 'Approved', 'Rejected', 'Expired'], of: r => r.st, ph: 'Customer or email', Open: LoginSheet, n: r => r.n, s: r => `${r.dev} · asked ${r.when}` },
  people: { st: ['Approved', 'Pending', 'Not submitted', 'Suspended', 'With discount'], of: state, ph: 'Name, email or phone', Open: PersonSheet, n: r => r.n, s: r => (r.list ? listName(r.list) + ' prices' : 'No price list yet') + (r.off ? ' · ' + r.off : '') },
  tickets: { st: TICKET_ST, of: r => r.st, ph: 'Ticket, customer or subject', Open: TicketSheet, n: r => r.subj, s: r => `${r.id} · ${r.n} · ${r.when}` },
};
const Line = ({ k, r, first }) => { const D = KIND[k]; return <Li first={first} n={D.n(r)} s={D.s(r)} right={<Pill t={r.wait ? 'Needs a reply' : D.of(r)} tone={r.wait ? 'w' : TONE[D.of(r)]} />} on={act(() => sheet(D.Open, { r }))} />; };
export function Desk({ a: k }) {
  useShop();
  const D = KIND[k], all = DESK[k], f = (S.df || {})[k] || 'All', q = (S.dq || {})[k] || '', is = (r, st) => st === 'All' || (st === 'With discount' ? !!r.off : D.of(r) === st);
  const label = st => (st === 'All' ? 'All' : `${st} ${all.filter(r => is(r, st)).length}`), pay = (k === 'orders' && S.dpay) || 'All payments';
  const L = all.filter(r => is(r, f) && JSON.stringify([r.id, r.n, r.own, r.mail, r.ph, r.subj]).toLowerCase().includes(q.trim().toLowerCase()) && (pay === 'All payments' || (pay === 'Paid' ? r.pay === 'Paid' : r.pay !== 'Paid')));
  const seg = /verify|logins/.test(k), name = (t, n) => (n ? `${t} (${n})` : t);
  return <View>{seg ? <Seg list={[['ra.spt.business-verification', name('New shops', waiting.verify())], ['ra.spt.device-logins', name('New devices', waiting.logins())]]} on={k === 'verify' ? 'ra.spt.business-verification' : 'ra.spt.device-logins'} pick={act(p => replace(p))} /> : null}
    <Search value={q} set={act(v => { S.dq = { ...S.dq, [k]: v }; })} ph={D.ph} /><Chips list={['All', ...D.st].map(label)} on={label(f)} pick={act(x => { S.df = { ...S.df, [k]: x.replace(/ \d+$/, '') }; })} />
    {k === 'orders' ? <Seg list={['All payments', 'Paid', 'Not paid'].map(x => [x, x])} on={pay} pick={act(x => { S.dpay = x; })} /> : null}
    <Card><Cols>{L.map((r, i) => <Line key={(r.id || r.n) + i} k={k} r={r} first={!i} />)}</Cols>{L.length ? null : <Muted>Nothing here.</Muted>}</Card></View>;
}

// ---- the dashboard's parts on Home ------------------------------------------------------
const Short = ({ t, k, page, rows, all, none }) => <Card><H2>{t}</H2>{rows.slice(0, 3).map((r, i) => <Line key={(r.id || r.n) + i} k={k} r={r} first={!i} />)}{rows.length ? null : <Muted>{none}</Muted>}<Btn small kind="light" t={all} style={{ marginTop: 8 }} on={act(() => go(page))} /></Card>;
export const Needs = () => <Stats>{[['New orders', waiting.orders(), 'to pack', 'ra.spt.orders'], ['New shops', waiting.verify(), 'to approve', 'ra.spt.business-verification'], ['New devices', waiting.logins(), 'to let in', 'ra.spt.device-logins'], ['Support tickets', waiting.tickets(), 'need a reply', 'ra.spt.support-tickets']].map(([l, n, h, p]) => <Stat key={l} l={l} v={String(n)} h={h} on={act(() => go(p))} />)}</Stats>;
export const NewOrders = () => <Short t="New orders" k="orders" page="ra.spt.orders" all="All orders" rows={DESK.orders.filter(o => o.st === 'Pending')} none="No new orders." />;
export const ToApprove = () => <Short t="Waiting for your approval" k="verify" page="ra.spt.business-verification" all="All approvals" rows={DESK.verify.filter(v => v.st === 'Pending')} none="Nobody is waiting." />;
export const PriceNews = () => <Card><H2>Price updates</H2>{DESK.changes.slice(0, 3).map((x, i) => <Li key={x.n + i} first={!i} n={x.n} s={`${x.s} · ${x.when}`} right={<T b size={13.5}>{x.was} → {x.now}</T>} on={act(() => openPrices(/case|glass$/.test(x.n) && !/Back/.test(x.n) && inShop('ra.grid.accessories') ? 'acc' : inShop('ra.grid.parts') ? 'parts' : 'acc'))} />)}</Card>;
export function Figures() {
  useShop();
  const p = S.dper || 'Month', [rev, up, users, sold, orders, bars] = DESK.figures[p];
  return <Cols><Full><Seg list={['Week', 'Month', 'Year'].map(x => [x, 'This ' + x.toLowerCase()])} on={p} pick={act(x => { S.dper = x; })} /></Full><Full><Stats><Stat l="Revenue" v={S.money ? rev : '£ •••'} h={S.money ? up + ', tap to hide' : 'Tap to show'} on={act(() => { S.money = !S.money; })} /><Stat l="Orders" v={orders} /><Stat l="Products sold" v={sold} /><Stat l="New customers" v={users} /></Stats></Full>
    <Card><H2>Sales</H2>{bars.map(b => <Bar key={b[0]} l={b[0]} p={b[1]} s={S.money ? b[2] : ''} />)}</Card><Card><H2>Best sellers</H2>{DESK.best.map(b => <Bar key={b[0]} l={b[0]} p={b[1]} s={b[2]} />)}</Card></Cols>;
}
export const DashPage = () => <View><Figures /><NewOrders /></View>;
// A price was changed on one of the shop's lists.
export const priceChanged = (n, s, was, now) => { DESK.changes.unshift({ n, s, was, now, when: 'Just now' }); };

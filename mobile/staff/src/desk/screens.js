import React, { createContext, useContext, useEffect, useRef, useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import * as api from '../api';
import { view } from '../full/colours';
import { Bad, Bar, Btn, Card, Chips, Choice, Cols, Fact, Full, Grow, H1, H2, IconBtn, Input, Li, Line, Muted, Pill, Search, Seg, Stack, Stat, Stats, T, Table, Tiles, c } from '../full/kit';

// The dashboard's pages, on real records. What each step does, and which steps ask first, is decided by the POS (RaMobileDeskController).
export const Go = createContext(null);
const useGo = () => useContext(Go);
const pounds = v => (v == null ? '' : '£' + Number(v).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
const TONE = { Pending: 'w', Processing: 'i', Shipped: 'i', Delivered: 'o', Cancelled: 'b', Paid: 'o', Failed: 'b', Accepted: 'o', Approved: 'o', Rejected: 'b', Expired: 'i', Suspended: 'b', Open: 'w', 'In progress': 'i', Resolved: 'o' };
const isWaiting = r => r.st === 'Pending';
export const waiting = { orders: d => d.orders.filter(isWaiting).length, verify: d => d.verify.filter(isWaiting).length, logins: d => d.logins.filter(isWaiting).length, tickets: d => d.tickets.filter(t => t.wait).length };
const listName = (d, id) => (d.lists.find(l => l.id === id) || { n: '' }).n;

function Head({ t, s }) { const go = useGo(); return <View style={{ flexDirection: 'row', gap: 10, marginBottom: 12, alignItems: 'flex-start' }}><View style={{ flex: 1 }}><T b="800" size={20} accessibilityRole="header">{t}</T>{s ? <Muted style={{ marginTop: 3 }}>{s}</Muted> : null}</View><IconBtn icon="x" label="Close" on={go.shut} /></View>; }
const Tag = ({ t }) => <View style={{ marginBottom: 12, flexDirection: 'row' }}><Pill t={t} tone={TONE[t]} /></View>;
const Facts = ({ list }) => list.filter(x => x[1]).map(([l, v]) => <Fact key={l} l={l} v={v} />);
function Ask({ t, s, yes, no = 'Go back', kind = 'danger', send }) { const go = useGo(); return <View><Head t={t} s={s} /><Stack><Btn t={yes} kind={kind} off={go.busy} on={send} /><Btn t={no} kind="light" on={go.shut} /></Stack></View>; }
// Only a full number can be called; the POS may show it partly hidden.
const Call = ({ n, ph }) => { const go = useGo(); return ph && ph.replace(/\D/g, '').length >= 10 ? <Btn t={'Call ' + n} kind="soft" on={() => Linking.openURL('tel:' + ph.replace(/[^\d+]/g, '')).catch(() => go.say('This phone cannot make the call'))} /> : null; };

const NEXT = { Pending: ['processing', 'Start packing'], Processing: ['Shipped', 'Mark as shipped'], Shipped: ['Delivered', 'Mark as delivered'] };
const ORDER = [['pending', 'Pending'], ['processing', 'Processing'], ['Shipped', 'Shipped'], ['Delivered', 'Delivered'], ['cancelled', 'Cancelled']], TICKET = [['open', 'Open'], ['in_progress', 'In progress'], ['resolved', 'Resolved'], ['closed', 'Closed']];
const keyOf = (list, name) => list.find(x => x[1] === name)[0];
function OrderSheet({ r }) {
  const go = useGo(), n = NEXT[r.st];
  const set = key => { const name = ORDER.find(x => x[0] === key)[1], send = body => go.send('order-status', r.key, { status: key, ...body }, `${r.id} is now ${name.toLowerCase()}`); if (name === r.st) return; if (key === 'cancelled') go.sheet(Ask, { t: 'Cancel this order?', s: `${r.id} · ${r.n}`, yes: 'Yes, cancel it', no: 'Keep it', send: () => send({ confirm: true }) }); else send(); };
  return <View><Head t={r.id} s={r.n} /><Tag t={r.st} />{r.items.map((x, i) => <Fact key={i} l={`${x.q} × ${x.n}`} v={x.p == null ? '' : pounds(x.q * x.p)} />)}
    <Facts list={[[r.rest < 0 ? 'Discount' : 'Delivery', r.rest ? pounds(r.rest) : ''], ['Total', pounds(r.total)], ['Payment', r.pay === 'Paid' ? 'Paid' + (r.how ? ', ' + r.how : '') : r.pay === 'Failed' ? 'Failed' : 'Not paid yet'], ['Ordered', r.when]]} />
    {go.setup.desk.changes ? <><Stack style={{ marginVertical: 12 }}>{n ? <Btn t={n[1]} off={go.busy} on={() => set(n[0])} /> : null}</Stack><Choice label="Or change the status" list={ORDER.map(x => x[1])} value={r.st} pick={v => set(keyOf(ORDER, v))} /></> : null}</View>;
}
function VerifySheet({ r }) {
  const go = useGo(), d = go.desk, [list, setList] = useState(r.list), [err, setErr] = useState(null), first = r.own.split(' ')[0];
  const save = () => (list ? go.send('verify-approve', r.id, { price_list_id: list }, `${r.n} ${r.st === 'Pending' ? 'is approved, on' : 'now has'} ${listName(d, list)} prices`) : setErr('Choose a price list first.'));
  return <View><Head t={r.n} s={r.type} /><Tag t={r.st} /><Facts list={[['Owner', r.own], ['Email', r.mail], ['Phone', r.ph], ['Address', r.ad], ['Asked', r.when]]} /><View style={{ height: 10 }} />
    {go.setup.desk.changes ? <Choice label="Price list" list={d.lists.map(l => l.n)} value={list ? listName(d, list) : 'Choose a price list'} pick={n => { setErr(null); setList(d.lists.find(l => l.n === n).id); }} /> : <Fact l="Price list" v={listName(d, r.list) || 'None yet'} />}<Bad t={err} />
    <Stack>{go.setup.desk.changes ? <Btn t={r.st === 'Pending' ? 'Approve' : 'Save price list'} off={go.busy} on={save} /> : null}<Call n={first} ph={r.ph} /></Stack></View>;
}
function LoginSheet({ r }) {
  const go = useGo();
  return <View><Head t={r.n} s={r.mail} /><Tag t={r.st} /><Facts list={[['Signing in on', r.dev], ['Asked', r.when], [r.st === 'Expired' ? 'Ran out' : 'Runs out', r.exp]]} />{r.st === 'Pending' && go.setup.desk.changes ? <><Muted style={{ marginVertical: 10 }}>If you approve it, this customer can always sign in on this device.</Muted>
    <Stack><Btn t="Approve" off={go.busy} on={() => go.send('device-approve', r.id, {}, `${r.n} can sign in on the new device`)} /><Btn t="Reject" kind="danger" on={() => go.sheet(Ask, { t: 'Reject this sign-in?', s: `${r.n}, ${r.dev}`, yes: 'Yes, reject', send: () => go.send('device-reject', r.id, { confirm: true }, 'Sign-in rejected') })} /></Stack></> : null}</View>;
}
const state = p => (p.on ? p.ver : 'Suspended');
function Discount({ r }) {
  const go = useGo(), KIND = [['percentage', 'Percent off'], ['fixed', 'Pounds off'], ['none', 'No discount']], [kind, setKind] = useState('percentage'), [v, setV] = useState(''), [err, setErr] = useState(null);
  const save = () => { if (kind !== 'none' && !(+v > 0)) return setErr('Type how much.'); if (kind === 'percentage' && +v > 100) return setErr('It cannot be more than 100%.'); return go.send('customer-discount', r.id, { type: kind, value: kind === 'none' ? '0' : v.trim() }, `${r.n}: discount saved`); };
  return <View><Head t="Discount" s={r.n} /><Choice label="Kind" list={KIND.map(k => k[1])} value={KIND.find(k => k[0] === kind)[1]} pick={n => { setErr(null); setKind(keyOf(KIND, n)); }} />{kind === 'none' ? null : <Input label="How much" number value={v} onChangeText={x => { setErr(null); setV(x); }} />}<Bad t={err} /><Btn t="Save discount" off={go.busy} on={save} /></View>;
}
function PersonSheet({ r }) {
  const go = useGo(), ask = go.desk.verify.find(v => isWaiting(v) && v.mail === r.mail && v.ph === r.ph), can = go.setup.desk.changes;
  const active = on => go.send('customer-status', r.id, { active: on, confirm: true }, r.n + (on ? ' is active again' : ' is suspended'));
  return <View><Head t={r.n} s={r.mail} /><Tag t={state(r)} /><Facts list={[['Phone', r.ph], ['Price list', r.list || 'None yet'], ['Discount', r.off || 'No discount']]} /><View style={{ height: 10 }} />
    <Stack>{ask ? <Btn t="Check and approve" on={() => go.sheet(VerifySheet, { r: ask })} /> : null}<Btn t="See their orders" kind="soft" on={() => go.to('orders', r.n)} />{can ? <Btn t="Discount" kind="soft" on={() => go.sheet(Discount, { r })} /> : null}<Call n={r.n} ph={r.ph} />
      {can ? r.on ? <Btn t="Suspend" kind="danger" on={() => go.sheet(Ask, { t: `Suspend ${r.n}?`, s: 'They cannot sign in or order until you reactivate them.', yes: 'Yes, suspend', send: () => active(false) })} /> : <Btn t="Reactivate" off={go.busy} on={() => active(true)} /> : null}</Stack></View>;
}
function TicketSheet({ r }) {
  const go = useGo(), [d, setD] = useState(null), [err, setErr] = useState(null), [x, setX] = useState('');
  const load = () => api.deskTicket(r.key).then(setD, e => { go.fail(e); setErr(e.message); });
  useEffect(() => { load(); }, []);
  const send = async () => { if (!x.trim()) return setErr('Type your reply first.'); setErr(null); if (await go.send('ticket-reply', r.key, { body: x.trim() }, 'Reply sent', { keep: true })) { setX(''); load(); } return null; };
  return <View><Head t={r.subj} s={`${r.id} · ${r.n}`} />{d ? d.talk.map(([w, t, at], i) => <View key={i} style={{ alignSelf: w === 'you' ? 'flex-end' : 'flex-start', maxWidth: '88%', backgroundColor: w === 'you' ? c.sky : '#f0f3f7', borderRadius: 14, padding: 11, marginBottom: 8 }}><T>{t}</T><Muted>{[w === 'you' ? 'You' : r.n, at].filter(Boolean).join(' · ')}</Muted></View>) : err ? null : <Muted>Loading…</Muted>}<Bad t={err} />
    {go.setup.desk.changes && d ? <><Input label="Your reply" long value={x} onChangeText={setX} /><Btn t="Send reply" off={go.busy} on={send} style={{ marginBottom: 14 }} /><Choice label="Status" list={TICKET.map(s => s[1])} value={d.st} pick={v => go.send('ticket-status', r.key, { status: keyOf(TICKET, v) }, `${r.id} is ${v.toLowerCase()}`)} /></> : null}</View>;
}

const pieces = o => { const n = o.items.reduce((t, x) => t + x.q, 0); return n + (n === 1 ? ' item' : ' items'); };
const KIND = {
  orders: { st: ORDER.map(x => x[1]), of: r => r.st, ph: 'Order number or customer', Open: OrderSheet, n: r => `${r.id} · ${r.n}`, s: r => `${[pounds(r.total), pieces(r), r.pay === 'Paid' ? 'paid' : r.pay === 'Failed' ? 'payment failed' : 'not paid'].filter(Boolean).join(' · ')}\n${r.when}` },
  verify: { st: ['Pending', 'Accepted'], of: r => r.st, ph: 'Shop or owner', Open: VerifySheet, n: r => r.n, s: (r, d) => [r.type, 'asked ' + r.when, listName(d, r.list)].filter(Boolean).join(' · ') },
  logins: { st: ['Pending', 'Approved', 'Rejected', 'Expired'], of: r => r.st, ph: 'Customer', Open: LoginSheet, n: r => r.n, s: r => `${r.dev} · asked ${r.when}` },
  people: { st: ['Approved', 'Pending', 'Not submitted', 'Suspended'], of: state, ph: 'Name, email or phone', Open: PersonSheet, n: r => r.n, s: r => (r.list ? r.list + ' prices' : 'No price list yet') + (r.off ? ' · ' + r.off : '') },
  tickets: { st: TICKET.map(x => x[1]), of: r => r.st, ph: 'Ticket, customer or subject', Open: TicketSheet, n: r => r.subj, s: r => `${r.id} · ${r.n} · ${r.when}` },
};
function Rows({ k, rows, none = 'Nothing here.' }) { const go = useGo(), D = KIND[k]; return <>{rows.map((r, i) => <Li key={r.key || r.id || i} first={!i} n={D.n(r)} s={D.s(r, go.desk)} right={<Pill t={r.wait ? 'Needs a reply' : D.of(r)} tone={r.wait ? 'w' : TONE[D.of(r)]} />} on={() => go.sheet(D.Open, { r })} />)}{rows.length ? null : <Muted>{none}</Muted>}</>; }

// Search and pages from the POS, waiting until the typing stops. An answer to an older question is thrown away.
function usePaged(get, deps) {
  const go = useGo(), [d, setD] = useState(null), [err, setErr] = useState(null), [n, setN] = useState(1), turn = useRef(0);
  const ask = (page, more) => { const me = ++turn.current; setErr(null); return get(page).then(x => { if (me === turn.current) { setN(page); setD(o => (more && o ? { ...x, [more]: [...o[more], ...x[more]] } : x)); } }, e => { if (me === turn.current) { go.fail(e); setErr(e.message); } }); };
  useEffect(() => { const t = setTimeout(() => ask(1), d ? 350 : 0); return () => clearTimeout(t); }, [...deps, go.tick]);
  return { d, err, more: d && n < d.pages ? key => ask(n + 1, key) : null };
}
function People() {
  const [q, setQ] = useState(''), [f, setF] = useState('All'), SHOW = { All: '', Approved: 'approved', Pending: 'pending', 'Not submitted': 'not_submitted', Suspended: 'suspended' };
  const { d, err, more } = usePaged(p => api.deskPeople(q.trim(), SHOW[f], p), [q, f]);
  return <View><Search value={q} set={setQ} ph={KIND.people.ph} /><Chips list={Object.keys(SHOW)} on={f} pick={setF} /><Bad t={err} />{d ? <Card><Rows k="people" rows={d.people} />{more ? <Btn small kind="light" t="Show more" style={{ marginTop: 8 }} on={() => more('people')} /> : null}</Card> : err ? null : <Muted>Loading…</Muted>}</View>;
}
export function Desk({ k, q: start = '' }) {
  const go = useGo(), d = go.desk, D = KIND[k], [q, setQ] = useState(start), [f, setF] = useState('All'), [pay, setPay] = useState('All payments');
  if (k === 'people') return <People />;
  const all = d[k], of = st => all.filter(r => st === 'All' || D.of(r) === st), label = st => (st === 'All' ? 'All' : `${st} ${of(st).length}`), name = (t, n) => (n ? `${t} (${n})` : t);
  const L = of(f).filter(r => [r.id, r.n, r.own, r.subj].join(' ').toLowerCase().includes(q.trim().toLowerCase()) && (k !== 'orders' || pay === 'All payments' || (pay === 'Paid') === (r.pay === 'Paid')));
  return <View>{/verify|logins/.test(k) ? <Seg list={[['verify', name('New shops', waiting.verify(d))], ['logins', name('New devices', waiting.logins(d))]]} on={k} pick={p => (p === k ? null : go.swap(p))} /> : null}
    <Search value={q} set={setQ} ph={D.ph} /><Chips list={['All', ...D.st].map(label)} on={label(f)} pick={x => setF(x.replace(/ \d+$/, ''))} />{k === 'orders' ? <Seg list={['All payments', 'Paid', 'Not paid'].map(x => [x, x])} on={pay} pick={setPay} /> : null}
    <Card><Rows k={k} rows={L} /></Card>{all.length >= 100 ? <Muted style={{ textAlign: 'center' }}>The latest 100, and everything still waiting. Older ones are in the POS on the website.</Muted> : null}</View>;
}

// ---- prices ---------------------------------------------------------------------------------
function PriceSheet({ list, ch, m, part, done }) {
  const go = useGo(), was = (part.p[list.id] || {})[ch], [x, setX] = useState(was == null ? '' : Number(was).toFixed(2)), [err, setErr] = useState(null), where = `${list.n}, ${ch === 'app' ? 'App' : 'Web'}`;
  const send = async () => { if (await go.send('price-set', part.id, { price_list_id: list.id, channel: ch, price: x.trim(), was: was == null ? '' : String(was), confirm: true }, `${m}, ${part.n}: ${pounds(+x)} on ${where}`)) done(part.id, list.id, ch, +x); };
  const save = () => {
    if (!/^\d{1,6}(\.\d{1,2})?$/.test(x.trim()) || !(+x > 0)) return setErr('Type a price like 49.99.');
    if (was != null && +x === +was) return go.shut();
    return ch === 'app' ? go.sheet(Ask, { t: `Save ${pounds(+x)} for the App?`, s: `${m}, ${part.n} · ${where}, now ${was == null ? 'no price' : pounds(was)}. App customers get a message that prices have changed.`, yes: 'Yes, save it', kind: 'main', send }) : send();
  };
  return <View><Head t={part.n} s={`${m} · ${where}`} /><Input label="Your price £" number value={x} onChangeText={t => { setErr(null); setX(t); }} />{ch === 'app' ? <Muted style={{ marginBottom: 10 }}>App customers get a message that prices have changed.</Muted> : null}<Bad t={err} />{go.setup.desk.changes ? <Btn t="Save" off={go.busy} on={save} /> : null}</View>;
}
export function Prices() {
  const go = useGo(), [tab, setTab] = useState('parts'), [at, setAt] = useState({ brand: '', device: '' }), [d, setD] = useState(null), [err, setErr] = useState(null), [li, setLi] = useState(0), [ch, setCh] = useState('web'), [model, setModel] = useState(null), turn = useRef(0);
  useEffect(() => { const me = ++turn.current; setErr(null); api.deskPrices(at.brand, at.device).then(x => { if (me === turn.current) setD(x); }, e => { if (me === turn.current) { go.fail(e); setErr(e.message); } }); }, [at, go.tick]);
  const kinds = <Seg list={[['parts', 'Parts'], ['acc', 'Accessories']]} on={tab} pick={setTab} />;
  if (tab === 'acc') return <View>{kinds}<Muted style={{ marginBottom: 12 }}>Accessories have one price for everyone. Change it in the POS on the website.</Muted><List page="accessory-products" /></View>;
  if (!d) return <View>{kinds}<Bad t={err} />{err ? null : <Muted>Loading…</Muted>}</View>;
  const list = d.lists[li] || d.lists[0], m = d.models.find(x => x.n === model) || d.models[0], pick = (all, id) => (all.find(x => x.id === id) || { n: '' }).n;
  const done = (id, l, k, v) => setD(o => ({ ...o, models: o.models.map(y => ({ ...y, parts: y.parts.map(z => (z.id === id ? { ...z, p: { ...z.p, [l]: { ...z.p[l], [k]: v } } } : z)) })) }));
  const cell = (y, part) => { const v = list && (part.p[list.id] || {})[ch]; return <Pressable accessibilityRole="button" accessibilityLabel={`${y.n}, ${part.n}: ${v == null ? 'no price' : pounds(v)}`} onPress={() => go.sheet(PriceSheet, { list, ch, m: y.n, part, done })} style={{ minWidth: 88, minHeight: 42, justifyContent: 'center', borderWidth: 1, borderColor: '#cddbe9', borderRadius: 10, paddingHorizontal: 11, backgroundColor: '#fff' }}><T b color={v == null ? c.deep : c.dark}>{v == null ? 'Add' : pounds(v)}</T></Pressable>; };
  const names = [...new Set(d.models.flatMap(y => y.parts.map(p => p.n)))];
  return <View>{kinds}<Bad t={err} />
    {d.brands.length > 1 ? <Choice label="Brand" list={d.brands.map(b => b.n)} value={pick(d.brands, d.brand)} pick={n => setAt({ brand: d.brands.find(b => b.n === n).id, device: '' })} /> : null}{d.devices.length > 1 ? <Choice label="Device family" list={d.devices.map(b => b.n)} value={pick(d.devices, d.device)} pick={n => setAt({ brand: d.brand, device: d.devices.find(b => b.n === n).id })} /> : null}
    {d.lists.length ? <Chips list={d.lists.map(l => l.n)} on={list.n} pick={n => setLi(d.lists.findIndex(l => l.n === n))} /> : <Muted>There are no price lists yet.</Muted>}<Seg list={[['web', 'Web price'], ['app', 'App price']]} on={ch} pick={setCh} />
    {!m || !list ? <Card><Muted>No parts here yet.</Muted></Card> : view.land && names.length <= 20 ? <Card><Table cols={['Model', ...names]} rows={d.models.map(y => [y.n, ...names.map(() => '')])} height={54} cell={(r, i) => { const part = d.models[r].parts.find(p => p.n === names[i - 1]); return part ? cell(d.models[r], part) : null; }} /></Card>
      : <><Chips list={d.models.map(y => y.n)} on={m.n} pick={setModel} /><Card><H2>{m.n}</H2>{m.parts.map((part, j) => <Line key={part.id} first={!j}><Grow><T b>{part.n}</T>{part.sku ? <Muted>{part.sku}</Muted> : null}</Grow>{cell(m, part)}</Line>)}</Card><Muted style={{ textAlign: 'center' }}>{names.length <= 20 ? 'Turn the phone sideways to see every model in one table.' : ''}</Muted></>}</View>;
}

// ---- plain lists and messages to customers ----------------------------------------------------
export function List({ page }) {
  const [q, setQ] = useState(''), { d, err, more } = usePaged(p => api.deskList(page, q.trim(), p), [q, page]);
  return <View>{d && d.search ? <Search value={q} set={setQ} ph="Find" /> : null}<Bad t={err} />{d ? <Card>{d.rows.map((r, i) => <Line key={i} first={!i}><Grow><T b>{r.n}</T>{r.s ? <Muted>{r.s}</Muted> : null}</Grow><Pill t={r.p} tone={/^Active|default/i.test(r.p) ? 'o' : 'i'} /></Line>)}{d.rows.length ? null : <Muted>{(!q && d.empty) || 'Nothing here.'}</Muted>}{more ? <Btn small kind="light" t="Show more" style={{ marginTop: 8 }} on={() => more('rows')} /> : null}</Card> : err ? null : <Muted>Loading…</Muted>}</View>;
}
export function Push() {
  const go = useGo(), [t, setT] = useState(''), [x, setX] = useState(''), [err, setErr] = useState(null);
  const send = () => { if (t.trim().length < 3 || x.trim().length < 10) return setErr('Type a title and a message of at least 10 letters.'); setErr(null); return go.sheet(Ask, { t: 'Send this to every customer?', s: `${t.trim()}\n${x.trim()}`, yes: 'Yes, send it', kind: 'main', send: async () => { if (await go.send('broadcast', null, { title: t.trim(), message: x.trim(), confirm: true }, 'Sent to your customers')) { setT(''); setX(''); } } }); };
  return <View>{go.setup.desk.changes ? <Card><H2>New notification</H2><Muted style={{ marginBottom: 10 }}>Goes to every approved customer who has your app.</Muted><Input label="Title" value={t} maxLength={100} onChangeText={setT} /><Input label="Message" long value={x} maxLength={500} onChangeText={setX} /><Bad t={err} /><Btn t="Send to all customers" on={send} /></Card> : null}<H2>Sent before</H2><List page="push-notifications" /></View>;
}

// ---- the first page and the menu ----------------------------------------------------------------
function Figures() {
  const { desk } = useGo(), [p, setP] = useState('Month'), [money, setMoney] = useState(false), f = desk.figures[p];
  return <Cols><Full><H2>Your sales</H2><Seg list={['Week', 'Month', 'Year'].map(x => [x, 'This ' + x.toLowerCase()])} on={p} pick={setP} /></Full><Full><Stats><Stat l="Revenue" v={money ? f.revenue : '£ •••'} h={money ? [f.change, 'tap to hide'].filter(Boolean).join(', ') : 'Tap to show'} on={() => setMoney(!money)} /><Stat l="Paid orders" v={String(f.orders)} /><Stat l="Products sold" v={String(f.sold)} /><Stat l="Shops that asked to join" v={String(f.shops)} /></Stats></Full>
    <Card><H2>Sales</H2>{f.bars.map(b => <Bar key={b[0]} l={b[0]} p={b[1]} s={money ? b[2] : ''} />)}</Card>{desk.best.length ? <Card><H2>Best sellers, last 30 days</H2>{desk.best.map(b => <Bar key={b[0]} l={b[0]} p={b[1]} s={b[2]} />)}</Card> : null}</Cols>;
}
const Short = ({ t, k, rows, all, none }) => { const go = useGo(); return <Card><H2>{t}</H2><Rows k={k} rows={rows.slice(0, 3)} none={none} /><Btn small kind="light" t={all} style={{ marginTop: 8 }} on={() => go.to(k)} /></Card>; };
export function Home({ pages, name }) {
  const go = useGo(), d = go.desk;
  const tiles = [...pages.filter(p => p[0] !== 'account'), ['orders', 'Orders', 'truck'], ['verify', 'Approvals', 'tick'], ['prices', 'Prices', 'tag'], ['people', 'App customers', 'user'], ['push', 'Push notifications', 'bell'], ['tickets', 'Support tickets', 'chat'], ['price-lists', 'Price lists', 'grid']];
  return <View><Muted>{new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' })}</Muted><H1 style={{ marginBottom: 12 }}>Hello, {name.split(' ')[0]}</H1>
    <Stats>{[['New orders', waiting.orders(d), 'to pack', 'orders'], ['New shops', waiting.verify(d), 'to approve', 'verify'], ['New devices', waiting.logins(d), 'to let in', 'logins'], ['Support tickets', waiting.tickets(d), 'need a reply', 'tickets']].map(([l, n, h, p]) => <Stat key={l} l={l} v={String(n)} h={h} on={() => go.to(p)} />)}</Stats>
    <Cols><Short t="New orders" k="orders" all="All orders" rows={d.orders.filter(isWaiting)} none="No new orders." /><Short t="Waiting for your approval" k="verify" all="All approvals" rows={d.verify.filter(isWaiting)} none="Nobody is waiting." /></Cols>
    {d.changes.length ? <Card><H2>Price updates</H2>{d.changes.slice(0, 3).map((x, i) => <Li key={i} first={!i} n={x.n} s={`${x.s} · ${x.when}`} right={<T b size={13.5}>{x.was} → {x.now}</T>} on={() => go.to('prices')} />)}</Card> : null}
    <Tiles list={tiles.map(([p, t, icon]) => ({ t, icon, on: () => go.to(p) }))} /><Figures /></View>;
}
export function Menu({ pages, lists }) {
  const go = useGo(), [q, setQ] = useState('');
  const G = [['Orders and customers', [['orders', 'Orders'], ['people', 'App customers'], ['tickets', 'Support tickets'], ['verify', 'New shops to approve'], ['logins', 'New devices to let in'], ['push', 'Push notifications']]], ['Till, stock and account', pages], ['Prices and your app', [['prices', 'Prices'], ...lists]]];
  const hit = x => x[1].toLowerCase().includes(q.trim().toLowerCase()), shown = G.map(([t, l]) => [t, l.filter(hit)]).filter(g => g[1].length);
  return <View><Search value={q} set={setQ} ph="Find a page" />{shown.map(([t, l]) => <Card key={t}><H2>{t}</H2>{l.map((x, i) => <Li key={x[0]} first={!i} n={x[1]} on={() => go.to(x[0])} />)}</Card>)}{shown.length ? null : <Muted>No page matches.</Muted>}</View>;
}

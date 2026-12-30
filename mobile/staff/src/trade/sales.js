import React, { useEffect, useRef, useState } from 'react';
import { View } from 'react-native';
import { uuid } from '../offline';
import { Btn, C, Card, Choose, Chips, DateBox, Fact, Foot, Grow, H2, IconBtn, Input, Known, Mut, More, Note, Page, Row, Scan, Seg, SheetHead, Side, T, Tick, Two, Wait, start, useGet, useGo, useKept } from './kit';
import { List } from './stock';
import { count, currency, due, groups, luhn, pence, plain, put, say, today } from './sums';

const HOW = [['cash', 'Cash'], ['card', 'Card'], ['account', 'Credit'], ['bank', 'Bank'], ['split', 'Split']];
export const person = (people, id) => { const p = people.find(x => x.id === id); return p ? `${p.name} #${p.id}` : ''; };
const names = people => people.map(p => [p.id, p.name, p.phone]);

// A new account without leaving the job. done gets { id, customer, name, phone }.
export function NewAccount({ kind, done }) {
  const go = useGo(), [v, setV] = useState({ name: '', contact: '', phone: '', email: '', address: '', vat_number: '' }), [err, setErr] = useState(null), f = k => t => setV(o => ({ ...o, [k]: t }));
  const save = async () => { if (!v.name.trim()) return setErr('Type the name.'); try { const j = await go.send('account-save', { ...v, kind }, { quiet: true }); go.shut(); done(j, v); } catch (e) { setErr(e.message); } };
  return <View><SheetHead t="New account" /><Note tone="b" t={err} /><Input label="Name" value={v.name} set={f('name')} /><Two><Input label="Contact" value={v.contact} set={f('contact')} /><Input label="Phone" value={v.phone} set={f('phone')} inputMode="tel" /></Two><Input label="Email" value={v.email} set={f('email')} inputMode="email" autoCapitalize="none" /><Input label="Address" value={v.address} set={f('address')} /><Input label="VAT number" value={v.vat_number} set={f('vat_number')} /><Btn t="Save account" busy={go.busy} on={save} /></View>;
}

const empty = () => ({ token: null, branch: null, draft: null, customer: null, extra: [], type: null, on: null, note: '', cur: '', rate: '', lines: [], unknown: [], by: 'model', disc: '', kind: 'pounds', charge: '', charge_name: '', from: null });
export function Sale({ a }) {
  const go = useGo(), from = a && (a.draft ? 'd' + a.draft : a.add ? 'a' + a.add.join() : a.customer ? 'c' + a.customer : null);
  const [f, set, clear, live] = useKept('sale', empty), x = useGet('sale', a && a.draft ? { draft: a.draft } : { branch: (a && a.branch) || f.branch }), [err, setErr] = useState(null), [warn, setWarn] = useState([]), [kept, setKept] = useState(''), [looking, setLooking] = useState(false);
  const timer = useRef(null), gone = useRef(false), saving = useRef(Promise.resolve()), last = useRef(null), d = x.d;
  const sign = d && f.cur ? d.currencies[f.cur][1] : '£', cur = currency(f.cur, f.rate, sign);
  // Opening a draft, or phones ticked in stock, puts them on this screen once.
  useEffect(() => {
    if (!d) return;
    if (from && live.current.from !== from && a.draft && d.pre) {
      const p = d.pre;
      set({ ...empty(), from, token: d.token, branch: d.branch, draft: p.id, customer: p.customer || null, type: p.sale_type || d.rules.sale_type, on: p.sold_on || null, note: p.note || '', cur: p.currency || '', rate: p.rate || '', disc: p.discount || '', kind: p.discount_type || 'pounds', charge: p.charge || '', charge_name: p.charge_name || '', lines: p.lines.map(l => ({ s: l.s || null, i: l.i, name: l.name, detail: l.detail || '', info: l.info || '', p: l.p, b: null, own: true, typed: true, q: l.q, cost: l.cost ?? null, tax: l.tax, max: l.max || 1, wait: l.wait })) });
      if (p.bad.length) setWarn(p.bad);
    } else if (!live.current.token || live.current.branch !== d.branch) {
      set({ token: d.token, branch: d.branch, type: live.current.type || d.rules.sale_type, ...(a && a.customer ? { customer: a.customer, from } : {}) });
      if (a && a.customer && d.uses[a.customer]) money(d.uses[a.customer]);
    }
    if (from && a.add && live.current.from !== from) { set({ from }); find(a.add.join('\n')); }
  }, [d]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => () => { gone.current = true; if (timer.current) { clearTimeout(timer.current); timer.current = null; last.current(); } }, []); // eslint-disable-line react-hooks/exhaustive-deps

  const body = v => { const taxes = d && Object.keys(d.taxes).length > 0; return v.lines.map(l => ({ s: l.s || '', i: l.i, n: l.name, q: l.q, p: l.p === null || Number.isNaN(l.p) ? '' : plain(l.p), t: taxes ? l.tax : null })); };
  // Kept on the POS a moment after each change, the same drafts as on the web. One save at a time, so the first one gives the draft its number.
  const keep = () => {
    if (!d || !d.more) return saving.current;
    saving.current = saving.current.then(async () => {
      const v = live.current; if (!v.token || (!v.lines.length && !v.draft)) return;
      try { const j = await go.quiet('draft-save', { branch_id: v.branch, id: v.draft, customer_id: v.customer, sale_type: v.type, note: v.note, sold_on: v.on, lines: body(v), discount: v.disc, discount_type: v.kind, charge: v.charge, charge_name: v.charge_name, currency: v.cur || null, rate: v.cur ? v.rate : null }); if (live.current.token === v.token) set({ draft: j.id || null }); if (!gone.current) setKept(j.id ? 'Draft kept' : ''); } catch (e) { if (!gone.current) setKept('Draft not kept: ' + e.message); }
    });
    return saving.current;
  };
  last.current = keep; // leaving the screen uses the newest one
  const change = p => { set(p); setErr(null); clearTimeout(timer.current); timer.current = setTimeout(() => { timer.current = null; keep(); }, 1200); };
  const g = k => v => change({ [k]: v });
  // Prices nobody typed follow the currency; typed ones stay as typed.
  function money(code, rate) { const r = rate === undefined ? (code && d.rates[code]) || '' : rate, c = currency(code, r, ''); change(o => ({ cur: code, rate: r, lines: o.lines.map(l => (l.own || l.b === null ? l : { ...l, p: c.ok ? c.own(l.b) : l.p })) })); }

  async function find(q) {
    setErr(null); setLooking(true);
    try {
      const v = live.current, j = await go.quiet('sale-find', { q, branch_id: v.branch || d.branch, customer_id: v.customer });
      if (j.pick) { if (j.bad.length || !j.rows.length) setWarn(j.bad.length ? j.bad : ['Nothing in stock with that name.']); else go.sheet(PickOne, { rows: j.rows, pick: r => add([r], []) }); } else add(j.rows, j.bad, j.unknown || []);
    } catch (e) { setErr(e.message); }
    setLooking(false);
  }
  function add(rows, bad, unknown = []) {
    const no = [...bad], o = live.current; let lines = o.lines;
    const c = currency(o.cur, o.rate, '');
    rows.forEach(r => { const [next, why] = put(lines, r, c, go.max); lines = next; if (why) no.push(why); });
    setWarn(no); change({ lines, unknown: [...new Set([...o.unknown, ...unknown])] });
  }
  if (!d || f.branch === null) return <Page><Wait x={x} /></Page>;
  const people = [...f.extra, ...d.people], own = f.lines.reduce((t, l) => t + (l.p || 0) * l.q, 0), n = f.lines.reduce((t, l) => t + l.q, 0), taxes = Object.entries(d.taxes);
  const confirm = () => {
    if (f.lines.some(l => l.p === null || Number.isNaN(l.p))) return setErr('Type a price for every item.');
    if (!cur.ok) return setErr('Type the rate first.');
    if (d.rules.note === 'yes' && !f.note.trim()) return setErr('Type a note for this sale.');
    setErr(null); go.sheet(Take, { d, cur, set: change, name: person(people, f.customer) || 'Walk-in',
      save: async (pay, t, use) => {
        clearTimeout(timer.current); timer.current = null; await saving.current; const v = live.current;
        const j = await go.send('sale-save', { token: v.token, branch_id: v.branch, customer_id: v.customer, sale_type: v.type, note: v.note, lines: body(v).map(({ n: _, ...l }) => ({ ...l, s: l.s || null })), discount: v.disc, discount_type: v.kind, charge: v.charge, charge_name: v.charge_name, expect: t, use_credit: use > 0, expect_credit: use, sold_on: v.on, draft_id: v.draft, currency: v.cur || null, rate: v.cur ? v.rate : null, ...pay });
        gone.current = true; clear(); go.shut(); go.swap('done', { id: Number(j.to.split('/').pop()), fresh: true });
      } });
  };
  const again = () => go.sure({ t: 'Start again?', s: f.draft ? 'This list stays in Draft sales.' : 'This list is cleared.', yes: 'Start again', on: async () => { if (timer.current) { clearTimeout(timer.current); timer.current = null; await keep(); } start('sale', null); go.swap('sale', { t: Date.now() }); } });
  return <Page err={err} foot={<Foot l={count(n, 'item')} v={cur.ok ? cur.money(own) : 'Type the rate'}><Btn t="Confirm amount" off={!f.lines.length} on={confirm} /></Foot>}>
    {warn.length ? <Note tone="w" t={warn.join('\n')} /> : null}
    <Card><View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}><Grow><Choose label="Account" list={[[null, 'Walk-in'], ...names(people)]} value={f.customer} pick={v => { change({ customer: v }); if (v && !f.lines.length && d.uses[v]) money(d.uses[v]); }} /></Grow><View style={{ marginBottom: 11 }}><Btn small t="New" kind="soft" icon="plus" on={() => go.sheet(NewAccount, { kind: 'customer', done: (j, v) => { change(o => ({ customer: j.customer, extra: [{ id: j.customer, name: j.name, phone: j.phone }, ...o.extra] })); if (v.vat_number) d.vat[j.customer] = v.vat_number; } })} /></View></View>
      <Two><Choose label="Sale type" list={d.types} value={f.type} pick={g('type')} />{d.dates ? <DateBox label="Date" value={f.on || today()} max={today()} pick={v => change({ on: v === today() ? null : v })} /> : null}{d.branches.length > 1 ? <Choose label="Branch" list={d.branches.map(b => [b.id, b.name])} value={f.branch} pick={b => { if (b === f.branch) return; const to = () => { set({ branch: b, lines: [], unknown: [], draft: null, token: null }); }; f.lines.length ? go.sure({ t: 'Change branch and clear this list?', yes: 'Change branch', on: to }) : to(); }} /> : null}</Two>
      {Object.keys(d.currencies).length ? <Two><Choose label="Currency" list={[['', 'Pounds'], ...Object.entries(d.currencies).map(([k, v]) => [k, v[0]])]} value={f.cur} pick={v => money(v)} />{f.cur ? <Input label={`${f.cur} for £1`} num value={f.rate} set={v => money(f.cur, v)} /> : null}</Two> : null}
      <Input label={d.rules.note === 'yes' ? 'Note (needed)' : 'Note'} value={f.note} set={g('note')} style={{ marginBottom: 0 }} /></Card>
    <Scan t="Scan phones" on={() => go.scan({ title: 'Scan phones to sell', accessories: true, have: f.lines.filter(l => l.s).map(l => l.s), done: s => find(s.join('\n')) })} extra={d.more ? <Btn t="Add new" kind="soft" icon="plus" on={() => go.sheet(AddNew, { d, branch: f.branch, imei: '', done: s => find(s) })} /> : null} />
    <Typed find={find} busy={looking} />
    {f.unknown.length ? <Card><H2>Not in stock yet</H2>{f.unknown.slice(0, 20).map((s, i) => <Row key={s} first={!i} n={s} right={<View style={{ flexDirection: 'row', gap: 6 }}>{d.more ? <Btn small kind="soft" t="Add" on={() => go.sheet(AddNew, { d, branch: f.branch, imei: s, done: q => { setWarn([]); set(o => ({ unknown: o.unknown.filter(y => y !== s) })); find(q); } })} /> : null}<IconBtn n="x" label={'Leave out ' + s} size={18} on={() => { setWarn([]); set(o => ({ unknown: o.unknown.filter(y => y !== s) })); }} /></View>} />)}</Card> : null}
    {f.lines.length ? <><Seg list={[['model', 'One price per model'], ['phone', 'Every phone']]} on={f.by} pick={v => set({ by: v })} />
      {f.by === 'model' ? <Card list>{groups(f.lines).map((k, i) => <View key={k.name} style={{ borderTopWidth: i ? 1 : 0, borderColor: C.line, paddingVertical: 11 }}><T b="600">{k.name}</T><View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 6 }}><Mut style={{ width: 58 }}>{k.q} at</Mut><Price value={k.p} ph={k.p === null ? 'Mixed' : ''} label={'Price for every ' + k.name} set={p => change(o => ({ lines: o.lines.map(l => (l.name === k.name ? { ...l, p, own: true, typed: p !== null } : l)) }))} /><T b size={16} style={{ flex: 1, textAlign: 'right' }}>{cur.money(k.sum)}</T></View></View>)}</Card>
        : <Card list>{f.lines.slice().reverse().map((l, i) => { const me = y => (l.s ? y.s === l.s : !y.s && y.i === l.i), up = p => change(o => ({ lines: o.lines.map(y => (me(y) ? { ...y, ...p } : y)) })); return <View key={l.s || 'i' + l.i} style={{ borderTopWidth: i ? 1 : 0, borderColor: C.line, paddingVertical: 10 }}><View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><Grow><T b="600">{l.name}</T><Mut>{[l.s, l.detail, l.info].filter(Boolean).join(' · ')}</Mut>{l.wait ? <Mut color={C.warn}>Margin VAT not confirmed yet</Mut> : null}</Grow><IconBtn n="bin" label={'Take off ' + (l.s || l.name)} color={C.bad} bg="transparent" size={20} on={() => change(o => ({ lines: o.lines.filter(y => !me(y)) }))} /></View>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 6 }}>{l.s ? null : <><Btn small kind="light" t="−" off={l.q <= 1} on={() => up({ q: l.q - 1 })} /><T b>{l.q}</T><Btn small kind="light" t="+" off={l.q >= l.max} on={() => up({ q: l.q + 1 })} /></>}<Price value={l.p} label={'Price of ' + (l.s || l.name)} set={p => up({ p, own: true })} /><Mut style={{ flex: 1, textAlign: 'right' }}>{l.cost === null ? '' : 'cost ' + say(l.cost)}</Mut></View>
          {taxes.length ? <View style={{ marginTop: 8 }}><Choose label="VAT" list={taxes} value={l.tax} pick={t => up({ tax: t })} /></View> : null}</View>; })}</Card>}
      <Two><Btn small kind="light" t="Start again" on={again} />{kept ? <Mut style={{ paddingTop: 12, textAlign: 'right' }}>{kept}</Mut> : <View />}</Two></> : <Mut style={{ textAlign: 'center', paddingVertical: 14 }}>Nothing scanned yet.</Mut>}
  </Page>;
}
// A price box that keeps what is typed while the total follows.
function Price({ value, set, label, ph }) {
  const [t, setT] = useState(plain(value)), was = useRef(value);
  useEffect(() => { if (value !== was.current) { was.current = value; setT(plain(value)); } }, [value]);
  const bad = t.trim() !== '' && Number.isNaN(pence(t));
  return <Input label="" accessibilityLabel={label} num value={t} placeholder={ph} set={v => { setT(v); const p = pence(v), ok = p === null || Number.isNaN(p) ? null : p; was.current = ok; set(ok); }} style={{ marginBottom: 0, width: 116 }} box={[{ textAlign: 'right' }, bad && { borderColor: C.bad, borderWidth: 2 }]} />;
}
function Typed({ find, busy, ph = 'IMEI, or ; and an accessory name' }) {
  const [q, setQ] = useState(''), go = () => { const s = q.trim(); if (s) { setQ(''); find(s); } };
  return <View style={{ flexDirection: 'row', gap: 8 }}><Input value={q} set={setQ} placeholder={ph} style={{ flex: 1 }} autoCapitalize="none" onSubmitEditing={go} returnKeyType="done" /><Btn small t="Add" kind="soft" busy={busy} off={!q.trim()} style={{ height: 46 }} on={go} /></View>;
}
function PickOne({ rows, pick }) { const go = useGo(); return <View><SheetHead t="Which one?" />{rows.map((r, i) => <Row key={r.i} first={!i} n={r.name} s={r.max + ' in stock'} right={<Side t={say(r.p)} />} on={() => { go.shut(); pick(r); }} />)}</View>; }
// A phone nobody put in stock yet: added here and sold straight away.
function AddNew({ d, branch, imei, done }) {
  const go = useGo(), [key] = useState(uuid), [v, setV] = useState({ imei, make: '', model: '', capacity: '', grade: '', colour: '', purchase: '', supplier_id: null }), [err, setErr] = useState(null), f = k => t => setV(o => ({ ...o, [k]: t }));
  const save = async () => { setErr(null); try { const j = await go.send('sale-add', { ...v, key, branch_id: branch }); go.shut(); done(j.serial); } catch (e) { setErr(e.message); } };
  return <View><SheetHead t="Add a new phone" s="It goes into stock, then onto this sale." /><Note tone="b" t={err} /><Input label="IMEI or serial" value={v.imei} set={f('imei')} autoCapitalize="characters" /><Two><Input label="Make" value={v.make} set={f('make')} /><Input label="Model" value={v.model} set={f('model')} /></Two><Two><Input label="Capacity" value={v.capacity} set={f('capacity')} /><Input label="Grade" value={v.grade} set={f('grade')} /></Two><Two><Input label="Colour" value={v.colour} set={f('colour')} /><Input label="Bought for £" num value={v.purchase} set={f('purchase')} /></Two>
    <Mut style={{ marginBottom: 6 }}>Supplier</Mut><Chips list={[[null, 'None'], ...d.suppliers.slice(0, 8).map(s => [s.id, s.name])]} on={v.supplier_id} pick={f('supplier_id')} /><Btn t="Add it to the sale" busy={go.busy} on={save} /></View>;
}
// Taking the money for a bulk sale. "Record" only: no card is charged from here.
function Take({ d, cur, name, set, save }) {
  const go = useGo(), [v] = useKept('sale', empty), [f, setF] = useState({ disc: v.disc, kind: v.kind, charge: v.charge, charge_name: v.charge_name }), [how, setHow] = useState(d.rules.pay || 'cash'), [m, setM] = useState({ cash: '', card: '', bank: '' }), [bank, setBank] = useState(d.banks[0] ? d.banks[0].id : null), [owed, setOwed] = useState(0), [use, setUse] = useState(false), [vat, setVat] = useState((v.customer && d.vat[v.customer]) || ''), [err, setErr] = useState(null);
  useEffect(() => { let on = true; if (v.customer) go.get('sale-owed', { customer_id: v.customer }).then(j => { if (on) setOwed(j.owed || 0); }).catch(() => {}); return () => { on = false; }; }, []); // eslint-disable-line react-hooks/exhaustive-deps
  const up = k => t => { setF(o => ({ ...o, [k]: t })); set({ [k]: t }); }, s = due(v.lines, cur, f), all = s.all, off = use ? Math.min(owed, all || 0) : 0, t = all - off, reverse = v.lines.some(l => l.tax === 'reverse') && Object.keys(d.taxes).length > 0;
  const got = how === 'split' ? ['cash', 'card', 'bank'].reduce((n, k) => n + (pence(m[k]) || 0), 0) : how === 'cash' ? pence(m.cash) || t : how === 'account' ? 0 : t, left = t - got;
  const go2 = async () => {
    setErr(null); if (Number.isNaN(all) || all < 0) return setErr('Type amounts like 12 or 12.50.'); if (how === 'account' && !v.customer) return setErr('Choose an account first. A walk-in has none.');
    try { await save({ pay: how, cash: how === 'cash' || how === 'split' ? m.cash : '', card: how === 'split' ? m.card : '', bank: how === 'split' ? m.bank : '', bank_account_id: how === 'bank' || how === 'split' ? bank : null, customer_vat: reverse ? vat : '' }, all, off); } catch (e) { setErr(e.message); }
  };
  return <View><SheetHead t="Take the money" s={name} /><Note tone="b" t={err} /><Fact first l="Phones and items" v={say(s.goods)} />
    <View style={{ flexDirection: 'row', gap: 10, alignItems: 'flex-end' }}><Input label="Discount" num value={f.disc} set={up('disc')} style={{ flex: 1 }} /><Chips list={[['pounds', cur.ok && v.cur ? d.currencies[v.cur][1].trim() : '£'], ['percent', '%']]} on={f.kind} pick={up('kind')} /></View>
    <Two><Input label="Extra charge" num value={f.charge} set={up('charge')} /><Input label="What for" value={f.charge_name} set={up('charge_name')} placeholder="Such as Delivery" /></Two>
    {owed ? <Tick n={`Use the ${say(Math.min(owed, all || 0))} you owe them`} v={use} on={() => setUse(!use)} /> : null}{reverse ? <Input label="Customer's VAT number" value={vat} set={setVat} autoCapitalize="characters" /> : null}
    <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', backgroundColor: C.soft, borderRadius: 12, padding: 13, marginBottom: 12 }}><T b size={16}>To pay</T><T b size={24}>{Number.isNaN(t) ? 'Check the amounts' : say(t)}</T></View>
    <Chips list={HOW} on={how} pick={setHow} />
    {how === 'cash' ? <Input label="Cash given (leave empty for the exact amount)" num value={m.cash} set={x => setM(o => ({ ...o, cash: x }))} /> : null}{how === 'split' ? <View style={{ flexDirection: 'row', gap: 8 }}>{[['cash', 'Cash £'], ['card', 'Card £'], ['bank', 'Bank £']].map(([k, w]) => <Input key={k} label={w} num value={m[k]} set={x => setM(o => ({ ...o, [k]: x }))} style={{ flex: 1 }} />)}</View> : null}
    {(how === 'bank' || how === 'split') && d.banks.length ? <Chips list={d.banks.map(b => [b.id, b.name])} on={bank} pick={setBank} /> : null}
    {Number.isNaN(left) || !left ? null : <Fact first l={left > 0 ? 'Left on their account' : 'Change'} v={say(Math.abs(left))} />}
    <Btn t="Create sale" busy={go.busy} style={{ marginTop: 8 }} on={go2} /><Mut style={{ marginTop: 8, textAlign: 'center' }}>{how === 'card' || how === 'split' ? 'This writes the payment down. Take the card on your own machine.' : v.draft ? 'It is also in Draft sales until you create it.' : ''}</Mut></View>;
}

export function Drafts() {
  const go = useGo(), x = useGet('drafts', null, go.tick), d = x.d;
  return <Page>{d ? d.rows.length ? <Card list>{d.rows.map((r, i) => <Row key={r.id} first={!i} n={r.customer || 'Walk-in'} s={[count(r.items, 'item'), r.updated_at, r.person].filter(Boolean).join(' · ')} right={<Side t={say(r.pence)} />} on={() => { start('sale', null); go.to('sale', { draft: r.id }); }} />)}</Card> : <Mut>No draft sales.</Mut> : <Wait x={x} />}</Page>;
}
export function Sales() {
  const go = useGo(), [q, setQ] = useState(''), [ask, setAsk] = useState(''), [page, setPage] = useState(1), x = useGet('sales', { [/^\d{1,8}$/.test(ask) ? 'f[id]' : 'f[company]']: ask, page }, go.tick), d = x.d, look = () => { setAsk(q.trim()); setPage(1); };
  return <Page foot={<Btn t="New sale" icon="plus" on={() => go.to('sale')} />}><View style={{ flexDirection: 'row', gap: 8 }}><Input value={q} set={setQ} placeholder="Customer or sale number" style={{ flex: 1 }} onSubmitEditing={look} returnKeyType="search" /><IconBtn n="find" label="Find" bg={C.soft} color={C.acc} on={look} /></View>
    <Btn small kind="light" icon="sheet" t="Draft sales" style={{ marginBottom: 12 }} on={() => go.to('drafts')} />
    {d ? d.rows.length ? <Card list>{d.rows.map((s, i) => <Row key={s.id} first={!i} n={s.company || 'Walk-in'} s={`Sale ${s.id} · ${s.created_at} · ${count(Number(s.items), 'item')}`} right={<Side t={say(s.total)} s={s.status === 'completed' ? s.pay : s.status} tone={s.due ? 'b' : null} />} on={() => go.to('done', { id: s.id })} />)}</Card> : <Mut>No sales found.</Mut> : <Wait x={x} />}{d ? <More d={d} page={page} set={setPage} /> : null}</Page>;
}

// Phones coming back from a customer, or going back to a supplier. Everything is checked first, then saved.
export function Return({ a }) {
  const go = useGo(), kind = a === 'supplier' ? 'supplier' : 'customer', name = 'return-' + kind, x = useGet('return/' + kind), [f, set, clear] = useKept(name, () => ({ key: uuid(), list: [], customer: null, place: null, money: null, category: 'faulty', reason: '', supplier_id: null, each: '', reference: '', returned_on: today(), check: null })), [err, setErr] = useState(null), d = x.d;
  if (!d) return <Page><Wait x={x} /></Page>;
  const g = k => v => set({ [k]: v, check: null }), place = f.place || d.place || 'in_stock';
  const form = list => (kind === 'customer' ? { imeis: list.join('\n'), place, money: f.money, category: f.category, reason: f.reason, customer: person(d.people, f.customer) } : { imeis: list.join('\n'), supplier_id: f.supplier_id, each: f.each, reference: f.reference, reason: f.reason, returned_on: f.returned_on });
  const look = async () => { setErr(null); if (kind === 'customer' && !f.money) return setErr('Choose how the money goes back.'); if (kind === 'supplier' && !f.supplier_id) return setErr('Choose the supplier.'); try { const j = await go.send('return-check/' + kind, form(f.list), { quiet: true }); set({ check: j.check }); } catch (e) { setErr(e.message); } };
  const save = async () => { setErr(null); try { const j = await go.send('return-save/' + kind, { ...form(f.check.rows.map(r => r.serial)), request_key: f.key, expect: f.check.pence }); clear(); go.say(j.message); go.back(); } catch (e) { setErr(e.message); } };
  const k = f.check;
  if (k) return <Page err={err} foot={k.rows.length ? <Foot l={kind === 'customer' ? 'To give back' : 'Credit due'} v={say(k.pence)}><Btn t={kind === 'customer' ? `Return ${count(k.rows.length, 'phone')}` : `Send back ${k.rows.length}`} busy={go.busy} on={save} /></Foot> : null}>{k.bad.length ? <Card list><H2 style={{ marginTop: 10, marginBottom: 0 }}>Can't be returned</H2>{k.bad.map(([s, w], i) => <Row key={s} first={!i} tone="b" n={s} s={w} />)}</Card> : null}
    {k.rows.length ? <Card list>{k.rows.map((r, i) => <Row key={r.serial} first={!i} n={r.name} s={[r.serial, r.customer, r.sale && 'Sale ' + r.sale].filter(Boolean).join(' · ')} right={<Side t={say(r.pence)} />} />)}</Card> : null}{kind === 'customer' && k.rows.length ? <Note tone="i" t={`${d.money[f.money]}. This writes the refund down. It doesn't move any money.`} /> : null}<Btn t="Go back and change" kind="light" on={() => set({ check: null })} /></Page>;
  return <Page err={err} foot={<Foot l="Phones" v={f.list.length}><Btn t="Check these" busy={go.busy} off={!f.list.length} on={look} /></Foot>}><Seg list={[['customer', 'From a customer'], ['supplier', 'To a supplier']]} on={kind} pick={v => go.swap('return', v)} />
    <Scan t="Scan phones" on={() => go.scan({ title: 'Phones to return', have: f.list, button: n => 'Add ' + count(n, 'phone'), done: s => set(o => ({ list: [...o.list, ...s], check: null })) })} /><List list={f.list} off={s => set(o => ({ list: o.list.filter(y => y !== s) }))} />
    {kind === 'customer' ? <Card><Choose label="Customer" list={[[null, 'Whoever bought them'], ...names(d.people)]} value={f.customer} pick={g('customer')} /><Mut style={{ marginBottom: 6 }}>Put them in</Mut><Chips list={[['in_stock', 'Stock'], ['qc', 'QC']]} on={place} pick={g('place')} /><Mut style={{ marginBottom: 6 }}>Money</Mut><Chips list={Object.entries(d.money)} on={f.money} pick={g('money')} /><Mut style={{ marginBottom: 6 }}>Why</Mut><Chips list={[['faulty', 'Faulty'], ['damaged', 'Damaged'], ['unwanted', 'Not wanted'], ['wrong_item', 'Wrong item'], ['other', 'Other']]} on={f.category} pick={g('category')} /><Input label="A few words about why" value={f.reason} set={g('reason')} style={{ marginBottom: 0 }} /></Card>
      : <Card><Choose label="Supplier" list={d.suppliers.map(s => [s.id, s.name])} value={f.supplier_id} pick={g('supplier_id')} /><Two><DateBox label="Date" value={f.returned_on} max={today()} pick={g('returned_on')} /><Input label="Credit each £ (or what you paid)" num value={f.each} set={g('each')} /></Two><Input label="Their reference" value={f.reference} set={g('reference')} /><Input label="Why" value={f.reason} set={g('reason')} style={{ marginBottom: 0 }} /></Card>}</Page>;
}

// Trade-in: seller, items both ways, then the declaration and the money. The places of the buttons follow the web page.
const one = () => ({ imei: '', type: 'Phone', make: '', model: '', grade: '', capacity: '', colour: '', purchase: '', sale: '', extra: '', cond: '', place: 'in_stock' });
export function TradeIn() {
  const go = useGo(), x = useGet('tradein'), [f, set, clear] = useKept('tradein', () => ({ key: uuid(), branch: null, who: null, name: '', phone: '', email: '', address: '', reference: '', on: today(), tax: 'margin', side: 'buy', n: one(), rows: [], sell: [], ok: false, then: 'pay', method: 'cash', bank: null })), [err, setErr] = useState(null), [bad, setBad] = useState(null), [busy, setBusy] = useState(false), d = x.d;
  if (!d) return <Page><Wait x={x} /></Page>;
  const g = k => v => set({ [k]: v }), nn = k => v => set(o => ({ n: { ...o.n, [k]: v } })), branch = f.branch || go.branch(d.branches), buy = f.rows.reduce((t, r) => t + (pence(r.purchase) || 0), 0), out = f.sell.reduce((t, l) => t + (l.p || 0) * l.q, 0), net = out - buy, then = f.sell.length ? 'sale' : f.then;
  const add = () => {
    const r = f.n, p = pence(r.purchase), s = pence(r.sale), i = r.imei.trim();
    const why = !i ? 'Type the IMEI or serial.' : f.rows.some(y => y.imei.toUpperCase() === i.toUpperCase()) ? 'That one is on the list already.' : r.type === 'Phone' && !luhn(i) ? 'That is not a phone IMEI. It has 15 digits; dial *#06# on the phone to see it.' : !r.make.trim() ? 'Type the make.' : !r.model.trim() ? 'Type the model.' : p === null || Number.isNaN(p) ? 'Type what you give for it.' : Number.isNaN(s) ? 'That sale price is not a price.' : f.rows.length >= 50 ? 'Up to 50 devices at a time.' : null;
    setBad(why); if (why) return null;
    const { extra, cond, ...rest } = r, rows = [...f.rows, { ...rest, imei: i, info: [cond.trim(), extra.trim()].filter(Boolean).join('. ') }]; set({ rows, n: { ...one(), type: r.type, make: r.make, place: r.place } }); return rows;
  };
  const find = async q => { setBusy(true); setBad(null); try { const j = await go.quiet('sale-find', { q, branch_id: branch, customer_id: f.who }), take = r => set(o => ({ sell: o.sell.some(l => (r.s ? l.s === r.s : !l.s && l.i === r.i)) ? o.sell : [...o.sell, { s: r.s || null, i: r.i, name: r.name + (r.detail ? ' ' + r.detail : ''), p: r.p, q: 1, max: r.max || 1 }] })); if (j.pick && j.rows.length) go.sheet(PickOne, { rows: j.rows, pick: take }); else j.rows.forEach(take); if (j.bad.length || !j.rows.length) setBad(j.bad.length ? j.bad.join('\n') : 'Nothing found.'); } catch (e) { setBad(e.message); } setBusy(false); };
  const save = async () => {
    setErr(null); let rows = f.rows; if (f.n.imei.trim()) { rows = add(); if (!rows) return set({ side: 'buy' }); }
    if (!f.who && !f.name.trim()) return setErr('Type the seller\'s name.'); if (!rows.length) return setErr('Add at least one device.'); if (!f.ok) return setErr('Tick that you checked the seller\'s ID.');
    if (f.sell.some(l => l.p === null)) return setErr('Type a price for everything you sell.');
    try {
      const j = await go.send('tradein-save', { request_key: f.key, branch_id: branch, customer: f.who ? person(d.people, f.who) : f.name, ...(f.who ? {} : { phone: f.phone, email: f.email, address: f.address }), received_on: f.on, reference: f.reference, ...(d.vat ? { tax: f.tax } : {}), rows, sell: f.sell.map(l => ({ s: l.s || '', i: l.i, n: l.name, q: l.q, p: plain(l.p) })), then, method: f.method, bank_account_id: f.method === 'bank' ? f.bank || (d.banks[0] || {}).id : null, declared: 1 });
      clear(); go.say(j.message); if (then === 'sale') start('sale', null); go.swapOpen(j.to);
    } catch (e) { setErr(e.message); }
  };
  const Num = ({ n }) => <View style={{ width: 26, height: 26, borderRadius: 13, backgroundColor: C.acc, alignItems: 'center', justifyContent: 'center' }}><T b size={13.5} color="#fff">{n}</T></View>;
  const head = (n, t) => <View style={{ flexDirection: 'row', alignItems: 'center', gap: 9, marginBottom: 10 }}><Num n={n} /><T b size={17} accessibilityRole="header">{t}</T></View>;
  return <Page err={err} foot={<View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}><Grow><Mut size={12.5}>You buy {say(buy)} · You sell {say(out)}</Mut><T b size={16}>{net > 0 ? 'They pay you ' : net < 0 ? 'You owe them ' : 'To settle '}{say(Math.abs(net))}</T></Grow><Btn t="Confirm" busy={go.busy} on={save} /></View>}>
    <Card>{head(1, 'Seller')}<Choose label="Seller" list={[[null, 'Somebody new'], ...names(d.people)]} value={f.who} pick={g('who')} />{f.who ? null : <><Two><Input label="Name" value={f.name} set={g('name')} /><Input label="Phone" value={f.phone} set={g('phone')} inputMode="tel" /></Two><Input label="Email" value={f.email} set={g('email')} inputMode="email" autoCapitalize="none" /><Input label="Address" value={f.address} set={g('address')} /></>}
      <Two><DateBox label="Date" value={f.on} max={today()} pick={g('on')} />{d.branches.length > 1 ? <Choose label="Branch" list={d.branches.map(b => [b.id, b.name])} value={branch} pick={g('branch')} /> : <Input label="Reference" value={f.reference} set={g('reference')} />}</Two>{d.vat ? <Chips list={[['margin', 'Margin scheme'], ['standard', 'Standard VAT']]} on={f.tax} pick={g('tax')} style={{ marginBottom: 0 }} /> : null}</Card>
    <Card>{head(2, 'Items')}<Seg list={[['buy', `You buy (${f.rows.length})`], ['sell', `You sell (${f.sell.length})`]]} on={f.side} pick={g('side')} /><Note tone="b" t={bad} />
      {f.side === 'buy' ? <><View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}><Input label="IMEI or serial" value={f.n.imei} set={nn('imei')} style={{ flex: 1 }} autoCapitalize="characters" /><View style={{ marginBottom: 11 }}><IconBtn n="scan" label="Scan the device" bg={C.soft} color={C.acc} on={() => go.scan({ title: 'Scan the device', one: true, done: ([s]) => nn('imei')(s) })} /></View></View>
        <Two><Input label="Type" value={f.n.type} set={nn('type')} /><Known label="Make" value={f.n.make} set={nn('make')} list={d.lists.make || []} /></Two><Two><Known label="Model" value={f.n.model} set={nn('model')} list={d.lists.model || []} /><Known label="Grade" value={f.n.grade} set={nn('grade')} list={d.lists.grade || []} /></Two><Two><Known label="Capacity" value={f.n.capacity} set={nn('capacity')} list={d.lists.capacity || []} /><Known label="Colour" value={f.n.colour} set={nn('colour')} list={d.lists.colour || []} /></Two><Input label="Extra info" value={f.n.extra} set={nn('extra')} />
        <Two><Input label="You give £" num value={f.n.purchase} set={nn('purchase')} /><Input label="You will sell it for £" num value={f.n.sale} set={nn('sale')} /></Two><Mut style={{ marginBottom: 6 }}>Goes to</Mut><Chips list={[['in_stock', 'Stock'], ['qc', 'QC']]} on={f.n.place} pick={nn('place')} /><Input label="Condition note" value={f.n.cond} set={nn('cond')} /><Btn t="Add" kind="soft" icon="plus" on={add} />
        {f.rows.map((r, i) => <Row key={r.imei} first={!i} n={[r.make, r.model, r.capacity, r.colour].filter(Boolean).join(' ')} s={[r.imei, r.grade, r.place === 'qc' ? 'QC' : 'Stock'].filter(Boolean).join(' · ')} right={<><Side t={say(pence(r.purchase))} /><IconBtn n="bin" label={'Take off ' + r.imei} color={C.bad} bg="transparent" size={20} on={() => set(o => ({ rows: o.rows.filter(y => y !== r) }))} /></>} />)}</>
        : <><Scan t="Scan phones to sell" on={() => go.scan({ title: 'Phones they buy', accessories: true, have: f.sell.filter(l => l.s).map(l => l.s), done: s => find(s.join('\n')) })} /><Typed find={find} busy={busy} />{f.sell.map((l, i) => { const up = p => set(o => ({ sell: o.sell.map(y => (y === l ? { ...y, ...p } : y)) })); return <Row key={l.s || 'i' + l.i} first={!i} n={l.name} s={l.s} right={<>{l.s ? null : <Btn small kind="light" t={'× ' + l.q} off={l.max < 2} on={() => up({ q: l.q >= l.max ? 1 : l.q + 1 })} />}<Price value={l.p} label={'Price for ' + l.name} set={p => up({ p })} /><IconBtn n="bin" label={'Take off ' + l.name} color={C.bad} bg="transparent" size={20} on={() => set(o => ({ sell: o.sell.filter(y => y !== l) }))} /></>} />; })}</>}</Card>
    <Card>{head(3, 'Declaration and payment')}<Tick n="I checked the seller's ID. They told me the devices are theirs to sell." v={f.ok} on={() => set({ ok: !f.ok })} />
      {f.sell.length ? <Mut style={{ marginTop: 6 }}>You settle this on the sale page, which opens next.</Mut> : <><Choose label="Money for the seller" list={[['sale', 'Take it off a sale to them now'], ['pay', 'Pay them now'], ['account', 'Keep it on their account']]} value={f.then} pick={g('then')} />{f.then === 'pay' ? <><Mut style={{ marginBottom: 6 }}>Paid by</Mut><Chips list={[['cash', 'Cash'], ['card', 'Card'], ['bank', 'Bank transfer']]} on={f.method} pick={g('method')} />{f.method === 'bank' && d.banks.length ? <Choose label="Bank account" list={d.banks.map(b => [b.id, b.name])} value={f.bank || d.banks[0].id} pick={g('bank')} /> : null}<Mut>This writes the payment down. It doesn't move any money.</Mut></> : null}</>}</Card>
    {d.ids ? <Mut>Photos of the seller's ID are added on the web page after you save.</Mut> : null}</Page>;
}

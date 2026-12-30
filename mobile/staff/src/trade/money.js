import React, { useState } from 'react';
import { Linking, View } from 'react-native';
import { uuid } from '../offline';
import { Btn, C, Card, Choose, Chips, DateBox, Fact, Foot, Grow, H2, Input, Mut, More, Note, Page, Row, Seg, Side, Stat, T, Two, Wait, owes, useGet, useGo, useKept } from './kit';
import { NewAccount } from './sales';
import { count, day, pence, plain, say, today } from './sums';

const tone = (b, kind) => (kind === 'bank' ? null : b > 0 ? 'o' : b < 0 ? 'b' : null);
function Rows({ d }) { const go = useGo(); return d.rows.length ? <Card list>{d.rows.map((r, i) => <Row key={r.n} first={!i} n={r.name} s={[r.type, r.contact, r.last && 'last used ' + r.last].filter(Boolean).join(' · ')} right={<Side t={say(Math.abs(r.balance))} s={r.small.balance} tone={r.small.balance === 'owes you' ? 'o' : r.small.balance === 'you owe' ? 'b' : null} />} on={() => go.to('ledger', r.n)} />)}</Card> : <Mut>No accounts here.</Mut>; }

export function AccountList() {
  const go = useGo(), [show, setShow] = useState(''), [q, setQ] = useState(''), [ask, setAsk] = useState(''), [page, setPage] = useState(1), x = useGet('accounts', { show, q: ask, page }, go.tick), d = x.d;
  return <Page foot={<Two><Btn t="Receive payment" on={() => go.to('pay', { way: 'in' })} /><Btn t="Make payment" kind="soft" on={() => go.to('pay', { way: 'out' })} /></Two>}>
    <Seg list={[['', 'All'], ['customer', 'Customers'], ['supplier', 'Suppliers']]} on={show} pick={s => { setShow(s); setPage(1); }} />
    <View style={{ flexDirection: 'row', gap: 8 }}><Input value={q} set={setQ} placeholder="Name or phone" style={{ flex: 1 }} onSubmitEditing={() => { setAsk(q.trim()); setPage(1); }} returnKeyType="search" /><Btn small t="Find" kind="soft" style={{ height: 46 }} on={() => { setAsk(q.trim()); setPage(1); }} /></View>
    {d ? <><Two style={{ marginBottom: 12 }}><Stat l="They owe you" v={say(d.owed)} tone={C.ok} on={() => go.to('owing', 'owe_us')} /><Stat l="You owe" v={say(d.owe)} tone={C.bad} on={() => go.to('owing', 'we_owe')} /></Two><Rows d={d} /><More d={d} page={page} set={setPage} /></> : <Wait x={x} />}
    <Two><Btn t="New account" kind="light" icon="plus" on={() => go.sheet(NewAccount, { kind: show === 'supplier' ? 'supplier' : 'customer', done: j => { go.again(); go.to('ledger', j.id); } })} /><Btn t="End of day" kind="light" on={() => go.to('day')} /></Two></Page>;
}
export function Owing({ a }) {
  const go = useGo(), [show, setShow] = useState(a || 'owe_us'), [page, setPage] = useState(1), x = useGet('accounts', { show, page }, go.tick), d = x.d;
  return <Page><Seg list={[['owe_us', 'They owe you'], ['we_owe', 'You owe']]} on={show} pick={s => { setShow(s); setPage(1); }} />{d ? <><Card style={{ alignItems: 'center' }}><Mut>{show === 'owe_us' ? 'Customers owe you' : 'You owe'}</Mut><T b size={30} color={show === 'owe_us' ? C.ok : C.bad}>{say(show === 'owe_us' ? d.owed : d.owe)}</T><Mut>{count(d.count, 'account')}, biggest first</Mut></Card><Rows d={d} /><More d={d} page={page} set={setPage} /></> : <Wait x={x} />}</Page>;
}
export function Ledger({ a }) {
  const go = useGo(), x = useGet('account/' + a, null, go.tick), d = x.d;
  if (!d) return <Page><Wait x={x} /></Page>;
  const bank = d.kind === 'bank';
  return <Page foot={bank ? null : <Two><Btn t="Receive" on={() => go.to('pay', { way: 'in', account: d.id })} /><Btn t="Pay" kind="soft" on={() => go.to('pay', { way: 'out', account: d.id })} /><Btn t="Statement" kind="light" on={() => go.open('/pos/accounts/' + a + '?web=1', d.name)} /></Two>}>
    <Card style={{ alignItems: 'center' }}><T b size={18}>{d.name}</T><Mut>{[d.type, d.contact].filter(Boolean).join(' · ')}</Mut><T b size={30} color={tone(d.balance, d.kind) === 'b' ? C.bad : C.ink}>{say(Math.abs(d.balance))}</T><Mut>{bank ? (d.balance < 0 ? 'overdrawn' : 'in the account') : d.balance > 0 ? 'They owe you' : d.balance < 0 ? 'You owe them' : 'Nothing owed'}</Mut>{d.phone ? <Btn small kind="light" t={'Call ' + d.phone} style={{ marginTop: 10 }} on={() => Linking.openURL('tel:' + d.phone.replace(/[^\d+]/g, '')).catch(() => {})} /> : null}</Card>
    {d.lines.length ? <Card list>{d.lines.map((l, i) => <Row key={i} first={!i} n={l.what} s={[l.on, l.details].filter(Boolean).join(' · ')} right={<Side t={(l.plus ? '+' : '−') + say(l.plus || l.minus)} s={say(l.balance)} tone={l.plus ? null : 'o'} />} />)}</Card> : <Mut>Nothing on this account yet.</Mut>}{d.more ? <Mut>{d.more} older lines are on the statement.</Mut> : null}</Page>;
}

// A payment in or out. The places of the buttons follow the web page.
export function Pay({ a }) {
  const go = useGo(), way = (a && a.way) || 'in', x = useGet('pay', { way, account: a && a.account }), [f, set, clear] = useKept('pay-' + way + ((a && a.account) || ''), () => ({ key: uuid(), on: today(), branch: null, account: (a && a.account) || null, extra: [], note: '', amount: '', method: 'cash', bank: null })), [err, setErr] = useState(null), d = x.d;
  if (!d) return <Page><Wait x={x} /></Page>;
  const g = k => v => set({ [k]: v }), all = [...f.extra, ...d.accounts], one = all.find(y => y.id === f.account), branch = f.branch || go.branch(d.branches), p = pence(f.amount), after = one && p ? one.balance + (way === 'in' ? -p : p) : null;
  const save = async () => { setErr(null); if (!one) return setErr('Choose the account.'); if (!p) return setErr('Type the amount, like 50 or 50.25.'); try { const j = await go.send('pay-save/' + one.id, { direction: way, amount: f.amount, method: f.method, bank_account_id: f.method === 'cash' ? null : f.bank || (d.banks[0] || {}).id, paid_on: f.on, note: f.note, request_key: f.key, branch_id: branch }); clear(); go.say(j.message || 'Payment saved.'); go.swap('ledger', one.id); } catch (e) { setErr(e.message); } };
  return <Page err={err}><Seg list={[['in', 'Receive'], ['out', 'Make a payment']]} on={way} pick={v => go.swap('pay', { way: v, account: f.account })} /><Card>
    <Two><DateBox label="Date" value={f.on} max={today()} pick={g('on')} />{d.branches.length > 1 ? <Choose label="Branch" list={d.branches.map(b => [b.id, b.name])} value={branch} pick={g('branch')} /> : null}</Two>
    <View style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-end' }}><Grow><Choose label="Account" list={all.filter(y => y.kind !== 'bank').map(y => [y.id, y.name, owes(y.balance)])} value={f.account} pick={g('account')} /></Grow><View style={{ marginBottom: 11 }}><Btn small t="New" kind="soft" icon="plus" on={() => go.sheet(NewAccount, { kind: way === 'in' ? 'customer' : 'supplier', done: j => set(o => ({ account: j.id, extra: [{ id: j.id, name: j.name, kind: 'customer', balance: 0 }, ...o.extra] })) })} /></View></View>
    {one ? <Note tone={one.balance ? 'w' : 'o'} t={one.balance > 0 ? `They owe you ${say(one.balance)}` : one.balance < 0 ? `You owe them ${say(-one.balance)}` : 'Nothing owed'} /> : null}
    <Input label="Note" value={f.note} set={g('note')} /><Input label="Amount £" num value={f.amount} set={g('amount')} box={{ fontSize: 22, minHeight: 56 }} />{one && one.balance && (way === 'in') === one.balance > 0 ? <Btn small kind="light" t={'All of it, ' + say(Math.abs(one.balance))} style={{ marginBottom: 12 }} on={() => set({ amount: plain(Math.abs(one.balance)) })} /> : null}
    <Mut style={{ marginBottom: 6 }}>Paid by</Mut><Chips list={Object.entries(d.methods)} on={f.method} pick={g('method')} />{f.method !== 'cash' && d.banks.length ? <Choose label="Bank account" list={d.banks.map(b => [b.id, b.name])} value={f.bank || d.banks[0].id} pick={g('bank')} /> : null}
    {after !== null ? <Fact first l="After this" v={after > 0 ? 'They owe you ' + say(after) : after < 0 ? 'You owe them ' + say(-after) : 'Nothing owed'} /> : null}</Card>
    <Btn t="Save payment" busy={go.busy} on={save} /><Mut style={{ textAlign: 'center', marginTop: 8 }}>This writes the payment down. It doesn't move any money.</Mut></Page>;
}

// End of day: what the shop took, the drawer, who worked, then the button that closes the till.
export function Day() {
  const go = useGo(), [at, setAt] = useState({ day: null, branch: null }), x = useGet('day', at, go.tick), d = x.d, [f, set, clear] = useKept('day', () => ({ till: null, n: {}, total: '', env: '', note: '' })), [err, setErr] = useState(null);
  if (!d) return <Page><Wait x={x} /></Page>;
  const v = f.till === d.open ? f : { n: {}, total: '', env: '', note: '' }, put = p => set({ ...v, till: d.open, ...p });
  const coin = (p, t) => { const n = { ...v.n, [p]: t.replace(/\D/g, '') }, any = Object.values(n).some(y => y !== ''); put({ n, total: any ? plain(Object.entries(n).reduce((s, [k, y]) => s + Number(k) * (Number(y) || 0), 0)) : '' }); };
  const rows = Object.entries(d.rows), sum = i => rows.reduce((s, [, r]) => s + r[i], 0), counted = pence(v.total), env = pence(v.env) || 0, shut = !!(d.open && d.can);
  const close = () => { setErr(null); if (counted === null || Number.isNaN(counted)) return setErr('Count the drawer first.'); if (Number.isNaN(env)) return setErr('Type the envelope like 100 or 100.50.'); go.sure({ t: `Close the till with ${say(counted)} counted?`, s: counted === d.expected ? 'The drawer is right.' : `The difference is ${say(counted - d.expected)}.`, yes: 'Close the till', on: async () => { try { const j = await go.send('day-close', { till: d.open, counted: v.total, envelope: v.env || '0', note: v.note, counts: Object.fromEntries(Object.entries(v.n).filter(([, y]) => y !== '')) }); clear(); set({ till: null, n: {}, total: '', env: '', note: '' }); go.say(j.message || 'Till closed.'); } catch (e) { setErr(e.message); } } }); };
  const cell = (t, b, i) => <View key={i} style={{ flex: 1 }}><T b={b} size={13} style={{ textAlign: 'right' }}>{t}</T></View>;
  return <Page err={err}><Two><DateBox label="Day" value={d.day} max={d.today} pick={y => setAt({ ...at, day: y })} />{d.branches.length > 1 ? <Choose label="Branch" list={d.branches.map(b => [b.id, b.name])} value={d.branch} pick={b => setAt({ ...at, branch: b })} /> : null}</Two>
    <Card><H2>What the shop took</H2><View style={{ flexDirection: 'row', gap: 6, paddingBottom: 6 }}><View style={{ width: 62 }} />{['Sales', 'Accounts', 'Back', 'Total'].map((t, i) => cell(t, '600', i))}</View>
      {rows.map(([n, r]) => <View key={n} style={{ flexDirection: 'row', gap: 6, paddingVertical: 9, borderTopWidth: 1, borderColor: C.line }}><View style={{ width: 62 }}><T b="600" size={13}>{n}</T></View>{[say(r[0]), say(r[1]), say(r[2] + r[3]), say(r[0] + r[1] - r[2] - r[3])].map((t, i) => cell(t, i === 3, i))}</View>)}
      <View style={{ flexDirection: 'row', gap: 6, paddingVertical: 9, borderTopWidth: 2, borderColor: C.edge }}><View style={{ width: 62 }}><T b size={13}>Total</T></View>{[say(sum(0)), say(sum(1)), say(sum(2) + sum(3)), say(sum(0) + sum(1) - sum(2) - sum(3))].map((t, i) => cell(t, true, i))}</View>
      <Mut>{count(Number(d.sold.n), 'sale')} worth {say(Number(d.sold.p) || 0)}. Back is refunds and money paid out.</Mut></Card>
    {shut ? <><Card><H2>Count the drawer</H2><View style={{ flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -5 }}>{d.coins.map(([p, n]) => <View key={p} style={{ width: '33.333%', paddingHorizontal: 5 }}><Input label={n} num="whole" value={v.n[p] || ''} set={t => coin(p, t)} /></View>)}</View><Input label="Total in the drawer £" num value={v.total} set={t => put({ total: t })} style={{ marginBottom: 0 }} /></Card>
      <Card><H2>Cash up</H2><Two><Input label="Envelope £" num value={v.env} set={t => put({ env: t })} /><View><Mut style={{ marginBottom: 5 }}>Float left</Mut><T b size={18}>{counted === null || Number.isNaN(counted) ? '' : say(counted - env)}</T></View></Two><Input label="Note" value={v.note} set={t => put({ note: t })} /><Fact first l="Should be in the drawer" v={say(d.expected)} /><Fact l="Difference" v={counted === null || Number.isNaN(counted) ? '' : say(counted - d.expected)} /></Card></>
      : <Card><H2>Cash up</H2><Mut>{d.open ? 'Till actions are locked for you.' : d.closed ? `The till was closed${d.day === d.today ? ' today' : ' that day'}.` : d.day === d.today ? 'No till is open.' : 'No till was closed on this day.'}</Mut>{!d.open && d.day === d.today ? <Btn t="Open a till" kind="soft" style={{ marginTop: 10 }} on={() => go.open('/pos/financial', 'Till')} /> : null}</Card>}
    {d.shifts ? <Card list><H2 style={{ marginTop: 10, marginBottom: 0 }}>Who worked</H2>{d.shifts.map((s, i) => <Row key={i} first={!i} n={s.name} s={`${s.in} to ${s.out || 'still working'}${s.break !== '0h 0m' ? ' · break ' + s.break : ''}`} right={<Side t={s.hours} />} />)}{d.shifts.length ? null : <Mut style={{ paddingBottom: 12 }}>Nobody clocked in on {day(d.day) === 'Today' ? 'this day so far' : day(d.day)}.</Mut>}</Card> : null}
    {shut ? <Btn t="Save and close the till" busy={go.busy} on={close} /> : null}</Page>;
}

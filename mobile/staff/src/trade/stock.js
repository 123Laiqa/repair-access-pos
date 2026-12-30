import React, { useState } from 'react';
import { Pressable, View } from 'react-native';
import { Btn, C, Card, Choose, Chips, DateBox, Fact, Foot, Grow, H2, Ic, IconBtn, Input, Known, Mut, More, Note, Page, Pill, Row, Scan, Seg, SheetHead, Side, Stat, T, Tick, Two, Wait, start, useGet, useGo, useKept } from './kit';
import { STEPS } from './home';
import { codes, count, day, pence, plain, say, today } from './sums';

const NAME = { in_stock: 'Stock', qc: 'QC', technician: 'Technician', unprocessed: 'Unprocessed', held: 'On hold', sold: 'Sold', returned_to_supplier: 'Returned to supplier', refurbishing: 'Refurbishing', in_transit: 'In transit' };
const TONE = { in_stock: 'o', qc: 'w', technician: 'i', unprocessed: 'n', held: 'b', sold: 'i' };
export const Place = ({ s }) => <Pill t={NAME[s] || s} tone={TONE[s] || 'n'} />;
const range = k => (k.low === k.high ? say(k.low) : say(k.low) + ' to ' + say(k.high));

export function Stock({ a }) {
  const go = useGo(), [place, setPlace] = useState(a || 'in_stock'), [q, setQ] = useState(''), x = useGet('stock', { by: 'model', place: place === 'all' ? '' : place }, go.tick), d = x.d, w = q.trim().toLowerCase().split(/\s+/);
  const got = d ? d.kinds.filter(k => w.every(y => (k.name + ' ' + k.grade).toLowerCase().includes(y))) : [], n = got.reduce((t, k) => t + k.n, 0);
  return <Page foot={<Two><Btn t="Move phones" icon="move" on={() => go.to('move')} /><Btn t="Excel" icon="sheet" kind="light" on={() => go.open('/pos/phones' + (place === 'all' ? '?' : '?place=' + place + '&') + 'web=1', 'Stock')} /></Two>}>
    <View style={{ flexDirection: 'row', gap: 7, marginBottom: 12 }}>{STEPS.map(([k, t]) => { const on = k === place; return <Pressable key={k} accessibilityRole="button" accessibilityLabel={`${t} ${d ? d.places[k] || 0 : ''}`} accessibilityState={{ selected: on }} aria-pressed={on} onPress={() => setPlace(on ? 'all' : k)} style={{ flex: 1, borderRadius: 13, borderWidth: on ? 2 : 1, borderColor: on ? C.acc : C.line, backgroundColor: on ? C.soft : C.w, paddingVertical: 9, alignItems: 'center' }}><T b size={19}>{d ? d.places[k] || 0 : '…'}</T><T size={11.5} b="600" color={C.mut} numberOfLines={1}>{t}</T></Pressable>; })}</View>
    <View style={{ flexDirection: 'row', gap: 8 }}><Input value={q} set={setQ} placeholder="Model, size or grade" style={{ flex: 1 }} /><IconBtn n="scan" label="Scan a phone" bg={C.soft} color={C.acc} on={() => go.scan({ title: 'Find a phone', one: true, done: ([s]) => go.to('phone', s) })} /></View>
    {d ? <><H2 right={<T b="600" color={C.mut}>{count(n, 'phone')}</T>}>{place === 'all' ? 'Everything here' : NAME[place]}</H2>
      {got.length ? <Card list>{got.slice(0, 200).map((k, i) => <Row key={k.key} first={!i} n={k.name} s={[k.type !== 'Phone' ? k.type : null, k.grade && 'Grade ' + k.grade, range(k)].filter(Boolean).join(' · ')} right={<T b size={18}>{k.n}</T>} on={() => go.to('kind', { key: k.key, name: k.name + (k.grade ? ' ' + k.grade : ''), place: place === 'all' ? '' : place })} />)}</Card> : <Mut>{w[0] ? 'Nothing here has that name.' : 'No phones here.'}</Mut>}{got.length > 200 ? <Mut>{got.length - 200} more. Type a model to find it.</Mut> : null}</> : <Wait x={x} />}
  </Page>;
}

// The phones of one model, ticked for a sale or a move.
export function Kind({ a }) {
  const go = useGo(), x = useGet('stock', { by: a.key, place: a.place }, go.tick), [on, setOn] = useState([]), rows = x.d ? x.d.rows : [], pick = rows.filter(u => on.includes(u.serial)), sell = pick.length && pick.every(u => u.place === 'Stock' || u.status === 'in_stock');
  if (!x.d) return <Page><Wait x={x} /></Page>;
  return <Page foot={pick.length ? <Two><Btn t={`Sell ${pick.length}`} icon="cart" off={!sell} on={() => go.to('sale', { add: pick.map(u => u.serial) })} /><Btn t={`Move ${pick.length}`} icon="move" kind="soft" on={() => { start('move', null); go.to('move', { imeis: pick.map(u => u.serial) }); }} /></Two> : null}>
    <Btn small kind="light" t={pick.length === rows.length ? 'Take off the ticks' : 'Tick all'} style={{ marginBottom: 10 }} on={() => setOn(pick.length === rows.length ? [] : rows.map(u => u.serial))} />
    <Card list>{rows.map((u, i) => <View key={u.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 4, borderTopWidth: i ? 1 : 0, borderColor: C.line }}><View style={{ width: 40, overflow: 'hidden' }}><Tick n={''} v={on.includes(u.serial)} on={() => setOn(o => (o.includes(u.serial) ? o.filter(s => s !== u.serial) : [...o, u.serial]))} /></View><Grow><Row first n={u.serial} s={[u.colour, u.extra_info, u.supplier, a.place ? null : NAME[u.status]].filter(Boolean).join(' · ')} right={<Side t={say(u.price)} />} on={() => go.to('phone', u.serial)} /></Grow></View>)}</Card></Page>;
}

// One phone: what it is, what it cost, and everything that happened to it.
export function Phone({ a }) {
  const go = useGo(), [q, setQ] = useState(a || ''), [ask, setAsk] = useState(a || ''), exact = useGet(ask ? 'find' : null, { q: ask }, go.tick), h = ask && exact.d ? exact.d.h : null, like = useGet(ask && exact.d && !h && !/^\d{15}$/.test(ask) ? 'stock' : null, { [/\d{4}/.test(ask) && !/[a-z]{3}/i.test(ask) ? 'f[serial]' : 'f[model]']: ask });
  const look = v => { const s = String(v).trim(); setQ(s); setAsk(s); };
  const head = <View style={{ flexDirection: 'row', gap: 8 }}><Input value={q} set={setQ} placeholder="IMEI, serial number or model" style={{ flex: 1 }} onSubmitEditing={() => look(q)} returnKeyType="search" autoCapitalize="none" /><IconBtn n="find" label="Find" bg={C.soft} color={C.acc} on={() => look(q)} /><IconBtn n="scan" label="Scan" bg={C.soft} color={C.acc} on={() => go.scan({ title: 'Find a phone', one: true, done: ([s]) => look(s) })} /></View>;
  if (!ask) return <Page>{head}<Mut>Scan or type a number to see the phone's whole story.</Mut></Page>;
  if (!exact.d) return <Page>{head}<Wait x={exact} /></Page>;
  if (!h) return <Page>{head}{like.d && like.d.rows.length ? <Card list>{like.d.rows.map((u, i) => <Row key={u.id} first={!i} n={u.name} s={[u.serial, u.grade, u.colour].filter(Boolean).join(' · ')} right={<Place s={u.status} />} on={() => look(u.serial)} />)}</Card> : like.busy ? <Wait x={like} /> : <Note tone="w" t="No phone in this shop has that number or name." />}</Page>;
  const u = h.u, here = !['sold', 'returned_to_supplier'].includes(u.status);
  return <Page foot={here ? <Two>{go.may.prices ? <Btn t="Extra cost" kind="soft" on={() => go.sheet(Cost, { u })} /> : null}{go.may.prices ? <Btn t="Edit" icon="edit" kind="light" on={() => go.sheet(Edit, { u })} /> : null}<Btn t="Move" icon="move" on={() => { start('move', null); go.to('move', { imeis: [u.serial] }); }} /></Two> : null}>{head}
    <Card><H2 right={<Place s={u.status} />}>{u.name}</H2><Fact first l="IMEI or serial" v={u.serial} /><Fact l="Grade" v={u.grade || 'Not set'} /><Fact l="Colour" v={u.colour || 'Not set'} />{u.extra_info ? <Fact l="Extra info" v={u.extra_info} /> : null}{u.branch ? <Fact l="Branch" v={u.branch} /> : null}{u.supplier ? <Fact l="Bought from" v={u.supplier} /> : null}
      <Fact l="Bought for" v={u.purchase === null ? 'Not known' : say(u.purchase)} />{u.extra ? <Fact l="Extra costs" v={say(u.extra)} /> : null}<Fact l="Sale price" v={say(u.price || 0)} /></Card>
    {h.costs.length ? <Card list><H2 style={{ marginTop: 10, marginBottom: 0 }}>Extra costs</H2>{h.costs.map((k, i) => <Row key={k.id} first={!i} n={k.what || 'Cost'} right={<Side t={say(k.pence)} />} />)}</Card> : null}
    {h.sales.length ? <Card list><H2 style={{ marginTop: 10, marginBottom: 0 }}>Sales</H2>{h.sales.map((k, i) => <Row key={k.id} first={!i} n={k.customer || 'Walk-in'} s={'Sale ' + k.id + (k.status === 'completed' ? '' : ' · ' + k.status)} right={<Side t={say(k.line_pence)} />} on={() => go.to('done', { id: k.id })} />)}</Card> : null}
    <Card list><H2 style={{ marginTop: 10, marginBottom: 0 }}>What happened to it</H2>{h.line.map((l, i) => <Row key={i} first={!i} n={[l[1], l[2]].filter(Boolean).join(': ')} s={[l[0], l[3], l[5]].filter(Boolean).join(' · ')} />)}</Card></Page>;
}
function Cost({ u }) {
  const go = useGo(), [v, setV] = useState(''), [w, setW] = useState(''), [err, setErr] = useState(null);
  const save = async () => { const p = pence(v); if (!p) return setErr('Type the cost, like 12.50.'); try { const j = await go.send('cost-save', { imeis: u.serial, cost: v, what: w }); go.shut(); go.say(j.message || 'Cost saved.'); } catch (e) { setErr(e.message); } };
  return <View><SheetHead t="Extra cost" s={u.name + ', ' + u.serial} /><Note tone="b" t={err} /><Input label="Cost £" num value={v} set={setV} /><Input label="What for" value={w} set={setW} placeholder="Such as Battery" /><Btn t="Save cost" busy={go.busy} on={save} /></View>;
}
function Edit({ u }) {
  const go = useGo(), was = { sale: plain(u.price), purchase: plain(u.purchase), info: u.extra_info || '' }, [v, setV] = useState(was), [err, setErr] = useState(null);
  const save = async () => { const all = Object.keys(was).filter(k => v[k].trim() !== was[k]); if (!all.length) return go.shut(); try { for (const k of all) { await go.send('edit/' + u.id, { what: k, value: v[k] }); was[k] = v[k].trim(); } go.shut(); go.say('Saved.'); } catch (e) { setErr(e.message); } };
  const f = k => t => setV(o => ({ ...o, [k]: t }));
  return <View><SheetHead t="Edit" s={u.name + ', ' + u.serial} /><Note tone="b" t={err} /><Two><Input label="Sale price £" num value={v.sale} set={f('sale')} /><Input label="Bought for £" num value={v.purchase} set={f('purchase')} /></Two><Input label="Extra info" value={v.info} set={f('info')} /><Mut style={{ marginBottom: 10 }}>To change the grade or colour, use Move.</Mut><Btn t="Save" busy={go.busy} on={save} /></View>;
}

// Move many phones, and add a cost, grade, colour or note to all of them at once.
export function Move({ a }) {
  const go = useGo(), [f, set, clear] = useKept('move', () => ({ list: (a && a.imeis) || [], to: '', technician_id: null, grade: '', colour: '', cost: '', what: '', info: '', result: '', note: '' })), x = useGet('move'), [err, setErr] = useState(null);
  if (!x.d) return <Page><Wait x={x} /></Page>;
  const g = k => v => set({ [k]: v }), d = x.d;
  const save = async () => {
    setErr(null); if (!f.list.length) return setErr('Scan at least one phone.');
    try { const j = await go.send('move-save', { imeis: f.list.join('\n'), to: f.to || null, technician_id: f.to === 'technician' ? f.technician_id : null, grade: f.grade, colour: f.colour, cost: go.may.prices ? f.cost : '', what: f.what, info: f.info, note: f.note, result: f.to && f.result ? f.result : null }); clear(); go.say(j.message || 'Saved.'); go.back(); } catch (e) { setErr(e.message); }
  };
  return <Page err={err} foot={<Foot l="Phones" v={f.list.length}><Btn t="Save" busy={go.busy} off={!f.list.length} on={save} /></Foot>}>
    <Scan t="Scan phones" on={() => go.scan({ title: 'Phones to move', have: f.list, done: s => set(o => ({ list: [...o.list, ...s] })) })} />
    <List list={f.list} off={s => set(o => ({ list: o.list.filter(y => y !== s) }))} />
    <Card><H2>Move to</H2><Chips list={[['', 'Leave where it is'], ...Object.entries(d.places)]} on={f.to} pick={g('to')} />{f.to === 'technician' ? <Choose label="Technician" list={d.staff.map(p => [p.id, p.name])} value={f.technician_id} pick={g('technician_id')} /> : null}{f.to ? <><Mut style={{ marginBottom: 6 }}>Test result</Mut><Chips list={[['', 'Not tested'], ['Passed', 'Passed'], ['Failed', 'Failed']]} on={f.result} pick={g('result')} /></> : null}<Input label="Note" value={f.note} set={g('note')} /></Card>
    <Card><H2>Change on all of them</H2><Two><Known label="Grade" value={f.grade} set={g('grade')} list={d.grades} /><Known label="Colour" value={f.colour} set={g('colour')} list={d.colours} /></Two>{go.may.prices ? <Two><Input label="Extra cost each £" num value={f.cost} set={g('cost')} /><Input label="What for" value={f.what} set={g('what')} /></Two> : null}<Input label="Extra info" value={f.info} set={g('info')} /></Card></Page>;
}
export function List({ list, off, max = 6 }) {
  const [all, setAll] = useState(false), got = all ? list : list.slice(0, max);
  return list.length ? <Card list>{got.map((s, i) => <Row key={s} first={!i} n={s} right={<IconBtn n="bin" label={'Take off ' + s} color={C.bad} bg="transparent" size={20} on={() => off(s)} />} />)}{list.length > max ? <Btn small kind="light" t={all ? 'Show fewer' : `Show all ${list.length}`} style={{ marginVertical: 8 }} on={() => setAll(!all)} /> : null}</Card> : null;
}

// Deliveries.
export function Deliveries({ a }) {
  const go = useGo(), [state, setState] = useState(a || 'open'), [page, setPage] = useState(1), x = useGet('deliveries', { state, page }, go.tick), d = x.d;
  return <Page foot={<Btn t="New delivery" icon="plus" on={() => { start('add', null); go.to('add'); }} />}><Seg list={[['open', 'Open'], ['finished', 'Finished']]} on={state} pick={s => { setState(s); setPage(1); }} />
    {d ? d.rows.length ? <Card list>{d.rows.map((r, i) => <Row key={r.n} first={!i} n={r.supplier || 'No supplier'} s={[r.on, r.reference, r.branch].filter(Boolean).join(' · ')} right={<Side t={r.expected ? `${r.entered} of ${r.expected}` : String(r.entered)} s={say(r.cost || 0)} />} on={() => go.to('delivery', r.n)} />)}</Card> : <Mut>{state === 'open' ? 'No open deliveries.' : 'No finished deliveries.'}</Mut> : <Wait x={x} />}{d ? <More d={d} page={page} set={setPage} /> : null}</Page>;
}
export function Delivery({ a }) {
  const go = useGo(), x = useGet('delivery/' + a, null, go.tick), [err, setErr] = useState(null), d = x.d;
  if (!d) return <Page><Wait x={x} /></Page>;
  const b = d.batch, n = b.unit_count, want = b.expected_count, p = want ? Math.min(100, Math.round((n / want) * 100)) : 0;
  const finish = () => go.sure({ t: b.finished ? 'Open this delivery again?' : 'Finish this delivery?', s: want && n < want && !b.finished ? `${want - n} of ${want} phones are not in yet.` : `${count(n, 'phone')} in.`, yes: b.finished ? 'Open it again' : 'Finish delivery', on: async () => { try { const j = await go.send('delivery-state/' + a, { finished: b.finished ? 0 : 1 }); go.say(j.message); } catch (e) { setErr(e.message); } } });
  return <Page err={err} foot={b.finished ? <Btn t="Open it again" kind="light" on={finish} /> : <Two><Btn t="Add phones" icon="scan" on={() => { start('add', null); go.to('add', { delivery: a }); }} /><Btn t="Finish" kind="soft" on={finish} /></Two>}>
    <Card><H2 right={<Pill t={b.finished ? 'Finished' : 'Open'} tone={b.finished ? 'o' : 'w'} />}>{b.supplier || 'No supplier'}</H2>{want ? <><T b="600">{n} of {want} phones in</T><View style={{ height: 10, borderRadius: 5, backgroundColor: '#e3eeeb', marginVertical: 8 }}><View style={{ height: 10, borderRadius: 5, width: p + '%', backgroundColor: C.acc }} /></View></> : <T b="600">{count(n, 'phone')} in</T>}<Fact first l="Date" v={day(b.received_on)} />{b.reference ? <Fact l="Their invoice" v={b.reference} /> : null}<Fact l="Cost" v={say(b.cost_pence || 0)} />{b.note ? <Fact l="Note" v={b.note} /> : null}</Card>
    <Card list>{d.units.slice(0, 200).map((u, i) => <Row key={u.id} first={!i} n={u.name} s={[u.serial, u.grade, u.colour].filter(Boolean).join(' · ')} right={<Place s={u.status} />} on={() => go.to('phone', u.serial)} />)}{d.units.length ? null : <Mut style={{ paddingVertical: 12 }}>No phones yet.</Mut>}</Card>{d.units.length > 200 ? <Mut>The newest 200 are shown. The web page has them all.</Mut> : null}<Btn t="Costs, labels and Excel" kind="light" on={() => go.open('/pos/phones/deliveries/' + a + '?web=1', 'Delivery')} /></Page>;
}

// Put stock in: the delivery, then the phones, then a check, then save.
const blank = () => ({ on: null, branch_id: null, supplier_id: null, new_supplier: '', received_on: today(), reference: '', note: '', expected: '', place: null, imeis: '', same: { type: 'Phone', make: '', model: '', capacity: '', grade: '', colour: '', purchase: '', sale: '', info: '' }, check: null });
export function Add({ a }) {
  const go = useGo(), x = useGet('add', a && a.delivery ? { delivery: a.delivery } : null), [f, set, clear] = useKept('add', blank), [err, setErr] = useState(null), d = x.d;
  if (!d) return <Page><Wait x={x} /></Page>;
  const g = k => v => set({ [k]: v }), sm = k => v => set(o => ({ same: { ...o.same, [k]: v } })), branch = f.branch_id || go.branch(d.branches), place = f.place || d.place || 'in_stock', nums = codes(f.imeis), into = d.into;
  const form = () => ({ branch_id: branch, supplier_id: f.supplier_id, new_supplier: f.new_supplier, received_on: into ? into.received_on : f.received_on, reference: f.reference, note: f.note, expected: f.expected, place, delivery_id: into ? into.id : null });
  const look = async () => { setErr(null); if (!nums.length) return setErr('Scan or type at least one IMEI.'); if (!f.same.make.trim() || !f.same.model.trim()) return setErr('Fill in the make and model.'); try { const j = await go.send('add-check', { ...form(), how: 'type', imeis: nums.join('\n'), same: f.same }); set({ check: { ...j.check, key: j.key } }); } catch (e) { setErr(e.message); } };
  const save = async out => { setErr(null); try { const j = await go.send('add-save', { ...form(), key: f.check.key, leave_out: out ? 1 : 0 }); clear(); go.say(j.message || 'Saved in stock.'); go.swapOpen(j.to); } catch (e) { setErr(e.message); } };
  const k = f.check;
  if (k) return <Page err={err} foot={k.ready ? <Btn t={k.problems ? `Leave out the red rows and save ${k.ready}` : `Save ${k.ready} in stock`} busy={go.busy} on={() => save(!!k.problems)} /> : null}><Note tone={k.problems ? 'w' : 'o'} t={`${k.ready} ready${k.problems ? ', ' + k.problems + ' with a problem' : ''}. Cost ${say(k.cost || 0)}.`} />
    <Btn t="Go back and change" kind="light" style={{ marginBottom: 12 }} on={() => set({ check: null })} /><Card list>{k.rows.map((r, i) => <Row key={i} first={!i} tone={r.why ? 'b' : null} n={r.imei || 'No number'} s={r.why || [r.make, r.model, r.capacity, r.grade, r.colour].filter(Boolean).join(' ')} right={r.why ? null : <Side t={typeof r.purchase === 'number' ? say(r.purchase) : r.purchase ? '£' + r.purchase : ''} />} />)}</Card></Page>;
  return <Page err={err} foot={<Foot l="Phones" v={nums.length}><Btn t="Check these" busy={go.busy} off={!nums.length} on={look} /></Foot>}>
    {into ? <Card><H2>Delivery {into.id}</H2><Fact first l="Supplier" v={into.supplier || 'No supplier'} /><Fact l="In so far" v={into.unit_count + (into.expected_count ? ' of ' + into.expected_count : '')} /></Card>
      : <Card><H2>Delivery</H2><Two><DateBox label="Date" value={f.received_on} pick={g('received_on')} max={today()} />{d.branches.length > 1 ? <Choose label="Branch" list={d.branches.map(b => [b.id, b.name])} value={branch} pick={g('branch_id')} /> : null}</Two>
        <Choose label="Supplier" list={[[null, 'No supplier'], ...d.suppliers.map(s => [s.id, s.name])]} value={f.supplier_id} pick={v => set({ supplier_id: v, new_supplier: v ? '' : f.new_supplier })} />{f.supplier_id ? null : <Input label="New supplier" value={f.new_supplier} set={g('new_supplier')} />}<Input label="Note" value={f.note} set={g('note')} />
        <Two><Input label="Their invoice number" value={f.reference} set={g('reference')} /><Input label="Phones expected" num="whole" value={f.expected} set={g('expected')} /></Two><Mut style={{ marginBottom: 6 }}>Put them in</Mut><Chips list={[['in_stock', 'Stock'], ['qc', 'QC'], ['unprocessed', 'Unprocessed']]} on={place} pick={g('place')} style={{ marginBottom: 0 }} /></Card>}
    <Card><H2>Scan or type</H2><Scan t="Scan phones" on={() => go.scan({ title: 'Phones coming in', have: nums, done: s => set(o => ({ imeis: [...codes(o.imeis), ...s].join('\n') })) })} /><Input label="IMEIs, one on each line" long value={f.imeis} set={g('imeis')} autoCapitalize="characters" />
      <Two><Known label="Make" value={f.same.make} set={sm('make')} list={d.lists.make || []} /><Known label="Model" value={f.same.model} set={sm('model')} list={d.lists.model || []} /></Two><Two><Known label="Capacity" value={f.same.capacity} set={sm('capacity')} list={d.lists.capacity || []} /><Known label="Grade" value={f.same.grade} set={sm('grade')} list={d.lists.grade || []} /></Two><Two><Known label="Colour" value={f.same.colour} set={sm('colour')} list={d.lists.colour || []} /><Input label="Type" value={f.same.type} set={sm('type')} /></Two>
      <Two><Input label="Bought for, each £" num value={f.same.purchase} set={sm('purchase')} /><Input label="Sale price, each £" num value={f.same.sale} set={sm('sale')} /></Two><Input label="Extra info" value={f.same.info} set={sm('info')} /></Card>
    <Btn t="Load an Excel file instead" icon="sheet" kind="light" on={() => go.open('/pos/phones/add?web=1', 'Add a delivery')} /></Page>;
}

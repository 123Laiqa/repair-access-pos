import React, { useState } from 'react';
import { TextInput, View } from 'react-native';
import { BRANCHES, S, act, go, list, openDrive, openPrices, redraw, say, sheet, shut } from './shop';
import { PAGES, detail } from './pages';
import { Bar, Btn, Btns, Card, Cols, Fact, Form, Full, Good, H2, Li, Muted, Pill, Stack, Stat, Stats, T, Table, Toggle, TurnHint, c, input } from './kit';
import { shopName } from './kind';
import { CUSTOMERS } from './sample';
import { LISTS } from './desk.data';
import { AskSheet, CallSheet, CameraSheet, FileSheet, FormSheet, Head, PinSheet, SignSheet, TicketPick, web } from './sheets';
import SCREENS from './screens';

// "@page", "@prices:tab" and "@drive:file" go somewhere; "!thing" opens a part of the phone; other words are a message.
function follow(d, tell, name = '') {
  if (d[0] === '@') {
    const [p, a, pl] = d.slice(1).split(':');
    if (p === 'prices') openPrices(a, pl || (LISTS.find(l => l[1] === name) || [])[0]); else if (p === 'drive') openDrive(a); else if (p === 'ticket') go('ticket', +name.match(/\d+/)[0]); else go(p);
    return true;
  }
  if (d[0] !== '!') return false;
  const [k, ...rest] = d.slice(1).split(' '), words = rest.join(' ');
  if (k === 'web') web();
  if (k === 'pin') sheet(PinSheet);
  if (k === 'call') sheet(CallSheet, { n: words });
  if (k === 'photo') sheet(CameraSheet, { send: () => tell('Photo saved') });
  if (k === 'file') sheet(FileSheet, { send: () => tell(words) });
  if (k === 'scan') sheet(CameraSheet, { scan: true, send: () => tell('Scanned: iPhone 15 clear case. Its details are filled in below.') });
  return true;
}

// Actions on a line that need something typed, chosen or photographed first.
const HOW = 'Card^Cash^Bank transfer';
const ASK = [
  [/^Reply$/, () => [{ l: 'Message', v: '*Thank you. We will get back to you today.' }], 'Send'],
  [/^Rename$/, r => [{ l: 'Name', v: r.n }], 'Save', (r, v) => { r.n = v[0]; }],
  [/^Edit words$|^Edit$/, (r, P) => (P.id === 'ra.expenses' ? [{ l: 'What for', v: r.n }, { l: 'Amount £', v: '#' + r.p.replace('£', '') }] : [{ l: 'Words', v: '*' + (r.words || r.s || r.n) }]), 'Save', (r, v, P) => { if (P.id === 'ra.expenses') { r.n = v[0]; r.p = '£' + (+v[1]).toFixed(2); return true; } r.words = v[0]; return false; }],
  [/^Change role$/, () => [{ l: 'Role', v: 'Order manager^Catalogue manager^Viewer' }], 'Save role', (r, v) => { r.s = v[0]; return true; }],
  [/^Change hours$/, () => [{ l: 'Opens', v: '9:00 AM' }, { l: 'Closes', v: '6:00 PM' }, { l: 'Closed on', v: 'Sunday^Saturday and Sunday^Never' }], 'Save hours'],
  [/^Change discount$/, () => [{ l: 'Discount', v: '5%^10%^15%^20%' }], 'Save', (r, v) => { r.p = v[0] + ' off'; return true; }],
  [/^Take a payment$|^Take payment$|^Record payment$/, r => [{ l: 'Amount £', v: '#' + ((r.p.match(/[\d.]+/) || ['20.00'])[0]) }, { l: 'Paid by', v: HOW }], 'Record payment'],
  [/^Add money$/, () => [{ l: 'Amount £', v: '#10.00' }, { l: 'Paid by', v: HOW }], 'Add money', (r, v) => { r.s = r.s.replace(/£([\d.]+)/, (m, n) => '£' + (+n + +v[0]).toFixed(2)); }],
  [/^Correct balance$/, r => [{ l: 'New balance £', v: '#' + (r.p.match(/[\d.]+/) || ['0'])[0] }, { l: 'Why', v: 'Counted wrong^Customer asked^Other' }], 'Save', (r, v) => { r.p = '£' + (+v[0]).toFixed(2); return true; }],
  [/^Add tracking$/, () => [{ l: 'Sent with', v: 'Royal Mail^Parcel2Go^Other' }, { l: 'Tracking number', v: 'SAMPLE123GB' }], 'Save and tell the customer'],
  [/^Send a price$/, () => [{ l: 'Price £', v: '#65.00' }, { l: 'Ready in', v: '2 days^3 days^5 days' }], 'Send price'],
  [/^Set prices$/, () => [{ l: 'Price list', v: 'Trade^Shop prices^Staff' }, { l: 'Credit limit £', v: '#500' }], 'Save'],
  [/^Lend it$/, () => [{ l: 'Customer', v: CUSTOMERS.slice(0, 3).map(x => x.n).join('^') }, { l: 'Back by', v: '28 December' }], 'Lend it'],
  [/^Add a part$/, () => [{ l: 'Part', v: 'iPhone 13 battery^iPhone 13 screen, OLED^Other' }, { l: 'Cost £', v: '#14.20' }], 'Add part'],
  [/^Add a note$/, () => [{ l: 'Note', v: '*Box was opened. Everything is inside.' }], 'Save note'],
  [/^Add devices$/, () => [{ l: 'How many devices?', v: '#10' }, { l: 'What needs fixing', v: 'Cracked screens^Batteries^Mixed' }], 'Start batch'],
  [/^Ask about it$|^Ask for a change$|^Ask the seller$|^Something is wrong$/, () => [{ l: 'Message', v: '*Can you check this for me, please?' }], 'Send'],
  [/^Offer a refund$/, () => [{ l: 'Refund £', v: '#77.00' }], 'Offer refund'],
  [/^Change$/, () => [{ l: 'Name', v: 'Receipt printer' }, { l: 'Branch', v: 'High Street^Market Hall' }, { l: 'Connect by', v: 'Bluetooth^Network^USB' }], 'Save'],
  [/^Send a reminder$|^Tell the company$/, () => [{ l: 'Send by', v: 'Email^Text' }, { l: 'Message', v: '*A friendly reminder from ' + shopName() + '.' }], 'Send'],
];

function run(P, b, r, q) {
  const { t, r: res } = q, words = res.replace(/[!*]$/, ''), tone = res.endsWith('!') ? 'b' : res.endsWith('*') ? 'w' : 'o';
  const done = keep => { if (!keep) { r.p = words; r.c = tone; } (r.log ||= []).unshift(t); if (P.id === 'ra.branches' && t === 'Work here') { const i = BRANCHES.indexOf(r.n); if (i >= 0) { S.branch = i; b.rows.forEach(x => { if (x !== r && x.p.startsWith('You')) { x.p = 'Open'; x.c = 'i'; } }); } } if (/^Move (to top|up)$/.test(t)) { const i = b.rows.indexOf(r); b.rows.splice(i, 1); b.rows.splice(t === 'Move up' ? Math.max(0, i - 1) : 0, 0, r); } say(words || t); };
  shut();
  if (res === '>') return go('open', P.id + '|' + r.n);
  if (follow(res, say, r.n)) return null;
  if (res === '-') return sheet(AskSheet, { t: t + '?', s: r.n, yes: 'Yes, ' + t.toLowerCase(), send: () => { b.rows.splice(b.rows.indexOf(r), 1); say(r.n + ': done'); } });
  const ask = ASK.find(a => a[0].test(t));
  if (ask) return sheet(FormSheet, { t, s: r.n, fields: ask[1](r, P), button: ask[2], send: v => done(ask[3] ? ask[3](r, v, P) : false) });
  if (/^Call/.test(t)) return sheet(CallSheet, { n: r.n, ph: /^07/.test(r.n) ? r.n : undefined, after: () => done(P.id === 'ra.branches') });
  if (/photo$/.test(t)) return sheet(CameraSheet, { what: r.n, send: () => done() });
  if (/^Move a repair here$|^Add to a ticket$/.test(t)) return TicketPick(id => { if (P.id === 'ra.w106.storage.index') { r.s += ', ' + id; done(true); } else { r.p = 'On ticket ' + id; r.c = 'o'; say('Added to ticket ' + id); } });
  if (/^Send a signature$/.test(t)) return TicketPick(() => sheet(SignSheet, { who: 'The customer signs on ' + r.n, send: () => done() }));
  if (tone === 'b') return sheet(AskSheet, { t: t + '?', s: r.n, yes: 'Yes, ' + t[0].toLowerCase() + t.slice(1), no: 'Go back', send: () => done() });
  return done();
}
const RowSheet = ({ P, b, r }) => <View><Head t={r.n} s={r.s} /><View style={{ marginBottom: 14, flexDirection: 'row' }}><Pill t={r.p} tone={r.c} /></View><Stack>{b.acts.map((q, i) => <Btn key={q.t} t={q.t} kind={/^(-|.*!)$/.test(q.r) ? 'danger' : i ? 'soft' : 'main'} on={act(() => run(P, b, r, q))} />)}</Stack>{r.words ? <Muted style={{ marginTop: 14 }}>{r.words}</Muted> : null}{r.log ? <Muted style={{ marginTop: 14 }}>Just now: {r.log.join(', ')}</Muted> : null}</View>;

function List({ P, b }) {
  const rows = b.find ? b.rows.filter(r => (r.n + r.s).toLowerCase().includes(b.find)) : b.rows;
  return <Card><H2>{b.t}</H2>{rows.map((r, i) => <Li key={r.n + i} first={!i} n={r.n} s={r.s} right={<Pill t={r.p} tone={r.c} />} on={act(() => sheet(RowSheet, { P, b, r }))} />)}{rows.length ? null : <Muted>Nothing here now.</Muted>}{b.find ? <Btn small kind="light" t="Show all" style={{ marginTop: 8 }} on={act(() => { b.find = ''; })} /> : null}</Card>;
}
function Add({ P, b, k }) {
  const [open, setOpen] = useState(false);
  const send = v => {
    setOpen(false); S.flash = { [k]: b.d };
    const l = P.blocks.find(x => x.k === 'l');
    if (l) l.rows.unshift({ n: v[0], s: b.fields.slice(1, 3).map((f, i) => (f.l.includes('£') ? '£' + v[i + 1] : v[i + 1])).join(' · '), p: 'New', c: 'o' });
    const g = P.id === 'ra.dashboard.targets' && P.blocks.find(x => x.k === 'h'); if (g) g.rows.push({ l: `${v[0]}, ${v[1]}`, p: 0, s: '£0 of £' + v[2] });
    redraw();
  };
  if (!open) return <View><Good t={S.flash[k]} /><Btn t={'+ ' + b.t} kind="soft" style={{ marginBottom: 13 }} on={() => { S.flash = {}; setOpen(true); }} /></View>;
  return <Card><H2>{b.t}</H2><Form fields={b.fields} button={b.b} send={send} cancel={() => setOpen(false)} /></Card>;
}
// Two pages have a search that really looks through the list below it.
const FINDS = { 'ra.invoices.index': v => v[0], 'ra.w101.devices.index': v => v[0].slice(-4) };
function Ask({ P, b, k }) {
  const send = v => {
    let msg = b.d;
    if (FINDS[P.id]) { const l = list(P.id); l.find = FINDS[P.id](v).toLowerCase().trim(); const n = l.rows.filter(r => (r.n + r.s).toLowerCase().includes(l.find)).length; msg = n ? n + ' found' : 'Nothing found. Try a name or the last 4 numbers.'; }
    S.flash = { [k]: msg }; redraw();
  };
  return <Card><H2>{b.t}</H2><Good t={S.flash[k]} /><Form fields={b.fields} button={b.b} send={send} /></Card>;
}
function Sheet({ b }) {
  const [rows, setRows] = useState(b.rows);
  b.rows = rows; b.more = () => setRows(r => [...r, b.cols.map(() => '')]);
  const set = (i, j) => x => setRows(r => r.map((y, n) => (n === i ? y.map((z, m) => (m === j ? x : z)) : y)));
  return <Card><H2>{b.t}</H2><TurnHint cols={b.cols.length} /><Table cols={b.cols} rows={rows.map((r, i) => [r[0] || 'Line ' + (i + 1), ...r.slice(1)])} height={56} cell={(i, j, v) => <TextInput value={rows[i][j]} onChangeText={set(i, j)} accessibilityLabel={(rows[i][0] || 'Line ' + (i + 1)) + ', ' + b.cols[j]} style={[input, { minHeight: 42, paddingVertical: 6, fontSize: 16 }]} />} /></Card>;
}

function Block({ P, b, k }) {
  if (b.k === 'c') { const C = SCREENS[b.c]; return <C a={b.a} P={P} />; }
  if (b.k === 's') return <Stats>{b.items.map(x => <Stat key={x.l} l={x.l} v={x.v} h={x.h} />)}</Stats>;
  if (b.k === 'n') return <Muted style={{ marginHorizontal: 2, marginBottom: 13 }}>{b.t}</Muted>;
  if (b.k === 'k') return <Card><H2>{b.t}</H2>{b.rows.map(([l, v]) => (/^\d$/.test(l) ? <View key={l} style={{ flexDirection: 'row', gap: 10, paddingVertical: 6 }}><T b color={c.deep}>{l}</T><T style={{ flex: 1 }}>{v}</T></View> : <Fact key={l} l={l} v={v} />))}</Card>;
  if (b.k === 'h') return <Card><H2>{b.t}</H2>{b.rows.map(r => <Bar key={r.l} {...r} />)}</Card>;
  if (b.k === 'g') return <Card><H2>{b.t}</H2><TurnHint cols={b.cols.length} /><Table cols={b.cols} rows={b.rows} /></Card>;
  if (b.k === 'e') return <Sheet b={b} />;
  if (b.k === 'b') return <View><Btns>{b.items.map((x, i) => <Btn key={x.t} t={x.t} kind={i ? 'soft' : 'main'} on={act(() => { const tell = m => { S.flash = { [k]: m }; }; if (x.t === 'Add another line') { P.blocks.find(y => y.k === 'e').more(); return; } if (!follow(x.d, tell)) tell(x.d); })} />)}</Btns><Good t={S.flash[k]} /></View>;
  if (b.k === 'w') return <Card><H2>{b.t}</H2>{b.rows.map((r, i) => <Toggle key={r.n} first={!i} n={r.n} s={r.h} v={r.on} on={act(() => { r.on = !r.on; })} />)}</Card>;
  if (b.k === 'l') return <List P={P} b={b} />;
  return b.k === 'a' ? <Add P={P} b={b} k={k} /> : <Ask P={P} b={b} k={k} />;
}
const WIDE = /^[scngeb]$/;
export const blocks = P => P.blocks.map((b, i) => { const x = <Block key={P.id + i} P={P} b={b} k={P.id + ':' + i} />; return WIDE.test(b.k) ? <Full key={P.id + i}>{x}</Full> : x; });

export function Opened({ a }) {
  const [id, name] = a.split('|'), P = PAGES[id], D = detail(id, name), row = P.blocks.flatMap(b => (b.k === 'l' ? b.rows : [])).find(r => r.n === name);
  return <Cols><Card><T b="800" size={20}>{name}</T>{row && row.s ? <Muted style={{ marginTop: 3 }}>{row.s}</Muted> : null}{row && row.p ? <View style={{ marginTop: 9, flexDirection: 'row' }}><Pill t={row.p} tone={row.c} /></View> : null}</Card>{D ? blocks({ ...D, name }) : null}</Cols>;
}

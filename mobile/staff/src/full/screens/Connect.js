import React from 'react';
import { View } from 'react-native';
import { S, act, canConnect, go, openDrive, say, sheet, shut, useShop } from '../shop';
import { CONN, PRODUCTS, STAFF, priceTabs } from '../sample';
import { K, shopName } from '../kind';
import { docName } from './Reports';
import { AskSheet, CameraSheet, FormSheet, Head } from '../sheets';
import { Btn, Btns, Card, Cols, Form, Full, Good, H2, Li, Muted, Pill, Stack, T } from '../kit';

const set = (n, on) => { S.conn[n] = on; if (n.startsWith('Google Drive')) S.drive = on; say(n + (on ? ' is connected' : ' is disconnected')); };
const Ask = ({ n }) => <View><Head t={'Connect ' + n} /><Muted style={{ marginBottom: 12 }}>You sign in on their own page. We never see your password.</Muted><Stack><Btn t="Continue" on={act(() => { shut(); set(n, true); })} /><Btn t="Not now" kind="light" on={act(shut)} /></Stack><Muted style={{ marginTop: 12 }}>This test version does not open a real account.</Muted></View>;
export const connect = n => sheet(Ask, { n });
const cut = n => sheet(AskSheet, { t: 'Disconnect ' + n + '?', yes: 'Yes, disconnect', no: 'Stay connected', send: () => set(n, false) });
const One = ({ x }) => <View><Head t={x[0]} s={x[1]} /><Good t="Connected" /><Stack>{x[2] ? <Btn t="Open settings" on={act(() => go(x[2]))} /> : <Btn t="Test it" on={act(() => { shut(); say(x[0] + ' is working'); })} />}<Btn t="Disconnect" kind="danger" on={act(() => cut(x[0]))} /></Stack></View>;
const Conn = ({ x, first }) => <Li first={first} n={x[0]} s={x[1]} right={<Pill t={S.conn[x[0]] ? 'Connected' : 'Connect'} tone={S.conn[x[0]] ? 'o' : 'i'} />} on={act(() => (S.conn[x[0]] ? sheet(One, { x }) : connect(x[0])))} />;

export function Connectors() {
  useShop();
  if (!canConnect()) return <Card><H2>Connectors are for Sam</H2><Muted style={{ marginBottom: 12 }}>Ask Sam if you need to connect something.</Muted><Btn t="Ask Sam" kind="soft" on={act(() => say('Sam has been asked'))} /></Card>;
  const can = STAFF.filter(s => s.on).map(s => s.n);
  return <Cols><Full>{S.as === 'owner' ? <Card><Li first n="Who can open Connectors" s={can.length ? 'You and ' + can.join(', ') : 'Only you'} on={act(() => go('ra.w118.access.index'))} /></Card> : <Good t="Sam lets you open Connectors." />}</Full>{CONN.map(([g, l]) => <Card key={g}><H2>{g}</H2>{l.map((x, i) => <Conn key={x[0]} x={x} first={!i} />)}</Card>)}</Cols>;
}
export function Google() { useShop(); return <Card><H2>sam@example.co.uk</H2>{CONN[0][1].map((x, i) => <Conn key={x[0]} x={x} first={!i} />)}</Card>; }
export function Drive() {
  useShop();
  if (!S.drive) return <Card><H2>Connect Google Drive</H2><Muted style={{ marginBottom: 12 }}>We make one folder in your Drive for reports, prices, stock and photos. We can only open files we made and photos you pick.</Muted><Btn t="Connect Google Drive" on={act(() => connect('Google Drive and Sheets'))} /></Card>;
  return <Cols><Card><H2>Connected</H2><Muted>sam@example.co.uk · folder "{shopName()} POS" · last read 4 minutes ago</Muted><Btns style={{ marginTop: 12, marginBottom: 0 }}><Btn small kind="soft" t="Read it now" on={act(() => say('Google Drive is up to date'))} /><Btn small kind="danger" t="Disconnect" on={act(() => cut('Google Drive and Sheets'))} /></Btns></Card>
    <Card><H2>Files</H2><Li first n="Reports" s="See only, updated every hour" on={act(() => go('ra.reports'))} />{priceTabs().map(([k]) => <Li key={k} n={docName('prices:' + k)} s="Change a price here or in the sheet" on={act(() => openDrive('prices:' + k))} />)}<Li n="Stock" s="Change a number here or in the sheet" on={act(() => openDrive('stock'))} /><Li n="Import photos from Drive" s="Named by SKU or barcode" on={act(() => say('6 photos imported'))} /></Card>
    <Card><H2>Waiting for your yes</H2>{S.gok ? <Muted>Nothing is waiting.</Muted> : <><T b>{K.rep || K.parts ? 'iPhone 14 battery' : 'iPhone 14 wallet case'}</T><Muted style={{ marginBottom: 10 }}>The sheet says £6.90. The POS says £69.</Muted><Btns style={{ marginBottom: 0 }}>{['Keep £69', 'Use £6.90'].map((t, i) => <Btn key={t} small kind={i ? 'light' : 'soft'} t={t} on={act(() => { S.gok = true; say(i ? 'Changed to £6.90' : 'Kept at £69'); })} />)}</Btns></>}</Card></Cols>;
}
export function Terminals() {
  useShop();
  const L = S.machines ||= [['SumUp Solo, front counter', 'High Street', 'Ready', 'o']];
  const Test = ({ m }) => <View><Head t={m[0]} s={m[1]} /><Stack><Btn t="Send a test payment" on={act(() => { shut(); say('Test payment worked'); })} /><Btn t="Remove" kind="danger" on={act(() => { L.splice(L.indexOf(m), 1); shut(); say('Card machine removed'); })} /></Stack></View>;
  return <Cols><Card><H2>Your card machines</H2>{L.map((m, i) => <Li key={m[0] + i} first={!i} n={m[0]} s={m[1]} right={<Pill t={m[2]} tone={m[3]} />} on={act(() => sheet(Test, { m }))} />)}<Li n="Tap to Pay on this phone" s="Customers tap their card on your phone" right={<Pill t="Off" tone="w" />} on={act(() => say('Needs Stripe and approval from Apple first'))} /><Li n="Bluetooth card reader" s="Stripe reader" right={<Pill t="Off" tone="w" />} on={act(() => say('Needs Stripe switched on first'))} /></Card><Card><H2>Add a card machine</H2><Good t={S.flash.term} /><Form fields={[{ l: 'Make', v: 'SumUp^Worldpay^Dojo^Square^Stripe' }, { l: 'Branch', v: 'High Street^Market Hall' }]} button="Find it" send={act(v => { L.push([v[0] + ' card machine', v[1], 'Ready', 'o']); S.flash = { term: `Found: ${v[0]}. Tap it above to send a test payment.` }; })} /></Card></Cols>;
}
export function Printers() {
  useShop();
  const L = S.printers ||= [['Receipt printer', 'Counter printer · Bluetooth · 80 mm'], ['Label printer', 'Zebra · Bluetooth']];
  const One2 = ({ p }) => <View><Head t={p[0]} s={p[1]} /><Stack><Btn t="Print a test" on={act(() => { shut(); say(p[0] + ': test printed'); })} /><Btn t="Change" kind="soft" on={act(() => sheet(FormSheet, { t: p[0], fields: p[0].startsWith('Label') ? [{ l: 'Label language', v: 'ZPL (Zebra)^TSPL (TSC, Xprinter)' }, { l: 'Label size', v: '50 × 25 mm^40 × 30 mm' }] : [{ l: 'Paper width', v: '80 mm^58 mm' }, { l: 'Open the drawer after cash sales', v: 'Yes^No' }], button: 'Save', send: v => { p[1] = p[1].split(' · ').slice(0, 2).join(' · ') + ' · ' + v[0]; say('Saved'); } }))} /><Btn t="Forget this printer" kind="danger" on={act(() => { L.splice(L.indexOf(p), 1); shut(); say('Printer forgotten'); })} /></Stack></View>;
  const Find = () => <View><Head t="Printers near you" s="Sample printers" />{['Epson TM-m30', 'Star mC-Print3', 'Xprinter XP-420B'].map((n, i) => <Li key={n} first={!i} n={n} s="Bluetooth" on={act(() => { L.push([n, 'Bluetooth · 80 mm']); shut(); say(n + ' is ready'); })} />)}</View>;
  return <Cols><Card><H2>Printers</H2>{L.map((p, i) => <Li key={p[0] + i} first={!i} n={p[0]} s={p[1]} right={<Pill t="Ready" tone="o" />} on={act(() => sheet(One2, { p }))} />)}<Btn t="Find a Bluetooth printer" kind="soft" style={{ marginTop: 8 }} on={act(() => sheet(Find))} /></Card><Card><H2>Cash drawer and scanner</H2><Li first n="Open the cash drawer" s="Works through the receipt printer" on={act(() => say('The drawer opened'))} /><Li n="Scan a barcode" s="Uses this phone's camera" on={act(() => sheet(CameraSheet, { scan: true, send: () => say('Scanned: ' + (PRODUCTS.find(p => p.id === 3) || PRODUCTS[0]).n) }))} /></Card></Cols>;
}

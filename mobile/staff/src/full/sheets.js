import React, { useRef, useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { BRANCHES, S, act, go, mayOpen, redraw, say, sheet, shut, useShop } from './shop';
import { Btn, Btns, Form, Icon, IconBtn, Li, Muted, Pick, Stack, T, c } from './kit';
import { PRODUCTS, TICKETS } from './sample';
import { K } from './kind';
import { DESK } from './desk.data';

export function SheetHost() {
  useShop();
  if (!S.sheet) return null;
  const { C, props } = S.sheet, land = S.land;
  return (
    <View style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, zIndex: 6, flexDirection: land ? 'row' : 'column' }}>
      <Pressable accessibilityLabel="Close" onPress={act(shut)} style={{ flex: 1, minHeight: 60, backgroundColor: 'rgba(18,44,73,.55)' }} />
      <View accessibilityViewIsModal role="dialog" aria-modal style={[{ backgroundColor: '#fff' }, land ? { width: 380 } : { maxHeight: '86%', marginTop: -20, borderTopLeftRadius: 22, borderTopRightRadius: 22 }]}>
        <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, paddingBottom: 24 }}><C {...props} /></ScrollView>
      </View>
    </View>
  );
}
export const Head = ({ t, s }) => <View style={{ flexDirection: 'row', gap: 10, marginBottom: 12, alignItems: 'flex-start' }}><View style={{ flex: 1 }}><T b="800" size={20} accessibilityRole="header">{t}</T>{s ? <Muted style={{ marginTop: 3 }}>{s}</Muted> : null}</View><IconBtn icon="x" label="Close" on={act(shut)} /></View>;

export const PickSheet = ({ t, s, list, pick }) => <View><Head t={t} s={s} />{list.map((x, i) => <Li key={i} first={!i} n={x[0]} s={x[1]} on={act(() => { shut(); pick(x[2] ?? x[0]); })} />)}</View>;
export const FormSheet = ({ t, s, fields, button, send }) => <View><Head t={t} s={s} /><Form fields={fields} button={button} send={v => { shut(); send(v); redraw(); }} /></View>;
export const AskSheet = ({ t, s, yes, no = 'Keep it', send }) => <View><Head t={t} s={s} /><Stack><Btn t={yes} kind="danger" on={act(() => { shut(); send(); })} /><Btn t={no} kind="light" on={act(shut)} /></Stack></View>;
export const TellSheet = ({ t, s, ok = 'OK' }) => <View><Head t={t} s={s} /><Btn t={ok} on={act(shut)} /></View>;
export const CallSheet = ({ n, ph = '01632 960141', after }) => <View><Head t={'Call ' + n} s={ph} /><Muted style={{ marginBottom: 12 }}>The finished app opens your phone's dialler here. This test version does not call anyone.</Muted><Stack><Btn t="Mark as called" icon="tick" on={act(() => { shut(); say('Marked as called'); if (after) after(); })} /><Btn t="Not now" kind="light" on={act(shut)} /></Stack></View>;
export const web = () => sheet(TellSheet, { t: 'Opens on the website', s: 'Billing stays on the Repair Access website. The finished app opens it in your browser. This test version does not.' });

// The camera, for photos and barcodes. The test version shows the frame and gives a sample result.
export function CameraSheet({ scan, what, send }) {
  const [shot, setShot] = useState(false);
  return (
    <View><Head t={scan ? 'Scan' : 'Take a photo'} s={what} />
      <View style={{ height: 230, borderRadius: 16, backgroundColor: '#14263b', alignItems: 'center', justifyContent: 'center', marginBottom: 12 }}>
        <View style={{ width: scan ? 230 : 170, height: scan ? 100 : 170, borderWidth: 3, borderRadius: 14, borderColor: shot ? '#6fdc9f' : '#fff', alignItems: 'center', justifyContent: 'center' }}><Icon name={shot ? 'tick' : scan ? 'bars' : 'cam'} size={48} color={shot ? '#6fdc9f' : '#9db4cc'} /></View>
        <T size={13} color="#d5e2ef" style={{ marginTop: 10, textAlign: 'center' }}>{shot ? 'Sample photo taken' : scan ? 'Hold the barcode inside the frame' : 'The camera shows here in the app'}</T>
      </View>
      <Stack>{scan ? <Btn t="Scan a sample barcode" on={act(() => { shut(); send(); })} /> : shot ? <><Btn t="Use this photo" on={act(() => { shut(); send(); })} /><Btn t="Take it again" kind="light" on={() => setShot(false)} /></> : <Btn t="Take the photo" icon="cam" on={() => setShot(true)} />}</Stack>
    </View>
  );
}
export const FileSheet = ({ send }) => <View><Head t="Choose a file" s="Spreadsheets and CSV files" />{['stock-january.xlsx', 'supplier-list.csv', 'Choose from Google Drive'].map((f, i) => <Li key={f} first={!i} n={f} s={i < 2 ? 'Sample file on this phone' : 'Files in your Drive'} on={act(() => { shut(); send(); })} />)}</View>;

export function SignSheet({ who, t = 'Sign here', send }) {
  const [path, setPath] = useState(''); const cur = useRef('');
  const at = e => `${Math.round(e.nativeEvent.locationX)} ${Math.round(e.nativeEvent.locationY)}`;
  return (
    <View><Head t={t} s={who + ', use your finger'} />
      <View accessibilityLabel="Signature box" onStartShouldSetResponder={() => true} onResponderTerminationRequest={() => false}
        onResponderGrant={e => { cur.current += ` M${at(e)}`; setPath(cur.current); }} onResponderMove={e => { cur.current += ` L${at(e)}`; setPath(cur.current); }}
        style={{ height: 170, borderWidth: 1.5, borderColor: '#a9b8c8', borderRadius: 14, backgroundColor: '#fbfdff', marginBottom: 12, touchAction: 'none', userSelect: 'none' }}>
        <View pointerEvents="none" style={{ flex: 1 }}><Svg width="100%" height="100%"><Path d={path || 'M0 0'} stroke={c.dark} strokeWidth={2.6} fill="none" strokeLinecap="round" strokeLinejoin="round" /></Svg></View>
      </View>
      <Btns><Btn t="Save signature" off={!path} on={act(() => { shut(); send(); })} /><Btn t="Clear" kind="light" off={!path} on={() => { cur.current = ''; setPath(''); }} /></Btns>
    </View>
  );
}
export function PinSheet() {
  const [pin, setPin] = useState(''); const [one, setOne] = useState(null); const [err, setErr] = useState('');
  const key = d => { setErr(''); const p = (pin + d).slice(0, 4); if (p.length < 4) return setPin(p); setPin(''); if (!one) return setOne(p); if (one !== p) { setOne(null); return setErr('Those did not match. Start again.'); } shut(); say('Your new PIN is saved'); redraw(); return null; };
  return (
    <View><Head t={one ? 'Type it again' : 'New 4-digit PIN'} s={err || 'Pick one that is easy for you and hard to guess'} />
      <View accessibilityLabel={pin.length + ' of 4 typed'} style={{ flexDirection: 'row', justifyContent: 'center', gap: 16, marginBottom: 18 }}>{[0, 1, 2, 3].map(i => <View key={i} style={{ width: 16, height: 16, borderRadius: 8, borderWidth: 2, borderColor: c.brandDark, backgroundColor: i < pin.length ? c.brandDark : '#fff' }} />)}</View>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', maxWidth: 280, alignSelf: 'center' }}>{['1', '2', '3', '4', '5', '6', '7', '8', '9', '', '0', '⌫'].map((d, i) => <View key={i} style={{ width: '33.33%', padding: 5 }}>{d ? <Btn t={d} kind="light" off={d === '⌫' && !pin} on={() => (d === '⌫' ? setPin(pin.slice(0, -1)) : key(d))} /> : null}</View>)}</View>
    </View>
  );
}

export const TicketPick = send => sheet(PickSheet, { t: 'Which repair?', list: TICKETS.filter(t => !/Completed|Cancelled/.test(t.s)).map(t => [`#${t.id} · ${t.d}`, t.c + ' · ' + t.s, t.id]), pick: send });

export const BranchSheet = () => <View><Head t="Where are you working?" s="The figures and stock change with the branch." />{BRANCHES.map((b, i) => <Pick key={b} first={!i} n={b} s={i ? '10 to 5' : '9 to 6'} picked={S.branch === i} onPick={act(() => { S.branch = i; shut(); say('You are working at ' + b); })} />)}{mayOpen('ra.branches') ? <Btn t="All branches" kind="light" style={{ marginTop: 10 }} on={act(() => go('ra.branches'))} /> : null}</View>;
const DashAlerts = () => <>{DESK.orders.filter(o => o.st === 'Pending').slice(0, 2).map(o => <Li key={o.id} n={'New order ' + o.id} s={`${o.n} · ${o.when}`} on={act(() => go('ra.spt.orders'))} />)}{DESK.verify.filter(v => v.st === 'Pending').slice(0, 2).map(v => <Li key={v.n} n={v.n + ' wants to join'} s="Approve it and choose a price list" on={act(() => go('ra.spt.business-verification'))} />)}{DESK.logins.filter(v => v.st === 'Pending').slice(0, 1).map(v => <Li key={v.n} n={v.n + ' has a new device'} s={v.dev + ', waiting for your yes'} on={act(() => go('ra.spt.device-logins'))} />)}</>;
export const AlertsSheet = () => <View><Head t="Alerts" />{K.rep ? <Li first n="New repair: iPhone 13" s={TICKETS.find(t => t.id === 2051).c + ' · 9:12'} on={act(() => go('ticket', 2051))} /> : null}<Li first={!K.rep} n={'Low stock: ' + (PRODUCTS.find(p => !p.imei && p.q[0] === 1) || PRODUCTS[0]).n} s="1 left at High Street" on={act(() => go('ra.stock.index'))} />{K.dash ? <DashAlerts /> : <Li n="New website order W-311" s="Grace · collect" on={act(() => go('ra.storefront.inbox'))} />}{S.as === 'owner' && mayOpen('ra.marketing.page_help') ? <Li n="Can we work on your Facebook?" s="A post needs your yes" on={act(() => go('ra.marketing.page_help'))} /> : null}<Btn t="Choose which alerts you get" kind="light" style={{ marginTop: 10 }} on={act(() => go('ra.notifications.settings'))} /></View>;

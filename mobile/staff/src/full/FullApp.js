import React, { useEffect, useRef } from 'react';
import { BackHandler, Platform, Pressable, ScrollView, View, useWindowDimensions } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import { BRANCHES, S, act, back, mayOpen, redraw, sheet, startAddress, inShop, tab, top, useShop, who } from './shop';
import { PAGES, groupName } from './pages';
import { Opened, blocks } from './Page';
import { AlertsSheet, BranchSheet, SheetHost } from './sheets';
import { Computer, Deal, Group, NotHere, OwnerOnly } from './screens/Home';
import { TypeSheet } from './screens/Shop';
import { shopName } from './kind';
import { tabs } from './look';
import { badge } from './screens/Desk';
import { Ticket } from './screens/Repairs';
import { BuyIn } from './screens/Till';
import { Customer } from './screens/Stock';
import { Doc, Report } from './screens/Reports';
import { lookAs } from './screens/Team';
import { REPORTS } from './sample';
import SignIn from './SignIn';
import { view } from './colours';
import { Btn, Cols, Grow, H1, Icon, IconBtn, Muted, Row, T, c } from './kit';

// The full POS app: every page of the web POS, with a made-up shop and no server behind it yet.
startAddress();

function screen() {
  const { p, a } = top(), P = PAGES[p];
  if (!inShop(p)) return [P ? P.name : 'Not in your app', <NotHere />];
  if (p === 'deal') return ['Buy and sell', <Deal />];
  if (p === 'sellin') return ['Sell: buy a phone in', <BuyIn />];
  if (p === 'ticket') return ['Ticket #' + a, <Ticket a={a} />];
  if (p === 'customer') return ['Customer', <Customer a={a} />];
  if (p === 'group') return [groupName(a), <Group a={a} />];
  if (p === 'report') return [(REPORTS.find(r => r.id === a) || REPORTS[0]).n, <Report a={a} />];
  if (p === 'doc') return ['Google Drive', <Doc a={a} />];
  if (p === 'open') return [PAGES[a.split('|')[0]].name, <Opened a={a} />];
  if (P.state === 'w') return [P.name, <Computer P={P} />];
  if (!mayOpen(p) && p !== 'ra.integrations') return [P.name, <OwnerOnly P={P} />];
  return [P.name, <Cols>{blocks(P)}</Cols>];
}

function Main() {
  useShop();
  const at = top(), root = S.stack.length === 1, [title, body] = screen(), land = S.land, scroll = useRef(null), key = `${at.p}|${at.a ?? ''}|${S.till.step}|${S.dev.step}|${S.book.step}`;
  useEffect(() => { if (scroll.current) scroll.current.scrollTo({ y: 0, animated: false }); }, [key]);
  useEffect(() => { if (Platform.OS === 'web' && typeof document !== 'undefined') document.title = title + ' · Repair Access'; }, [title]);
  const nav = <View accessibilityRole="tablist" style={[{ backgroundColor: '#fff', borderColor: c.stroke }, land ? { width: 84, borderRightWidth: 1, justifyContent: 'space-around' } : { flexDirection: 'row', borderTopWidth: 1, paddingVertical: 4 }]}>
    {tabs(S.layout).map(([p, t, icon]) => { const n = badge(p), on = S.stack[0].p === p || (t === 'Approvals' && S.stack[0].p === 'ra.spt.device-logins') || (t === 'Prices' && /^ra\.grid\./.test(S.stack[0].p)), col = on ? c.deep : '#566a80'; return <Pressable key={p} accessibilityRole="tab" accessibilityState={{ selected: on }} aria-selected={on} onPress={act(() => { if (p === 'ra.all-pages') S.q = ''; tab(p); })} style={{ flexGrow: land ? 0 : 1, flexBasis: land ? 'auto' : 0, alignItems: 'center', gap: 3, minHeight: 48, justifyContent: 'center' }}><View><Icon name={icon} color={col} />{n ? <View style={{ position: 'absolute', left: 14, top: -5, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: '#c62f33', alignItems: 'center', paddingHorizontal: 4 }}><T b size={11.5} color="#fff" style={{ lineHeight: 18 }}>{n}</T></View> : null}</View><T b size={11.5} color={col}>{t}</T></Pressable>; })}</View>;
  return (
    <View style={{ flex: 1, backgroundColor: c.bg }}>
      <Row style={{ gap: 8, backgroundColor: c.bar, borderBottomWidth: 1, borderColor: c.bar === '#ffffff' ? c.stroke : c.bar, minHeight: land ? 50 : 60, paddingLeft: root ? 16 : 10, paddingRight: 10 }}>
        {root ? <Pressable accessibilityRole="button" accessibilityLabel={`${BRANCHES[S.branch]}. Change branch`} onPress={act(() => sheet(BranchSheet))} style={{ flex: 1, minWidth: 0, minHeight: 44, justifyContent: 'center' }}><T b="800" size={16} color={c.barInk} numberOfLines={1}>{shopName()}</T><T size={13} color={c.bar === '#ffffff' ? c.muted : c.barInk}>{BRANCHES[S.branch]} ▾ · {who()}</T></Pressable>
          : <><IconBtn icon="back" label="Back" on={act(back)} /><Grow><T b="800" size={17} color={c.barInk} numberOfLines={2} accessibilityRole="header">{title}</T></Grow></>}
        <IconBtn icon="find" label="Find a page" on={act(() => { S.q = ''; tab('ra.all-pages'); if (Platform.OS === 'web') setTimeout(() => { const f = document.getElementById('find'); if (f) f.focus(); }, 60); })} /><IconBtn icon="bell" label="Alerts" dot on={act(() => sheet(AlertsSheet))} />
      </Row>
      {S.as === 'staff' ? <Row style={{ backgroundColor: '#fff4df', paddingHorizontal: 16, paddingVertical: 6 }}><T b size={13} color="#6d4e0b" style={{ flex: 1 }}>Looking as Alex, a manager</T><Btn small kind="light" t="Back to Sam" on={act(() => lookAs('owner'))} /></Row> : null}
      <View style={{ flex: 1, flexDirection: land ? 'row' : 'column', minHeight: 0 }}>
        {land ? nav : null}
        <ScrollView key={key} ref={scroll} style={{ flex: 1 }} contentContainerStyle={{ padding: 16, paddingBottom: 26, flexGrow: 1 }} keyboardShouldPersistTaps="handled">{root && at.p !== 'ra.pos' ? <H1 style={{ marginBottom: 12 }}>{title}</H1> : null}{React.cloneElement(body, { key })}</ScrollView>
        {land ? null : nav}
      </View>
      {S.toast ? <View pointerEvents="none" accessibilityRole="alert" style={{ position: 'absolute', left: land ? 100 : 16, right: 16, bottom: land ? 14 : 74, backgroundColor: c.dark, borderRadius: 12, padding: 13, zIndex: 9 }}><T b="600" color="#fff">{S.toast}</T></View> : null}
      <SheetHost />
    </View>
  );
}

// On a computer the app sits in a phone, with buttons under it to turn it. On a phone it fills the screen.
export default function FullApp() {
  useShop();
  const { width, height } = useWindowDimensions(), desk = Platform.OS === 'web' && width >= 700 && height >= 480, land = desk ? !!S.turned : width > height;
  S.land = view.land = land;
  useEffect(() => { const h = BackHandler.addEventListener('hardwareBackPress', () => { const did = back(); redraw(); return did; }); return () => h.remove(); }, []);
  const app = S.signedIn ? <Main /> : <SignIn />;
  if (!desk) return <SafeAreaProvider><StatusBar style="dark" /><SafeAreaView style={{ flex: 1, backgroundColor: '#fff' }}>{app}</SafeAreaView></SafeAreaProvider>;
  const W = land ? Math.min(900, width - 30) : 390, H = land ? Math.min(412, height - 90) : Math.min(844, height - 90);
  return (
    <View style={{ flex: 1, backgroundColor: '#d5e4f4', alignItems: 'center', justifyContent: 'center', gap: 14 }}>
      <View style={{ width: W, height: H, borderRadius: 30, overflow: 'hidden', backgroundColor: '#fff', boxShadow: '0 20px 60px rgba(30,68,118,.28)' }}>{app}</View>
      <View style={{ flexDirection: 'row', gap: 10 }}><Btn small kind="light" t="See another shop's app" on={act(() => { S.signedIn = true; sheet(TypeSheet); })} /><Btn small kind="light" t={land ? 'Turn it upright' : 'Turn it sideways'} on={act(() => { S.turned = !S.turned; })} /><Btn small kind="light" t={S.as === 'owner' ? 'Look as a manager' : 'Look as the owner'} on={act(() => { S.signedIn = true; lookAs(S.as === 'owner' ? 'staff' : 'owner'); })} /><Btn small kind="light" t="Start again" on={() => { try { window.history.replaceState(null, '', window.location.search + '#'); } catch (e) { /* some frames do not allow it */ } window.location.reload(); }} /></View>
    </View>
  );
}

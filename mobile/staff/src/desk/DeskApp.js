import React, { useCallback, useEffect, useRef, useState } from 'react';
import { AppState, BackHandler, Pressable, RefreshControl, ScrollView, View, useWindowDimensions } from 'react-native';
import * as api from '../api';
import * as push from '../push';
import * as offline from '../offline';
import { DASH_LOOK, setLook, view } from '../full/colours';
import { Bad, Btn, Grow, H1, Icon, IconBtn, Li, Muted, Row, Strip, T, c } from '../full/kit';
import { EvaButton } from '../web/WithEva';
import { Desk, Go, Home, List, Menu, Prices, Push, waiting } from './screens';

// The approved app for a shop with its own customer app, working on that shop's real dashboard through the POS
// (/api/v1/staff/desk). The look is the one in src/full; none of its made-up records are used here.
const TABS = [['home', 'Home', 'home'], ['orders', 'Orders', 'cart'], ['verify', 'Approvals', 'tick'], ['prices', 'Prices', 'tag'], ['menu', 'Menu', 'menu']];
const TITLES = { orders: 'Orders', verify: 'New shops to approve', logins: 'New devices to let in', prices: 'Prices', menu: 'Menu', people: 'App customers', tickets: 'Support tickets', push: 'Push notifications' };
export const LISTS = [['products', 'Products in your app', 'box'], ['accessory-products', 'Accessories in your app', 'box'], ['price-lists', 'Your price lists', 'tag'], ['website-pricing', 'Website prices', 'globe'], ['delivery-types', 'Delivery types', 'truck'], ['referrals', 'Referral program', 'user'], ['brands', 'Brands', 'grid'], ['devices', 'Device families', 'grid'],
  ['models', 'Models', 'grid'], ['accessory-categories', 'Accessory categories', 'grid'], ['app-content', 'App pages', 'phone'], ['ads', 'Banner in the app', 'horn'], ['users', 'Dashboard users', 'team'], ['roles', 'Dashboard roles', 'team']];

export default function DeskApp({ ctx, setup, pages, onError, onEva }) {
  const { width, height } = useWindowDimensions();
  view.land = width > height; setLook(DASH_LOOK);
  const [stack, setStack] = useState([{ p: 'home' }]), [sheet, setSheet] = useState(null), [toast, setToast] = useState(null), [busy, setBusy] = useState(false);
  const [desk, setDesk] = useState(null), [err, setErr] = useState(null), [loading, setLoading] = useState(false), [tick, setTick] = useState(0);
  const at = stack[stack.length - 1], root = stack.length === 1, land = view.land, alive = useRef(true), sending = useRef(false), timer = useRef(null);
  useEffect(() => { alive.current = true; return () => { alive.current = false; clearTimeout(timer.current); setLook(); }; }, []);

  const load = useCallback(async quiet => {
    if (!quiet) setLoading(true);
    try { const d = await api.desk(); if (alive.current) { setDesk(d); setErr(null); } } catch (e) { onError(e); if (alive.current) setErr(e.message); }
    if (alive.current) setLoading(false);
  }, [onError]);
  // New orders and approvals show by themselves: every minute while the app is open, and at once when it is opened again.
  useEffect(() => {
    load();
    const t = setInterval(() => { if (AppState.currentState === 'active' || !AppState.currentState) load(true); }, 60000);
    const s = AppState.addEventListener('change', x => { if (x === 'active') load(true); });
    return () => { clearInterval(t); s.remove(); };
  }, [load]);
  useEffect(() => { push.register(ctx.app && ctx.app.push_project_id); offline.syncAll().catch(() => {}); }, [ctx.app && ctx.app.push_project_id]);

  const go = {
    desk, setup, tick, busy,
    to: (p, a) => { setSheet(null); setStack(s => (s[s.length - 1].p === p && s[s.length - 1].a === a ? s : [...s, { p, a }])); },
    swap: p => { setSheet(null); setStack(s => [...s.slice(0, -1), { p }]); },
    sheet: (C, props) => { setToast(null); setSheet({ C, props: props || {} }); }, shut: () => setSheet(null),
    say: t => { setToast(t); clearTimeout(timer.current); timer.current = setTimeout(() => setToast(null), 3200); },
    // Every change goes through here: one at a time, and it only says "saved" after the POS has said so.
    send: async (action, id, body, done, { keep } = {}) => {
      if (sending.current) return false;
      sending.current = true; setBusy(true); let ok = false;
      try { await api.deskDo(action, id, body); ok = true; if (!keep) setSheet(null); go.say(done); setTick(n => n + 1); await load(true); }
      catch (e) { onError(e); go.say(e.message); }
      sending.current = false; if (alive.current) setBusy(false);
      return ok;
    },
    fail: onError,
  };
  const back = useCallback(() => { if (sheet) { setSheet(null); return true; } if (stack.length > 1) { setStack(s => s.slice(0, -1)); return true; } return false; }, [sheet, stack.length]);
  useEffect(() => { const h = BackHandler.addEventListener('hardwareBackPress', back); return () => h.remove(); }, [back]);

  const own = pages.find(x => x[0] === at.p), list = LISTS.find(x => x[0] === at.p), title = own ? own[1] : list ? list[1] : TITLES[at.p] || setup.shop;
  const branch = ctx.branches.find(b => b.id === ctx.active_branch_id), needs = { orders: desk && waiting.orders(desk), verify: desk && waiting.verify(desk) + waiting.logins(desk) };
  const body = at.p === 'home' ? <Home pages={pages} name={setup.person.name} /> : at.p === 'prices' ? <Prices /> : at.p === 'menu' ? <Menu pages={pages} lists={LISTS} /> : at.p === 'push' ? <Push /> : list ? <List key={at.p} page={at.p} /> : <Desk key={at.p} k={at.p} q={at.a} />;
  const nav = <View accessibilityRole="tablist" style={[{ backgroundColor: '#fff', borderColor: c.stroke }, land ? { width: 84, borderRightWidth: 1, justifyContent: 'space-around' } : { flexDirection: 'row', borderTopWidth: 1, paddingVertical: 4 }]}>
    {TABS.map(([p, t, icon]) => { const n = needs[p], on = stack[0].p === p || (p === 'verify' && stack[0].p === 'logins'), col = on ? c.deep : '#566a80'; return <Pressable key={p} accessibilityRole="tab" accessibilityLabel={n ? `${t}, ${n} waiting` : t} accessibilityState={{ selected: on }} aria-selected={on} onPress={() => { setSheet(null); setStack([{ p }]); }} style={{ flexGrow: land ? 0 : 1, flexBasis: land ? 'auto' : 0, alignItems: 'center', gap: 3, minHeight: 48, justifyContent: 'center' }}>
      <View><Icon name={icon} color={col} />{n ? <View style={{ position: 'absolute', left: 14, top: -5, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: '#c62f33', alignItems: 'center', paddingHorizontal: 4 }}><T b size={11.5} color="#fff" style={{ lineHeight: 18 }}>{n}</T></View> : null}</View><T b size={11.5} color={col}>{t}</T></Pressable>; })}</View>;
  return <Go.Provider value={go}><View style={{ flex: 1, backgroundColor: c.bg }}>
    <Row style={{ gap: 8, backgroundColor: c.bar, borderBottomWidth: 1, borderColor: c.stroke, minHeight: land ? 50 : 60, paddingLeft: root ? 16 : 10, paddingRight: 10 }}>
      {root ? <Grow><T b="800" size={16} color={c.barInk} numberOfLines={1}>{setup.shop}</T><T size={13} color={c.muted} numberOfLines={1}>{[branch && branch.name, setup.person.name].filter(Boolean).join(' · ')}</T></Grow> : <><IconBtn icon="back" label="Back" on={back} /><Grow><T b="800" size={17} color={c.barInk} numberOfLines={2} accessibilityRole="header">{title}</T></Grow></>}
      <IconBtn icon="bell" label="Alerts" dot={!!(needs.orders || needs.verify)} on={() => go.sheet(Alerts)} />{onEva ? <EvaButton on={onEva} /> : null}
    </Row>
    <View style={{ flex: 1, flexDirection: land ? 'row' : 'column', minHeight: 0 }}>{land ? nav : null}
      {own ? <View style={{ flex: 1 }}>{own[3](back)}</View> : <ScrollView key={at.p + stack.length} style={{ flex: 1 }} contentContainerStyle={{ padding: 16, paddingBottom: 26, flexGrow: 1 }} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={loading} onRefresh={() => { setTick(n => n + 1); load(); }} />}>
        {setup.desk.practice ? <Strip t="Practice copy: every record is made up." /> : setup.desk.changes ? null : <Strip t="You can look at everything. Saving changes from the app is not switched on yet." />}
        {root && at.p !== 'home' ? <H1 style={{ marginBottom: 12 }}>{title}</H1> : null}
        <Bad t={err} />{err ? <Btn t="Try again" kind="light" style={{ marginBottom: 12 }} on={() => load()} /> : null}
        {desk ? body : err ? null : <Muted>Loading…</Muted>}
      </ScrollView>}{land ? null : nav}</View>
    {sheet ? <View style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, zIndex: 6, flexDirection: land ? 'row' : 'column' }}>
      <Pressable accessibilityLabel="Close" onPress={() => setSheet(null)} style={{ flex: 1, minHeight: 60, backgroundColor: 'rgba(18,44,73,.55)' }} />
      <View accessibilityViewIsModal style={[{ backgroundColor: '#fff' }, land ? { width: 380 } : { maxHeight: '86%', marginTop: -20, borderTopLeftRadius: 22, borderTopRightRadius: 22 }]}><ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, paddingBottom: 24 }}><sheet.C {...sheet.props} /></ScrollView></View></View> : null}
    {toast ? <View pointerEvents="none" accessibilityRole="alert" style={{ position: 'absolute', left: land ? 100 : 16, right: 16, bottom: land ? 14 : 74, backgroundColor: c.dark, borderRadius: 12, padding: 13, zIndex: 9 }}><T b="600" color="#fff">{toast}</T></View> : null}
  </View></Go.Provider>;
}

function Alerts() {
  const go = React.useContext(Go), d = go.desk;
  const all = d ? [...d.orders.filter(o => o.st === 'Pending').slice(0, 5).map(o => ['New order ' + o.id, `${o.n} · ${o.when}`, 'orders']), ...d.verify.filter(v => v.st === 'Pending').slice(0, 5).map(v => [v.n + ' wants to join', 'Approve it and choose a price list', 'verify']),
    ...d.logins.filter(v => v.st === 'Pending').slice(0, 5).map(v => [v.n + ' is signing in on a new device', v.dev + ' · ' + v.when, 'logins']), ...d.tickets.filter(t => t.wait).slice(0, 5).map(t => [t.subj, t.n + ' is waiting for a reply', 'tickets'])] : [];
  return <View><Row style={{ marginBottom: 8 }}><T b="800" size={20}>Alerts</T><IconBtn icon="x" label="Close" on={go.shut} /></Row>{all.map(([n, s, p], i) => <Li key={i} first={!i} n={n} s={s} on={() => go.to(p)} />)}{all.length ? null : <Muted>Nothing is waiting for you.</Muted>}</View>;
}

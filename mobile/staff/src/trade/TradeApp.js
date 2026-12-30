import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { BackHandler, KeyboardAvoidingView, Platform, Pressable, ScrollView, View } from 'react-native';
import * as api from '../api';
import * as offline from '../offline';
import * as push from '../push';
import PosPage from '../web/PosPage';
import { Btn, C, Go, Ic, IconBtn, SheetHead, T, boxFor, useGo } from './kit';
import { Alerts, Done, Home, Menu, Settings } from './home';
import { Add, Deliveries, Delivery, Kind, Move, Phone, Stock } from './stock';
import { Drafts, Return, Sale, Sales, TradeIn } from './sales';
import { AccountList, Day, Ledger, Owing, Pay } from './money';
import { Booking, Handover, New, Repairs } from './repairs';
import Scanner from './Scanner';

// The phone trader's view of the staff app (approved design, 30 Dec 2026): the same menu and places as the shop's phone pages on the web.
// Every figure and every save goes through the POS (/api/v1/staff/trade). A page not drawn here opens as the POS's own page inside the app.
const TABS = [['home', 'Home', 'home'], ['stock', 'Stock', 'box'], ['sale', 'Sell', 'cart'], ['accounts', 'Accounts', 'user'], ['menu', 'Menu', 'menu']];
const SCREENS = { home: [Home], stock: [Stock, 'Phones in stock'], kind: [Kind, a => a.name], phone: [Phone, 'Find a phone'], move: [Move, 'Move phones and add costs'], deliveries: [Deliveries, 'Deliveries'], delivery: [Delivery, a => 'Delivery ' + a], add: [Add, a => (a && a.delivery ? 'Add phones' : 'New delivery')],
  sale: [Sale, 'New bulk sale'], done: [Done, a => 'Sale ' + a.id], sales: [Sales, 'All sales'], drafts: [Drafts, 'Draft sales'], return: [Return, a => (a === 'supplier' ? 'Return to a supplier' : 'Bulk sales return')], tradein: [TradeIn, 'Trade-in'],
  repairs: [Repairs, 'Shop repairs'], repairnew: [New, 'New shop repair'], booking: [Booking, a => 'Booking ' + a], handover: [Handover, 'Hand over repairs'], accounts: [AccountList, 'Accounts'], ledger: [Ledger, 'Account'], owing: [Owing, 'Owed and owing'], pay: [Pay, a => (a && a.way === 'out' ? 'Make a payment' : 'Receive a payment')], day: [Day, 'End of day'], menu: [Menu, 'Menu'], settings: [Settings, 'Settings'] };

// Which of these screens an address of the web POS is. Anything else, or ?web=1, opens as the web page.
export function screenFor(to) {
  const [path, query = ''] = String(to).split('#')[0].split('?'), q = Object.fromEntries(query.split('&').filter(Boolean).map(x => { const [k, v = ''] = x.split('='); return [decodeURIComponent(k), decodeURIComponent(v.replace(/\+/g, ' '))]; })), n = Number((path.match(/\/(\d+)$/) || [])[1]), only = (...k) => Object.keys(q).every(x => k.includes(x));
  if (q.web) return null;
  const flat = { '/pos/phones/dashboard': ['home'], '/pos/phones/drafts': ['drafts'], '/pos/accounts/sales': ['sales'], '/pos/phones/trade-in': ['tradein'], '/pos/phones/repairs/new': ['repairnew'], '/pos/phones/returns/new/customer': ['return', 'customer'], '/pos/phones/returns/new/supplier': ['return', 'supplier'], '/pos/phones/add': ['add'] };
  if (flat[path] && only()) return flat[path];
  if (path === '/pos/phones' && only('place')) return ['stock', q.place || 'all'];
  if (path === '/pos/phones/find' && only('q')) return ['phone', q.q || undefined];
  if (path === '/pos/phones/move' && only('imeis')) return ['move', q.imeis ? { imeis: q.imeis.split(/\s+/) } : undefined];
  if (path === '/pos/phones/deliveries' && only('state')) return ['deliveries', q.state || 'open'];
  if (path === '/pos/phones/sale' && only('draft', 'branch', 'customer')) return ['sale', q.draft ? { draft: Number(q.draft) } : q.customer ? { customer: Number(q.customer), branch: Number(q.branch) || undefined } : undefined];
  if (path === '/pos/phones/repairs' && only('show')) return ['repairs', q.show];
  if (path === '/pos/phones/repairs/handover' && only('add')) return ['handover', q.add ? { add: q.add } : undefined];
  if (path === '/pos/phones/end-of-day' && only('branch')) return ['day'];
  if (path === '/pos/accounts' && only('show')) return q.show === 'owe_us' || q.show === 'we_owe' ? ['owing', q.show] : q.show ? null : ['accounts'];
  if (path === '/pos/accounts/pay' && only('way', 'account') && q.way !== 'journal') return ['pay', { way: q.way === 'out' ? 'out' : 'in', account: Number(q.account) || undefined }];
  if (n && only()) { if (/^\/pos\/phones\/deliveries\/\d+$/.test(path)) return ['delivery', n]; if (/^\/pos\/phones\/repairs\/booking\/\d+$/.test(path)) return ['booking', n]; if (/^\/pos\/accounts\/\d+$/.test(path)) return ['ledger', n]; if (/^\/pos\/sales\/\d+$/.test(path)) return ['done', { id: n }]; }
  return null;
}
const may = { return: 'returns', accounts: 'accounts', account: 'accounts', owing: 'accounts', pay: 'accounts' };

export default function TradeApp({ ctx, setup, pages, onError, onEva, ticket }) {
  boxFor(ctx.user.id + '-' + ctx.shop.id);
  const seq = useRef(1), [stack, setStack] = useState([{ p: 'home', k: 0 }]), [sheet, setSheet] = useState(null), [scan, setScan] = useState(null), [toast, setToast] = useState(null), [busy, setBusy] = useState(false), [tick, setTick] = useState(0);
  const alive = useRef(true), sending = useRef(false), timer = useRef(null), at = stack[stack.length - 1], can = setup.trade.may;
  useEffect(() => { alive.current = true; return () => { alive.current = false; clearTimeout(timer.current); }; }, []);
  useEffect(() => { push.register(ctx.app && ctx.app.push_project_id); offline.syncAll().catch(() => {}); }, [ctx.app && ctx.app.push_project_id]);

  const base = useMemo(() => {
    const ok = p => { if (may[p] && !can[may[p]]) { me.say('The owner has not given you this.'); return false; } return true; }, item = (p, a) => ({ p, a, k: seq.current++ });
    const me = {
      setup, ctx, pages, may: can, max: setup.trade.max || 200, key: offline.uuid,
      branch: list => (list.some(b => b.id === ctx.active_branch_id) ? ctx.active_branch_id : list[0] && list[0].id),
      to: (p, a) => { setSheet(null); if (ok(p)) setStack(s => [...s, item(p, a)]); }, swap: (p, a) => { setSheet(null); if (ok(p)) setStack(s => [...s.slice(0, -1), item(p, a)]); }, root: (p, a) => { setSheet(null); if (ok(p)) setStack([item(p, a)]); },
      open: (to, title) => { const x = screenFor(to); x ? me.to(...x) : me.to('web', { to: to.replace(/\?web=1$|&web=1/, ''), title }); }, swapOpen: to => { const x = to && screenFor(to); x ? me.swap(...x) : to ? me.swap('web', { to }) : me.back(); },
      back: () => { setSheet(null); setStack(s => (s.length > 1 ? s.slice(0, -1) : [item('home')])); },
      sheet: (S, props) => setSheet({ S, props: props || {}, k: seq.current++ }), shut: () => setSheet(null), sure: props => setSheet({ S: Sure, props, k: seq.current++ }), scan: props => setScan({ ...props, k: seq.current++ }),
      say: t => { if (!t) return; setToast(t); clearTimeout(timer.current); timer.current = setTimeout(() => setToast(null), 4200); }, again: () => setTick(n => n + 1),
      get: async (job, q) => { try { return await api.trade(job, q); } catch (e) { if (alive.current) onError(e); throw e; } },
      quiet: async (job, body) => { try { return await api.tradeDo(job, body); } catch (e) { if (alive.current) onError(e); throw e; } },
      // Every save goes through here: one at a time, and nothing says "saved" before the POS has said so.
      send: async (job, body, { quiet } = {}) => {
        if (sending.current) throw new Error('One moment, the last one is still saving.');
        sending.current = true; setBusy(true);
        try { const j = await api.tradeDo(job, body); if (!quiet && alive.current) setTick(n => n + 1); return j; } catch (e) { if (alive.current) onError(e); throw e; } finally { sending.current = false; if (alive.current) setBusy(false); }
      },
    };
    return me;
  }, [ctx, setup, pages, onError]); // eslint-disable-line react-hooks/exhaustive-deps
  const go = { ...base, busy, tick, onEva };
  const back = useCallback(() => { if (scan) { setScan(null); return true; } if (sheet) { setSheet(null); return true; } if (stack.length > 1 || stack[0].p !== 'home') { base.back(); return true; } return false; }, [scan, sheet, stack, base]);
  useEffect(() => { const h = BackHandler.addEventListener('hardwareBackPress', back); return () => h.remove(); }, [back]);

  const own = pages.find(x => x[0] === at.p), S = SCREENS[at.p], root = stack.length === 1, home = at.p === 'home', b = ctx.branches.find(x => x.id === ctx.active_branch_id);
  const title = own ? own[1] : at.p === 'web' ? at.a.title || 'POS' : at.p === 'ticket' ? 'Repair' : S && (typeof S[1] === 'function' ? S[1](at.a) : S[1]);
  // The camera page and POS pages have their own "back": the arrow at the top goes back inside the page first.
  const page = useRef(null), up = () => (at.p === 'web' && page.current ? page.current.back() : back());
  return <Go.Provider value={go}><KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, backgroundColor: C.bg }}>
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: C.w, borderBottomWidth: 1, borderColor: C.line, minHeight: 60, paddingLeft: root ? 16 : 10, paddingRight: 10 }}>
      {root && home ? <View style={{ flex: 1 }}><T b size={17} numberOfLines={1}>{ctx.shop.name}</T><T size={13} color={C.mut} numberOfLines={1}>{[b && b.name, setup.person.name].filter(Boolean).join(' · ')}</T></View> : <>{root ? null : <IconBtn n="back" label="Back" on={up} />}<T b size={18} numberOfLines={1} accessibilityRole="header" style={{ flex: 1 }}>{title}</T></>}
      {at.p === 'phone' ? null : <IconBtn n="find" label="Find a phone" on={() => base.to('phone')} />}{home ? <IconBtn n="bell" label="Alerts" on={() => base.sheet(Alerts)} /> : null}
    </View>
    <View style={{ flex: 1, minHeight: 0 }}>{own ? <View style={{ flex: 1 }}>{own[3](base.back)}</View> : at.p === 'web' ? <PosPage key={at.k} ref={page} to={at.a.to} onBack={() => { base.back(); base.again(); }} onError={onError} /> : at.p === 'ticket' ? <View key={at.k} style={{ flex: 1 }}>{ticket(at.a, () => { base.back(); base.again(); })}</View> : S ? React.createElement(S[0], { key: at.k, a: at.a }) : null}
      {onEva && at.p !== 'web' && !sheet ? <Pressable accessibilityRole="button" accessibilityLabel="Eva" onPress={onEva} style={({ pressed }) => ({ position: 'absolute', right: 14, bottom: 82, width: 58, height: 58, borderRadius: 29, backgroundColor: C.eva, alignItems: 'center', justifyContent: 'center', elevation: 6, opacity: pressed ? 0.85 : 1 })}><Ic n="mic" size={24} color={C.yel} /><T b size={11} color="#fff">Eva</T></Pressable> : null}</View>
    <View accessibilityRole="tablist" style={{ flexDirection: 'row', backgroundColor: C.w, borderTopWidth: 1, borderColor: C.line, paddingVertical: 4 }}>{TABS.filter(([p]) => p !== 'accounts' || can.accounts).map(([p, t, i]) => { const on = stack[0].p === p, col = on ? C.acc : C.mut; return <Pressable key={p} accessibilityRole="tab" accessibilityLabel={t} accessibilityState={{ selected: on }} aria-selected={on} onPress={() => base.root(p)} style={{ flex: 1, minHeight: 52, alignItems: 'center', justifyContent: 'center', gap: 3 }}><Ic n={i} color={col} /><T b size={12} color={col}>{t}</T></Pressable>; })}</View>
    {sheet ? <View style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, zIndex: 6, justifyContent: 'flex-end' }}><Pressable accessibilityLabel="Close" onPress={() => setSheet(null)} style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: 'rgba(10,40,36,.5)' }} />
      <View accessibilityViewIsModal style={{ backgroundColor: C.w, maxHeight: '88%', borderTopLeftRadius: 22, borderTopRightRadius: 22 }}><ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, paddingBottom: 26 }}><sheet.S key={sheet.k} {...sheet.props} /></ScrollView></View></View> : null}
    {scan ? <Scanner key={scan.k} {...scan} shut={() => setScan(null)} done={x => { setScan(null); scan.done(x); }} /> : null}
    {toast ? <View pointerEvents="none" accessibilityRole="alert" style={{ position: 'absolute', left: 14, right: 14, top: 68, backgroundColor: C.ink, borderRadius: 12, padding: 13, zIndex: 9 }}><T b="600" color="#fff">{toast}</T></View> : null}
  </KeyboardAvoidingView></Go.Provider>;
}
function Sure({ t, s, yes, on }) { const go = useGo(); return <View><SheetHead t={t} s={s} /><Btn t={yes} on={() => { go.shut(); on(); }} /><Btn t="Not now" kind="light" style={{ marginTop: 9 }} on={go.shut} /></View>; }

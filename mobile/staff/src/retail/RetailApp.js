import React, { useCallback, useEffect, useState } from 'react';
import { BackHandler, Pressable, RefreshControl, ScrollView, View, useWindowDimensions } from 'react-native';
import * as api from '../api';
import * as push from '../push';
import * as offline from '../offline';
import { GROUPS, groupName } from '../full/groups';
import { K, setK } from '../full/kind';
import { layout, paint, tabs } from '../full/look';
import { setLook, view } from '../full/colours';
import { Bad, Btn, Card, Cols, Grow, H1, H2, Icon, IconBtn, Li, Muted, Pill, Row, Search, Stat, Stats, T, Tiles, c, money } from '../full/kit';
import PosPage from '../web/PosPage';
import { EvaButton } from '../web/WithEva';
import { NAMES } from './names';

// The approved everyday view for owners and managers, on the shop's real records. Home, repairs, stock and the account are the app's own
// screens; every other page is the POS's own page, opened inside the app. Which pages there are comes from the POS (/pages).
const OWN = { 'ra.repairs': 'repairs', 'ra.mobile_sessions.index': 'account' };
const PRICES = ['ra.prices', 'ra.grid.repairs', 'ra.grid.devices', 'ra.grid.parts', 'ra.grid.accessories'];
const Big = ({ sell, t, s, icon, on }) => { const [bg, bd, fg] = sell ? ['#efe8ff', '#d5c5fb', '#4b2fa0'] : [c.sky, c.softLine, c.deep]; return <Pressable accessibilityRole="button" onPress={on} style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 14, borderRadius: 18, borderWidth: 1, borderColor: bd, backgroundColor: bg, padding: 16, marginBottom: 11, opacity: pressed ? 0.75 : 1 })}><Icon name={icon} size={30} color={fg} /><Grow><T b="800" size={20} color={fg}>{t}</T><T color={fg}>{s}</T></Grow></Pressable>; };

export default function RetailApp({ ctx, setCtx, setup, pages, onError, onSignOut, onEva }) {
  const { width, height } = useWindowDimensions(), land = width > height;
  view.land = land; setK(setup.kind); paint(setup.layout);
  const [stack, setStack] = useState([{ p: 'home' }]), [list, setList] = useState(null), [err, setErr] = useState(null), [pick, setPick] = useState(false), [q, setQ] = useState('');
  const at = stack[stack.length - 1], root = stack.length === 1, branch = ctx.branches.find(b => b.id === ctx.active_branch_id);
  const load = useCallback(() => { setErr(null); api.pages().then(r => setList(r.pages), e => { onError(e); setErr(e.message); }); }, [onError]);
  useEffect(load, [load, ctx.active_branch_id]);
  useEffect(() => { push.register(ctx.app && ctx.app.push_project_id); offline.syncAll().catch(() => {}); return () => setLook(); }, [ctx.app && ctx.app.push_project_id]); // eslint-disable-line
  const back = useCallback(() => { if (pick) { setPick(false); return true; } if (stack.length > 1) { setStack(s => s.slice(0, -1)); return true; } return false; }, [pick, stack.length]);
  useEffect(() => { const h = BackHandler.addEventListener('hardwareBackPress', back); return () => h.remove(); }, [back]);

  const byId = Object.fromEntries((list || []).map(p => [p.id, p])), own = k => pages.find(x => x[0] === k);
  const prices = PRICES.find(p => byId[p]), real = id => (/^ra\.grid\./.test(id) && prices ? prices : id === 'ra.products' && !byId[id] ? 'ra.inventory' : id);
  const name = p => (NAMES[p.id] ? NAMES[p.id][0] : p.label), group = p => (NAMES[p.id] ? NAMES[p.id][1] : 'x:' + p.area);
  const target = (id, add) => { id = real(id); if (id === 'ra.checkout' && own('sale')) return { p: 'sale' }; if (OWN[id] && own(OWN[id])) return { p: OWN[id] }; return byId[id] ? { p: 'web', to: byId[id].path + (add || ''), t: name(byId[id]) } : null; };
  const go = x => { setPick(false); if (x) setStack(s => [...s, x]); }, open = (id, add) => go(target(id, add)), tab = x => { setPick(false); setStack([x]); };
  const can = id => !!target(id);

  // The buttons along the bottom: the shop's own layout, as in the web POS. Stock is the app's own look-up.
  const bar = tabs(setup.layout).map(([id, t, icon]) => [id === 'ra.pos' ? { p: 'home' } : id === 'ra.all-pages' ? { p: 'menu' } : id === 'deal' ? { p: 'deal' } : id === 'ra.products' && own('stock') ? { p: 'stock' } : target(id), t, icon]).filter(x => x[0]);
  const deal = <><Cols>{K.phones ? <><Big t="Buy" s="A customer buys from you" icon="cart" on={() => open('ra.checkout')} />{byId['ra.catalog.index'] ? <Big sell t="Sell" s="A customer sells to you" icon="phone" on={() => open('ra.catalog.index', '?tab=intakes')} /> : null}</> : can('ra.checkout') ? <Big t="New sale" s="Take a sale at the till" icon="cart" on={() => open('ra.checkout')} /> : null}</Cols></>;
  const line = (id, i) => <Li key={id} first={!i} n={name(byId[id])} on={() => open(id)} />;

  let title = setup.shop, body;
  const mine = own(at.p);
  if (at.p === 'web') { title = at.t; body = <PosPage key={at.to + ctx.active_branch_id} to={at.to} onBack={root ? null : back} onError={onError} />; }
  else if (mine) { title = mine[1]; body = <View style={{ flex: 1 }}>{mine[3](back, { addStock: can('ra.stock-wizard') ? () => open('ra.stock-wizard') : null })}</View>; }
  else if (at.p === 'home') body = <Home {...{ ctx, setup, onError, open, go, can, deal, list, err, load, onEva, own }} />;
  else {
    let in_;
    if (at.p === 'deal') { title = 'Buy and sell'; const till = ['ra.invoices.index', 'ra.returns.index', 'ra.financial', 'ra.gift-cards.index', 'ra.estimates'].filter(can), pr = PRICES.concat('ra.buyback.review', 'ra.device-checks').filter(p => byId[p]);
      in_ = <>{deal}{till.length ? <Card><H2>At the till</H2>{till.map(line)}</Card> : null}{pr.length ? <Card><H2>Prices and checks</H2>{pr.map(line)}</Card> : null}</>; }
    else if (at.p === 'group') { title = at.a.startsWith('x:') ? at.a.slice(2) : groupName(at.a); in_ = <Card><Cols>{(list || []).filter(p => group(p) === at.a).map((p, i) => <Li key={p.path} first={!i} n={name(p)} on={() => open(p.id)} />)}</Cols></Card>; }
    else {
      title = 'Menu'; const w = q.trim().toLowerCase(), all = list || [], hits = w ? all.filter(p => (name(p) + ' ' + p.label + ' ' + p.words).toLowerCase().includes(w)) : [];
      const groups = [...GROUPS, ...[...new Set(all.map(group).filter(g => g.startsWith('x:')))].map(g => [g, g.slice(2), 'menu'])].map(g => [...g, all.filter(p => group(p) === g[0]).length]).filter(g => g[3]);
      in_ = <><Search id="find" value={q} set={setQ} ph="Find a page" />{w ? <Card>{hits.slice(0, 40).map((p, i) => <Li key={p.path} first={!i} n={name(p)} s={at.a} on={() => open(p.id)} />)}{hits.length ? null : <Muted>No page matches. Try "price" or "report".</Muted>}</Card>
        : <Tiles list={groups.map(([g, t, icon, n]) => ({ t, icon, s: n + (n === 1 ? ' page' : ' pages'), on: () => go({ p: 'group', a: g }) }))} />}
        <Card>{pages.filter(x => ['account', 'pages'].includes(x[0])).map((x, i) => <Li key={x[0]} first={!i} n={x[1]} on={() => go({ p: x[0] })} />)}</Card></>;
    }
    body = <ScrollView key={at.p + (at.a || '')} style={{ flex: 1 }} contentContainerStyle={{ padding: 16, paddingBottom: 26, flexGrow: 1 }} keyboardShouldPersistTaps="handled">{root ? <H1 style={{ marginBottom: 12 }}>{title}</H1> : null}{err ? <><Bad t={err} /><Btn t="Try again" kind="light" on={load} /></> : null}{list || err ? in_ : <Muted>Loading…</Muted>}</ScrollView>;
  }
  const first = stack[0], nav = <View accessibilityRole="tablist" style={[{ backgroundColor: '#fff', borderColor: c.stroke }, land ? { width: 84, borderRightWidth: 1, justifyContent: 'space-around' } : { flexDirection: 'row', borderTopWidth: 1, paddingVertical: 4 }]}>
    {bar.map(([x, t, icon]) => { const on = first.p === x.p && first.to === x.to, col = on ? c.deep : '#566a80'; return <Pressable key={t} accessibilityRole="tab" accessibilityState={{ selected: on }} aria-selected={on} onPress={() => { if (x.p === 'menu') setQ(''); tab(x); }} style={{ flexGrow: land ? 0 : 1, flexBasis: land ? 'auto' : 0, alignItems: 'center', gap: 3, minHeight: 48, justifyContent: 'center' }}><Icon name={icon} color={col} /><T b size={11.5} color={col} numberOfLines={1}>{t}</T></Pressable>; })}</View>;
  return <View style={{ flex: 1, backgroundColor: c.bg }}>
    <Row style={{ gap: 8, backgroundColor: c.bar, borderBottomWidth: 1, borderColor: c.bar === '#ffffff' ? c.stroke : c.bar, minHeight: land ? 50 : 60, paddingLeft: root ? 16 : 10, paddingRight: 10 }}>
      {root ? <Pressable accessibilityRole="button" accessibilityLabel={`${branch ? branch.name : 'Branch'}. Change branch`} onPress={() => setPick(ctx.branches.length > 1)} style={{ flex: 1, minWidth: 0, minHeight: 44, justifyContent: 'center' }}><T b="800" size={16} color={c.barInk} numberOfLines={1}>{setup.shop}</T><T size={13} numberOfLines={1} color={c.bar === '#ffffff' ? c.muted : c.barInk}>{(branch ? branch.name : '') + (ctx.branches.length > 1 ? ' ▾' : '')} · {setup.person.name}</T></Pressable>
        : <><IconBtn icon="back" label="Back" on={back} /><Grow><T b="800" size={17} color={c.barInk} numberOfLines={2} accessibilityRole="header">{title}</T></Grow></>}
      <IconBtn icon="find" label="Find a page" on={() => { setQ(''); tab({ p: 'menu' }); }} />{onEva ? <EvaButton on={onEva} /> : null}
    </Row>
    <View style={{ flex: 1, flexDirection: land ? 'row' : 'column', minHeight: 0 }}>{land ? nav : null}<View style={{ flex: 1 }}>{body}</View>{land ? null : nav}</View>
    {pick ? <View style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, zIndex: 6 }}><Pressable accessibilityLabel="Close" onPress={() => setPick(false)} style={{ flex: 1, backgroundColor: 'rgba(18,44,73,.55)' }} />
      <View accessibilityViewIsModal style={{ backgroundColor: '#fff', padding: 18, maxHeight: '70%' }}><H2>Which branch?</H2><ScrollView>{ctx.branches.map((b, i) => <Li key={b.id} first={!i} n={b.name} chev={false} right={b.id === ctx.active_branch_id ? <Pill t="Current" tone="o" /> : null} on={async () => { try { setCtx(await api.chooseBranch(b.id)); setStack([{ p: 'home' }]); } catch (e) { onError(e); setErr(e.message); } setPick(false); }} />)}</ScrollView></View></View> : null}
  </View>;
}

const TILES = () => (K.rep
  ? [['Book a repair', 'ra.fast_repair', 'tool'], ['Prices', 'ra.grid.repairs', 'tag'], ['Customers', 'ra.customers', 'user'], ['Reports', 'ra.reports', 'bars'], ['Bills and receipts', 'ra.invoices.index', 'cart'], ['Trade repair jobs', 'ra.trade.jobs', 'swap'], ['Price lists', 'ra.price-lists.index', 'grid'], ['Who owes money', 'ra.credit-accounts.aged', 'case'], ['Connectors', 'ra.integrations', 'plug'], ['Messages', 'ra.whatsapp', 'chat']]
  : [['Prices', 'ra.grid.parts', 'tag'], ['Add stock', 'ra.stock-wizard', 'box'], ['Website orders', 'ra.storefront.inbox', 'globe'], ['Customers', 'ra.customers', 'user'], ['Bills and receipts', 'ra.invoices.index', 'cart'], ['Reports', 'ra.reports', 'bars'], ['Price lists', 'ra.price-lists.index', 'grid'], ['Who owes money', 'ra.credit-accounts.aged', 'case'], ['Purchase orders', 'ra.po.index', 'truck'], ['Connectors', 'ra.integrations', 'plug'], ['Messages', 'ra.whatsapp', 'chat']])
  .filter(t => K.to !== 'public' || !['ra.trade.jobs', 'ra.price-lists.index', 'ra.credit-accounts.aged'].includes(t[1]));

function Home({ ctx, setup, onError, open, go, can, deal, list, err, load, onEva, own }) {
  const [now, setNow] = useState(null), [jobs, setJobs] = useState(null), [bad, setBad] = useState(null), [busy, setBusy] = useState(false), [show, setShow] = useState(false), rep = K.rep && ctx.features.includes('retail-repairs');
  const get = useCallback(async () => {
    setBusy(true); setBad(null);
    try { setNow(await api.home()); if (rep) setJobs((await api.repairs('', 'open')).repairs); } catch (e) { onError(e); setBad(e.message); }
    setBusy(false);
  }, [onError, rep]);
  useEffect(() => { get(); }, [get, ctx.active_branch_id]);
  const s = now && now.sales_today, r = now && now.repairs, tiles = [...TILES().filter(t => can(t[1])).map(([t, id, icon]) => ({ t, icon, on: () => open(id) })), ...(onEva ? [{ t: 'Eva', icon: 'mic', on: onEva }] : []), { t: 'Every page', icon: 'menu', on: () => go({ p: 'menu' }) }];
  const PART = {
    deal: list ? deal : null,
    counts: now ? <Stats>
      {s ? <Stat l="Sales today" v={s.total_pence == null ? String(s.count) : show ? money(s.total_pence) : '£ •••'} h={show ? s.count + ' sales, tap to hide' : 'Tap to show'} on={() => setShow(x => !x)} /> : null}
      {rep ? <Stat l="Open repairs" v={String(r.open)} h={r.due_today + ' due today'} on={() => go({ p: 'repairs' })} /> : null}{rep ? <Stat l="Ready to collect" v={String(r.ready)} h="waiting for customers" on={() => go({ p: 'repairs' })} /> : null}
      {now.low_stock != null ? <Stat l="Low stock" v={String(now.low_stock)} h="2 or fewer at this branch" on={() => (can('ra.buying.low') ? open('ra.buying.low') : go({ p: 'stock' }))} /> : null}</Stats> : null,
    jobs: rep && jobs ? <Card><H2>Open repairs</H2>{jobs.slice(0, 4).map((t, i) => <Li key={t.id} first={!i} n={`${t.ticket} · ${t.device}`} s={t.customer || 'Customer'} right={<Pill t={t.status_label} />} on={() => go({ p: 'repairs' })} />)}{jobs.length ? null : <Muted>No open repairs at this branch.</Muted>}</Card> : null,
    buttons: list ? <Tiles list={tiles} /> : null,
  };
  const SAME = { lanes: 'jobs', diary: 'jobs', team: 'jobs', groups: 'jobs' }, order = [...layout(setup.layout).home.map(x => SAME[x] || x), 'counts', 'deal', 'buttons', 'jobs'].filter((x, i, l) => PART[x] && l.indexOf(x) === i);
  const day = new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' });
  return <ScrollView style={{ flex: 1 }} contentContainerStyle={{ padding: 16, paddingBottom: 26 }} refreshControl={<RefreshControl refreshing={busy} onRefresh={() => { get(); load(); }} />}>
    <Muted>{day}</Muted><H1 style={{ marginBottom: 12 }}>Hello, {setup.person.name.split(' ')[0]}</H1>
    <Bad t={bad || err} />{bad || err ? <Btn t="Try again" kind="light" style={{ marginBottom: 12 }} on={() => { get(); load(); }} /> : null}
    {own('pages') ? <Card><Li first n="Requests from our team" on={() => go({ p: 'pages' })} /></Card> : null}
    {order.map(x => <React.Fragment key={x}>{PART[x]}</React.Fragment>)}{now || bad ? null : <Muted>Loading…</Muted>}
  </ScrollView>;
}

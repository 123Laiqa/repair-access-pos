import React from 'react';
import { Pressable, View } from 'react-native';
import { S, act, go, inShop, list, mayOpen, openPrices, say, sheet, stockHere, useShop, who } from '../shop';
import { K, fitText, trade } from '../kind';
import { Figures, Needs, NewOrders, PriceNews, ToApprove, waiting } from './Desk';
import { firstPrices, layout } from '../look';
import { GROUPS, ORDER, PAGES, groupName } from '../pages';
import { PRODUCTS, TICKETS, WEEK, priceTabs } from '../sample';
import { AskSheet } from '../sheets';
import { TypeSheet } from './Shop';
import { Bar, Btn, Btns, Card, Cols, Full, Grow, H1, H2, Icon, Li, Muted, Pill, Search, Stat, Stats, T, Tiles, c, money } from '../kit';

const Big = ({ sell, t, s, icon, on }) => { const [bg, bd, fg] = sell ? ['#efe8ff', '#d5c5fb', '#4b2fa0'] : [c.sky, c.softLine, c.deep]; return (
  <Pressable accessibilityRole="button" onPress={on} style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 14, borderRadius: 18, borderWidth: 1, borderColor: bd, backgroundColor: bg, padding: 16, marginBottom: 11, opacity: pressed ? 0.75 : 1 })}>
    <Icon name={icon} size={30} color={fg} /><Grow><T b="800" size={20} color={fg}>{t}</T><T color={fg}>{s}</T></Grow></Pressable>); };
export const BuySell = () => (K.phones ? <Cols><Big t="Buy" s="A customer buys from you" icon="cart" on={act(() => go('ra.checkout'))} /><Big sell t="Sell" s="A customer sells to you" icon="phone" on={act(() => go('sellin'))} /></Cols>
  : <Big t="New sale" s={[K.parts && 'Parts', K.acc && 'Accessories', K.rep && 'Repairs'].filter(Boolean).join(', ').replace(/, (\w+)$/, ' and $1').replace(/ (\w)/g, m => m.toLowerCase())} icon="cart" on={act(() => go('ra.checkout'))} />);

const open = t => !/Completed|Cancelled|Ready/.test(t.s);
const lows = () => PRODUCTS.filter(p => !p.imei && p.q[S.branch] <= 2);
// A shop with its own customer app: its dashboard's sections, then the till and stock, then anything else it has switched on.
const dashTiles = () => [...(K.rep ? [['Book a repair', 'ra.fast_repair', 'tool'], ['Repairs', 'ra.repairs', 'tool']] : []), ...(K.phones ? [['Buy a phone in', 'sellin', 'phone']] : []), ['New sale', 'ra.checkout', 'cart'], ['Orders', 'ra.spt.orders', 'truck'], ['Approvals', 'ra.spt.business-verification', 'tick'], ['Prices', firstPrices(), 'tag'], ['Products and stock', 'ra.products', 'box'], ['App customers', 'ra.spt.app-customers', 'user'],
  ['Push notifications', 'ra.spt.push-notifications', 'bell'], ['Support tickets', 'ra.spt.support-tickets', 'chat'], ['Price lists', 'ra.spt.price-lists', 'grid'], ['Reports', 'ra.reports', 'bars'], ['Connectors', 'ra.integrations', 'plug'], ['Messages', 'ra.whatsapp', 'chat'], ['Eva', 'ra.eva', 'mic'], ['Switch on more', 'ra.features.shop', 'gear']].filter(t => mayOpen(t[1]));
const tilesFor = () => (K.dash ? dashTiles() : K.rep
  ? [['Book a repair', 'ra.fast_repair', 'tool'], ['Prices', 'ra.grid.repairs', 'tag'], ['Customers', 'ra.customers', 'user'], ['Reports', 'ra.reports', 'bars'], ['Bills and receipts', 'ra.invoices.index', 'cart'], ...(trade() ? [['Trade repair jobs', 'ra.trade.jobs', 'swap'], ['Price lists', 'ra.price-lists.index', 'grid'], ['Who owes money', 'ra.credit-accounts.aged', 'case']] : []), ['Connectors', 'ra.integrations', 'plug'], ['Messages', 'ra.whatsapp', 'chat'], ['Eva', 'ra.eva', 'mic'], ['Every page', 'ra.all-pages', 'menu']]
  : [['Prices', firstPrices(), 'tag'], ['Add stock', 'ra.stock-wizard', 'box'], ['Website orders', 'ra.storefront.inbox', 'globe'], ['Customers', 'ra.customers', 'user'], ['Bills and receipts', 'ra.invoices.index', 'cart'], ['Reports', 'ra.reports', 'bars'], ...(trade() ? [['Price lists', 'ra.price-lists.index', 'grid'], ['Who owes money', 'ra.credit-accounts.aged', 'case'], ['Purchase orders', 'ra.po.index', 'truck']] : []), ['Connectors', 'ra.integrations', 'plug'], ['Messages', 'ra.whatsapp', 'chat'], ['Eva', 'ra.eva', 'mic']]).filter(t => mayOpen(t[1]));

// The parts of the first page. The shop's layout decides which come first; its names for them are in ../layouts.data.js.
const PART = {
  deal: () => <BuySell />,
  buttons: () => <Tiles list={tilesFor().map(t => ({ t: t[0], icon: t[2], on: act(() => go(t[1])) }))} />,
  find: () => <Btn t="Find a page" icon="find" kind="light" style={{ marginBottom: 13 }} on={act(() => { S.q = ''; go('ra.all-pages'); })} />,
  counts: () => { const count = f => TICKETS.filter(f).length; return <Stats>
    <Stat l="Sales today" v={S.money ? money(S.taken) : '£ •••'} h={S.money ? S.sales + ' sales, tap to hide' : 'Tap to show'} on={act(() => { S.money = !S.money; })} />
    {K.rep ? <Stat l="Open repairs" v={String(count(open))} h={count(t => t.due === 0 && open(t)) + ' due today'} on={act(() => { S.rf = 'Open'; go('ra.repairs'); })} /> : K.dash ? <Stat l="New orders" v={String(waiting.orders())} h="to pack" on={act(() => go('ra.spt.orders'))} /> : <Stat l="Website orders" v={String(list('ra.storefront.inbox').rows.length)} h="to look at" on={act(() => go('ra.storefront.inbox'))} />}
    {K.rep ? <Stat l="Ready to collect" v={String(count(t => t.s === 'Ready'))} h="waiting for customers" on={act(() => { S.rf = 'Ready'; go('ra.repairs'); })} /> : K.dash ? <Stat l="New shops" v={String(waiting.verify())} h="to approve" on={act(() => go('ra.spt.business-verification'))} /> : <Stat l="Owed to you" v="£640" h="£120 is late" on={act(() => go('ra.credit-accounts.aged'))} />}
    <Stat l="Low stock" v={String(lows().length)} h="2 or fewer at this branch" on={act(() => go('ra.stock.index'))} /></Stats>; },
  jobs: () => (K.rep ? <Card><H2>Open repairs</H2>{TICKETS.filter(open).slice(0, 4).map((t, i) => <Li key={t.id} first={!i} n={`#${t.id} · ${t.d}`} s={t.c + ' · ' + t.f} right={<Pill t={t.s} />} on={act(() => go('ticket', t.id))} />)}</Card> : null),
  sales: () => <Card><H2>Latest sales</H2>{list('ra.invoices.index').rows.slice(0, 3).map((r, i) => <Li key={r.n} first={!i} n={r.n} s={r.s} right={<Pill t={r.p} tone={r.c} />} on={act(() => go('ra.invoices.index'))} />)}</Card>,
  low: () => <Card><H2>Running low</H2>{lows().slice(0, 4).map((p, i) => <Li key={p.id} first={!i} n={p.n} right={<Pill t={stockHere(p) + ' left'} tone={stockHere(p) ? 'w' : 'b'} />} on={act(() => go('ra.buying.low'))} />)}</Card>,
  chart: () => <Card><H2>Sales this week</H2>{WEEK.map(d => <Bar key={d[0]} l={d[0]} p={d[1]} s={d[2]} />)}</Card>,
  needs: () => <Needs />, orders: () => <NewOrders />, approve: () => <ToApprove />, pricenews: () => <PriceNews />, figures: () => <Figures />,
  attention: () => (K.dash ? <ToApprove /> : <Card><H2>Needs you</H2><Li first n={fitText('Corner Dental') + ' is late paying'} s="£120.00, 31 to 60 days" on={act(() => go('ra.credit-accounts.aged'))} /><Li n="Website order W-311" s="Grace, to collect" on={act(() => go('ra.storefront.inbox'))} /></Card>),
};
const SAME = { lanes: 'jobs', diary: 'jobs', team: 'jobs', groups: 'jobs', unpaid: 'attention' };
export function Home() {
  useShop();
  const wants = layout(S.layout).home.map(x => SAME[x] || x), own = S.layout === 'dashboard', order = [...(wants.length ? wants : ['counts']), ...(own ? [] : ['deal']), ...(own && K.rep ? ['jobs'] : []), 'buttons'].filter((x, i, l) => PART[x] && l.indexOf(x) === i);
  return (
    <View>
      <Muted>Saturday 26 December</Muted><H1 style={{ marginBottom: 12 }}>Hello, {who().split(' ')[0]}</H1>
      {order.map(x => <React.Fragment key={x}>{PART[x]()}</React.Fragment>)}
      <Muted style={{ textAlign: 'center', marginTop: 6 }}>Test version with a made-up shop. Nothing you do here is real, and it starts again when you reload.</Muted>
      <Btn small kind="light" t="See another shop's app" style={{ marginTop: 10 }} on={act(() => sheet(TypeSheet))} />
    </View>
  );
}

export function AllPages() {
  useShop();
  const q = (S.q || '').trim().toLowerCase(), all = ORDER.filter(mayOpen);
  const hits = q ? all.filter(id => (PAGES[id].name + ' ' + groupName(PAGES[id].group)).toLowerCase().includes(q)) : [];
  return (
    <View>
      <Search id="find" value={S.q || ''} set={act(v => { S.q = v; })} ph="Find a page" />
      {q ? <Card>{hits.slice(0, 40).map((id, i) => <Li key={id} first={!i} n={PAGES[id].name} s={groupName(PAGES[id].group)} on={act(() => go(id))} />)}{hits.length ? null : <Muted>No page matches. Try "price" or "report".</Muted>}</Card>
        : <><Tiles list={GROUPS.map(g => ({ g, n: all.filter(id => PAGES[id].group === g[0]).length })).filter(x => x.n).map(({ g, n }) => ({ t: g[1], icon: g[2], s: n + (n === 1 ? ' page' : ' pages'), on: act(() => go('group', g[0])) }))} />
          <Btn t="Sign out of this phone" kind="danger" on={act(() => sheet(AskSheet, { t: 'Sign out?', s: 'You need your password and a code to sign in again.', yes: 'Sign out', no: 'Stay signed in', send: () => { S.signedIn = false; } }))} /></>}
    </View>
  );
}
export function Group({ a }) {
  const L = ORDER.filter(id => PAGES[id].group === a && mayOpen(id));
  if (!L.length) return <NotHere />;
  return <Card><Cols>{L.map((id, i) => <Li key={id} first={!i} n={PAGES[id].name} on={act(() => go(id))} />)}</Cols></Card>;
}
export function Deal() {
  const link = id => <Li key={id} n={PAGES[id].name} on={act(() => go(id))} />;
  return <Cols><Full><BuySell /></Full><Card><H2>At the till</H2>{['ra.invoices.index', 'ra.returns.index', 'ra.financial', 'ra.gift-cards.index', 'ra.repeat-bills', 'ra.estimates'].filter(mayOpen).map(link)}</Card>
    <Card><H2>Prices and checks</H2>{priceTabs().map(([k, n], i) => <Li key={k} first={!i} n={(n === 'Accessories' ? 'Accessory' : n.replace(/s$/, '')) + ' prices'} s={k === 'buy' ? 'What customers pay you' : k === 'sell' ? 'What you pay customers' : undefined} on={act(() => openPrices(k))} />)}{['ra.buyback.review', 'ra.device-checks'].filter(inShop).map(link)}</Card></Cols>;
}
export const Computer = ({ P }) => <Card><H2>This one stays on a computer</H2><Muted style={{ marginBottom: 12 }}>{P.why}</Muted><Btn t="Send the link to my computer" kind="soft" on={act(() => say('Link emailed to sam@example.co.uk'))} /></Card>;
export const OwnerOnly = ({ P }) => <Card><H2>Only Sam can open {P ? '"' + P.name + '"' : 'this'}</H2><Btns style={{ marginBottom: 0 }}><Btn t="Ask Sam" kind="soft" on={act(() => say('Sam has been asked'))} /></Btns></Card>;
export const NotHere = () => <Card><H2>Your shop does not use this page</H2><Muted style={{ marginBottom: 12 }}>The app shows only what your shop does. You can change that in Plugins.</Muted>{mayOpen('ra.features.shop') ? <Btn t="Open Plugins" kind="soft" on={act(() => go('ra.features.shop'))} /> : null}</Card>;

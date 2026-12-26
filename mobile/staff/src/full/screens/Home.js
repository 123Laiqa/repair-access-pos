import React from 'react';
import { Pressable, View } from 'react-native';
import { S, act, go, mayOpen, say, sheet, useShop, who } from '../shop';
import { GROUPS, ORDER, PAGES, groupName } from '../pages';
import { TICKETS, PRODUCTS } from '../sample';
import { AskSheet } from '../sheets';
import { Btn, Btns, Card, Cols, Full, Grow, H1, H2, Icon, Li, Muted, Search, Stat, Stats, T, Tiles, money } from '../kit';

const Big = ({ sell, t, s, icon, on }) => { const [bg, bd, fg] = sell ? ['#efe8ff', '#d5c5fb', '#4b2fa0'] : ['#e3f0ff', '#b9d8fb', '#0f4f9a']; return (
  <Pressable accessibilityRole="button" onPress={on} style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 14, borderRadius: 18, borderWidth: 1, borderColor: bd, backgroundColor: bg, padding: 16, marginBottom: 11, opacity: pressed ? 0.75 : 1 })}>
    <Icon name={icon} size={30} color={fg} /><Grow><T b="800" size={20} color={fg}>{t}</T><T color={fg}>{s}</T></Grow></Pressable>); };
export const BuySell = () => <Cols><Big t="Buy" s="A customer buys from you" icon="cart" on={act(() => go('ra.checkout'))} /><Big sell t="Sell" s="A customer sells to you" icon="phone" on={act(() => go('sellin'))} /></Cols>;

export function Home() {
  useShop();
  const count = f => TICKETS.filter(f).length, low = PRODUCTS.filter(p => !p.imei && p.q[S.branch] <= 2).length;
  const tiles = [['Book a repair', 'ra.fast_repair', 'tool'], ['Prices', 'ra.grid.repairs', 'tag'], ['Customers', 'ra.customers', 'user'], ['Reports', 'ra.reports', 'bars'], ['Bills and receipts', 'ra.invoices.index', 'cart'], ['Connectors', 'ra.integrations', 'plug'], ['Messages', 'ra.whatsapp', 'chat'], ['Eva', 'ra.eva', 'mic'], ['Every page', 'ra.all-pages', 'grid']].filter(t => mayOpen(t[1]));
  return (
    <View>
      <Muted>Saturday 26 December</Muted><H1 style={{ marginBottom: 12 }}>Hello, {who().split(' ')[0]}</H1>
      <Stats>
        <Stat l="Sales today" v={S.money ? money(S.taken) : '£ •••'} h={S.money ? S.sales + ' sales, tap to hide' : 'Tap to show'} on={act(() => { S.money = !S.money; })} />
        <Stat l="Open repairs" v={String(count(t => !/Completed|Cancelled|Ready/.test(t.s)))} h={count(t => t.due === 0 && !/Completed|Cancelled|Ready/.test(t.s)) + ' due today'} on={act(() => { S.rf = 'Open'; go('ra.repairs'); })} />
        <Stat l="Ready to collect" v={String(count(t => t.s === 'Ready'))} h="waiting for customers" on={act(() => { S.rf = 'Ready'; go('ra.repairs'); })} />
        <Stat l="Low stock" v={String(low)} h="2 or fewer at this branch" on={act(() => go('ra.stock.index'))} />
      </Stats>
      <BuySell />
      <Tiles list={tiles.map(t => ({ t: t[0], icon: t[2], on: act(() => go(t[1])) }))} />
      <Muted style={{ textAlign: 'center', marginTop: 6 }}>Test version with a made-up shop. Nothing you do here is real, and it starts again when you reload.</Muted>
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
  return <Card><Cols>{ORDER.filter(id => PAGES[id].group === a && mayOpen(id)).map((id, i) => <Li key={id} first={!i} n={PAGES[id].name} on={act(() => go(id))} />)}</Cols></Card>;
}
export function Deal() {
  const link = id => <Li key={id} n={PAGES[id].name} on={act(() => go(id))} />;
  return <Cols><Full><BuySell /></Full><Card><H2>At the till</H2>{['ra.invoices.index', 'ra.returns.index', 'ra.financial', 'ra.gift-cards.index', 'ra.repeat-bills', 'ra.estimates'].map(link)}</Card>
    <Card><H2>Prices and checks</H2><Li first n="Buy prices" s="What customers pay you" on={act(() => { S.price = { tab: 'buy', m: 0 }; go('ra.grid.devices'); })} /><Li n="Sell prices" s="What you pay customers" on={act(() => { S.price = { tab: 'sell', m: 0 }; go('ra.grid.devices'); })} />{link('ra.buyback.review')}{link('ra.device-checks')}</Card></Cols>;
}
export const Computer = ({ P }) => <Card><H2>This one stays on a computer</H2><Muted style={{ marginBottom: 12 }}>{P.why}</Muted><Btn t="Send the link to my computer" kind="soft" on={act(() => say('Link emailed to sam@example.co.uk'))} /></Card>;
export const OwnerOnly = ({ P }) => <Card><H2>Only Sam can open {P ? '"' + P.name + '"' : 'this'}</H2><Btns style={{ marginBottom: 0 }}><Btn t="Ask Sam" kind="soft" on={act(() => say('Sam has been asked'))} /></Btns></Card>;

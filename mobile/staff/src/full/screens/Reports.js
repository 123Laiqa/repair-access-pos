import React from 'react';
import { View } from 'react-native';
import { S, act, back, canConnect, go, openDrive, priceOf, say, sheet, shut, useShop } from '../shop';
import { PRICES, REPORTS, WEEK } from '../sample';
import { K, shopName } from '../kind';
import { listName } from '../desk.data';
import { FormSheet, Head } from '../sheets';
import { connect } from './Connect';
import { Bar, Btn, Btns, Card, Cols, Full, Good, H2, Li, Muted, Stack, Stat, Stats, T, Table, TurnHint } from '../kit';

const Choose = ({ R }) => <View><Head t={R.n} s="December 2026, all branches" /><Stack><Btn t="Open in Google Drive" on={act(() => { shut(); openDrive(R.id); })} /><Btn t="See it here" kind="soft" on={act(() => go('report', R.id))} /></Stack></View>;
export function Reports() {
  useShop();
  return <Cols><Full>{S.drive ? <Good t="Google Drive is connected. Tap a report to open it there, or see it here." /> : <Card><H2>Connect Google Drive</H2><Muted style={{ marginBottom: 12 }}>Your reports open in your own Google Drive, where you can read, print and share them.</Muted>{canConnect() ? <Btn t="Connect Google Drive" on={act(() => connect('Google Drive and Sheets'))} /> : <Muted>Ask Sam to connect it.</Muted>}</Card>}</Full>{['Money', 'Sales', 'Repairs', 'Stock', 'Staff'].filter(g => REPORTS.some(r => r.g === g)).map(g => <Card key={g}><H2>{g}</H2>{REPORTS.filter(r => r.g === g).map((r, i) => <Li key={r.id} first={!i} n={r.n} on={act(() => sheet(Choose, { R: r }))} />)}</Card>)}</Cols>;
}
export function Report({ a }) { const R = REPORTS.find(r => r.id === a); return <View><Card><H2>December 2026</H2><TurnHint cols={R.cols.length} /><Table cols={R.cols} rows={R.rows} /></Card><Btn t="Open in Google Drive" on={act(() => openDrive(a))} /></View>; }
const TAB = { parts: 'Part prices', repairs: 'Repair prices', buy: 'Buy prices', sell: 'Sell prices', acc: 'Accessory prices' };
export const docName = a => (a.startsWith('prices') ? TAB[a.split(':')[1] || 'repairs'] + (a.endsWith(':trade') ? ', trade' : a.split(':')[3] ? `, ${listName(a.split(':')[2])}, ${a.endsWith('app') ? 'App' : 'Web'}` : '') : REPORTS.find(r => r.id === a).n);
export function Doc({ a }) {
  const D = a.startsWith('prices') ? PRICES[a.slice(7) || 'repairs'] : null, R = D ? { cols: ['Model', ...D.cols], rows: D.rows.map(r => r.map((v, i) => (i ? priceOf(v) : v))) } : REPORTS.find(r => r.id === a);
  return <View style={{ margin: -16, backgroundColor: '#fff', minHeight: '100%' }}><View style={{ backgroundColor: '#1d7345', paddingHorizontal: 16, paddingVertical: 12 }}><T b="800" size={16} color="#fff">{docName(a)}, December 2026</T><T size={13} color="#dff3e7">Google Sheets · {shopName()} POS</T></View>
    <View style={{ padding: 16 }}><Muted style={{ marginBottom: 8 }}>This is how the sheet looks. The finished app opens it in your own Google Drive.</Muted><TurnHint cols={R.cols.length} /><Table cols={R.cols} rows={R.rows} /><Btns style={{ marginTop: 16 }}><Btn small kind="soft" t="Share" on={act(() => sheet(FormSheet, { t: 'Share this sheet', fields: [{ l: 'Email', v: 'accounts@example.co.uk' }, { l: 'They can', v: 'Read it^Change it' }], button: 'Share', send: v => say('Shared with ' + v[0]) }))} /><Btn small kind="soft" t="Print" on={act(() => say('Sent to your printer'))} /><Btn small kind="light" t="Back to the app" on={act(back)} /></Btns></View></View>;
}
export function Dashboard() {
  useShop();
  return <Cols><Full><Stats>{[['Taken this month', '£17,410', 'up 8%'], ['Left after costs', '£2,644', 'after pay and bills'], K.rep ? ['Repairs finished', '133', 'this month'] : ['Items sold', '260', 'this month'], ['Owed to you', '£640', '4 accounts']].map((s, i) => <Stat key={s[0]} l={s[0]} v={s[1]} h={s[2]} on={act(() => (i === 0 ? go('report', 'revenue') : i === 1 ? go('report', 'profit') : i === 2 ? go('report', K.rep ? 'repairs' : 'items') : go('ra.credit-accounts.aged')))} />)}</Stats></Full><Card><H2>Sales this week</H2>{WEEK.map(d => <Bar key={d[0]} l={d[0]} p={d[1]} s={d[2]} />)}</Card><Card><H2>Look at</H2><Li first n="Targets" s="High Street is at 82%" on={act(() => go('ra.dashboard.targets'))} /><Li n="Business figures" s="Average sale £49.10" on={act(() => go('ra.dashboard.business'))} /><Li n="Reports" s="Open in Google Drive" on={act(() => go('ra.reports'))} /></Card></Cols>;
}

import React from 'react';
import { View } from 'react-native';
import { S, act, flip, go, isOn, say, sheet, shut, tab, useShop } from '../shop';
import { STAFF } from '../sample';
import { AskSheet, FormSheet, Head } from '../sheets';
import { Btn, Btns, Card, Cols, H1, H2, Icon, Li, Muted, Pill, Stack, Toggle } from '../kit';

const grant = s => act(() => { s.on = !s.on; say(s.n + (s.on ? ' can open Connectors' : " can't open Connectors")); });
const Person = ({ s }) => <View><Head t={s.n} s={s.r + ' · High Street'} /><Toggle first n="Can open Connectors" s="Google Drive, Facebook, card machines and the rest" v={s.on} on={grant(s)} /><Stack style={{ marginTop: 10 }}><Btn t="Change role" kind="soft" on={act(() => sheet(FormSheet, { t: 'Change role', s: s.n, fields: [{ l: 'Role', v: [s.r, ...['Manager', 'Cashier', 'Technician', 'Saturday staff'].filter(r => r !== s.r)].join('^') }, { l: 'Branch', v: 'High Street^Market Hall^Both' }], button: 'Save role', send: v => { [s.r] = v; say(s.n + ' is now ' + v[0]); } }))} /><Btn t="Send a new password link" kind="soft" on={act(() => { shut(); say('Link sent to ' + s.n); })} /><Btn t="Remove from the shop" kind="danger" on={act(() => sheet(AskSheet, { t: 'Remove ' + s.n + '?', s: 'They can no longer sign in. Their sales and repairs stay.', yes: 'Yes, remove', send: () => { STAFF.splice(STAFF.indexOf(s), 1); say(s.n + ' removed'); } }))} /></Stack></View>;
export function Staff() {
  useShop();
  const add = () => sheet(FormSheet, { t: 'Add someone', fields: [{ l: 'Name', v: '' }, { l: 'Email', v: 'name@example.co.uk' }, { l: 'Role', v: 'Cashier^Technician^Manager' }, { l: 'Branch', v: 'High Street^Market Hall^Both' }], button: 'Send invite', send: v => { STAFF.push({ id: Date.now(), n: v[0], r: v[2], on: false }); say('Invite sent to ' + v[0]); } });
  return <View><Card><H2>Your team</H2><Li first n="Sam Taylor" s="Owner" right={<Pill t={S.as === 'owner' ? 'You' : 'Owner'} tone="o" />} on={act(() => go('ra.my.profile'))} />{STAFF.map(s => <Li key={s.id} n={s.n} s={s.r + (s.on ? ' · can open Connectors' : '')} on={act(() => sheet(Person, { s }))} />)}</Card><Btns><Btn t="+ Add someone" on={act(add)} /><Btn t="Staff roles" kind="light" on={act(() => go('ra.staff-roles'))} /><Btn t="Who can open what" kind="light" on={act(() => go('ra.w118.access.index'))} /></Btns></View>;
}
export function Roles() {
  useShop();
  const L = S.roles ||= ['Saturday staff'];
  return <Cols>{L.map(n => <Card key={n}><H2>{n}</H2><Muted>Starts from Cashier. Switch off what they should not see.</Muted>{[['Checkout, receipts and invoices', 1], ['Returns and refunds', 0], ['Till money and expenses', 0], ['Repairs', 1], ['Customers', 1], ['Products and stock', 1], ['Mailbox, chat and WhatsApp', 0]].map((x, i) => <Toggle key={x[0]} first={!i} n={x[0]} v={isOn(n + i, !!x[1])} on={act(() => flip(n + i, !!x[1]))} />)}</Card>)}
    <View><Btn t="+ New role" kind="soft" style={{ marginBottom: 9 }} on={act(() => sheet(FormSheet, { t: 'New role', fields: [{ l: 'Name', v: '' }, { l: 'Starts from', v: 'Cashier^Technician^Manager' }], button: 'Make role', send: v => { L.push(v[0]); say(v[0] + ' added'); } }))} /><Muted style={{ marginVertical: 8 }}>A role takes things away. To give someone more, use Who can open what.</Muted><Btn t="Who can open what" kind="light" on={act(() => go('ra.w118.access.index'))} /></View></Cols>;
}
export const lookAs = w => { S.as = w; tab('ra.pos'); say(w === 'owner' ? 'You are Sam, the owner' : 'You are looking as Alex, a manager'); };
export function Access() {
  useShop();
  return <Cols><Card><H2>Connectors</H2><Muted>Google Drive, Facebook, card machines and the rest. Only you can open them unless you switch someone on.</Muted>{STAFF.map((s, i) => <Toggle key={s.id} first={!i} n={s.n} s={s.r} v={s.on} on={grant(s)} />)}</Card><Card><H2>Customer service</H2><Muted>Complaints and support</Muted>{STAFF.map((s, i) => <Toggle key={s.id} first={!i} n={s.n} s={s.r} v={isOn('cs' + s.id, !i)} on={act(() => flip('cs' + s.id, !i))} />)}</Card><Card><H2>See what Alex sees</H2><Muted style={{ marginBottom: 10 }}>Look at the app as a manager, with your choices above.</Muted><Btn t="Look as Alex" kind="soft" on={act(() => lookAs('staff'))} /></Card></Cols>;
}
export function Clock() {
  useShop();
  return <Card><View style={{ alignItems: 'center', paddingVertical: 16 }}><Icon name="cal" size={52} color="#22935a" /><H1 style={{ marginTop: 6 }}>{S.rest ? 'On a break' : S.clock ? 'Working since 9:02' : 'Not clocked in'}</H1><Muted>High Street</Muted></View><Stack>{S.rest ? null : <Btn t={S.clock ? 'Clock out' : 'Clock in'} on={act(() => { S.clock = !S.clock; say(S.clock ? 'Clocked in' : 'Clocked out'); })} />}{S.clock ? <Btn t={S.rest ? 'End the break' : 'Start a break'} kind={S.rest ? 'main' : 'light'} on={act(() => { S.rest = !S.rest; })} /> : null}</Stack></Card>;
}
export function Plugins() {
  useShop();
  return <View><Muted style={{ marginBottom: 12 }}>Switch parts of the POS on or off for your shop.</Muted><Card><Cols>{['Repairs', 'Checkout', 'Phone buying', 'Damaged stock', 'Expenses', 'Gift cards', 'Loyalty points', 'Staff hours', 'Estimates and leads', 'Repeat bills', 'Trade credit', 'Sound alerts'].map((n, i) => <Toggle key={n} first={!i} n={n} v={isOn('pl' + i, i < 8)} on={act(() => flip('pl' + i, i < 8))} />)}</Cols></Card></View>;
}

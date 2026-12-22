import React, { useState } from 'react';
import { FlatList, Linking, Pressable, ScrollView, Text, View } from 'react-native';
import * as api from './api';
import { money, okEmail, orderTone } from './rules';
import { Button, c, card, Field, H1, H2, Icon, Link, Muted, Notice, Pill, Row, State } from './ui';

const SUBJECTS = ['General enquiry', 'Trade account', 'Order question', 'Stock & availability', 'Other'];

/** Sign in, new account, codes by email and a new password: one screen, one step at a time. */
export function SignIn({ signedIn, first }) {
  const [step, setStep] = useState(first || 'in');
  const [f, setF] = useState({ name: '', email: '', password: '', code: '' }); const [reset, setReset] = useState(null);
  const [err, setErr] = useState(null); const [ok, setOk] = useState(null); const [busy, setBusy] = useState(false);
  const go = (s, msg) => { setStep(s); setErr(null); setOk(msg || null); setF(x => ({ ...x, code: '', password: s === 'in' || s === 'new' ? x.password : '' })); };
  const run = async fn => { setBusy(true); setErr(null); setOk(null); try { await fn(); } catch (e) { setErr(e.message); } setBusy(false); };
  const box = (k, label, more) => <Field label={label} value={f[k]} onChangeText={v => setF(x => ({ ...x, [k]: v }))} autoCapitalize="none" autoCorrect={false} {...more} />;
  const email = box('email', 'Email', { keyboardType: 'email-address', autoComplete: 'email', textContentType: 'username' });
  const code = box('code', 'Code from your email', { keyboardType: 'number-pad', autoComplete: 'one-time-code', textContentType: 'oneTimeCode' });
  const password = (l, n) => box('password', l, { secureTextEntry: true, autoComplete: n ? 'new-password' : 'current-password', textContentType: n ? 'newPassword' : 'password' });
  const mail = () => { if (!okEmail(f.email)) throw new Error('Check your email address.'); };
  const long = () => { if (f.password.length < 8) throw new Error('Use at least 8 characters for the password.'); };
  const steps = {
    in: ['Sign in', 'Use the same email and password as before.', <>{email}{password('Password')}</>, 'Sign in', async () => {
      mail(); if (!f.password) throw new Error('Enter your password.');
      const r = await api.signIn(f.email, f.password);
      if (r.user) return signedIn(r.user);
      if (r.verify) { await api.resendCode(f.email).catch(() => {}); setStep('verify'); return setOk('Confirm your email first. We have sent you a code.'); }
      go('phone', 'This is a new phone, so SPT has emailed you a code.');
    }],
    phone: ['Check your email', null, code, 'Continue', async () => signedIn(await api.confirmPhone(f.email, f.code))],
    new: ['New trade account', 'SPT sells to trade customers.', <>{box('name', 'Your name', { autoCapitalize: 'words', autoComplete: 'name' })}{email}{password('Password', true)}</>, 'Create account', async () => {
      if (!f.name.trim()) throw new Error('Enter your name.'); mail(); long(); await api.register(f); setStep('verify'); setOk('We have emailed you a code.'); }],
    verify: ['Confirm your email', null, code, 'Confirm', async () => {
      await api.verifyEmail(f.email, f.code);
      const r = f.password ? await api.signIn(f.email, f.password).catch(() => ({})) : {};
      if (r.user) return signedIn(r.user);
      r.code ? go('phone', 'Email confirmed. SPT has emailed one more code for this phone.') : go('in', 'Email confirmed. Now sign in.');
    }],
    forgot: ['Forgot your password?', 'We will email you a code.', email, 'Send code', async () => { mail(); await api.forgot(f.email); go('code', 'If that email has an account, a code is on its way.'); }],
    code: ['Check your email', null, code, 'Continue', async () => { const r = await api.resetCode(f.email, f.code); if (!r.resetToken) throw new Error(r.message || 'That code did not work.'); setReset(r.resetToken); go('password'); }],
    password: ['Choose a new password', null, password('New password', true), 'Save password', async () => { long(); await api.resetPassword(f.email, reset, f.password); go('in', 'Password changed. Now sign in.'); }],
  };
  const [title, sub, body, button, act] = steps[step];
  return (
    <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, maxWidth: 480, width: '100%', alignSelf: 'center' }}>
      <H1>{title}</H1>{sub ? <Muted style={{ marginBottom: 14 }}>{sub}</Muted> : null}
      <Notice text={ok} tone="ok" /><Notice text={err} />{body}
      <Button title={button} busy={busy} onPress={() => run(act)} />
      {step === 'in' ? <><Link title="Forgot your password?" onPress={() => go('forgot')} /><Link title="New to SPT? Create an account" onPress={() => go('new')} /></> : null}
      {step === 'verify' ? <Link title="Send the code again" onPress={() => run(async () => { await api.resendCode(f.email); setOk('Sent. Check your spam folder too.'); })} /> : null}
      {step !== 'in' ? <Link title="Back to sign in" onPress={() => go('in')} /> : null}
    </ScrollView>
  );
}

export function Orders({ user, open }) {
  const list = api.useList(user ? api.paths.orders(user._id) : null); const [seen, setSeen] = useState(null);
  if (!user) return <View style={{ padding: 28, alignItems: 'center', gap: 14 }}><Icon n="orders" size={44} color="#a9bbd3" /><Muted>Sign in to see your orders.</Muted><Button title="Sign in" onPress={() => open('signin')} /></View>;
  return (
    <FlatList data={list.data || []} keyExtractor={o => o._id || o.orderId} contentContainerStyle={{ padding: 14 }} onRefresh={list.reload} refreshing={!!(list.loading && list.data)}
      ListHeaderComponent={<><H1>Orders</H1>{list.error && list.data ? <Notice tone="warn" text={list.error} /> : null}</>} ListEmptyComponent={<State list={list} empty="No orders yet." />}
      renderItem={({ item: o }) => { const id = o._id || o.orderId, items = o.items || []; return (
        <Pressable accessibilityRole="button" accessibilityLabel={'Order ' + o.orderId} onPress={() => setSeen(seen === id ? null : id)} style={card}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 10 }}><View style={{ gap: 6, flex: 1 }}><Text style={{ fontWeight: '800', color: c.ink, fontSize: 15 }}>{o.orderId}</Text><Muted style={{ fontSize: 13 }}>{[o.createdAt && new Date(o.createdAt).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }), items.length + (items.length === 1 ? ' item' : ' items')].filter(Boolean).join(' · ')}</Muted></View>
            <View style={{ alignItems: 'flex-end', gap: 6 }}><Text style={{ fontWeight: '800', color: c.brand, fontSize: 17 }}>{o.total == null ? '' : money(o.total)}</Text>{o.status ? <Pill text={o.status.charAt(0).toUpperCase() + o.status.slice(1)} tone={orderTone(o.status)} /> : null}</View></View>
          {seen === id ? <View style={{ borderTopWidth: 1, borderTopColor: c.line, marginTop: 12, paddingTop: 8 }}>{items.map((i, k) => <Text key={k} style={{ color: c.ink, paddingVertical: 4 }}>{i.quantity} × {i.name || i.title || 'Item'}</Text>)}</View> : null}
        </Pressable>); }} />
  );
}

export function More({ user, open, signOut }) {
  const page = p => () => Linking.openURL(api.site + p);
  const list = user && user.priceListId && typeof user.priceListId === 'object' ? user.priceListId.name : null;
  return (
    <ScrollView contentContainerStyle={{ padding: 14 }}>
      <View style={card}>{user ? <><H2>{user.businessName || user.name}</H2><Muted>{user.email}</Muted>{list ? <Muted>Price list: {list}</Muted> : null}</> : <><H2>Your SPT account</H2><Muted style={{ marginBottom: 12 }}>Sign in to order and see your orders.</Muted><Button title="Sign in" onPress={() => open('signin')} /></>}</View>
      <View style={[card, { padding: 0, overflow: 'hidden' }]}><Row title="Contact SPT" onPress={() => open('contact')} /><Row title="Privacy policy" onPress={page('/privacy-policy/')} />{user ? <Row title="Delete my account" onPress={() => open('contact', { remove: true })} /> : null}</View>
      {user ? <Button soft title="Sign out" onPress={signOut} /> : null}
    </ScrollView>
  );
}

export function Contact({ user, remove }) {
  const u = user || {};
  const [f, setF] = useState({ fullName: u.name || '', email: u.email || '', phone: u.phone || '', businessName: u.businessName || '', subject: remove ? 'Trade account' : 'General enquiry', message: remove ? 'Please delete my SPT account and my personal details.' : '' });
  const [s, setS] = useState({});
  const box = (k, label, more) => <Field label={label} value={f[k]} onChangeText={v => setF(x => ({ ...x, [k]: v }))} {...more} />;
  const send = async () => {
    if (!f.fullName.trim() || !f.phone.trim() || !okEmail(f.email)) return setS({ err: 'Fill in your name, email and phone.' });
    if (f.message.trim().length < 10) return setS({ err: 'Write a little more in the message.' });
    setS({ busy: true });
    try { await api.contact(Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v.trim()]))); setS({ ok: true }); } catch (e) { setS({ err: e.message }); }
  };
  if (s.ok) return <View style={{ padding: 20 }}><Notice tone="ok" text={remove ? 'Your request has been sent. SPT will email you when your account is deleted.' : 'Your message has been sent. SPT will get back to you.'} /></View>;
  return (
    <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 16, maxWidth: 560, width: '100%', alignSelf: 'center' }}>
      <H1>{remove ? 'Delete my account' : 'Contact SPT'}</H1>{remove ? <Muted style={{ marginBottom: 14 }}>This sends SPT a request to delete your account.</Muted> : null}
      {box('fullName', 'Your name')}{box('email', 'Email', { keyboardType: 'email-address', autoCapitalize: 'none', editable: !(remove && u.email) })}{box('phone', 'Phone', { keyboardType: 'phone-pad' })}
      {remove ? null : <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 12 }}>{SUBJECTS.map(x => <Pressable key={x} accessibilityRole="radio" accessibilityState={{ checked: f.subject === x }} onPress={() => setF(y => ({ ...y, subject: x }))} style={{ minHeight: 44, justifyContent: 'center', borderRadius: 99, borderWidth: 1, borderColor: f.subject === x ? c.brand : c.line, backgroundColor: f.subject === x ? c.tint : '#fff', paddingHorizontal: 14 }}><Text style={{ color: f.subject === x ? c.brand : c.ink, fontWeight: '600' }}>{x}</Text></Pressable>)}</View>}
      {box('message', 'Message', { multiline: true, style: { minHeight: 110, paddingTop: 12, textAlignVertical: 'top' } })}
      <Notice text={s.err} /><Button title={remove ? 'Send the request' : 'Send'} busy={s.busy} onPress={send} />
    </ScrollView>
  );
}

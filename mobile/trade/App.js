import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { Alert, KeyboardAvoidingView, Platform, Pressable, RefreshControl, ScrollView, Text, TextInput, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import * as Device from 'expo-device';
import * as api from './src/api';
import * as B from './src/basket';
import { cfg } from './src/config';
import { c, card, money } from './src/theme';
import { Button, Eyebrow, Field, H1, H2, Muted, Notice, Pill } from './src/ui';

// Trade buyer app (internal test). A shop's owner or manager orders from its trade suppliers: one supplier per order,
// that shop's trade prices, and the supplier answers in its POS. No payment, stock movement or invoice happens here.
export default function App() {
  const [boot, setBoot] = useState(null);
  const [ctx, setCtx] = useState(null);
  useEffect(() => { api.restore().then(async r => { setBoot(r); if (r.signedIn) { try { setCtx(await api.context()); } catch (e) { setBoot({ ...r, signedIn: false }); } } }); }, []);
  const signedOut = useCallback(() => { setCtx(null); setBoot(b => ({ ...b, signedIn: false })); }, []);
  if (!boot) return null;
  return (
    <SafeAreaProvider>
      <StatusBar style="dark" />
      <SafeAreaView style={{ flex: 1, backgroundColor: c.bg }}>
        {!ctx ? <SignIn server={boot.server} onDone={setCtx} /> : <Main ctx={ctx} onSignOut={signedOut} />}
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

function Brand() {
  const [first, ...rest] = cfg.appName.split(' ');
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 22 }}>
      <View style={{ width: 36, height: 36, borderRadius: 11, backgroundColor: c.brandDark, alignItems: 'center', justifyContent: 'center' }}>
        <Text style={{ color: '#fff', fontWeight: '800' }}>{cfg.standalone ? first[0] : 'RA'}</Text>
      </View>
      <Text style={{ fontSize: 19, fontWeight: '800', color: c.dark }}>{first} <Text style={{ color: c.brand }}>{rest.join(' ')}</Text></Text>
    </View>
  );
}

function SignIn({ server, onDone }) {
  const [step, setStep] = useState('password');
  const [f, setF] = useState({ server: server || '', email: '', password: '', code: '' });
  const [challenge, setChallenge] = useState(null);
  const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const set = k => v => setF(s => ({ ...s, [k]: v }));
  const go = async () => {
    setErr(null); setBusy(true);
    try {
      if (step === 'password') {
        if (!api.locked && !server) await api.setServer(f.server);
        const r = await api.login(f.email.trim(), f.password, Device.deviceName || Device.modelName || 'Phone');
        setChallenge(r.challenge_token); setStep('code');
      } else {
        await api.verify(challenge, f.code.trim());
        onDone(await api.context());
      }
    } catch (e) {
      if (e.body && e.body.error === 'mfa_setup_required') setErr('Set up two-step sign-in on the Repair Access website first, then sign in here.');
      else setErr(e.message);
    } finally { setBusy(false); }
  };
  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={{ padding: 22, paddingTop: 40 }} keyboardShouldPersistTaps="handled">
        <Brand />
        <View style={card}>
          <Eyebrow>{step === 'password' ? 'Trade sign in' : 'Two-step sign-in'}</Eyebrow>
          <H1>{step === 'password' ? 'Welcome back' : 'Enter your code'}</H1>
          <Muted style={{ marginBottom: 16 }}>{step === 'password'
            ? (cfg.standalone ? 'For shops ' + cfg.appName + ' has approved for trade. Use your shop owner or manager account.' : 'For shops approved by a trade supplier. Use your shop owner or manager account.')
            : 'Open your authenticator app and enter the 6-digit code, or a recovery code.'}</Muted>
          <Notice text={err} />
          {step === 'password' ? <>
            {!api.locked && !server ? <Field label="Repair Access address" value={f.server} onChangeText={set('server')} autoCapitalize="none" autoCorrect={false} keyboardType="url" placeholder="https://pos.example.co.uk" /> : null}
            <Field label="Email" value={f.email} onChangeText={set('email')} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" textContentType="username" />
            <Field label="Password" value={f.password} onChangeText={set('password')} secureTextEntry autoComplete="password" textContentType="password" onSubmitEditing={go} />
          </> : <Field label="Code" value={f.code} onChangeText={set('code')} keyboardType="number-pad" autoComplete="one-time-code" textContentType="oneTimeCode" maxLength={11} autoFocus onSubmitEditing={go} />}
          <Button title={step === 'password' ? 'Continue' : 'Sign in'} onPress={go} busy={busy} />
          {step === 'code' ? <Button title="Back" kind="light" style={{ marginTop: 10 }} onPress={() => { setStep('password'); setErr(null); }} /> : null}
        </View>
        <Muted style={{ textAlign: 'center' }}>Internal test build. Not for public distribution.</Muted>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const TABS = [['shop', 'Shop'], ['basket', 'Basket'], ['orders', 'Orders'], ['account', 'Account']];
function Main({ ctx, onSignOut }) {
  const [tab, setTab] = useState('shop');
  const [basket, setBasket] = useState(B.empty());
  const [supplier, setSupplier] = useState(null);
  const handle = e => { if (e && (e.status === 401 || e.status === 423)) onSignOut(); };
  const n = B.count(basket);
  return (
    <View style={{ flex: 1 }}>
      <View style={{ paddingHorizontal: 18, paddingVertical: 12, backgroundColor: '#fff', borderBottomWidth: 1, borderColor: c.stroke, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <View style={{ flex: 1 }}><Text style={{ fontWeight: '800', color: c.dark, fontSize: 16 }}>{ctx.shop.name}</Text><Muted>{ctx.user.name} · trade buying</Muted></View>
        <Pill text={cfg.standalone ? cfg.appName : 'Trade'} />
      </View>
      <View style={{ flex: 1 }}>
        {tab === 'shop' ? <Shop supplier={supplier} setSupplier={setSupplier} basket={basket} setBasket={setBasket} onError={handle} />
          : tab === 'basket' ? <Basket basket={basket} setBasket={setBasket} onPlaced={() => { setBasket(B.empty()); setTab('orders'); }} onError={handle} />
          : tab === 'orders' ? <Orders onError={handle} />
          : <Account ctx={ctx} onSignOut={onSignOut} />}
      </View>
      <View accessibilityRole="tablist" style={{ flexDirection: 'row', backgroundColor: '#fff', borderTopWidth: 1, borderColor: c.stroke, paddingBottom: 4 }}>
        {TABS.map(([k, label]) => (
          <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: tab === k }} onPress={() => setTab(k)} style={{ flex: 1, alignItems: 'center', paddingVertical: 12 }}>
            <Text style={{ fontWeight: '700', color: tab === k ? c.brand : '#60758c' }}>{label}{k === 'basket' && n ? ' (' + n + ')' : ''}</Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

function useLoad(fn, deps, onError) {
  const [data, setData] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const load = useCallback(async () => { setBusy(true); setErr(null); try { setData(await fn()); } catch (e) { setErr(e); onError && onError(e); } finally { setBusy(false); } }, deps); // eslint-disable-line
  useEffect(() => { load(); }, [load]);
  return { data, err, busy, load };
}

const LINES = { part: 'Parts', accessory: 'Accessories', device: 'Devices' };

function Shop({ supplier, setSupplier, basket, setBasket, onError }) {
  const list = useLoad(() => api.suppliers(), [], onError);
  useEffect(() => {
    const all = list.data && list.data.suppliers;
    if (!all || supplier) return;
    if (api.locked) setSupplier(all.find(s => s.id === cfg.supplierId) || { id: cfg.supplierId, name: cfg.appName, lines: [] });
    else if (all.length === 1) setSupplier(all[0]);
  }, [list.data]); // eslint-disable-line
  if (list.err && list.err.body && list.err.body.error) return <ScrollView contentContainerStyle={{ padding: 18 }}><Notice text={list.err.message} /></ScrollView>;
  if (!supplier) {
    return (
      <ScrollView contentContainerStyle={{ padding: 18 }} refreshControl={<RefreshControl refreshing={list.busy} onRefresh={list.load} />}>
        <Eyebrow>Your suppliers</Eyebrow><H1>Who are you buying from?</H1>
        <Muted style={{ marginBottom: 14 }}>Each order goes to one supplier, at the prices that supplier set for your shop.</Muted>
        <Notice text={list.err && list.err.message} />
        {(list.data ? list.data.suppliers : []).map(s => (
          <Pressable key={s.id} accessibilityRole="button" onPress={() => setSupplier(s)} style={card}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
              <Text style={{ fontSize: 16, fontWeight: '800', color: c.dark, flex: 1 }}>{s.name}</Text>
              {s.taking_orders ? null : <Pill text="Not taking orders" tone="warn" />}
            </View>
            <Muted>{s.lines.length ? s.lines.map(l => LINES[l]).join(', ') : 'Nothing offered to your shop yet'}{s.price_list ? ' · ' + s.price_list : ''}</Muted>
          </Pressable>
        ))}
      </ScrollView>
    );
  }
  return <Catalogue supplier={supplier} back={api.locked ? null : () => setSupplier(null)} basket={basket} setBasket={setBasket} onError={onError} />;
}

function Catalogue({ supplier, back, basket, setBasket, onError }) {
  const [q, setQ] = useState(''); const [search, setSearch] = useState('');
  const [line, setLine] = useState(null);
  const cat = useLoad(() => api.catalogue(supplier.id, search), [supplier.id, search], onError);
  const items = useMemo(() => ((cat.data && cat.data.items) || []).filter(i => !line || i.line === line), [cat.data, line]);
  const lines = useMemo(() => [...new Set(((cat.data && cat.data.items) || []).map(i => i.line))], [cat.data]);
  const change = (item, qty) => {
    const r = B.setQty(basket, supplier, item, qty);
    if (r.conflict) {
      Alert.alert('One supplier per order', 'Your basket has items from ' + basket.supplier.name + '. Send or empty that basket before buying from ' + supplier.name + '.');
      return;
    }
    setBasket(r.basket);
  };
  return (
    <ScrollView contentContainerStyle={{ padding: 18 }} keyboardShouldPersistTaps="handled" refreshControl={<RefreshControl refreshing={cat.busy} onRefresh={cat.load} />}>
      {back ? <Button title="‹ All suppliers" kind="light" small style={{ alignSelf: 'flex-start', marginBottom: 12 }} onPress={back} /> : null}
      <Eyebrow>Supplier</Eyebrow><H1>{supplier.name}</H1>
      {cat.data && cat.data.supplier.price_list ? <Muted style={{ marginBottom: 10 }}>Your prices: {cat.data.supplier.price_list}</Muted> : null}
      <TextInput value={q} onChangeText={setQ} onSubmitEditing={() => setSearch(q.trim())} returnKeyType="search" placeholder="Search name or SKU" placeholderTextColor="#a3afbc"
        accessibilityLabel="Search name or SKU" style={{ borderWidth: 1, borderColor: '#cfdfed', borderRadius: 10, paddingHorizontal: 12, paddingVertical: 10, fontSize: 16, backgroundColor: '#fff', marginBottom: 10 }} />
      {lines.length > 1 ? (
        <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12, flexWrap: 'wrap' }}>
          {[null, ...lines].map(l => <Button key={l || 'all'} small kind={line === l ? 'primary' : 'soft'} title={l ? LINES[l] : 'All'} onPress={() => setLine(l)} />)}
        </View>
      ) : null}
      <Notice text={cat.err && cat.err.message} />
      {cat.data && !items.length ? <Muted>{search ? 'Nothing matches that search.' : 'This supplier has nothing offered to your shop yet.'}</Muted> : null}
      {items.map(i => {
        const qty = (basket.lines[i.id] && basket.lines[i.id].qty) || 0;
        return (
          <View key={i.id} style={[card, { paddingVertical: 12 }]}>
            <Text style={{ fontWeight: '700', color: c.dark, fontSize: 15 }}>{i.name}</Text>
            <View style={{ flexDirection: 'row', gap: 8, alignItems: 'center', marginTop: 4, marginBottom: 8 }}>
              <Muted>{i.sku}</Muted><Pill text={LINES[i.line] || i.line} /><Pill text={i.in_stock ? 'In stock' : 'Ask supplier'} tone={i.in_stock ? 'ok' : 'warn'} />
            </View>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
              <Text style={{ fontWeight: '800', color: c.dark, fontSize: 16 }}>{money(i.unit_pence)}</Text>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                <Button small kind="light" title="−" onPress={() => change(i, qty - 1)} disabled={!qty} />
                <Text style={{ minWidth: 28, textAlign: 'center', fontWeight: '800', color: c.dark }} accessibilityLabel={'Quantity ' + qty}>{qty}</Text>
                <Button small kind="soft" title="+" onPress={() => change(i, qty + 1)} />
              </View>
            </View>
          </View>
        );
      })}
    </ScrollView>
  );
}

function Basket({ basket, setBasket, onPlaced, onError }) {
  const [note, setNote] = useState('');
  const [key, setKey] = useState(api.requestKey()); // kept across retries so a resend never makes a second order
  const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const lines = Object.values(basket.lines);
  if (!lines.length) return <ScrollView contentContainerStyle={{ padding: 18 }}><H1>Basket</H1><Muted>Your basket is empty. Add items from a supplier on the Shop tab.</Muted></ScrollView>;
  const send = async () => {
    setErr(null); setBusy(true);
    try { await api.placeOrder(B.payload(basket, key, note.trim())); setKey(api.requestKey()); setNote(''); onPlaced(); }
    catch (e) { setErr(e.message); onError(e); }
    finally { setBusy(false); }
  };
  return (
    <ScrollView contentContainerStyle={{ padding: 18 }} keyboardShouldPersistTaps="handled">
      <Eyebrow>Order for</Eyebrow><H1>{basket.supplier.name}</H1>
      <Muted style={{ marginBottom: 14 }}>Your supplier confirms the order in their POS. Nothing is paid or taken from stock here.</Muted>
      <View style={card}>
        {lines.map(l => (
          <View key={l.item.id} style={{ flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 6 }}>
            <Text style={{ color: c.ink, flex: 1 }}>{l.qty} × {l.item.name}</Text>
            <Text style={{ color: c.dark, fontWeight: '700' }}>{money(l.qty * l.item.unit_pence)}</Text>
          </View>
        ))}
        <View style={{ borderTopWidth: 1, borderColor: c.stroke, marginTop: 8, paddingTop: 8, flexDirection: 'row', justifyContent: 'space-between' }}>
          <Text style={{ fontWeight: '800', color: c.dark }}>Total</Text><Text style={{ fontWeight: '800', color: c.dark }}>{money(B.total(basket))}</Text>
        </View>
      </View>
      <Field label="Note for the supplier (optional)" value={note} onChangeText={setNote} multiline maxLength={1000} />
      <Notice text={err} />
      <Button title="Send order" onPress={send} busy={busy} />
      <Button title="Empty basket" kind="light" style={{ marginTop: 10 }} onPress={() => setBasket(B.empty())} />
    </ScrollView>
  );
}

function Orders({ onError }) {
  const list = useLoad(() => api.orders(), [], onError);
  const [msg, setMsg] = useState(null);
  const cancel = async o => {
    try { await api.cancelOrder(o.id); setMsg(null); list.load(); } catch (e) { setMsg(e.message); onError(e); }
  };
  const tone = s => (s === 'accepted' ? 'ok' : s === 'requested' ? 'info' : s === 'rejected' ? 'bad' : 'warn');
  return (
    <ScrollView contentContainerStyle={{ padding: 18 }} refreshControl={<RefreshControl refreshing={list.busy} onRefresh={list.load} />}>
      <H1>Orders</H1>
      <Notice text={msg || (list.err && list.err.message)} />
      {list.data && !list.data.orders.length ? <Muted>No trade orders yet.</Muted> : null}
      {(list.data ? list.data.orders : []).map(o => (
        <View key={o.id} style={card}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
            <Text style={{ fontWeight: '800', color: c.dark, fontSize: 16 }}>{o.ref} · {o.supplier.name}</Text>
            <Pill text={o.status_label} tone={tone(o.status)} />
          </View>
          <Muted>{o.created_at.slice(0, 16)} · {o.lines.length} item{o.lines.length === 1 ? '' : 's'} · {money(o.total_pence)}</Muted>
          {o.lines.map((l, i) => <Text key={i} style={{ color: c.ink, marginTop: 4 }}>{l.quantity} × {l.name} <Text style={{ color: c.muted }}>({l.sku})</Text></Text>)}
          {o.supplier_note ? <Muted style={{ marginTop: 6 }}>Supplier: {o.supplier_note}</Muted> : null}
          {o.status === 'requested' ? <Button title="Cancel order" kind="danger" small style={{ marginTop: 10, alignSelf: 'flex-start' }} onPress={() => cancel(o)} /> : null}
        </View>
      ))}
    </ScrollView>
  );
}

function Account({ ctx, onSignOut }) {
  const [busy, setBusy] = useState(false);
  return (
    <ScrollView contentContainerStyle={{ padding: 18 }}>
      <H2>Signed in</H2>
      <View style={card}>
        <Text style={{ fontWeight: '800', color: c.dark }}>{ctx.user.name}</Text>
        <Muted>{ctx.shop.name} · {ctx.user.role}</Muted>
        <Muted>{api.getServer()}</Muted>
      </View>
      <Button title="Sign out of this phone" kind="danger" busy={busy} onPress={async () => { setBusy(true); await api.logout().catch(() => {}); onSignOut(); }} />
      <Muted style={{ textAlign: 'center', marginTop: 14 }}>Internal test build {require('./package.json').version}</Muted>
    </ScrollView>
  );
}

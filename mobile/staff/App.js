import React, { useCallback, useEffect, useState } from 'react';
import { KeyboardAvoidingView, Linking, Platform, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import * as Device from 'expo-device';
import * as api from './src/api';
import { c, card, money } from './src/theme';
import { Button, Eyebrow, Field, H1, H2, Muted, Notice, Pill, statusTone } from './src/ui';
import StockScreen from './src/StockScreen';
import PageHelpScreen, { PageHelpCard } from './src/PageHelpScreen';
import ConnectorScreen, { ConnectorCard } from './src/ConnectorScreen';
import SellScreen from './src/SellScreen';
import PrintersScreen from './src/PrintersScreen';
import * as push from './src/push';
import * as offline from './src/offline';
import DeskApp from './src/desk/DeskApp';
import TradeApp from './src/trade/TradeApp';
import RetailApp from './src/retail/RetailApp';
import WithEva from './src/web/WithEva';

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
        {!ctx ? <SignIn server={boot.server} onDone={setCtx} />
          : ctx.needs_branch_choice ? <ChooseBranch ctx={ctx} onDone={setCtx} onSignOut={signedOut} />
          : <Shop ctx={ctx} setCtx={setCtx} onSignOut={signedOut} />}
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

function Brand() {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 22 }}>
      <View style={{ width: 36, height: 36, borderRadius: 11, backgroundColor: c.brandDark, alignItems: 'center', justifyContent: 'center' }}><Text style={{ color: '#fff', fontWeight: '800' }}>RA</Text></View>
      <Text style={{ fontSize: 19, fontWeight: '800', color: c.dark }}>Repair Access <Text style={{ color: c.brand }}>Staff</Text></Text>
    </View>
  );
}

// ---- sign in: password, then the authenticator code (or, for an admin without one, a skip) -------------------------------------
function SignIn({ server, onDone }) {
  const [step, setStep] = useState('password');
  const [f, setF] = useState({ server: server || '', email: '', password: '', code: '' });
  const [challenge, setChallenge] = useState(null); const [recovery, setRecovery] = useState(false); // its letters need the full keyboard
  const [skips, setSkips] = useState(0); // how many the server says are left, on the web and here together
  const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const [other, setOther] = useState(!server || server !== api.defaultServer);
  const set = k => v => setF(s => ({ ...s, [k]: v }));
  const go = async () => {
    setErr(null); setBusy(true);
    try {
      if (step === 'password') {
        await api.setServer(f.server);
        const r = await api.login(f.email.trim(), f.password, Device.deviceName || Device.modelName || 'Phone');
        setChallenge(r.challenge_token); setStep('code');
      } else {
        await (step === 'skip' ? api.skipSetup(challenge) : api.verify(challenge, f.code.trim()));
        onDone(await api.context());
      }
    } catch (e) {
      const b = e.body || {};
      if (b.error === 'mfa_setup_required' && b.skip_token) { setChallenge(b.skip_token); setSkips(b.skips_left); setStep('skip'); }
      else if (b.error === 'mfa_setup_required') { setStep('password'); setErr((b.skips_left === 0 ? 'You have used all three skips. ' : '') + 'Set up two-step sign-in on the POS website first (Account › Two-step sign-in), then sign in here.'); }
      else if (step === 'skip' && e.status === 401) { setErr('That sign-in timed out. Enter your password again.'); setStep('password'); }
      else if (step === 'code' && e.status === 410) { setErr('That sign-in timed out. Enter your password again.'); setStep('password'); }
      else setErr(e.message);
    } finally { setBusy(false); }
  };
  if (step === 'skip') return (
    <ScrollView contentContainerStyle={{ padding: 22, paddingTop: 40 }}>
      <Brand />
      <View style={card}>
        <Eyebrow>Two-step sign-in</Eyebrow>
        <H1>Set up your authenticator</H1>
        <Muted style={{ marginBottom: 12 }}>Set it up on the POS website (Account › Set up two-step sign-in), then sign in here.</Muted>
        <Muted style={{ marginBottom: 16 }}>{'You can skip this for now. You have ' + skips + (skips === 1 ? ' skip' : ' skips') + ' left, on the website and in this app together. ' + (skips === 1 ? 'Next time you sign in you will need to set it up.' : 'After that you will need to set it up to sign in.')}</Muted>
        <Notice text={err} />
        <Button title="Skip for now" onPress={go} busy={busy} />
        <Button title="Back" kind="light" style={{ marginTop: 10 }} onPress={() => { setStep('password'); setErr(null); }} />
      </View>
    </ScrollView>
  );
  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={{ padding: 22, paddingTop: 40 }} keyboardShouldPersistTaps="handled">
        <Brand />
        <View style={card}>
          <Eyebrow>{step === 'password' ? 'Sign in' : 'Two-step sign-in'}</Eyebrow>
          <H1>{step === 'password' ? 'Welcome back' : 'Enter your code'}</H1>
          <Muted style={{ marginBottom: 16 }}>{step === 'password' ? 'Use the same email and password as the POS website.' : recovery ? 'Enter one of the recovery codes you saved. Each works once.' : 'Open your authenticator app and enter the 6-digit code.'}</Muted>
          <Notice text={err} />
          {step === 'password' ? <>
            {other ? <Field label="POS address" value={f.server} onChangeText={set('server')} autoCapitalize="none" autoCorrect={false} keyboardType="url" placeholder="https://pos.example.co.uk" /> : null}
            <Field label="Email" value={f.email} onChangeText={set('email')} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" textContentType="username" />
            <Field label="Password" value={f.password} onChangeText={set('password')} secureTextEntry autoComplete="password" textContentType="password" onSubmitEditing={go} />
          </> : <Field key={recovery ? 'recovery' : 'code'} label={recovery ? 'Recovery code' : 'Code'} value={f.code} onChangeText={set('code')} {...(recovery ? { autoCapitalize: 'characters', autoCorrect: false, placeholder: 'ABCDE-12345' } : { keyboardType: 'number-pad', autoComplete: 'one-time-code', textContentType: 'oneTimeCode' })} maxLength={11} autoFocus onSubmitEditing={go} />}
          <Button title={step === 'password' ? 'Continue' : 'Sign in'} onPress={go} busy={busy} />
          {step === 'code' ? <Button title={recovery ? 'Use my authenticator app' : 'Use a recovery code'} kind="light" style={{ marginTop: 10 }} onPress={() => { setRecovery(!recovery); set('code')(''); setErr(null); }} /> : null}
          {step === 'code' ? <Button title="Back" kind="light" style={{ marginTop: 10 }} onPress={() => { setStep('password'); setErr(null); }} /> : null}
        </View>
        {step === 'password' && !other ? <Button title="Use a different POS address" kind="light" onPress={() => setOther(true)} /> : null}
        <PrivacyLink />
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

// Google Play wants the privacy policy inside the app too. It opens in the phone's browser: the site around it also sells the POS, which the app must not.
function PrivacyLink() {
  return <Pressable accessibilityRole="link" onPress={() => Linking.openURL((api.defaultServer || api.getServer()) + '/privacy').catch(() => {})} style={{ minHeight: 48, marginTop: 8, alignItems: 'center', justifyContent: 'center' }}>
    <Text style={{ color: c.dark, fontWeight: '700', textDecorationLine: 'underline' }}>Privacy policy</Text>
  </Pressable>;
}

function ChooseBranch({ ctx, onDone, onSignOut }) {
  const [err, setErr] = useState(null);
  return (
    <ScrollView contentContainerStyle={{ padding: 22, paddingTop: 40 }}>
      <Brand />
      <Eyebrow>{ctx.shop.name}</Eyebrow><H1>Where are you working?</H1>
      <Muted style={{ marginBottom: 16 }}>You can only choose branches you are assigned to.</Muted>
      <Notice text={err} />
      {ctx.branches.map(b => (
        <Pressable key={b.id} accessibilityRole="button" onPress={async () => { try { onDone(await api.chooseBranch(b.id)); } catch (e) { setErr(e.message); } }} style={[card, { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }]}>
          <Text style={{ fontSize: 16, fontWeight: '700', color: c.dark }}>{b.name}</Text>{b.warehouse ? <Pill text="Warehouse" /> : null}
        </Pressable>
      ))}
      {!ctx.branches.length ? <Notice text="You are not assigned to any branch yet. Ask the shop owner." /> : null}
      <Button title="Sign out" kind="light" onPress={async () => { await api.logout().catch(() => {}); onSignOut(); }} />
    </ScrollView>
  );
}

// One app for every shop: the login decides. A shop with its own customer app gets its dashboard; every other shop, and
// everyone while the server's RA_MOBILE_FULL_APP switch is off, gets the app below.
function Shop(props) {
  const { ctx, onSignOut } = props, [setup, setSetup] = useState(null), [err, setErr] = useState(null);
  const ask = useCallback(() => { setErr(null); api.setup().then(setSetup, e => { if (e.status === 404) setSetup({ desk: null }); else if (e.status === 401 || e.status === 423) onSignOut(); else setErr(e.message); }); }, [onSignOut]);
  useEffect(ask, [ask, ctx.user.id]);
  const handle = useCallback(e => { if (e.status === 401 || e.status === 423) onSignOut(); }, [onSignOut]);
  if (err) return <View style={{ padding: 22, paddingTop: 40 }}><Brand /><Notice text={err} /><Button title="Try again" onPress={ask} /></View>;
  if (!setup) return null;
  if (!setup.desk && !(setup.app && setup.app.pages)) return <Main {...props} />;
  const app = ctx.app || {}, boss = ['owner', 'manager'].includes(ctx.user.role);
  // The everyday pages that already work with the POS, inside the dashboard's app.
  const pages = [
    app.sales && ['sale', 'New sale', 'cart', () => <SellScreen onError={handle} canPrint={!!app.printing} canCard={!!app.card_payments} shopName={ctx.shop.name} />],
    ['stock', 'Products and stock', 'box', () => <StockScreen onError={handle} canDamaged={ctx.features.includes('damaged-stock')} canPhoto={boss} canPrint={!!app.printing} />],
    setup.kind.rep && ['repairs', 'Repairs', 'tool', () => <RepairPages onError={handle} />],
    app.page_help && ['pages', 'Requests from our team', 'horn', back => <PageHelpScreen onBack={back} onError={handle} />],
    app.connector && ['connector', 'Waiting for your yes', 'tick', back => <ConnectorScreen onBack={back} onError={handle} />],
    ['account', 'My account and phones', 'user', () => <Account {...props} />],
  ].filter(Boolean);
  // The phone trader's view, for the shops named on the server (RA_MOBILE_TRADE_SHOPS). Eva's button is in the corner, so her tabs only show on her own page.
  if (setup.trade) return <WithEva setup={setup} onError={handle} corner>{onEva => <TradeApp ctx={ctx} setup={setup} pages={pages.filter(p => ['pages', 'connector', 'account'].includes(p[0]))} onError={handle} onEva={onEva} ticket={(id, back) => <RepairDetail id={id} onBack={back} onError={handle} />} />}</WithEva>;
  return <WithEva setup={setup} onError={handle}>{onEva => (setup.desk ? <DeskApp ctx={ctx} setup={setup} pages={pages} onError={handle} onEva={onEva} />
    : <RetailApp {...props} setup={setup} pages={pages} onError={handle} onEva={onEva} />)}</WithEva>;
}
function RepairPages({ onError }) {
  const [id, setId] = useState(null);
  return id ? <RepairDetail id={id} onBack={() => setId(null)} onError={onError} /> : <Repairs onOpen={setId} onError={onError} />;
}

// ---- signed in --------------------------------------------------------------------------
const TABS = [['home', 'Home'], ['repairs', 'Repairs'], ['sell', 'Sell'], ['stock', 'Stock'], ['account', 'Account']];
const SELLERS = ['owner', 'manager', 'cashier'];
function Main({ ctx, setCtx, onSignOut }) {
  const [tab, setTab] = useState('home');
  const [openRepair, setOpenRepair] = useState(null);
  const repairsOn = ctx.features.includes('retail-repairs');
  const tabs = TABS.filter(([k]) => (k !== 'repairs' || repairsOn) && (k !== 'sell' || (SELLERS.includes(ctx.user.role) && !!(ctx.app && ctx.app.sales))));
  // Push alerts and any cash sales kept offline: both quietly do nothing while their server switch is off.
  useEffect(() => { push.register(ctx.app && ctx.app.push_project_id); offline.syncAll().catch(() => {}); }, [ctx.app && ctx.app.push_project_id]);
  const branch = ctx.branches.find(b => b.id === ctx.active_branch_id);
  const handle = e => { if (e.status === 401 || e.status === 423) onSignOut(); };
  return (
    <View style={{ flex: 1 }}>
      <View style={{ paddingHorizontal: 18, paddingVertical: 12, backgroundColor: '#fff', borderBottomWidth: 1, borderColor: c.stroke, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <View><Text style={{ fontWeight: '800', color: c.dark, fontSize: 16 }}>{ctx.shop.name}</Text><Muted>{branch ? branch.name : ''} · {ctx.user.name}</Muted></View>
        <Pill text={ctx.user.role[0].toUpperCase() + ctx.user.role.slice(1)} />
      </View>
      <View style={{ flex: 1 }}>
        {openRepair ? <RepairDetail id={openRepair} onBack={() => setOpenRepair(null)} onError={handle} />
          : tab === 'home' ? <Home ctx={ctx} onError={handle} go={t => setTab(t)} />
          : tab === 'pages' ? <PageHelpScreen onBack={() => setTab('home')} onError={handle} />
          : tab === 'connector' ? <ConnectorScreen onBack={() => setTab('home')} onError={handle} />
          : tab === 'repairs' ? <Repairs onOpen={setOpenRepair} onError={handle} />
          : tab === 'sell' ? <SellScreen onError={handle} canPrint={!!(ctx.app && ctx.app.printing)} canCard={!!(ctx.app && ctx.app.card_payments)} shopName={ctx.shop.name} />
          : tab === 'stock' ? <StockScreen onError={handle} canDamaged={ctx.features.includes('damaged-stock')} canPhoto={['owner', 'manager'].includes(ctx.user.role)} canPrint={!!(ctx.app && ctx.app.printing)} />
          : <Account ctx={ctx} setCtx={setCtx} onSignOut={onSignOut} />}
      </View>
      <View accessibilityRole="tablist" style={{ flexDirection: 'row', backgroundColor: '#fff', borderTopWidth: 1, borderColor: c.stroke, paddingBottom: 4 }}>
        {tabs.map(([k, label]) => (
          <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: tab === k }} onPress={() => { setOpenRepair(null); setTab(k); }} style={{ flex: 1, alignItems: 'center', paddingVertical: 12 }}>
            <Text style={{ fontWeight: '700', color: tab === k ? c.brand : '#60758c' }}>{label}</Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

function useLoad(fn, deps) {
  const [data, setData] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const load = useCallback(async () => { setBusy(true); setErr(null); try { setData(await fn()); } catch (e) { setErr(e); } finally { setBusy(false); } }, deps); // eslint-disable-line
  useEffect(() => { load(); }, [load]);
  return { data, err, busy, load };
}

function Stat({ label, value, hint, onPress }) {
  return (
    <Pressable onPress={onPress} disabled={!onPress} style={[card, { flex: 1, minWidth: 140, marginHorizontal: 5 }]}>
      <Text style={{ fontSize: 12, color: '#6c8097', fontWeight: '700' }}>{label}</Text>
      <Text style={{ fontSize: 28, fontWeight: '800', color: c.dark, marginVertical: 4 }}>{value}</Text>
      {hint ? <Muted style={{ fontSize: 12 }}>{hint}</Muted> : null}
    </Pressable>
  );
}

function Home({ ctx, onError, go }) {
  const { data, err, busy, load } = useLoad(() => api.home(), []);
  const [showMoney, setShowMoney] = useState(false);
  useEffect(() => { if (err) onError(err); }, [err]);
  const r = data && data.repairs;
  return (
    <ScrollView contentContainerStyle={{ padding: 13 }} refreshControl={<RefreshControl refreshing={busy} onRefresh={load} />}>
      <View style={{ paddingHorizontal: 5 }}><Eyebrow>Today</Eyebrow><H1>Hello, {ctx.user.name.split(' ')[0]}</H1></View>
      <Notice text={err && err.message} />
      {ctx.app && ctx.app.connector ? <ConnectorCard onOpen={() => go('connector')} /> : null}
      {ctx.app && ctx.app.page_help ? <PageHelpCard onOpen={() => go('pages')} /> : null}
      {data ? <>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
          {data.sales_today ? <Stat label="Sales today" value={data.sales_today.total_pence != null ? (showMoney ? money(data.sales_today.total_pence) : '£ •••') : String(data.sales_today.count)}
            hint={data.sales_today.total_pence != null ? (showMoney ? data.sales_today.count + ' sales · tap to hide' : 'Tap to show') : 'sales at this branch'}
            onPress={data.sales_today.total_pence != null ? () => setShowMoney(s => !s) : null} /> : null}
          {ctx.features.includes('retail-repairs') ? <>
            <Stat label={ctx.user.role === 'technician' ? 'My open jobs' : 'Open repairs'} value={String(r.open)} hint={r.due_today ? r.due_today + ' due today' : 'none overdue'} onPress={() => go('repairs')} />
            <Stat label="Ready to collect" value={String(r.ready)} hint="waiting for the customer" onPress={() => go('repairs')} />
            <Stat label="Waiting for parts" value={String(r.waiting_parts)} onPress={() => go('repairs')} />
          </> : null}
          {data.low_stock != null ? <Stat label="Low stock lines" value={String(data.low_stock)} hint="2 or fewer at this branch" onPress={() => go('stock')} /> : null}
        </View>
      </> : null}
    </ScrollView>
  );
}

const FILTERS = [['active', 'Active'], ['open', 'In the workshop'], ['ready', 'Ready'], ['all', 'All']];
function Repairs({ onOpen, onError }) {
  const [q, setQ] = useState(''); const [filter, setFilter] = useState('active'); const [query, setQuery] = useState('');
  const { data, err, busy, load } = useLoad(() => api.repairs(query, filter), [query, filter]);
  useEffect(() => { if (err) onError(err); }, [err]);
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }} refreshControl={<RefreshControl refreshing={busy} onRefresh={load} />} keyboardShouldPersistTaps="handled">
      <Field placeholder="Search ticket, device, IMEI or customer" value={q} onChangeText={setQ} onSubmitEditing={() => setQuery(q)} returnKeyType="search" autoCapitalize="none" />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 12 }}>
        {FILTERS.map(([k, label]) => <Pressable key={k} onPress={() => setFilter(k)} style={{ paddingHorizontal: 13, paddingVertical: 8, borderRadius: 999, marginRight: 8, borderWidth: 1, borderColor: filter === k ? '#cfe3fb' : c.stroke, backgroundColor: filter === k ? c.sky : '#fff' }}><Text style={{ fontWeight: '700', color: filter === k ? '#1974da' : '#60758c' }}>{label}</Text></Pressable>)}
      </ScrollView>
      <Notice text={err && err.message} />
      {data && data.repairs.map(r => (
        <Pressable key={r.id} accessibilityRole="button" onPress={() => onOpen(r.id)} style={card}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: 6 }}><Text style={{ fontWeight: '800', color: c.dark }}>{r.ticket} · {r.device}</Text><Pill text={r.status_label} tone={statusTone(r.status)} /></View>
          <Muted>{r.customer || 'Customer'}{r.assignee ? ' · ' + r.assignee : ''}{r.due_date ? ' · due ' + r.due_date : ''}</Muted>
        </Pressable>
      ))}
      {data && !data.repairs.length ? <Muted style={{ textAlign: 'center', marginTop: 30 }}>No repairs match.</Muted> : null}
    </ScrollView>
  );
}

function RepairDetail({ id, onBack, onError }) {
  const { data, err, busy, load } = useLoad(() => api.repair(id), [id]);
  const [note, setNote] = useState(''); const [saving, setSaving] = useState(null); const [msg, setMsg] = useState(null); const [saveErr, setSaveErr] = useState(null);
  useEffect(() => { if (err) onError(err); }, [err]);
  const LABEL = { pending: 'Booked in', diagnosing: 'Diagnosing', waiting_approval: 'Awaiting approval', waiting_parts: 'Waiting for parts', in_progress: 'In progress', ready: 'Ready', completed: 'Completed', cancelled: 'Cancelled' };
  const change = async s => {
    setSaving(s); setMsg(null); setSaveErr(null);
    try { await api.setStatus(id, s, note); setNote(''); setMsg('Status changed to ' + LABEL[s] + '.'); await load(); } catch (e) { setSaveErr(e.message); onError(e); } finally { setSaving(null); }
  };
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }} refreshControl={<RefreshControl refreshing={busy} onRefresh={load} />} keyboardShouldPersistTaps="handled">
      <Button title="‹ All repairs" kind="light" small onPress={onBack} style={{ alignSelf: 'flex-start', marginBottom: 12 }} />
      <Notice text={err && err.message} /><Notice text={msg} tone="ok" /><Notice text={saveErr} />
      {data ? <>
        <View style={card}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}><Eyebrow>Ticket {data.ticket}</Eyebrow><Pill text={data.status_label} tone={statusTone(data.status)} /></View>
          <H1 style={{ fontSize: 22, marginTop: 6 }}>{data.device}</H1>
          <Muted>{data.customer || 'Customer'}{data.assignee ? ' · Technician: ' + data.assignee : ''}</Muted>
          <Text style={{ color: c.ink, marginTop: 10 }}>{data.fault}</Text>
          {data.imei_serial ? <Muted style={{ marginTop: 6 }}>IMEI/serial: {data.imei_serial}</Muted> : null}
          {data.quote_pence != null ? <Muted style={{ marginTop: 6 }}>Quote: {money(data.quote_pence)}</Muted> : null}
        </View>
        {data.next_statuses.length ? <View style={card}>
          <H2>Change status</H2>
          <Field label="Note (optional)" value={note} onChangeText={setNote} multiline style={{ minHeight: 60 }} />
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
            {data.next_statuses.map(s => <Button key={s} small title={LABEL[s] || s} kind={s === 'ready' ? 'primary' : s === 'cancelled' ? 'danger' : 'soft'} busy={saving === s} disabled={!!saving} onPress={() => change(s)} />)}
          </View>
          <Muted style={{ marginTop: 10 }}>Collection is recorded at the counter with the verified handover.</Muted>
        </View> : null}
        <View style={card}>
          <H2>History</H2>
          {data.events.map((e, i) => <View key={i} style={{ paddingVertical: 8, borderTopWidth: i ? 1 : 0, borderColor: '#eaf0f6' }}>
            <Text style={{ fontWeight: '700', color: c.dark }}>{e.to_label}</Text>
            <Muted>{new Date(e.at).toLocaleString()}{e.by ? ' · ' + e.by : ''}</Muted>{e.note ? <Text style={{ color: c.ink }}>{e.note}</Text> : null}
          </View>)}
        </View>
      </> : null}
    </ScrollView>
  );
}

function Account({ ctx, setCtx, onSignOut }) {
  const { data, load } = useLoad(() => api.sessions(), []);
  const [err, setErr] = useState(null);
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }}>
      <View style={card}><Eyebrow>Signed in</Eyebrow><H2 style={{ marginTop: 4 }}>{ctx.user.name}</H2><Muted>{ctx.shop.name} · {ctx.user.role}</Muted><Muted>POS: {api.getServer()}</Muted></View>
      <Notice text={err} />
      {ctx.branches.length > 1 ? <View style={card}><H2>Branch</H2>
        {ctx.branches.map(b => <Pressable key={b.id} onPress={async () => { try { setCtx(await api.chooseBranch(b.id)); } catch (e) { setErr(e.message); } }} style={{ paddingVertical: 11, flexDirection: 'row', justifyContent: 'space-between' }}>
          <Text style={{ color: c.dark, fontWeight: b.id === ctx.active_branch_id ? '800' : '500' }}>{b.name}</Text>{b.id === ctx.active_branch_id ? <Pill text="Current" tone="ok" /> : null}</Pressable>)}
      </View> : null}
      {ctx.app && ctx.app.printing ? <PrintersScreen shopName={ctx.shop.name} /> : null}
      <View style={card}><H2>Signed-in phones</H2>
        {data && data.sessions.map(s => <View key={s.id} style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 8 }}>
          <View><Text style={{ color: c.dark, fontWeight: '700' }}>{s.device}{s.id === data.current_session_id ? ' (this phone)' : ''}</Text><Muted>{s.platform === 'ios' ? 'iPhone' : 'Android'}</Muted></View>
          {s.id !== data.current_session_id ? <Button small kind="danger" title="Sign out" onPress={async () => { await api.revokeSession(s.id).catch(e => setErr(e.message)); load(); }} /> : null}
        </View>)}
      </View>
      <Button title="Sign out of this phone" kind="danger" onPress={async () => { await api.logout().catch(() => {}); onSignOut(); }} />
      <PrivacyLink />
      <Muted style={{ textAlign: 'center', marginTop: 14 }}>Version {require('./package.json').version}</Muted>
    </ScrollView>
  );
}

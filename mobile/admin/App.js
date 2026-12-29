import React, { useCallback, useEffect, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import * as Device from 'expo-device';
import * as api from './src/api';
import { c, card } from './src/theme';
import { Button, Eyebrow, Field, H1, H2, Muted, Notice, Pill } from './src/ui';

const nice = s => String(s || '').replace(/_/g, ' ').replace(/^./, x => x.toUpperCase());
const tone = s => (s === 'approved' ? 'ok' : s === 'pending' ? 'warn' : s === 'suspended' || s === 'rejected' ? 'bad' : 'info');

export default function App() {
  const [boot, setBoot] = useState(null);
  const [me, setMe] = useState(null);
  useEffect(() => { api.restore().then(async r => { setBoot(r); if (r.signedIn) { try { setMe(await api.me()); } catch (e) { setBoot({ ...r, signedIn: false }); } } }); }, []);
  if (!boot) return null;
  return (
    <SafeAreaProvider>
      <StatusBar style="dark" />
      <SafeAreaView style={{ flex: 1, backgroundColor: c.bg }}>
        {!me ? <SignIn server={boot.server} onDone={setMe} /> : <Main me={me} onSignOut={() => setMe(null)} />}
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

function Brand() {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 22 }}>
      <View style={{ width: 36, height: 36, borderRadius: 11, backgroundColor: c.dark, alignItems: 'center', justifyContent: 'center' }}><Text style={{ color: '#fff', fontWeight: '800' }}>SA</Text></View>
      <Text style={{ fontSize: 19, fontWeight: '800', color: c.dark }}>Repair Access <Text style={{ color: c.brand }}>Super Admin</Text></Text>
    </View>
  );
}

function SignIn({ server, onDone }) {
  const [step, setStep] = useState('password');
  const [f, setF] = useState({ server: server || '', email: '', password: '', code: '' });
  const [challenge, setChallenge] = useState(null); const [recovery, setRecovery] = useState(false); // its letters need the full keyboard
  const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const set = k => v => setF(s => ({ ...s, [k]: v }));
  const go = async () => {
    setErr(null); setBusy(true);
    try {
      if (step === 'password') {
        await api.setServer(f.server);
        const r = await api.login(f.email.trim(), f.password, Device.deviceName || Device.modelName || 'Phone');
        setChallenge(r.challenge_token); setStep('code');
      } else { await api.verify(challenge, f.code.trim()); onDone(await api.me()); }
    } catch (e) {
      if (e.body && e.body.error === 'mfa_setup_required') setErr('Set up two-step sign-in on the web first, then sign in here.');
      else if (e.body && e.body.error === 'challenge_expired') { setErr('That sign-in timed out. Enter your password again.'); setStep('password'); }
      else setErr(e.message);
    } finally { setBusy(false); }
  };
  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={{ padding: 22, paddingTop: 40 }} keyboardShouldPersistTaps="handled">
        <Brand />
        <View style={card}>
          <Eyebrow>{step === 'password' ? 'Super Admin sign in' : 'Two-step sign-in'}</Eyebrow>
          <H1>{step === 'password' ? 'Read-only overview' : 'Enter your code'}</H1>
          <Muted style={{ marginBottom: 16 }}>{step === 'password' ? 'For authorised Super Admins only. Shop accounts cannot sign in here.' : recovery ? 'Enter one of the recovery codes you saved. Each works once.' : 'Open your authenticator app and enter the 6-digit code.'}</Muted>
          <Notice text={err} />
          {step === 'password' ? <>
            <Field label="POS address" value={f.server} onChangeText={set('server')} autoCapitalize="none" autoCorrect={false} keyboardType="url" placeholder="https://pos.example.co.uk" />
            <Field label="Email" value={f.email} onChangeText={set('email')} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" textContentType="username" />
            <Field label="Password" value={f.password} onChangeText={set('password')} secureTextEntry autoComplete="password" textContentType="password" onSubmitEditing={go} />
          </> : <Field key={recovery ? 'recovery' : 'code'} label={recovery ? 'Recovery code' : 'Code'} value={f.code} onChangeText={set('code')} {...(recovery ? { autoCapitalize: 'characters', autoCorrect: false, placeholder: 'ABCDE-12345' } : { keyboardType: 'number-pad', autoComplete: 'one-time-code', textContentType: 'oneTimeCode' })} maxLength={11} autoFocus onSubmitEditing={go} />}
          <Button title={step === 'password' ? 'Continue' : 'Sign in'} onPress={go} busy={busy} />
          {step === 'code' ? <Button title={recovery ? 'Use my authenticator app' : 'Use a recovery code'} kind="light" style={{ marginTop: 10 }} onPress={() => { setRecovery(!recovery); set('code')(''); setErr(null); }} /> : null}
        </View>
        <Muted style={{ textAlign: 'center' }}>Internal pilot build. Not for public distribution.</Muted>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

function Main({ me, onSignOut }) {
  const [open, setOpen] = useState(null);
  const signedOut = e => { if (e && e.status === 401) onSignOut(); };
  return (
    <View style={{ flex: 1 }}>
      <View style={{ paddingHorizontal: 18, paddingVertical: 12, backgroundColor: c.dark, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <View><Text style={{ color: '#fff', fontWeight: '800', fontSize: 16 }}>Super Admin</Text><Text style={{ color: '#c3d3e6', fontSize: 13 }}>{me.user.name}</Text></View>
        <Pill text="Read only" />
      </View>
      {open ? <ShopDetail id={open} onBack={() => setOpen(null)} onError={signedOut} /> : <Shops me={me} onOpen={setOpen} onError={signedOut} onSignOut={onSignOut} />}
    </View>
  );
}

function Shops({ me, onOpen, onError, onSignOut }) {
  const [q, setQ] = useState(''); const [status, setStatus] = useState('all');
  const [data, setData] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const load = useCallback(async () => { setBusy(true); setErr(null); try { setData(await api.shops(q.trim(), status)); } catch (e) { setErr(e.message); onError(e); } finally { setBusy(false); } }, [q, status]); // eslint-disable-line
  useEffect(() => { load(); }, [load]);
  const o = me.overview.by_status;
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }} refreshControl={<RefreshControl refreshing={busy} onRefresh={load} />} keyboardShouldPersistTaps="handled">
      <H1>Shops</H1>
      <View style={{ flexDirection: 'row', gap: 8, marginBottom: 14 }}>
        {[['all', 'All', me.overview.shops], ['approved', 'Approved', o.approved], ['pending', 'Pending', o.pending], ['suspended', 'Suspended', o.suspended]].map(([k, label, n]) => (
          <Pressable key={k} accessibilityRole="button" accessibilityState={{ selected: status === k }} onPress={() => setStatus(k)}
            style={{ flex: 1, padding: 10, borderRadius: 12, borderWidth: 1, borderColor: status === k ? c.brand : c.stroke, backgroundColor: status === k ? c.sky : '#fff', alignItems: 'center' }}>
            <Text style={{ fontSize: 20, fontWeight: '800', color: c.dark }}>{n}</Text><Text style={{ fontSize: 11.5, fontWeight: '700', color: c.muted }}>{label}</Text>
          </Pressable>
        ))}
      </View>
      <Field placeholder="Search by shop name" value={q} onChangeText={setQ} autoCorrect={false} />
      <Notice text={err} />
      {(data ? data.shops : []).map(s => (
        <Pressable key={s.id} accessibilityRole="button" onPress={() => onOpen(s.id)} style={[card, { flexDirection: 'row', alignItems: 'center', gap: 10 }]}>
          <View style={{ flex: 1 }}>
            <Text style={{ fontWeight: '800', color: c.dark, fontSize: 15 }}>{s.name}</Text>
            <Muted>{nice(s.mode)} · {s.branches} branch{s.branches === 1 ? '' : 'es'} · {s.staff} staff</Muted>
          </View>
          <Pill text={nice(s.status)} tone={tone(s.status)} />
        </Pressable>
      ))}
      {data && !data.shops.length ? <Muted>No shops match.</Muted> : null}
      <Button title="Sign out" kind="light" style={{ marginTop: 10 }} onPress={async () => { await api.logout().catch(() => {}); onSignOut(); }} />
    </ScrollView>
  );
}

function ShopDetail({ id, onBack, onError }) {
  const [s, setS] = useState(null); const [err, setErr] = useState(null);
  useEffect(() => { api.shop(id).then(r => setS(r.shop)).catch(e => { setErr(e.message); onError(e); }); }, [id]); // eslint-disable-line
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }}>
      <Button title="‹ Back" kind="light" small style={{ alignSelf: 'flex-start', marginBottom: 12 }} onPress={onBack} />
      <Notice text={err} />
      {s ? <>
        <Pill text={nice(s.status)} tone={tone(s.status)} />
        <H1 style={{ marginTop: 8 }}>{s.name}</H1>
        <View style={card}>
          {[['Mode', nice(s.mode)], ['Plan', s.plan], ['Branches', s.branches], ['Staff accounts', s.staff], ['Modules on', s.modules_enabled + ' of ' + s.modules_total],
            ['Joined', s.created_at ? new Date(s.created_at).toLocaleDateString('en-GB') : '—'], ['Last reviewed', s.reviewed_at ? new Date(s.reviewed_at).toLocaleDateString('en-GB') : '—']].map(([k, v]) => (
            <View key={k} style={{ flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 5 }}><Muted>{k}</Muted><Text style={{ color: c.dark, fontWeight: '600' }}>{v}</Text></View>
          ))}
        </View>
        <H2>Modules</H2>
        <View style={card}>
          {s.modules.map(m => (
            <View key={m.key} style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 7, borderBottomWidth: 1, borderColor: '#eef3f9' }}>
              <Text style={{ color: c.ink, flex: 1, paddingRight: 8 }}>{m.name}</Text>
              <Pill text={m.enabled ? 'On' : m.entitled ? 'Off' : 'Not in plan'} tone={m.enabled ? 'ok' : m.entitled ? 'warn' : 'info'} />
            </View>
          ))}
        </View>
        <Muted>Changes are made on the Super Admin website. This app cannot change shops, permissions or payments, or sign in as a shop.</Muted>
      </> : null}
    </ScrollView>
  );
}

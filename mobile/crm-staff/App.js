import React, { useCallback, useEffect, useState } from 'react';
import { KeyboardAvoidingView, Linking, Platform, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import * as Device from 'expo-device';
import * as api from './src/api';
import { c, card, when } from './src/theme';
import { Button, Eyebrow, Field, H1, H2, Muted, Notice, Pill, statusTone } from './src/ui';

const nice = s => String(s || '').replace(/_/g, ' ').replace(/^./, x => x.toUpperCase());

export default function App() {
  const [boot, setBoot] = useState(null);
  const [me, setMe] = useState(null);
  useEffect(() => { api.restore().then(async r => { setBoot(r); if (r.signedIn) { try { setMe((await api.home()).user); } catch (e) { setBoot({ ...r, signedIn: false }); } } }); }, []);
  const signedOut = useCallback(() => { setMe(null); setBoot(b => ({ ...b, signedIn: false })); }, []);
  if (!boot) return null;
  return (
    <SafeAreaProvider>
      <StatusBar style="dark" />
      <SafeAreaView style={{ flex: 1, backgroundColor: c.bg }}>
        {!me ? <SignIn server={boot.server} onDone={setMe} /> : <Main me={me} onSignOut={signedOut} />}
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

function Brand() {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 22 }}>
      <View style={{ width: 34, height: 34, borderRadius: 9, backgroundColor: c.brand, alignItems: 'center', justifyContent: 'center' }}><Text style={{ color: '#fff', fontWeight: '800' }}>SA</Text></View>
      <Text style={{ fontSize: 19, fontWeight: '800', color: c.dark }}>Soft Access <Text style={{ color: c.brand }}>CRM</Text></Text>
    </View>
  );
}

// ---- sign in: password, then the authenticator code -------------------------------------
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
        await api.setServer(f.server);
        const r = await api.login(f.email.trim(), f.password, Device.deviceName || Device.modelName || 'Phone');
        setChallenge(r.challenge); setStep('code');
      } else {
        const r = await api.verify(challenge, f.code.trim());
        onDone(r.user);
      }
    } catch (e) {
      if (e.body && e.body.error === 'mfa_setup_required') setErr('Set up two-step sign-in in the CRM on the web first (Security), then sign in here.');
      else if (e.body && e.body.error === 'expired') { setErr('That sign-in timed out. Enter your password again.'); setStep('password'); }
      else setErr(e.message);
    } finally { setBusy(false); }
  };
  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={{ padding: 22, paddingTop: 40 }} keyboardShouldPersistTaps="handled">
        <Brand />
        <View style={card}>
          <Eyebrow>{step === 'password' ? 'Staff sign in' : 'Two-step sign-in'}</Eyebrow>
          <H1>{step === 'password' ? 'Welcome back' : 'Enter your code'}</H1>
          <Muted style={{ marginBottom: 16 }}>{step === 'password' ? 'Use your Soft Access CRM account. You see the same work you see on the web.' : 'Open your authenticator app and enter the 6-digit code, or a recovery code.'}</Muted>
          <Notice text={err} />
          {step === 'password' ? <>
            <Field label="CRM address" value={f.server} onChangeText={set('server')} autoCapitalize="none" autoCorrect={false} keyboardType="url" placeholder="https://crm.example.co.uk" />
            <Field label="Email" value={f.email} onChangeText={set('email')} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" textContentType="username" />
            <Field label="Password" value={f.password} onChangeText={set('password')} secureTextEntry autoComplete="password" textContentType="password" onSubmitEditing={go} />
          </> : <Field label="Code" value={f.code} onChangeText={set('code')} keyboardType="number-pad" autoComplete="one-time-code" textContentType="oneTimeCode" maxLength={11} autoFocus onSubmitEditing={go} />}
          <Button title={step === 'password' ? 'Continue' : 'Sign in'} onPress={go} busy={busy} />
          {step === 'code' ? <Button title="Back" kind="light" style={{ marginTop: 10 }} onPress={() => { setStep('password'); setErr(null); }} /> : null}
        </View>
        <Muted style={{ textAlign: 'center' }}>Internal pilot build. Not for public distribution.</Muted>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

// ---- signed in --------------------------------------------------------------------------
const TABS = [['home', 'Home'], ['tasks', 'Tasks'], ['follow', 'Follow-ups'], ['tickets', 'Tickets'], ['account', 'Account']];
function Main({ me, onSignOut }) {
  const [tab, setTab] = useState('home');
  const [open, setOpen] = useState(null); // {type, id}
  const handle = e => { if (e.status === 401) onSignOut(); };
  return (
    <View style={{ flex: 1 }}>
      <View style={{ paddingHorizontal: 18, paddingVertical: 12, backgroundColor: c.side, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <View><Text style={{ fontWeight: '800', color: '#fff', fontSize: 16 }}>Soft Access CRM</Text><Text style={{ color: '#cbd5e1', fontSize: 13 }}>{me.name}</Text></View>
        {me.roles[0] ? <Pill text={me.roles[0].split(' /')[0]} /> : null}
      </View>
      <View style={{ flex: 1 }}>
        {open && open.type === 'task' ? <TaskDetail id={open.id} onBack={() => setOpen(null)} onError={handle} />
          : open && open.type === 'ticket' ? <TicketDetail id={open.id} onBack={() => setOpen(null)} onError={handle} />
          : tab === 'home' ? <Home onError={handle} go={setTab} />
          : tab === 'tasks' ? <Tasks me={me} onOpen={id => setOpen({ type: 'task', id })} onError={handle} />
          : tab === 'follow' ? <FollowUps onError={handle} />
          : tab === 'tickets' ? <Tickets onOpen={id => setOpen({ type: 'ticket', id })} onError={handle} />
          : <Account me={me} onSignOut={onSignOut} />}
      </View>
      <View accessibilityRole="tablist" style={{ flexDirection: 'row', backgroundColor: '#fff', borderTopWidth: 1, borderColor: c.stroke, paddingBottom: 4 }}>
        {TABS.map(([k, label]) => (
          <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: tab === k }} onPress={() => { setOpen(null); setTab(k); }} style={{ flex: 1, alignItems: 'center', paddingVertical: 12 }}>
            <Text style={{ fontWeight: '700', fontSize: 12.5, color: tab === k ? c.brand : '#64748b' }}>{label}</Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

function useLoad(fn, deps, onError) {
  const [data, setData] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const load = useCallback(async () => { setBusy(true); setErr(null); try { setData(await fn()); } catch (e) { setErr(e.message); onError && onError(e); } finally { setBusy(false); } }, deps); // eslint-disable-line
  useEffect(() => { load(); }, [load]);
  return { data, setData, err, busy, load };
}

const Screen = ({ busy, onRefresh, children }) => (
  <ScrollView contentContainerStyle={{ padding: 16 }} refreshControl={<RefreshControl refreshing={!!busy} onRefresh={onRefresh} />} keyboardShouldPersistTaps="handled">{children}</ScrollView>
);

function Segments({ value, options, onChange }) {
  return (
    <View style={{ flexDirection: 'row', gap: 8, marginBottom: 14, flexWrap: 'wrap' }}>
      {options.map(([k, label]) => (
        <Pressable key={k} accessibilityRole="button" accessibilityState={{ selected: value === k }} onPress={() => onChange(k)}
          style={{ paddingHorizontal: 12, paddingVertical: 7, borderRadius: 999, borderWidth: 1, borderColor: value === k ? c.brand : c.stroke, backgroundColor: value === k ? c.sky : '#fff' }}>
          <Text style={{ fontWeight: '700', color: value === k ? c.brandDark : c.ink, fontSize: 13 }}>{label}</Text>
        </Pressable>
      ))}
    </View>
  );
}

function Home({ onError, go }) {
  const { data, err, busy, load } = useLoad(() => api.home(), [], onError);
  const n = data ? data.counts : {};
  const tiles = [['tasks', 'My open tasks', n.tasks, n.tasks_overdue ? n.tasks_overdue + ' overdue' : null], ['tasks', 'Waiting for my review', n.reviews],
    ['follow', 'Follow-ups due today', n.follow_ups_due], ['tickets', 'My open tickets', n.tickets]];
  return (
    <Screen busy={busy} onRefresh={load}>
      <Eyebrow>Today</Eyebrow><H1>Hello{data ? ', ' + data.user.name.split(' ')[0] : ''}</H1>
      <Muted style={{ marginBottom: 16 }}>Your assigned work. Finance, payroll and admin stay on the web.</Muted>
      <Notice text={err} />
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>
        {tiles.map(([t, label, v, sub]) => (
          <Pressable key={label} accessibilityRole="button" onPress={() => go(t)} style={[card, { width: '47%', marginBottom: 0 }]}>
            <Text style={{ fontSize: 30, fontWeight: '800', color: c.dark }}>{v == null ? '–' : v}</Text>
            <Muted>{label}</Muted>
            {sub ? <View style={{ marginTop: 6 }}><Pill text={sub} tone="bad" /></View> : null}
          </Pressable>
        ))}
      </View>
    </Screen>
  );
}

function Row({ title, sub, right, onPress, tone }) {
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={[card, { flexDirection: 'row', alignItems: 'center', gap: 10 }]}>
      <View style={{ flex: 1 }}><Text style={{ fontWeight: '700', color: c.dark, fontSize: 15 }}>{title}</Text>{sub ? <Muted>{sub}</Muted> : null}</View>
      {right ? <Pill text={right} tone={tone} /> : null}
    </Pressable>
  );
}

function Tasks({ me, onOpen, onError }) {
  const [view, setView] = useState('mine');
  const { data, err, busy, load } = useLoad(() => api.tasks(view), [view], onError);
  const opts = [['mine', 'Mine'], ['review', 'To review'], ['done', 'Done (14 days)']];
  return (
    <Screen busy={busy} onRefresh={load}>
      <H1>Tasks</H1>
      <Segments value={view} options={opts} onChange={setView} />
      <Notice text={err} />
      {data && !data.tasks.length ? <Muted>Nothing here.</Muted> : null}
      {(data ? data.tasks : []).map(t => (
        <Row key={t.id} onPress={() => onOpen(t.id)} title={t.title} sub={[t.client, t.branch, 'Due ' + when(t.due_at)].filter(Boolean).join(' · ')}
          right={t.overdue ? 'Overdue' : nice(t.status)} tone={t.overdue ? 'bad' : statusTone(t.status)} />
      ))}
    </Screen>
  );
}

function TaskDetail({ id, onBack, onError }) {
  const { data, setData, err, busy, load } = useLoad(() => api.task(id), [id], onError);
  const [form, setForm] = useState(null); // 'finish' | 'block' | 'return'
  const [f, setF] = useState({ note: '', url: '' });
  const [msg, setMsg] = useState(null); const [saving, setSaving] = useState(false);
  const t = data && data.task;
  const act = async (action, extra) => {
    setMsg(null); setSaving(true);
    try { setData(await api.taskAction(id, action, extra)); setForm(null); setF({ note: '', url: '' }); setMsg({ tone: 'ok', text: 'Saved.' }); }
    catch (e) { setMsg({ tone: 'bad', text: e.message }); onError(e); } finally { setSaving(false); }
  };
  const label = { start: 'Start', pause: 'Pause', block: 'Blocked…', finish: 'Finish…', approve: 'Approve', return: 'Return…' };
  return (
    <Screen busy={busy} onRefresh={load}>
      <Button title="‹ Back" kind="light" small style={{ alignSelf: 'flex-start', marginBottom: 12 }} onPress={onBack} />
      <Notice text={err} />
      {t ? <>
        <Pill text={t.overdue ? 'Overdue' : nice(t.status)} tone={t.overdue ? 'bad' : statusTone(t.status)} />
        <H1 style={{ marginTop: 8 }}>{t.title}</H1>
        <Muted style={{ marginBottom: 14 }}>{[t.client, t.branch].filter(Boolean).join(' · ')}</Muted>
        <View style={card}>
          <Line k="Due" v={when(t.due_at)} /><Line k="Estimate" v={t.estimate_minutes + ' min'} /><Line k="Time spent" v={t.minutes_spent + ' min'} />
          <Line k="Owner" v={t.owner || '—'} />{t.reviewer ? <Line k="Reviewer" v={t.reviewer} /> : null}
          {t.blocker ? <Notice text={t.blocker} /> : null}
        </View>
        {t.instructions ? <View style={card}><H2>Instructions</H2><Text style={{ color: c.ink, lineHeight: 20 }}>{t.instructions}</Text></View> : null}
        {t.evidence_note || t.evidence_url ? <View style={card}><H2>Evidence</H2>{t.evidence_note ? <Text style={{ color: c.ink }}>{t.evidence_note}</Text> : null}{t.evidence_url ? <Muted>{t.evidence_url}</Muted> : null}</View> : null}
        {msg ? <Notice text={msg.text} tone={msg.tone} /> : null}
        {form ? (
          <View style={card}>
            <H2>{form === 'finish' ? 'Finish task' : form === 'block' ? 'What is blocking you?' : 'Why return it?'}</H2>
            {form === 'finish' && t.evidence_type === 'link' ? <Field label="Published link" value={f.url} onChangeText={v => setF(s => ({ ...s, url: v }))} autoCapitalize="none" keyboardType="url" placeholder="https://" /> : null}
            <Field label={form === 'finish' ? 'What you did' : 'Note'} value={f.note} onChangeText={v => setF(s => ({ ...s, note: v }))} multiline style={{ minHeight: 80, textAlignVertical: 'top' }} />
            <Button title="Save" busy={saving} onPress={() => act(form, form === 'finish' ? { evidence_note: f.note || null, evidence_url: f.url || null } : form === 'block' ? { blocker: f.note } : { note: f.note })} />
            <Button title="Cancel" kind="light" style={{ marginTop: 8 }} onPress={() => setForm(null)} />
          </View>
        ) : (
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
            {t.actions.map(a => <Button key={a} title={label[a]} kind={['start', 'finish', 'approve'].includes(a) ? 'primary' : a === 'block' ? 'danger' : 'soft'} busy={saving && !form}
              onPress={() => (['finish', 'block', 'return'].includes(a) ? setForm(a) : act(a))} style={{ flexGrow: 1 }} />)}
            {!t.actions.length ? <Muted>No actions for you on this task.</Muted> : null}
          </View>
        )}
      </> : null}
    </Screen>
  );
}

const Line = ({ k, v }) => (
  <View style={{ flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 5 }}><Muted>{k}</Muted><Text style={{ color: c.dark, fontWeight: '600' }}>{v}</Text></View>
);

function FollowUps({ onError }) {
  const { data, err, busy, load } = useLoad(() => api.followUps(), [], onError);
  return (
    <Screen busy={busy} onRefresh={load}>
      <H1>Follow-ups</H1>
      <Muted style={{ marginBottom: 14 }}>Your scheduled callbacks. Numbers appear only where calling is permitted.</Muted>
      <Notice text={err} />
      {data && !data.follow_ups.length ? <Muted>No callbacks scheduled.</Muted> : null}
      {(data ? data.follow_ups : []).map(l => (
        <View key={l.id} style={card}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start' }}>
            <View style={{ flex: 1 }}><Text style={{ fontWeight: '700', color: c.dark, fontSize: 15 }}>{l.company}</Text><Muted>{[l.contact_name, nice(l.status)].filter(Boolean).join(' · ')}</Muted></View>
            <Pill text={when(l.next_callback_at)} tone={l.overdue ? 'bad' : 'info'} />
          </View>
          {l.next_action ? <Text style={{ color: c.ink, marginTop: 8 }}>{l.next_action}</Text> : null}
          {l.phone ? <Button title={'Call ' + l.phone} kind="soft" small style={{ marginTop: 10, alignSelf: 'flex-start' }} onPress={() => Linking.openURL('tel:' + l.phone.replace(/\s+/g, ''))} /> : null}
        </View>
      ))}
    </Screen>
  );
}

function Tickets({ onOpen, onError }) {
  const [view, setView] = useState('mine');
  const { data, err, busy, load } = useLoad(() => api.tickets(view), [view], onError);
  return (
    <Screen busy={busy} onRefresh={load}>
      <H1>Support tickets</H1>
      <Segments value={view} options={[['mine', 'Assigned to me'], ['open', 'All open'], ['unassigned', 'Unassigned'], ['closed', 'Closed']]} onChange={setView} />
      <Notice text={err} />
      {data && !data.tickets.length ? <Muted>No tickets here.</Muted> : null}
      {(data ? data.tickets : []).map(t => (
        <Row key={t.id} onPress={() => onOpen(t.id)} title={t.reference + ' · ' + t.subject} sub={[t.client, nice(t.priority), t.assignee || 'Unassigned'].filter(Boolean).join(' · ')}
          right={t.overdue ? 'Reply overdue' : nice(t.status)} tone={t.overdue ? 'bad' : statusTone(t.status)} />
      ))}
    </Screen>
  );
}

function TicketDetail({ id, onBack, onError }) {
  const { data, setData, err, busy, load } = useLoad(() => api.ticket(id), [id], onError);
  const [body, setBody] = useState(''); const [vis, setVis] = useState('client');
  const [msg, setMsg] = useState(null); const [saving, setSaving] = useState(false);
  const t = data && data.ticket;
  const run = async fn => { setMsg(null); setSaving(true); try { setData(await fn()); setMsg({ tone: 'ok', text: 'Saved.' }); return true; } catch (e) { setMsg({ tone: 'bad', text: e.message }); onError(e); return false; } finally { setSaving(false); } };
  return (
    <Screen busy={busy} onRefresh={load}>
      <Button title="‹ Back" kind="light" small style={{ alignSelf: 'flex-start', marginBottom: 12 }} onPress={onBack} />
      <Notice text={err} />
      {t ? <>
        <View style={{ flexDirection: 'row', gap: 6 }}><Pill text={nice(t.status)} tone={statusTone(t.status)} /><Pill text={nice(t.priority)} tone={statusTone(t.priority)} /></View>
        <H1 style={{ marginTop: 8 }}>{t.subject}</H1>
        <Muted style={{ marginBottom: 14 }}>{[t.reference, t.client, t.branch].filter(Boolean).join(' · ')}</Muted>
        <View style={card}>
          <Text style={{ color: c.ink, lineHeight: 20 }}>{t.description}</Text>
          <View style={{ height: 10 }} />
          <Line k="Assigned" v={t.assignee || 'Unassigned'} />{t.team ? <Line k="Team" v={t.team} /> : null}<Line k="Reply due" v={when(t.response_due_at)} />
        </View>
        <H2>Conversation</H2>
        {t.messages.map(m => (
          <View key={m.id} style={[card, m.visibility === 'internal' ? { backgroundColor: c.warnBg, borderColor: '#fde68a' } : null]}>
            <Muted>{m.author} · {when(m.at)}{m.visibility === 'internal' ? ' · Internal note' : ''}</Muted>
            <Text style={{ color: c.ink, marginTop: 4, lineHeight: 20 }}>{m.body}</Text>
          </View>
        ))}
        {!t.messages.length ? <Muted style={{ marginBottom: 12 }}>No messages yet.</Muted> : null}
        {msg ? <Notice text={msg.text} tone={msg.tone} /> : null}
        {t.can_work ? <>
          <View style={card}>
            <H2>Reply</H2>
            {t.can_note ? <Segments value={vis} options={[['client', 'Update to shop'], ['internal', 'Internal note']]} onChange={setVis} /> : null}
            <Field label={vis === 'client' ? 'The shop will see this' : 'Only staff see this'} value={body} onChangeText={setBody} multiline style={{ minHeight: 80, textAlignVertical: 'top' }} />
            <Button title={vis === 'client' ? 'Send update' : 'Save note'} busy={saving} disabled={!body.trim()} onPress={async () => { if (await run(() => api.ticketMessage(id, body.trim(), vis))) setBody(''); }} />
          </View>
          {t.next_statuses.length ? <View style={card}>
            <H2>Move to</H2>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
              {t.next_statuses.map(s => <Button key={s} title={nice(s)} kind="soft" small onPress={() => run(() => api.ticketStatus(id, s))} />)}
            </View>
          </View> : null}
        </> : <Muted>You can read this ticket. Only the assignee or support staff can update it.</Muted>}
      </> : null}
    </Screen>
  );
}

function Account({ me, onSignOut }) {
  const [busy, setBusy] = useState(false);
  return (
    <Screen>
      <H1>Account</H1>
      <View style={card}>
        <Line k="Name" v={me.name} /><Line k="Email" v={me.email} />
        <Muted style={{ marginTop: 8 }}>{me.roles.join(', ') || 'No role yet'}</Muted>
      </View>
      <Muted style={{ marginBottom: 14 }}>Your access is the same as on the CRM website and is checked on every request. Payroll, finance, HR and admin are not in this app.</Muted>
      <Button title="Sign out" kind="danger" busy={busy} onPress={async () => { setBusy(true); await api.logout().catch(() => {}); onSignOut(); }} />
    </Screen>
  );
}

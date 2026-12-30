import React, { useCallback, useEffect, useRef, useState } from 'react';
import { KeyboardAvoidingView, Linking, Platform, Pressable, RefreshControl, ScrollView, Switch, Text, Vibration, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import * as Device from 'expo-device';
import * as api from './src/api';
import { c, card, when } from './src/theme';
import { Button, Eyebrow, Field, H1, H2, Label, Muted, Notice, Pill, statusTone } from './src/ui';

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
  const [challenge, setChallenge] = useState(null); const [recovery, setRecovery] = useState(false); // its letters need the full keyboard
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
          <Muted style={{ marginBottom: 16 }}>{step === 'password' ? 'Use your Soft Access CRM account. You see the same work you see on the web.' : recovery ? 'Enter one of the recovery codes you saved. Each works once.' : 'Open your authenticator app and enter the 6-digit code.'}</Muted>
          <Notice text={err} />
          {step === 'password' ? <>
            <Field label="CRM address" value={f.server} onChangeText={set('server')} autoCapitalize="none" autoCorrect={false} keyboardType="url" placeholder="https://crm.example.co.uk" />
            <Field label="Email" value={f.email} onChangeText={set('email')} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" textContentType="username" />
            <Field label="Password" value={f.password} onChangeText={set('password')} secureTextEntry autoComplete="password" textContentType="password" onSubmitEditing={go} />
          </> : <Field key={recovery ? 'recovery' : 'code'} label={recovery ? 'Recovery code' : 'Code'} value={f.code} onChangeText={set('code')} {...(recovery ? { autoCapitalize: 'characters', autoCorrect: false, placeholder: 'ABCDE-12345' } : { keyboardType: 'number-pad', autoComplete: 'one-time-code', textContentType: 'oneTimeCode' })} maxLength={11} autoFocus onSubmitEditing={go} />}
          <Button title={step === 'password' ? 'Continue' : 'Sign in'} onPress={go} busy={busy} />
          {step === 'code' ? <Button title={recovery ? 'Use my authenticator app' : 'Use a recovery code'} kind="light" style={{ marginTop: 10 }} onPress={() => { setRecovery(!recovery); set('code')(''); setErr(null); }} /> : null}
          {step === 'code' ? <Button title="Back" kind="light" style={{ marginTop: 10 }} onPress={() => { setStep('password'); setErr(null); }} /> : null}
        </View>
        <Muted style={{ textAlign: 'center' }}>Internal pilot build. Not for public distribution.</Muted>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

// ---- signed in --------------------------------------------------------------------------
const TABS = [['home', 'Home'], ['day', 'My day'], ['tasks', 'Tasks'], ['tickets', 'Tickets'], ['clients', 'Clients'], ['more', 'More']];
const UNDER_MORE = ['follow', 'account', 'leads', 'renewals', 'ai', 'alerts'];
function Main({ me, onSignOut }) {
  const [tab, setTab] = useState('home');
  const [stack, setStack] = useState([]); // opened records, newest last: {type, id}
  const open = stack[stack.length - 1] || null;
  const push = o => setStack(s => [...s, o]);
  const back = () => setStack(s => s.slice(0, -1));
  const handle = e => { if (e.status === 401) onSignOut(); };
  const on = k => tab === k || (k === 'more' && UNDER_MORE.includes(tab));
  const alertTab = useRef('home');
  return (
    <View style={{ flex: 1 }}>
      <View style={{ paddingHorizontal: 18, paddingVertical: 12, backgroundColor: c.side, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
        <View><Text style={{ fontWeight: '800', color: '#fff', fontSize: 16 }}>Soft Access CRM</Text><Text style={{ color: '#cbd5e1', fontSize: 13 }}>{me.name}</Text></View>
        {me.roles[0] ? <Pill text={me.roles[0].split(' /')[0]} /> : null}
      </View>
      <AlertBanner onError={handle} onOpen={() => { setStack([]); setTab(alertTab.current); }} tabRef={alertTab} />
      <View style={{ flex: 1 }}>
        {open && open.type === 'task' ? <TaskDetail id={open.id} onBack={back} onError={handle} />
          : open && open.type === 'ticket' ? <TicketDetail id={open.id} me={me} onBack={back} onError={handle} />
          : open && open.type === 'client' ? <ClientDetail id={open.id} onOpen={push} onBack={back} onError={handle} />
          : open && open.type === 'newTicket' ? <NewTicket clientId={open.clientId} clientName={open.clientName} onDone={id => setStack(s => [...s.slice(0, -1), { type: 'ticket', id }])} onBack={back} onError={handle} />
          : tab === 'home' ? <Home onError={handle} go={setTab} />
          : tab === 'day' ? <MyDay onOpen={push} onError={handle} />
          : tab === 'tasks' ? <Tasks me={me} onOpen={id => push({ type: 'task', id })} onError={handle} />
          : tab === 'follow' ? <FollowUps onError={handle} />
          : tab === 'tickets' ? <Tickets onOpen={id => push({ type: 'ticket', id })} onNew={() => push({ type: 'newTicket' })} onError={handle} />
          : tab === 'clients' ? <Clients onOpen={id => push({ type: 'client', id })} onError={handle} />
          : open && open.type === 'lead' ? <LeadDetail id={open.id} onBack={back} onError={handle} />
          : open && open.type === 'aiChat' ? <AiChat id={open.id} onBack={back} onError={handle} />
          : tab === 'more' ? <More me={me} go={setTab} />
          : tab === 'leads' ? <Leads onOpen={id => push({ type: 'lead', id })} onError={handle} />
          : tab === 'renewals' ? <Renewals onOpen={id => push({ type: 'client', id })} onError={handle} />
          : tab === 'ai' ? <AiChats onOpen={id => push({ type: 'aiChat', id })} onError={handle} />
          : tab === 'alerts' ? <AlertSettings onError={handle} />
          : <Account me={me} onSignOut={onSignOut} />}
      </View>
      <View accessibilityRole="tablist" style={{ flexDirection: 'row', backgroundColor: '#fff', borderTopWidth: 1, borderColor: c.stroke, paddingBottom: 4 }}>
        {TABS.map(([k, label]) => (
          <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: on(k) }} onPress={() => { setStack([]); setTab(k); }} style={{ flex: 1, alignItems: 'center', paddingVertical: 12 }}>
            <Text style={{ fontWeight: '700', fontSize: 12, color: on(k) ? c.brand : '#64748b' }}>{label}</Text>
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
      <Muted style={{ marginBottom: 16 }}>Your work, clients and tickets. Finance, payroll, HR and admin stay on the web.</Muted>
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

function Tickets({ onOpen, onNew, onError }) {
  const [view, setView] = useState('mine');
  const { data, err, busy, load } = useLoad(() => api.tickets(view), [view], onError);
  return (
    <Screen busy={busy} onRefresh={load}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}><H1>Support tickets</H1><Button title="+ New ticket" small onPress={onNew} /></View>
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

function TicketDetail({ id, me, onBack, onError }) {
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
        {me && me.can && me.can.assign_tickets ? <AssignTicket id={id} current={t.assignee} onSaved={setData} onError={onError} /> : null}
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

// ---- Batch 2 (Dec 22): My day, clients, new ticket, assignment, More -----------------------
const time = iso => (iso ? new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) : '—');
const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');

function MyDay({ onOpen, onError }) {
  const [date, setDate] = useState(ymd(new Date()));
  const { data, setData, err, busy, load } = useLoad(() => api.myDay(date), [date], onError);
  const [form, setForm] = useState(null); // {id, response}
  const [f, setF] = useState({ note: '', minutes: '30', url: '' });
  const [msg, setMsg] = useState(null); const [saving, setSaving] = useState(false);
  const shift = n => { const d = new Date(date + 'T12:00:00'); d.setDate(d.getDate() + n); setDate(ymd(d)); setForm(null); setMsg(null); };
  const save = async () => {
    setSaving(true); setMsg(null);
    const body = { response: form.response, note: f.note.trim() || null };
    if (form.response === 'more_time') body.minutes = parseInt(f.minutes, 10) || 30;
    if (form.response === 'done' && f.url.trim()) body.evidence_url = f.url.trim();
    try { setData(await api.checkIn(form.id, body)); setForm(null); setF({ note: '', minutes: '30', url: '' }); setMsg({ tone: 'ok', text: 'Check-in saved.' }); }
    catch (e) { setMsg({ tone: 'bad', text: e.message }); onError(e); } finally { setSaving(false); }
  };
  const answer = { done: 'Done', more_time: 'More time', blocked: 'Blocked' };
  return (
    <Screen busy={busy} onRefresh={load}>
      <H1>My day</H1>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 14 }}>
        <Button title="‹" kind="light" small onPress={() => shift(-1)} />
        <Text style={{ flex: 1, textAlign: 'center', fontWeight: '700', color: c.dark }}>{new Date(date + 'T12:00:00').toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })}</Text>
        <Button title="›" kind="light" small onPress={() => shift(1)} />
      </View>
      <Notice text={err} />
      {msg ? <Notice text={msg.text} tone={msg.tone} /> : null}
      {data && !data.planned ? <View style={card}><H2>No plan for this day</H2><Muted>Build your day plan on the CRM website (My day). It shows here once it's saved, with check-ins as each block starts.</Muted></View> : null}
      {data && data.planned ? <Muted style={{ marginBottom: 12 }}>{time(data.starts_at)} to {time(data.ends_at)}{data.focus ? ' · Focus: ' + data.focus : ''}</Muted> : null}
      {(data ? data.blocks : []).map(b => (
        <View key={b.id} style={[card, b.check_in_due ? { borderColor: c.brand } : null]}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 8 }}>
            <View style={{ flex: 1 }}>
              <Muted>{time(b.starts_at)} – {time(b.ends_at)}{b.kind !== 'work' ? ' · ' + nice(b.kind) : ''}</Muted>
              <Text style={{ fontWeight: '700', color: c.dark, fontSize: 15, marginTop: 2 }}>{b.title}</Text>
              {b.note ? <Muted>{b.note}</Muted> : null}
            </View>
            <Pill text={b.check_in_due ? 'Check in' : nice(b.status)} tone={b.check_in_due ? 'warn' : statusTone(b.status)} />
          </View>
          {b.task_id ? <Button title="Open task" kind="light" small style={{ alignSelf: 'flex-start', marginTop: 10 }} onPress={() => onOpen({ type: 'task', id: b.task_id })} /> : null}
          {b.can_check_in && !(form && form.id === b.id) ? (
            <View style={{ flexDirection: 'row', gap: 8, marginTop: 10 }}>
              {Object.keys(answer).map(k => <Button key={k} title={answer[k]} small kind={k === 'done' ? 'primary' : k === 'blocked' ? 'danger' : 'soft'} style={{ flexGrow: 1 }} onPress={() => setForm({ id: b.id, response: k })} />)}
            </View>
          ) : null}
          {form && form.id === b.id ? (
            <View style={{ marginTop: 10 }}>
              {form.response === 'more_time' ? <Field label="Extra minutes (5 to 240)" value={f.minutes} onChangeText={v => setF(s => ({ ...s, minutes: v }))} keyboardType="number-pad" /> : null}
              {form.response === 'done' && b.task_id ? <Field label="Link to the work (if any)" value={f.url} onChangeText={v => setF(s => ({ ...s, url: v }))} autoCapitalize="none" keyboardType="url" placeholder="https://" /> : null}
              <Field label={form.response === 'blocked' ? 'What is blocking you?' : 'Note (optional)'} value={f.note} onChangeText={v => setF(s => ({ ...s, note: v }))} multiline style={{ minHeight: 60, textAlignVertical: 'top' }} />
              <Button title={'Save: ' + answer[form.response]} busy={saving} onPress={save} />
              <Button title="Cancel" kind="light" style={{ marginTop: 8 }} onPress={() => setForm(null)} />
            </View>
          ) : null}
        </View>
      ))}
    </Screen>
  );
}

function Clients({ onOpen, onError }) {
  const [q, setQ] = useState(''); const [term, setTerm] = useState('');
  const { data, err, busy, load } = useLoad(() => api.clients(term), [term], onError);
  return (
    <Screen busy={busy} onRefresh={load}>
      <H1>Clients</H1>
      <Field placeholder="Search by name" value={q} onChangeText={setQ} returnKeyType="search" onSubmitEditing={() => setTerm(q.trim())} autoCorrect={false} />
      <Notice text={err} />
      {data && !data.clients.length ? <Muted>No clients found.</Muted> : null}
      {(data ? data.clients : []).map(cl => <Row key={cl.id} onPress={() => onOpen(cl.id)} title={cl.name} right={cl.status ? nice(cl.status) : null} tone={statusTone(cl.status)} />)}
    </Screen>
  );
}

function ClientDetail({ id, onOpen, onBack, onError }) {
  const { data, setData, err, busy, load } = useLoad(() => api.client(id), [id], onError);
  const [note, setNote] = useState(''); const [due, setDue] = useState('');
  const [msg, setMsg] = useState(null); const [saving, setSaving] = useState(false);
  const cl = data && data.client;
  const save = async () => {
    setSaving(true); setMsg(null);
    try { setData(await api.clientNote(id, note.trim(), due.trim())); setNote(''); setDue(''); setMsg({ tone: 'ok', text: due ? 'Follow-up scheduled.' : 'Note added.' }); }
    catch (e) { setMsg({ tone: 'bad', text: e.message }); onError(e); } finally { setSaving(false); }
  };
  const inDays = n => { const d = new Date(); d.setDate(d.getDate() + n); return ymd(d); };
  return (
    <Screen busy={busy} onRefresh={load}>
      <Button title="‹ Back" kind="light" small style={{ alignSelf: 'flex-start', marginBottom: 12 }} onPress={onBack} />
      <Notice text={err} />
      {cl ? <>
        {cl.status ? <Pill text={nice(cl.status)} tone={statusTone(cl.status)} /> : null}
        <H1 style={{ marginTop: 8 }}>{cl.name}</H1>
        {cl.legal_name && cl.legal_name !== cl.name ? <Muted style={{ marginBottom: 12 }}>{cl.legal_name}</Muted> : null}
        <Button title="+ New ticket for this client" kind="soft" small style={{ alignSelf: 'flex-start', marginBottom: 14 }} onPress={() => onOpen({ type: 'newTicket', clientId: cl.id, clientName: cl.name })} />
        <H2>Open tickets</H2>
        {!cl.open_tickets.length ? <Muted style={{ marginBottom: 12 }}>None.</Muted> : null}
        {cl.open_tickets.map(t => <Row key={t.id} onPress={() => onOpen({ type: 'ticket', id: t.id })} title={t.reference + ' · ' + t.subject} right={nice(t.status)} tone={statusTone(t.status)} />)}
        <H2>Open work</H2>
        {!cl.open_tasks.length ? <Muted style={{ marginBottom: 12 }}>None.</Muted> : null}
        {cl.open_tasks.map(t => <Row key={t.id} onPress={() => onOpen({ type: 'task', id: t.id })} title={t.title} sub={'Due ' + when(t.due_at)} right={nice(t.status)} tone={statusTone(t.status)} />)}
        <View style={card}>
          <H2>Add a note or follow-up</H2>
          {msg ? <Notice text={msg.text} tone={msg.tone} /> : null}
          <Field label="Internal note (staff only)" value={note} onChangeText={setNote} multiline style={{ minHeight: 70, textAlignVertical: 'top' }} />
          <Segments value={due} options={[['', 'No follow-up'], [inDays(1), 'Tomorrow'], [inDays(7), 'In a week']]} onChange={setDue} />
          <Field label="Follow-up date (optional, YYYY-MM-DD)" value={due} onChangeText={setDue} autoCapitalize="none" placeholder="2026-12-31" />
          <Button title={due ? 'Schedule follow-up' : 'Add note'} busy={saving} disabled={!note.trim()} onPress={save} />
        </View>
        <H2>Activity</H2>
        {!cl.activity.length ? <Muted>No activity yet.</Muted> : null}
        {cl.activity.map(a => (
          <View key={a.id} style={card}>
            <Muted>{[a.by, when(a.at), nice(String(a.type || '').replace(/^contact\./, ''))].filter(Boolean).join(' · ')}</Muted>
            {a.summary ? <Text style={{ color: c.ink, marginTop: 4, lineHeight: 20 }}>{a.summary}</Text> : null}
            {a.next_action_due_at ? <View style={{ marginTop: 6 }}><Pill text={'Follow up ' + when(a.next_action_due_at)} tone="warn" /></View> : null}
          </View>
        ))}
      </> : null}
    </Screen>
  );
}

function NewTicket({ clientId, clientName, onDone, onBack, onError }) {
  const { data: opts, err } = useLoad(() => api.ticketOptions(), [], onError);
  const [key] = useState(api.newKey);
  const [pick, setPick] = useState(clientId ? { id: clientId, name: clientName } : null);
  const [q, setQ] = useState(''); const [found, setFound] = useState(null);
  const [f, setF] = useState({ category: null, priority: null, subject: '', description: '' });
  const [msg, setMsg] = useState(null); const [saving, setSaving] = useState(false);
  const set = k => v => setF(s => ({ ...s, [k]: v }));
  const search = async () => { try { setFound((await api.clients(q.trim())).clients); } catch (e) { setMsg(e.message); onError(e); } };
  const category = f.category || (opts && opts.categories[0]);
  const priority = f.priority || (opts && (opts.priorities.find(p => p.value === 'normal') || opts.priorities[0] || {}).value);
  const save = async () => {
    setSaving(true); setMsg(null);
    try { const r = await api.createTicket({ client_id: pick.id, category, priority, subject: f.subject.trim(), description: f.description.trim(), idempotency_key: key }); onDone(r.id); }
    catch (e) { setMsg(e.message); onError(e); } finally { setSaving(false); }
  };
  return (
    <Screen>
      <Button title="‹ Back" kind="light" small style={{ alignSelf: 'flex-start', marginBottom: 12 }} onPress={onBack} />
      <H1>New ticket</H1>
      <Notice text={err || msg} />
      <View style={card}>
        <Label>Client</Label>
        {pick ? <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 14 }}><Text style={{ flex: 1, fontWeight: '700', color: c.dark }}>{pick.name}</Text>{!clientId ? <Button title="Change" kind="light" small onPress={() => setPick(null)} /> : null}</View> : <>
          <Field placeholder="Search clients" value={q} onChangeText={setQ} returnKeyType="search" onSubmitEditing={search} autoCorrect={false} />
          <Button title="Search" kind="soft" small style={{ alignSelf: 'flex-start', marginBottom: 10 }} onPress={search} />
          {(found || []).map(cl => <Row key={cl.id} title={cl.name} onPress={() => { setPick(cl); setFound(null); }} />)}
          {found && !found.length ? <Muted style={{ marginBottom: 10 }}>No clients found.</Muted> : null}
        </>}
        {opts ? <>
          <Label>Department</Label>
          <Segments value={category} options={opts.categories.map(k => [k, nice(k)])} onChange={set('category')} />
          <Label>Priority</Label>
          <Segments value={priority} options={opts.priorities.map(p => [p.value, nice(p.label)])} onChange={set('priority')} />
        </> : null}
        <Field label="Subject" value={f.subject} onChangeText={set('subject')} maxLength={190} />
        <Field label="What's wrong" value={f.description} onChangeText={set('description')} multiline style={{ minHeight: 100, textAlignVertical: 'top' }} />
        <Button title="Raise ticket" busy={saving} disabled={!pick || !opts || !f.subject.trim() || !f.description.trim()} onPress={save} />
      </View>
    </Screen>
  );
}

function AssignTicket({ id, current, onSaved, onError }) {
  const [staff, setStaff] = useState(null); const [msg, setMsg] = useState(null); const [saving, setSaving] = useState(false);
  const show = async () => { try { setStaff((await api.ticketOptions()).staff); } catch (e) { setMsg({ tone: 'bad', text: e.message }); onError(e); } };
  const assign = async uid => {
    setSaving(true); setMsg(null);
    try { onSaved(await api.assignTicket(id, uid)); setStaff(null); setMsg({ tone: 'ok', text: 'Assigned.' }); }
    catch (e) { setMsg({ tone: 'bad', text: e.message }); onError(e); } finally { setSaving(false); }
  };
  return (
    <View style={[card, { marginTop: 12 }]}>
      <H2>Assign</H2>
      {msg ? <Notice text={msg.text} tone={msg.tone} /> : null}
      <Muted style={{ marginBottom: 10 }}>Now: {current || 'Unassigned'}</Muted>
      {!staff ? <Button title="Choose who" kind="soft" small style={{ alignSelf: 'flex-start' }} onPress={show} /> : (
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
          {staff.map(s => <Button key={s.id} title={s.name} kind={s.name === current ? 'primary' : 'light'} small busy={saving} onPress={() => assign(s.id)} />)}
        </View>
      )}
    </View>
  );
}


// ---- Batch 3 (Dec 22): More hub, leads, renewals, Ask AI, alerts, web-only links ------------
const openWeb = path => Linking.openURL(api.webUrl(path));

function More({ me, go }) {
  const can = (me && me.can) || {};
  const web = [['/onboarding', 'Onboarding', 'New client set-up checklists'], ['/delivery', 'Deliverables', 'Files and versions for clients to approve'],
    ['/growth', 'Ads, SEO and social', 'Monthly results and ad spend requests'], ['/chat', 'CRM assistant', 'Find records and draft actions'],
    can.leads ? ['/leads', 'Add or import leads', 'New leads, imports and call logging'] : null,
    can.releases ? ['/releases', 'Releases', 'Product changes, QA and approval'] : null,
    can.reports ? ['/reports', 'Reports', 'Reports and exports'] : null,
    can.tips ? ['/tips', 'Daily tips', 'Tips sent to shops'] : null].filter(Boolean);
  return (
    <Screen>
      <H1>More</H1>
      <Row title="Leads" sub="Your leads and callbacks" onPress={() => go('leads')} />
      <Row title="Follow-ups" sub="Callbacks due" onPress={() => go('follow')} />
      <Row title="Renewals" sub="Client services renewing soon" onPress={() => go('renewals')} />
      <Row title="Ask AI" sub="Chat with the CRM's own AI" onPress={() => go('ai')} />
      <Row title="Alerts" sub="What the app tells you about while it's open" onPress={() => go('alerts')} />
      <Row title="Account" sub="Your details and sign out" onPress={() => go('account')} />
      <H2 style={{ marginTop: 10 }}>On the CRM website</H2>
      <Muted style={{ marginBottom: 10 }}>These open in your phone's browser. Sign in there once with your CRM account.</Muted>
      {web.map(([path, title, sub]) => <Row key={path} title={title + ' ↗'} sub={sub} onPress={() => openWeb(path)} />)}
      <Muted style={{ marginTop: 6 }}>Finance, payroll, people and leave, and admin stay on the website only.</Muted>
    </Screen>
  );
}

function Leads({ onOpen, onError }) {
  const [view, setView] = useState('mine'); const [q, setQ] = useState(''); const [term, setTerm] = useState('');
  const { data, err, busy, load } = useLoad(() => api.leads(view, term), [view, term], onError);
  return (
    <Screen busy={busy} onRefresh={load}>
      <H1>Leads</H1>
      <Segments value={view} options={[['mine', 'Mine'], ['callbacks', 'Callbacks'], ['all', 'All I can see']]} onChange={setView} />
      <Field placeholder="Search company or contact" value={q} onChangeText={setQ} returnKeyType="search" onSubmitEditing={() => setTerm(q.trim())} autoCorrect={false} />
      <Notice text={err} />
      {data && !data.leads.length ? <Muted>No leads here.</Muted> : null}
      {(data ? data.leads : []).map(l => (
        <Row key={l.id} onPress={() => onOpen(l.id)} title={l.company || l.contact_name || 'Lead #' + l.id}
          sub={[l.contact_name, l.next_callback_at ? 'Call ' + when(l.next_callback_at) : null].filter(Boolean).join(' · ')}
          right={l.overdue ? 'Callback overdue' : nice(l.status)} tone={l.overdue ? 'bad' : statusTone(l.status)} />
      ))}
      <Button title="Add or import leads on the website ↗" kind="light" small style={{ alignSelf: 'flex-start', marginTop: 6 }} onPress={() => openWeb('/leads')} />
    </Screen>
  );
}

function LeadDetail({ id, onBack, onError }) {
  const { data, err, busy, load } = useLoad(() => api.lead(id), [id], onError);
  const l = data && data.lead;
  return (
    <Screen busy={busy} onRefresh={load}>
      <Button title="‹ Back" kind="light" small style={{ alignSelf: 'flex-start', marginBottom: 12 }} onPress={onBack} />
      <Notice text={err} />
      {l ? <>
        <Pill text={nice(l.status)} tone={statusTone(l.status)} />
        <H1 style={{ marginTop: 8 }}>{l.company || 'Lead #' + l.id}</H1>
        <View style={card}>
          <Line k="Contact" v={l.contact_name || '—'} /><Line k="Owner" v={l.owner || '—'} /><Line k="Next callback" v={when(l.next_callback_at)} />
          {l.next_action ? <Text style={{ color: c.ink, marginTop: 8 }}>{l.next_action}</Text> : null}
        </View>
        {l.phone ? <Button title={'Call ' + l.phone} style={{ marginBottom: 10 }} onPress={() => Linking.openURL('tel:' + l.phone.replace(/\s+/g, ''))} />
          : <Muted style={{ marginBottom: 10 }}>No number shown: calling isn't permitted for this lead.</Muted>}
        <Button title="Log the call on the website ↗" kind="soft" onPress={() => openWeb(l.web_path)} />
      </> : null}
    </Screen>
  );
}

function Renewals({ onOpen, onError }) {
  const [days, setDays] = useState(60);
  const { data, err, busy, load } = useLoad(() => api.renewals(days), [days], onError);
  return (
    <Screen busy={busy} onRefresh={load}>
      <H1>Renewals</H1>
      <Segments value={days} options={[[30, 'Next 30 days'], [60, '60 days'], [90, '90 days']]} onChange={setDays} />
      <Notice text={err} />
      {data && !data.renewals.length ? <Muted>Nothing renews in this time.</Muted> : null}
      {(data ? data.renewals : []).map((x, i) => (
        <Row key={x.client_id + ':' + i} onPress={() => onOpen(x.client_id)} title={x.client} sub={[x.service, nice(x.type)].filter(Boolean).join(' · ')}
          right={(x.overdue ? 'Overdue ' : '') + new Date(x.renews_on + 'T12:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })} tone={x.overdue ? 'bad' : 'info'} />
      ))}
    </Screen>
  );
}

function AiChats({ onOpen, onError }) {
  const { data, err, busy, load } = useLoad(() => api.aiChats(), [], onError);
  if (data && !data.available) return <Screen><H1>Ask AI</H1><Muted>Ask AI is switched off for your CRM. An administrator can switch it on at Admin, Ask AI on the website.</Muted></Screen>;
  return (
    <Screen busy={busy} onRefresh={load}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}><H1>Ask AI</H1><Button title="+ New chat" small onPress={() => onOpen(null)} /></View>
      <Notice text={err} />
      {data ? <Muted style={{ marginBottom: 12 }}>{data.connected ? data.left_today + ' questions left today.' : 'The AI is not connected right now.'} It can't see CRM records or change anything.</Muted> : null}
      {(data ? data.chats : []).map(ch => <Row key={ch.id} title={ch.title} sub={when(ch.at)} onPress={() => onOpen(ch.id)} />)}
      {data && !data.chats.length ? <Muted>No chats yet.</Muted> : null}
    </Screen>
  );
}

function AiChat({ id, onBack, onError }) {
  const [chat, setChat] = useState(id ? null : { id: null, title: 'New chat', messages: [] });
  const [text, setText] = useState(''); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const chatId = chat && chat.id;
  const waiting = chat && chat.messages.some(m => m.role === 'assistant' && ['waiting', 'working'].includes(m.status));
  useEffect(() => { if (id) api.aiChat(id).then(setChat).catch(e => { setErr(e.message); onError(e); }); }, [id]); // eslint-disable-line
  useEffect(() => {
    if (!waiting || !chatId) return undefined;
    const t = setTimeout(() => api.aiChat(chatId).then(setChat).catch(e => setErr(e.message)), 4000);
    return () => clearTimeout(t);
  }, [chat, waiting, chatId]);
  const send = async () => {
    setBusy(true); setErr(null);
    try { setChat(await api.aiAsk(text.trim(), chatId)); setText(''); } catch (e) { setErr(e.message); onError(e); } finally { setBusy(false); }
  };
  return (
    <Screen>
      <Button title="‹ Back" kind="light" small style={{ alignSelf: 'flex-start', marginBottom: 12 }} onPress={onBack} />
      <H1>{chat ? chat.title : 'Ask AI'}</H1>
      <Notice text={err} />
      {(chat ? chat.messages : []).map(m => (
        <View key={m.id} style={[card, m.role === 'user' ? { backgroundColor: c.sky, marginLeft: 30 } : { marginRight: 30 }]}>
          <Muted>{m.role === 'user' ? 'You' : 'AI'}{m.role === 'assistant' && m.status !== 'done' ? ' · ' + (m.status === 'failed' ? 'No answer, try again' : 'Thinking…') : ''}</Muted>
          {m.body ? <Text style={{ color: c.ink, marginTop: 4, lineHeight: 20 }}>{m.body}</Text> : null}
        </View>
      ))}
      <Field label="Your question" value={text} onChangeText={setText} multiline style={{ minHeight: 70, textAlignVertical: 'top' }} />
      <Button title="Send" busy={busy} disabled={!text.trim() || waiting} onPress={send} />
    </Screen>
  );
}

const CHOICE = [['default', 'Default'], ['on', 'On'], ['off', 'Off']];
function AlertSettings({ onError }) {
  const { data, setData, err, busy, load } = useLoad(() => api.alertSettings(), [], onError);
  const [msg, setMsg] = useState(null);
  const save = async patch => {
    setMsg(null);
    const events = {}; data.events.forEach(e => { events[e.key] = e.choice; });
    const body = { muted: data.muted, events, ...patch, events: { ...events, ...(patch.events || {}) } };
    try { setData(await api.saveAlertSettings(body)); setMsg({ tone: 'ok', text: 'Saved. This applies on the website too.' }); } catch (e) { setMsg({ tone: 'bad', text: e.message }); onError(e); }
  };
  if (data && !data.available) return <Screen><H1>Alerts</H1><Muted>Sound alerts are switched off for your CRM. An administrator can switch them on at Admin, Sound alerts on the website.</Muted></Screen>;
  return (
    <Screen busy={busy} onRefresh={load}>
      <H1>Alerts</H1>
      <Muted style={{ marginBottom: 12 }}>While the app is open, it checks every 30 seconds and shows a banner, with a buzz for the alerts you have on. These are the same settings as Sound settings on the website.</Muted>
      <Notice text={err} />
      {msg ? <Notice text={msg.text} tone={msg.tone} /> : null}
      {data ? <>
        <View style={[card, { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }]}>
          <Text style={{ fontWeight: '700', color: c.dark }}>Mute all alerts</Text>
          <Switch value={!!data.muted} onValueChange={v => save({ muted: v })} accessibilityLabel="Mute all alerts" />
        </View>
        {data.events.map(e => (
          <View key={e.key} style={card}>
            <Text style={{ fontWeight: '700', color: c.dark }}>{e.name}</Text>
            <Muted style={{ marginBottom: 8 }}>{e.hint}</Muted>
            <Segments value={e.choice} options={CHOICE.map(([k, l]) => [k, k === 'default' ? l + (e.on ? ' (on)' : ' (off)') : l])} onChange={v => save({ events: { [e.key]: v } })} />
          </View>
        ))}
      </> : null}
    </Screen>
  );
}

// Polls the alert feed while the app is open. The first answer only sets the starting point, so opening the app never replays old alerts.
const ALERT_TAB = { 'ticket-message': 'tickets', 'ticket-assigned': 'tickets', 'task-assigned': 'tasks', 'task-reminder': 'tasks', 'day-checkin': 'day' };
function AlertBanner({ onOpen, tabRef }) {
  const [shown, setShown] = useState(null);
  const state = useRef({ cursor: null, seen: new Set(), off: false });
  useEffect(() => {
    let stop = false;
    const tick = async () => {
      const st = state.current;
      if (st.off) return;
      try {
        const r = await api.alerts(st.cursor);
        if (!r.available) { st.off = true; return; }
        const first = st.cursor === null;
        const fresh = (r.events || []).filter(e => !st.seen.has(e.id));
        fresh.forEach(e => st.seen.add(e.id));
        st.cursor = r.cursor || {};
        if (!first && fresh.length && !stop) {
          const e = fresh[fresh.length - 1];
          tabRef.current = ALERT_TAB[e.kind] || 'home';
          setShown(fresh.length > 1 ? e.name + ' and ' + (fresh.length - 1) + ' more' : e.name);
          if (!r.muted && fresh.some(x => x.sound)) Vibration.vibrate(400);
        }
      } catch (e) { /* the next tick tries again */ }
    };
    tick();
    const t = setInterval(tick, 30000);
    return () => { stop = true; clearInterval(t); };
  }, []); // eslint-disable-line
  if (!shown) return null;
  return (
    <Pressable accessibilityRole="button" onPress={() => { setShown(null); onOpen(); }} style={{ backgroundColor: c.warnBg, borderBottomWidth: 1, borderColor: '#fde68a', paddingHorizontal: 16, paddingVertical: 10, flexDirection: 'row', alignItems: 'center' }}>
      <Text style={{ flex: 1, color: c.warn, fontWeight: '700' }}>{shown}</Text>
      <Text accessibilityRole="button" onPress={() => setShown(null)} style={{ color: c.warn, fontWeight: '800', paddingHorizontal: 6 }}>✕</Text>
    </Pressable>
  );
}

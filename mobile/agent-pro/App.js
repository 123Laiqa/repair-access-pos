import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, AppState, KeyboardAvoidingView, Linking, Platform, Pressable, ScrollView, Text, TextInput, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import * as Device from 'expo-device';
import * as api from './src/api';
import * as voice from './src/voice';
import { Icon } from './src/icons';
import { c } from './src/theme';
import { Button, Field, H1, H2, Muted, Notice } from './src/ui';

const newKey = () => 'm-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
const IDEAS = ['How much have we taken today?', 'Any late repairs?', 'What stock is running low?', 'Switch on gift cards'];
const sure = (title, text, yes, go) => Platform.OS === 'web' ? (window.confirm(title + '\n' + text) && go()) : Alert.alert(title, text, [{ text: 'Cancel', style: 'cancel' }, { text: yes, style: 'destructive', onPress: go }]);

export default function App() {
  const [boot, setBoot] = useState(null); const [me, setMe] = useState(null); const [err, setErr] = useState(null);
  const start = useCallback(async () => {
    setErr(null); const r = await api.restore(); setBoot(r);
    if (r.signedIn) try { setMe(await api.me()); } catch (e) { if (e.status === 401) setBoot({ ...r, signedIn: false }); else setErr(e.message); }
  }, []);
  useEffect(() => { start(); }, [start]);
  return (
    <SafeAreaProvider>
      <StatusBar style={me ? 'dark' : 'light'} />
      <SafeAreaView style={{ flex: 1, backgroundColor: me ? c.bg : c.dark }}>
        {me ? <Main me={me} setMe={setMe} onSignOut={() => { setMe(null); setBoot(b => ({ ...b, signedIn: false })); }} />
          : !boot || (boot.signedIn && !err) ? <Center><ActivityIndicator color={c.brand} /></Center>
            : err ? <Center><Text style={{ color: '#fff', textAlign: 'center', fontSize: 16, marginBottom: 16 }}>{err}</Text><Button title="Try again" onPress={start} /><Button title="Sign out" kind="light" style={{ marginTop: 10 }} onPress={async () => { await api.logout().catch(() => {}); setErr(null); setBoot(b => ({ ...b, signedIn: false })); }} /></Center>
              : <SignIn server={boot.server} onDone={setMe} />}
      </SafeAreaView>
    </SafeAreaProvider>
  );
}
const Center = ({ children }) => <View style={{ flex: 1, justifyContent: 'center', padding: 28 }}>{children}</View>;
const Mark = ({ size = 44 }) => <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: c.brand, alignItems: 'center', justifyContent: 'center' }}><Icon name="wave" size={size * 0.52} color="#fff" width={2.4} /></View>;

function SignIn({ server, onDone }) {
  const [f, setF] = useState({ server: server || '', email: '', password: '', code: '' });
  const [challenge, setChallenge] = useState(null); const [addr, setAddr] = useState(!server);
  const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const set = k => v => setF(s => ({ ...s, [k]: v }));
  const go = async () => {
    setErr(null); setBusy(true);
    try {
      if (!challenge) { await api.setServer(f.server); setChallenge((await api.login(f.email.trim(), f.password, Device.deviceName || Device.modelName || 'Phone')).challenge_token); }
      else { await api.verify(challenge, f.code.trim()); onDone(await api.me()); }
    } catch (e) {
      if (e.body && e.body.error === 'challenge_expired') { setChallenge(null); setErr('That took too long. Enter your password again.'); } else setErr(e.message);
    } finally { setBusy(false); }
  };
  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={{ flexGrow: 1, justifyContent: 'space-between' }} keyboardShouldPersistTaps="handled">
        <View style={{ padding: 28, paddingTop: 48 }}><Mark size={60} />
          <Text style={{ color: '#fff', fontSize: 36, lineHeight: 40, fontWeight: '800', letterSpacing: -1, marginTop: 24 }}>Your shop,{'\n'}one question away.</Text>
          <Text style={{ color: '#b9c2ca', fontSize: 16, lineHeight: 23, marginTop: 12 }}>Repair Agent Pro is for shop owners. Type or talk.</Text></View>
        <View style={{ backgroundColor: c.bg, borderTopLeftRadius: 28, borderTopRightRadius: 28, padding: 24, paddingBottom: 32, width: '100%', maxWidth: 560, alignSelf: 'center' }}>
          <H1>{challenge ? 'Enter your code' : 'Sign in'}</H1>
          <Muted style={{ marginBottom: 16, fontSize: 15 }}>{challenge ? 'The 6 digits from your authenticator app, or a recovery code.' : 'Use the email and password you use for the POS.'}</Muted>
          <Notice text={err} />
          {challenge ? <Field label="Code" value={f.code} onChangeText={set('code')} keyboardType="number-pad" autoComplete="one-time-code" textContentType="oneTimeCode" maxLength={11} autoFocus onSubmitEditing={go} /> : <>
            {addr ? <Field label="POS address" value={f.server} onChangeText={set('server')} autoCapitalize="none" autoCorrect={false} keyboardType="url" /> : null}
            <Field label="Email" value={f.email} onChangeText={set('email')} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" textContentType="username" />
            <Field label="Password" value={f.password} onChangeText={set('password')} secureTextEntry autoComplete="password" textContentType="password" onSubmitEditing={go} /></>}
          <Button title={challenge ? 'Sign in' : 'Continue'} onPress={go} busy={busy} />
          {challenge ? <Link text="Use another account" onPress={() => setChallenge(null)} /> : addr ? null : <Link text="Change POS address" onPress={() => setAddr(true)} />}
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}
const Link = ({ text, onPress, color }) => <Pressable accessibilityRole="button" onPress={onPress} style={{ padding: 14, alignItems: 'center' }}><Text style={{ color: color || c.muted, fontWeight: '700', fontSize: 15 }}>{text}</Text></Pressable>;
const Round = ({ icon, label, onPress, dark, size = 44, disabled }) => (
  <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={onPress} disabled={disabled} style={({ pressed }) => ({ width: size, height: size, borderRadius: size / 2, alignItems: 'center', justifyContent: 'center', opacity: disabled ? 0.35 : pressed ? 0.7 : 1, backgroundColor: dark ? c.dark : '#fff' })}>
    <Icon name={icon} color={dark ? '#fff' : c.dark} size={size * 0.48} /></Pressable>
);

function Main({ me, setMe, onSignOut }) {
  const [page, setPage] = useState('chat'); // chat | list | settings
  const [talk, setTalk] = useState(false);
  const [chat, setChat] = useState({ id: null, messages: [] });
  const [busy, setBusy] = useState(false); const [err, setErr] = useState(null); const [failed, setFailed] = useState(null);
  const latest = useRef(0);
  const trouble = useCallback(e => { if (e.status === 401) onSignOut(); else setErr(e.message); }, [onSignOut]);

  const send = useCallback(async msg => {
    setErr(null); setFailed(null); setBusy(true); const turn = ++latest.current;
    if (!msg.again) setChat(s => ({ ...s, messages: [...s.messages, { id: msg.key, from: 'owner', text: msg.text, via: msg.via }] }));
    try {
      const { again, ...body } = msg; const r = await api.send(body);
      setMe(m => ({ ...m, allowance: r.allowance }));
      if (turn === latest.current) setChat(s => ({ id: r.chat_id, messages: [...s.messages, r.reply] })); // not into a chat opened since
      return r.reply;
    } catch (e) { if (turn === latest.current) setFailed({ ...msg, again: true }); trouble(e); return null; } finally { if (turn === latest.current) setBusy(false); }
  }, [setMe, trouble]);
  const ask = (text, more = {}) => send({ chat_id: chat.id, text, via: 'text', key: newKey(), ...more });
  const open = async id => {
    const turn = ++latest.current; setErr(null); setFailed(null); setPage('chat'); setBusy(!!id); setChat({ id, messages: [] });
    if (id) try { const r = await api.chat(id); if (turn === latest.current) setChat({ id, messages: r.messages }); } catch (e) { trouble(e); } finally { if (turn === latest.current) setBusy(false); }
  };
  const decide = async (card, a) => {
    setErr(null);
    try { const r = await api.answer(card.id, a); setChat(s => ({ ...s, messages: s.messages.map(m => (m.card && m.card.id === card.id ? { ...m, card: r.card } : m)) })); } catch (e) { trouble(e); }
  };
  if (talk) return <Talk seconds={me.allowance.voice_seconds_left} ask={ask} decide={decide} messages={chat.messages} onClose={() => setTalk(false)} />;
  if (page === 'list') return <Chats onOpen={open} onBack={() => setPage('chat')} onSettings={() => setPage('settings')} current={chat.id} onError={trouble} />;
  if (page === 'settings') return <Settings me={me} setMe={setMe} onBack={() => setPage('chat')} onCleared={() => open(null)} onSignOut={onSignOut} onError={trouble} />;
  return (
    <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, width: '100%', maxWidth: 760, alignSelf: 'center' }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', padding: 12, gap: 10 }}>
        <Round icon="menu" label="Your chats" onPress={() => setPage('list')} />
        <View style={{ flex: 1 }}><Text numberOfLines={1} style={{ fontWeight: '800', fontSize: 17, color: c.dark }}>{me.shop}</Text><Muted>{me.plan}</Muted></View>
        <Round icon="plus" label="New chat" onPress={() => open(null)} />
      </View>
      <Messages messages={chat.messages} busy={busy} decide={decide} empty={<Welcome me={me} onAsk={ask} onTalk={() => setTalk(true)} />} />
      <View style={{ paddingHorizontal: 14 }}><Notice text={err} />{failed && !busy ? <Button small kind="light" title="Send again" style={{ marginBottom: 10 }} onPress={() => send(failed)} /> : null}</View>
      <Composer onSend={ask} busy={busy} onTalk={() => setTalk(true)} harder={me.can_think_harder} />
    </KeyboardAvoidingView>
  );
}

function Welcome({ me, onAsk, onTalk }) {
  const h = new Date().getHours();
  return (
    <View style={{ flex: 1, justifyContent: 'flex-end', padding: 20 }}>
      <Mark size={52} />
      <Text style={{ fontSize: 32, lineHeight: 37, fontWeight: '800', letterSpacing: -0.9, color: c.dark, marginTop: 18, marginBottom: 18 }}>{h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening'}, {String(me.name).split(' ')[0]}.{'\n'}What do you need?</Text>
      {IDEAS.map(t => <Pressable key={t} accessibilityRole="button" onPress={() => onAsk(t)} style={({ pressed }) => ({ paddingVertical: 15, borderTopWidth: 1, borderColor: '#d9dbdc', opacity: pressed ? 0.5 : 1 })}><Text style={{ fontSize: 17, color: c.ink }}>{t}</Text></Pressable>)}
      <Button title="Talk to me" style={{ marginTop: 14, borderRadius: 28 }} onPress={onTalk} />
    </View>
  );
}

function Messages({ messages, busy, decide, empty }) {
  const ref = useRef(null);
  if (!messages.length && !busy) return <ScrollView contentContainerStyle={{ flexGrow: 1 }} keyboardShouldPersistTaps="handled">{empty}</ScrollView>;
  return (
    <ScrollView ref={ref} onContentSizeChange={() => ref.current && ref.current.scrollToEnd({ animated: true })} contentContainerStyle={{ padding: 16, gap: 14 }} keyboardShouldPersistTaps="handled">
      {messages.map(m => <Bubble key={m.from + m.id} m={m} decide={decide} />)}
      {busy ? <View accessibilityLabel="Thinking" style={{ alignSelf: 'flex-start', padding: 8 }}><ActivityIndicator color={c.brand} /></View> : null}
    </ScrollView>
  );
}

function Bubble({ m, decide }) {
  const mine = m.from === 'owner';
  return (
    <View style={{ alignSelf: mine ? 'flex-end' : 'stretch', maxWidth: mine ? '84%' : '100%' }}>
      <View style={mine ? { backgroundColor: c.dark, borderRadius: 20, borderBottomRightRadius: 6, paddingHorizontal: 16, paddingVertical: 11 } : { paddingHorizontal: 4 }}>
        {m.text.split('\n').map((l, i) => {
          const page = !mine && l.match(/^(.*): (\/[A-Za-z0-9/_?=&.-]+)$/); // a POS page: one tap opens it
          return page ? <Pressable key={i} accessibilityRole="link" onPress={() => Linking.openURL(api.getServer() + page[2])} style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 10, backgroundColor: '#fff', borderRadius: 14, padding: 14, marginTop: 8 }}><Text style={{ fontSize: 16, fontWeight: '700', color: c.dark, flex: 1 }}>{page[1]}</Text><Icon name="open" size={18} color={c.brandDark} /></Pressable>
            : <Text key={i} selectable style={{ color: mine ? '#fff' : c.ink, fontSize: 16.5, lineHeight: 24 }}>{l}</Text>;
        })}
      </View>
      {m.card ? <Card card={m.card} decide={decide} /> : null}
    </View>
  );
}

function Card({ card, decide }) {
  const [busy, setBusy] = useState(null);
  const tap = a => async () => { setBusy(a); await decide(card, a); setBusy(null); };
  const done = { done: card.kind === 'brief' ? 'Sent to the team' : 'Done', declined: 'Not changed', undone: 'Put back', expired: 'This card has expired. Ask me again.' }[card.status];
  return (
    <View style={{ backgroundColor: '#fff', borderRadius: 18, padding: 18, marginTop: 10, borderWidth: 2, borderColor: card.status === 'waiting' ? c.brand : c.stroke }}>
      <H2 style={{ marginBottom: 6 }}>{card.title}</H2>
      {card.lines.map((l, i) => <Text key={i} style={{ color: c.ink, fontSize: 15, lineHeight: 22, marginBottom: 6 }}>{l}</Text>)}
      {card.status === 'waiting' ? <View style={{ flexDirection: 'row', gap: 10, marginTop: 8 }}><Button title="Yes" style={{ flex: 1 }} busy={busy === 'yes'} disabled={!!busy} onPress={tap('yes')} /><Button title="No" kind="light" style={{ flex: 1 }} busy={busy === 'no'} disabled={!!busy} onPress={tap('no')} /></View>
        : <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', minHeight: 40 }}><Text style={{ fontWeight: '800', color: card.status === 'done' ? c.ok : c.muted }}>{done}</Text>{card.can_undo ? <Button small kind="light" title="Undo" busy={busy === 'undo'} onPress={tap('undo')} /> : null}</View>}
    </View>
  );
}

function Composer({ onSend, busy, onTalk, harder }) {
  const [text, setText] = useState(''); const [hard, setHard] = useState(false);
  const go = () => { const t = text.trim(); if (!t || busy) return; setText(''); onSend(t, hard ? { harder: true } : {}); };
  return (
    <View style={{ padding: 12, paddingTop: 4 }}>
      {harder ? <Pressable accessibilityRole="switch" accessibilityState={{ checked: hard }} onPress={() => setHard(!hard)} style={{ alignSelf: 'flex-start', borderRadius: 16, paddingHorizontal: 14, paddingVertical: 8, marginBottom: 8, backgroundColor: hard ? c.dark : '#fff' }}><Text style={{ fontWeight: '700', fontSize: 13, color: hard ? '#fff' : c.muted }}>Think harder</Text></Pressable> : null}
      <View style={{ flexDirection: 'row', alignItems: 'flex-end', backgroundColor: '#fff', borderRadius: 28, padding: 6, gap: 6, borderWidth: 1, borderColor: c.stroke }}>
        <TextInput accessibilityLabel="Message" placeholder="Ask anything" placeholderTextColor="#7b858e" value={text} onChangeText={setText} multiline numberOfLines={Platform.OS === 'web' ? 1 : undefined} maxLength={4000}
          onKeyPress={e => { if (Platform.OS === 'web' && e.nativeEvent.key === 'Enter' && !e.nativeEvent.shiftKey) { e.preventDefault(); go(); } }}
          style={{ flex: 1, fontSize: 17, lineHeight: 22, maxHeight: 130, minHeight: 44, paddingHorizontal: 14, paddingTop: 11, paddingBottom: 11, color: c.dark, outlineStyle: 'none' }} />
        {text.trim() ? <Round dark icon="send" label="Send" onPress={go} disabled={busy} /> : <Round dark icon="mic" label="Talk" onPress={onTalk} disabled={busy} />}
      </View>
    </View>
  );
}

/** Hands-free: listen, answer out loud, listen again. A card always stops it, because changes need a tap. */
function Talk({ seconds, ask, decide, messages, onClose }) {
  const [state, setState] = useState('starting'); const [words, setWords] = useState(''); const [err, setErr] = useState(null);
  const live = useRef(true); const ear = useRef(null); const askRef = useRef(ask); askRef.current = ask; const left = useRef(seconds); left.current = seconds;
  const running = useRef(false);
  const run = useCallback(async () => {
    if (running.current) return; running.current = true; setErr(null);
    try {
      let quiet = 0;
      while (live.current) {
        if (left.current <= 0) { setState('paused'); setErr('You have used your voice minutes for now. You can still type.'); return; }
        setWords(''); setState('listening');
        ear.current = voice.listen(setWords); const cut = setTimeout(() => ear.current.stop(), Math.min(left.current, 60) * 1000);
        const heard = await ear.current.done.finally(() => clearTimeout(cut));
        if (!live.current) return;
        if (!heard.text) { if (++quiet > 1) { setState('paused'); return; } continue; }
        quiet = 0; setWords(heard.text); setState('thinking');
        const r = await askRef.current(heard.text.slice(0, 4000), { via: 'voice', seconds: Math.min(heard.seconds, 300) });
        if (!live.current) return;
        if (!r) { setState('paused'); setErr('That didn’t go through. Try again.'); return; }
        setState('speaking'); await voice.say(r.text);
        if (r.card && r.card.status === 'waiting') { setState('card'); return; }
      }
    } catch (e) { if (live.current) { setErr(e.message); setState('paused'); } } finally { running.current = false; }
  }, []);
  useEffect(() => {
    live.current = true;
    (async () => {
      if (!voice.canListen()) { setState('off'); setErr('Voice isn’t available on this phone. You can still type.'); return; }
      if (await voice.allowed()) { if (live.current) run(); } else { setState('paused'); setErr('Allow the microphone in your phone settings to talk.'); }
    })();
    const s = AppState.addEventListener('change', a => { if (a === 'background') { if (ear.current) ear.current.stop(true); voice.hush(); onClose(); } });
    return () => { live.current = false; if (ear.current) ear.current.stop(true); voice.hush(); s.remove(); };
  }, [run]); // eslint-disable-line
  const last = messages[messages.length - 1];
  const card = last && last.card;
  const label = { starting: 'One moment', listening: 'I’m listening', thinking: 'Thinking', speaking: 'Speaking', paused: 'Paused', card: 'Your decision', off: 'Voice is off' }[state];
  const press = () => { if (state === 'speaking') voice.hush(); else if (state === 'listening') ear.current && ear.current.stop(); else if (state === 'paused' || state === 'card') run(); };
  const big = state === 'listening' ? 190 : 160;
  return (
    <View style={{ flex: 1, backgroundColor: c.dark }}>
      <StatusBar style="light" />
      <ScrollView contentContainerStyle={{ flexGrow: 1, alignItems: 'center', justifyContent: 'center', padding: 24 }}>
        <Pressable accessibilityRole="button" accessibilityLabel={state === 'paused' || state === 'card' ? 'Start talking' : state === 'speaking' ? 'Stop speaking' : 'Finish speaking'} onPress={press} style={{ width: 200, height: 200, alignItems: 'center', justifyContent: 'center' }}>
          <View style={{ width: big, height: big, borderRadius: big / 2, backgroundColor: state === 'listening' || state === 'speaking' ? c.brand : '#33404b', alignItems: 'center', justifyContent: 'center' }}>{state === 'thinking' || state === 'starting' ? <ActivityIndicator size="large" color="#fff" /> : <Icon name={state === 'speaking' ? 'wave' : 'mic'} size={64} color="#fff" />}</View>
        </Pressable>
        <Text accessibilityLiveRegion="polite" style={{ color: '#fff', fontSize: 28, fontWeight: '800', marginTop: 20 }}>{label}</Text>
        <Text style={{ color: '#c6ced5', fontSize: 18, lineHeight: 26, textAlign: 'center', marginTop: 10, maxWidth: 480 }}>{err || (state === 'speaking' || state === 'card' ? last && last.text.replace(/: \/\S+/g, '') : words) || (state === 'paused' ? 'Tap the circle to talk.' : ' ')}</Text>
        {state === 'card' && card ? <View style={{ width: '100%', maxWidth: 480 }}><Card card={card} decide={decide} /></View> : null}
      </ScrollView>
      <View style={{ padding: 20, alignItems: 'center' }}><Muted style={{ color: '#97a3ad', marginBottom: 12, textAlign: 'center' }}>{Math.ceil(seconds / 60)} voice minutes left today</Muted><Button title="End" kind="light" style={{ width: 180, borderRadius: 28 }} onPress={onClose} /></View>
    </View>
  );
}

const Head = ({ title, onBack }) => <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, padding: 12 }}><Round icon="close" label="Close" onPress={onBack} /><H1 style={{ marginBottom: 0 }}>{title}</H1></View>;
const Page = ({ children }) => <View style={{ flex: 1, width: '100%', maxWidth: 760, alignSelf: 'center' }}>{children}</View>;

function Chats({ onOpen, onBack, onSettings, current, onError }) {
  const [list, setList] = useState(null);
  const load = useCallback(() => api.chats().then(r => setList(r.chats)).catch(e => { setList([]); onError(e); }), []); // eslint-disable-line
  useEffect(() => { load(); }, [load]);
  return (
    <Page><Head title="Your chats" onBack={onBack} />
      <ScrollView contentContainerStyle={{ padding: 16, paddingTop: 4 }}>
        {!list ? <ActivityIndicator color={c.brand} /> : list.length ? list.map(x => (
          <View key={x.id} style={{ flexDirection: 'row', alignItems: 'center', borderBottomWidth: 1, borderColor: '#dcdedf' }}>
            <Pressable accessibilityRole="button" onPress={() => onOpen(x.id)} style={{ flex: 1, paddingVertical: 14 }}><Text numberOfLines={1} style={{ fontSize: 17, fontWeight: x.id === current ? '800' : '600', color: c.dark }}>{x.title}</Text><Muted>{new Date(x.updated_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'long' })}</Muted></Pressable>
            <Pressable accessibilityRole="button" accessibilityLabel={'Delete chat: ' + x.title} hitSlop={6} style={{ padding: 12 }} onPress={() => sure('Delete this chat?', 'It can’t be brought back.', 'Delete', () => api.forget(x.id).then(() => { if (x.id === current) onOpen(null); else load(); }).catch(onError))}><Icon name="bin" size={20} color={c.muted} /></Pressable>
          </View>
        )) : <Muted style={{ fontSize: 16 }}>No chats yet.</Muted>}
      </ScrollView>
      <Pressable accessibilityRole="button" onPress={onSettings} style={{ flexDirection: 'row', gap: 12, alignItems: 'center', padding: 20, backgroundColor: '#fff' }}><Icon name="settings" /><Text style={{ fontSize: 17, fontWeight: '700', color: c.dark }}>Settings</Text></Pressable>
    </Page>
  );
}

const Bar = ({ label, used, of, unit }) => (
  <View style={{ marginBottom: 18 }}><View style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: 7 }}><Text style={{ fontSize: 16, fontWeight: '700', color: c.dark }}>{label}</Text><Text style={{ color: c.muted, fontSize: 15 }}>{used} of {of}{unit}</Text></View>
    <View style={{ height: 10, borderRadius: 5, backgroundColor: '#dfe2e4', overflow: 'hidden' }}><View style={{ height: 10, width: Math.min(100, of ? used / of * 100 : 100) + '%', backgroundColor: used >= of ? c.bad : c.brand }} /></View></View>
);

function Settings({ me, setMe, onBack, onCleared, onSignOut, onError }) {
  const a = me.allowance; const refresh = () => api.me().then(setMe).catch(onError);
  useEffect(() => { refresh(); }, []); // eslint-disable-line
  return (
    <Page><Head title="Settings" onBack={onBack} />
      <ScrollView contentContainerStyle={{ padding: 20, paddingTop: 8 }}>
        <H2 style={{ marginBottom: 14 }}>{me.plan}</H2>
        <Bar label="Messages today" used={a.messages_used} of={a.messages_a_day} unit="" />
        <Bar label="Voice this month" used={a.voice_used} of={a.voice_a_month} unit=" min" />
        <H2 style={{ marginTop: 14 }}>What I remember</H2>
        {me.notes.length ? me.notes.map(n => <View key={n.id} style={{ flexDirection: 'row', alignItems: 'center', borderBottomWidth: 1, borderColor: '#dcdedf' }}><Text style={{ flex: 1, fontSize: 16, color: c.ink, paddingVertical: 12 }}>{n.text}</Text><Pressable accessibilityRole="button" accessibilityLabel={'Forget: ' + n.text} style={{ padding: 12 }} onPress={() => api.forgetNote(n.id).then(refresh).catch(onError)}><Icon name="bin" size={20} color={c.muted} /></Pressable></View>) : <Muted style={{ fontSize: 15 }}>Nothing yet. Say “remember that we open at nine”.</Muted>}
        <H2 style={{ marginTop: 28 }}>Your privacy</H2>
        <Text style={{ fontSize: 15.5, lineHeight: 23, color: c.ink }}>Your chats are private to you. {me.ai_companies.length ? 'Some answers are written by ' + me.ai_companies.join(' or ') + '. Phone numbers and emails are taken out first.' : 'Your messages stay in your POS and don’t go to any AI company.'} When you talk, your phone turns speech into words, and on some phones Apple or Google does that for it. The Repair Access team only sees a request when you tap Yes to send it.</Text>
        <Button title="Delete all chats" kind="danger" style={{ marginTop: 28 }} onPress={() => sure('Delete all chats?', 'Everything I remember goes too. It can’t be brought back.', 'Delete', () => api.forget().then(() => { refresh(); onCleared(); }).catch(onError))} />
        <Button title="Sign out" kind="light" style={{ marginTop: 10 }} onPress={async () => { await api.logout().catch(() => {}); onSignOut(); }} />
      </ScrollView>
    </Page>
  );
}

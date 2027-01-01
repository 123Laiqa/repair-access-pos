import React, { useCallback, useEffect, useState } from 'react';
import { AppState, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import * as api from './api';
import { c, card } from './theme';
import { Button, H1, H2, Muted, Notice, Pill } from './ui';

// Claude (or another assistant) works the POS for this person. Payments, refunds, deletes and messages to customers wait here for their own Yes.
export function ConnectorCard({ onOpen }) {
  const [d, setD] = useState(null);
  useEffect(() => {
    const look = () => { if (AppState.currentState !== 'background') api.connectorCards().then(setD).catch(() => {}); };
    look(); const t = setInterval(look, 20000); return () => clearInterval(t);
  }, []);
  const n = d ? d.waiting.length : 0;
  if (!n) return null;
  return (
    <Pressable accessibilityRole="button" onPress={onOpen} style={[card, { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10 }]}>
      <View style={{ flex: 1 }}><Text style={{ fontSize: 16, fontWeight: '700', color: c.dark }}>{d.waiting[0].assistant} needs your yes</Text><Muted>{d.waiting[0].title}</Muted></View>
      <Pill text={n + ' to answer'} tone="warn" />
    </Pressable>
  );
}

export default function ConnectorScreen({ onBack, onError }) {
  const [d, setD] = useState(null); const [err, setErr] = useState(null); const [ok, setOk] = useState(null); const [busy, setBusy] = useState(null); const [loading, setLoading] = useState(false);
  const run = useCallback(async (key, fn) => {
    setBusy(key); setErr(null); setOk(null);
    try { const r = await fn(); setD(r); if (r.answer) (r.answer.done || !r.answer.wrong ? setOk : setErr)(r.answer.say); } catch (e) { setErr(e.message); onError(e); } finally { setBusy(null); }
  }, []); // eslint-disable-line
  const load = useCallback(async () => { setLoading(true); await run('load', api.connectorCards); setLoading(false); }, [run]);
  useEffect(() => { load(); }, [load]);
  const answer = (q, yes) => run(q.ref + yes, () => api.answerConnector(q.ref, yes));
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }} refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}>
      <Button small kind="light" title="‹ Home" onPress={onBack} style={{ alignSelf: 'flex-start', marginBottom: 12 }} />
      <H1>Waiting for your yes</H1><Muted style={{ marginBottom: 14 }}>Nothing here is done until you tap Yes.</Muted>
      <Notice text={err} />
      {ok ? <View style={card}><Text style={{ fontWeight: '700', color: c.dark }}>{ok}</Text></View> : null}
      {d ? <>
        {d.waiting.map(q => (
          <View key={q.ref} style={card}>
            <H2>{q.title}</H2>
            {q.near ? <Text style={{ color: c.dark, fontSize: 15, fontWeight: '700', marginBottom: 8 }}>{q.near}</Text> : null}
            {q.warning ? <Text style={{ color: c.dark, fontSize: 15, fontWeight: '700', marginBottom: 8 }}>{q.warning}</Text> : null}
            {q.lines.map((l, i) => (
              <View key={i} style={{ paddingVertical: 8, borderTopWidth: 1, borderColor: c.stroke }}>
                <Muted>{l.label}</Muted><Text style={{ color: c.dark, fontSize: 15 }}>{l.was ? l.was + ' → ' : ''}{l.now || 'empty'}{l.name ? ' (' + l.name + ')' : ''}</Text>
              </View>
            ))}
            {q.on_website ? <Muted style={{ marginVertical: 10 }}>This one needs your two-step code, so do it on the POS website.</Muted>
              : <Button title="Yes, do it" onPress={() => answer(q, true)} busy={busy === q.ref + true} disabled={!!busy} style={{ marginTop: 10 }} />}
            <Button title="No" kind="light" onPress={() => answer(q, false)} busy={busy === q.ref + false} disabled={!!busy} style={{ marginTop: 10 }} />
            <Muted style={{ marginTop: 10 }}>It waits until {q.until}.</Muted>
          </View>
        ))}
        {!d.waiting.length ? <View style={card}><Text style={{ fontWeight: '700', color: c.dark }}>Nothing to answer</Text></View> : null}
      </> : null}
    </ScrollView>
  );
}

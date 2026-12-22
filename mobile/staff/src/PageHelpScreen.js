import React, { useCallback, useEffect, useState } from 'react';
import { Linking, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import * as api from './api';
import { c, card } from './theme';
import { Button, H1, H2, Muted, Notice, Pill } from './ui';

// Our team asks before working on the shop's Facebook, Instagram, TikTok or Google page. Only the owner sees this.
export function PageHelpCard({ onOpen }) {
  const [n, setN] = useState(0);
  useEffect(() => { api.pageHelp().then(d => setN(d.waiting.length)).catch(() => {}); }, []);
  return (
    <Pressable accessibilityRole="button" onPress={onOpen} style={[card, { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10 }]}>
      <View style={{ flex: 1 }}><Text style={{ fontSize: 16, fontWeight: '700', color: c.dark }}>Help with your pages</Text>
        <Muted>{n ? 'We need a Yes from you.' : 'Facebook, Instagram, TikTok and Google'}</Muted></View>
      {n ? <Pill text={n + ' to answer'} tone="warn" /> : null}
    </Pressable>
  );
}

export default function PageHelpScreen({ onBack, onError }) {
  const [d, setD] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(null); const [loading, setLoading] = useState(false);
  const run = useCallback(async (key, fn) => {
    setBusy(key); setErr(null);
    try { setD(await fn()); } catch (e) { setErr(e.message); onError(e); } finally { setBusy(null); }
  }, []); // eslint-disable-line
  const load = useCallback(async () => { setLoading(true); await run('load', api.pageHelp); setLoading(false); }, [run]);
  useEffect(() => { load(); }, [load]);
  const answer = (q, a) => run(q.id + a, () => api.answerPageHelp(q.id, a));
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }} refreshControl={<RefreshControl refreshing={loading} onRefresh={load} />}>
      <Button small kind="light" title="‹ Home" onPress={onBack} style={{ alignSelf: 'flex-start', marginBottom: 12 }} />
      <H1>Help with your pages</H1><Muted style={{ marginBottom: 14 }}>We ask first, and you say Yes. We never need your password.</Muted>
      <Notice text={err} />
      {d ? <>
        {d.waiting.map(q => (
          <View key={q.id} style={card}>
            <H2>{q.place}: {q.job.toLowerCase()}?</H2>
            <Text style={{ color: c.dark, fontSize: 15, lineHeight: 21, marginBottom: 10 }}>{q.words}</Text>
            {q.branch ? <Muted style={{ marginBottom: 10 }}>Branch: {q.branch}</Muted> : null}
            {q.picture ? <Button small kind="light" title="See the picture or video" onPress={() => Linking.openURL(q.picture)} style={{ marginBottom: 10 }} /> : null}
            <Button title="Yes" onPress={() => answer(q, 'yes')} busy={busy === q.id + 'yes'} disabled={!!busy} />
            {q.routine ? <Button title="Always allow" kind="soft" onPress={() => answer(q, 'always')} busy={busy === q.id + 'always'} disabled={!!busy} style={{ marginTop: 10 }} /> : null}
            <Button title="No" kind="light" onPress={() => answer(q, 'no')} busy={busy === q.id + 'no'} disabled={!!busy} style={{ marginTop: 10 }} />
            {q.routine ? <Muted style={{ marginTop: 10 }}>Always allow covers posts, replies and photos on this page. Changing your page details always needs its own Yes.</Muted> : null}
          </View>
        ))}
        {!d.waiting.length ? <View style={card}><Text style={{ fontWeight: '700', color: c.dark }}>Nothing to answer</Text></View> : null}
        <View style={card}><H2>Your pages</H2>
          {!d.pages.length ? <Muted>Connect your pages in the POS, under Marketing.</Muted> : null}
          {d.pages.map(p => (
            <View key={p.place} style={{ paddingVertical: 10, borderTopWidth: 1, borderColor: c.stroke }}>
              <Text style={{ fontWeight: '700', color: c.dark }}>{p.name}</Text><Muted>{p.account} · {p.always ? 'Routine work always allowed' : 'We ask every time'}</Muted>
              <Button small kind="light" title={p.always ? 'Ask me every time' : 'Always allow'} busy={busy === p.place} disabled={!!busy} style={{ marginTop: 8, alignSelf: 'flex-start' }}
                onPress={() => run(p.place, () => api.alwaysPageHelp(p.place, !p.always))} />
            </View>
          ))}
        </View>
        {d.done.length ? <View style={card}><H2>What we've done</H2>
          {d.done.map(q => (
            <View key={q.id} style={{ paddingVertical: 10, borderTopWidth: 1, borderColor: c.stroke }}>
              <Text style={{ fontWeight: '700', color: c.dark }}>{q.place}: {q.job.toLowerCase()}</Text><Muted>{q.state_name}{q.note ? ' · ' + q.note : ''}</Muted>
            </View>
          ))}
        </View> : null}
      </> : null}
    </ScrollView>
  );
}

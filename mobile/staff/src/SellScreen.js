import React, { useCallback, useEffect, useState } from 'react';
import { Pressable, ScrollView, Text, View } from 'react-native';
import * as api from './api';
import * as offline from './offline';
import { c, card, money } from './theme';
import { Button, Field, H2, Muted, Notice, Pill } from './ui';

// Cash sale that works with no signal (One-go list 5). Items are found online when possible; while offline the
// last search results stay usable. The sale is kept on the phone and sent to the till as soon as it can be.
export default function SellScreen({ onError }) {
  const [q, setQ] = useState(''); const [found, setFound] = useState([]); const [cart, setCart] = useState([]);
  const [cash, setCash] = useState(''); const [msg, setMsg] = useState(null); const [err, setErr] = useState(null);
  const [waiting, setWaiting] = useState([]); const [busy, setBusy] = useState(false);
  const refresh = useCallback(async () => setWaiting(await offline.queued()), []);
  useEffect(() => { refresh(); }, [refresh]);
  const total = cart.reduce((t, i) => t + i.price_pence * i.quantity, 0);
  const search = async () => {
    setErr(null);
    try { setFound((await api.stock(q.trim())).products || []); } catch (e) { setErr(e.status === 0 ? 'No signal: search again when you are back online, or use items already listed.' : e.message); }
  };
  const addItem = p => setCart(cs => { const x = cs.find(i => i.product_id === p.id); return x ? cs.map(i => (i === x ? { ...i, quantity: i.quantity + 1 } : i)) : [...cs, { product_id: p.id, name: p.name, quantity: 1, price_pence: p.price_pence }]; });
  const take = async () => {
    const pence = Math.round(parseFloat(cash || '0') * 100);
    if (!cart.length) return setErr('Add an item first.');
    if (!(pence >= total)) return setErr('Enter the cash handed over (at least ' + money(total) + ').');
    setBusy(true); setErr(null);
    await offline.add(cart, pence);
    const r = await offline.syncAll();
    setMsg((pence > total ? 'Give ' + money(pence - total) + ' change. ' : '') + (r.offline ? 'Saved on this phone: it will be sent to the till when you are back online.' : 'Sale recorded on the till.'));
    setCart([]); setCash(''); setBusy(false); refresh();
  };
  const sendNow = async () => { setBusy(true); try { const r = await offline.syncAll(); setMsg(r.offline ? 'Still offline. Try again later.' : r.sent + ' sale(s) sent.'); } catch (e) { onError(e); } setBusy(false); refresh(); };
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }} keyboardShouldPersistTaps="handled">
      <Notice text={msg} tone="ok" /><Notice text={err} />
      {waiting.length ? (
        <View style={[card, { borderColor: '#f3d38a' }]}>
          <H2>{waiting.length} sale(s) waiting to send</H2>
          {waiting.filter(w => w.error).map(w => (
            <View key={w.id} style={{ marginBottom: 8 }}><Muted>{new Date(w.taken_at).toLocaleString()}: {w.error}</Muted>
              <Button small kind="danger" title="Remove (enter it on the till)" onPress={async () => { await offline.discard(w.id); refresh(); }} /></View>
          ))}
          <Button kind="soft" title="Send now" busy={busy} onPress={sendNow} />
        </View>
      ) : null}
      <View style={card}>
        <H2>Cash sale</H2>
        <Muted style={{ marginBottom: 10 }}>Cash only. Works without signal; card payments need the till.</Muted>
        <Field placeholder="Item name, SKU or barcode" value={q} onChangeText={setQ} onSubmitEditing={search} returnKeyType="search" autoCapitalize="none" />
        <Button kind="soft" title="Find item" onPress={search} />
        {found.map(p => (
          <Pressable key={p.id} onPress={() => addItem(p)} style={{ paddingVertical: 10, borderBottomWidth: 1, borderColor: c.stroke, flexDirection: 'row', justifyContent: 'space-between' }}>
            <Text style={{ color: c.dark, flex: 1 }}>{p.name}</Text><Text style={{ color: c.brand, fontWeight: '800' }}>{money(p.price_pence)}  +</Text>
          </Pressable>
        ))}
      </View>
      <View style={card}>
        <H2>Basket</H2>
        {cart.length ? cart.map(i => (
          <View key={i.product_id} style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: 8 }}>
            <Text style={{ flex: 1, color: c.dark }}>{i.quantity} x {i.name}</Text>
            <Text style={{ fontWeight: '700' }}>{money(i.price_pence * i.quantity)}</Text>
            <Pressable onPress={() => setCart(cs => cs.filter(x => x !== i))} accessibilityLabel={'Remove ' + i.name}><Text style={{ color: c.bad, marginLeft: 10 }}>✕</Text></Pressable>
          </View>
        )) : <Muted>Tap an item to add it.</Muted>}
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginVertical: 10 }}><Text style={{ fontWeight: '800' }}>Total</Text><Pill text={money(total)} /></View>
        <Field label="Cash handed over (£)" value={cash} onChangeText={setCash} keyboardType="decimal-pad" />
        <Button title="Take cash" busy={busy} onPress={take} />
      </View>
    </ScrollView>
  );
}

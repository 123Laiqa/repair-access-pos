import React, { useCallback, useEffect, useState } from 'react';
import { Pressable, ScrollView, Text, View } from 'react-native';
import * as api from './api';
import * as offline from './offline';
import * as printing from './printing';
import CardPay from './CardPay';
import { c, card, money } from './theme';
import { Button, Field, H2, Muted, Notice, Pill } from './ui';

// Cash sale that works with no signal (One-go list 5). Items are found online when possible; while offline the
// last search results stay usable. The sale is kept on the phone and sent to the till as soon as it can be.
export default function SellScreen({ onError, canPrint, canCard, shopName }) {
  const [q, setQ] = useState(''); const [found, setFound] = useState([]); const [cart, setCart] = useState([]);
  const [cash, setCash] = useState(''); const [msg, setMsg] = useState(null); const [err, setErr] = useState(null);
  const [waiting, setWaiting] = useState([]); const [busy, setBusy] = useState(false); const [paying, setPaying] = useState(false);
  const refresh = useCallback(async () => setWaiting(await offline.queued()), []);
  useEffect(() => { refresh(); }, [refresh]);
  const total = cart.reduce((t, i) => t + i.price_pence * i.quantity, 0);
  const search = async () => {
    setErr(null);
    try { setFound((await api.stock(q.trim())).products || []); } catch (e) { setErr(e.status === 0 ? 'No signal: search again when you are back online, or use items already listed.' : e.message); }
  };
  // A tracked phone gets a line of its own with its IMEI; anything else adds up on one line.
  const addItem = p => setCart(cs => { if (p.tracked) return [...cs, { key: offline.uuid(), product_id: p.id, name: p.name, quantity: 1, price_pence: p.price_pence, tracked: true, serial: '' }];
    const x = cs.find(i => i.product_id === p.id); return x ? cs.map(i => (i === x ? { ...i, quantity: i.quantity + 1 } : i)) : [...cs, { key: String(p.id), product_id: p.id, name: p.name, quantity: 1, price_pence: p.price_pence }]; });
  const setSerial = (i, v) => setCart(cs => cs.map(x => (x.key === i.key ? { ...x, serial: v } : x)));
  // What stops this basket being sold, before any money is taken.
  const missing = () => { if (!cart.length) return 'Add an item first.'; const x = cart.find(i => i.tracked && !i.serial.trim()); return x ? 'Enter the IMEI or serial number for ' + x.name + '.' : null; };
  const take = async () => {
    const pence = Math.round(parseFloat(cash || '0') * 100);
    if (missing()) return setErr(missing());
    if (!(pence >= total)) return setErr('Enter the cash handed over (at least ' + money(total) + ').');
    setBusy(true); setErr(null); setMsg(null);
    const kept = await offline.add(cart, pence);
    const r = await offline.syncAll();
    // The till said no: nothing was sold, so the basket stays and the sale is not kept to send again.
    if (r.refused[kept.id]) {
      await offline.discard(kept.id);
      setErr('Not sold. ' + r.refused[kept.id] + ' Give the cash back, or put it right and try again.'); setBusy(false); return refresh();
    }
    setMsg((pence > total ? 'Give ' + money(pence - total) + ' change. ' : '') + (r.offline ? 'Saved on this phone: it will be sent to the till when you are back online.' : 'Sale recorded on the till.'));
    // Receipt and cash drawer on this phone's Bluetooth printer, if one is set. The sale stands even if printing fails.
    if (canPrint && printing.available() && (await printing.settings()).receipt) {
      try {
        await printing.printReceipt({ shop: shopName, lines: cart.map(i => ({ name: i.name, qty: i.quantity, total_pence: i.price_pence * i.quantity })),
          total_pence: total, paid: [{ method: 'Cash', pence }], change_pence: pence - total, at: new Date().toLocaleString('en-GB') }, { cash: true });
      } catch (e) { setErr('Sale saved, but the receipt did not print: ' + e.message); }
    }
    setCart([]); setCash(''); setBusy(false); refresh();
  };
  // Card sale (only online, and only while the server has card payments switched on). The till records it after Stripe confirms.
  const cardPaid = async saleId => {
    setPaying(false); setErr(null); setMsg('Card payment taken. Sale ' + saleId + ' recorded on the till.');
    if (canPrint && printing.available() && (await printing.settings()).receipt) {
      try {
        await printing.printReceipt({ shop: shopName, lines: cart.map(i => ({ name: i.name, qty: i.quantity, total_pence: i.price_pence * i.quantity })),
          total_pence: total, paid: [{ method: 'Card', pence: total }], change_pence: 0, at: new Date().toLocaleString('en-GB') }, { cash: false });
      } catch (e) { setErr('Sale recorded, but the receipt did not print: ' + e.message); }
    }
    setCart([]); setCash('');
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
        <H2>{canCard ? 'Sale' : 'Cash sale'}</H2>
        <Muted style={{ marginBottom: 10 }}>{canCard ? 'Cash works without signal. Card payments need signal.' : 'Cash only. Works without signal; card payments need the till.'}</Muted>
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
          <View key={i.key} style={{ marginBottom: 8 }}><View style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: i.tracked ? 6 : 0 }}>
            <Text style={{ flex: 1, color: c.dark }}>{i.quantity} x {i.name}</Text>
            <Text style={{ fontWeight: '700' }}>{money(i.price_pence * i.quantity)}</Text>
            <Pressable onPress={() => setCart(cs => cs.filter(x => x !== i))} accessibilityLabel={'Remove ' + i.name}><Text style={{ color: c.bad, marginLeft: 10 }}>✕</Text></Pressable>
          </View>{i.tracked ? <Field label="IMEI or serial number" value={i.serial} onChangeText={v => setSerial(i, v)} autoCapitalize="characters" autoCorrect={false} /> : null}</View>
        )) : <Muted>Tap an item to add it.</Muted>}
        <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginVertical: 10 }}><Text style={{ fontWeight: '800' }}>Total</Text><Pill text={money(total)} /></View>
        <Field label="Cash handed over (£)" value={cash} onChangeText={setCash} keyboardType="decimal-pad" />
        <Button title="Take cash" busy={busy} onPress={take} />
        {canCard && cart.length && !paying ? <Button kind="soft" title={'Take card ' + money(total)} onPress={() => { setErr(missing()); if (!missing()) setPaying(true); }} /> : null}
      </View>
      {paying ? <CardPay amount={total} items={cart} shopName={shopName} onPaid={cardPaid} onClose={() => setPaying(false)} /> : null}
    </ScrollView>
  );
}

import AsyncStorage from '@react-native-async-storage/async-storage';
import React, { useEffect, useRef, useState } from 'react';
import { Pressable, ScrollView, Text, View } from 'react-native';
import * as api from './api';
import { pay } from './pay';
import { money, okPostcode, postcode, priceOf, reprice, stockOf, totals } from './rules';
import { Stepper } from './shop';
import { Button, c, card, Field, H1, H2, Icon, Muted, Notice, Pic, State } from './ui';

const Line = ({ a, b, big }) => <View style={{ flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 5 }}><Text style={{ color: big ? c.ink : c.muted, fontSize: big ? 18 : 15, fontWeight: big ? '800' : '400' }}>{a}</Text><Text style={{ color: big ? c.brand : c.ink, fontSize: big ? 20 : 15, fontWeight: big ? '800' : '600' }}>{b}</Text></View>;
const freshen = async lines => { const f = {}; await Promise.all(lines.map(async l => { f[l.product._id] = await api.fresh(l.product); })); return reprice(lines, f); };

export function Basket({ lines, setLines, user, open, setTab }) {
  const [busy, setBusy] = useState(false); const [changes, setChanges] = useState([]);
  const t = totals(lines, user);
  const next = async () => {
    setBusy(true); const r = await freshen(lines); setBusy(false);
    setLines(r.lines); setChanges(r.changes);
    if (!r.changes.length) open('checkout');
  };
  if (!lines.length) return <View style={{ padding: 28, alignItems: 'center', gap: 14 }}><Icon n="basket" size={44} color="#a9bbd3" />{changes.map(x => <Notice key={x} tone="warn" text={x} />)}<Muted>Your basket is empty.</Muted><Button title="Browse parts" onPress={() => setTab('home')} /></View>;
  return (
    <ScrollView contentContainerStyle={{ padding: 14, maxWidth: 700, width: '100%', alignSelf: 'center' }}>
      <H1>Basket</H1>
      {changes.length ? <Notice tone="warn" text={changes.join('\n') + '\nCheck your basket, then carry on.'} /> : null}
      {lines.map(l => (
        <View key={l.product._id} style={[card, { padding: 12, flexDirection: 'row', gap: 12 }]}>
          <Pic url={(l.product.images || [])[0]} size={64} />
          <View style={{ flex: 1, gap: 8 }}>
            <Text style={{ fontWeight: '700', fontSize: 15, color: c.ink }}>{l.product.name}</Text>
            <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}><Stepper value={l.qty} max={stockOf(l.product)} onChange={n => setLines(ls => ls.map(x => (x.product._id === l.product._id ? { ...x, qty: Math.max(1, Math.min(n, stockOf(x.product))) } : x)))} /><Text style={{ fontWeight: '800', color: c.ink, fontSize: 16 }}>{money(priceOf(l.product) * l.qty)}</Text></View>
            <Pressable accessibilityRole="button" accessibilityLabel={'Remove ' + l.product.name} onPress={() => setLines(ls => ls.filter(x => x.product._id !== l.product._id))} style={{ minHeight: 40, justifyContent: 'center', alignSelf: 'flex-start' }}><Text style={{ color: c.bad, fontWeight: '700' }}>Remove</Text></Pressable>
          </View>
        </View>))}
      <View style={card}><Line a="Subtotal" b={money(t.subtotal)} />{t.off ? <Line a="Your trade discount" b={'−' + money(t.off)} /> : null}<Line a="Delivery" b="Next step" /><Line big a="Total so far" b={money(t.total)} /></View>
      <Button title={user ? 'Go to checkout' : 'Sign in to check out'} busy={busy} onPress={user ? next : () => open('signin')} />
    </ScrollView>
  );
}

export function Checkout({ lines, setLines, user, open }) {
  const types = api.useList(api.paths.delivery);
  const [a, setA] = useState({ phone: user.phone || '', addressLine1: '', addressLine2: '', city: '', postalCode: '' });
  const [type, setType] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const started = useRef(null); // the payment already started for exactly this basket, address and delivery
  const KEY = 'spt.address.' + user._id;
  useEffect(() => { AsyncStorage.getItem(KEY).then(v => { if (v) setA(x => ({ ...x, ...JSON.parse(v) })); }).catch(() => {}); }, []);
  const sel = (types.data || []).find(t => t._id === type) || (types.data || [])[0];
  const t = totals(lines, user, sel ? Number(sel.fee) || 0 : 0);
  const f = (k, label, more) => <Field label={label} value={a[k]} onChangeText={v => setA(x => ({ ...x, [k]: v }))} {...more} />;
  const go = async () => {
    setErr(null);
    if (!a.phone.trim() || !a.addressLine1.trim() || !a.city.trim()) return setErr('Fill in your phone, address and town.');
    if (!okPostcode(a.postalCode)) return setErr('Check the postcode.');
    if (!sel) return setErr('Choose a delivery option.');
    if (!api.stripeKey) return setErr('Card payments are not available in this version of the app. Please order on sptmanchester.co.uk.');
    const address = { phone: a.phone.trim(), addressLine1: a.addressLine1.trim(), addressLine2: a.addressLine2.trim() || undefined, city: a.city.trim(), postalCode: postcode(a.postalCode), country: 'GB' };
    const same = JSON.stringify([lines.map(l => [l.product._id, l.qty]), address, sel._id]);
    setBusy(true);
    try {
      AsyncStorage.setItem(KEY, JSON.stringify(a)).catch(() => {});
      if (!started.current || started.current.same !== same) {
        const r = await api.startPayment(lines, address, sel._id);
        if (!r || !r.clientSecret) throw new Error('SPT could not start the payment. Please try again.');
        started.current = { same, secret: r.clientSecret };
      }
      if (await pay({ key: api.stripeKey, secret: started.current.secret, user, address })) { setLines([]); open('done', {}, true); return; }
    } catch (e) { setErr(e.message); }
    setBusy(false);
  };
  return (
    <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 14, maxWidth: 700, width: '100%', alignSelf: 'center' }}>
      <H1>Checkout</H1>
      <View style={card}><H2>Where to</H2>
        {f('phone', 'Phone', { keyboardType: 'phone-pad', autoComplete: 'tel' })}{f('addressLine1', 'Address', { autoComplete: 'address-line1' })}{f('addressLine2', 'Address line 2 (optional)', { autoComplete: 'address-line2' })}{f('city', 'Town or city', {})}{f('postalCode', 'Postcode', { autoCapitalize: 'characters', autoComplete: 'postal-code' })}
      </View>
      <View style={card}><H2>Delivery</H2><State list={types} empty="No delivery options right now. Please contact SPT." />
        {(types.data || []).map(d => { const on = sel && sel._id === d._id; return (
          <Pressable key={d._id} accessibilityRole="radio" accessibilityState={{ checked: !!on }} accessibilityLabel={d.name} onPress={() => setType(d._id)} style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 60, borderWidth: on ? 2 : 1, borderColor: on ? c.brand : c.line, borderRadius: 12, paddingHorizontal: 14, marginBottom: 8, backgroundColor: on ? c.tint : '#fff' }}>
            <View style={{ flex: 1 }}><Text style={{ fontWeight: '700', color: c.ink, fontSize: 15 }}>{d.name}</Text>{d.description ? <Muted style={{ fontSize: 13 }}>{d.description}</Muted> : null}</View><Text style={{ fontWeight: '800', color: c.ink }}>{Number(d.fee) ? money(d.fee) : 'Free'}</Text>
          </Pressable>); })}
      </View>
      <View style={card}><Line a={lines.reduce((n, l) => n + l.qty, 0) + ' items'} b={money(t.subtotal)} />{t.off ? <Line a="Your trade discount" b={'−' + money(t.off)} /> : null}<Line a="Delivery" b={t.fee ? money(t.fee) : 'Free'} /><Line big a="Total" b={money(t.total)} /></View>
      <Notice text={err} />
      <Button title="Pay by card" busy={busy} disabled={!lines.length} onPress={go} />
      <Muted style={{ textAlign: 'center', marginTop: 10 }}>Card details go straight to Stripe. SPT confirms the final amount on the next screen.</Muted>
    </ScrollView>
  );
}
export const Done = ({ setTab }) => <View style={{ padding: 28, alignItems: 'center', gap: 14 }}><View style={{ width: 72, height: 72, borderRadius: 36, backgroundColor: c.okBg, alignItems: 'center', justifyContent: 'center' }}><Icon n="check" size={36} color={c.ok} width={2.4} /></View><H1>Thank you, you've paid</H1><Muted style={{ textAlign: 'center' }}>SPT has your order. You can follow it under Orders.</Muted><Button title="See my orders" onPress={() => setTab('orders')} /></View>;

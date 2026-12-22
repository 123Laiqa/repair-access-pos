import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, Text, View } from 'react-native';
import * as api from './api';
import { uuid } from './offline';
import { c, card } from './theme';
import { Button, Field, H1, H2, Label, Muted, Notice, Pill } from './ui';

// Damaged and expired stock: same rules as the POS page. Nothing here ever goes back into stock to sell.
const KINDS = [['damaged', 'Damaged'], ['faulty', 'Faulty'], ['expired', 'Expired']];

function Choices({ label, options, value, onChange }) {
  return (
    <View style={{ marginBottom: 14 }}>
      <Label>{label}</Label>
      <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
        {options.map(([k, text]) => (
          <Pressable key={String(k)} accessibilityRole="radio" accessibilityState={{ checked: value === k }} onPress={() => onChange(k)}
            style={{ borderWidth: 1, borderColor: value === k ? c.brand : c.stroke, backgroundColor: value === k ? '#eaf4ff' : '#fff', borderRadius: 10, paddingVertical: 11, paddingHorizontal: 14 }}>
            <Text style={{ fontWeight: '700', color: c.dark }}>{text}</Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

export function DamagedForm({ product, onDone, onCancel, onError }) {
  const [key] = useState(uuid); // one key per form, so pressing Save again can't log it twice
  const [info, setInfo] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false); const [all, setAll] = useState(false);
  const [f, setF] = useState({ source: 'customer', kind: 'damaged', quantity: '1', serial: '', receipt: '', note: '', supplier: null });
  const set = k => v => setF(s => ({ ...s, [k]: v }));
  useEffect(() => { api.damagedStock(product.id).then(d => { setInfo(d); setF(s => ({ ...s, supplier: d.suggested_supplier_id })); }).catch(e => { setErr(e.message); onError(e); }); }, [product.id]); // eslint-disable-line
  const save = async () => {
    setBusy(true); setErr(null);
    try {
      await api.logDamagedStock({ product_id: product.id, source: f.source, kind: f.kind, quantity: product.tracked ? 1 : Number(f.quantity) || 0, serial: f.serial.trim() || null,
        receipt: f.source === 'customer' ? f.receipt.trim() || null : null, note: f.note.trim() || null, supplier_id: f.supplier, request_key: key });
      onDone(product.name + ' logged as damaged stock.');
    } catch (e) { setErr(e.message); onError(e); } finally { setBusy(false); }
  };
  const list = info ? info.suppliers : [];
  const shown = all ? list : list.filter((s, i) => i < 6 || s.id === f.supplier);
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }} keyboardShouldPersistTaps="handled">
      <H1>Log damaged item</H1><Muted style={{ marginBottom: 14 }}>{product.name} · {product.sku}</Muted>
      <View style={card}>
        {info && info.can_remove_from_shelf ? <Choices label="Where is it from?" value={f.source} onChange={set('source')} options={[['customer', 'Customer brought it back'], ['shelf', 'Our own stock']]} /> : null}
        <Muted style={{ marginBottom: 14 }}>{f.source === 'shelf' ? 'This takes the item out of the stock you can sell.' : 'The original sale stays as it is and your stock doesn\'t change.'}</Muted>
        <Choices label="Problem" value={f.kind} onChange={set('kind')} options={KINDS} />
        {product.tracked ? <Field label="IMEI or serial" value={f.serial} onChangeText={set('serial')} autoCapitalize="characters" autoCorrect={false} />
          : <Field label="How many?" value={f.quantity} onChangeText={set('quantity')} keyboardType="number-pad" maxLength={5} />}
        <Choices label="Supplier" value={f.supplier} onChange={set('supplier')} options={[[null, 'Not sure yet'], ...shown.map(s => [s.id, s.name])]} />
        {!all && shown.length < list.length ? <Button small kind="light" title="Show all suppliers" onPress={() => setAll(true)} style={{ marginBottom: 14 }} /> : null}
        {f.source === 'customer' ? <Field label="Receipt number (optional)" value={f.receipt} onChangeText={set('receipt')} autoCapitalize="characters" placeholder="RA-000123" /> : null}
        <Field label="Note (optional)" value={f.note} onChangeText={set('note')} maxLength={1000} />
        <Notice text={err} />
        <Button title="Save to damaged stock" onPress={save} busy={busy} disabled={!info} />
        <Button title="Cancel" kind="light" onPress={onCancel} style={{ marginTop: 10 }} />
      </View>
    </ScrollView>
  );
}

export function DamagedList({ onBack, onError }) {
  const [items, setItems] = useState(null); const [err, setErr] = useState(null);
  useEffect(() => { api.damagedStock().then(d => setItems(d.items)).catch(e => { setErr(e.message); onError(e); }); }, []); // eslint-disable-line
  const groups = {}; (items || []).forEach(i => { (groups[i.supplier || 'Supplier not set'] = groups[i.supplier || 'Supplier not set'] || []).push(i); });
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }}>
      <Button small kind="light" title="Back to stock" onPress={onBack} style={{ alignSelf: 'flex-start', marginBottom: 14 }} />
      <H1>Damaged stock</H1><Muted style={{ marginBottom: 14 }}>Still to sort out with the supplier, at this branch. None of it can be sold.</Muted>
      <Notice text={err} />
      {Object.keys(groups).sort().map(name => (
        <View key={name} style={card}><H2>{name}</H2>
          {groups[name].map(i => (
            <View key={i.id} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 8, borderTopWidth: 1, borderColor: c.stroke, paddingVertical: 10 }}>
              <View style={{ flex: 1 }}><Text style={{ fontWeight: '700', color: c.dark }}>{i.quantity} × {i.name}</Text><Muted>{[i.kind, i.serial || i.sku, i.note].filter(Boolean).join(' · ')}</Muted></View>
              <View><Pill text={i.status} tone={i.status === 'With us' ? 'warn' : 'info'} /></View>
            </View>
          ))}
        </View>
      ))}
      {items && !items.length ? <Muted>Nothing waiting.</Muted> : null}
    </ScrollView>
  );
}

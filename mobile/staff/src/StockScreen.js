import React, { useEffect, useState } from 'react';
import { Platform, Pressable, ScrollView, Text, View } from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import * as ImagePicker from 'expo-image-picker';
import * as api from './api';
import * as printing from './printing';
import { c, card, money } from './theme';
import { Button, Field, Muted, Notice, Pill } from './ui';
import { DamagedForm, DamagedList } from './DamagedStock';

export default function StockScreen({ onError, canPhoto, canPrint, canDamaged, onAdd }) {
  const [note, setNote] = useState(null);
  const [damaged, setDamaged] = useState(null); // null, 'list', or the product being logged
  // "Take photo" on an item (owners and managers): the photo goes to the shop's image storage for the till and website.
  const takePhoto = async p => {
    setErr(null); setNote(null);
    const perm = await ImagePicker.requestCameraPermissionsAsync();
    if (!perm.granted) return setErr('Camera access is needed to take a photo.');
    const shot = await ImagePicker.launchCameraAsync({ quality: 0.7, allowsEditing: true, aspect: [1, 1] });
    if (shot.canceled || !shot.assets || !shot.assets[0]) return;
    try { await api.uploadPhoto(p.id, shot.assets[0].uri); setNote('Photo added to ' + p.name + '.'); }
    catch (e) { setErr(e.status === 404 ? 'Photo storage is not switched on for your shop yet.' : e.message); onError(e); }
  };
  const [q, setQ] = useState(''); const [rows, setRows] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const [scanning, setScanning] = useState(false);
  const [permission, requestPermission] = useCameraPermissions();
  const search = async text => {
    const term = String(text ?? q).trim(); if (term.length < 2) return;
    setBusy(true); setErr(null);
    try { setRows((await api.stock(term)).products); } catch (e) { setErr(e.message); onError(e); } finally { setBusy(false); }
  };
  const startScan = async () => {
    if (!permission || !permission.granted) { const p = await requestPermission(); if (!p.granted) return setErr('Camera access is needed to scan barcodes. You can still type the code.'); }
    setScanning(true);
  };
  if (damaged === 'list') return <DamagedList onBack={() => setDamaged(null)} onError={onError} />;
  if (damaged) return <DamagedForm product={damaged} onError={onError} onCancel={() => setDamaged(null)} onDone={text => { setDamaged(null); setErr(null); setNote(text); if (q.trim().length > 1) search(); }} />;
  return (
    <ScrollView contentContainerStyle={{ padding: 16 }} keyboardShouldPersistTaps="handled">
      {onAdd ? <Button title="+ Add stock" onPress={onAdd} style={{ marginBottom: 12 }} /> : null}
      {canDamaged ? <Button small kind="light" title="Damaged stock list" onPress={() => setDamaged('list')} style={{ alignSelf: 'flex-end', marginBottom: 12 }} /> : null}
      <Field placeholder="Item name, SKU or barcode" value={q} onChangeText={setQ} onSubmitEditing={() => search()} returnKeyType="search" autoCapitalize="none" />
      <View style={{ flexDirection: 'row', gap: 8, marginBottom: 14 }}>
        <Button title="Search" onPress={() => search()} busy={busy} style={{ flex: 1 }} />
        {Platform.OS !== 'web' ? <Button title={scanning ? 'Stop camera' : 'Scan barcode'} kind="soft" onPress={() => (scanning ? setScanning(false) : startScan())} style={{ flex: 1 }} /> : null}
      </View>
      {scanning ? (
        <View style={[card, { padding: 0, overflow: 'hidden', height: 260 }]}>
          <CameraView style={{ flex: 1 }} facing="back" barcodeScannerSettings={{ barcodeTypes: ['ean13', 'ean8', 'upc_a', 'upc_e', 'code128', 'code39', 'qr'] }}
            onBarcodeScanned={({ data }) => { setScanning(false); setQ(data); search(data); }} />
        </View>
      ) : null}
      <Notice text={err} />
      <Notice text={note} tone="ok" />
      {rows && rows.map(p => (
        <View key={p.id} style={card}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start' }}>
            <Text style={{ fontWeight: '800', color: c.dark, flex: 1, marginRight: 8 }}>{p.name}</Text>
            <Pill text={p.branch_quantity + ' here'} tone={p.branch_quantity > 2 ? 'ok' : p.branch_quantity > 0 ? 'warn' : 'bad'} />
          </View>
          <Muted>{[p.sku, p.barcode, p.category].filter(Boolean).join(' · ')}</Muted>
          <Text style={{ color: c.brand, fontWeight: '800', marginTop: 6 }}>{money(p.price_pence)}{p.cost_pence != null ? <Text style={{ color: c.muted, fontWeight: '500' }}>  cost {money(p.cost_pence)}</Text> : null}</Text>
          {p.tracked ? <Muted style={{ marginTop: 4 }}>Tracked by IMEI/serial</Muted> : null}
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 10 }}>
            {canDamaged ? <Button small kind="light" title="Log damaged" onPress={() => { setNote(null); setErr(null); setDamaged(p); }} /> : null}
            {canPhoto && Platform.OS !== 'web' ? <Button small kind="light" title="Take photo" onPress={() => takePhoto(p)} /> : null}
            {canPrint && printing.available() ? <Button small kind="light" title="Print label" onPress={async () => {
              setErr(null); setNote(null);
              try { await printing.printLabel({ name: p.name, price_pence: p.price_pence, barcode: p.barcode, sku: p.sku }); setNote('Label sent to the printer.'); } catch (e) { setErr(e.message); }
            }} /> : null}
          </View>
        </View>
      ))}
      {rows && !rows.length ? <Muted style={{ textAlign: 'center', marginTop: 24 }}>Nothing matches “{q}”.</Muted> : null}
      {!rows ? <Muted style={{ textAlign: 'center', marginTop: 24 }}>Search shows stock at your current branch.</Muted> : null}
    </ScrollView>
  );
}

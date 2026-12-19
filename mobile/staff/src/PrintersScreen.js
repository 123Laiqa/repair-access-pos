import React, { useEffect, useState } from 'react';
import { Pressable, Switch, Text, View } from 'react-native';
import * as printing from './printing';
import { LANGUAGES } from './escpos';
import { c, card } from './theme';
import { Button, H2, Muted, Notice, Pill } from './ui';

// Bluetooth receipt and label printers on Android and iPhone (19 Dec call). Kept on this phone only.
export default function PrintersScreen({ shopName }) {
  const [s, setS] = useState(null); const [found, setFound] = useState([]); const [scanning, setScanning] = useState(false);
  const [msg, setMsg] = useState(null); const [err, setErr] = useState(null);
  useEffect(() => { printing.settings().then(setS); }, []);
  if (!s) return null;
  const save = async next => { setS(next); await printing.saveSettings(next); };
  const scan = async () => {
    setErr(null); setFound([]); setScanning(true);
    try { await printing.scan(d => setFound(f => [...f, d])); } catch (e) { setErr(e.message); }
    setScanning(false);
  };
  const run = async (fn, done) => { setErr(null); setMsg(null); try { await fn(); setMsg(done); } catch (e) { setErr(e.message); } };
  if (!printing.available()) {
    return <View style={card}><H2>Printers</H2><Muted>Bluetooth printing works in the full Repair Access app on Android and iPhone, not in Expo Go or a web browser.</Muted></View>;
  }
  const Row = ({ title, children }) => <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 8 }}><Text style={{ color: c.dark, flex: 1 }}>{title}</Text>{children}</View>;
  return (
    <View style={card}>
      <H2>Printers</H2>
      <Notice text={msg} tone="ok" /><Notice text={err} />
      <Row title={'Receipt printer: ' + (s.receipt ? s.receipt.name : 'none')}>{s.receipt ? <Button small kind="light" title="Remove" onPress={() => save({ ...s, receipt: null })} /> : null}</Row>
      <Row title={'Label printer: ' + (s.label ? s.label.name : 'none')}>{s.label ? <Button small kind="light" title="Remove" onPress={() => save({ ...s, label: null })} /> : null}</Row>
      <Row title="Paper width">
        <View style={{ flexDirection: 'row', gap: 6 }}>{[[32, '58 mm'], [48, '80 mm']].map(([w, t]) => <Pressable key={w} onPress={() => save({ ...s, width: w })}><Pill text={t} tone={s.width === w ? 'ok' : 'info'} /></Pressable>)}</View>
      </Row>
      <Row title="Label language">
        <View style={{ flexDirection: 'row', gap: 6 }}>{['zpl', 'tspl'].map(l => <Pressable key={l} onPress={() => save({ ...s, labelLanguage: l })}><Pill text={LANGUAGES[l].split(' (')[0]} tone={s.labelLanguage === l ? 'ok' : 'info'} /></Pressable>)}</View>
      </Row>
      <Row title="Open the cash drawer after cash sales"><Switch value={s.drawerAfterCash} onValueChange={v => save({ ...s, drawerAfterCash: v })} /></Row>
      <Button kind="soft" title={scanning ? 'Looking for printers…' : 'Find Bluetooth printers'} busy={scanning} onPress={scan} />
      {found.map(d => (
        <View key={d.id} style={{ paddingVertical: 8, borderBottomWidth: 1, borderColor: c.stroke }}>
          <Text style={{ color: c.dark, fontWeight: '700' }}>{d.name}</Text>
          <View style={{ flexDirection: 'row', gap: 8, marginTop: 6 }}>
            <Button small kind="light" title="Use for receipts" onPress={() => save({ ...s, receipt: d })} />
            <Button small kind="light" title="Use for labels" onPress={() => save({ ...s, label: d })} />
          </View>
        </View>
      ))}
      {s.receipt ? <View style={{ flexDirection: 'row', gap: 8, marginTop: 12 }}>
        <Button small kind="soft" title="Test receipt" onPress={() => run(() => printing.testPrint(shopName), 'Test receipt sent.')} />
        <Button small kind="soft" title="Open drawer" onPress={() => run(() => printing.openDrawer(), 'Drawer signal sent.')} />
      </View> : null}
      <Muted style={{ marginTop: 10 }}>Works with Bluetooth Low Energy receipt printers (ESC/POS) and Zebra or TSC/Xprinter label printers. Brother and DYMO label printers are not supported on phones yet: print those from the desktop till.</Muted>
    </View>
  );
}

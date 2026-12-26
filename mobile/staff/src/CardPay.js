import React, { useEffect, useRef, useState } from 'react';
import { Platform, Text, View } from 'react-native';
import { StripeTerminalProvider, useStripeTerminal, requestNeededAndroidPermissions } from '@stripe/stripe-terminal-react-native';
import * as api from './api';
import { line, uuid } from './offline';
import { c, card, money } from './theme';
import { Button, H2, Muted, Notice } from './ui';

// Card readers and Tap to Pay in the phone app (19 Dec call), on the shop's own Stripe account.
// Only shown while the server says card payments are on. The phone never decides that a card was paid:
// after the reader finishes, the server asks Stripe and only then records the sale on the till.
const wait = ms => new Promise(r => setTimeout(r, ms));

function Pay({ terminal, amount, items, shopName, onPaid, onClose }) {
  const [mode, setMode] = useState(null); const [msg, setMsg] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const [readers, setReaders] = useState([]); const pending = useRef(null), taken = useRef(null); const [paid, setPaid] = useState(false);
  const t = useStripeTerminal({
    onUpdateDiscoveredReaders: rs => setReaders(rs || []),
    onDidRequestReaderDisplayMessage: m => setMsg(String(m)),
    onDidRequestReaderInput: i => setMsg('Reader: ' + (Array.isArray(i) ? i.join(' or ') : String(i))),
  });
  useEffect(() => { t.initialize().then(r => { if (r && r.error) setErr(r.error.message); }); return () => { t.disconnectReader().catch(() => {}); }; }, []);

  const permissions = async () => {
    if (Platform.OS !== 'android') return true;
    const r = await requestNeededAndroidPermissions({ accessFineLocation: { title: 'Location', message: 'Card payments need location access.', buttonPositive: 'OK' } });
    if (r && r.error) { setErr('Allow Bluetooth and location for card payments, then try again.'); return false; }
    return true;
  };
  const connectTap = async () => {
    setErr(null); setBusy(true);
    if (!(await permissions())) return setBusy(false);
    const d = await t.discoverReaders({ discoveryMethod: 'tapToPay', simulated: terminal.test_mode });
    if (d && d.error) { setBusy(false); return setErr(d.error.message); }
    setBusy(false);
  };
  const scan = async () => {
    setErr(null); setReaders([]); setBusy(true);
    if (!(await permissions())) return setBusy(false);
    const d = await t.discoverReaders({ discoveryMethod: 'bluetoothScan', timeout: 20, simulated: terminal.test_mode });
    if (d && d.error && d.error.code !== 'Canceled') setErr(d.error.message);
    setBusy(false);
  };
  const connect = async reader => {
    setErr(null); setBusy(true);
    await t.cancelDiscovering().catch(() => {});
    const params = mode === 'tap'
      ? { discoveryMethod: 'tapToPay', reader, locationId: terminal.location_id, merchantDisplayName: shopName || undefined }
      : { discoveryMethod: 'bluetoothScan', reader, locationId: terminal.location_id };
    const r = await t.connectReader(params);
    setBusy(false);
    if (r && r.error) return setErr(r.error.message);
    setMsg('Connected. Ready to take ' + money(amount) + '.');
  };
  useEffect(() => { if (mode === 'tap' && readers.length && !t.connectedReader) connect(readers[0]); }, [mode, readers]);

  // The card is charged by now. The same sale is sent again with the same id, so it is never recorded or charged twice.
  const record = async () => {
    setErr(null); setBusy(true);
    try { onPaid((await api.cardSale(taken.current)).sale_id); }
    catch (e) { setMsg(null); setErr('The card was charged, but the sale is not on the till yet: ' + e.message + ' Do not charge the card again.'); }
    setBusy(false);
  };
  const charge = async () => {
    setErr(null); setBusy(true);
    let pay;
    try {
      pay = await api.cardStart(terminal.id, amount, items.map(line)); pending.current = pay.id;
      const got = await t.retrievePaymentIntent(pay.client_secret);
      if (got.error) throw new Error(got.error.message);
      setMsg(mode === 'tap' ? 'Ask the customer to tap their card or phone on this phone.' : 'Ask the customer to tap, insert or swipe their card.');
      const col = await t.collectPaymentMethod({ paymentIntent: got.paymentIntent });
      if (col.error) throw new Error(col.error.message);
      const conf = await t.confirmPaymentIntent({ paymentIntent: col.paymentIntent });
      if (conf.error) throw new Error(conf.error.message);
      // Ask the server (which asks Stripe) until the payment is settled.
      let s = { status: 'pending' };
      for (let i = 0; i < 10 && s.status === 'pending'; i++) { s = await api.cardStatus(pay.id); if (s.status === 'pending') await wait(1500); }
      if (s.status !== 'successful') throw new Error(s.reason || 'The card payment did not go through.');
      pending.current = null;
      taken.current = { id: uuid(), payment_id: pay.id, items: items.map(line) }; setPaid(true);
      await record();
    } catch (e) {
      if (pending.current) { await api.cardCancel(pending.current).catch(() => {}); pending.current = null; }
      setErr(e.message || 'The card payment did not go through.');
    }
    setBusy(false);
  };

  if (!mode) {
    return (
      <View style={card}>
        <H2>Card payment: {money(amount)}</H2>
        <Muted style={{ marginBottom: 10 }}>{terminal.test_mode ? 'Test mode: no real cards are charged.' : 'Real cards are charged to your own Stripe account.'}</Muted>
        <Button title="Tap to Pay on this phone" onPress={() => { setMode('tap'); connectTap(); }} />
        <Button kind="soft" title="Bluetooth card reader" onPress={() => { setMode('reader'); scan(); }} />
        <Button kind="soft" title="Back" onPress={onClose} />
      </View>
    );
  }
  return (
    <View style={card}>
      <H2>Card payment: {money(amount)}</H2>
      <Notice text={msg} tone="ok" /><Notice text={err} />
      {!t.connectedReader && mode === 'reader' ? (
        <View>
          {readers.map(r => <Button key={r.serialNumber} kind="soft" title={(r.label || r.deviceType) + ' ' + r.serialNumber} onPress={() => connect(r)} />)}
          {!readers.length ? <Muted>{busy ? 'Looking for card readers…' : 'No reader found. Switch the reader on and keep it close.'}</Muted> : null}
          <Button kind="soft" title="Scan again" busy={busy} onPress={scan} />
        </View>
      ) : null}
      {paid ? <Button title="Record the sale again" busy={busy} onPress={record} /> : t.connectedReader ? <Button title={'Take ' + money(amount)} busy={busy} onPress={charge} /> : null}
      <Button kind="soft" title={paid ? 'Close, I will sort it out on the till' : 'Cancel'} onPress={async () => { await t.cancelDiscovering().catch(() => {}); onClose(); }} />
    </View>
  );
}

export default function CardPay({ amount, items, shopName, onPaid, onClose }) {
  const [terminals, setTerminals] = useState(null); const [err, setErr] = useState(null);
  useEffect(() => { api.cardSetup().then(r => setTerminals(r.terminals || []), e => setErr(e.message)); }, []);
  if (err) return <View style={card}><Notice text={err} /><Button kind="soft" title="Back" onPress={onClose} /></View>;
  if (!terminals) return <View style={card}><Muted>Loading…</Muted></View>;
  const terminal = terminals.find(x => x.location_id);
  if (!terminal) {
    return (<View style={card}><H2>Card payments are not set up</H2>
      <Muted>An owner adds a Stripe terminal with a location ID (tml_…) in the POS: Settings, Card terminals.</Muted>
      <Button kind="soft" title="Back" onPress={onClose} /></View>);
  }
  return (
    <StripeTerminalProvider tokenProvider={async () => (await api.cardToken(terminal.id)).secret} localeConfig={{ type: 'cardLanguagePreferenceIfAvailable' }}>
      <Pay terminal={terminal} amount={amount} items={items} shopName={shopName} onPaid={onPaid} onClose={onClose} />
    </StripeTerminalProvider>
  );
}

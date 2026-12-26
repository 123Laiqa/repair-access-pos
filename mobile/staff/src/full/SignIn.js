import React, { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { BRANCHES, S, act, redraw, setShop, tab, useShop } from './shop';
import { TYPES, shopName, typeOf } from './kind';
import { startPage } from './look';
import { Bad, Btn, Card, H1, Input, Li, Muted, T, c } from './kit';

export default function SignIn() {
  useShop();
  const [step, setStep] = useState(0), [email, setEmail] = useState(() => (typeOf() || TYPES[0]).mail), [pass, setPass] = useState(''), [code, setCode] = useState(''), [err, setErr] = useState(null);
  const next = () => { setErr(null); if (!step) { if (!email.includes('@')) return setErr('Type your email address.'); if (!pass) return setErr('Type your password. In this test version any word works.'); const t = TYPES.find(x => x.mail === email.trim().toLowerCase()); if (t && t !== typeOf()) { setShop(t); redraw(); } return setStep(1); } if (!/^\d{6}$/.test(code)) return setErr('The code has 6 numbers. In this test version any 6 work.'); return setStep(2); };
  return <ScrollView style={{ flex: 1, backgroundColor: c.bg }} contentContainerStyle={{ padding: 22, paddingTop: 40, width: '100%', maxWidth: 480, alignSelf: 'center' }} keyboardShouldPersistTaps="handled">
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 22 }}><View style={{ width: 38, height: 38, borderRadius: 11, backgroundColor: c.brandDark, alignItems: 'center', justifyContent: 'center' }}><T b="800" color="#fff">RA</T></View><T b="800" size={19}>Repair Access</T></View>
    {step < 2 ? <Card><H1>{step ? 'Enter your code' : 'Welcome back'}</H1><Muted style={{ marginBottom: 16 }}>{step ? 'Open your authenticator app and type the 6-digit code.' : 'Use the same email and password as the POS website.'}</Muted>
      {step ? <Input label="Code" value={code} onChangeText={setCode} inputMode="numeric" maxLength={6} onSubmitEditing={next} /> : <><Input label="Email" value={email} onChangeText={setEmail} inputMode="email" autoCapitalize="none" /><Input label="Password" value={pass} onChangeText={setPass} secureTextEntry onSubmitEditing={next} /></>}
      <Bad t={err} /><Btn t={step ? 'Sign in' : 'Continue'} on={next} />{step ? <Btn t="Back" kind="light" style={{ marginTop: 9 }} on={() => { setStep(0); setErr(null); }} /> : null}</Card>
      : <Card><H1>Where are you working?</H1><Muted style={{ marginBottom: 8 }}>{shopName()}</Muted>{BRANCHES.map((b, i) => <Li key={b} first={!i} n={b} on={act(() => { S.branch = i; S.as = 'owner'; S.signedIn = true; tab(startPage(S.layout)); redraw(); })} />)}</Card>}
    {step ? null : <Card><Muted>Sample accounts. Same app, and each shop sees its own version.</Muted>{TYPES.map((t, i) => <Li key={t.key} first={!i} n={t.n} s={t.mail} on={() => { setEmail(t.mail); setErr(null); }} />)}</Card>}
  </ScrollView>;
}

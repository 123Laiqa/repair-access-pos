import React, { useEffect, useRef, useState } from 'react';
import { Linking, Platform, ScrollView, TextInput, Vibration, View } from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { Btn, C, Ic, IconBtn, T } from './kit';
import { choose, codes, count } from './sums';

const TYPES = ['code128', 'code39', 'ean13', 'ean8', 'upc_a', 'upc_e', 'qr', 'datamatrix'];
const pale = '#b9d2cd';

// Scan many phones one after another: the camera stays open, each number is counted once, and "Paste IMEIs" does the same job by typing.
// one: stop at the first number. have: numbers already on the list behind this screen. button(n): the words on the button at the foot.
export default function Scanner({ title, button, one, any, accessories, have = [], done, shut }) {
  const [perm, ask] = useCameraPermissions(), [list, setList] = useState([]), [paste, setPaste] = useState(Platform.OS === 'web'), [text, setText] = useState(''), [say, setSay] = useState(null), [which, setWhich] = useState(null), [light, setLight] = useState(false);
  const seen = useRef([]), wait = useRef(null), last = useRef({}), live = useRef([]), stop = useRef(false);
  useEffect(() => { if (Platform.OS !== 'web' && perm && !perm.granted && perm.canAskAgain) ask(); }, [perm && perm.granted]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => () => clearTimeout(wait.current), []);

  const add = all => {
    const fresh = all.filter(x => !live.current.includes(x) && !have.includes(x)), twice = all.length - fresh.length;
    if (one) { if (all.length) { stop.current = true; done([all[0]]); } return; }
    if (fresh.length) { live.current = [...fresh.slice().reverse(), ...live.current]; setList(live.current); }
    setSay(twice ? (all.length === 1 ? all[0] + ' is already on the list.' : count(twice, 'number') + ' already on the list.') : null);
  };
  const read = () => {
    const got = choose(seen.current, { accessories, any }); seen.current = [];
    if (stop.current || !got.length) return;
    const now = Date.now(), old = x => live.current.includes(x) || have.includes(x);
    if (got.length > 1) {
      // Both IMEIs of a phone that is on the list already: nothing to ask.
      if (got.some(old)) { if (now - (last.current[got[0]] || 0) > 4000) setSay(got.find(old) + ' is already on the list.'); got.forEach(x => { last.current[x] = now; }); return; }
      stop.current = true; Vibration.vibrate(60); setWhich(got); return;
    }
    if (now - (last.current[got[0]] || 0) < 4000) return;
    last.current[got[0]] = now;
    if (!old(got[0])) Vibration.vibrate(60);
    add(got);
  };
  // What the camera sees within a third of a second belongs to the same box.
  const onCode = e => { if (stop.current || !e || !e.data) return; seen.current.push(e.data); if (!wait.current) wait.current = setTimeout(() => { wait.current = null; read(); }, 350); };
  const pick = x => { setWhich(null); stop.current = false; if (x) add([x]); };
  const type = () => { const all = codes(text); if (!all.length) return setSay('Type or paste a number first.'); add(all); setText(''); if (!one && Platform.OS !== 'web') setPaste(false); };

  const cam = Platform.OS === 'web' ? <T color={pale} style={{ padding: 20, textAlign: 'center' }}>The camera opens on the phone.</T>
    : !perm ? null : perm.granted ? <CameraView style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0 }} facing="back" enableTorch={light} barcodeScannerSettings={{ barcodeTypes: TYPES }} onBarcodeScanned={which ? undefined : onCode} />
      : <View style={{ padding: 20, gap: 12 }}><T color="#fff" style={{ textAlign: 'center' }}>The camera is off for this app. Turn it on to scan, or paste the numbers.</T><Btn t="Turn the camera on" kind="light" on={() => (perm.canAskAgain ? ask() : Linking.openSettings())} /></View>;
  return <View accessibilityViewIsModal style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, zIndex: 20, backgroundColor: '#0c1d1b' }}>
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 12, minHeight: 58 }}><IconBtn n="x" label="Close the scanner" color="#fff" bg="#1d3632" on={shut} /><T b size={17} color="#fff" accessibilityRole="header" style={{ flex: 1 }}>{title}</T>{perm && perm.granted && Platform.OS !== 'web' ? <Btn small t={light ? 'Light off' : 'Light on'} kind="light" on={() => setLight(!light)} /> : null}</View>
    <View style={{ height: 230, marginHorizontal: 14, borderRadius: 18, overflow: 'hidden', backgroundColor: '#17302c', alignItems: 'center', justifyContent: 'center' }}>{cam}
      {perm && perm.granted ? <View pointerEvents="none" style={{ width: '82%', height: 92, borderRadius: 14, borderWidth: 3, borderColor: C.yel }} /> : null}</View>
    {which ? <View style={{ margin: 14, padding: 14, borderRadius: 14, backgroundColor: '#fff' }}><T b size={16} style={{ marginBottom: 8 }}>This box has more than one number. Which one do you use?</T>{which.map(x => <Btn key={x} t={x} kind="soft" style={{ marginBottom: 8 }} on={() => pick(x)} />)}<Btn t="Scan again" kind="light" on={() => pick(null)} /></View> : null}
    {say ? <View accessibilityRole="alert" style={{ marginHorizontal: 14, marginTop: 10, borderRadius: 11, padding: 10, backgroundColor: C.warnB }}><T b="600" color={C.warn}>{say}</T></View> : null}
    {paste ? <View style={{ margin: 14, marginBottom: 0 }}><TextInput value={text} onChangeText={setText} multiline={!one} accessibilityLabel="Paste IMEIs" placeholder={one ? 'Type the number' : 'Paste IMEIs, one on each line'} placeholderTextColor="#647d79" autoCorrect={false} autoCapitalize="characters" style={{ backgroundColor: '#fff', borderRadius: 12, padding: 12, fontSize: 16, minHeight: one ? 48 : 84, textAlignVertical: 'top', color: C.ink }} /><Btn t={one ? 'Use this number' : 'Put them on the list'} kind="soft" style={{ marginTop: 8 }} on={type} /></View>
      : <Btn t={one ? 'Type it instead' : 'Paste IMEIs'} icon="edit" kind="light" style={{ margin: 14, marginBottom: 0 }} on={() => setPaste(true)} />}
    {one ? <View style={{ flex: 1 }} /> : <><View style={{ flexDirection: 'row', alignItems: 'baseline', gap: 8, paddingHorizontal: 16, paddingTop: 12 }}><T b size={26} color="#fff" accessibilityLabel={count(list.length, 'phone') + ' scanned'}>{list.length}</T><T color={pale}>scanned</T></View>
      <ScrollView style={{ flex: 1 }} contentContainerStyle={{ paddingHorizontal: 14, paddingBottom: 14 }} keyboardShouldPersistTaps="handled">{list.map(x => <View key={x} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, borderTopWidth: 1, borderColor: '#24423d', minHeight: 50 }}><Ic n="tick" size={18} color="#6fd3a0" w={2.6} /><T color="#fff" style={{ flex: 1 }}>{x}</T><IconBtn n="bin" label={'Take off ' + x} color={pale} bg="transparent" size={20} on={() => { live.current = live.current.filter(y => y !== x); setList(live.current); }} /></View>)}</ScrollView>
      <View style={{ padding: 14 }}><Btn t={button ? button(list.length) : 'Add ' + count(list.length, 'phone')} off={!list.length} on={() => done(live.current.slice().reverse())} /></View></>}
  </View>;
}

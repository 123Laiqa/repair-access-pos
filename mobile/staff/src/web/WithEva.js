import React, { useCallback, useEffect, useRef, useState } from 'react';
import { AppState, Pressable, View } from 'react-native';
import * as api from '../api';
import PosPage from './PosPage';
import { Icon, Row, T, c } from '../full/kit';

// Classic view or AI view, at the top of the app. AI view is the POS's own chat with Eva: call her, hold to talk, or type.
// Leaving it, or leaving the app, hangs up: she never listens behind another screen.
const HANG_UP = "document.querySelectorAll('.rc-end').forEach(function(b){b.offsetParent&&b.click()})";

export function EvaButton({ on }) {
  return <Pressable accessibilityRole="button" accessibilityLabel="Eva" onPress={on} style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 6, minHeight: 44, paddingHorizontal: 13, borderRadius: 13, backgroundColor: '#122640', opacity: pressed ? 0.8 : 1 })}><Icon name="mic" size={18} color="#ffc833" /><T b="800" size={14.5} color="#fff">Eva</T></Pressable>;
}

export default function WithEva({ setup, onError, corner, children }) {
  const has = !!(setup.app && setup.app.eva), [ai, setAi] = useState(null), page = useRef(null);
  useEffect(() => { let on = true; api.view().then(v => { if (on) setAi(has && (v ? v === 'ai' : !!setup.app.ai)); }); return () => { on = false; }; }, [has]); // eslint-disable-line
  const choose = useCallback(yes => { api.view(yes ? 'ai' : 'classic'); if (yes) return setAi(true); if (page.current && page.current.run) page.current.run(HANG_UP); setTimeout(() => setAi(false), 250); return true; }, []);
  useEffect(() => { const s = AppState.addEventListener('change', x => { if (x === 'background' && page.current && page.current.run) page.current.run(HANG_UP); }); return () => s.remove(); }, []);
  if (!has) return children(null);
  if (ai === null) return null;
  return <View style={{ flex: 1 }}>
    {corner && !ai ? null : <View accessibilityRole="tablist" style={{ flexDirection: 'row', margin: 8, marginBottom: 6, backgroundColor: '#dfe8f3', borderRadius: 99, padding: 3 }}>
      {[[false, 'Classic view', 'grid'], [true, 'AI view', 'mic']].map(([v, t, icon]) => <Pressable key={t} accessibilityRole="tab" accessibilityState={{ selected: ai === v }} aria-selected={ai === v} onPress={() => choose(v)}
        style={{ flex: 1, minHeight: 40, borderRadius: 99, alignItems: 'center', justifyContent: 'center', backgroundColor: ai === v ? (v ? '#122640' : '#fff') : 'transparent' }}><Row style={{ gap: 7 }}><Icon name={icon} size={17} color={ai === v ? (v ? '#ffc833' : '#122640') : '#4d6278'} /><T b="800" size={14} color={ai === v && v ? '#fff' : ai === v ? '#122640' : '#4d6278'}>{t}</T></Row></Pressable>)}
    </View>}
    {ai && setup.app.look ? <View style={{ backgroundColor: c.sky, paddingHorizontal: 14, paddingVertical: 6 }}><T b="600" size={13} color={c.deep}>Look only: Eva can show you things, and nothing is saved.</T></View> : null}
    {ai ? <View style={{ flex: 1 }}><PosPage ref={page} to="/pos/agent" onBack={() => choose(false)} onPath={p => { if (p === '/pos') choose(false); }} onError={onError} /></View> : <View style={{ flex: 1 }}>{children(() => choose(true))}</View>}
  </View>;
}

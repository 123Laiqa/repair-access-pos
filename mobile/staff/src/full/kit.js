import React, { useRef, useState } from 'react';
import { Pressable, ScrollView, Text, TextInput, View } from 'react-native';
import { card as baseCard, money } from '../theme';
import { c, view } from './colours';
import { Icon } from './icons';

// The building blocks of every screen.
export { money, Icon };
export { c };
const TONE = { o: ['#e4f7ed', '#1d7345'], w: ['#fff4df', '#7d5a0e'], b: ['#ffe9e9', '#ac3030'] }, tint = t => TONE[t] || ['#e9eff6', '#3f566e'];

export const T = ({ b, size = 14, color = c.dark, style, children, ...p }) => <Text {...p} style={[{ fontSize: size, lineHeight: Math.round(size * 1.36), color, fontWeight: b ? (b === true ? '700' : b) : '400' }, style]}>{children}</Text>;
export const H1 = ({ children, style }) => <T b="800" size={25} accessibilityRole="header" style={[{ letterSpacing: -0.5 }, style]}>{children}</T>;
export const H2 = ({ children, style }) => <T b="800" size={17} accessibilityRole="header" style={[{ marginBottom: 8 }, style]}>{children}</T>;
export const Muted = ({ children, style }) => <T size={13} color={c.muted} style={style}>{children}</T>;
export const Card = ({ children, style }) => <View style={[baseCard, { padding: 15, marginBottom: 13 }, style]}>{children}</View>;
export const Row = ({ children, style }) => <View style={[{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10 }, style]}>{children}</View>;
export const Grow = ({ children, style }) => <View style={[{ flex: 1, minWidth: 0 }, style]}>{children}</View>;

const btnLook = k => (k === 'main' ? [c.accent, c.accentInk, c.accent] : k === 'soft' ? [c.sky, c.deep, c.softLine] : LOOK[k]);
const LOOK = { light: ['#fff', c.ink, c.stroke], danger: ['#fff2f2', c.bad, '#f9c6c6'] };
export function Btn({ t, on, kind = 'main', small, icon, off, style }) {
  const [bg, fg, bd] = btnLook(kind);
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ disabled: !!off }} disabled={!!off} onPress={on}
      style={({ pressed }) => [{ backgroundColor: bg, borderColor: bd, borderWidth: 1, borderRadius: 12, minHeight: small ? 44 : 48, paddingHorizontal: 14, paddingVertical: 8, flexDirection: 'row', gap: 8, alignItems: 'center', justifyContent: 'center', opacity: off ? 0.5 : pressed ? 0.8 : 1 }, style]}>
      {icon ? <Icon name={icon} size={20} color={fg} /> : null}
      <T b size={small ? 13.5 : 15} color={fg} style={{ textAlign: 'center', flexShrink: 1 }}>{t}</T>
    </Pressable>
  );
}
// Buttons side by side, wrapping when there is no room.
export const Btns = ({ children, style }) => <View style={[{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 13 }, style]}>{React.Children.toArray(children).map((x, i) => <View key={i} style={{ flexGrow: 1, flexBasis: x.props.small ? 'auto' : 140 }}>{x}</View>)}</View>;
export const Stack = ({ children, style }) => <View style={[{ gap: 9 }, style]}>{children}</View>;

export const Pill = ({ t, tone = 'i' }) => t ? <View style={{ backgroundColor: tint(tone)[0], borderRadius: 99, paddingHorizontal: 10, paddingVertical: 4, maxWidth: 150, flexShrink: 0, alignSelf: 'center' }}><T b="800" size={12} color={tint(tone)[1]} style={{ textAlign: 'center' }}>{t}</T></View> : null;

const rowStyle = first => ({ flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 48, paddingVertical: 10, borderTopWidth: first ? 0 : 1, borderColor: c.line });
export const Li = ({ n, s, right, on, first, chev = true }) => (
  <Pressable accessibilityRole="button" onPress={on} style={({ pressed }) => [rowStyle(first), pressed && { opacity: 0.6 }]}>
    <Grow><T b>{n}</T>{s ? <Muted>{s}</Muted> : null}</Grow>{right}{chev ? <T size={20} color="#8fa2b6">›</T> : null}
  </Pressable>
);
export const Line = ({ first, children }) => <View style={rowStyle(first)}>{children}</View>;
export const Toggle = ({ n, s, v, on, first }) => (
  <Pressable accessibilityRole="switch" accessibilityLabel={n} accessibilityState={{ checked: !!v }} aria-checked={!!v} onPress={on} style={rowStyle(first)}>
    <Grow><T b>{n}</T>{s ? <Muted>{s}</Muted> : null}</Grow>
    <View style={{ width: 50, height: 30, borderRadius: 15, backgroundColor: v ? '#22935a' : '#c3cfdb', padding: 3, alignItems: v ? 'flex-end' : 'flex-start' }}><View style={{ width: 24, height: 24, borderRadius: 12, backgroundColor: '#fff' }} /></View>
  </Pressable>
);
export const Pick = ({ n, s, on, picked, onPick, first }) => (
  <Pressable accessibilityRole="radio" accessibilityState={{ checked: !!picked }} aria-checked={!!picked} onPress={onPick} style={rowStyle(first)}>
    <Grow><T b>{n}</T>{s ? <Muted>{s}</Muted> : null}</Grow>{on}
    <View style={{ width: 24, height: 24, borderRadius: 12, borderWidth: picked ? 7 : 2, borderColor: picked ? c.brandDark : '#a9b8c8', backgroundColor: '#fff' }} />
  </Pressable>
);
export const IconBtn = ({ icon, label, on, dot, text, off, bg = c.bg }) => (
  <Pressable disabled={!!off} accessibilityRole="button" accessibilityLabel={label} onPress={on} style={({ pressed }) => ({ width: 44, height: 44, borderRadius: 13, alignItems: 'center', justifyContent: 'center', backgroundColor: bg, opacity: off ? 0.4 : pressed ? 0.7 : 1 })}>
    {text ? <T b size={20}>{text}</T> : <Icon name={icon} />}
    {dot ? <View style={{ position: 'absolute', right: 9, top: 9, width: 9, height: 9, borderRadius: 5, backgroundColor: '#e5484d', borderWidth: 1.5, borderColor: '#fff' }} /> : null}
  </Pressable>
);

export const Good = ({ t }) => t ? <View accessibilityRole="alert" style={{ borderWidth: 1, borderColor: '#9fd9b5', backgroundColor: '#e9f8ef', borderRadius: 12, padding: 12, marginBottom: 12 }}><T b="600" color="#1d6b40">{t}</T></View> : null;
export const Bad = ({ t }) => t ? <View accessibilityRole="alert" style={{ borderWidth: 1, borderColor: '#f3b3b3', backgroundColor: '#fff0f0', borderRadius: 12, padding: 12, marginBottom: 12 }}><T b="600" color="#9b2c2c">{t}</T></View> : null;
export const Strip = ({ sell, t }) => <View style={{ borderWidth: 1, borderColor: sell ? '#d5c5fb' : c.softLine, backgroundColor: sell ? '#efe8ff' : c.sky, borderRadius: 12, paddingVertical: 9, paddingHorizontal: 12, marginBottom: 12 }}><T b="600" size={13.5} color={sell ? '#4b2fa0' : c.deep}>{t}</T></View>;
export const Steps = ({ n, of }) => <View accessibilityLabel={`Step ${n + 1} of ${of}`} style={{ flexDirection: 'row', gap: 6, marginBottom: 14 }}>{Array.from({ length: of }, (_, i) => <View key={i} style={{ flex: 1, height: 5, borderRadius: 3, backgroundColor: i <= n ? c.brand : '#d8e4f1' }} />)}</View>;

export function Chips({ list, on, pick }) {
  const row = useRef(null), show = e => { const x = e.nativeEvent.layout.x; if (row.current && x > 200) row.current.scrollTo({ x: x - 60, animated: false }); };
  return (
    <ScrollView ref={row} horizontal showsHorizontalScrollIndicator={false} style={{ marginHorizontal: view.land ? 0 : -16, marginBottom: 12, flexGrow: 0 }} contentContainerStyle={{ gap: 8, paddingHorizontal: view.land ? 0 : 16 }}>
      {list.map(x => <Pressable key={x} onLayout={x === on ? show : undefined} accessibilityRole="button" accessibilityState={{ selected: x === on }} aria-pressed={x === on} onPress={() => pick(x)} style={{ minHeight: 44, justifyContent: 'center', paddingHorizontal: 15, borderRadius: 99, borderWidth: 1, borderColor: x === on ? c.softLine : c.stroke, backgroundColor: x === on ? c.sky : '#fff' }}><T b color={x === on ? c.deep : '#54697f'}>{x}</T></Pressable>)}
    </ScrollView>
  );
}
export const Seg = ({ list, on, pick }) => (
  <View accessibilityRole="tablist" style={{ flexDirection: 'row', backgroundColor: '#e3ebf5', borderRadius: 99, padding: 4, marginBottom: 12 }}>
    {list.map(([k, t]) => <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: k === on }} aria-selected={k === on} onPress={() => pick(k)} style={{ flexGrow: 1, minHeight: 40, paddingHorizontal: 4, alignItems: 'center', justifyContent: 'center', borderRadius: 99, backgroundColor: k === on ? '#fff' : 'transparent' }}><T b size={13.5} color={k === on ? c.dark : '#54697f'}>{t}</T></Pressable>)}
  </View>
);

export const input = { borderWidth: 1, borderColor: '#c3d5e6', borderRadius: 11, paddingHorizontal: 12, paddingVertical: 11, minHeight: 46, fontSize: 16, color: c.dark, backgroundColor: '#fff', width: '100%' };
export const Lab = ({ children }) => <T b size={12.5} color="#476078" style={{ marginBottom: 5 }}>{children}</T>;
export function Input({ label, long, number, style, secureTextEntry, ...p }) {
  const [shown, setShown] = useState(false); // a password box gets an eye
  const box = <TextInput autoCorrect={false} placeholderTextColor="#74869a" accessibilityLabel={label || p.placeholder} multiline={!!long} inputMode={number ? 'decimal' : undefined} {...(secureTextEntry ? { autoCapitalize: 'none', spellCheck: false } : null)} {...p} secureTextEntry={!!secureTextEntry && !shown} style={[input, long && { minHeight: 74, textAlignVertical: 'top' }, secureTextEntry && { paddingRight: 50 }]} />;
  return <View style={[{ marginBottom: 12 }, style]}>{label ? <Lab>{label}</Lab> : null}
    {secureTextEntry ? <View>{box}<Pressable accessibilityRole="button" accessibilityLabel={shown ? 'Hide password' : 'Show password'} onPress={() => setShown(!shown)} style={{ position: 'absolute', right: 0, top: 0, bottom: 0, width: 48, alignItems: 'center', justifyContent: 'center' }}><Icon name={shown ? 'eyeOff' : 'eye'} color={c.muted} /></Pressable></View> : box}
  </View>;
}
export function Choice({ label, list, value, pick }) {
  const [open, setOpen] = useState(false);
  return (
    <View style={{ marginBottom: 12 }}>{label ? <Lab>{label}</Lab> : null}
      <Pressable accessibilityRole="button" accessibilityLabel={`${label || ''}: ${value}`} accessibilityState={{ expanded: open }} aria-expanded={open} onPress={() => setOpen(!open)} style={[input, { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }, open && { borderColor: c.brand }]}><T size={16} style={{ flexShrink: 1 }}>{value}</T><T size={13} color={c.muted}>{open ? '▲' : '▼'}</T></Pressable>
      {open ? <View accessibilityRole="radiogroup" style={{ borderWidth: 1, borderColor: '#c3d5e6', borderRadius: 11, marginTop: 4, paddingHorizontal: 12, backgroundColor: '#fff' }}>{list.map((o, i) => <Pick key={o} first={!i} n={o} picked={o === value} onPick={() => { pick(o); setOpen(false); }} />)}</View> : null}
    </View>
  );
}
// Fields: { l: label, v: value } where the value starts with # for a number, * for long text, or is a^b^c for a choice.
const start = f => (f.v.includes('^') ? f.v.split('^')[0] : f.v.replace(/^[#*]/, ''));
export function Form({ fields, button, send, cancel }) {
  const [v, setV] = useState(() => fields.map(start)); const [err, setErr] = useState(null);
  const set = i => x => { setErr(null); setV(o => o.map((y, j) => (j === i ? x : y))); };
  const done = () => {
    const empty = fields.findIndex((f, i) => !f.may && !v[i].trim() && f.v.replace(/^[#*]/, '') !== '');
    const first = !v[0].trim() && !fields[0].may ? 0 : empty;
    if (first >= 0) return setErr(`Fill in "${fields[first].l}" first.`);
    const n = fields.findIndex((f, i) => f.v[0] === '#' && v[i].trim() && !/^\d+(\.\d+)?$/.test(v[i].trim()));
    if (n >= 0) return setErr(`"${fields[n].l}" needs a number.`);
    return send(v);
  };
  return (
    <View>
      {fields.map((f, i) => f.v.includes('^') ? <Choice key={i} label={f.l} list={f.v.split('^').filter(Boolean)} value={v[i]} pick={set(i)} /> : <Input key={i} label={f.l} value={v[i]} onChangeText={set(i)} number={f.v[0] === '#'} long={f.v[0] === '*'} />)}
      <Bad t={err} /><Btn t={button} on={done} />{cancel ? <Btn t="Cancel" kind="light" style={{ marginTop: 9 }} on={cancel} /> : null}
    </View>
  );
}
export const Search = ({ value, set, ph, scan, id }) => (
  <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12 }}>
    <Grow><TextInput nativeID={id} value={value} onChangeText={set} placeholder={ph} accessibilityLabel={ph} placeholderTextColor="#74869a" autoCorrect={false} autoCapitalize="none" style={input} /></Grow>
    {scan ? <IconBtn icon="cam" label="Scan a barcode" bg={c.sky} on={scan} /> : null}
  </View>
);

export const Stat = ({ l, v, h, on }) => <Pressable accessibilityRole={on ? 'button' : undefined} onPress={on} disabled={!on} style={({ pressed }) => [baseCard, { flexGrow: 1, flexBasis: 140, marginBottom: 0, paddingHorizontal: 14, paddingVertical: 13, opacity: pressed ? 0.7 : 1 }]}><T b size={12.5} color="#566a80">{l}</T><T b="800" size={23} style={{ letterSpacing: -0.4 }}>{v}</T>{h ? <Muted>{h}</Muted> : null}</Pressable>;
export const Stats = ({ children }) => <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginBottom: 13 }}>{children}</View>;
export const Fact = ({ l, v }) => <Row style={{ paddingVertical: 7, alignItems: 'flex-start' }}><Muted style={{ flexShrink: 1 }}>{l}</Muted><T b style={{ textAlign: 'right', flexShrink: 1, maxWidth: '68%' }}>{v}</T></Row>;
export const Bar = ({ l, s, p }) => <View style={{ marginBottom: 11 }}><Row><T b>{l}</T><Muted>{s}</Muted></Row><View style={{ height: 12, borderRadius: 7, backgroundColor: '#e3ebf4', marginTop: 5, overflow: 'hidden' }}><View style={{ height: 12, borderRadius: 7, width: p + '%', backgroundColor: c.brand }} /></View></View>;
export const Tiles = ({ list }) => (
  <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -5, marginBottom: 8 }}>
    {list.map(x => <View key={x.t} style={{ width: view.land ? '20%' : '33.333%', padding: 5 }}><Pressable accessibilityRole="button" onPress={x.on} style={({ pressed }) => [baseCard, { flex: 1, marginBottom: 0, paddingHorizontal: 6, paddingVertical: 13, alignItems: 'center', gap: 7, opacity: pressed ? 0.7 : 1 }]}><Icon name={x.icon} size={25} color={c.brandDark} /><T b size={13} style={{ textAlign: 'center' }}>{x.t}</T>{x.s ? <T size={12} color={c.muted}>{x.s}</T> : null}</Pressable></View>)}
  </View>
);

// Upright: one column. Sideways: two columns, with anything marked full across both.
export const Full = ({ children }) => children;
export function Cols({ children }) {
  const kids = React.Children.toArray(children);
  if (!view.land) return <>{kids}</>;
  const out = []; let pair = [[], []], n = 0;
  const flush = () => { if (n) out.push(<View key={'p' + out.length} style={{ flexDirection: 'row', gap: 14, alignItems: 'flex-start' }}><Grow>{pair[0]}</Grow><Grow>{pair[1]}</Grow></View>); pair = [[], []]; n = 0; };
  kids.forEach(k => { if (k.type === Full || k.props.full) { flush(); out.push(k); } else pair[n++ % 2].push(k); });
  flush();
  return <>{out}</>;
}

// A table whose first column stays put while the rest slides.
const isNum = v => /^[-+]?£?[\d,.]+%?( h)?$/.test(String(v || ''));
export function Table({ cols, rows, cell, height = 46 }) {
  const wide = (i, min) => Math.max(min, Math.min(230, 7.7 * Math.max(cols[i].length, ...rows.map(r => String(r[i] ?? '').length)) + 22));
  const sum = r => String(r[0])[0] === '=';
  const first = Math.min(view.land ? 230 : 145, wide(0, 90));
  const box = r => ({ height, justifyContent: 'center', borderTopWidth: sum(r) ? 2 : 1, borderColor: sum(r) ? c.stroke : c.line });
  return (
    <View style={{ flexDirection: 'row' }}>
      <View style={{ width: first, paddingRight: 8 }}><View style={{ height: 36, justifyContent: 'center' }}><T b size={12.5} color="#54697f">{cols[0]}</T></View>{rows.map((r, i) => <View key={i} style={box(r)}><T b={sum(r) ? '800' : true} size={13.5} numberOfLines={2}>{String(r[0]).replace(/^=/, '')}</T></View>)}</View>
      <ScrollView horizontal style={{ flex: 1 }} contentContainerStyle={{ minWidth: '100%' }}>
        {cols.slice(1).map((h, j) => { const i = j + 1, right = !cell && rows.some(r => isNum(r[i])); return (
          <View key={i} style={[{ flexGrow: 1 }, cell ? { width: wide(i, 92) } : { minWidth: wide(i, 64) }]}><View style={{ height: 36, justifyContent: 'center', paddingHorizontal: 8 }}><T b size={12.5} color="#54697f" numberOfLines={1} style={{ textAlign: right ? 'right' : 'left' }}>{h}</T></View>
            {rows.map((r, n) => <View key={n} style={[box(r), { paddingHorizontal: cell ? 4 : 8 }]}>{cell ? cell(n, i, r[i]) : <T size={13.5} b={sum(r) ? '800' : false} numberOfLines={1} style={{ textAlign: right ? 'right' : 'left' }}>{r[i]}</T>}</View>)}</View>); })}
      </ScrollView>
    </View>
  );
}
export const TurnHint = ({ cols }) => (cols > 4 && !view.land ? <Muted style={{ marginBottom: 8 }}>Slide the table across, or turn the phone sideways to see more.</Muted> : null);

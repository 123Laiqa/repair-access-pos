import React, { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, TextInput, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { T as Text } from '../full/kit';
import { addDays, day, month, say, today, weeks } from './sums';

// The building blocks of the phone trader's screens, from the approved design (30 Dec 2026). Colours and icons are our own.
export const C = { ink: '#10302d', mut: '#54706b', line: '#d8e5e2', edge: '#bcd0cc', bg: '#eff5f4', acc: '#0b6b5f', soft: '#dcf1ec', w: '#ffffff', eva: '#122640', yel: '#ffc833', ok: '#1d7345', okB: '#e2f6ea', warn: '#7d5a0e', warnB: '#fff2d9', bad: '#a92c2c', badB: '#ffe8e8', blue: '#1c5fa8', blueB: '#e6f0fb' };
const ICON = { home: 'M3 11l9-8 9 8v10h-6v-6H9v6H3z', box: 'M3 7.5l9-4.5 9 4.5v9L12 21l-9-4.5zM3 7.5l9 4.5 9-4.5M12 12v9', cart: 'M3 4h2l2 11h11l2-8H6M9 20h.01M17 20h.01', user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6', menu: 'M4 6h16M4 12h16M4 18h16', back: 'M15 5l-7 7 7 7', find: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4', bell: 'M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4', mic: 'M12 15a3 3 0 0 0 3-3V6a3 3 0 0 0-6 0v6a3 3 0 0 0 3 3zM6 12a6 6 0 0 0 12 0M12 18v3', ret: 'M9 7L4 12l5 5M4 12h11a5 5 0 0 1 0 10h-2', swap: 'M4 8h15l-4-4M20 16H5l4 4', tool: 'M14 6a4 4 0 0 0 5 5l-9 9a2 2 0 0 1-3-3l9-9M14 6l3-3', tag: 'M3 12V4h8l10 10-8 8zM8 8.5h.01', low: 'M12 4l9 16H3zM12 10v5M12 17.5h.01', pin: 'M12 21s7-6 7-12a7 7 0 0 0-14 0c0 6 7 12 7 12zM12 11.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', grid: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z', truck: 'M2 6h12v11H2zM14 10h5l3 3v4h-8M6 20h.01M18 20h.01', move: 'M4 12h16M15 7l5 5-5 5M4 5v14', team: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM2 20c0-4 3-6 7-6s7 2 7 6M16 4.5a3.5 3.5 0 0 1 0 6.5M18 14c3 .6 4 3 4 6', gear: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2', x: 'M6 6l12 12M18 6L6 18', plus: 'M12 5v14M5 12h14', scan: 'M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4M4 12h16', tick: 'M5 12.5l4.5 4.5L19 7.5', chat: 'M4 5h16v11H10l-5 4v-4H4z', sheet: 'M5 3h14v18H5zM5 9h14M5 15h14M11 9v12', edit: 'M4 20h4L19 9l-4-4L4 16z', bin: 'M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14', down: 'M5 9l7 7 7-7', coin: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM15 8.5a3 3 0 0 0-5.5 1.5V16H15M8.5 12.5H13' };
export const Ic = ({ n, size = 22, color = C.ink, w = 1.9 }) => <Svg width={size} height={size} viewBox="0 0 24 24" fill="none"><Path d={ICON[n] || ICON.grid} stroke={color} strokeWidth={w} strokeLinecap="round" strokeLinejoin="round" /></Svg>;

export const T = ({ color = C.ink, ...p }) => <Text color={color} {...p} />;
export const Mut = ({ style, ...p }) => <T size={13} color={C.mut} style={style} {...p} />;
export const H2 = ({ children, right, style }) => <View style={[{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10, marginBottom: 8 }, style]}><T b size={17} accessibilityRole="header" style={{ flexShrink: 1 }}>{children}</T>{right}</View>;
export const Card = ({ children, style, list }) => <View style={[{ backgroundColor: C.w, borderWidth: 1, borderColor: C.line, borderRadius: 16, padding: 14, marginBottom: 12 }, list && { paddingVertical: 3 }, style]}>{children}</View>;
export const Grow = ({ children, style }) => <View style={[{ flex: 1, minWidth: 0 }, style]}>{children}</View>;
export const Two = ({ children, style }) => <View style={[{ flexDirection: 'row', gap: 10, alignItems: 'flex-start' }, style]}>{React.Children.toArray(children).map((x, i) => <Grow key={i}>{x}</Grow>)}</View>;
const TONE = { o: [C.okB, C.ok], w: [C.warnB, C.warn], b: [C.badB, C.bad], i: [C.blueB, C.blue], n: ['#e8eeed', '#3f5c57'] };
export const Pill = ({ t, tone = 'n' }) => (t ? <View style={{ backgroundColor: TONE[tone][0], borderRadius: 99, paddingHorizontal: 10, paddingVertical: 4, alignSelf: 'center', maxWidth: 140 }}><T b size={12} color={TONE[tone][1]} style={{ textAlign: 'center' }}>{t}</T></View> : null);
export const Note = ({ t, tone = 'o' }) => (t ? <View accessibilityRole="alert" style={{ backgroundColor: TONE[tone][0], borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, marginBottom: 12 }}><T b="600" color={TONE[tone][1]}>{t}</T></View> : null);

const KIND = { main: [C.acc, C.w, C.acc], soft: [C.soft, C.acc, '#b9ded6'], light: [C.w, C.ink, C.edge], bad: ['#fff3f3', C.bad, '#f2c3c3'] };
export function Btn({ t, on, kind = 'main', icon, small, off, busy, style }) {
  const [bg, fg, bd] = KIND[kind];
  return <Pressable accessibilityRole="button" accessibilityLabel={t} accessibilityState={{ disabled: !!(off || busy) }} disabled={!!(off || busy)} onPress={on} style={({ pressed }) => [{ backgroundColor: bg, borderWidth: 1, borderColor: bd, borderRadius: 12, minHeight: small ? 44 : 50, paddingHorizontal: 13, paddingVertical: 8, flexDirection: 'row', gap: 8, alignItems: 'center', justifyContent: 'center', opacity: off ? 0.45 : pressed || busy ? 0.75 : 1 }, style]}>
    {busy ? <ActivityIndicator color={fg} /> : icon ? <Ic n={icon} size={20} color={fg} /> : null}<T b size={small ? 14 : 15.5} color={fg} style={{ textAlign: 'center', flexShrink: 1 }}>{t}</T></Pressable>;
}
export const IconBtn = ({ n, label, on, color = C.ink, bg = C.bg, size = 22, dot }) => <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={on} style={({ pressed }) => ({ width: 44, height: 44, borderRadius: 13, backgroundColor: bg, alignItems: 'center', justifyContent: 'center', opacity: pressed ? 0.7 : 1 })}><Ic n={n} size={size} color={color} />{dot ? <View style={{ position: 'absolute', right: 9, top: 9, width: 9, height: 9, borderRadius: 5, backgroundColor: '#d64545', borderWidth: 1.5, borderColor: '#fff' }} /> : null}</Pressable>;
// One line of a list: a name, small print under it, and something on the right.
export function Row({ n, s, right, on, first, chev = true, tone }) {
  const inside = <><Grow><T b="600" size={14.5} color={tone === 'b' ? C.bad : C.ink}>{n}</T>{s ? <Mut color={tone === 'b' ? C.bad : C.mut}>{s}</Mut> : null}</Grow>{right || null}{on && chev ? <T size={21} color="#7f9b96">›</T> : null}</>;
  const look = { flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 52, paddingVertical: 9, borderTopWidth: first ? 0 : 1, borderColor: C.line };
  return on ? <Pressable accessibilityRole="button" accessibilityLabel={s ? n + ', ' + s : n} onPress={on} style={({ pressed }) => [look, pressed && { opacity: 0.6 }]}>{inside}</Pressable> : <View style={look}>{inside}</View>;
}
export const Side = ({ t, s, tone }) => <View style={{ alignItems: 'flex-end' }}><T b size={15} color={tone === 'b' ? C.bad : tone === 'o' ? C.ok : C.ink}>{t}</T>{s ? <Mut size={12.5}>{s}</Mut> : null}</View>;
export const Fact = ({ l, v, first }) => <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12, paddingVertical: 8, borderTopWidth: first ? 0 : 1, borderColor: C.line }}><T color={C.mut} style={{ flexShrink: 1 }}>{l}</T><T b="600" style={{ textAlign: 'right', flexShrink: 1, maxWidth: '66%' }}>{v}</T></View>;
export const Stat = ({ l, v, h, on, tone }) => <Pressable accessibilityRole={on ? 'button' : undefined} accessibilityLabel={`${l} ${v}`} disabled={!on} onPress={on} style={{ flex: 1, backgroundColor: C.w, borderWidth: 1, borderColor: C.line, borderRadius: 14, paddingHorizontal: 13, paddingVertical: 11 }}><T b="500" size={13} color={C.mut}>{l}</T><T b size={22} color={tone || C.ink}>{v}</T>{h ? <Mut>{h}</Mut> : null}</Pressable>;
export const Chips = ({ list, on, pick, style }) => <View accessibilityRole="radiogroup" style={[{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 12 }, style]}>{list.map(x => { const [k, t] = Array.isArray(x) ? x : [x, x], y = k === on; return <Pressable key={k} accessibilityRole="radio" accessibilityState={{ checked: y }} aria-checked={y} onPress={() => pick(k)} style={{ minHeight: 44, justifyContent: 'center', paddingHorizontal: 14, borderRadius: 99, borderWidth: 1, borderColor: y ? C.acc : '#c4d6d2', backgroundColor: y ? C.acc : C.w }}><T b="600" color={y ? C.w : '#33514c'}>{t}</T></Pressable>; })}</View>;
export const Seg = ({ list, on, pick }) => <View accessibilityRole="tablist" style={{ flexDirection: 'row', backgroundColor: '#dbe7e4', borderRadius: 13, padding: 4, gap: 2, marginBottom: 12 }}>{list.map(([k, t]) => <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: k === on }} aria-selected={k === on} onPress={() => pick(k)} style={{ flex: 1, minHeight: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: k === on ? C.w : 'transparent' }}><T b size={13.5} color={k === on ? C.ink : '#3f5c57'} style={{ textAlign: 'center' }}>{t}</T></Pressable>)}</View>;
export const Tick = ({ v, on, n, s }) => <Pressable accessibilityRole="checkbox" accessibilityLabel={n} accessibilityState={{ checked: !!v }} aria-checked={!!v} onPress={on} style={{ flexDirection: 'row', alignItems: 'center', gap: 11, minHeight: 48, paddingVertical: 9 }}><View style={{ width: 26, height: 26, borderRadius: 8, borderWidth: 2, borderColor: v ? C.acc : '#9db5b0', backgroundColor: v ? C.acc : C.w, alignItems: 'center', justifyContent: 'center' }}>{v ? <Ic n="tick" size={18} color={C.w} w={3} /> : null}</View><Grow><T b="600" size={14.5}>{n}</T>{s ? <Mut>{s}</Mut> : null}</Grow></Pressable>;

const box = { borderWidth: 1, borderColor: C.edge, borderRadius: 11, backgroundColor: C.w, minHeight: 46, paddingHorizontal: 12, fontSize: 16, color: C.ink };
export const Lab = ({ children }) => (children ? <T b="600" size={12.5} color="#3f5c57" style={{ marginBottom: 5 }}>{children}</T> : null);
export const Input = ({ label, value, set, num, long, style, box: more, ...p }) => <View style={[{ marginBottom: 11 }, style]}><Lab>{label}</Lab><TextInput value={String(value ?? '')} onChangeText={set} accessibilityLabel={label || p.placeholder} inputMode={num === 'whole' ? 'numeric' : num ? 'decimal' : undefined} multiline={!!long} autoCorrect={false} placeholderTextColor="#647d79" {...p} style={[box, long && { minHeight: 90, paddingVertical: 10, textAlignVertical: 'top' }, more]} /></View>;
export const Pick = ({ label, value, on }) => <View style={{ marginBottom: 11 }}><Lab>{label}</Lab><Pressable accessibilityRole="button" accessibilityLabel={`${label}: ${value}`} onPress={on} style={[box, { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 6 }]}><T size={15.5} b="500" numberOfLines={1} style={{ flexShrink: 1 }}>{value}</T><Ic n="down" size={15} color={C.mut} w={2.4} /></Pressable></View>;

export const Go = createContext(null);
export const useGo = () => useContext(Go);
export const SheetHead = ({ t, s }) => { const go = useGo(); return <View style={{ flexDirection: 'row', alignItems: 'flex-start', gap: 10, marginBottom: 12 }}><Grow><T b size={20} accessibilityRole="header">{t}</T>{s ? <Mut style={{ marginTop: 2 }}>{s}</Mut> : null}</Grow><IconBtn n="x" label="Close" size={20} on={go.shut} /></View>; };
// Choosing one from a list. list is [value, name, small print]; a long one gets a search box.
function ChooseSheet({ t, list, on, pick, extra }) {
  const go = useGo(), [q, setQ] = useState(''), w = q.trim().toLowerCase(), got = w ? list.filter(x => (x[1] + ' ' + (x[2] || '')).toLowerCase().includes(w)) : list;
  return <View><SheetHead t={t} />{list.length > 8 ? <Input label="" value={q} set={setQ} placeholder="Search" /> : null}{extra}{got.slice(0, 60).map(([k, n, s], i) => <Row key={String(k)} n={n} s={s} first={!i} chev={false} right={k === on ? <Ic n="tick" size={20} color={C.acc} w={2.6} /> : null} on={() => { go.shut(); pick(k); }} />)}{got.length > 60 ? <Mut style={{ paddingVertical: 10 }}>{got.length - 60} more. Type a few letters to find one.</Mut> : null}{got.length ? null : <Mut>Nothing has that name.</Mut>}</View>;
}
export const Choose = ({ label, title, list, value, pick, none = 'Choose', extra }) => { const go = useGo(), all = list.map(x => (Array.isArray(x) ? x : [x, x])), now = all.find(x => x[0] === value); return <Pick label={label} value={now ? now[1] : none} on={() => go.sheet(ChooseSheet, { t: title || label, list: all, on: value, pick, extra })} />; };
function CalendarSheet({ t, value, pick, max, min }) {
  const go = useGo(), [m, setM] = useState((value || today()).slice(0, 8) + '01');
  return <View><SheetHead t={t} /><View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 8 }}><IconBtn n="back" label="Month before" on={() => setM(addDays(m, -1).slice(0, 8) + '01')} /><T b size={16}>{month(m)}</T><View style={{ transform: [{ scaleX: -1 }] }}><IconBtn n="back" label="Month after" on={() => setM(addDays(m, 32).slice(0, 8) + '01')} /></View></View>
    <View style={{ flexDirection: 'row' }}>{['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'].map(d => <Grow key={d}><Mut size={12.5} style={{ textAlign: 'center' }}>{d}</Mut></Grow>)}</View>
    {weeks(m).map((w, i) => <View key={i} style={{ flexDirection: 'row' }}>{w.map((d, j) => { const off = !d || (max && d > max) || (min && d < min), on = d === value; return <Grow key={j}>{d ? <Pressable accessibilityRole="button" accessibilityLabel={day(d)} accessibilityState={{ disabled: !!off, selected: on }} disabled={!!off} onPress={() => { go.shut(); pick(d); }} style={{ height: 44, margin: 1, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: on ? C.acc : 'transparent' }}><T b={on} color={on ? C.w : off ? '#a9bcb8' : C.ink}>{Number(d.slice(8))}</T></Pressable> : null}</Grow>; })}</View>)}</View>;
}
export const DateBox = ({ label, value, pick, max, min }) => { const go = useGo(); return <Pick label={label} value={day(value) || 'Choose'} on={() => go.sheet(CalendarSheet, { t: label, value, pick, max, min })} />; };
// A box you can type anything in, with what the shop already uses offered under it.
export function Known({ label, value, set, list, ...p }) {
  const [open, setOpen] = useState(false), v = String(value || '').trim().toLowerCase(), got = open ? list.filter(x => x && x.toLowerCase().includes(v) && x.toLowerCase() !== v).slice(0, 5) : [], shut = useRef(null);
  useEffect(() => () => clearTimeout(shut.current), []);
  return <View><Input label={label} value={value} set={set} onFocus={() => { clearTimeout(shut.current); setOpen(true); }} onBlur={() => { shut.current = setTimeout(() => setOpen(false), 200); }} {...p} style={got.length ? { marginBottom: 6 } : null} />{got.length ? <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginBottom: 11 }}>{got.map(x => <Pressable key={x} accessibilityRole="button" accessibilityLabel={`${label} ${x}`} onPress={() => { set(x); setOpen(false); }} style={{ minHeight: 40, justifyContent: 'center', paddingHorizontal: 12, borderRadius: 99, backgroundColor: C.soft }}><T b="600" color={C.acc}>{x}</T></Pressable>)}</View> : null}</View>;
}
export const Scan = ({ t, on, extra }) => <View style={{ flexDirection: 'row', gap: 8, marginBottom: 12 }}><Btn t={t} icon="scan" on={on} style={{ flex: 1 }} />{extra}</View>;

// Something read from the POS: { d, err, again }. It loads again when the words in "on" change, and keeps the last answer on the screen meanwhile.
export function useGet(job, q, on = '') {
  const go = useGo(), [x, setX] = useState({ d: null, err: null }), n = useRef(0), key = job + JSON.stringify(q || {}) + on;
  const load = useCallback(async () => {
    if (!job) return;
    const me = ++n.current; setX(o => ({ ...o, busy: true }));
    try { const d = await go.get(job, q); if (me === n.current) setX({ d, err: null, for: key }); } catch (e) { if (me === n.current) setX(o => ({ d: o.for === key ? o.d : null, err: e.message, for: key })); }
  }, [key]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { load(); return () => { n.current++; }; }, [load]);
  return { ...x, again: load };
}
export const Wait = ({ x }) => (x.err ? <View><Note tone="b" t={x.err} /><Btn t="Try again" kind="light" on={x.again} /></View> : <View style={{ paddingVertical: 40, alignItems: 'center', gap: 10 }}><ActivityIndicator color={C.acc} size="large" /><Mut>Loading…</Mut></View>);
export const More = ({ d, page, set }) => (d.pages > 1 ? <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 12 }}><Btn small kind="light" t="Newer" off={page <= 1} on={() => set(page - 1)} /><Mut>Page {d.page} of {d.pages}</Mut><Btn small kind="light" t="Older" off={page >= d.pages} on={() => set(page + 1)} /></View> : null);

// What is typed on a form is kept while the person looks at something else, until the job is saved or they start again.
const BOX = { who: null, v: {} };
export const boxFor = who => { if (BOX.who !== who) { BOX.who = who; BOX.v = {}; } };
export function useKept(name, start) {
  const [v, setV] = useState(() => BOX.v[name] || start()), live = useRef(v);
  const set = useCallback(p => { live.current = { ...live.current, ...(typeof p === 'function' ? p(live.current) : p) }; BOX.v[name] = live.current; setV(live.current); }, [name]);
  const clear = useCallback(() => { delete BOX.v[name]; }, [name]);
  return [v, set, clear, live];
}
export const start = (name, v) => { if (v) BOX.v[name] = v; else delete BOX.v[name]; };
// The screen's body with a bar that stays at the foot. What went wrong shows just above it, where the button was pressed.
export const Page = ({ children, foot, err }) => <View style={{ flex: 1 }}><ScrollView style={{ flex: 1 }} contentContainerStyle={{ padding: 14, paddingBottom: 84 }} keyboardShouldPersistTaps="handled">{children}</ScrollView>{err ? <View style={{ backgroundColor: C.w, borderTopWidth: 1, borderColor: C.line, paddingHorizontal: 14, paddingTop: 10 }}><Note tone="b" t={err} /></View> : null}{foot ? <View style={{ backgroundColor: C.w, borderTopWidth: 1, borderColor: C.line, paddingHorizontal: 14, paddingVertical: 10 }}>{foot}</View> : null}</View>;
export const Foot = ({ l, v, children }) => <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}><View><T b="500" size={12.5} color={C.mut}>{l}</T><T b size={20}>{v}</T></View><Grow>{children}</Grow></View>;
export const owes = (b, them = 'owes you', you = 'you owe') => (b > 0 ? `${them} ${say(b)}` : b < 0 ? `${you} ${say(-b)}` : 'nothing owed');

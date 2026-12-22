// Browsing: section and brand, then the model, then the parts for that model. The model list has its own search,
// and the main search goes straight to a model, so any screen is two taps away.
import React, { useEffect, useRef, useState } from 'react';
import { FlatList, Pressable, ScrollView, Text, TextInput, useWindowDimensions, View } from 'react-native';
import * as api from './api';
import { matches, stockOf } from './rules';
import { Button, c, card, H1, H2, Icon, Muted, Notice, Pic, Price, Row, State, StockPill } from './ui';

export function SearchBox({ value, onChange, placeholder }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', minHeight: 48, borderWidth: 1, borderColor: '#cbd7e6', borderRadius: 12, backgroundColor: '#fff', paddingLeft: 14 }}>
      <Icon n="search" size={20} color={c.brand} />
      <TextInput accessibilityLabel={placeholder} value={value} onChangeText={onChange} placeholder={placeholder} placeholderTextColor="#7b8a9e" autoCorrect={false} returnKeyType="search" style={{ flex: 1, height: 46, fontSize: 16, paddingHorizontal: 10, color: c.ink }} />
      {value ? <Pressable accessibilityRole="button" accessibilityLabel="Clear search" onPress={() => onChange('')} style={{ width: 46, height: 46, alignItems: 'center', justifyContent: 'center' }}><Icon n="close" size={18} color={c.muted} /></Pressable> : null}
    </View>
  );
}
const Chips = ({ items, value, onPick }) => (
  <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, paddingHorizontal: 14, paddingBottom: 10 }} style={{ flexGrow: 0, flexShrink: 0 }}>
    {items.map(i => <Pressable key={i._id} accessibilityRole="tab" accessibilityState={{ selected: i._id === value }} onPress={() => onPick(i._id)}
      style={{ minHeight: 44, justifyContent: 'center', paddingHorizontal: 16, borderRadius: 99, borderWidth: 1, borderColor: i._id === value ? c.brand : c.line, backgroundColor: i._id === value ? c.brand : '#fff' }}>
      <Text style={{ fontWeight: '700', color: i._id === value ? '#fff' : c.ink }}>{i.name}</Text></Pressable>)}
  </ScrollView>
);

function Found({ q, open }) {
  const [r, setR] = useState({ busy: true });
  const last = useRef(0);
  const go = () => {
    const n = ++last.current; setR(x => ({ ...x, busy: true, error: null }));
    api.search(q).then(d => n === last.current && setR({ data: [...d.models] }), e => n === last.current && setR({ error: e.message }));
  };
  useEffect(() => { const t = setTimeout(go, 300); return () => { clearTimeout(t); last.current++; }; }, [q]);
  if (r.error) return <View style={{ padding: 16 }}><Notice text={r.error} /><Button soft title="Try again" onPress={go} /></View>;
  if (!r.data) return <Muted style={{ padding: 20 }}>Searching…</Muted>;
  return <FlatList keyboardShouldPersistTaps="handled" data={r.data} keyExtractor={m => m._id} ListEmptyComponent={<Muted style={{ padding: 24, textAlign: 'center' }}>No model matches “{q}”. Try the model name, like “iPhone 14” or “S23”.</Muted>}
    renderItem={({ item: m }) => <Row title={m.name} sub={[m.brandName, m.catalogCategory].filter(Boolean).join(' · ')} pic={m.image || null} onPress={() => open('products', { model: { _id: m._id, name: m.name }, brand: { _id: m.brandId, name: m.brandName }, section: m.catalogCategory })} />} />;
}

export function Home({ open }) {
  const [section, setSection] = useState('Display'); const [q, setQ] = useState('');
  const lists = { Display: api.useList(api.paths.brands('Display')), Parts: api.useList(api.paths.brands('Parts')), Accessories: api.useList(api.paths.accessoryGroups) };
  const names = { Display: 'Displays', Parts: 'Parts', Accessories: 'Accessories' };
  // A section with nothing in it yet is not shown.
  const shown = Object.keys(lists).filter(k => k === 'Display' || (lists[k].data && lists[k].data.length));
  const list = lists[section], wide = useWindowDimensions().width, cols = wide >= 700 ? 5 : 3, size = (Math.min(wide, 900) - 28 - 10 * (cols - 1)) / cols;
  return (
    <View style={{ flex: 1 }}>
      <View style={{ padding: 14, paddingBottom: 12, backgroundColor: '#fff', borderBottomWidth: 1, borderBottomColor: c.line }}><SearchBox value={q} onChange={setQ} placeholder="Search your phone model" /></View>
      {q.trim().length > 1 ? <Found q={q.trim()} open={open} /> : (
        <ScrollView contentContainerStyle={{ padding: 14 }}>
          {shown.length > 1 ? <View accessibilityRole="tablist" style={{ flexDirection: 'row', backgroundColor: '#e8eff9', borderRadius: 12, padding: 4, marginBottom: 16 }}>
            {shown.map(k => <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: k === section }} onPress={() => setSection(k)} style={{ flex: 1, minHeight: 44, borderRadius: 9, alignItems: 'center', justifyContent: 'center', backgroundColor: k === section ? c.brand : 'transparent' }}><Text style={{ fontWeight: '700', color: k === section ? '#fff' : c.muted }}>{names[k]}</Text></Pressable>)}
          </View> : null}
          <H2>{section === 'Accessories' ? 'Choose a type' : 'Choose a brand'}</H2>
          <State list={list} empty="Nothing here yet." />
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
            {(list.data || []).filter(b => b.isActive !== false).map(b => (
              <Pressable key={b._id} accessibilityRole="button" accessibilityLabel={b.name} onPress={() => (section === 'Accessories' ? open('accessories', { group: b }) : open('models', { brand: b, section }))}
                style={({ pressed }) => ({ width: size, borderRadius: 14, borderWidth: 1, borderColor: pressed ? c.brand : c.line, backgroundColor: '#fff', alignItems: 'center', paddingVertical: 14, gap: 8 })}>
                <Pic url={b.logo || b.image} size={size * 0.62} /><Text numberOfLines={1} style={{ fontWeight: '700', fontSize: 14, color: c.ink, paddingHorizontal: 4 }}>{b.name}</Text>
              </Pressable>))}
          </View>
        </ScrollView>)}
    </View>
  );
}

export function Models({ brand, section, open }) {
  const devices = api.useList(api.paths.devices(brand._id, section));
  const [pick, setPick] = useState(null); const [q, setQ] = useState('');
  const device = pick || (devices.data && devices.data[0] && devices.data[0]._id) || null;
  const models = api.useList(device ? api.paths.models(device, section, brand._id) : null);
  const rows = (models.data || []).filter(m => m.isActive !== false && (!q.trim() || matches(m.name, q)));
  const list = devices.data && !devices.data.length ? devices : device ? models : devices;
  return (
    <View style={{ flex: 1 }}>
      <View style={{ padding: 14, paddingBottom: 10 }}><SearchBox value={q} onChange={setQ} placeholder={'Search ' + brand.name + ' models'} /></View>
      {devices.data && devices.data.length > 1 ? <Chips items={devices.data} value={device} onPick={d => { setPick(d); setQ(''); }} /> : null}
      <FlatList data={rows} keyExtractor={m => m._id} keyboardShouldPersistTaps="handled" initialNumToRender={12}
        renderItem={({ item: m }) => <Row title={m.name} pic={m.image || null} onPress={() => open('products', { model: m, brand, section })} />}
        ListEmptyComponent={q.trim() && models.data && models.data.length ? <Muted style={{ padding: 24, textAlign: 'center' }}>No {brand.name} model matches “{q}”.</Muted> : <State list={list} empty="No models here yet." />} />
    </View>
  );
}

function Products({ list, title, empty, open, add, signedIn }) {
  const rows = (list.data || []).filter(p => p.isActive !== false);
  return (
    <FlatList data={rows} keyExtractor={p => p._id} contentContainerStyle={{ padding: 14 }} onRefresh={list.reload} refreshing={!!(list.loading && list.data)}
      ListHeaderComponent={<><H1>{title}</H1>{list.error && list.data ? <Notice tone="warn" text="Showing what was saved on this phone. Prices are checked again before you pay." /> : null}</>}
      ListEmptyComponent={<State list={list} empty={empty} />}
      renderItem={({ item: p }) => (
        <View style={[card, { padding: 12 }]}>
          <Pressable accessibilityRole="button" accessibilityLabel={p.name} onPress={() => open('product', { product: p })} style={{ flexDirection: 'row', gap: 12 }}>
            <Pic url={(p.images || [])[0]} size={84} />
            <View style={{ flex: 1, gap: 5 }}><Text style={{ fontSize: 16, fontWeight: '700', color: c.ink }}>{p.name}</Text><Muted style={{ fontSize: 12 }}>{p.sku}</Muted><StockPill p={p} /></View>
            <Price p={p} />
          </Pressable>
          {stockOf(p) > 0 && p.defaultWebPrice > 0 ? <Button soft style={{ marginTop: 12 }} title={signedIn ? 'Add to basket' : 'Sign in to order'} onPress={() => add(p)} /> : null}
        </View>)} />
  );
}
export const ModelProducts = ({ model, brand, ...p }) => <Products {...p} title={model.name} list={api.useList(api.paths.products(model._id, brand && brand._id))} empty="Nothing for this model yet." />;
export const Accessories = ({ group, ...p }) => <Products {...p} title={group.name} list={api.useList(api.paths.accessories(group._id))} empty="Nothing here yet." />;

export function Stepper({ value, max, onChange }) {
  const B = ({ t, n, off }) => <Pressable accessibilityRole="button" accessibilityLabel={n} disabled={off} onPress={() => onChange(value + (t === '+' ? 1 : -1))} style={{ width: 46, height: 46, alignItems: 'center', justifyContent: 'center', opacity: off ? 0.35 : 1 }}><Text style={{ fontSize: 22, color: c.brand, fontWeight: '600' }}>{t}</Text></Pressable>;
  return <View style={{ flexDirection: 'row', alignItems: 'center', borderWidth: 1, borderColor: c.line, borderRadius: 12, backgroundColor: '#fff' }}><B t="−" n="One less" off={value <= 1} /><Text accessibilityLabel={'Quantity ' + value} style={{ minWidth: 26, textAlign: 'center', fontSize: 16, fontWeight: '700', color: c.ink }}>{value}</Text><B t="+" n="One more" off={value >= max} /></View>;
}

export function Product({ product, add, signedIn }) {
  const [p, setP] = useState(product); const [n, setN] = useState(1); const [i, setI] = useState(0); const [gone, setGone] = useState(false);
  const width = Math.min(useWindowDimensions().width, 700) - 28;
  // The list may be a minute old: read this one again.
  useEffect(() => { let on = true; api.fresh(product).then(x => { if (!on) return; if (x) setP(x); else if (x === null) setGone(true); }); return () => { on = false; }; }, [product]);
  const pics = (p.images || []).slice(0, 6), can = !gone && stockOf(p) > 0 && p.defaultWebPrice > 0;
  const facts = Object.entries(p.specifications || {}).filter(([, v]) => ['string', 'number'].includes(typeof v) && v !== '');
  return (
    <View style={{ flex: 1 }}>
      <ScrollView contentContainerStyle={{ padding: 14, maxWidth: 700, width: '100%', alignSelf: 'center' }}>
        <View style={{ backgroundColor: '#fff', borderRadius: 14, borderWidth: 1, borderColor: c.line, overflow: 'hidden' }}><Pic url={pics[i]} width={width} height={Math.min(300, width * 0.85)} label={p.name} /></View>
        {pics.length > 1 ? <View style={{ flexDirection: 'row', gap: 8, marginTop: 10 }}>{pics.map((u, k) => <Pressable key={u} accessibilityRole="button" accessibilityLabel={'Picture ' + (k + 1)} onPress={() => setI(k)} style={{ borderWidth: 2, borderColor: k === i ? c.brand : 'transparent', borderRadius: 12 }}><Pic url={u} size={48} /></Pressable>)}</View> : null}
        <View style={{ flexDirection: 'row', gap: 12, marginTop: 16, marginBottom: 8 }}><Text accessibilityRole="header" style={{ flex: 1, fontSize: 20, fontWeight: '800', color: c.ink }}>{p.name}</Text><Price p={p} size={22} /></View>
        {gone ? <Notice text="This is no longer sold online." /> : <StockPill p={p} />}
        <Muted style={{ marginTop: 10 }}>{p.sku}</Muted>
        {p.description ? <Text style={{ fontSize: 15, lineHeight: 22, color: c.ink, marginTop: 12 }}>{p.description}</Text> : null}
        {facts.map(([k, v]) => <View key={k} style={{ flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 10, borderTopWidth: 1, borderTopColor: c.line }}><Muted>{k}</Muted><Text style={{ color: c.ink }}>{String(v)}</Text></View>)}
      </ScrollView>
      {can ? <View style={{ flexDirection: 'row', gap: 12, padding: 14, borderTopWidth: 1, borderTopColor: c.line, backgroundColor: '#fff' }}>
        {signedIn ? <Stepper value={Math.min(n, stockOf(p))} max={stockOf(p)} onChange={setN} /> : null}
        <Button style={{ flex: 1 }} title={signedIn ? 'Add to basket' : 'Sign in to order'} onPress={() => add(p, Math.min(n, stockOf(p)))} />
      </View> : null}
    </View>
  );
}

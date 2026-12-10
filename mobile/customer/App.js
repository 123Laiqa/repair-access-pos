import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { KeyboardAvoidingView, Platform, Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import * as api from './src/api';
import { cfg, locked } from './src/config';
import { c, card, gbp } from './src/theme';
import { Button, Eyebrow, Field, H1, H2, Muted, Notice, Pill } from './src/ui';

const nice = s => String(s || '').replace(/_/g, ' ').replace(/^./, x => x.toUpperCase());
const KIND = { buy: 'Order', repair: 'Repair request', sell: 'Trade-in' };

export default function App() {
  const [ready, setReady] = useState(!!api.getServer());
  return (
    <SafeAreaProvider>
      <StatusBar style="dark" />
      <SafeAreaView style={{ flex: 1, backgroundColor: c.bg }}>
        {ready ? <Shell /> : <ServerSetup onDone={() => setReady(true)} />}
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

// Pilot builds without a baked-in server ask once (internal testing only).
function ServerSetup({ onDone }) {
  const [url, setUrl] = useState(''); const [err, setErr] = useState(null);
  return (
    <ScrollView contentContainerStyle={{ padding: 22, paddingTop: 50 }}>
      <Brand />
      <View style={card}>
        <H2>Test server</H2>
        <Muted style={{ marginBottom: 12 }}>This internal test build needs the staging address.</Muted>
        <Notice text={err} />
        <Field label="Server address" value={url} onChangeText={setUrl} autoCapitalize="none" autoCorrect={false} keyboardType="url" placeholder="https://" />
        <Button title="Continue" onPress={() => { try { api.setServer(url); onDone(); } catch (e) { setErr(e.message); } }} />
      </View>
    </ScrollView>
  );
}

function Brand({ light }) {
  const initials = cfg.appName.split(' ').map(w => w[0]).slice(0, 2).join('');
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: light ? 0 : 20 }}>
      <View style={{ width: 34, height: 34, borderRadius: 10, backgroundColor: c.brandDark, alignItems: 'center', justifyContent: 'center' }}><Text style={{ color: '#fff', fontWeight: '800' }}>{initials}</Text></View>
      <Text style={{ fontSize: 18, fontWeight: '800', color: c.dark }}>{cfg.appName}</Text>
    </View>
  );
}

// ---- app shell ----------------------------------------------------------------------------
function Shell() {
  const tabs = locked ? [['shop', 'Shop'], ['repairs', 'Repairs'], ['basket', 'Basket'], ['account', 'Account']]
    : [['shops', 'Shops'], ['search', 'Search'], ['basket', 'Basket'], ['account', 'Account']];
  const [tab, setTab] = useState(tabs[0][0]);
  const [stack, setStack] = useState([]); // pushed screens: {name, ...props}
  const [basket, setBasket] = useState(null); // {seller:{slug,name,branches}, lines:[{id,name,price,qty}]}
  const [pending, setPending] = useState(null); // item waiting to replace a basket from another seller
  const [account, setAccount] = useState({ signed_in: false });
  const refreshAccount = useCallback(() => api.session().then(setAccount).catch(() => {}), []);
  useEffect(() => { refreshAccount(); }, [refreshAccount]);

  const push = s => setStack(st => [...st, s]);
  const pop = () => setStack(st => st.slice(0, -1));
  const top = stack[stack.length - 1];
  const count = basket ? basket.lines.reduce((n, l) => n + l.qty, 0) : 0;

  const add = (seller, item) => {
    // One seller per basket: the customer decides; we never swap sellers for them.
    if (basket && basket.seller.slug !== seller.slug) { setPending({ seller, item }); return; }
    setBasket(b => {
      const lines = b ? [...b.lines] : [];
      const i = lines.findIndex(l => l.id === item.id);
      if (i >= 0) lines[i] = { ...lines[i], qty: Math.min(lines[i].qty + 1, 5, item.stock || 5) };
      else lines.push({ id: item.id, name: item.name, price: item.price, qty: 1, branchStock: item.branchStock || {} });
      return { seller: b ? b.seller : seller, lines };
    });
  };

  const screen = top ? (
    top.name === 'seller' ? <SellerPage slug={top.slug} onAdd={add} onRepair={(s, m) => push({ name: 'repair', seller: s, model: m })} back={pop} />
    : top.name === 'repair' ? <RepairBooking seller={top.seller} model={top.model} account={account} goAccount={() => { setStack([]); setTab('account'); }} onDone={r => setStack([{ name: 'receipt', receipt: r }])} back={pop} />
    : top.name === 'checkout' ? <Checkout basket={basket} account={account} goAccount={() => { setStack([]); setTab('account'); }} onDone={r => { setBasket(null); setStack([{ name: 'receipt', receipt: r }]); }} back={pop} />
    : top.name === 'receipt' ? <Receipt receipt={top.receipt} done={() => { setStack([]); setTab('account'); }} />
    : null
  ) : tab === 'shops' ? <ShopList open={slug => push({ name: 'seller', slug })} />
    : tab === 'search' ? <Search open={slug => push({ name: 'seller', slug })} />
    : tab === 'shop' ? <SellerPage slug={cfg.seller} onAdd={add} onRepair={(s, m) => push({ name: 'repair', seller: s, model: m })} only="shop" />
    : tab === 'repairs' ? <SellerPage slug={cfg.seller} onAdd={add} onRepair={(s, m) => push({ name: 'repair', seller: s, model: m })} only="repairs" />
    : tab === 'basket' ? <Basket basket={basket} setBasket={setBasket} checkout={() => push({ name: 'checkout' })} />
    : <Account account={account} refresh={refreshAccount} />;

  return (
    <View style={{ flex: 1 }}>
      <View style={{ paddingHorizontal: 18, paddingVertical: 12, backgroundColor: '#fff', borderBottomWidth: 1, borderColor: c.stroke }}><Brand light /></View>
      {pending ? (
        <View style={{ margin: 12, ...card, borderColor: c.warn, backgroundColor: c.warnBg }}>
          <Text style={{ color: c.dark, fontWeight: '700', marginBottom: 6 }}>Your basket is from {basket.seller.name}</Text>
          <Muted style={{ marginBottom: 10 }}>Each order goes to one shop. Finish that order first, or start a new basket at {pending.seller.name}.</Muted>
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <Button title="Keep basket" kind="light" small onPress={() => setPending(null)} style={{ flex: 1 }} />
            <Button title="Start new basket" small onPress={() => { setBasket({ seller: pending.seller, lines: [{ id: pending.item.id, name: pending.item.name, price: pending.item.price, qty: 1, branchStock: pending.item.branchStock || {} }] }); setPending(null); }} style={{ flex: 1 }} />
          </View>
        </View>
      ) : null}
      <View style={{ flex: 1 }}>{screen}</View>
      <View accessibilityRole="tablist" style={{ flexDirection: 'row', backgroundColor: '#fff', borderTopWidth: 1, borderColor: c.stroke, paddingBottom: 4 }}>
        {tabs.map(([k, label]) => (
          <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: !top && tab === k }} onPress={() => { setStack([]); setTab(k); }} style={{ flex: 1, alignItems: 'center', paddingVertical: 12 }}>
            <Text style={{ fontWeight: '700', color: !top && tab === k ? c.brand : '#60758c' }}>{label}{k === 'basket' && count ? ' (' + count + ')' : ''}</Text>
          </Pressable>
        ))}
      </View>
    </View>
  );
}

function useLoad(fn, deps) {
  const [data, setData] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const load = useCallback(async () => { setBusy(true); setErr(null); try { setData(await fn()); } catch (e) { setErr(e.message); } finally { setBusy(false); } }, deps); // eslint-disable-line
  useEffect(() => { load(); }, [load]);
  return { data, err, busy, load };
}
const Screen = ({ busy, onRefresh, children }) => (
  <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1 }}>
    <ScrollView contentContainerStyle={{ padding: 16 }} keyboardShouldPersistTaps="handled" refreshControl={onRefresh ? <RefreshControl refreshing={!!busy} onRefresh={onRefresh} /> : undefined}>{children}</ScrollView>
  </KeyboardAvoidingView>
);
const Back = ({ onPress }) => onPress ? <Button title="‹ Back" kind="light" small style={{ alignSelf: 'flex-start', marginBottom: 12 }} onPress={onPress} /> : null;

// ---- shared marketplace: shops and seller-labelled search ------------------------------------
function ShopList({ open }) {
  const [q, setQ] = useState('');
  const { data, err, busy, load } = useLoad(() => api.sellers(q.trim()), [q]);
  return (
    <Screen busy={busy} onRefresh={load}>
      <Eyebrow>Local repair shops</Eyebrow><H1>Find a shop</H1>
      <Field placeholder="Shop name or town" value={q} onChangeText={setQ} autoCorrect={false} />
      <Notice text={err} />
      {(data ? data.sellers : []).map(s => (
        <Pressable key={s.slug} accessibilityRole="button" onPress={() => open(s.slug)} style={card}>
          <Text style={{ fontSize: 16, fontWeight: '800', color: c.dark }}>{s.name}</Text>
          <Muted>{s.branches.map(b => b.name + (b.address ? ', ' + b.address : '')).join(' · ')}</Muted>
        </Pressable>
      ))}
      {data && !data.sellers.length ? <Muted>No shops match.</Muted> : null}
    </Screen>
  );
}

function Search({ open }) {
  const [q, setQ] = useState(''); const [res, setRes] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const go = async () => { if (q.trim().length < 2) return; setBusy(true); setErr(null); try { setRes((await api.search(q.trim())).results); } catch (e) { setErr(e.message); } finally { setBusy(false); } };
  return (
    <Screen>
      <H1>Search every shop</H1>
      <Field placeholder="e.g. charger, screen, S21" value={q} onChangeText={setQ} onSubmitEditing={go} returnKeyType="search" autoCorrect={false} />
      <Button title="Search" onPress={go} busy={busy} style={{ marginBottom: 14 }} />
      <Notice text={err} />
      {res && !res.length ? <Muted>Nothing found.</Muted> : null}
      {(res || []).map(r => (
        <Pressable key={r.seller.slug + r.id} accessibilityRole="button" onPress={() => open(r.seller.slug)} style={card}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
            <Text style={{ flex: 1, fontWeight: '700', color: c.dark, fontSize: 15 }}>{r.name}</Text>
            <Text style={{ fontWeight: '800', color: c.dark }}>{r.price != null ? gbp(r.price) : 'Repair'}</Text>
          </View>
          <Text style={{ color: c.brandDark, fontWeight: '700', marginTop: 4 }}>Sold by {r.seller.name}</Text>
          {r.availability && r.availability.length ? <Muted>{r.availability.map(a => a.branch + ': ' + a.qty + ' in stock').join(' · ')}</Muted> : null}
        </Pressable>
      ))}
    </Screen>
  );
}

// ---- one shop -----------------------------------------------------------------------------------
function SellerPage({ slug, onAdd, onRepair, back, only }) {
  const { data, err, busy, load } = useLoad(() => api.catalogue(slug), [slug]);
  const [added, setAdded] = useState(null);
  const products = data ? data.items.filter(i => i.channel !== 'repair' && i.channel !== 'sell') : [];
  const repairs = data ? data.items.filter(i => i.channel === 'repair') : [];
  const s = data && data.seller;
  return (
    <Screen busy={busy} onRefresh={load}>
      <Back onPress={back} />
      <Notice text={err} />
      {s ? <>
        <Eyebrow>{s.branches.map(b => b.name).join(' · ')}</Eyebrow>
        <H1>{s.name}</H1>
        <Muted style={{ marginBottom: 14 }}>{data.delivery && data.delivery.collection ? 'Order online, collect in store.' : ''} Orders and repairs go straight to this shop.</Muted>
        {added ? <Notice tone="ok" text={added + ' added to your basket.'} /> : null}
        {only !== 'repairs' ? <>
          <H2>Shop</H2>
          {products.map(i => (
            <View key={i.id} style={[card, { flexDirection: 'row', alignItems: 'center', gap: 10 }]}>
              <View style={{ flex: 1 }}>
                <Text style={{ fontWeight: '700', color: c.dark, fontSize: 15 }}>{i.name}</Text>
                <Muted>{[i.brand, i.grade, i.storage].filter(Boolean).join(' · ')}</Muted>
                <Muted>{(i.availability || []).map(a => a.branch + ': ' + a.qty).join(' · ')}</Muted>
              </View>
              <View style={{ alignItems: 'flex-end', gap: 6 }}>
                <Text style={{ fontWeight: '800', color: c.dark, fontSize: 16 }}>{gbp(i.price)}</Text>
                <Button title="Add" a11y={'Add ' + i.name} small onPress={() => { onAdd({ slug: s.slug, name: s.name, branches: s.branches }, i); setAdded(i.name); }} disabled={!i.stock} />
              </View>
            </View>
          ))}
          {!products.length ? <Muted style={{ marginBottom: 12 }}>No products listed yet.</Muted> : null}
        </> : null}
        {only !== 'shop' ? <>
          <H2 style={{ marginTop: 6 }}>Book a repair</H2>
          {repairs.map(m => (
            <Pressable key={m.id} accessibilityRole="button" onPress={() => onRepair({ slug: s.slug, name: s.name, branches: s.branches }, m)} style={card}>
              <Text style={{ fontWeight: '700', color: c.dark, fontSize: 15 }}>{m.brand} {m.name}</Text>
              <Muted>{m.services.map(sv => sv[0] + ' from ' + gbp(sv[1])).join(' · ')}</Muted>
            </Pressable>
          ))}
          {!repairs.length ? <Muted>This shop has no online repair bookings yet.</Muted> : null}
        </> : null}
      </> : null}
    </Screen>
  );
}

// ---- basket and checkout ------------------------------------------------------------------------
function Basket({ basket, setBasket, checkout }) {
  if (!basket || !basket.lines.length) return <Screen><H1>Basket</H1><Muted>Your basket is empty.</Muted></Screen>;
  const total = basket.lines.reduce((n, l) => n + l.qty * Math.round(l.price * 100), 0) / 100;
  const qty = (id, d) => setBasket(b => { const lines = b.lines.map(l => (l.id === id ? { ...l, qty: l.qty + d } : l)).filter(l => l.qty > 0); return lines.length ? { ...b, lines } : null; });
  return (
    <Screen>
      <H1>Basket</H1>
      <Pill text={'Sold by ' + basket.seller.name} />
      <View style={{ height: 12 }} />
      {basket.lines.map(l => (
        <View key={l.id} style={[card, { flexDirection: 'row', alignItems: 'center', gap: 8 }]}>
          <View style={{ flex: 1 }}><Text style={{ fontWeight: '700', color: c.dark }}>{l.name}</Text><Muted>{gbp(l.price)} each</Muted></View>
          <Button title="−" kind="light" small onPress={() => qty(l.id, -1)} />
          <Text style={{ fontWeight: '800', minWidth: 18, textAlign: 'center' }}>{l.qty}</Text>
          <Button title="+" kind="light" small onPress={() => qty(l.id, 1)} disabled={l.qty >= 5} />
        </View>
      ))}
      <View style={[card, { flexDirection: 'row', justifyContent: 'space-between' }]}><Text style={{ fontWeight: '700' }}>Total</Text><Text style={{ fontWeight: '800', fontSize: 17 }}>{gbp(total)}</Text></View>
      <Button title="Continue to collection" onPress={checkout} />
      <Muted style={{ marginTop: 10 }}>You pay the shop when you collect. Stock is checked again when you place the order.</Muted>
    </Screen>
  );
}

function SignInFirst({ goAccount, what }) {
  return <View style={card}><H2>Sign in to {what}</H2><Muted style={{ marginBottom: 12 }}>We email you a code. One account works at every shop, and each shop only sees its own orders.</Muted><Button title="Sign in" onPress={goAccount} /></View>;
}

function Contact({ f, set }) {
  return <>
    <Field label="Your name" value={f.name} onChangeText={set('name')} autoComplete="name" textContentType="name" />
    <Field label="Phone" value={f.phone} onChangeText={set('phone')} keyboardType="phone-pad" autoComplete="tel" textContentType="telephoneNumber" />
    <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: f.terms }} onPress={() => set('terms')(!f.terms)} style={{ flexDirection: 'row', gap: 10, alignItems: 'center', marginBottom: 14 }}>
      <View style={{ width: 22, height: 22, borderRadius: 6, borderWidth: 2, borderColor: c.brand, backgroundColor: f.terms ? c.brand : '#fff', alignItems: 'center', justifyContent: 'center' }}>{f.terms ? <Text style={{ color: '#fff', fontWeight: '900' }}>✓</Text> : null}</View>
      <Text style={{ color: c.ink, flex: 1 }}>I agree to the shop’s terms</Text>
    </Pressable>
  </>;
}

function BranchPicker({ branches, value, onChange, stockFor }) {
  return (
    <View style={{ marginBottom: 14 }}>
      {branches.map(b => {
        const s = stockFor ? stockFor(b.id) : null;
        return (
          <Pressable key={b.id} accessibilityRole="radio" accessibilityState={{ selected: value === b.id, disabled: s === false }} disabled={s === false} onPress={() => onChange(b.id)}
            style={{ padding: 12, borderRadius: 10, borderWidth: 1, borderColor: value === b.id ? c.brand : c.stroke, backgroundColor: value === b.id ? c.sky : '#fff', marginBottom: 8, opacity: s === false ? 0.5 : 1 }}>
            <Text style={{ fontWeight: '700', color: c.dark }}>{b.name}</Text>
            {b.address ? <Muted>{b.address}</Muted> : null}
            {s === false ? <Muted>Not enough stock here</Muted> : null}
          </Pressable>
        );
      })}
    </View>
  );
}

function Checkout({ basket, account, goAccount, onDone, back }) {
  const [f, setF] = useState({ name: '', phone: '', terms: false });
  const set = k => v => setF(s => ({ ...s, [k]: v }));
  const stockFor = id => basket.lines.every(l => (l.branchStock[id] || l.branchStock[String(id)] || 0) >= l.qty);
  const first = basket.seller.branches.find(b => stockFor(b.id));
  const [branch, setBranch] = useState(first ? first.id : null);
  const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const [key] = useState(api.uuid()); // the same key on retry, so an order is never placed twice
  const total = basket.lines.reduce((n, l) => n + l.qty * Math.round(l.price * 100), 0);
  const place = async () => {
    setErr(null); setBusy(true);
    try {
      onDone(await api.submit(basket.seller.slug, { key, type: 'buy', name: f.name.trim(), phone: f.phone.trim(), terms: f.terms, method: 'store', branch, total,
        items: basket.lines.map(l => ({ id: l.id, qty: l.qty, price: Math.round(l.price * 100) })) }));
    } catch (e) { setErr(e.message); } finally { setBusy(false); }
  };
  return (
    <Screen>
      <Back onPress={back} />
      <H1>Collect in store</H1>
      <Pill text={'Order goes to ' + basket.seller.name} />
      <View style={{ height: 12 }} />
      {!account.signed_in ? <SignInFirst goAccount={goAccount} what="order" /> : <>
        <H2>Collection branch</H2>
        <BranchPicker branches={basket.seller.branches} value={branch} onChange={setBranch} stockFor={stockFor} />
        <View style={card}><Contact f={f} set={set} /></View>
        <Notice text={err} />
        <Button title={'Place order · ' + gbp(total / 100)} onPress={place} busy={busy} disabled={!branch || !f.terms || f.name.trim().length < 2 || f.phone.trim().length < 7} />
      </>}
    </Screen>
  );
}

function slots() {
  const days = [];
  const now = new Date();
  for (let d = 0; d < 7 && days.length < 5; d++) {
    const day = new Date(now.getFullYear(), now.getMonth(), now.getDate() + d);
    if (day.getDay() === 0) continue; // Sundays closed in the pilot
    const times = [];
    for (let m = 9 * 60; m <= 17 * 60; m += 30) {
      const t = new Date(day.getFullYear(), day.getMonth(), day.getDate(), Math.floor(m / 60), m % 60);
      if (t.getTime() > now.getTime() + 60 * 60 * 1000) times.push(t);
    }
    if (times.length) days.push({ day, times });
  }
  return days;
}
const pad = n => String(n).padStart(2, '0');
const ymdhm = t => t.getFullYear() + '-' + pad(t.getMonth() + 1) + '-' + pad(t.getDate()) + ' ' + pad(t.getHours()) + ':' + pad(t.getMinutes());

function RepairBooking({ seller, model, account, goAccount, onDone, back }) {
  const [service, setService] = useState(model.services[0][0]);
  const [branch, setBranch] = useState(seller.branches[0] ? seller.branches[0].id : null);
  const days = useMemo(slots, []);
  const [dayIdx, setDayIdx] = useState(0); const [time, setTime] = useState(null);
  const [f, setF] = useState({ name: '', phone: '', notes: '', terms: false });
  const set = k => v => setF(s => ({ ...s, [k]: v }));
  const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const [key] = useState(api.uuid());
  const price = (model.services.find(s => s[0] === service) || [null, 0])[1];
  const book = async () => {
    setErr(null); setBusy(true);
    try {
      onDone(await api.submit(seller.slug, { key, type: 'repair', model: model.id, service, visit: ymdhm(time), branch, method: 'store', total: Math.round(price * 100),
        name: f.name.trim(), phone: f.phone.trim(), notes: f.notes.trim() || null, terms: f.terms }));
    } catch (e) { setErr(e.message); } finally { setBusy(false); }
  };
  return (
    <Screen>
      <Back onPress={back} />
      <Eyebrow>{seller.name}</Eyebrow>
      <H1>{model.brand} {model.name}</H1>
      {!account.signed_in ? <SignInFirst goAccount={goAccount} what="book" /> : <>
        <H2>Repair</H2>
        <View style={{ marginBottom: 12 }}>
          {model.services.map(([name, from]) => (
            <Pressable key={name} accessibilityRole="radio" accessibilityState={{ selected: service === name }} onPress={() => setService(name)}
              style={{ padding: 12, borderRadius: 10, borderWidth: 1, borderColor: service === name ? c.brand : c.stroke, backgroundColor: service === name ? c.sky : '#fff', marginBottom: 8, flexDirection: 'row', justifyContent: 'space-between' }}>
              <Text style={{ fontWeight: '700', color: c.dark }}>{name}</Text><Text style={{ fontWeight: '800', color: c.dark }}>{gbp(from)}</Text>
            </Pressable>
          ))}
        </View>
        <H2>Branch</H2>
        <BranchPicker branches={seller.branches} value={branch} onChange={setBranch} />
        <H2>Drop-off time</H2>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginBottom: 10 }}>
          {days.map((d, i) => (
            <Pressable key={i} accessibilityRole="button" accessibilityState={{ selected: dayIdx === i }} onPress={() => { setDayIdx(i); setTime(null); }}
              style={{ paddingHorizontal: 12, paddingVertical: 8, borderRadius: 999, borderWidth: 1, borderColor: dayIdx === i ? c.brand : c.stroke, backgroundColor: dayIdx === i ? c.sky : '#fff', marginRight: 8 }}>
              <Text style={{ fontWeight: '700', color: c.dark }}>{d.day.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })}</Text>
            </Pressable>
          ))}
        </ScrollView>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 14 }}>
          {(days[dayIdx] ? days[dayIdx].times : []).map(t => (
            <Pressable key={t.getTime()} accessibilityRole="button" accessibilityState={{ selected: time && time.getTime() === t.getTime() }} onPress={() => setTime(t)}
              style={{ paddingHorizontal: 12, paddingVertical: 8, borderRadius: 8, borderWidth: 1, borderColor: time && time.getTime() === t.getTime() ? c.brand : c.stroke, backgroundColor: time && time.getTime() === t.getTime() ? c.brand : '#fff' }}>
              <Text style={{ fontWeight: '700', color: time && time.getTime() === t.getTime() ? '#fff' : c.dark }}>{pad(t.getHours())}:{pad(t.getMinutes())}</Text>
            </Pressable>
          ))}
        </View>
        <View style={card}>
          <Contact f={f} set={set} />
          <Field label="Anything we should know? (optional)" value={f.notes} onChangeText={set('notes')} multiline style={{ minHeight: 70, textAlignVertical: 'top' }} />
        </View>
        <Notice text={err} />
        <Button title={'Request repair · from ' + gbp(price)} onPress={book} busy={busy} disabled={!time || !branch || !f.terms || f.name.trim().length < 2 || f.phone.trim().length < 7} />
        <Muted style={{ marginTop: 10 }}>The shop confirms the final price after checking the device.</Muted>
      </>}
    </Screen>
  );
}

function Receipt({ receipt, done }) {
  return (
    <Screen>
      <View style={[card, { alignItems: 'center', paddingVertical: 26 }]}>
        <Pill text={KIND[receipt.type] || 'Request'} tone="ok" />
        <H1 style={{ marginTop: 10 }}>Sent to {receipt.seller ? receipt.seller.name : 'the shop'}</H1>
        <Text style={{ fontSize: 22, fontWeight: '800', color: c.brandDark, letterSpacing: 1, marginVertical: 8 }}>{receipt.ref}</Text>
        <Muted style={{ textAlign: 'center' }}>{receipt.branch ? 'Branch: ' + receipt.branch + '. ' : ''}{receipt.total ? 'Total ' + gbp(receipt.total / 100) + '. ' : ''}You will get an email from the shop.</Muted>
      </View>
      <Button title="See my orders" onPress={done} />
    </Screen>
  );
}

// ---- account ------------------------------------------------------------------------------------
function Account({ account, refresh }) {
  const [step, setStep] = useState(account.awaiting_code ? 'code' : 'email');
  const [email, setEmail] = useState(''); const [code, setCode] = useState('');
  const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const [orders, setOrders] = useState(null);
  const loadOrders = useCallback(async () => { try { setOrders((await api.myOrders()).orders); } catch (e) { setErr(e.message); } }, []);
  useEffect(() => { if (account.signed_in) loadOrders(); }, [account.signed_in, loadOrders]);
  const run = async fn => { setErr(null); setBusy(true); try { await fn(); } catch (e) { setErr(e.status === 422 ? 'That code is not right, or it has expired.' : e.message); } finally { setBusy(false); } };
  if (!account.signed_in) return (
    <Screen>
      <H1>Sign in</H1>
      <Muted style={{ marginBottom: 14 }}>{locked ? 'Use your email to see your orders and repairs at ' + cfg.appName + '.' : 'One account for every shop in the app. Each shop only sees its own orders.'}</Muted>
      <Notice text={err} />
      <View style={card}>
        {step === 'email' ? <>
          <Field label="Email" value={email} onChangeText={setEmail} autoCapitalize="none" autoCorrect={false} keyboardType="email-address" autoComplete="email" textContentType="emailAddress" />
          <Button title="Email me a code" busy={busy} onPress={() => run(async () => { await api.sendCode(email.trim()); setStep('code'); })} />
        </> : <>
          <Muted style={{ marginBottom: 10 }}>Enter the 8-digit code we emailed you.</Muted>
          <Field label="Code" value={code} onChangeText={setCode} keyboardType="number-pad" maxLength={8} autoComplete="one-time-code" textContentType="oneTimeCode" />
          <Button title="Sign in" busy={busy} onPress={() => run(async () => { await api.verifyCode(code.trim()); setCode(''); await refresh(); })} />
          <Button title="Use a different email" kind="light" style={{ marginTop: 8 }} onPress={() => setStep('email')} />
        </>}
      </View>
    </Screen>
  );
  return (
    <Screen onRefresh={loadOrders}>
      <H1>My orders</H1>
      {account.email ? <Muted style={{ marginBottom: 12 }}>Signed in as {account.email}</Muted> : null}
      <Notice text={err} />
      {orders && !orders.length ? <Muted style={{ marginBottom: 12 }}>No orders or repairs yet.</Muted> : null}
      {(orders || []).map(o => (
        <View key={o.reference} style={card}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
            <Text style={{ fontWeight: '800', color: c.dark }}>{o.reference}</Text>
            <Pill text={nice(o.status)} tone={o.status === 'completed' ? 'ok' : o.status === 'cancelled' ? 'bad' : 'info'} />
          </View>
          <Muted>{[KIND[o.kind] || nice(o.kind), o.seller_name, o.total_pence != null ? gbp(o.total_pence / 100) : null].filter(Boolean).join(' · ')}</Muted>
        </View>
      ))}
      <Button title="Sign out" kind="danger" busy={busy} onPress={() => run(async () => { await api.signOut(); setOrders(null); setStep('email'); await refresh(); })} />
    </Screen>
  );
}

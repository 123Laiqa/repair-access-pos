// SPT Manchester's trade app: browse by brand and model, basket, card checkout and orders, on SPT's own server.
import AsyncStorage from '@react-native-async-storage/async-storage';
import { StatusBar } from 'expo-status-bar';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { BackHandler, Image, KeyboardAvoidingView, Platform, Pressable, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { Contact, More, Orders, SignIn } from './src/account';
import * as alerts from './src/alerts';
import * as api from './src/api';
import { Basket, Checkout, Done } from './src/checkout';
import { addLine } from './src/rules';
import { Accessories, Home, ModelProducts, Models, Product } from './src/shop';
import { c, Icon } from './src/ui';

const TABS = [['home', 'Home'], ['orders', 'Orders'], ['basket', 'Basket'], ['more', 'More']];
const SCREENS = { home: Home, orders: Orders, basket: Basket, more: More, models: Models, products: ModelProducts, accessories: Accessories, product: Product, signin: SignIn, contact: Contact, checkout: Checkout, done: Done };
const TITLES = { models: p => p.brand.name, products: p => (p.brand ? p.brand.name : 'Parts'), accessories: () => 'Accessories', product: () => 'Item', signin: () => 'Your account', contact: () => 'Contact', checkout: () => 'Checkout', done: () => 'Order placed' };

export default function App() {
  const [ready, setReady] = useState(false); const [user, setUser] = useState(null); const [lines, setLinesNow] = useState([]);
  const [tab, setTabNow] = useState('home'); const [stack, setStack] = useState([]); const [toast, setToast] = useState(null);
  const timer = useRef(null);
  const say = t => { setToast(t); clearTimeout(timer.current); timer.current = setTimeout(() => setToast(null), 2600); };
  const setTab = t => { setStack([]); setTabNow(t); };
  const open = (name, props = {}, instead) => setStack(s => [...(instead ? [] : s), { name, props, key: Date.now() + Math.random() }]);
  const back = () => setStack(s => s.slice(0, -1));
  const setLines = useCallback(v => setLinesNow(old => { const n = typeof v === 'function' ? v(old) : v; AsyncStorage.setItem('spt.basket', JSON.stringify(n)).catch(() => {}); return n; }), []);

  useEffect(() => {
    api.whenSignedOut(() => { setUser(null); say('Please sign in again.'); });
    (async () => {
      const [u, b] = await Promise.all([api.restore().catch(() => null), AsyncStorage.getItem('spt.basket').catch(() => null)]);
      setUser(u); try { if (b) setLinesNow(JSON.parse(b)); } catch (e) { /* start empty */ }
      setReady(true);
      if (u) api.me().then(x => x && setUser(x)).catch(() => {});
    })();
    return () => clearTimeout(timer.current);
  }, []);
  useEffect(() => {
    const h = BackHandler.addEventListener('hardwareBackPress', () => { if (stack.length) { back(); return true; } if (tab !== 'home') { setTab('home'); return true; } return false; });
    return () => h.remove();
  }, [stack.length, tab]);

  const add = (p, n = 1) => {
    if (!user) return open('signin');
    const had = (lines.find(l => l.product._id === p._id) || {}).qty || 0, next = addLine(lines, p, n), got = (next.find(l => l.product._id === p._id) || {}).qty || 0;
    setLines(next); say(got - had < n ? 'Only ' + got + ' in stock. Your basket has them all.' : 'Added to your basket');
  };
  const userId = user && user._id;
  useEffect(() => { if (userId) alerts.start(); }, [userId]);
  useEffect(() => { if (ready) return alerts.whenTapped(async id => { const p = await api.fresh({ _id: id }); if (p) open('product', { product: p }); }); }, [ready]);
  const signedIn = u => { setUser(u); back(); say('Signed in'); };
  const signOut = async () => { await alerts.unlink(); await api.forget(); setUser(null); say('Signed out'); };
  if (!ready) return <View style={{ flex: 1, backgroundColor: '#fff' }} />;

  const top = stack[stack.length - 1], count = lines.reduce((n, l) => n + l.qty, 0);
  const shared = { open, setTab, user, lines, setLines, add, signedIn: !!user, signOut };
  // Earlier screens stay alive underneath, so going back is instant and keeps its place. Checkout needs a signed-in customer.
  const pages = [{ name: tab, props: {}, key: tab }, ...stack].filter(p => p.name !== 'checkout' || user);
  return (
    <SafeAreaProvider>
      <StatusBar style="dark" />
      <SafeAreaView edges={['top', 'left', 'right', 'bottom']} style={{ flex: 1, backgroundColor: '#fff' }}>
        <View style={{ height: 56, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 8, borderBottomWidth: 1, borderBottomColor: c.line }}>
          {top ? <Pressable accessibilityRole="button" accessibilityLabel="Back" onPress={back} style={{ width: 48, height: 48, alignItems: 'center', justifyContent: 'center' }}><Icon n="back" /></Pressable>
            : <Image source={require('./assets/logo.png')} style={{ width: 88, height: 38, marginLeft: 8 }} resizeMode="contain" accessibilityLabel="SPT, Smart Parts Trader" />}
          <Text numberOfLines={1} style={{ flex: 1, fontSize: 17, fontWeight: '700', color: c.ink }}>{top ? TITLES[top.name](top.props) : ''}</Text>
          <Pressable accessibilityRole="button" accessibilityLabel={'Basket, ' + count + ' items'} onPress={() => setTab('basket')} style={{ width: 48, height: 48, alignItems: 'center', justifyContent: 'center' }}>
            <Icon n="basket" size={26} />{count ? <View style={{ position: 'absolute', top: 3, right: 1, minWidth: 20, height: 20, borderRadius: 10, backgroundColor: c.brand, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 5 }}><Text style={{ color: '#fff', fontSize: 12, fontWeight: '800' }}>{count}</Text></View> : null}
          </Pressable>
        </View>
        <KeyboardAvoidingView style={{ flex: 1, backgroundColor: c.bg }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
          {pages.map((p, i) => { const S = SCREENS[p.name], on = i === pages.length - 1; return <View key={p.key} style={{ flex: 1, display: on ? 'flex' : 'none' }}><S {...shared} {...p.props} {...(p.name === 'signin' ? { signedIn } : null)} /></View>; })}
        </KeyboardAvoidingView>
        {toast ? <View pointerEvents="none" accessibilityLiveRegion="polite" style={{ position: 'absolute', left: 20, right: 20, top: 66, backgroundColor: c.ink, borderRadius: 12, padding: 14 }}><Text style={{ color: '#fff', textAlign: 'center', fontWeight: '600' }}>{toast}</Text></View> : null}
        <View accessibilityRole="tablist" style={{ flexDirection: 'row', borderTopWidth: 1, borderTopColor: c.line, backgroundColor: '#fff' }}>
          {TABS.map(([k, t]) => { const on = tab === k; return <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: on }} accessibilityLabel={t} onPress={() => setTab(k)} style={{ flex: 1, height: 58, alignItems: 'center', justifyContent: 'center', gap: 3 }}><Icon n={k} size={23} color={on ? c.brand : '#8492a6'} /><Text style={{ fontSize: 12, fontWeight: '700', color: on ? c.brand : '#66758a' }}>{t}</Text></Pressable>; })}
        </View>
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

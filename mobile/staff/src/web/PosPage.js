import React, { useCallback, useEffect, useImperativeHandle, useRef, useState } from 'react';
import { ActivityIndicator, BackHandler, Platform, View } from 'react-native';
import { WebView } from 'react-native-webview';
import * as api from '../api';
import { Bad, Btn, Muted, c } from '../full/kit';

// One page of the shop's own POS inside the app. The app swaps its sign-in for a pass that works once (POST /web-pass) and sends it in a
// header, never in the address. The page's session ends when this phone is signed out. Only the shop's POS opens here; other links open outside.
const host = u => (String(u).match(/^https?:\/\/([^/?#]+)/) || [])[1];
const pathOf = u => String(u).replace(/^https?:\/\/[^/?#]+/, '').split(/[?#]/)[0].replace(/(.)\/$/, '$1') || '/';

export default function PosPage({ to, onBack, onPath, onError, ref }) {
  const [src, setSrc] = useState(null), [err, setErr] = useState(null), web = useRef(null), can = useRef(false), again = useRef(0), alive = useRef(true);
  const open = useCallback(async () => {
    setErr(null); setSrc(null); can.current = false;
    try { const p = await api.webPass(to); if (alive.current) setSrc({ uri: api.getServer() + p.open, headers: { [p.header]: p.pass } }); }
    catch (e) { if (onError) onError(e); if (alive.current) setErr(e.message); }
  }, [to, onError]);
  useEffect(() => { alive.current = true; open(); return () => { alive.current = false; }; }, [open]);
  const back = useCallback(() => { if (can.current && web.current) { web.current.goBack(); return true; } return onBack ? onBack() !== false : false; }, [onBack]);
  useEffect(() => { const h = BackHandler.addEventListener('hardwareBackPress', back); return () => h.remove(); }, [back]);
  useImperativeHandle(ref, () => ({ back, run: js => web.current && web.current.injectJavaScript(js + ';true;') }), [back]);
  const ended = () => { if (again.current++ < 1) open(); else { setSrc(null); setErr('This page has closed. Open it again.'); } };
  if (err) return <View style={{ padding: 16 }}><Bad t={err} /><Btn t="Try again" kind="light" on={() => { again.current = 0; open(); }} /></View>;
  if (!src) return <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: 12 }}><ActivityIndicator color={c.deep} size="large" /><Muted>Opening…</Muted></View>;
  return <WebView ref={web} source={src} style={{ flex: 1, backgroundColor: c.bg }} originWhitelist={['https://*', 'http://*', 'about:*', 'blob:*', 'data:*']}
    applicationNameForUserAgent="RepairAccessApp" sharedCookiesEnabled domStorageEnabled setSupportMultipleWindows={false} allowsInlineMediaPlayback mediaPlaybackRequiresUserAction={false}
    mediaCapturePermissionGrantType="grantIfSameHostElsePrompt" allowsBackForwardNavigationGestures startInLoadingState
    renderLoading={() => <View style={{ position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, alignItems: 'center', justifyContent: 'center', backgroundColor: c.bg }}><ActivityIndicator color={c.deep} size="large" /></View>}
    onShouldStartLoadWithRequest={r => {
      if (r.isTopFrame === false || !/^https?:/.test(r.url) || host(r.url) === host(api.getServer())) return true;
      require('react-native').Linking.openURL(r.url).catch(() => {}); return false;
    }}
    onNavigationStateChange={n => {
      can.current = n.canGoBack; const p = pathOf(n.url);
      if (host(n.url) !== host(api.getServer())) return;
      if (/^(\/auth)?\/login$/.test(p)) return ended();
      if (!n.loading && !/app-open$/.test(p)) again.current = 0;
      if (onPath) onPath(p);
    }}
    onHttpError={e => { if (e.nativeEvent.statusCode === 401) ended(); }}
    onError={() => { setSrc(null); setErr('Cannot reach the POS. Check your connection.'); }}
    onContentProcessDidTerminate={open} onRenderProcessGone={() => { open(); return true; }} webviewDebuggingEnabled={false}
    bounces={Platform.OS === 'ios'} />;
}

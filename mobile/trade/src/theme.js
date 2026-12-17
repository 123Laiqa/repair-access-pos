import { cfg } from './config';
// Same palette as the Repair Access POS web app; the standalone build takes its supplier's colours.
export const c = {
  brand: cfg.brand.primary, brandDark: cfg.brand.dark, dark: '#122c49', ink: '#213c59', muted: '#71839b', sky: cfg.brand.tint, sky2: '#f6faff',
  stroke: '#dce8f4', paper: '#ffffff', bg: '#f4f8fd', ok: '#21804c', okBg: '#e4f7ed', warn: '#94680f', warnBg: '#fff4df', bad: '#ac3030', badBg: '#ffe9e9',
};
export const card = { backgroundColor: c.paper, borderColor: c.stroke, borderWidth: 1, borderRadius: 16, padding: 16, marginBottom: 14,
  shadowColor: '#1e4476', shadowOpacity: 0.06, shadowRadius: 16, shadowOffset: { width: 0, height: 6 }, elevation: 1 };
export const money = p => (p == null ? '—' : '£' + (p / 100).toFixed(2));

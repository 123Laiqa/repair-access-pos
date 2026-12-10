import { cfg } from './config';
// Repair Access storefront palette; a branded build swaps the brand colours only.
export const c = {
  brand: cfg.brand.primary, brandDark: cfg.brand.dark, sky: cfg.brand.tint, dark: '#122c49', ink: '#213c59', muted: '#71839b', sky2: '#f6faff',
  stroke: '#dce8f4', paper: '#ffffff', bg: '#f4f8fd', ok: '#21804c', okBg: '#e4f7ed', warn: '#94680f', warnBg: '#fff4df', bad: '#ac3030', badBg: '#ffe9e9',
};
export const card = { backgroundColor: c.paper, borderColor: c.stroke, borderWidth: 1, borderRadius: 16, padding: 16, marginBottom: 12 };
export const gbp = pounds => (pounds == null ? '—' : '£' + Number(pounds).toFixed(2));

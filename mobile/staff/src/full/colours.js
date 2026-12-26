import { c as base } from '../theme';

// Colours come from ../theme, with a darker grey so small text is easy to read. look.js changes them to the shop's layout.
export const c = { ...base, muted: '#5d7188', line: '#eaf0f6', deep: '#125fb5', bar: '#ffffff', barInk: base.dark, accent: base.brandDark, accentInk: '#ffffff', softLine: '#d9e9fc' };

// A layout's look is [top bar, main button, links, page]. How the POS works out readable text colours: pos/app/Support/RaLayoutLook.php.
const rgb = h => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16));
const mix = (a, b, n) => '#' + rgb(a).map((v, i) => Math.round(v * (1 - n) + rgb(b)[i] * n).toString(16).padStart(2, '0')).join('');
const light = h => { const [r, g, b] = rgb(h).map(v => ((v /= 255) <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
export const ink = h => (1.05 / (light(h) + 0.05) >= 4.5 ? '#ffffff' : '#14181d');
const OWN = { ...c };
export function setLook([bar, accent, link, page] = []) {
  if (!bar) return Object.assign(c, OWN);
  return Object.assign(c, { bar, barInk: ink(bar), accent, accentInk: ink(accent), brand: link, brandDark: link, deep: link, sky: mix(link, '#ffffff', 0.88), softLine: mix(link, '#ffffff', 0.76), bg: page });
}
// The colours of a shop with its own customer app, from its old dashboard.
export const DASH_LOOK = ['#ffffff', '#c2410c', '#b23a0a', '#fbf6f2'];
export const view = { land: false }; // is the phone held sideways?

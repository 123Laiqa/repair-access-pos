import text from './pages.data';
import ownerText from './owner.data';
import detailText from './details.data';

export const GROUPS = [['sales', 'Sales and till', 'cart'], ['repairs', 'Repairs', 'tool'], ['prices', 'Prices', 'tag'], ['stock', 'Stock and buying', 'box'], ['cust', 'Customers', 'user'],
  ['reports', 'Reports', 'bars'], ['conn', 'Connectors', 'plug'], ['mkt', 'Marketing', 'horn'], ['msg', 'Messages', 'chat'], ['web', 'Website and delivery', 'globe'], ['staff', 'Staff', 'team'],
  ['cat', 'Catalogue', 'grid'], ['trade', 'Trade', 'swap'], ['whole', 'Wholesale', 'truck'], ['corp', 'Company repairs', 'case'], ['set', 'Settings', 'gear'], ['acc', 'Account and help', 'help']];
export const groupName = k => (GROUPS.find(g => g[0] === k) || [0, 'Home'])[1];

const cut = (s, by) => { const i = s.indexOf(by); return i < 0 ? [s, ''] : [s.slice(0, i), s.slice(i + by.length)]; };
const field = x => { const [l, v] = cut(x, '='); return { l, v }; };
const listRow = x => { const p = x.split('~'); return p.length === 2 ? { n: p[0], s: '', p: p[1], c: 'i' } : { n: p[0], s: p[1] || '', p: p[2] || '', c: p[3] || 'i' }; };

function block(line) {
  const k = line[0], parts = line.slice(2).split('|');
  if (k === 's') return { k, items: line.slice(2).split(';').map(x => { const [l, v] = cut(x, '='); const [n, h] = cut(v, '~'); return { l, v: n, h }; }) };
  if (k === 'n') return { k, t: line.slice(2) };
  if (k === 'c') { const [c, a] = line.slice(2).split(' '); return { k, c, a }; }
  if (k === 'b') return { k, items: parts.map(x => { const [t, d] = cut(x, '>'); return { t, d }; }) };
  const head = parts.shift();
  if (k === 'f' || k === 'a') { const [t, b, d] = head.split('>'); return { k, t, b, d, fields: parts.filter(Boolean).map(field) }; }
  if (k === 'l') { const [t, a] = cut(head, '::'); return { k, t, acts: a.split(',').filter(Boolean).map(x => { const [n, r] = cut(x, '='); return { t: n, r }; }), rows: parts.map(listRow) }; }
  if (k === 'w') return { k, t: head, rows: parts.map(x => { const [n, on, h] = x.split('~'); return { n, on: on === '1', h }; }) };
  if (k === 'k') return { k, t: head, rows: parts.map(x => cut(x, '=')) };
  if (k === 'h') return { k, t: head, rows: parts.map(x => { const [l, v] = cut(x, '='); const [p, s] = cut(v, '~'); return { l, p: +p, s }; }) };
  if (k === 'g' || k === 'e') return { k, t: head, cols: parts.shift().split(';'), rows: parts.map(r => r.split(';')) };
  throw new Error('Unknown line in pages.data: ' + line);
}

function read(src) {
  const pages = {}, order = [];
  src.trim().split('\n').forEach(line => {
    if (line[0] === '@') { const [id, name, group, state, why] = line.slice(1).split('|'); pages[id] = { id, name, group, state, why, blocks: [] }; order.push(id); }
    else pages[order[order.length - 1]].blocks.push(block(line));
  });
  return [pages, order];
}

export const [PAGES, ORDER] = read(text);
export const OWNER = new Set(ownerText.trim().split(/\s+/));
const [DETAILS, DETAIL_KEYS] = read(detailText);
// The blocks shown when a line of a page is opened: the entry for that line, or the one for the whole page.
export const detail = (page, name) => DETAILS[DETAIL_KEYS.find(k => { const [p, n] = k.split('#'); return n && p === page && name.startsWith(n); })] || DETAILS[page];

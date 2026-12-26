import LAYOUTS from './layouts.data';
import { K } from './kind';
import { DASH_LOOK, ink, setLook } from './colours';

// The layout chosen in the web POS, brought to the phone: its button order, first page and colours. The Simple layout keeps our own.
export { ink };
export const paint = key => setLook(layout(key).look);
// The layout of a shop with its own customer app: the sections of its old dashboard first, in that dashboard's colours.
const DASH = { key: 'dashboard', n: 'Your dashboard', s: 'Orders, approvals and prices first, like your old dashboard.', type: 'any', look: DASH_LOOK, menu: ['overview', 'd-orders', 'd-approvals', 'prices'], start: 'overview', home: ['needs', 'orders', 'approve', 'pricenews', 'buttons', 'figures'] };
export const ownLayout = () => (K.dash ? 'dashboard' : 'standard');
export const layout = key => (key === 'dashboard' ? DASH : null) || LAYOUTS.find(l => l.key === key) || LAYOUTS[0];
// A shop without repairs is only offered the layouts made for selling.
export const layouts = () => [...(K.dash ? [DASH] : []), ...LAYOUTS].filter(l => K.rep || l.type !== 'repair');

const PAGE = { 'd-orders': ['ra.spt.orders', 'Orders', 'cart'], 'd-approvals': ['ra.spt.business-verification', 'Approvals', 'tick'], overview: ['ra.pos', 'Home', 'home'], checkout: ['ra.checkout', 'New sale', 'cart'], repairs: ['ra.repairs', 'Repairs', 'tool'], stock: ['ra.products', 'Stock', 'box'], deal: ['deal', 'Buy and sell', 'swap'], prices: ['prices', 'Prices', 'tag'],
  'page-book': ['ra.fast_repair', 'Book', 'cal'], 'page-board': ['ra.repair_board', 'Board', 'grid'], 'page-customers': ['ra.customers', 'Customers', 'user'], 'page-returns': ['ra.returns.index', 'Returns', 'back'], 'page-invoices': ['ra.invoices.index', 'Bills', 'card'], 'page-purchase': ['ra.po.index', 'Orders', 'truck'], 'page-reports': ['ra.reports', 'Reports', 'bars'] };
const firstPrices = () => (K.rep ? 'ra.grid.repairs' : K.parts ? 'ra.grid.parts' : K.phones ? 'ra.grid.devices' : 'ra.grid.accessories');
const REP = ['repairs', 'page-book', 'page-board'];
// Four buttons and Menu. Home is always one of them.
export function tabs(key) {
  const l = layout(key), own = K.rep ? ['overview', 'repairs', K.phones ? 'deal' : 'checkout', 'stock'] : ['overview', K.phones ? 'deal' : 'checkout', 'prices', 'stock'];
  const menu = l.menu.length ? l.menu.filter(m => PAGE[m] && (K.rep || !REP.includes(m)) && !(m === 'page-customers' && K.dash && !K.more.cust)) : own, four = menu.slice(0, 4);
  if (!four.includes('overview')) four.splice(menu.includes('overview') ? 3 : 0, menu.includes('overview') ? 1 : 0, 'overview');
  return four.slice(0, 4).map(m => (m === 'prices' ? [firstPrices(), ...PAGE.prices.slice(1)] : PAGE[m])).concat([['ra.all-pages', 'Menu', 'menu']]);
}
export const startPage = key => { const s = layout(key).start; return s === 'checkout' ? 'ra.checkout' : s === 'repairs' && K.rep ? 'ra.repairs' : 'ra.pos'; };
export { firstPrices };

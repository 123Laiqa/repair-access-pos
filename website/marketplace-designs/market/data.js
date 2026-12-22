// Shared sample data and helpers for the Repair Access marketplace design previews.
// Shops, phones, prices and ratings are sample data only.
window.RA = (() => {
  const sellers = [
    { id: 0, name: 'Kestrel Mobile', town: 'Leeds', rating: 4.9, reviews: 812, years: 6 },
    { id: 1, name: 'Brightfix Repairs', town: 'Manchester', rating: 4.8, reviews: 1290, years: 9 },
    { id: 2, name: 'Oakline Phones', town: 'Bolton', rating: 4.7, reviews: 433, years: 4 },
    { id: 3, name: 'Tidewater Tech', town: 'Bristol', rating: 4.8, reviews: 655, years: 7 },
    { id: 4, name: 'Halo Device Care', town: 'Glasgow', rating: 4.6, reviews: 298, years: 3 },
    { id: 5, name: 'Pendle Phone Care', town: 'Burnley', rating: 4.9, reviews: 377, years: 5 }
  ];
  [[53.80, -1.55], [53.48, -2.24], [53.58, -2.43], [51.45, -2.59], [55.86, -4.25], [53.79, -2.24]].forEach(([lat, lng], i) => Object.assign(sellers[i], { lat, lng }));
  const grades = [
    { name: 'Like new', short: 'A+', note: 'No visible marks. Battery 90% or more.', f: 1.12, bat: '90%+' },
    { name: 'Very good', short: 'A', note: 'Faint marks only seen up close. Screen scratch-free.', f: 1, bat: '85%+' },
    { name: 'Good', short: 'B', note: 'Light marks at arm\u2019s length. Screen scratch-free.', f: 0.9, bat: '85%+' },
    { name: 'Fair', short: 'C', note: 'Visible wear on the body. Works perfectly.', f: 0.8, bat: '80%+' }
  ];
  const products = [
    { id: 'iphone-15-pro', name: 'iPhone 15 Pro', brand: 'Apple', type: 'phone', base: 629, newPrice: 999, cam: 'apple3', storage: [128, 256, 512], colors: [['Natural', '#c9c2b6'], ['Black', '#3d4046'], ['White', '#e8e6e1'], ['Blue', '#3c4a5e']], rating: 4.7, reviews: 1284 },
    { id: 'iphone-15', name: 'iPhone 15', brand: 'Apple', type: 'phone', base: 479, newPrice: 799, cam: 'apple2', storage: [128, 256, 512], colors: [['Pink', '#f3cfd6'], ['Green', '#d3e5cc'], ['Blue', '#c6d9e8'], ['Black', '#2e3034']], rating: 4.7, reviews: 2210 },
    { id: 'iphone-14', name: 'iPhone 14', brand: 'Apple', type: 'phone', base: 369, newPrice: 699, cam: 'apple2', storage: [128, 256], colors: [['Purple', '#d9cde6'], ['Midnight', '#262b33'], ['Starlight', '#efe9e0'], ['Red', '#c8202f']], rating: 4.6, reviews: 3104 },
    { id: 'iphone-13', name: 'iPhone 13', brand: 'Apple', type: 'phone', base: 279, newPrice: 599, cam: 'apple2', storage: [128, 256], colors: [['Pink', '#f6d6d8'], ['Blue', '#2d5677'], ['Midnight', '#22262c'], ['Green', '#3a4d40']], rating: 4.6, reviews: 4877 },
    { id: 'galaxy-s24', name: 'Galaxy S24', brand: 'Samsung', type: 'phone', base: 439, newPrice: 799, cam: 'samsung', storage: [128, 256], colors: [['Violet', '#cfc6e8'], ['Onyx', '#2a2c30'], ['Amber', '#f2dfb0'], ['Grey', '#b9bcc0']], rating: 4.6, reviews: 902 },
    { id: 'galaxy-a54', name: 'Galaxy A54', brand: 'Samsung', type: 'phone', base: 169, newPrice: 449, cam: 'samsung', storage: [128, 256], colors: [['Lime', '#d9edb0'], ['Graphite', '#33363b'], ['Violet', '#d5cbe6']], rating: 4.5, reviews: 1388 },
    { id: 'pixel-8', name: 'Pixel 8', brand: 'Google', type: 'phone', base: 309, newPrice: 699, cam: 'pixel', storage: [128, 256], colors: [['Hazel', '#9aa597'], ['Obsidian', '#25272b'], ['Rose', '#f0cbc4']], rating: 4.5, reviews: 640 },
    { id: 'ipad-10', name: 'iPad 10th gen', brand: 'Apple', type: 'tablet', base: 249, newPrice: 349, cam: 'tablet', storage: [64, 256], colors: [['Blue', '#a9c6e6'], ['Pink', '#efc3cf'], ['Yellow', '#f2df8a'], ['Silver', '#dcdee0']], rating: 4.7, reviews: 711 }
  ];
  const storageAdd = [0, 60, 140];

  function offers(p, gi, st = 0) {
    const pi = products.indexOf(p);
    const out = [];
    sellers.forEach((s, si) => {
      if ((pi + gi + si) % 5 >= 3) return;
      const price = Math.round(p.base * grades[gi].f + storageAdd[st] + ((si * 7 + pi * 3) % 19) - 8) - 0.01;
      out.push({
        key: [p.id, gi, si, st].join('|'), p, gi, st, seller: s, price,
        warranty: si % 2 ? 24 : 12,
        delivery: si < 3 ? 'Next day' : '2 to 3 days',
        battery: gi === 0 && si % 2 === 0 ? 'New battery' : grades[gi].bat,
        collect: si === 0 || si === 2
      });
    });
    return out.sort((a, b) => a.price - b.price);
  }
  const from = p => Math.min(...grades.map((g, gi) => offers(p, gi)[0].price));
  const sellerCount = p => new Set(grades.flatMap((g, gi) => offers(p, gi).map(o => o.seller.id))).size;
  const find = id => products.find(p => p.id === id);
  function byKey(k) {
    const [id, gi, si, st] = k.split('|');
    const p = find(id);
    return p && offers(p, +gi, +st).find(o => o.seller.id === +si);
  }

  const lists = {
    phones: ['Refurbished phones', p => p.type === 'phone'],
    apple: ['Refurbished iPhones', p => p.brand === 'Apple' && p.type === 'phone'],
    samsung: ['Refurbished Samsung', p => p.brand === 'Samsung'],
    google: ['Refurbished Google Pixel', p => p.brand === 'Google'],
    tablets: ['Refurbished tablets', p => p.type === 'tablet'],
    under300: ['Phones under \u00a3300', p => p.type === 'phone' && from(p) < 300],
    deals: ['Today\u2019s best deals', () => true]
  };
  const list = k => { const [title, f] = lists[k] || lists.deals; return { title, items: products.filter(f) }; };

  function route() {
    const h = (location.hash || '#home').slice(1);
    if (h.startsWith('p-') && find(h.slice(2))) return { view: 'product', p: find(h.slice(2)) };
    if (['cart', 'checkout', 'done', 'shops', 'sell', 'account'].includes(h)) return { view: h };
    if (/^s-\d+$/.test(h) && sellers[+h.slice(2)]) return { view: 'shop', s: sellers[+h.slice(2)] };
    if (lists[h]) return { view: 'list', key: h };
    return { view: 'home' };
  }

  let ns = 'ra';
  const mem = {};
  const load = () => { try { return JSON.parse(localStorage.getItem(ns + '-cart') || '[]'); } catch (e) { return mem[ns] || []; } };
  const save = c => { mem[ns] = c; try { localStorage.setItem(ns + '-cart', JSON.stringify(c)); } catch (e) {} };
  const cart = {
    items: () => load().map(i => ({ ...i, o: byKey(i.key) })).filter(i => i.o),
    add(key, ci = 0) { const c = load(); const f = c.find(i => i.key === key && i.ci === ci); f ? f.qty++ : c.push({ key, ci, qty: 1 }); save(c); },
    set(n, qty) { const c = load(); qty > 0 ? c[n].qty = qty : c.splice(n, 1); save(c); },
    clear: () => save([]),
    count: () => load().reduce((a, i) => a + i.qty, 0),
    total: () => cart.items().reduce((a, i) => a + i.o.price * i.qty, 0)
  };

  let gid = 0;
  function phone(p, ci = 0, h = 150) {
    const c = p.colors[ci][1], id = 'g' + (++gid);
    if (p.type === 'tablet') {
      return `<svg viewBox="0 0 220 170" height="${h}" role="img" aria-label="${p.name}"><defs><linearGradient id="${id}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${c}"/><stop offset="1" stop-color="#1b1d22"/></linearGradient></defs><rect x="8" y="8" width="150" height="112" rx="12" fill="${c}" stroke="rgba(0,0,0,.15)"/><rect x="18" y="18" width="16" height="16" rx="5" fill="rgba(0,0,0,.25)"/><rect x="58" y="44" width="156" height="118" rx="12" fill="#16181c"/><rect x="66" y="52" width="140" height="102" rx="6" fill="url(#${id})"/></svg>`;
    }
    const cams = {
      apple3: `<rect x="12" y="16" width="38" height="38" rx="10" fill="rgba(0,0,0,.18)"/><circle cx="23" cy="27" r="7" fill="#1b1c20"/><circle cx="23" cy="44" r="7" fill="#1b1c20"/><circle cx="39" cy="35" r="7" fill="#1b1c20"/>`,
      apple2: `<rect x="12" y="16" width="32" height="34" rx="9" fill="rgba(0,0,0,.14)"/><circle cx="22" cy="26" r="6" fill="#1b1c20"/><circle cx="34" cy="40" r="6" fill="#1b1c20"/>`,
      samsung: `<circle cx="22" cy="24" r="7" fill="#1b1c20"/><circle cx="22" cy="42" r="7" fill="#1b1c20"/><circle cx="22" cy="60" r="7" fill="#1b1c20"/>`,
      pixel: `<rect x="6" y="34" width="80" height="18" rx="9" fill="#1d1f23"/><circle cx="26" cy="43" r="5" fill="#3a3d44"/><circle cx="42" cy="43" r="5" fill="#3a3d44"/>`
    };
    return `<svg viewBox="0 0 140 196" height="${h}" role="img" aria-label="${p.name}"><defs><linearGradient id="${id}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${c}"/><stop offset=".55" stop-color="#2a2f3a"/><stop offset="1" stop-color="#0f1115"/></linearGradient></defs><rect x="6" y="6" width="80" height="172" rx="16" fill="${c}" stroke="rgba(0,0,0,.15)"/>${cams[p.cam]}<rect x="52" y="18" width="82" height="174" rx="16" fill="#121317"/><rect x="57" y="23" width="72" height="164" rx="12" fill="url(#${id})"/><rect x="80" y="29" width="26" height="7" rx="3.5" fill="#121317"/></svg>`;
  }
  const money = n => '\u00a3' + n.toFixed(2);
  const stars = r => '\u2605'.repeat(Math.round(r)) + '\u2606'.repeat(5 - Math.round(r));

  return {
    sellers, grades, products, offers, from, sellerCount, find, byKey, list, route, cart, phone, money, stars,
    use(name) { ns = name; }
  };
})();

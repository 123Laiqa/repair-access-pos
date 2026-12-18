/* Mock API layer — MOCK, not connected.
 * Each method is named after the live endpoint it stands in for, so wiring
 * it to the real backend later is a one-function swap. Nothing here makes a
 * network request; no orders, payments or stock changes leave the browser.
 */
(function () {
  const D = window.SPT_DATA;
  const norm = (s) => (s || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

  const settings = {
    get latency() { return Number(localStorage.getItem('spt.latency') ?? 450); },
    get failNext() { return localStorage.getItem('spt.fail') === '1'; },
  };

  async function call(endpoint, fn) {
    await sleep(settings.latency);
    if (settings.failNext) {
      localStorage.removeItem('spt.fail');
      const e = new Error(`Mock ${endpoint} failed (simulated error)`);
      e.endpoint = endpoint;
      throw e;
    }
    return fn();
  }

  // Longest model name contained in the query wins, so "iPhone 14 Pro Max"
  // never falls back to "iPhone 14 Pro" or "iPhone 14".
  function detectModel(q) {
    const nq = ' ' + norm(q) + ' ';
    let best = null;
    D.models.forEach((m) => {
      const nm = ' ' + norm(m.name) + ' ';
      const alt = ' ' + norm(m.name.replace(/^(iPhone|Galaxy|Pixel) /, '')) + ' ';
      const hit = nq.includes(nm) ? nm : (m.brand !== 'apple' && nq.includes(alt) ? alt : null);
      if (hit && (!best || hit.length > best.len)) best = { model: m, len: hit.length, matched: hit.trim() };
    });
    return best;
  }

  function categoryFor(dept, id) {
    return (dept === 'parts' ? D.partCategories : dept === 'phones' ? D.phoneCategories : D.accessoryCategories).find((c) => c.id === id);
  }

  function searchSync(dept, q, opts = {}) {
    let list = D.products.filter((p) => p.dept === dept);
    const det = q ? detectModel(q) : null;
    let rest = norm(q);
    if (det) {
      list = list.filter((p) => p.models.includes(det.model.id));
      rest = norm(rest.replace(det.matched, ''));
      // Drop the brand word too ("apple iphone 14 pro max", "samsung s23").
      const brand = D.brands.find((b) => b.id === det.model.brand);
      rest = norm((' ' + rest + ' ').replace(' ' + norm(brand.name) + ' ', ' '));
    }
    if (rest) {
      const words = rest.split(' ').filter(Boolean);
      list = list.filter((p) => {
        const cat = categoryFor(p.dept, p.category);
        const hay = norm([p.name, p.baseSku, cat && cat.name, p.category, ...p.variants.map((v) => v.sku + ' ' + v.grade), ...p.models.map((id) => D.models.find((m) => m.id === id).name)].join(' '));
        return words.every((w) => hay.includes(w) || (w.endsWith('s') && hay.includes(w.slice(0, -1))));
      });
    }
    if (opts.category) list = list.filter((p) => p.category === opts.category);
    if (opts.brand) list = list.filter((p) => p.models.some((id) => D.models.find((m) => m.id === id).brand === opts.brand));
    if (opts.model) list = list.filter((p) => p.models.includes(opts.model));
    if (opts.inStock) list = list.filter((p) => p.variants.some((v) => v.stock > 0));
    return { products: list, model: det ? det.model : null };
  }

  const API = {
    detectModel,
    categoryFor,
    // GET /website/catalog/search/nav — grouped suggestions (sync for snappy typeahead)
    suggest(dept, q) {
      const nq = norm(q);
      if (nq.length < 2) return { models: [], categories: [], products: [] };
      const det = detectModel(q);
      const models = D.models.filter((m) => norm(m.name).includes(nq) || nq.includes(norm(m.name)) || (det && det.model.id === m.id))
        .sort((a, b) => (det && a.id === det.model.id ? -1 : 0) - (det && b.id === det.model.id ? -1 : 0))
        .slice(0, 5);
      const cats = (dept === 'parts' ? D.partCategories : dept === 'phones' ? D.phoneCategories : D.accessoryCategories)
        .filter((c) => nq.split(' ').some((w) => w.length > 2 && norm(c.name).includes(w.replace(/s$/, ''))))
        .slice(0, 3);
      const products = searchSync(dept, q).products.slice(0, 5);
      return { models, categories: cats, products };
    },
    // GET /website/catalog/products  |  /website/catalog/accessories
    search: (dept, q, opts) => call(dept === 'parts' ? '/website/catalog/products' : dept === 'phones' ? '/website/catalog/phones' : '/website/catalog/accessories', () => searchSync(dept, q, opts)),
    product: (id) => call('/website/catalog/products/:id', () => {
      const p = D.products.find((x) => x.id === id);
      if (!p) throw Object.assign(new Error('Product not found'), { notFound: true });
      return p;
    }),
    findSku(sku) {
      const s = (sku || '').trim().toUpperCase();
      for (const p of D.products) {
        const v = p.variants.find((x) => x.sku === s);
        if (v) return { product: p, variant: v };
      }
      return null;
    },
    // GET /delivery-types
    deliveryTypes: () => call('/delivery-types', () => D.deliveryTypes),
    // GET /orders/user/:id
    orders: () => call('/orders/user/:id', () => D.sampleOrders),
    // POST /website/contact — MOCK: message is not sent
    contact: (body) => call('/website/contact', () => ({ ok: true, ref: 'MOCK-' + Date.now().toString().slice(-6), body })),
    // POST /user/register — MOCK: application is not submitted
    register: (body) => call('/user/register', () => ({ ok: true, body })),
  };

  window.SPT_API = API;
})();

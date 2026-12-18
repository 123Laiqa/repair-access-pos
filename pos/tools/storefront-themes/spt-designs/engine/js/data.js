/* SPT trade website preview — SAMPLE DATA ONLY.
 * Shapes follow the live site's catalogue calls (/website/catalog/*), but
 * every value here is made up. Nothing is read from or written to the
 * real backend.
 */
(function () {
  const brands = [
    { id: 'apple', name: 'Apple' },
    { id: 'samsung', name: 'Samsung' },
    { id: 'google', name: 'Google' },
  ];

  const models = [
    { id: 'iphone-15-pro-max', brand: 'apple', name: 'iPhone 15 Pro Max', year: 2023 },
    { id: 'iphone-15-pro', brand: 'apple', name: 'iPhone 15 Pro', year: 2023 },
    { id: 'iphone-15', brand: 'apple', name: 'iPhone 15', year: 2023 },
    { id: 'iphone-14-pro-max', brand: 'apple', name: 'iPhone 14 Pro Max', year: 2022 },
    { id: 'iphone-14-pro', brand: 'apple', name: 'iPhone 14 Pro', year: 2022 },
    { id: 'iphone-14', brand: 'apple', name: 'iPhone 14', year: 2022 },
    { id: 'iphone-13', brand: 'apple', name: 'iPhone 13', year: 2021 },
    { id: 'iphone-12', brand: 'apple', name: 'iPhone 12', year: 2020 },
    { id: 'galaxy-s24-ultra', brand: 'samsung', name: 'Galaxy S24 Ultra', year: 2024 },
    { id: 'galaxy-s23', brand: 'samsung', name: 'Galaxy S23', year: 2023 },
    { id: 'galaxy-a54', brand: 'samsung', name: 'Galaxy A54 5G', year: 2023 },
    { id: 'pixel-8-pro', brand: 'google', name: 'Pixel 8 Pro', year: 2023 },
    { id: 'pixel-8', brand: 'google', name: 'Pixel 8', year: 2023 },
  ];

  const partCategories = [
    { id: 'screens', name: 'Screens & LCDs', short: 'SCR', icon: 'screen' },
    { id: 'batteries', name: 'Batteries', short: 'BAT', icon: 'battery' },
    { id: 'charging-ports', name: 'Charging Ports', short: 'CHG', icon: 'port' },
    { id: 'back-glass', name: 'Back Glass & Housings', short: 'BKG', icon: 'back' },
    { id: 'cameras', name: 'Cameras', short: 'CAM', icon: 'camera' },
    { id: 'tools', name: 'Tools & Consumables', short: 'TLS', icon: 'tool' },
  ];

  const accessoryCategories = [
    { id: 'cases', name: 'Cases', icon: 'case', perModel: true, tint: '#8B5CF6' },
    { id: 'screen-protectors', name: 'Screen Protectors', icon: 'shield', perModel: true, tint: '#06B6D4' },
    { id: 'chargers', name: 'Chargers', icon: 'plug', tint: '#2563EB' },
    { id: 'cables', name: 'Cables', icon: 'cable', tint: '#38BDF8' },
    { id: 'power-banks', name: 'Power Banks', icon: 'battery', tint: '#059669' },
    { id: 'speakers', name: 'Speakers', icon: 'speaker', tint: '#EC4899' },
    { id: 'headphones', name: 'Headphones', icon: 'headphones', tint: '#F59E0B' },
  ];

  // Phones (handsets) for trade: one product per model, storage and condition as variants.
  const phoneCategories = [
    { id: 'iphone', name: 'Apple iPhone', icon: 'phone', brand: 'apple', tint: '#111827' },
    { id: 'galaxy', name: 'Samsung Galaxy', icon: 'phone', brand: 'samsung', tint: '#1D4ED8' },
    { id: 'pixel', name: 'Google Pixel', icon: 'phone', brand: 'google', tint: '#059669' },
  ];

  function code(m) {
    return m.id
      .replace('iphone-', 'IP')
      .replace('galaxy-', 'SG')
      .replace('pixel-', 'PX')
      .replace('-pro-max', 'PM')
      .replace('-pro', 'P')
      .replace('-ultra', 'U')
      .replace(/-/g, '')
      .toUpperCase();
  }

  // Deterministic pseudo-random so stock and prices stay stable between loads.
  function seeded(str) {
    let h = 2166136261;
    for (let i = 0; i < str.length; i++) {
      h ^= str.charCodeAt(i);
      h = Math.imul(h, 16777619);
    }
    return (h >>> 0) / 4294967295;
  }
  function stockFor(sku) {
    const r = seeded(sku + 'stock');
    if (r < 0.12) return 0;
    if (r < 0.3) return Math.ceil(r * 12);
    return 20 + Math.floor(r * 180);
  }
  const tierFactor = (m) => 0.55 + (m.year - 2019) * 0.12 + (/max|ultra/i.test(m.name) ? 0.18 : /pro/i.test(m.name) ? 0.1 : 0);

  const products = [];

  // ---------- Parts: one product per model and part type, grades as variants ----------
  const screenGrades = [
    { id: 'SVC', name: 'Service Pack (Genuine)', mult: 2.1 },
    { id: 'SOLED', name: 'Soft OLED', mult: 1.35 },
    { id: 'HOLED', name: 'Hard OLED', mult: 1.0 },
    { id: 'INC', name: 'Incell LCD', mult: 0.62 },
  ];
  const batteryGrades = [
    { id: 'STD', name: 'Standard Capacity', mult: 1 },
    { id: 'HC', name: 'High Capacity', mult: 1.25 },
  ];

  models.forEach((m) => {
    const c = code(m);
    const f = tierFactor(m);
    const brandName = brands.find((b) => b.id === m.brand).name;
    const isApple = m.brand === 'apple';

    products.push({
      id: `scr-${m.id}`,
      dept: 'parts',
      category: 'screens',
      models: [m.id],
      name: `${m.name} ${isApple ? 'OLED' : 'AMOLED'} Screen Assembly`,
      baseSku: `SPT-SCR-${c}`,
      desc: `Complete display and digitiser assembly for the ${brandName} ${m.name}. Pre-tested for touch, True Tone/brightness and dead pixels before dispatch. Frame not included unless stated.`,
      specs: { 'Part type': 'Display assembly', Connector: 'Original FPC', Tested: '100% pre-tested', Warranty: '12 months' },
      variants: screenGrades
        .filter((g) => isApple || g.id !== 'INC')
        .map((g) => ({
          sku: `SPT-SCR-${c}-${g.id}`,
          grade: g.name,
          basePrice: Math.round(68 * f * g.mult * 100) / 100,
        })),
    });

    products.push({
      id: `bat-${m.id}`,
      dept: 'parts',
      category: 'batteries',
      models: [m.id],
      name: `${m.name} Replacement Battery`,
      baseSku: `SPT-BAT-${c}`,
      desc: `Zero-cycle battery cell with BMS for the ${m.name}. Supplied with adhesive strips. ${isApple ? 'Note: battery health message may show without cell transfer.' : ''}`,
      specs: { Chemistry: 'Li-ion polymer', Cycles: '0', Adhesive: 'Included', Warranty: '6 months' },
      variants: batteryGrades.map((g) => ({
        sku: `SPT-BAT-${c}-${g.id}`,
        grade: g.name,
        basePrice: Math.round(11.5 * f * g.mult * 100) / 100,
      })),
    });

    products.push({
      id: `chg-${m.id}`,
      dept: 'parts',
      category: 'charging-ports',
      models: [m.id],
      name: `${m.name} Charging Port Flex`,
      baseSku: `SPT-CHG-${c}`,
      desc: `${isApple && m.year >= 2023 ? 'USB-C' : isApple ? 'Lightning' : 'USB-C'} charging port flex with microphone for the ${m.name}.`,
      specs: { Connector: isApple && m.year < 2023 ? 'Lightning' : 'USB-C', Includes: 'Mic + antenna contacts', Warranty: '6 months' },
      variants: [
        { sku: `SPT-CHG-${c}-OEM`, grade: 'OEM Pulled', basePrice: Math.round(14 * f * 100) / 100 },
        { sku: `SPT-CHG-${c}-AM`, grade: 'Aftermarket', basePrice: Math.round(7.2 * f * 100) / 100 },
      ],
    });

    products.push({
      id: `bkg-${m.id}`,
      dept: 'parts',
      category: 'back-glass',
      models: [m.id],
      name: `${m.name} Back Glass`,
      baseSku: `SPT-BKG-${c}`,
      desc: `Rear glass panel with pre-applied adhesive for the ${m.name}. Choose colour below.`,
      specs: { Adhesive: 'Pre-applied', 'Camera lens': 'Not included', Warranty: '3 months' },
      variants: ['Black', 'White', 'Blue'].map((col) => ({
        sku: `SPT-BKG-${c}-${col.slice(0, 3).toUpperCase()}`,
        grade: col,
        basePrice: Math.round(9.5 * f * 100) / 100,
      })),
    });

    if (m.year >= 2022) {
      products.push({
        id: `cam-${m.id}`,
        dept: 'parts',
        category: 'cameras',
        models: [m.id],
        name: `${m.name} Rear Camera Module`,
        baseSku: `SPT-CAM-${c}`,
        desc: `Main rear camera module for the ${m.name}. OEM pulled and tested.`,
        specs: { Type: 'Main rear module', Tested: 'Focus + OIS', Warranty: '6 months' },
        variants: [{ sku: `SPT-CAM-${c}-OEM`, grade: 'OEM Pulled', basePrice: Math.round(42 * f * 100) / 100 }],
      });
    }
  });

  // A shared part that fits more than one model (shows exact multi-model compatibility).
  products.push({
    id: 'scr-ip14-15-tray',
    dept: 'parts',
    category: 'tools',
    models: ['iphone-14', 'iphone-15'],
    name: 'SIM Tray Ejector & Screw Kit — iPhone 14 / 15',
    baseSku: 'SPT-TLS-IP14-15-KIT',
    desc: 'Pentalobe and tri-point screw set with SIM tray tool. Fits iPhone 14 and iPhone 15 only.',
    specs: { Contents: '42 screws + tool', Warranty: 'n/a' },
    variants: [{ sku: 'SPT-TLS-IP14-15-KIT', grade: 'Standard', basePrice: 3.2 }],
  });
  [
    ['SPT-TLS-OPEN-KIT', 'Precision Opening Tool Kit (22 pc)', 8.95],
    ['SPT-TLS-B7000-50', 'B-7000 Adhesive 50ml', 2.4],
    ['SPT-TLS-HEATPAD', 'LCD Separator Heat Pad', 21.5],
  ].forEach(([sku, name, price]) =>
    products.push({
      id: sku.toLowerCase(),
      dept: 'parts',
      category: 'tools',
      models: [],
      universal: true,
      name,
      baseSku: sku,
      desc: `${name}. Workbench essential for every repair counter.`,
      specs: { Fits: 'Universal' },
      variants: [{ sku, grade: 'Standard', basePrice: price }],
    })
  );

  // ---------- Accessories ----------
  const caseStyles = [
    ['CLR', 'Clear MagSafe Case', 3.6],
    ['SIL', 'Silicone Case', 2.9],
    ['ARM', 'Rugged Armour Case', 4.8],
  ];
  models.forEach((m) => {
    const c = code(m);
    caseStyles.forEach(([k, label, price]) => {
      if (k === 'CLR' && m.brand !== 'apple') label = 'Clear Shockproof Case';
      products.push({
        id: `case-${k}-${m.id}`,
        dept: 'accessories',
        category: 'cases',
        models: [m.id],
        name: `${m.name} ${label}`,
        baseSku: `SPT-CAS-${c}-${k}`,
        desc: `${label} made to fit the ${m.name} exactly, with precise camera and button cut-outs. Retail-ready packaging.`,
        specs: { Material: k === 'SIL' ? 'Liquid silicone' : k === 'ARM' ? 'TPU + PC' : 'Anti-yellow TPU', 'Retail pack': 'Yes' },
        variants: (k === 'SIL' ? ['Black', 'Navy', 'Pink'] : ['Standard']).map((col) => ({
          sku: k === 'SIL' ? `SPT-CAS-${c}-${k}-${col.slice(0, 3).toUpperCase()}` : `SPT-CAS-${c}-${k}`,
          grade: col,
          basePrice: price,
        })),
      });
    });
    products.push({
      id: `tg-${m.id}`,
      dept: 'accessories',
      category: 'screen-protectors',
      models: [m.id],
      name: `${m.name} Tempered Glass (10 pack)`,
      baseSku: `SPT-TG-${c}`,
      desc: `9H tempered glass protectors for the ${m.name}, trade pack of 10.`,
      specs: { Hardness: '9H', Pack: '10' },
      variants: [
        { sku: `SPT-TG-${c}-CLR`, grade: 'Clear', basePrice: 4.5 },
        { sku: `SPT-TG-${c}-PRV`, grade: 'Privacy', basePrice: 6.9 },
      ],
    });
  });

  const universal = [
    ['chargers', 'SPT-CHR-20W-PD', '20W USB-C PD Wall Charger (UK)', 3.95, ['White', 'Black']],
    ['chargers', 'SPT-CHR-65W-GAN', '65W GaN 3-Port Charger (UK)', 12.5, ['Black']],
    ['cables', 'SPT-CBL-CC-1M', 'USB-C to USB-C Braided Cable 1m', 1.6, ['Black', 'White']],
    ['cables', 'SPT-CBL-CL-1M', 'USB-C to Lightning Cable 1m', 1.85, ['White']],
    ['power-banks', 'SPT-PWB-10K', '10,000mAh Slim Power Bank', 8.4, ['Black', 'White']],
    ['power-banks', 'SPT-PWB-20K-PD', '20,000mAh PD Power Bank 22.5W', 13.9, ['Black']],
    ['speakers', 'SPT-SPK-MINI', 'Mini Bluetooth Speaker 5W', 6.5, ['Black', 'Blue', 'Red']],
    ['speakers', 'SPT-SPK-PARTY', 'Party Bluetooth Speaker 20W RGB', 18.9, ['Black']],
    ['headphones', 'SPT-HP-TWS-PRO', 'TWS Wireless Earbuds ANC', 9.8, ['White', 'Black']],
    ['headphones', 'SPT-HP-OVER-BT', 'Over-Ear Bluetooth Headphones', 14.5, ['Black', 'Grey']],
    ['headphones', 'SPT-HP-WIRED-C', 'USB-C Wired Earphones', 2.2, ['White']],
  ];
  universal.forEach(([cat, sku, name, price, cols]) =>
    products.push({
      id: sku.toLowerCase(),
      dept: 'accessories',
      category: cat,
      models: [],
      universal: true,
      name,
      baseSku: sku,
      desc: `${name}. Works with any phone or Bluetooth device. Retail box, UK compliant.`,
      specs: { Fits: 'Universal', 'Retail pack': 'Yes' },
      variants: cols.map((col) => ({
        sku: cols.length > 1 ? `${sku}-${col.slice(0, 3).toUpperCase()}` : sku,
        grade: col,
        basePrice: price,
      })),
    })
  );

  // ---------- Phones ----------
  const conditions = [
    ['NEW', 'Brand new, sealed', 1.0],
    ['A', 'Refurbished Grade A', 0.78],
    ['B', 'Refurbished Grade B', 0.66],
  ];
  models.forEach((m) => {
    const c = code(m);
    const f = tierFactor(m);
    const cat = phoneCategories.find((x) => x.brand === m.brand);
    const base = Math.round((180 + f * 420) / 5) * 5;
    const storages = /max|ultra|pro/i.test(m.name) ? ['256GB', '512GB'] : ['128GB', '256GB'];
    const variants = [];
    storages.forEach((st, si) => conditions.forEach(([k, label, mult]) => {
      if (k === 'NEW' && m.year < 2023) return;   // older models: refurbished only
      variants.push({ sku: `SPT-PH-${c}-${st.replace('GB', '')}-${k}`, grade: `${st} · ${label}`, basePrice: Math.round(base * mult * (1 + si * 0.14)) - 0.01 });
    }));
    products.push({
      id: `ph-${m.id}`,
      dept: 'phones',
      category: cat.id,
      models: [m.id],
      name: `${m.name}`,
      baseSku: `SPT-PH-${c}`,
      desc: `${m.name} handset for trade resale. Refurbished units are fully tested, data-wiped and graded; new units are sealed. UK stock.`,
      specs: { Network: 'Unlocked', Warranty: '12 months (trade)', 'Battery health': 'Refurbished: 85% or above' },
      variants,
    });
  });

  products.forEach((p) => p.variants.forEach((v) => (v.stock = stockFor(v.sku))));
  // Make one well-known line out of stock for testing the state.
  const oos = products.find((p) => p.id === 'cam-iphone-14-pro-max');
  if (oos) oos.variants.forEach((v) => (v.stock = 0));

  // ---------- Preview accounts (mirror verificationStatus + discountType/discountValue from the live app) ----------
  const accounts = {
    guest: null,
    pending: {
      id: 'u-pending',
      name: 'Amir Shah',
      businessName: 'Fix It Fast Bolton',
      email: 'pending@example.test',
      verificationStatus: 'pending',
      priceList: null,
      discountType: 'none',
      discountValue: 0,
    },
    trade: {
      id: 'u-trade',
      name: 'Sarah Lee',
      businessName: 'Northern Phone Repairs Ltd',
      email: 'trade@example.test',
      verificationStatus: 'approved',
      priceList: { name: 'Standard', discountPercentage: 0 },
      discountType: 'none',
      discountValue: 0,
    },
    special: {
      id: 'u-special',
      name: 'Daniel Okafor',
      businessName: 'Mobile Medics Group',
      email: 'vip@example.test',
      verificationStatus: 'approved',
      priceList: { name: 'VIP', discountPercentage: 10 },
      discountType: 'percentage',
      discountValue: 8,
    },
  };

  const deliveryTypes = [
    { _id: 'rm24', name: 'Royal Mail Tracked 24', eta: 'Next working day, order by 4pm', fee: 4.95 },
    { _id: 'dpd', name: 'DPD Next Day (pre-12)', eta: 'Next working day before noon', fee: 8.95 },
    { _id: 'collect', name: 'Trade Counter Collection — Manchester', eta: 'Ready in 1 hour', fee: 0 },
  ];

  const sampleOrders = [
    { id: 'SPT-100482', date: '2026-12-02', status: 'Dispatched', items: 14, total: 612.4, tracking: 'RM-SAMPLE-0001' },
    { id: 'SPT-100417', date: '2026-11-25', status: 'Delivered', items: 6, total: 238.15, tracking: 'RM-SAMPLE-0002' },
    { id: 'SPT-100366', date: '2026-11-18', status: 'Delivered', items: 22, total: 1044.8, tracking: 'DPD-SAMPLE-03' },
    { id: 'SPT-100301', date: '2026-11-07', status: 'Partially refunded', items: 3, total: 96.0, tracking: 'RM-SAMPLE-0004' },
  ];

  window.SPT_DATA = { brands, models, partCategories, accessoryCategories, phoneCategories, products, accounts, deliveryTypes, sampleOrders };
  // Test websites: spt-live.php (loaded first) sets window.SPT_LIVE with SPT's real catalogue. It replaces the sample
  // catalogue, and the sample accounts and orders are removed, so nothing made-up is shown.
  const L = window.SPT_LIVE;
  if (L && L.data) {
    Object.assign(window.SPT_DATA, L.data, { accounts: {}, sampleOrders: [] });
  }
})();

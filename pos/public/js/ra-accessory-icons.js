/* A small drawing for each kind of accessory, by its name. Our own drawings. */
window.raAccessoryIcon = (cat, name) => {
  const t = (name + ' ' + cat).toLowerCase(), a = 'stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"';
  const red = /silicone/.test(t), l = 'fill="#eaf3fd" stroke="#1162c0" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"', D = [
    [/adapters$/, `<path d="M14 8v5M22 8v5M12 13h12v4a6 6 0 0 1-12 0ZM18 23v5" ${l}/>`],
    [/memory cards$/, `<path d="M12 8h9l4 4v16H12ZM16 11v3M19 11v3" ${l}/>`],
    [/(^|\s)stands$/, `<path d="M15 8h9l-3 14h-9ZM18 22l-2 6M11 28h13" ${l}/>`],
    [/watch straps$/, `<path d="M15 13V8h6v5M15 23v5h6v-5" ${l}/><rect x="12" y="13" width="12" height="10" rx="4" ${l}/>`],
    [/straps and grips$/, `<circle cx="18" cy="13" r="5.500" ${l}/><path d="M18 18.500V28" ${l}/>`],
    [/trackers$/, `<path d="M18 28s-7-6.500-7-12a7 7 0 0 1 14 0c0 5.500-7 12-7 12Z" ${l}/><circle cx="18" cy="16" r="2.400" ${l}/>`],
    [/power bank/, `<rect x="11" y="6" width="14" height="24" rx="3" fill="#d6e2f0" stroke="#5b7391" ${a}/><path d="m19 12-4 7h6l-4 6" fill="none" stroke="#3f5f8a" ${a}/>`],
    [/speaker/, `<rect x="6" y="10" width="24" height="16" rx="5" fill="#ffe3b0"/><circle cx="18" cy="18" r="5.500" fill="#dc9a2f"/><circle cx="18" cy="18" r="2" fill="#ffe3b0"/>`],
    [/protector|glass/, `<rect x="14" y="7" width="13" height="23" rx="2.500" fill="#5aa9c9"/><rect x="9" y="6" width="13" height="23" rx="2.500" fill="#bfe3ef" stroke="#8cc7dc" ${a}/>`],
    [/holder|mount/, `<rect x="12" y="6" width="12" height="17" rx="3" fill="#cfeedd"/><path d="M18 23v6M12 30h12" stroke="#2f8f63" stroke-width="2.200" stroke-linecap="round"/>`],
    [/cable(?!s$)|^\s*cables$/, `<path d="M14 6v5M22 6v5" stroke="#2f8f63" stroke-width="1.800" stroke-linecap="round"/><rect x="11" y="11" width="14" height="11" rx="3" fill="#d2f0de"/><path d="M18 22v5q0 3 3 3h3" fill="none" stroke="#2f8f63" ${a}/>`],
    [/charg|plug/, `<path d="M14 6v5M22 6v5" stroke="#7a63c9" stroke-width="1.800" stroke-linecap="round"/><rect x="11" y="11" width="14" height="11" rx="3" fill="#e0d8fb"/><path d="M18 22v5q0 3 3 3h3" fill="none" stroke="#7a63c9" ${a}/>`],
    [/\bhead|\bear|\bbuds?\b/, `<path d="M9 21v-3a9 9 0 0 1 18 0v3" fill="none" stroke="#c75a6d" stroke-width="1.800" stroke-linecap="round"/><rect x="7" y="19" width="5" height="9" rx="2.500" fill="#f7c4cd"/><rect x="24" y="19" width="5" height="9" rx="2.500" fill="#f7c4cd"/>`],
    [/case|cover/, `<rect x="11" y="6" width="14" height="24" rx="3" fill="${red ? '#f5b5c1' : '#dcebfb'}" stroke="${red ? '#cf5f76' : '#7fa9d6'}" ${a}/><rect x="13" y="8" width="6" height="6" rx="1.800" fill="${red ? '#cf5f76' : '#7fa9d6'}"/>`]];
  const d = (D.find(([r]) => r.test(t)) || [0, `<path d="M8 13 18 8l10 5v11l-10 5-10-5ZM8 13l10 5 10-5M18 18v11" fill="#eaf1f9" stroke="#7f93ab" ${a}/>`])[1];
  return `<svg class="pa-ic" width="36" height="36" viewBox="0 0 36 36" aria-hidden="true">${d}</svg>`;
};

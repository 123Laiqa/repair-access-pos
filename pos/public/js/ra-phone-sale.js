/* Bulk sale: a scanned list with one price per model or per phone. The server works out every total again before saving. */
(function () {
  'use strict';
  var set = JSON.parse(document.getElementById('s-set').textContent), $ = function (id) { return document.getElementById(id); };
  var draft = set.draft ? set.draft.id : null, owed = 0, timer = null, saving = false, again = false, finished = false, ready = false, unknown = [];
  function uuid() { return crypto.randomUUID ? crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, function (c) { return (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16); }); }
  var lines = [], hasTax = Object.keys(set.taxes).length > 0, busy = false, queue = [];
  // The columns of the list of every item. A shop matched to its old POS has them in that order (set.old, from the page).
  var cols = set.old ? set.old.cols : ['imei', 'item', 'info', 'at', 'cost', 'tax', 'qty', 'price', 'off'];
  // How many IMEIs are typed in a box, counted the way the server splits them.
  function tally(box, out) { if (!$(box) || !$(out)) return; var show = function () { var seen = {}; $(box).value.toUpperCase().split(/[\s,;]+/).forEach(function (t) { t = t.replace(/-/g, ''); if (t) seen[t] = 1; }); $(out).textContent = Object.keys(seen).length; }; $(box).addEventListener('input', show); show(); return show; }
  var manyN = tally('s-many', 's-manyn'), newN = tally('n-imei', 'n-imein');
  function el(t, props, kids) { var e = document.createElement(t); Object.keys(props || {}).forEach(function (k) { if (k in e && k !== 'list') e[k] = props[k]; else e.setAttribute(k, props[k]); }); (kids || []).forEach(function (c) { if (c !== null) e.append(c); }); return e; }
  // Whole pennies only. Empty = nothing typed, NaN = not a price.
  function pence(s) { s = String(s).replace(/[£,\s]/g, ''); if (s === '') return null; var m = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(s); return m ? Number(m[1]) * 100 + Number(((m[2] || '') + '00').slice(0, 2)) : NaN; }
  function plain(p) { return (p / 100).toFixed(2); }
  function money(p) { return (p < 0 ? '-' : '') + '£' + (Math.abs(p) / 100).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function bad(box, text) { box.textContent = text; box.hidden = !text; }
  function customer() { var m = /#(\d+)$/.exec($('s-c').value.trim()); return m ? Number(m[1]) : null; }
  function post(url, data) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': set.csrf }, body: JSON.stringify(data) }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'That did not work. Check the connection and try again.'); return j; });
    });
  }
  // Prices are typed in the chosen currency; what is saved and paid is in pounds, line by line, the same way the server does it.
  var turn = false, cur = raCurrency('s', function (code) {
    turn = turn || code; if (!cur.ok()) { draw(); return; } // the pound prices wait until a rate is typed
    lines.forEach(function (l) { if (!l.own && l.b !== undefined && l.b !== null) l.p = cur.own(l.b); else if (turn && l.p !== null) l.p = cur.own(l.g); }); turn = false; note(); draw();
  });
  function note() { if (!turn && cur.ok()) lines.forEach(function (l) { l.g = cur.gbp(l.p); }); }
  function goods() { return lines.reduce(function (t, l) { return t + (cur.gbp(l.p) || 0) * l.q; }, 0); }
  function mine() { return lines.reduce(function (t, l) { return t + (l.p || 0) * l.q; }, 0); }
  function duein() { var g = mine(), d = $('d-disc').value.trim(), off = !d ? 0 : $('d-kind').value === 'percent' ? Math.floor((g * Math.round(Number(d) * 100) + 5000) / 10000) : pence(d); return g - off + (pence($('d-ch').value) || 0); }
  function due() {
    var g = goods(), d = $('d-disc').value.trim(), off = 0;
    if (d) { if ($('d-kind').value === 'percent') { off = /^\d{1,2}(\.\d{1,2})?$/.test(d) ? Math.floor((g * Math.round(Number(d) * 100) + 5000) / 10000) : NaN; } else off = cur.gbp(pence(d)); }
    var c = cur.gbp(pence($('d-ch').value)); return g - off + (c || 0) + (c !== c ? NaN : 0);
  }
  // The list is kept on the server a moment after each change, so a closed tab or a flat battery loses nothing.
  function keep() { if (!set.draftUrl || finished) return; $('s-kept').textContent = ''; clearTimeout(timer); timer = setTimeout(store, 900); }
  function store() {
    if (finished) return; if (saving) { again = true; return; } saving = true;
    post(set.draftUrl, own({ branch_id: set.branch, id: draft, customer_id: customer(), sale_type: $('s-t').value, note: $('s-n').value, sold_on: day(), lines: lines.map(function (l) { return { s: l.s || '', i: l.i, n: l.name, q: l.q, p: l.p === null ? '' : plain(l.p), t: hasTax ? l.tax : null }; }), discount: $('d-disc').value, discount_type: $('d-kind').value, charge: $('d-ch').value, charge_name: $('d-chn').value, currency: cur.code() || null, rate: cur.rate() || null, order_id: set.order ? set.order.id : null }))
      .then(function (j) { if (finished) return; draft = j.id; $('s-kept').textContent = draft ? 'Draft kept' : ''; history.replaceState(null, '', set.page + (draft ? '?draft=' + draft : '?branch=' + set.branch)); })
      .catch(function (e) { $('s-kept').textContent = 'Draft not kept: ' + e.message; }).finally(function () { saving = false; if (again) { again = false; store(); } });
  }
  // Bank details and terms that were changed for this sale only.
  function own(d) { d.own = []; ['bank', 'terms'].forEach(function (k) { var t = $('s-w-' + k); if (t && t.value.trim().replace(/\r/g, '') !== String(set.words[k] || '').trim().replace(/\r/g, '')) { d.own.push(k); d['own_' + k] = t.value; } }); return d; }
  function day() { return $('s-on') ? $('s-on').value || null : null; }
  function use() { return owed > 0 && !!$('d-use') && $('d-use').checked; }
  function foot() { note(); $('s-gt').textContent = cur.money(mine()); $('s-total').textContent = !cur.ok() ? 'Type the rate' : cur.money(mine()) + (cur.code() ? ' (' + money(goods()) + ')' : ''); tick(); var n = lines.reduce(function (t, l) { return t + l.q; }, 0); $('s-count').textContent = set.old ? n : n + (n === 1 ? ' item' : ' items'); if ($('s-gq')) $('s-gq').textContent = n; $('s-go').disabled = !lines.length; if (ready) keep(); }
  function price(value, label, save) {
    var i = el('input', { className: 'bs-in', inputMode: 'decimal', value: value === null ? '' : plain(value) }); i.setAttribute('aria-label', label);
    i.addEventListener('change', function () { var p = pence(i.value); if (p !== p || p === null) { i.style.borderColor = '#d64545'; save(null); } else save(p); });
    i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); i.blur(); $('s-q').focus(); } }); return i;
  }
  function draw() {
    var groups = {}, body = $('s-models'), list = $('s-items'); body.textContent = ''; list.textContent = '';
    lines.forEach(function (l) { (groups[l.name] = groups[l.name] || []).push(l); });
    Object.keys(groups).forEach(function (name, n) {
      var g = groups[name], same = g.every(function (l) { return l.p === g[0].p; }), q = g.reduce(function (t, l) { return t + l.q; }, 0), sum = g.reduce(function (t, l) { return t + (l.p || 0) * l.q; }, 0);
      var box = price(same ? g[0].p : null, 'Price for every ' + name, function (p) { if (p !== null) { g.forEach(function (l) { l.p = p; l.typed = l.own = true; }); draw(); } });
      if (!same) box.placeholder = 'Mixed';
      body.append(el('tr', {}, [el('td', { textContent: n + 1 }), el('td', { className: 'bs-model', textContent: name }), el('td', { className: 'ph-num', textContent: q }), el('td', { className: 'ph-num' }, [box]), el('td', { className: 'ph-num', textContent: cur.money(sum) })]));
    });
    lines.slice().reverse().forEach(function (l) {
      var qty = l.s ? '1' : el('input', { className: 'bs-in', type: 'number', min: 1, max: l.max, value: l.q, style: 'width:80px' });
      if (!l.s) { qty.setAttribute('aria-label', 'Quantity of ' + l.name); qty.addEventListener('change', function () { l.q = Math.max(1, Math.min(l.max, parseInt(qty.value, 10) || 1)); draw(); }); }
      var tax = null;
      if (hasTax) { tax = el('select', { style: 'width:130px' }, Object.keys(set.taxes).map(function (k) { return el('option', { value: k, textContent: set.taxes[k], selected: k === l.tax }); })); tax.setAttribute('aria-label', 'VAT for ' + (l.s || l.name)); tax.addEventListener('change', function () { l.tax = tax.value; }); }
      var off = el('button', { type: 'button', className: 'btn soft', textContent: 'Remove' }); off.setAttribute('aria-label', 'Remove ' + (l.s || l.name)); off.addEventListener('click', function () { lines.splice(lines.indexOf(l), 1); draw(); });
      var detail = l.s ? l.name + (l.detail ? ' · ' + l.detail : '') : l.name;
      var cells = { imei: el('td', { textContent: l.s || '' }), item: el('td', {}, [detail, l.wait ? el('div', { className: 'tiny', textContent: 'Margin VAT not confirmed yet' }) : null]), info: el('td', { textContent: l.info }), at: el('td', { textContent: l.at || '' }), cost: el('td', { className: 'ph-num bs-cost', textContent: l.cost === null ? 'Not known' : money(l.cost) }), tax: hasTax ? el('td', {}, [tax]) : null, qty: el('td', { className: 'ph-num' }, [qty]), price: el('td', { className: 'ph-num' }, [price(l.p, 'Price of ' + (l.s || l.name), function (p) { l.p = p; l.own = true; draw(); })]), off: el('td', {}, [off]) };
      list.append(el('tr', {}, cols.map(function (k) { return cells[k]; })));
    });
    if (!lines.length) { body.append(el('tr', {}, [el('td', { colSpan: 5, textContent: 'Nothing scanned yet.' })])); list.append(el('tr', {}, [el('td', { colSpan: hasTax ? 9 : 8, textContent: 'Your list shows here.' })])); }
    foot();
  }
  function put(r) {
    var there = lines.find(function (l) { return r.s ? l.s === r.s : !l.s && l.i === r.i; });
    if (there) { if (r.s) return r.s + ' is already on this sale.'; there.q = Math.min(there.max, there.q + 1); return ''; }
    if (lines.length >= set.max) return 'One sale can hold up to ' + set.max + ' lines.';
    // The price already typed for this model is used for the next one too.
    var same = lines.filter(function (l) { return l.name === r.name && l.typed; })[0];
    var o = asked(r.i);
    lines.push({ s: r.s || null, i: r.i, name: r.name, detail: r.detail, info: r.info, at: r.at, b: r.p, own: !!(same || o), p: o ? (cur.code() === (set.order.currency || '') ? o.p : cur.own(o.g)) : same ? same.p : cur.own(r.p), q: 1, cost: r.cost, tax: o && o.tax && r.tax !== 'margin' ? o.tax : r.tax, max: r.max || 1, wait: r.wait }); return '';
  }
  // The order being picked: its price for this phone, and how much of each line is on the sale so far.
  function count() {
    if (!set.order) return []; var left = {}; lines.forEach(function (l) { left[l.i] = (left[l.i] || 0) + l.q; });
    var got = []; set.order.lines.map(function (o, n) { return [o, n]; }).sort(function (a, b) { return a[0].ids.length - b[0].ids.length; }).forEach(function (x) { var n = 0; x[0].ids.forEach(function (i) { var t = Math.min(x[0].left - n, left[i] || 0); n += t; left[i] = (left[i] || 0) - t; }); got[x[1]] = n; }); return got;
  }
  function asked(i) { var got = count(), all = set.order ? set.order.lines.filter(function (o) { return o.ids.indexOf(i) >= 0; }) : []; return all.sort(function (a, b) { return a.ids.length - b.ids.length; }).find(function (o) { return got[set.order.lines.indexOf(o)] < o.left; }) || null; }
  function tick() { if (!$('s-order')) return; var got = count(); $('s-order').textContent = ''; set.order.lines.forEach(function (o, n) { $('s-order').append(el('tr', {}, [el('td', { textContent: o.name }), el('td', { className: 'ph-num', textContent: o.left }), el('td', { className: 'ph-num', textContent: got[n] + (o.left && got[n] >= o.left ? ' ✓' : '') })])); }); }
  function next() {
    if (busy || !queue.length) return; busy = true; var q = queue.shift();
    post(set.find, { q: q, branch_id: set.branch, customer_id: customer() }).then(function (j) {
      var no = j.bad.slice(); $('s-pick').hidden = true;
      if (j.pick && j.rows.length) {
        $('s-pick').textContent = ''; $('s-pick').hidden = false;
        j.rows.forEach(function (r) { var b = el('button', { type: 'button', className: 'btn soft', style: 'margin:0 8px 8px 0', textContent: r.name + ' · ' + money(r.p) + ' · ' + r.max + ' in stock' }); b.addEventListener('click', function () { bad($('s-bad'), put(r)); draw(); $('s-pick').hidden = true; $('s-q').focus(); }); $('s-pick').append(b); });
      } else if (j.pick && !no.length) no.push('Nothing in stock with that name.');
      else j.rows.forEach(function (r) { var w = put(r); if (w) no.push(w); });
      bad($('s-bad'), no.join('\n')); draw();
      if (!j.pick && j.unknown) { unknown = unknown.concat(j.unknown.filter(function (u) { return unknown.indexOf(u) < 0; })); offer(); }
    }).catch(function (e) { bad($('s-bad'), q.length < 60 ? q + ': ' + e.message : e.message); }).finally(function () { busy = false; next(); });
  }
  // What nobody added to stock yet can be added here and sold straight away: phones that share their details, or an accessory.
  var fresh = false;
  function offer() { if (!$('s-new')) return; if (unknown.length) { $('n-type').value = $('n-type').value === 'Accessory' ? 'Phone' : $('n-type').value; $('n-imei').value = unknown.join('\n'); } $('s-new').hidden = !unknown.length && !fresh; shape(); }
  function shape() {
    var acc = $('n-type').value === 'Accessory', margin = !acc && $('n-tax') && $('n-tax').value === 'margin';
    document.querySelectorAll('[data-n]').forEach(function (f) { f.hidden = f.dataset.n === 'acc' ? !acc : f.dataset.n === 'margin' ? !margin : acc; });
    var kind = document.querySelector('[name=n-kind][value=' + (acc ? 'acc' : 'one') + ']'); if (kind) kind.checked = true; if (newN) newN();
  }
  if ($('s-new')) {
    var key = uuid();
    $('n-type').addEventListener('change', shape); if ($('n-tax')) $('n-tax').addEventListener('change', shape);
    document.querySelectorAll('[name=n-kind]').forEach(function (k) { k.addEventListener('change', function () { var acc = k.value === 'acc'; if (acc !== ($('n-type').value === 'Accessory')) $('n-type').value = acc ? 'Accessory' : 'Phone'; shape(); }); });
    $('s-prod').addEventListener('click', function () { fresh = true; offer(); (unknown.length ? $('n-model') : $('n-imei')).focus(); });
    $('n-no').addEventListener('click', function () { fresh = false; unknown = []; $('n-imei').value = ''; offer(); bad($('s-bad'), ''); $('s-q').focus(); });
    $('n-go').addEventListener('click', function () {
      var b = $('n-go'), acc = $('n-type').value === 'Accessory', d = { key: key, branch_id: set.branch, customer_id: customer() };
      (acc ? ['item', 'quantity', 'purchase', 'sale', 'supplier_id'] : ['imei', 'type', 'make', 'model', 'capacity', 'grade', 'colour', 'purchase', 'sale', 'info', 'tax', 'reference', 'supplier_type', 'place', 'supplier_id']).forEach(function (k) { if ($('n-' + k)) d[k] = $('n-' + k).value; });
      if (acc && !d.item.trim()) { bad($('s-bad'), 'Type the accessory.'); $('n-item').focus(); return; }
      b.disabled = true;
      post(set.addUrl, d).then(function (j) {
        key = uuid(); fresh = false; bad($('s-bad'), '');
        if (acc) { $('n-item').value = ''; $('n-quantity').value = 1; if (j.row) { var here = function () { return lines.find(function (x) { return !x.s && x.i === j.row.i; }); }, l = here(), w = '', n = l ? l.q : 0; if (l) l.max = j.row.max; else { w = put(j.row); l = here(); } if (l) l.q = Math.min(l.max, n + j.row.q); bad($('s-bad'), w); draw(); } }
        else { var got = j.serial.split(' '); unknown = unknown.filter(function (u) { return got.indexOf(u) < 0; }); $('n-imei').value = ''; add(j.serial); if (j.unit && $('n-labels').checked && window.raPrintLabels) raPrintLabels('units', j.unit); }
        $('n-sale').value = ''; offer();
      }).catch(function (e) { bad($('s-bad'), e.message); }).finally(function () { b.disabled = false; });
    });
  }
  function add(q) { q = q.trim(); if (!q) return; queue.push(q); next(); }
  function scan() { add($('s-q').value); $('s-q').value = ''; $('s-q').focus(); }
  $('s-add').addEventListener('click', scan); $('s-q').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); scan(); } });
  $('s-paste').addEventListener('click', function () { var w = $('s-manyw'); w.hidden = !w.hidden; this.setAttribute('aria-expanded', !w.hidden); if (!w.hidden) $('s-many').focus(); });
  // A new account is made without leaving the sale, and chosen straight away.
  $('s-acc').addEventListener('click', function () { bad($('a-bad'), ''); $('s-new-acc').showModal(); }); $('a-no').addEventListener('click', function () { $('s-new-acc').close(); });
  $('a-f').addEventListener('submit', function (e) {
    e.preventDefault(); var d = { kind: 'customer' }, b = $('a-go'); Array.prototype.forEach.call($('a-f').elements, function (i) { if (i.name) d[i.name] = i.value; }); b.disabled = true;
    post(set.accUrl, d).then(function (j) { var t = j.name + (j.phone ? ' · ' + j.phone : '') + ' · #' + j.customer; $('s-cl').append(el('option', { value: t })); $('s-c').value = t; if (d.vat_number) set.vat[j.customer] = d.vat_number; if (d.currency) { set.uses[j.customer] = d.currency; if (!lines.length) cur.set(d.currency); } $('a-f').reset(); $('s-new-acc').close(); if (lines.length) keep(); $('s-q').focus(); }).catch(function (x) { bad($('a-bad'), x.message); }).finally(function () { b.disabled = false; });
  });
  function shut() { $('s-many').value = ''; if (manyN) manyN(); $('s-manyw').hidden = true; $('s-paste').setAttribute('aria-expanded', false); $('s-q').focus(); }
  $('s-manyb').addEventListener('click', function () { add($('s-many').value); shut(); });
  if ($('s-manyx')) $('s-manyx').addEventListener('click', shut);
  if ($('s-b')) $('s-b').addEventListener('change', function () { if (lines.length && !confirm('Change branch and clear this list?')) { $('s-b').value = set.branch; return; } finished = true; lines = []; location = set.page + '?branch=' + $('s-b').value; });
  window.addEventListener('beforeunload', function (e) { if (lines.length && !finished && $('s-kept').textContent !== 'Draft kept') e.preventDefault(); });
  function how() { return document.querySelector('[name=pay]:checked').value; }
  function sums() {
    var all = due(), off = use() ? Math.min(owed, all || 0) : 0, t = all - off, h = how(); if ($('d-owed')) { $('d-owed').hidden = !owed; $('d-owedn').textContent = money(Math.min(owed, all || 0)); $('d-rest').textContent = money(t || 0); } $('d-goods').textContent = money(goods()); $('d-fx').textContent = cur.code() ? cur.money(duein()) + ' at ' + cur.rate() : ''; $('d-due').textContent = all === all ? money(all) : 'Check the amounts';
    document.querySelectorAll('[data-pay]').forEach(function (f) { f.hidden = !(h === 'split' || (h === 'cash' && f.dataset.pay === 'cash')); });
    if ($('d-bw')) $('d-bw').hidden = h !== 'bank' && h !== 'split';
    var got = 0; if (h === 'split') ['cash', 'card', 'bank'].forEach(function (k) { got += pence($('d-' + k).value) || 0; }); else if (h === 'cash') got = pence($('d-cash').value) || t; else got = h === 'account' ? 0 : t;
    var left = t - got; if ($('d-credit')) { $('d-crw').hidden = !(left > 0); $('d-credit').value = left > 0 ? money(left) : ''; $('d-leftn').parentNode.hidden = left > 0; }
    $('d-leftn').textContent = left > 0 ? 'Left on their account' : 'Change'; $('d-left').textContent = left === left ? money(Math.abs(left)) : '';
  }
  $('s-go').addEventListener('click', function () {
    if (lines.some(function (l) { return l.p === null; })) { bad($('s-bad'), 'Type a price for every item.'); return; }
    if (!cur.ok()) { bad($('s-bad'), 'Type the rate first.'); $('s-rate').focus(); return; }
    var c = customer(); if ($('s-c').value.trim() && !c) { bad($('s-bad'), 'Pick the customer from the list, or clear the box.'); $('s-c').focus(); return; }
    if (set.note && !$('s-n').value.trim()) { bad($('s-bad'), 'Type a note for this sale.'); $('s-n').focus(); return; }
    owed = 0; if (c && set.owedUrl) fetch(set.owedUrl + '?customer_id=' + c, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : { owed: 0 }; }).then(function (j) { owed = j.owed; sums(); }).catch(function () {});
    bad($('s-bad'), ''); bad($('d-bad'), ''); $('d-vatw').hidden = !lines.some(function (l) { return hasTax && l.tax === 'reverse'; }); if (c && !$('d-vat').value && set.vat[c]) $('d-vat').value = set.vat[c]; sums(); if ($('d-draft')) { $('d-draft').hidden = !draft; $('d-draft').href = set.draftPrint + '/' + draft + '/print'; } $('s-d').showModal();
  });
  $('d-back').addEventListener('click', function () { $('s-d').close(); });
  $('s-d').addEventListener('input', sums); $('s-d').addEventListener('change', sums);
  $('d-save').addEventListener('click', function () {
    var t = due(), b = $('d-save'); if (t !== t) { bad($('d-bad'), 'Type amounts like 12 or 12.50.'); return; }
    b.disabled = true; bad($('d-bad'), '');
    post(set.save, own({ token: set.token, branch_id: set.branch, customer_id: customer(), sale_type: $('s-t').value, note: $('s-n').value, lines: lines.map(function (l) { return { s: l.s, i: l.i, q: l.q, p: plain(l.p), t: hasTax ? l.tax : null }; }),
      discount: $('d-disc').value, discount_type: $('d-kind').value, charge: $('d-ch').value, charge_name: $('d-chn').value, customer_vat: $('d-vat').value, pay: how(), cash: $('d-cash').value, card: $('d-card').value, bank: $('d-bank').value, expect: t, use_credit: use(), expect_credit: use() ? Math.min(owed, t) : 0, sold_on: day(), draft_id: draft, currency: cur.code() || null, rate: cur.rate() || null, order_id: set.order ? set.order.id : null, bank_account_id: $('d-ba') ? $('d-ba').value || null : null }))
      .then(function (j) { finished = true; clearTimeout(timer); lines = []; location = j.url; }).catch(function (e) { bad($('d-bad'), e.message); b.disabled = false; });
  });
  $('s-c').addEventListener('change', function () { var c = customer(); if (c && !lines.length && set.uses[c]) cur.set(set.uses[c]); });
  ['s-c', 's-t', 's-n', 's-on', 's-w-bank', 's-w-terms', 'd-disc', 'd-kind', 'd-ch', 'd-chn'].forEach(function (i) { if ($(i)) $(i).addEventListener('change', function () { if (lines.length) keep(); }); });
  if (set.draft) {
    lines = set.draft.lines.map(function (r) { return { s: r.s || null, i: r.i, name: r.name, detail: r.detail, info: r.info, at: r.at, p: r.p, q: r.q, cost: r.cost, tax: r.tax, max: r.max || 1, wait: r.wait, typed: true, own: true }; });
    $('d-disc').value = set.draft.discount || ''; $('d-kind').value = set.draft.discount_type || 'pounds'; $('d-ch').value = set.draft.charge || ''; $('d-chn').value = set.draft.charge_name || '';
    bad($('s-bad'), set.draft.bad.length ? 'Not on the list any more:\n' + set.draft.bad.join('\n') : ''); $('s-kept').textContent = 'Draft kept';
  }
  if (set.order && !set.draft) {
    lines = set.order.ready.map(function (r) { return { s: null, i: r.i, name: r.name, detail: '', info: '', at: r.at, p: r.p, q: r.q, cost: r.cost, tax: r.tax, max: r.max, typed: true, own: true }; });
    $('d-disc').value = set.order.discount || ''; $('d-kind').value = set.order.discount_type || 'pounds';
    if (set.order.charge) { $('d-ch').value = set.order.charge; $('d-chn').value = set.order.charge_name; }
  }
  if (!set.draft && !set.order && customer() && set.uses[customer()]) cur.set(set.uses[customer()]);
  note(); draw(); ready = true; if (innerWidth > 800) $('s-q').focus();
  var from = sessionStorage.getItem('ra-phones-sell'); if (from) { sessionStorage.removeItem('ra-phones-sell'); add(from); }
})();

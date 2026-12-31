/* Hand over many repairs with one payment. The server works everything out again before it saves. */
(function () {
  'use strict';
  var $ = function (i) { return document.getElementById(i); }, set = JSON.parse($('h-set').textContent), rows = [];
  function money(p) { return (p < 0 ? '-£' : '£') + (Math.abs(p) / 100).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  function pence(s) { s = String(s).replace(/[£,\s]/g, ''); if (s === '') return 0; var m = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(s); return m ? Number(m[1]) * 100 + Number(((m[2] || '') + '00').slice(0, 2)) : NaN; }
  function el(t, p, kids) { var e = document.createElement(t); Object.keys(p || {}).forEach(function (k) { if (k in e) e[k] = p[k]; else e.setAttribute(k, p[k]); }); (kids || []).forEach(function (c) { if (c !== null) e.append(c); }); return e; }
  function bad(w, t) { w.textContent = t; w.hidden = !t; if (t) w.scrollIntoView({ block: 'nearest' }); }
  function send(url, body) { return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': set.csrf }, body: JSON.stringify(body) }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || j.message || 'That did not work. Try again.'); return j; }); }); }
  // Paid more than it costs now: all of the earlier payment goes back and the new charge is paid here.
  function back(r) { return r.paid > r.now ? r.paid : 0; }
  function due(r) { return r.paid > r.now ? r.now : r.now - r.paid; }
  function sum(f) { return rows.reduce(function (t, r) { return t + (f(r) || 0); }, 0); }
  function extra() { return sum(due) ? pence($('h-x').value) : 0; }
  function put(r) {
    if (rows.some(function (x) { return x.id === r.id; })) return r.code + ' is already on the list.';
    if (rows.length && rows[0].customer !== r.customer) return r.code + ' belongs to ' + (r.person || 'another customer') + '. Hand over one customer at a time.';
    if (rows.length && rows[0].branch !== r.branch) return r.code + ' is at another branch.';
    r.now = r.charge; r.outcome = r.done ? 'repaired' : ''; rows.push(r); return '';
  }
  function draw() {
    var b = $('h-rows'); b.textContent = '';
    rows.forEach(function (r, n) {
      var o = el('select', { style: 'min-width:140px' }, [el('option', { value: '', textContent: 'Choose' })].concat(Object.keys(set.outcomes).map(function (k) { return el('option', { value: k, textContent: set.outcomes[k], selected: k === r.outcome }); }))); o.setAttribute('aria-label', 'Outcome of ' + r.code); o.addEventListener('change', function () { r.outcome = o.value; bad($('h-bad'), ''); });
      var c = el('input', { className: 'ho-in', inputMode: 'decimal', value: r.now === r.now ? (r.now / 100).toFixed(2) : '' }); c.setAttribute('aria-label', 'Charge for ' + r.code); c.addEventListener('change', function () { var v = pence(c.value); r.now = v; c.style.borderColor = v === v ? '' : '#d64545'; if (v === v) draw(); totals(); });
      var none = el('button', { type: 'button', className: 'btn soft', textContent: 'No charge' }); none.setAttribute('aria-label', 'No charge for ' + r.code); none.addEventListener('click', function () { r.now = 0; draw(); });
      var off = el('button', { type: 'button', className: 'btn soft', textContent: 'Remove' }); off.setAttribute('aria-label', 'Remove ' + r.code); off.addEventListener('click', function () { rows.splice(n, 1); draw(); });
      b.append(el('tr', {}, [el('td', { textContent: r.code }), el('td', {}, [r.name, el('div', { className: 'tiny', textContent: r.imei })]), el('td', { textContent: r.fault }), el('td', {}, [o, r.done ? null : el('div', { className: 'tiny', textContent: 'Ticket says ' + r.status.toLowerCase() })]), el('td', { className: 'ph-num' }, [c]), el('td', { className: 'ph-num' }, [money(r.paid), back(r) ? el('div', { className: 'tiny', textContent: 'give back ' + money(back(r)) }) : null]), el('td', { className: 'ph-num', textContent: money(due(r)) }), el('td', {}, [el('div', { style: 'display:flex;gap:6px' }, [r.now ? none : null, off])])]));
    });
    if (!rows.length) b.append(el('tr', {}, [el('td', { colSpan: 8, textContent: 'Nothing scanned yet.' })]));
    $('h-who').hidden = !rows.length; if (rows.length) $('h-who').querySelector('b').textContent = rows[0].person || 'Customer';
    totals();
  }
  function totals() {
    var t = sum(due), x = extra(), g = sum(back), all = t + x;
    $('h-total').textContent = money(t) + ' to pay'; $('h-n').textContent = rows.length + (rows.length === 1 ? ' repair' : ' repairs') + (g ? ', ' + money(g) + ' to give back' : ''); $('h-go').disabled = !rows.length;
    // A shop matched to its old POS has the number of repairs in the button.
    if (set.go) $('h-go').textContent = set.go.replace('%d', rows.length);
    $('h-back').textContent = money(g); $('h-backw').hidden = !g; $('h-payw').hidden = !t; $('h-due').textContent = x === x ? money(all) : 'Check the amount';
    var p = document.querySelector('[name=pay]:checked'), w = p ? p.value : ''; $('h-split').hidden = w !== 'split'; if ($('h-bankw')) $('h-bankw').hidden = w !== 'bank' && w !== 'split';
  }
  function scan(body) { bad($('h-bad'), ''); return send(set.find, body).then(function (j) { var why = j.why || ''; j.rows.forEach(function (r) { var w = put(r); if (!body.customer) why = why || w; }); draw(); bad($('h-bad'), why); }).catch(function (e) { bad($('h-bad'), e.message); }); }
  $('h-f').addEventListener('submit', function (e) { e.preventDefault(); var q = $('h-q').value.trim(); if (!q) return; $('h-q').value = ''; scan({ q: q }).then(function () { $('h-q').focus(); }); });
  $('h-all').addEventListener('click', function () { scan({ customer: rows[0].customer }); });
  $('h-go').addEventListener('click', function () {
    var no = rows.find(function (r) { return !r.outcome; }); if (no) { bad($('h-bad'), no.code + ': choose Repaired or Not repaired.'); return; } if (rows.some(function (r) { return r.now !== r.now; })) { bad($('h-bad'), 'Type each charge like 40 or 40.50.'); return; }
    bad($('h-bad'), ''); bad($('h-bad2'), ''); if (!$('h-r').value) $('h-r').value = rows[0].person; totals(); $('h-dlg').showModal();
  });
  $('h-no').addEventListener('click', function () { $('h-dlg').close(); });
  $('h-dlg').addEventListener('input', totals);
  $('h-yes').addEventListener('click', function () {
    var b = $('h-yes'), v = function (i) { return $(i).value.trim(); }, pay = document.querySelector('[name=pay]:checked'); if (!$('h-c').checked) { bad($('h-bad2'), 'Tick that you checked who is collecting.'); return; } b.disabled = true;
    send(set.save, { request_key: set.key, items: rows.map(function (r) { return { id: r.id, charge: (r.now / 100).toFixed(2), outcome: r.outcome }; }), receiver: v('h-r'), method: v('h-m'), checked: true, note: v('h-note'), extra: sum(due) ? v('h-x') : '', extra_name: v('h-xn'), pay: sum(due) && pay ? pay.value : null, cash: pay && pay.value === 'split' ? v('s-cash') : null, card: pay && pay.value === 'split' ? v('s-card') : null, bank: pay && pay.value === 'split' ? v('s-bank') : null, bank_account_id: $('h-bank') && !$('h-bankw').hidden ? v('h-bank') || null : null, back_by: sum(back) ? document.querySelector('[name=back]:checked').value : null, expect: sum(due) + extra(), expect_back: sum(back) })
      .then(function (j) { rows = []; location = j.url; }).catch(function (e) { bad($('h-bad2'), e.message); b.disabled = false; });
  });
  window.addEventListener('beforeunload', function (e) { if (rows.length) e.preventDefault(); });
  draw(); if (set.add) scan({ q: set.add });
})();

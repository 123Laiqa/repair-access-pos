// The till charges the price beside a phone's IMEI, as a bulk sale does. The server works out the sale; this only shows the same price first.
(function () {
  var at = document.currentScript, items = document.getElementById('ra-cart-items'), branch = document.getElementById('ra-checkout-branch'), total = document.getElementById('ra-cart-total');
  if (!at || !items || !total) return;
  var prices = new Map(), asked = new Set(), timer = null, busy = 0, token = document.querySelector('#ra-sale-form input[name=_token]');
  function key(v) { return String(v || '').trim().toUpperCase(); }
  function box(row) { return row.querySelector('input[name$="[serial]"]'); }
  function mine(row) { var i = box(row), p = i && prices.get(key(i.value)); return p && String(p.i) === row.querySelector('.ra-product').value ? p.p : null; }
  window.raUnitPrice = function (row, usual) { var p = mine(row); return p === null ? usual : p; };
  function money(p) { return '£' + (p / 100).toFixed(2); }
  function notes() {
    items.querySelectorAll('.panel').forEach(function (row) {
      var p = mine(row), n = row.querySelector('.ra-own-price'), i = box(row); if (!i) return;
      if (p === null) { if (n) n.remove(); return; }
      if (!n) { n = document.createElement('small'); n.className = 'ra-own-price'; n.style.cssText = 'display:block;margin-top:4px;color:#46617c'; i.after(n); }
      var t = 'This phone’s own price: ' + money(p); if (n.textContent !== t) n.textContent = t;
    });
  }
  function look() {
    var want = []; items.querySelectorAll('.panel').forEach(function (row) { var i = box(row), k = i && !i.disabled ? key(i.value) : ''; if (k.length > 3 && !asked.has(k)) want.push(i.value.trim()); });
    if (!want.length || !branch.value) return;
    want = want.slice(0, 200); busy++; total.dataset.checking = '1';
    fetch(at.dataset.url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ? token.value : ''}, body: JSON.stringify({branch_id: Number(branch.value), serials: want})})
      .then(function (r) { if (!r.ok) throw r.status; return r.json(); })
      .then(function (j) { want.forEach(function (s) { asked.add(key(s)); }); Object.keys(j.prices || {}).forEach(function (s) { prices.set(key(s), j.prices[s]); }); })
      .catch(function () {}) // the sale is priced on the server when it is completed
      .finally(function () { if (!--busy) delete total.dataset.checking; if (window.raRecalculate) window.raRecalculate(); });
  }
  document.addEventListener('ra-cart-changed', function () { notes(); clearTimeout(timer); timer = setTimeout(look, 300); });
  if (window.raRecalculate) window.raRecalculate();
})();

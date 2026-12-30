// A grid price has changed: which phones in stock still have a price of their own, and should they take the new one? Nothing changes until the person chooses.
(function () {
  var at = document.currentScript, d = document, token = at.dataset.csrf, asking = 0, found = null, cells = [], products = [];
  function el(tag, cls, text) { var e = d.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }
  function money(p) { return '£' + (p / 100).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
  function phones(n) { return n + (n === 1 ? ' phone' : ' phones'); }
  function post(url, data) {
    return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token}, body: JSON.stringify(data)}).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error((j.errors && Object.values(j.errors)[0][0]) || (r.status === 429 ? 'Wait a minute, then try again.' : j.message) || 'That did not save. Try again.'); return j; });
    });
  }

  /* The list of phones, the same in the question and on its own page. */
  function list(x, box, done) {
    box.replaceChildren();
    var rows = el('div', 'gp-rows'), go = el('button', 'gp-go', 'Update the ticked phones'), tally = el('p', 'gp-sub'), said = el('p', 'gp-said'); go.type = 'button'; go.dataset.ours = ''; said.setAttribute('role', 'alert');
    x.rows.forEach(function (r) {
      var l = el('label', 'gp-row'), c = el('input'), w = el('span', 'gp-n'), p = el('span', 'gp-p'); c.type = 'checkbox'; c.checked = true; c.value = r.key; c.dataset.n = r.n;
      w.append(el('b', '', r.name + (r.colour ? ', ' + r.colour : '')), el('small', '', r.n ? phones(r.n) + ' in stock' : 'Trade website only'));
      if (r.below) w.append(el('small', 'gp-warn', (r.below === 1 && r.n === 1 ? 'It cost you' : r.below + ' of them cost you') + ' more than ' + money(r.new) + '.'));
      if (r.web !== null) w.append(el('small', '', 'Your trade website has its own price, ' + money(r.web) + '. It will follow the phones.'));
      if (r.n) p.append(el('s', '', r.from === r.to ? money(r.from) : money(r.from) + ' to ' + money(r.to)));
      p.append(el('b', '', money(r.new))); l.append(c, w, p); rows.append(l);
    });
    function count() { var on = [].filter.call(rows.querySelectorAll('input'), function (c) { return c.checked; }), n = on.reduce(function (a, c) { return a + Number(c.dataset.n); }, 0); go.disabled = !on.length; tally.textContent = n || !on.length ? phones(n) + ' ticked' : 'Trade website ticked'; return on; }
    rows.addEventListener('change', count); count();
    go.addEventListener('click', function () {
      var on = count(); go.disabled = true; said.textContent = '';
      post(at.dataset.save, {keys: on.map(function (c) { return c.value; })}).then(function (j) { done(j); }).catch(function (e) { said.textContent = e.name === 'AbortError' ? 'Nothing was changed.' : e.message; go.disabled = false; });
    });
    box.append(rows, tally); return {go: go, said: said};
  }
  function also(x) {
    var out = [];
    (x.colours || []).forEach(function (c) { out.push(c.colour + ' has its own price on the grid, ' + money(c.price) + ', so it did not change.'); });
    if (x.elsewhere) out.push(phones(x.elsewhere) + ' more at branches you don’t work at. Their prices stay as they are.');
    return out;
  }

  /* ---- the question, after a grid price has changed ---- */
  var dlg = null, bar = null;
  // What Eva is told has no numbers: stock counts stay on the screen.
  function dialog(x, first) {
    if (!dlg) { dlg = el('dialog', 'gp'); dlg.setAttribute('aria-labelledby', 'gp-t'); d.body.append(dlg); }
    dlg.replaceChildren(); delete dlg.dataset.result;
    var h = el('h2', '', x.phones ? phones(x.phones) + ' in stock ' + (x.phones === 1 ? 'has its' : 'have their') + ' own price' : 'Your trade website has its own price'); h.id = 'gp-t';
    var box = el('div'), end = el('div', 'gp-end'), keep = el('button', 'gp-keep', 'Keep their own prices'), more = also(x); keep.type = 'button'; keep.dataset.ours = '';
    dlg.append(h, el('p', 'gp-sub', 'The till, bulk sale, price list and trade website use a phone’s own price first. Tick the ones that should take the new grid price.'), box);
    var l = list(x, box, function (j) {
      h.textContent = 'Prices updated'; dlg.querySelector('.gp-sub').textContent = j.message; dlg.dataset.result = 'The ticked phones now have the grid price.'; box.remove(); l.go.remove(); keep.textContent = 'Done'; keep.className = 'gp-go'; keep.focus();
    });
    more.forEach(function (t) { dlg.append(el('p', 'gp-sub', t)); });
    end.append(l.go, keep); dlg.append(l.said, end);
    dlg.dataset.result = (first ? first + ' ' : '') + 'Phones in stock still have their own price. Nothing about them has changed yet. Ask: update them too, or keep their own prices?';
    keep.onclick = function () { dlg.close(); }; dlg.onclose = hide;
    dlg.showModal(); l.go.focus();
  }
  function hide() { cells = []; products = []; found = null; if (bar) bar.hidden = true; }
  function show(x) {
    found = x; if (!x.rows.length) { if (bar) bar.hidden = true; return; }
    if (!bar) { bar = el('div', 'gp-bar'); bar.setAttribute('role', 'status'); var b = el('button', '', 'See and choose'); b.type = 'button'; b.dataset.ours = ''; b.onclick = function () { if (found) dialog(found); }; bar.append(el('span'), b); d.body.append(bar); }
    bar.firstChild.textContent = x.phones ? phones(x.phones) + ' in stock still ' + (x.phones === 1 ? 'has its' : 'have their') + ' own price' : 'Your trade website still has its own price'; bar.hidden = false;
  }
  function check(what) { var mine = ++asking; return post(at.dataset.check, what).then(function (x) { return mine === asking ? x : null; }); }

  window.raGridPhones = {
    // One price typed on a grid. The bar waits until the person is ready, so it never gets in the way of the next price.
    cell: function (c) { cells.push(c); check({cells: cells}).then(function (x) { if (x) show(x); }).catch(function () {}); },
    product: function (id) { products.push(id); check({products: products}).then(function (x) { if (x) show(x); }).catch(function () {}); },
    // Many prices went live together: ask straight away. Done when the question is on the screen, or there is nothing to ask.
    ask: function (list, first) { return list.length ? check({cells: list}).then(function (x) { if (x && x.rows.length) dialog(x, first); }).catch(function () {}) : Promise.resolve(); },
    // The page is about to open again.
    later: function () { try { sessionStorage.raGridPhones = '1'; } catch (e) {} },
  };
  try { if (sessionStorage.raGridPhones) { delete sessionStorage.raGridPhones; check({}).then(function (x) { if (x) show(x); }).catch(function () {}); } } catch (e) {}

  var page = d.getElementById('gp-page');
  if (page) {
    var x = JSON.parse(d.getElementById('gp-data').textContent), box = el('div'), say = el('p', 'gp-said ok'); say.setAttribute('role', 'status');
    page.append(box); var l = list(x, box, function (j) { box.remove(); l.go.remove(); l.said.remove(); say.textContent = j.message; page.append(say); setTimeout(function () { location.reload(); }, 1400); });
    page.append(l.said, l.go);
  }
})();

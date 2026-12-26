  /* Owner, 26 Dec: the first design's second page. Products and prices in a table, the basket on the right of the same page. */
  function partsTable(products) {
    let shown = 60;
    const row = (p) => {
      const v = p.variants.find((x) => x.stock > 0) || p.variants[0];
      const out = v.stock <= 0;
      return `<tr data-pid="${p.id}" class="${out ? 'is-out' : ''}">
        <td class="pt-name"><a href="#/p/${p.id}">${esc(p.name)}</a><code class="sku" data-sku-label>${esc(v.sku)}</code>
          ${p.variants.length > 1 ? `<select data-variant aria-label="Grade of ${esc(p.name)}">${p.variants.map((x) => `<option value="${esc(x.sku)}" ${x.sku === v.sku ? 'selected' : ''}>${esc(x.grade)}</option>`).join('')}</select>` : `<input type="hidden" data-variant value="${esc(v.sku)}">`}</td>
        <td class="pt-stock" data-stock>${stockBadge(v)}</td>
        <td class="pt-price" data-price>${canSeePrices() ? `<b>${gbp(v.basePrice)}</b>` : priceBlock(v)}</td>
        <td class="pt-buy">${canPurchase() ? (out ? '' : `<div class="buy-line">${qtyStepper('qty', v.stock)}<button class="btn primary sm" data-add aria-label="Add ${esc(p.name)} to basket">Add</button></div>`) : ''}</td></tr>`;
    };
    const draw = () => {
      $('#results').innerHTML = `<table class="price-table"><caption class="sr">Parts, stock and prices</caption>
        <thead><tr><th scope="col">Product</th><th scope="col">Stock</th><th scope="col">Price</th><th scope="col">Quantity</th></tr></thead>
        <tbody>${products.slice(0, shown).map(row).join('')}</tbody></table>
        ${products.length > shown ? `<div class="pt-more"><span class="muted small">Showing ${shown} of ${products.length}</span><button class="btn" data-more>Show more</button></div>` : ''}`;
      const more = $('[data-more]');
      if (more) more.addEventListener('click', () => { shown += 120; draw(); });
      bindRows($('#results'));
    };
    draw();
  }
  function sideCart() {
    const box = $('#side-cart');
    if (!box) return;
    const lines = basketLines();
    if (!canPurchase()) { box.innerHTML = `<h2>${icon('cart')}Your basket</h2><p class="muted small">Sign in with a trade account to see prices and order.</p><a class="btn primary block" href="#/signin">Sign in</a>`; return; }
    if (!lines.length) { box.innerHTML = `<h2>${icon('cart')}Your basket</h2><p class="muted small">Nothing here yet. Press Add beside a product and it shows here.</p>`; box.classList.remove('has'); return; }
    const t = totals(lines), n = lines.reduce((a, l) => a + l.qty, 0);
    box.classList.add('has');
    box.innerHTML = `<h2>${icon('cart')}Your basket<span>${n} item${n === 1 ? '' : 's'}</span></h2>
      <ul>${lines.map((l) => `<li data-sku="${esc(l.sku)}"><a href="#/p/${l.product.id}">${esc(l.product.name)}</a><b>${gbp(l.variant.basePrice * l.qty)}</b>
        <span class="sc-qty">${qtyStepper('qty', l.variant.stock, l.qty)}</span><button type="button" class="link danger" data-remove aria-label="Remove ${esc(l.product.name)}">Remove</button></li>`).join('')}</ul>
      <div class="sc-foot">${t.d.amount > 0 ? `<p><span>Account discount</span><span>−${gbp(t.d.amount)}</span></p>` : ''}<p class="sc-total"><span>Total</span><b>${gbp(t.total)}</b></p>
      <a class="btn primary block" href="#/checkout">Checkout</a><a class="btn ghost block" href="#/basket">View basket</a></div>`;
    $$('li', box).forEach((li) => {
      const sku = li.dataset.sku;
      $('input', li).addEventListener('change', (e) => {
        const b = state.basket, l = b.find((x) => x.sku === sku), f = API.findSku(sku);
        if (!l || !f) return;
        l.qty = Math.max(1, Math.min(parseInt(e.target.value, 10) || 1, f.variant.stock));
        state.basket = b;
      });
      $('[data-remove]', li).addEventListener('click', () => { state.basket = state.basket.filter((x) => x.sku !== sku); });
    });
    bindSteppers(box);
  }

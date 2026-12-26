import re
OLD='old/'; names={2:'mobilefun',3:'sentrix',4:'surgery',5:'iparts',6:'replacebase'}
def rep(s,a,b,n=1):
    assert s.count(a)==n,(a[:70],s.count(a)); return s.replace(a,b)
def core(s):
    # Anyone who sees a price can add to the basket. Sending an order still needs a signed-in account.
    s=rep(s,"  // Ordering without an account needs guest card checkout, which is not switched on: open mode shows prices, sign-in still orders.\n  const canPurchase = () => canSeePrices() && (PRICE_ACCESS !== 'open' || !!state.user);",
"""  // Owner, 26 Dec: everyone who sees a price can add to the basket. Sending the order itself still needs an account (guest card
  // checkout is not switched on), so the basket stays and sign-in is asked for at checkout.
  const canPurchase = () => canSeePrices();""")
    s=rep(s,"async function realCheckout() {\n    if (!canPurchase()) { basketPage(); return; }","async function realCheckout() {\n    if (!canPurchase()) { basketPage(); return; }\n    if (!state.user) { toast('Sign in to place your order. Your basket is kept.', 'warn'); location.hash = '#/signin'; return; }")
    s=rep(s,"<p class=\"tier\">${icon('shield')}${esc(state.user.businessName)} · ${tierName(state.user)}</p>","<p class=\"tier\">${icon('shield')}${state.user ? `${esc(state.user.businessName)} · ${tierName(state.user)}` : 'You can fill your basket without signing in'}</p>")
    s=rep(s,"visitors see. Ordering still needs a signed-in account.","visitors see. Anyone can fill a basket; placing the order needs an account.")
    s=s.replace("Prices shown to everyone. Sign in to order.","Prices shown to everyone. Add to your basket and order.")
    s=rep(s,"Prices are shown to everyone; sign in to order.","Prices are shown to everyone.")
    return s
for i,n in names.items():
    for k in 'td':
        s=core(open(f'{OLD}{k}{i}.html').read()); open(f'new/{k}{i}.html','w').write(s)
# --- the first design: the shared pages with no theme on top, plus its product table with the basket on the right
s=open('new/t3.html').read()
a=s.index("/* ===== theme: sentrix ===== */"); b=s.index("  </style>",a)
css=open('table.css').read()
s=s[:a]+css+s[b:]
a=s.index('/* SPT Manchester theme: "Wholesale Pro"'); b=s.index("  window.SPT_THEME = SX;"); b=s.index("})();",b)+5
s=s[:a]+"/* The first SPT design: the shared header, home page and footer, and a product table with the basket beside it. */\nwindow.SPT_THEME = { id: 'first', tableCart: true };\n"+s[b:]
s=re.sub(r'  <div id="design-pick".*?</div></div>\n','',s,1)
s=rep(s,"<title>SPT Manchester · Wholesale Pro design (test website)</title>","<title>SPT Manchester · Parts Counter design (test website)</title>")
s=rep(s,"""<span class="hide-sm">Trade only · Prices for verified accounts</span>
        <span class="preview-flag">PREVIEW<span class="hide-sm"> · live catalogue</span></span>""","""<span class="hide-sm">${D.products.length} parts with live prices and stock</span>
        <span class="preview-flag">TEST WEBSITE</span>""")
s=rep(s,"""<a class="qo" href="#/quick-order">${icon('list')}Quick Order</a>""","""<a class="qo" href="#/search?dept=parts&q=">${icon('list')}Price list</a><a class="qo2" href="#/quick-order">Quick Order</a>""")
s=rep(s,"const popular = ['iphone-15-pro-max', 'iphone-14-pro-max', 'iphone-14', 'iphone-13', 'galaxy-s24-ultra', 'galaxy-a54', 'pixel-8'];","const parts = D.products.filter((p) => p.dept === 'parts');\n    const popular = [...new Set(parts.filter((p) => p.variants.some((v) => v.stock > 0)).flatMap((p) => p.models))].slice(0, 7);")
s=rep(s,"""<span><b>${D.products.filter((p) => p.dept === 'parts').length * 3}+</b> part SKUs</span><span><b>4pm</b> next-day cut-off</span><span><b>12m</b> screen warranty</span>""","""<span><b>${parts.length}</b> parts listed</span><span><b>${parts.filter((p) => p.variants.some((v) => v.stock > 0)).length}</b> in stock now</span><span><b>${D.models.length}</b> models</span>""")
s=rep(s,"<h2>Fast movers this week</h2><span class=\"muted small\">Sample data</span>","<h2>In stock now</h2><a href=\"#/search?dept=parts&q=\">Full price list ${icon('chevron')}</a>")
s=rep(s,"const fast = ['scr-iphone-14-pro-max', 'bat-iphone-13', 'chg-iphone-15', 'scr-galaxy-s23', 'bat-iphone-14-pro-max'].map((id) => D.products.find((p) => p.id === id));","const inStock = parts.filter((p) => p.variants.some((v) => v.stock > 0));\n    const fast = [...popular.map((id) => inStock.find((p) => p.models.includes(id))), ...inStock].filter((p, i, l) => p && l.indexOf(p) === i).slice(0, 5);")
s=rep(s,"f.model.value = 'iphone-14-pro-max';","const first = D.models.find((m) => m.id === popular[0]);\n    if (first) { f.brand.value = first.brand; fillModels(); f.model.value = first.id; }")
a=s.index('<section class="wrap section trust">'); b=s.index('</section>`;',a)
s=s[:a]+"""<section class="wrap section trust">
        <div>${icon('check')}<b>Exact fit</b><span>Every part is listed by its model</span></div>
        <div>${icon('box')}<b>Live stock</b><span>Counts come straight from SPT</span></div>
        <div>${icon('list')}<b>One price list</b><span>See, choose and add on one page</span></div>
        <div>${icon('cart')}<b>Basket beside you</b><span>Watch the total as you add</span></div>
      """+s[b:]
# table + basket
s=rep(s,"    if (dept === 'parts') {\n      // Group by part type","    if (dept === 'parts' && T.tableCart) {\n      partsTable(products);\n    } else if (dept === 'parts') {\n      // Group by part type")
s=rep(s,"    bindRows($('#results'));\n  }\n\n  async function productPage","    if (dept !== 'parts' || !T.tableCart) bindRows($('#results'));\n  }\n\n"+open('table.js').read()+"\n  async function productPage")
s=rep(s,"""        <div id="results">${skeleton(6, DEPTS[dept].layout)}</div>
      </div></div>`;""","""        <div id="results">${skeleton(6, DEPTS[dept].layout)}</div>
        ${dept === 'parts' && T.tableCart ? '<aside class="side-cart panel" id="side-cart" aria-label="Your basket"></aside>' : ''}
      </div></div>`;
    if (dept === 'parts' && T.tableCart) { view().firstElementChild.classList.add('with-cart'); sideCart(); }""")
s=rep(s,"set basket(v) { localStorage.setItem('spt.basket', JSON.stringify(v)); updateBasketCount(); },","set basket(v) { localStorage.setItem('spt.basket', JSON.stringify(v)); updateBasketCount(); sideCart(); },")
s=rep(s,"    const ins = $('#filters input[name=instock]');","    if (T.tableCart && innerWidth <= 820) $$('#filters details').forEach((d) => { d.open = false; });\n    const ins = $('#filters input[name=instock]');")
open('new/first.html','w').write(s)

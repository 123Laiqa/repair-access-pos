// Counts how often each part's details are opened. Sends the part's SKU and nothing else: no cookie, nothing saved, nothing about the visitor.
// The hosting now and then answers with its own check page; only an empty 204 from the POS means received, else the view is sent again later.
(() => { try {
  if (navigator.webdriver || /bot|crawl|spider|slurp|headless|preview|lighthouse/i.test(navigator.userAgent)) return;
  const to = 'https://pos.sptmanchester.co.uk/pos/spt-site/part-view', sent = {}; let open = '';
  const send = (sku, wait) => fetch(to, { method: 'POST', credentials: 'omit', referrerPolicy: 'origin', keepalive: true, body: sku })
    .then(r => { if (r.status !== 204) throw 0; }).catch(() => { if (wait.length) setTimeout(send, wait[0] * 1000, sku, wait.slice(1)); });
  const look = () => { try {
    const box = document.getElementById('product-detail-modal');
    if (!box) { open = ''; return; }
    const tag = [...box.querySelectorAll('span')].find(e => /^\s*SKU:/.test(e.textContent)), sku = tag ? tag.textContent.replace(/^\s*SKU:\s*/, '').trim() : '';
    if (!sku || sku === open) return;
    open = sku;
    if (Date.now() - (sent[sku] || 0) < 600000) return; // the same person opening the same part again within 10 minutes is one view
    sent[sku] = Date.now();
    send(sku, [5, 20, 60, 180]);
  } catch (e) {} };
  new MutationObserver(look).observe(document.documentElement, { childList: true, subtree: true, characterData: true });
} catch (e) {} })();

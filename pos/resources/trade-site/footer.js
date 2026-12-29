// The footer both designs share. Every word about the shop comes from its settings.
window.FOOT = (() => {
  function footer(T, mark) {
    const s = T.st.shop, esc = T.esc, col = (h, items, more = '') => `<div><h4>${h}</h4>${items.map(([t, l]) => `<a href="${l}">${t}</a>`).join('')}${more}</div>`;
    const cats = Object.entries(T.st.cats).map(([k, n]) => [esc(n), '#' + k]);
    const pays = Object.entries({ account: 'On account', bank: 'Bank transfer', card: 'Card' }).filter(([k]) => T.st.pays[k]).map(([, n]) => `<span>${n}</span>`).join('');
    const legal = [['Terms', s.terms], ['Privacy', s.privacy]].filter(x => x[1]).map(([t, u]) => `<a href="${esc(u)}" target="_blank" rel="noopener">${t}</a>`).join('');
    return `<div class="fx-fwrap"><div class="fx-ftop"><div class="fx-fbrand"><b class="fx-flogo">${mark}${esc(s.name)} Trade</b><p>${esc(s.strap)}</p>${T.ok() ? '' : '<a class="t-btn w" href="#apply">Open a trade account</a>'}</div>
      <div class="fx-fcols">${col('Stock', [['All stock', '#all'], ...cats])}
      ${col('Trade', [['Quick order', '#quick'], ['Basket', '#cart'], ['My dashboard', '#account'], ...(T.ok() ? [] : [['Sign in', '#signin']])])}
      ${col('Help', [['Delivery and collection', '#shipping'], ['Our grades', '#grades'], ['Track my order', '#account']])}
      ${col('Contact', [...(s.phone ? [[esc(s.phone), 'tel:' + esc(s.phone.replace(/[^0-9+]/g, ''))]] : []), ...(s.email ? [[esc(s.email), 'mailto:' + esc(s.email)]] : [])], s.hours ? `<p>${esc(s.hours)}</p>` : '')}</div></div>
      <div class="fx-fmid"><div><b>In stock now</b><div class="fx-tags">${T.stocked().slice(0, 14).map(x => `<a href="#p-${x.m.id}">${esc(x.m.name)}</a>`).join('')}</div></div><div><b>Ways to pay</b><div class="fx-tags">${pays}</div></div></div>
      <div class="fx-fbot"><span>© ${new Date().getFullYear()} ${esc(s.name)}${s.address ? ', ' + esc(s.address) : ''}${s.company ? '. ' + esc(s.company) : ''}</span><span class="fx-legal">${legal}</span></div></div>`;
  }
  return { footer };
})();

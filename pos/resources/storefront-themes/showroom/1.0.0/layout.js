/* Showroom: one product fills the screen and the page takes its colour. Pictures are our own renders. */
const SR={i:0,look:{black:['#d9d4c9','#1b1b1e'],white:['#8fa7bd','#0f1c29'],silver:['#24415e','#f3f6fa'],gold:['#5d2716','#ffe9cf'],blue:['#b7d5ff','#0d2358'],green:['#dcea9c','#123c2a'],red:['#ffb7a3','#5a0f0a'],purple:['#ffc6e0','#3a1d73'],plain:['#e6e2d8','#1b1b1e']},
 other:{tablet:'tablet',laptop:'laptop',watch:'watch',case:'case',glass:'glass',charger:'charger',earbuds:'earbuds',headphones:'headphones',cable:'cable',power:'power',game:'headphones'},
 tone:{tablet:'white',laptop:'purple',watch:'green',case:'gold',glass:'blue',charger:'red',earbuds:'silver',headphones:'purple',cable:'green',power:'plain'},
 /* The nearest phone we have a picture of, from the colour the shop recorded; else a steady choice per item. */
 phone(p){const c=String(p.raw?.colour||'').toLowerCase(),m={black:'black',graphite:'black',midnight:'black',grey:'silver',gray:'silver',silver:'silver',titanium:'silver',white:'white',starlight:'white',cream:'white',gold:'gold',orange:'gold',yellow:'gold',bronze:'gold',blue:'blue',green:'green',red:'red',coral:'red',purple:'purple',violet:'purple',lilac:'purple',pink:'purple'},k=Object.keys(m).find(k=>c.includes(k));if(k)return m[k];const all=['blue','red','green','purple','gold','silver','black','white'];return all[[...p.raw.name].reduce((a,x)=>a+x.charCodeAt(0),0)%8]},
 key(p){return SR.other[p.art]||SR.phone(p)},
 tint(p){const k=SR.key(p);return SR.look[SR.tone[k]||k]},
 css(p){const[a,b]=SR.tint(p);return `--c:${a};--i:${b}`},
 line(p){if(S.section==='repair'){const v=p.services||[];return v.length?'Repairs from '+money(Math.min(...v.map(x=>RK.cost(p,x).n))):'Ask us'}return (S.section==='sell'?'We pay up to ':'')+money(p.price)},
 pic(p,cls=''){return `<img class="${cls} ${SR.other[p.art]?'sr-obj':''}" src="${RK.img[SR.key(p)]}" alt="${p.name}">`},
 list(){const l=RK.items(200),seen=new Set(),a=[],b=[];for(const p of l){const k=SR.key(p);(seen.has(k)?b:a).push(p);seen.add(k)}const v=['red','blue','green','purple','gold','white','silver','black'],rank=p=>{const i=v.indexOf(SR.key(p));return i<0?9:i};return [...a.sort((x,y)=>rank(x)-rank(y)),...b].slice(0,8)},
 step(d){const n=SR.list().length;if(!n)return;SR.i=(SR.i+d+n)%n;SR.draw(d)},
 draw(d=1){const s=$('.sr-stage');if(!s)return;const f=!!document.activeElement?.closest('.sr-stage')&&document.activeElement.dataset.sr;s.outerHTML=brand(SR.stage(d));if(f)$(`[data-sr="${f}"]`)?.focus({preventScroll:true})},
 stage(d=0){const l=SR.list(),c=RK.copy();if(!l.length)return `<section class="sr-stage" style="--c:#dcea9c;--i:#123c2a"><div class="sr-say"><h1>${c.h}</h1><p>${c.p}</p>${RK.search('Search')}</div></section>`;
  const p=l[SR.i%l.length],n=p.raw.name;
  return `<section class="sr-stage ${d?'go':''}" style="${SR.css(p)};--d:${d<0?-1:1}" aria-label="Featured products"><p class="sr-name" style="--n:${Math.max(6,n.length)}" aria-hidden="true">${p.name}</p>${SR.pic(p,'sr-pic')}
<div class="sr-say"><h1>${c.h}</h1>${RK.search('Search')}</div>
<div class="sr-buy" aria-live="polite"><b>${p.name}</b><span>${S.section==='repair'?p.brand:RK.sub(p)||p.brand}</span><strong>${SR.line(p)}</strong><button class="btn" ${RK.open(p)}>${S.section==='repair'?'Book a repair':S.section==='sell'?'Sell yours':'View this one'}</button></div>
<div class="sr-pick"><button data-sr="prev" aria-label="Previous">${ic('left','big')}</button>${l.map((x,k)=>`<button data-sr="${k}" class="sr-chip" style="--c:${SR.tint(x)[0]}" aria-label="${x.name}" aria-pressed="${k===SR.i%l.length}"></button>`).join('')}<button data-sr="next" aria-label="Next">${ic('right','big')}</button></div></section>`}};
/* Every page shows the phone in its own colour: the picture is found from the item's colour code. */
SR.hex={black:'#3b3f45',silver:'#c9ced3',white:'#e9ebec',gold:'#d9bd8b',blue:'#5f86b8',green:'#6f9a80',red:'#c2453f',purple:'#9385b8'};
SR.colours=()=>{for(const p of products)if(p.hex==='#84958a')p.hex=SR.hex[SR.phone(p)]};
function getHex(d,p){return SR.hex[SR.phone(p)]}
function art(type,c){return RK.img[SR.other[type]||Object.keys(SR.hex).find(k=>SR.hex[k]===c)||'silver']}
document.addEventListener('click',e=>{const b=e.target.closest('[data-sr]');if(!b)return;const v=b.dataset.sr;if(v==='prev')SR.step(-1);else if(v==='next')SR.step(1);else{const d=+v-SR.i;SR.i=+v;SR.draw(d||1)}});
document.addEventListener('keydown',e=>{if(S.view!=='home'||/INPUT|SELECT|TEXTAREA/.test(e.target.tagName)||scrollY>innerHeight/2)return;if(e.key==='ArrowRight')SR.step(1);if(e.key==='ArrowLeft')SR.step(-1)});
{let x=null;document.addEventListener('touchstart',e=>{x=e.target.closest('.sr-stage')&&!e.target.closest('input')?e.touches[0].clientX:null},{passive:true});document.addEventListener('touchend',e=>{if(x===null)return;const d=e.changedTouches[0].clientX-x;x=null;if(Math.abs(d)>50)SR.step(d<0?1:-1)},{passive:true})}
function header(){SR.colours();return `<header class="sr-head lx ${S.view==='home'?'over':''}"><div class="wrap">${RK.burger()}${RK.tabs()}${logo()}${RK.tools()}</div><div id="mega"></div></header>`}
function productCard(p,mode=S.section){return `<article class="sr-card" style="${SR.css(p)}"><button class="lx-plain" ${RK.open(p)}>${SR.pic(p)}<span><b>${p.name}</b><em>${mode==='repair'?p.brand:RK.sub(p)||p.brand}</em></span><strong>${SR.line(p)}</strong></button></article>`}
function productGrid(l,mode){return `<div class="sr-grid productgrid">${l.map(p=>productCard(p,mode)).join('')||'<p class="empty">Nothing here at the moment.</p>'}</div>`}
function home(){const l=RK.items(12),cats=RK.cats(),c=RK.copy();SR.i%=Math.max(1,SR.list().length);
return `<div class="lx-main sr-home">${SR.stage()}
<section class="sr-rail"><header class="wrap"><h2>${{repair:'Bring it in',buy:'The line-up',sell:'What we buy',accessories:'The extras'}[S.section]}</h2>${link('See them all','home-cta')}</header><div class="sr-scroll" tabindex="0" aria-label="Products">${l.map(p=>productCard(p)).join('')}</div></section>
<section class="sr-words"><div class="wrap"><p>${c.p}</p><ul>${(S.section==='repair'?RK.services(6).map(v=>[v[0],RK.service(v)]):cats.slice(0,6).map(x=>[esc(x[0]),RK.cat(x)])).map(x=>`<li><button ${x[1]}>${x[0]}</button></li>`).join('')}</ul>${RK.quote()}</div></section>
<section class="sr-pair">${RK.others().slice(0,2).map((t,i)=>`<button ${RK.goto(t)}><img src="${RK.img[{repair:'black',buy:'blue',sell:'gold',accessories:'headphones',parts:'power'}[t]||'white']}" alt="" loading="lazy"><b>${{repair:'Fix the one you have',sell:'Sell the one you have',buy:'Find your next one',accessories:'Finish the look',parts:'Parts for the trade'}[t]}</b><span>${labels[t]}</span></button>`).join('')}<button ${act('stores')}><img src="${RK.img.green}" alt="" loading="lazy"><b>See them in person</b><span>%%branch%%<br>%%address%%</span></button></section></div>${RK.must()}`}
function footer(){return newsletterSection()+`<footer class="lx sr-foot"><div class="wrap"><div class="lx-links">${RK.help()}${RK.legal()}</div><div>${publicContactLinks(SHOP.publicContact)}<p>${RK.base()}</p></div></div><div class="sr-sign" style="--n:${Math.max(8,SHOP.name.length)}">${logo()}</div></footer>`}

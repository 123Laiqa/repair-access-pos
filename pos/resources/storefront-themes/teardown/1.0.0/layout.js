/* Teardown: a phone that comes apart as you scroll. Six of our own renders share one camera, so moving them up and down is true to life. */
const TD={model:'',on:-1,parts:['screen','battery','board','port','frame','back'],
 /* Which part of the phone a service is about, from the shop's own service names. */
 match:[/screen|display|lcd|oled|touch|front glass/i,/batter/i,/camera|lens|board|water|liquid|diagnos|data|software|face|chip|power on/i,/port|charg|speaker|mic|usb|dock/i,/button|frame|chassis|hous|signal/i,/back|rear/i],
 m(){const l=RK.repairs();return l.find(p=>p.id===TD.model)||l.reduce((a,b)=>!a||b.services.length>a.services.length?b:a,null)},
 tags(){const t=Array(6).fill(null);
  if(S.section==='repair'){const m=TD.m();if(!m)return t;const left=[];
   for(const v of m.services){const back=/back|rear/i.test(v[0])&&!/camera/i.test(v[0]),i=back?5:TD.match.findIndex(r=>r.test(v[0])),tag={n:v[0],p:RK.costText(m,v),a:`data-td-book="${m.id}" data-service="${esc(v[3])}"`};i>=0&&!t[i]?t[i]=tag:left.push(tag)}
   for(const x of left){const i=t.indexOf(null);if(i>=0)t[i]=x}return t}
  return RK.items(6).reduce((a,p,i)=>(a[i]={n:p.name,p:(S.section==='sell'?'up to ':'')+money(p.price),a:RK.open(p)},a),t)},
 /* 0 = closed, 1 = fully apart. Starts part open so the first view already shows the idea. */
 move(){const s=$('.td-scene');if(!s)return;const r=s.getBoundingClientRect(),room=r.height-innerHeight,k=room>40?Math.min(1,Math.max(0,-r.top/room)):0;s.style.setProperty('--k',(room>40?.42+.58*Math.min(1,k*1.25):.8).toFixed(3));s.classList.toggle('open',k>.32||room<=40)}};
function art(type){return RK.img[{android:'phone',game:'headphones',other:'phone'}[type]||type]||RK.img.phone}
addEventListener('scroll',()=>requestAnimationFrame(TD.move),{passive:true});addEventListener('resize',TD.move);new MutationObserver(TD.move).observe(app,{childList:true});
document.addEventListener('click',e=>{const b=e.target.closest('[data-td-book]'),m=e.target.closest('[data-td-model]');if(b)RK.book(b.dataset.tdBook,b.dataset.service);if(m){TD.model=m.dataset.tdModel;rerender();$('[data-td-model].on')?.focus({preventScroll:true})}});
for(const ev of['mouseover','focusin'])document.addEventListener(ev,e=>{const t=e.target.closest?.('[data-td]'),s=$('.td-phone');if(s)s.dataset.on=t?t.dataset.td:''});
function header(){return `<header class="td-head lx"><div class="wrap">${RK.burger()}${logo()}${RK.tabs()}${RK.tools()}</div><div id="mega"></div></header>`}
function productCard(p,mode=S.section){const v=p.services||[];return `<article class="td-card"><button class="lx-plain" ${RK.open(p)}><span class="td-pic">${RK.pic(p)}</span><b>${p.name}</b><span>${mode==='repair'?v.slice(0,3).map(x=>x[0]).join(', '):RK.sub(p)||p.brand}</span><strong>${mode==='repair'?(v.length?'from '+money(Math.min(...v.map(x=>RK.cost(p,x).n))):''):(mode==='sell'?'up to ':'')+money(p.price)}</strong></button></article>`}
function productGrid(l,mode){return `<div class="td-cards productgrid">${l.map(p=>productCard(p,mode)).join('')||'<p class="empty">Nothing listed here yet.</p>'}</div>`}
function home(){const c=RK.copy(),t=TD.tags(),m=S.section==='repair'?TD.m():null,sv=RK.services(12);
return `<div class="lx-main td-home"><section class="td-scene" style="--k:.42"><div class="td-stick"><div class="td-say"><h1>${c.h}</h1><p>${c.p}</p>${RK.search('Find it')}${RK.quote()}${m?`<p class="td-model"><span>Showing prices for</span><b>${m.name}</b></p>`:''}</div>
<div class="td-phone" data-on="">${TD.parts.map((n,i)=>`<img class="p${i}" style="--n:${i}" src="${RK.img[n]}" alt="" width="900" height="611">`).reverse().join('')}</div>
<ol class="td-tags">${t.map((x,i)=>x?`<li style="--n:${i}"><button data-td="${i}" ${x.a}><b>${x.n}</b><strong>${x.p}</strong></button></li>`:'').join('')}</ol></div></section>
${m?`<section class="td-models"><div class="wrap"><h2>Change the phone, see its prices</h2><div role="group" aria-label="Choose your model">${RK.repairs().slice(0,18).map(p=>`<button data-td-model="${p.id}" class="${p.id===m.id?'on':''}" aria-pressed="${p.id===m.id}">${p.name}</button>`).join('')}</div>${btn('See every model','home-cta')}</div></section>`:''}
${sv.length?`<section class="td-sheet"><div class="wrap"><h2>Every repair we do</h2><ul>${sv.map(v=>{const n=RK.least(v[0]);return `<li><button class="lx-plain" ${RK.service(v)}><b>${v[0]}</b><span>from ${money(n??v[1])}</span>${ic('arrow')}</button></li>`}).join('')}</ul></div></section>`:''}
<section class="td-bench"><div class="wrap"><h2>${{repair:'On the bench',buy:'Ready to take home',sell:'What we buy',accessories:'Made to go with it'}[S.section]}</h2>${productGrid(RK.items(8),S.section)}</div></section>
<section class="td-close"><div class="wrap"><div class="td-coil" aria-hidden="true"></div><div><h2>Put back together, properly.</h2><ol>${RK.steps().map(s=>`<li><b>${s[0]}</b> ${s[1]}</li>`).join('')}</ol></div><div class="td-shop"><b>%%branch%%</b><p>%%address%%</p>${btn('Find us','stores')}${btn('Check a repair','status','outline')}</div></div></section>
${RK.others().length?`<nav class="td-more" aria-label="More">${RK.others().map(x=>`<button ${RK.goto(x)}><b>${labels[x]}</b>${ic('arrow','big')}</button>`).join('')}</nav>`:''}</div>${RK.must()}`}
function footer(){return newsletterSection()+`<footer class="lx td-foot"><div class="wrap"><div>${logo()}</div><div>${publicContactLinks(SHOP.publicContact)}</div><div class="lx-links">${RK.help()}${RK.legal()}</div><p>${RK.base()}</p></div></footer>`}

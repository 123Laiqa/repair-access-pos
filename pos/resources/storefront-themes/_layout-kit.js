/* Shared helpers for designs with their own layout. Data, booking, basket and checkout stay in the core template. */
const RK={
 copy(){const s=S.section,d={repair:['Repairs',MERCHANT_COPY.headline,MERCHANT_COPY.intro,'Search your device or model'],buy:['Phones and tech','Find your next phone.','New and refurbished devices, ready to reserve and collect.','Search phones, laptops and more'],sell:['Sell your device','Turn your old tech into cash.','Pick your model and condition to see what we pay.','Search the device you want to sell'],accessories:['Accessories','The right fit for your device.','Cases, chargers, audio and more for the devices you own.','Search cases, chargers, headphones…']}[s];return{tag:d[0],h:esc(d[1]),p:esc(d[2]),ph:d[3]}},
 search(label='Search'){const c=RK.copy();return `<div class="searchwrap"><form class="searchbar" id="hero-search">${ic('search')}<input id="heroquery" autocomplete="off" aria-label="${c.ph}" placeholder="${c.ph}"><button class="btn">${label}</button></form><div id="suggestions"></div></div>`},
 items(n,section=S.section){if(section==='buy'){const t=homeBuyItems('trending',p=>true,n);return t.length?t:products.filter(p=>p.channel==='buy').slice(0,n)}const l=products.filter(p=>p.channel===section);return (section==='sell'?modelCards(l):l).slice(0,n)},
 count(){return S.cart.reduce((n,p)=>n+p.qty,0)||''},
 tabs(cls=''){return navTabs.length<2?'':`<nav class="lx-tabs lx-desk ${cls}" aria-label="Main services">${navTabs.map(t=>sectionBtn(t)).join('')}</nav>`},
 tools(words=false){const w=(t)=>words?`<span class="smalltext">${t}</span>`:'';return `<div class="lx-tools"><button class="iconbtn storehead" ${act('stores')} aria-label="Our store">${ic('pin')}${w('Our store')}</button><button class="iconbtn statushead" ${act('status')} aria-label="Check status">${ic('package')}${w('Check status')}</button><button class="iconbtn" ${act('account')} aria-label="My account">${ic('user')}</button><button class="iconbtn" ${act('basket')} aria-label="Basket">${ic('bag')}<b>${RK.count()}</b></button></div>`},
 burger(){return `<button class="iconbtn lx-mob" ${act('mobile-menu')} aria-label="Open menu">${ic('menu','big')}</button>`},
 nav(cls=''){return `<nav class="navinner lx-desk ${cls}" aria-label="${labels[S.section]} categories">${categoryNav(S.section).map(n=>`<button ${act('nav',`data-value="${esc(n)}"`)}>${esc(n)}</button>`).join('')}</nav><div id="mega"></div>`},
 open(p){return act('product',`data-value="${p.id}"`)},
 /* Tint the drawing with the item's own colour when the shop recorded one. */
 tint(p){const c=String(p.raw?.colour||'').toLowerCase(),m={black:'#3b3f45',graphite:'#54575c',grey:'#8b8f94',gray:'#8b8f94',silver:'#c9ced3',white:'#e9ebec',starlight:'#ebe5da',gold:'#d9bd8b',blue:'#5f86b8',green:'#6f9a80',red:'#c2453f',purple:'#9385b8',pink:'#e3a9b8',yellow:'#e8cf6a',orange:'#d67b49'};return m[Object.keys(m).find(k=>c.includes(k))]||p.hex},
 pic(p,view='both',cls=''){return img(p.art,RK.tint(p),cls,view,p.name)},
 sub(p){return [p.storage,p.colour,p.grade].filter(Boolean).join(' · ')},
 price(p,mode=S.section){return mode==='repair'?'':`<b class="lx-price">${mode==='sell'?'Up to ':''}${money(p.price)}</b>`},
 cats(){return catalogueCategories()},
 cat(c){return act('category',`data-value="${esc(c[0])}"`)},
 brands(){return brandsForSection()},
 brand(b){return act('brand',`data-value="${esc(b)}"`)},
 services(n=99){return S.section==='repair'?repairServices.slice(0,n):[]},
 service(v){return act('repair-service-start',`data-value="${v[0]}"`)},
 others(){return tabs.filter(t=>t!==S.section)},
 goto(t){return act('section',`data-value="${t}"`)},
 main(){return storeList[defaultBranchIndex()]||{}},
 steps(){return S.section==='repair'?[['Choose your device','Find your brand and model.'],['Pick the repair','Tell us what is wrong.'],['Book a time','Choose a branch and an appointment.'],['Collect it','We tell you when it is ready.']]:S.section==='sell'?[['Find your device','Choose model, storage and condition.'],['See the price','An online valuation.'],['Bring it in','We check it with you.'],['Get paid','Once you accept.']]:[['Choose','Compare what is in stock.'],['Reserve','Pick your branch.'],['Collect','Pay at the counter.']]},
 /* What every shop needs on its home page whatever the design: giveaway, sell notes, ways to pay, how to reach the shop. */
 must(){const s=S.section;return (s==='sell'&&!RK.items(1).length?section('Get your valuation in store','<div class="card stack" data-sell-empty><p>Online trade-in prices are not listed yet. Bring your device to the store and the team will value it for you.</p>'+btn('Find our store','stores')+'</div>'):'')+(s==='sell'?sellConditionOverview():'')+giveawayBanner()+(s==='buy'||s==='accessories'?section('Pay at the counter',`<div class="row between" style="flex-wrap:wrap"><p>Reserve online and pay at the shop when you collect.</p>${paylogos()}</div>`,'','','tight'):'')},
 quote(){return S.section==='repair'&&MERCHANT_COPY.canQuote?`<p>${repairQuotationLink()}</p>`:''},
 help(){return ['My Account','Check Status','Delivery Information','Returns & Refunds','Warranty Information','FAQs','Contact Us'].map(l=>RK.flink(l)).join('')},
 legal(){return ['About Us','Terms & Conditions','Privacy Policy','Cookie Policy'].map(l=>RK.flink(l)).join('')},
 flink(l){return `<a href="${l==='Contact Us'?'#/stores':'#'}" ${act('footer-link',`data-value="${esc(l)}"`)}>${esc(l)}</a>`},
 base(){return `<small>© ${new Date().getFullYear()} %%merchant%%</small> <a href="/pos">Staff sign in</a>`},
 parts(){return Array.isArray(window.raPartsCatalogue)?window.raPartsCatalogue:[]},
 img:{},
 /* A drawing as an image address, for designs that draw every product themselves. */
 svg(box,body){return 'data:image/svg+xml;charset=utf-8,'+encodeURIComponent('<svg xmlns="http'+'://www.w3.org/2000/svg" viewBox="'+box+'">'+body+'</svg>')},
 /* Lowest price for one service on one model, and the price words that go with it. */
 cost(p,v){const q=Object.values(p.branchRepairPrices?.[v[3]]||{}).filter(n=>Number.isSafeInteger(n)&&n>=0),n=q.length?Math.min(...q)/100:Number(v[1]);return{n,from:new Set(q).size>1}},
 costText(p,v){const c=RK.cost(p,v);return (c.from?'from ':'')+money(c.n)},
 /* Lowest price for a service on any model. */
 least(name){const l=[];for(const p of products)if(p.channel==='repair')for(const v of p.services||[])if(v[0]===name)l.push(RK.cost(p,v).n);return l.length?Math.min(...l):null},
 repairs(){return products.filter(p=>p.channel==='repair')},
 /* Open the booking for one model with one service already chosen. */
 book(id,service){selectProduct(id);const v=(find(id)?.services||[]).find(x=>x[3]===service||x[0]===service);if(v){S.service=v[0];ensureBranch(false);rerender()}},
};

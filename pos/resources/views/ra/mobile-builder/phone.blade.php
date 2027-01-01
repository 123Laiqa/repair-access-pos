<style>
#handset{--accent:#164a83;color:#14223b;background:#f4f7fb;max-width:410px;margin:auto;border-radius:26px;overflow:hidden;box-shadow:0 12px 38px #10264222;border:5px solid #19263a;font:16px system-ui}
#handset *{box-sizing:border-box;overflow-wrap:anywhere}
#handset header{display:flex;gap:12px;align-items:center;padding:18px;font-weight:750;background:white}
#handset img{width:54px;height:42px;object-fit:contain}
#handset nav{display:flex;background:#fff;flex-wrap:wrap}
#handset button,#handset select{font:inherit;border-radius:12px;padding:12px;min-height:46px;border:1px solid #d4dfeb;background:white;color:#14223b;cursor:pointer;margin:3px 0;text-align:left;width:100%}
#handset nav button{flex:1;border:none;text-align:center;font-size:14px;border-radius:0}
#handset button.current,#handset button.primary,#handset .hero{background:var(--accent);color:#fff}
#handset .hero{padding:20px;border-radius:18px;margin-bottom:12px;background-image:radial-gradient(circle at 100% 0,#fff2 22%,transparent 22%,transparent 30%,#fff1 30%)}
#handset h2{font-size:24px;line-height:1.2;margin:4px 0;color:inherit}
#handset section{padding:14px;height:405px;overflow:auto}
#handset small{font:600 12px system-ui;letter-spacing:.04em}
#handset .grid{display:grid;gap:6px}
#handset.studio .grid{grid-template-columns:1fr 1fr}
#handset.studio .grid button{padding:24px 12px;border-top:5px solid var(--accent)}
#handset.bench section{background:#162335;color:white}
#handset.bench button{border-radius:4px}
#handset footer{padding:10px;background:#e3eaf4;color:#304462;text-align:center;font:13px system-ui}
@media(max-width:480px){#handset{border:0;border-radius:16px}#handset section{height:52dvh}}
</style>
<div id="handset">
<header><img hidden alt=""><span></span></header>
<nav aria-label="App services"></nav>
<section aria-live="polite"></section>
<footer>Sample data only · No bookings, orders or payments</footer>
</div>
<script nonce="{{ $nonce ?? '' }}">
(()=>{
 const items={{ Illuminate\Support\Js::from($items) }}, phone=document.querySelector('#handset'), area=phone.querySelector('section'), nav=phone.querySelector('nav');
 const titles={repair:'Repair',buy:'Buy',sell:'Sell',accessories:'Accessories',parts:'Parts',bulk:'Bulk repairs',history:'Orders'};
 const money=n=>'£'+Number(n).toFixed(2);
 function node(tag,label,parent=area,cls=''){
   const el=document.createElement(tag);el.className=cls;el.textContent=label;parent.append(el);return el
 }
 function button(label,click,parent=area,cls=''){
   const el=node('button',label,parent,cls);el.type='button';el.onclick=click;return el
 }
 function screen(title,kicker){
   area.replaceChildren();area.scrollTop=0;
   const hero=node('div','',area,'hero');node('small',kicker,hero);node('h2',title,hero)
 }
 function pick(label,values){
   const field=node('label',label), select=node('select','',field);
   values.forEach(v=>node('option',v,select));return select
 }
 window.drawApp=cfg=>{
   const {brand,theme,services}=cfg;
   phone.style.setProperty('--accent',brand.colour);phone.style.fontFamily=brand.font;
   phone.className=theme.split('@')[0];
   phone.querySelector('header span').textContent=brand.name;
   const img=phone.querySelector('img');img.hidden=!brand.logo;if(brand.logo)img.src=brand.logo;
   nav.replaceChildren();
   if(!services.length){screen('Select a service','PREVIEW');return}
   const basket=[];
   function open(key){
     const stock=items.filter(i=>i.channel===({bulk:'repair',history:'parts'}[key]||key)),trade=key==='parts';
     [...nav.children].forEach(el=>el.classList.toggle('current',el.textContent===titles[key]));
     function list(){
       if(key==='history'){
         screen('Order history','DEMO TRADE ACCOUNT');
         button('Sample order 001 · Accepted',()=>{
           screen('Invoice 001','SAMPLE · ACCEPTED');
           node('p','2 × '+stock[0].name);node('p',money(stock[0].price*2)+' ex VAT · '+money(stock[0].price*2.4)+' including VAT');
           button('Back to orders',list)
         });
         return
       }
       if(key==='bulk'){
         screen('Bulk repairs','DEMO TRADE ACCOUNT');
         const batch=[];
         function add(){
           const model=pick('Device '+(batch.length+1),stock.map(i=>i.name));
           const issue=pick('Repair',[]);
           model.onchange=()=>{issue.replaceChildren();stock[model.selectedIndex].services.forEach(s=>node('option',s[0],issue))};model.onchange();
           batch.push([model,issue])
         }
         add();add();
         button('Review batch',()=>review('Repair batch',batch.map(([model,issue])=>model.value+' · '+issue.value).join(' / '),list),area,'primary');
         return
       }
       screen(({repair:'What needs fixing?',buy:'Find your next device',sell:'Get a trade-in offer',accessories:'Everyday essentials',parts:'Trade catalogue'})[key],trade?'DEMO TRADE ACCOUNT · EX VAT':'EXPLORE / '+titles[key].toUpperCase());
       if(basket.length)button('View basket ('+basket.length+')',cart,area,'primary');
       const category=pick('Category',['All',...new Set(stock.map(i=>i.cat))]);
       const grid=node('div','',area,'grid');
       function filter(){
         grid.replaceChildren();
         const seen=new Set();
         stock.filter(i=>category.value==='All'||category.value===i.cat).forEach(i=>{
           if(key==='sell' && seen.has(i.name))return;seen.add(i.name);
           const desc=key==='buy'?' · '+i.storage+' · Grade '+i.grade:'';
           button(i.name+desc+(['repair','sell'].includes(key)?'':' · '+money(i.price)),()=>detail(i),grid)
         })
       }
       category.onchange=filter;filter()
     }
     function finish(title,summary){
       screen(title,'SIMULATION COMPLETE');node('p',summary);node('p','Nothing was sent or charged.');button('Start again',list,area,'primary')
     }
     function detail(i){
       screen(i.name,titles[key].toUpperCase()+' / '+i.cat);
       if(key==='repair'){
         const service=pick('Choose a repair',i.services.map(s=>s[0]+' · '+money(s[1])));
         const slot=pick('Sample appointment',['Tuesday 10:00','Wednesday 14:30']);
         button('Review booking',()=>review('Repair booking',i.name+' · '+service.value+' · '+slot.value,()=>detail(i)),area,'primary')
       }else if(key==='sell'){
         const offers=stock.filter(x=>x.name===i.name);
         const offer=pick('Storage and condition',offers.map(o=>o.storage+' · '+o.condition));
         const value=node('p','');
         offer.onchange=()=>{const o=offers[offer.selectedIndex];value.textContent=o.conditionBullets.join(' · ')+' — '+money(o.price)};offer.onchange();
         button('Review offer',()=>review('Trade-in',i.name+' · '+offer.value+' · '+value.textContent,()=>detail(i)),area,'primary')
       }else{
         node('p',[i.colour,i.storage,...(i.models||[]),money(i.price)+(trade?' ex VAT':'')].filter(Boolean).join(' · '));
         const qty=pick('Quantity',Array.from({length:Math.min(10,i.stock)},(_,j)=>j+1));
         button('Add to basket',()=>{basket.push({i,n:+qty.value});cart()},area,'primary')
       }
       button('Back to catalogue',list)
     }
     function cart(){
       screen('Your basket',trade?'TRADE ACCOUNT':'COLLECTION');
       basket.forEach(({i,n},j)=>button(n+' × '+i.name+' · '+money(i.price*n)+' · Remove',()=>{basket.splice(j,1);basket.length?cart():list()}));
       const total=basket.reduce((a,x)=>a+x.i.price*x.n,0);
       const summary=trade?money(total)+' ex VAT · '+money(total*1.2)+' incl. sample VAT · On account':money(total)+' · Pay at collection';
       node('p',summary);
       button('Review checkout',()=>review('Order',summary,cart),area,'primary');button('Continue shopping',list)
     }
     function review(title,summary,back){
       screen('Review details',title.toUpperCase());node('p',summary);
       button('Simulate confirmation',()=>{if(title==='Order')basket.length=0;finish(title+' preview',summary)},area,'primary');
       button('Edit',back)
     }
     list()
   }
   services.forEach(k=>button(titles[k],()=>open(k),nav));open(services[0])
 };
 @if($data) window.drawApp({{ Illuminate\Support\Js::from($data) }}); @endif
})();
</script>

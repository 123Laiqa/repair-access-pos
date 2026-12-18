
{
const $=s=>document.querySelector(s), $$=s=>[...document.querySelectorAll(s)];
const RM=matchMedia('(prefers-reduced-motion: reduce)');
const reduce=()=>RM.matches;
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const svg=(d,c='currentColor',w=20)=>`<svg width="${w}" height="${w}" viewBox="0 0 24 24" fill="none" stroke="${c}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
const chev='<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
const ini=n=>n.replace(/[^A-Za-z0-9 ]/g,'').split(' ').filter(Boolean).slice(0,2).map(w=>w[0]).join('').toUpperCase();

/* marquee */
const words=['Repair tickets','Fast checkout','Central IMEI history','Website theme store','Stock and parts','Trade buying','Customer texts','Repair Agent AI','Integrations','Sell my device','Retail and trade','Lock screen widget'];
$('#mtrack').innerHTML=[...words,...words].map(w=>`<span>${w}</span>`).join('');

/* header, progress bar */
const hdr=$('#hdr'),bar=$('#bar');
const onScroll=()=>{const y=scrollY,h=document.documentElement.scrollHeight-innerHeight;bar.style.transform=`scaleX(${h>0?y/h:0})`;hdr.classList.toggle('sc',y>8)};
addEventListener('scroll',onScroll,{passive:true});onScroll();
const closeMob=()=>{hdr.classList.remove('open');$('#burger').setAttribute('aria-expanded','false')};
$('#burger').addEventListener('click',()=>{const o=hdr.classList.toggle('open');$('#burger').setAttribute('aria-expanded',o)});
$('#mnav').addEventListener('click',e=>{if(e.target.closest('a'))closeMob()});

/* reveal on scroll */
const countUp=el=>{const n=+el.dataset.count||+el.dataset.n,pre=el.dataset.pre||'';if(reduce()){el.textContent=pre+n.toLocaleString('en-GB');return}const t0=performance.now(),d=1100;const f=t=>{const k=Math.min(1,(t-t0)/d),v=Math.round(n*(1-(1-k)**3));el.textContent=pre+v.toLocaleString('en-GB');if(k<1)requestAnimationFrame(f)};requestAnimationFrame(f)};
const io=new IntersectionObserver(es=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');e.target.querySelectorAll?.('[data-count]').forEach(countUp);io.unobserve(e.target)}}),{threshold:.15,rootMargin:'0px 0px -40px 0px'});
const watchRv=root=>root.querySelectorAll('.rv,.fc').forEach(el=>io.observe(el));
watchRv(document);

/* cursor */
const dot=$('#cdot'),ring=$('#cring');let mx=-100,my=-100,rx=-100,ry=-100,cOn=false;
const loop=()=>{rx+=(mx-rx)*.18;ry+=(my-ry)*.18;ring.style.transform=`translate(${rx}px,${ry}px)`;if(cOn)requestAnimationFrame(loop)};
const startCursor=()=>{if(cOn||reduce()||!matchMedia('(pointer:fine)').matches)return;cOn=true;document.body.classList.add('cm');requestAnimationFrame(loop)};
const stopCursor=()=>{cOn=false;document.body.classList.remove('cm')};
addEventListener('pointermove',e=>{if(e.pointerType!=='mouse')return;mx=e.clientX;my=e.clientY;dot.style.transform=`translate(${mx}px,${my}px)`;startCursor();document.body.classList.toggle('hot',!!e.target.closest('a,button,label,input,.th,.tile,.opt'))});
document.addEventListener('mouseleave',()=>document.body.classList.remove('cm'));
document.addEventListener('mouseenter',()=>{if(cOn)document.body.classList.add('cm')});

/* hero tilt + glow */
const hero=$('#hero'),tilt=$('#tilt');
hero.addEventListener('pointermove',e=>{if(reduce())return;const r=hero.getBoundingClientRect(),x=(e.clientX-r.left)/r.width,y=(e.clientY-r.top)/r.height;hero.style.setProperty('--hx',x*100+'%');hero.style.setProperty('--hy',y*100+'%');tilt.style.transform=`rotateY(${(x-.5)*10}deg) rotateX(${(.5-y)*8}deg)`});
hero.addEventListener('pointerleave',()=>{tilt.style.transform=''});

/* card spotlights */
$$('.fc,.icard').forEach(c=>c.addEventListener('pointermove',e=>{const r=c.getBoundingClientRect();c.style.setProperty('--mx',e.clientX-r.left+'px');c.style.setProperty('--my',e.clientY-r.top+'px')}));

/* ---------- Data: themes ---------- */
const TH=[['Fresh','#DDF4EC','#0A4F4A','#D9441F','#ffffff','Cracked screen? Fixed today.'],['Bold','#1E2A44','#ffffff','#F5B83D','#141C2E','Repairs done right, done fast.'],['Clean','#F4F1EA','#3A3A3A','#0B6B63','#ffffff','Your local phone experts.'],['Sunset','#FFE3D3','#5A1E0E','#E0532B','#FFF8F3','Fixed, tested, back to you.'],['Night','#101418','#E8F0EE','#2BD4A4','#0A0D10','Screens, batteries and more.'],['Lilac','#ECE6FF','#2E1A66','#6D4AE8','#ffffff','Book your repair online.'],['Trade Desk','#E8EEF3','#1B2A3A','#0B6B63','#ffffff','Trade prices after sign-up.'],['Accessory Bar','#FFF1D6','#4A3206','#D9441F','#ffffff','Cases, chargers and screen protectors.'],['Buyback','#DDF4EC','#08332F','#B8371A','#ffffff','Sell us your old phone today.']];
const TAGS=[['Retail'],['Retail','Sell'],['Retail','Accessories'],['Retail','Buy'],['Trade','Parts'],['Retail','Sell'],['Trade','Parts','Buy'],['Retail','Accessories'],['Buy','Sell']];
const PREM=[['Showroom','#0E1B19','#ffffff','#F5B83D','#08332F','Refurbished phones, graded and guaranteed.','Retail,Sell,Accessories'],['Wholesale Pro','#F2F7F5','#0A4F4A','#1D4ED8','#ffffff','Bulk devices and parts for the trade.','Trade,Parts,Buy'],['Parts Hub','#FFF7EC','#5A1E0E','#D9441F','#ffffff','Screens, batteries and parts in stock.','Trade,Parts,Accessories']];
const CATS=['All','Retail','Trade','Buy','Sell','Accessories','Parts'],TIERS=['All','Free','Premium'];
const ALLT=[...TH.map((t,i)=>({t,i,tags:TAGS[i]||['Retail'],p:0})),...PREM.map(t=>({t,i:-1,tags:t[6].split(','),p:1}))];
const nth=n=>`${n} theme${n===1?'':'s'}`;
const nCat=c=>c==='All'?ALLT.length:ALLT.filter(o=>o.tags.includes(c)).length;
const nTier=t=>ALLT.filter(o=>(t==='Premium')===!!o.p).length;
const CARDS={Retail:['Screen repair','From £89'],Trade:['Trade prices','Sign up to see'],Buy:['Refurbished phones','Graded A to C'],Sell:['Sell my device','Instant quote'],Accessories:['Cases and chargers','In stock'],Parts:['Screens and batteries','Bulk prices']};
const shot=o=>{const t=o.t,c=o.tags.slice(0,2).concat(o.tags.length<2?['Accessories']:[]).slice(0,2);return `<span class="scr9" style="background:${t[4]};color:${t[2]}"><span class="sb9"><i></i></span><span class="h9" style="color:${t[2]}"><span style="background:${t[3]}"></span>${esc(t[0])}<em></em></span><span class="hero9" style="background:${t[1]};color:${t[2]}"><b>${esc(t[5])}</b><small>Prices straight from the shop's POS.</small><span class="bt" style="background:${t[3]}">${o.tags.includes('Trade')?'Trade sign-up':'Book a repair'}</span></span><span class="g9" style="padding-top:9%">${c.map(k=>`<div style="color:${t[2]}"><i style="background:${t[3]}"></i><b>${CARDS[k][0]}</b>${CARDS[k][1]}</div>`).join('')}${['Sell','Accessories'].filter(k=>!c.includes(k)).slice(0,2).map(k=>`<div style="color:${t[2]}"><i style="background:${t[1]}"></i><b>${CARDS[k][0]}</b>${CARDS[k][1]}</div>`).join('')}</span></span>`};
const themeDoc=o=>{const t=o.t,tr=o.tags.includes('Trade');const cards=[...new Set([...o.tags,'Retail','Sell','Accessories'])].slice(0,4);return `<!DOCTYPE html><html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${esc(t[0])} theme · Your Shop</title><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet"><style>body{margin:0;font:16px/1.5 Inter,sans-serif;background:${t[4]};color:${t[2]}}a{color:inherit}h1,h2,h3{font-family:'Space Grotesk',sans-serif;margin:0;line-height:1.1}.w{max-width:1100px;margin:0 auto;padding:0 20px}.bar{background:${t[3]};color:#fff;text-align:center;font-size:14px;padding:8px}header .w{display:flex;align-items:center;gap:14px;height:70px}.lg{display:flex;align-items:center;gap:10px;font:700 22px 'Space Grotesk'}.lg i{width:30px;height:30px;border-radius:9px;background:${t[3]}}nav{margin-left:auto;display:flex;gap:20px;font-weight:600;font-size:15px}.hero{background:${t[1]};padding:72px 0}.hero h1{font-size:clamp(36px,6vw,64px);max-width:14ch}.hero p{font-size:19px;opacity:.85;margin:16px 0 26px;max-width:46ch}.b{display:inline-block;background:${t[3]};color:#fff;font-weight:600;padding:14px 24px;border-radius:999px;text-decoration:none}.b2{display:inline-block;margin-left:10px;font-weight:600;padding:14px 20px;border-radius:999px;border:2px solid currentColor;text-decoration:none}.sec{padding:60px 0}.g{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:16px;margin-top:24px}.c{border-radius:18px;padding:20px;background:rgba(127,127,127,.08);border:1px solid rgba(127,127,127,.15)}.c i{display:block;height:120px;border-radius:12px;background:${t[1]};margin-bottom:14px}.c b{display:block;font:600 19px 'Space Grotesk'}.c span{opacity:.75}.p{font-weight:700;color:${t[3]};margin-top:8px}.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:24px}.steps div{border-left:4px solid ${t[3]};padding:6px 14px}footer{background:${t[1]};padding:40px 0;font-size:14px;opacity:.95}.note{position:fixed;bottom:14px;left:50%;transform:translateX(-50%);background:#08332F;color:#fff;font-size:13px;padding:8px 14px;border-radius:10px}@media(max-width:700px){nav{display:none}.steps{grid-template-columns:1fr}}</style></head><body><div class="bar">${tr?'Trade prices show once your trade account is approved':'Same day repairs on most phones. Walk in or book online.'}</div><header><div class="w"><span class="lg"><i></i>Your Shop</span><nav><a>Repairs</a><a>Shop</a><a>Sell my device</a><a>${tr?'Trade sign-up':'Contact'}</a></nav></div></header><section class="hero"><div class="w"><h1>${esc(t[5])}</h1><p>${tr?'Browse every device and part. Sign up for a trade account to see prices and order in bulk.':'Book online, drop in and collect the same day. Every price comes straight from our shop POS.'}</p><a class="b">${tr?'Apply for a trade account':'Book a repair'}</a><a class="b2">${tr?'Browse parts':'See prices'}</a></div></section><section class="sec"><div class="w"><h2>${tr?'Popular with the trade':'Popular repairs'}</h2><div class="g">${(tr?[['iPhone 17 battery','Trade price after sign-up'],['iPhone 16 screen','Trade price after sign-up'],['Galaxy S25 screen','Trade price after sign-up'],['USB-C charging port','Trade price after sign-up']]:[['Screen repair','iPhone 13 from £89'],['Battery','iPhone 12 from £49'],['Charging port','From £45'],['Back glass','From £69']]).map(x=>`<div class="c"><i></i><b>${x[0]}</b><span>${x[1]}</span></div>`).join('')}</div></div></section><section class="sec" style="padding-top:0"><div class="w"><h2>Shop by</h2><div class="g">${cards.map(k=>`<div class="c"><b>${CARDS[k][0]}</b><span>${CARDS[k][1]}</span><div class="p">Browse</div></div>`).join('')}</div></div></section><section class="sec" style="padding-top:0"><div class="w"><h2>How it works</h2><div class="steps"><div><b>1. Book</b><br>Pick your phone and repair online.</div><div><b>2. Drop in</b><br>Bring it to the shop at a time that suits you.</div><div><b>3. Collect</b><br>We text you when it's ready.</div></div></div></section><footer><div class="w"><b>Your Shop</b> · 1 High Street · Built with the ${esc(t[0])} theme from the Repair Access theme store</div></footer><div class="note">Theme preview with sample shop details</div></body></html>`};

/* ---------- Data: integrations (from the top 20 competitor research, 18 Dec 2026) ---------- */
const INT=[
 {k:'payments',n:'Payments and card terminals',s:'Card, contactless and online payments',c:'#0B6B63',ic:'M3 6h18v12H3zM3 10h18M7 15h3',items:[['SumUp','Card terminals and online payments',1],['Worldpay','Card terminals for UK shops',1],['Stripe','Online payments with Apple Pay, Google Pay and Klarna',7],['Square','Card readers and payments',5],['PayPal','Online and in-person payments',4],['Paymentsense','UK card terminals',3],['Dojo','UK card terminals',0],['Apple Pay and Google Pay','Phone and watch payments',2],['Klarna and Clearpay','Let customers pay in instalments',1]]},
 {k:'accounting',n:'Accounting',s:'Sales, VAT and invoices sent to your books',c:'#1D4ED8',ic:'M4 4h16v16H4zM8 9h8M8 13h8M8 17h5',items:[['Xero','Sales, refunds and VAT sent to Xero every day',9],['QuickBooks','Sales and invoices sent to QuickBooks',8],['Sage','Daily takings sent to Sage',3],['FreeAgent','Sales and expenses for sole traders',1],['KashFlow','Invoices and takings for small UK shops',1]]},
 {k:'ecommerce',n:'Online shops and marketplaces',s:'Sell your stock online, kept in sync',c:'#6D4AE8',ic:'M5 7h14l-1.5 9h-11zM9 7a3 3 0 0 1 6 0M9 20h.01M16 20h.01',items:[['WooCommerce','Stock and prices kept in sync with your WordPress shop',8],['Shopify','Sell online with one stock count',7],['BigCommerce','Online store sync',2],['eBay','List phones and parts on eBay',1],['Back Market','Sell refurbished phones on Back Market',0],['Amazon','List accessories on Amazon',0],['Etsy','List handmade and custom accessories',1],['OpenCart','Online store sync',1]]},
 {k:'parts',n:'Parts suppliers and trade',s:'Order parts without leaving the POS',c:'#D9441F',ic:'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',items:[['Repair Access Trade','Order from trade sellers on Repair Access with live delivery tracking',0],['MobileSentrix','Order parts, including MobileSentrix UK',1],['Injured Gadgets','Parts ordering and price lists',1],['Wholesale Gadget Parts','Parts ordering',2],['Mobile Defenders','Parts ordering',1],['Phone LCD Parts','Screens and parts ordering',1],['iFixit','Parts and repair guides',1],['Reusely','Trade-in and buyback quotes',1]]},
 {k:'checks',n:'Device checks',s:'IMEI, blacklist and diagnostics',c:'#0A4F4A',ic:'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM9 11l2 2 4-4',items:[['Central IMEI history','Built in: how often a phone was sold, bought in and repaired',0],['M360','IMEI network and blacklist check, diagnostics and data erasure',1],['CheckMEND','Lost and stolen checks for the UK',0],['PhoneCheck','Device diagnostics and certified data erasure',0]]},
 {k:'messaging',n:'Texts, email and calls',s:'Keep customers posted automatically',c:'#B7791F',ic:'M4 5h16v11H8l-4 4z',items:[['Twilio','Text messages when a repair is ready',2],['The SMS Works','UK text messages',1],['Clickatell','Text messages',1],['WhatsApp Business','Repair updates and replies on WhatsApp',2],['Messenger and Instagram Direct','Answer messages from the POS',1],['Outlook and Office 365','Send and log email',2],['Resend','Repair and receipt emails',1],['Aircall','Calls logged against customers',1],['3CX','Phone system with caller pop-ups',1]]},
 {k:'marketing',n:'Marketing and reviews',s:'Posts, ads and review requests',c:'#C13584',ic:'M3 11l14-6v14L3 13zM17 9h3M17 13h3',items:[['Mailchimp','Email campaigns to your customers',5],['Klaviyo','Email and text campaigns',2],['Facebook and Instagram','Post offers and new stock',2],['Google Business Profile','Posts, opening hours and review replies',0],['Google Ads','Daily ad results on your POS screen',0],['TikTok','Post short videos of repairs and stock',0],['Birdeye','Ask happy customers for a Google review',1]]},
 {k:'shipping',n:'Shipping and delivery',s:'Labels, couriers and tracking',c:'#4F6A66',ic:'M3 7h11v9H3zM14 10h4l3 3v3h-7zM7 19a1.5 1.5 0 1 0 0-.1M17 19a1.5 1.5 0 1 0 0-.1',items:[['ShipStation','Shipping labels for online orders',3],['Shippo','Shipping labels and tracking',1],['ShipRush','Shipping labels',1],['Royal Mail','UK postage and tracking',0],['DPD','Next day courier labels',0],['Same-day rider','Immediate delivery between trade sellers and shops',0]]},
 {k:'calendar',n:'Calendar and booking',s:'Bookings straight into your calendar',c:'#1877F2',ic:'M4 5h16v15H4zM4 10h16M9 3v4M15 3v4',items:[['Google Calendar','Online bookings in your Google Calendar',4],['Outlook Calendar','Online bookings in Outlook',2],['iCal','Calendar feed for any calendar app',1]]},
 {k:'automation',n:'Automation and reports',s:'Connect anything else',c:'#23403D',ic:'M13 2L4 14h7l-1 8 9-12h-7z',items:[['Zapier','Connect thousands of apps without code',7],['Make','Visual automations',2],['n8n','Open source automations',2],['Webhooks and API','Send POS events to your own systems',0],['Power BI','Reports on your sales and repairs',1],['Looker Studio','Dashboards from your POS data',1],['AI agents (MCP)','Let AI tools like Claude read and act on your POS data',1]]}
];
const INTN=INT.reduce((a,c)=>a+c.items.length,0);
const LIVE=new Set(['SumUp','Worldpay','Stripe','Central IMEI history']);const soon=n=>LIVE.has(n)?'':'<small class="soon">Soon</small>';
const lgChip=(n,c)=>`<span class="lg"><u style="background:${c}">${esc(ini(n))}</u>${esc(n)}${soon(n)}</span>`;
const cntTxt=n=>n?`Offered by ${n} of the top 20`:'Extra on Repair Access';

/* ---------- Data: features and apps ---------- */
const IC={repairs:'M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18v3h3l6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.5-2.5z',checkout:'M3 6h18v12H3zM3 10h18M7 15h3',stock:'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8',trade:'M7 7h11l-3-3M17 17H6l3 3',marketing:'M3 11l14-6v14L3 13zM17 9h3M17 13h3',manager:'M4 7h10M18 7h2M4 17h4M12 17h8M16 5v4M10 15v4',imei:'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM9 11l2 2 4-4',modes:'M4 6h16M4 12h10M4 18h16',pos:'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM11 18h2',retail:'M4 9l1.5-5h13L20 9M4 9h16v11H4zM9 20v-6h6v6',tradeapp:'M3 7h18v13H3zM8 7V4h8v3M3 12h18',desktop:'M3 4h18v12H3zM8 20h8M12 16v4',widget:'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM9 7h6v4H9z',agent:'M12 3l2.2 5.3L20 9l-4.5 3.8L17 19l-5-3-5 3 1.5-6.2L4 9l5.8-.7z',search:'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-5-5',store:'M4 9l1.5-5h13L20 9M4 9h16v11H4z',all:'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z'};
const FEAT=[
 {k:'repairs',n:'Repairs and tickets',s:'Book in, quote and track every job',t:'Book in a repair in under a minute, then track it to collection.',p:[['Search first','Type a model like iPhone 17 and jump straight to its repairs.'],['Step by step booking','Device type, model, repair, then just the customer\'s name and phone.'],['Job done in one tap','The booking lands in your repairs list with its quote and status.'],['Texts when ready','The customer gets a text when the repair is ready to collect.']],v:[['#1044','iPhone 17 · Battery','Booked in'],['#1043','Galaxy S25 · Screen','Repairing'],['#1042','iPad Air · Charging port','Ready']],demo:1},
 {k:'checkout',n:'One checkout',s:'Repairs, accessories and devices at one till',t:'Take payment for repairs, accessories and devices at one till.',p:[['Card terminals','Works with SumUp and Worldpay card terminals.'],['Split and deposit','Take a deposit at booking and the rest at collection.'],['Receipts by text or email','Or print them, if your customer prefers.'],['End of day','Takings by card, cash and online, ready for your books.']],v:[['Screen repair','iPhone 13','£89'],['Tempered glass','Accessory','£12'],['Total paid','Card on SumUp','£101']]},
 {k:'stock',n:'Stock and parts',s:'Low stock warnings before you run out',t:'Know what parts and devices you have, and order before you run out.',p:[['Low stock in orange','Parts below your level show in orange on the home screen.'],['Order from trade sellers','Repair Agent can find the part and order it with delivery.'],['Devices with IMEI','Every phone you buy in or sell is tracked by its IMEI.'],['Stock takes','Count with your phone camera and fix the differences.']],v:[['iPhone 17 battery','2 left','Low'],['iPhone 16 screen','14 in stock','OK'],['USB-C port flex','6 in stock','OK']]},
 {k:'trade',n:'Retail and trade',s:'Both sides in one system',t:'Serve walk-in customers and trade buyers from one POS.',p:[['Trade prices','Your trade buyers see their own prices after sign-up.'],['Retail to trade jobs','Send a repair to a trade repairer and track it back.'],['One stock count','Stock moves between retail and trade without double entry.'],['Reports split','See retail and trade takings side by side.']],v:[['Retail','Walk-ins and online','62%'],['Trade','Bulk orders and repairs','38%'],['Stock moves today','Between both sides','24']]},
 {k:'marketing',n:'Marketing',s:'Posts, ads and reviews from the POS',t:'Post offers, run ads and win reviews without leaving the POS.',p:[['Social posts','Post to Facebook and Instagram. Repair Agent can write them.'],['Google Business Profile','Update hours and reply to reviews.'],['Google Ads results','See what your ads brought in, every day.'],['Review requests','Ask happy customers for a Google review by text.']],v:[['New 5 star review','"Fixed in an hour."','Now'],['Instagram post','Black Friday screens','Scheduled'],['Google Ads','12 calls this week','+20%']]},
 {k:'manager',n:'Feature manager',s:'Turn features on and off like plugins',t:'Turn features on and off like plugins, so your menu only shows what you use.',p:[['Starter menu','New shops start with the basics switched on.'],['Switch on when ready','Add trade, marketing or online booking when you need them.'],['Per staff member','Choose what each person can see and do.'],['Nothing lost','Switching a feature off keeps its data safe.']],v:[['Repairs','Always on','On'],['Online booking','Website slots','On'],['Trade buying','For trade sellers','Off']]}
];
const APPS=[
 {k:'pos',ic:'pos',n:'POS app',s:'For owners and staff, iPhone and Android',t:'Run your shop from your phone.',p:[['Book and track repairs','The same booking flow as the counter screen.'],['Take payments','With a card terminal or tap to pay.'],['Check IMEI history','See a phone\'s full history before you buy it in.'],['Repair Agent in your pocket','Ask it to book, find parts or check stock.']],v:[['Booked today','12 repairs','+3'],['Ready to collect','5 repairs','Texted'],['Takings','£1,240','Today']]},
 {k:'retail',ic:'retail',n:'Retail customer app',s:'Your shop\'s own branded app for your customers',t:'Give your customers your own branded app.',p:[['Your name and colours','Built from your website theme, with your logo.'],['Book and track repairs','Customers book online and see live repair status.'],['Sell my device','Customers get a quote and book a drop-off.'],['Offers and loyalty','Send offers to customers who opted in.']],v:[['Your repair','iPhone 13 screen','Ready'],['Sell my device','iPhone 14 quote','£210'],['Offer','10% off cases','This week']]},
 {k:'trade',ic:'tradeapp',n:'Trade buyer app',s:'For the trade customers who buy from you',t:'Let your trade customers order from you on their phone.',p:[['Trade prices after sign-up','Buyers see prices once you approve their account.'],['Order in bulk','Parts and devices with stock shown live.'],['Delivery options','Collect, standard delivery or immediate delivery.'],['Live tracking','Buyers follow the rider on a map.']],v:[['Order TR-2291','iPhone 17 battery','On the way'],['Order TR-2287','20 iPhone 12 screens','Delivered'],['Credit','30 day account','£1,800']]},
 {k:'desktop',ic:'desktop',n:'Desktop app',s:'For Windows and Mac counters',t:'The full POS on your counter computer.',p:[['Works with your hardware','Receipt printers, label printers and barcode scanners.'],['Fast at the counter','Keyboard shortcuts for busy days.'],['Same account everywhere','Phone, tablet and desktop stay in sync.'],['Updates itself','New features arrive without reinstalling.']],v:[['Receipt printer','Connected','Ready'],['Label printer','Connected','Ready'],['Barcode scanner','Connected','Ready']]},
 {k:'widget',ic:'widget',n:'Lock screen widget',s:'Today\'s numbers on your lock screen',t:'See your shop at a glance without unlocking your phone.',p:[['Today\'s numbers','Booked, ready and takings on your lock screen.'],['Live alerts','New bookings, trade orders and low stock.'],['Shop wallpapers','Wallpapers in your shop colours.'],['iPhone and Android','Works on both.']],v:[['Booked','12','Today'],['Ready','5','Today'],['Takings','£1,240','Today']]},
 {k:'agent',ic:'agent',n:'Repair Agent AI',s:'An AI helper that does the clicking for you',t:'Ask Repair Agent in plain words. It does the clicking.',p:[['Books repairs','"Book an iPhone 17 battery for John" and it\'s done.'],['Finds parts','Searches trade sellers and shows ratings and prices.'],['Orders with delivery','Collect, standard or immediate delivery, then tracks the rider.'],['Asks first','It checks with you before it orders or spends money.']],v:[['You','Book an iPhone 17 battery for John',''],['Repair Agent','Done. Repair #1044 is booked.','✓'],['Repair Agent','Should I order the part?','?']],demo:2}
];

/* ---------- Nav ---------- */
const di=(href,ic,n,s,extra='')=>`<a class="di" href="${href}" ${extra}><span class="dic">${svg(IC[ic]||ic,'currentColor',18)}</span><span><b>${esc(n)}</b><small>${esc(s)}</small></span></a>`;
const intIc=c=>`<span class="dic" style="background:${c.c}1A;color:${c.c}">${svg(c.ic,'currentColor',18)}</span>`;
const MINI=[0,1,6,7];
const storeMenu=()=>`<div class="ddh">Find a theme</div><form class="tsd" data-tsd><input type="search" placeholder="Search ${ALLT.length} themes" aria-label="Search themes"><button class="btn p" type="submit">Search</button></form><div class="tmini">${MINI.map(i=>{const o=ALLT[i];return `<button type="button" data-topen="${i}" aria-label="Open the ${esc(o.t[0])} theme in a new tab">${shot(o)}<span style="display:block;padding:6px 4px 2px">${esc(o.t[0])}</span></button>`}).join('')}</div><div class="ddh">Filter the store</div><div class="tchips">${CATS.slice(1).map(c=>`<a href="#website" data-store data-cat="${c}">${c} <small style="margin-left:5px;opacity:.6">${nCat(c)}</small></a>`).join('')}${TIERS.slice(1).map(t=>`<a href="#website" data-store data-tier="${t}">${t} <small style="margin-left:5px;opacity:.6">${nTier(t)}</small></a>`).join('')}</div><a class="ddall" href="#website" data-store><span><b>Open the full theme store</b><br><small>${ALLT.length} themes with large previews</small></span>${svg('M5 12h14M13 6l6 6-6 6')}</a>`;
const featMenu=()=>FEAT.map(f=>di('#/features/'+f.k,f.k,f.n,f.s)).join('')+di('#imei','imei','Central IMEI history','A phone\'s sales and repairs across shops')+di('#modes','modes','Retail, trade or both','Pick the setup that fits your shop')+`<a class="ddall" href="#features"><span><b>See all features</b></span>${svg('M5 12h14M13 6l6 6-6 6')}</a>`;
const appMenu=()=>APPS.map(a=>di('#/apps/'+a.k,a.ic,a.n,a.s)).join('')+`<a class="ddall" href="#/apps/pos"><span><b>All our apps</b><br><small>iPhone, Android, Windows and Mac</small></span>${svg('M5 12h14M13 6l6 6-6 6')}</a>`;
const intMenu=()=>INT.map(c=>`<a class="di" href="#/integrations/${c.k}">${intIc(c)}<span><b>${esc(c.n)}</b><small>${c.items.slice(0,3).map(i=>esc(i[0])).join(', ')} and more</small></span></a>`).join('')+`<a class="ddall" href="#/integrations"><span><b>See all ${INTN} integrations</b><br><small>Built from what the top 20 repair POS systems offer</small></span>${svg('M5 12h14M13 6l6 6-6 6')}</a>`;
const NAV=[['store','Theme store',storeMenu,'wide'],['feat','Features',featMenu,''],['apps','Mobile',appMenu,''],['int','Integrations',intMenu,'wide r'],['demo','Try the POS',null,'#demo']];
$('#links').innerHTML=NAV.map(([k,n,m,c])=>m?`<div class="dd ${c}" data-dd="${k}"><button class="ddb" aria-expanded="false" aria-controls="dd-${k}">${n}${chev}</button><div class="ddm" id="dd-${k}">${m()}</div></div>`:`<a href="${c}">${n}</a>`).join('');
$('#mnav').innerHTML=NAV.map(([k,n,m,c])=>m?`<details data-md="${k}"><summary>${n}${chev}</summary><div class="mgrp">${m()}</div></details>`:`<a href="${c}">${n}</a>`).join('')+`<a href="https://pos.phonelabsburnley.co.uk/login">Log in</a><a class="btn p" href="https://pos.phonelabsburnley.co.uk/start-trial" style="margin-top:12px;justify-content:center">Start free trial</a>`;
const closeDD=except=>$$('.dd.open').forEach(d=>{if(d!==except){d.classList.remove('open');d.querySelector('.ddb').setAttribute('aria-expanded','false')}});
const openDD=d=>{closeDD(d);d.classList.add('open');d.querySelector('.ddb').setAttribute('aria-expanded','true')};
let ddT;
$$('.dd').forEach(d=>{
  d.addEventListener('pointerenter',e=>{if(e.pointerType!=='mouse')return;clearTimeout(ddT);openDD(d)});
  d.addEventListener('pointerleave',e=>{if(e.pointerType!=='mouse')return;ddT=setTimeout(()=>{d.classList.remove('open');d.querySelector('.ddb').setAttribute('aria-expanded','false')},180)});
  d.querySelector('.ddb').addEventListener('click',()=>{d.classList.contains('open')?closeDD():openDD(d)});
  d.querySelector('.ddm').addEventListener('click',e=>{if(e.target.closest('a'))closeDD()});
});
document.addEventListener('click',e=>{if(!e.target.closest('.dd'))closeDD()});
addEventListener('keydown',e=>{if(e.key==='Escape'&&$('.dd.open')){const d=$('.dd.open');closeDD();d.querySelector('.ddb').focus()}});
$$('#mnav details').forEach(d=>d.addEventListener('toggle',()=>{if(d.open)$$('#mnav details').forEach(o=>{if(o!==d)o.open=false})}));

/* ---------- Theme store ---------- */
let sel=0,live=false,touched=false;
const shelf=$('#shelf'),site=$('#site');
const drawShelf=()=>{shelf.innerHTML=TH.map((t,i)=>`<button class="th ${i===sel?'sel':''}" data-th="${i}" aria-pressed="${i===sel}"><span class="mini" style="background:${t[4]}"><i style="background:${t[4]};border-bottom:1px solid rgba(0,0,0,.06)"></i><i style="background:${t[1]};display:flex;align-items:center;padding:0 12px"><span style="display:block;width:60%;height:10px;border-radius:5px;background:${t[2]};opacity:.85"></span></i><i style="display:flex;align-items:center;padding:0 12px;gap:6px"><span style="display:block;width:44px;height:14px;border-radius:7px;background:${t[3]}"></span><span style="display:block;flex:1;height:6px;border-radius:3px;background:${t[2]};opacity:.2"></span></i></span><span class="meta"><b>${t[0]}</b><span class="free">Free</span></span></button>`).join('')};
const applyTheme=()=>{const t=TH[sel];site.style.setProperty('--sb',t[1]);site.style.setProperty('--sf',t[2]);site.style.setProperty('--sa',t[3]);site.style.setProperty('--sc',t[4]);$('#shl').textContent=t[5];$('#sname').style.color=t[2];$$('.snav i').forEach(i=>i.style.color=t[2])};
const setLive=v=>{live=v;$('#addr').textContent=v?'yourshop.co.uk':'testweb.yourshop.co.uk';const g=$('#golive');g.textContent=v?'Live ✓':'Go live';g.classList.toggle('live',v);$$('#launch .lstep').forEach((s,i)=>s.classList.toggle('on',v?i===2:i===(sel===0&&!touched?0:1)))};
shelf.addEventListener('click',e=>{const b=e.target.closest('[data-th]');if(!b)return;sel=+b.dataset.th;touched=true;drawShelf();applyTheme();setLive(false)});
$('#golive').addEventListener('click',()=>setLive(!live));
const shelfStep=d=>{const c=shelf.querySelector('.th');shelf.scrollBy({left:d*((c?.offsetWidth||220)+14),behavior:reduce()?'auto':'smooth'})};
$('#tprev').addEventListener('click',()=>shelfStep(-1));$('#tnext').addEventListener('click',()=>shelfStep(1));
shelf.addEventListener('keydown',e=>{if(e.key==='ArrowRight'){e.preventDefault();shelfStep(1)}if(e.key==='ArrowLeft'){e.preventDefault();shelfStep(-1)}});
drawShelf();applyTheme();

let tc='All',tt='All',lastFocus=null;
const tsx=$('#tsx'),tq=$('#tq'),tview=$('#tview');
const openTheme=k=>{const o=ALLT[k];if(!o)return;const html=themeDoc(o);let w=null;try{w=window.open('','_blank')}catch(_){}if(w&&w.document){try{w.document.open();w.document.write(html);w.document.close();return}catch(_){try{w.close()}catch(__){}}}$('#tvname').textContent=o.t[0]+' theme';$('#tvf').srcdoc=html;tview.hidden=false;document.body.classList.add('lock');$('#tvc').focus()};
const closeView=()=>{tview.hidden=true;$('#tvf').srcdoc='';if(tsx.hidden)document.body.classList.remove('lock')};
$('#tvc').addEventListener('click',closeView);
const drawStore=()=>{
  const q=tq.value.trim().toLowerCase();
  const L=ALLT.map((o,k)=>({...o,k})).filter(o=>(tc==='All'||o.tags.includes(tc))&&(tt==='All'||(tt==='Premium')===!!o.p)&&(!q||(o.t[0]+' '+o.t[5]+' '+o.tags.join(' ')+(o.p?' premium':' free')).toLowerCase().includes(q)));
  $('#tcat').innerHTML=CATS.map(c=>`<button class="chip ${c===tc?'sel':''}" data-tc="${c}" aria-pressed="${c===tc}">${c}</button>`).join('');
  $('#ttier').innerHTML=TIERS.map(c=>`<button class="chip ${c===tt?'sel':''}" data-tt="${c}" aria-pressed="${c===tt}">${c==='All'?'Free and premium':c}</button>`).join('');
  $('#tcount').textContent=L.length?`${nth(L.length)}. Tap a theme to open it in a new tab.`:'No themes match. Try another word or filter.';
  $('#tgrid').innerHTML=L.map(o=>`<div class="tcard"><button class="tphone" data-topen="${o.k}" aria-label="Open the ${esc(o.t[0])} theme in a new tab">${shot(o)}<span class="open">Open theme ↗</span></button><div class="tmeta"><b>${esc(o.t[0])}</b><span class="${o.p?'prem':'free'}">${o.p?'Premium':'Free'}</span></div><div class="ttags">${o.tags.join(' · ')}</div><div class="tacts"><button class="btn g" data-topen="${o.k}">Open theme</button>${o.p?'<button class="btn g" disabled>Coming soon</button>':`<button class="btn ${o.i===sel?'g':'p'}" data-use="${o.i}">${o.i===sel?'In use':'Use theme'}</button>`}</div></div>`).join('');
};
const openStore=()=>{lastFocus=document.activeElement;drawStore();tsx.hidden=false;document.body.classList.add('lock');tq.focus({preventScroll:true})};
const closeStore=()=>{tsx.hidden=true;document.body.classList.remove('lock');lastFocus?.focus?.({preventScroll:true})};
document.addEventListener('click',e=>{
  const o=e.target.closest('[data-topen]');if(o&&!o.closest('#tsx')){e.preventDefault();closeDD();openTheme(+o.dataset.topen);return}
  const a=e.target.closest('[data-store]');if(a){e.preventDefault();closeMob();closeDD();tc=a.dataset.cat||'All';tt=a.dataset.tier||'All';tq.value=a.dataset.q||'';openStore()}
});
document.addEventListener('submit',e=>{const f=e.target.closest('[data-tsd]');if(f){e.preventDefault();closeMob();closeDD();tc='All';tt='All';tq.value=f.querySelector('input').value;openStore()}});
$('#tsxc').addEventListener('click',closeStore);
tsx.addEventListener('click',e=>{
  const b=e.target.closest('button');if(!b)return;
  if(b.dataset.topen){openTheme(+b.dataset.topen);return}
  if(b.dataset.tc){tc=b.dataset.tc;drawStore();return}
  if(b.dataset.tt){tt=b.dataset.tt;drawStore();return}
  if(b.dataset.use){sel=+b.dataset.use;touched=true;drawShelf();applyTheme();setLive(false);closeStore();const s=shelf.querySelector('.th.sel');if(s)shelf.scrollLeft=s.offsetLeft-shelf.offsetLeft-4;showMain('website')}
});
tq.addEventListener('input',drawStore);
addEventListener('keydown',e=>{if(e.key!=='Escape')return;if(!tview.hidden){closeView();return}if(!tsx.hidden)closeStore()});

/* ---------- Integrations on the home page ---------- */
$('#igrid2').innerHTML=INT.map(c=>`<a class="icat rv" href="#/integrations/${c.k}"><span class="ih"><i style="background:${c.c}1A;color:${c.c}">${svg(c.ic,c.c,22)}</i><span><b>${esc(c.n)}</b><small>${esc(c.s)}</small></span></span><span class="lgs">${c.items.slice(0,5).map(i=>lgChip(i[0],c.c)).join('')}${c.items.length>5?`<span class="lg">+${c.items.length-5} more</span>`:''}</span><span class="go">See ${c.items.length} integrations →</span></a>`).join('');
$('#icount').textContent=`${INTN} integrations in ${INT.length} groups, based on what the top 20 repair shop POS systems offer.`;
watchRv($('#igrid2'));
$('#applinks').innerHTML=APPS.map(a=>`<a href="#/apps/${a.k}">${esc(a.n)}</a>`).join('');

/* ---------- Pages (each dropdown item opens its own page) ---------- */
const pg=$('#pg'),mainEl=$('main');
const vis=rows=>`<div class="pgvis">${rows.map((r,i)=>`<div class="vrow"><i style="background:${['#0B6B63','#D9441F','#1D4ED8'][i%3]}">${i+1}</i><span><b>${esc(r[0])}</b><br><small style="color:var(--mut)">${esc(r[1])}</small></span><em>${esc(r[2])}</em></div>`).join('')}</div>`;
const pts=p=>`<div class="pgpts">${p.map(x=>`<div class="pgpt"><i>${svg('M5 12l5 5 9-10','currentColor',20)}</i><div><b>${esc(x[0])}</b><p>${esc(x[1])}</p></div></div>`).join('')}</div>`;
const rel=(list,base)=>`<div class="rel">${list.map(x=>`<a href="${base}${x.k}"><b>${esc(x.n)}</b><small>${esc(x.s)}</small></a>`).join('')}</div>`;
const phero=(crumb,tag,h,lead,right,ctas)=>`<section class="pghero"><div class="wrap"><div class="crumb"><a href="#top">Home</a>›${crumb}</div><div class="pgh"><div><span class="tag">${tag}</span><h1>${esc(h)}</h1><p class="lead">${esc(lead)}</p><div class="cta" style="margin-top:26px">${ctas}</div></div><div>${right}</div></div></div></section>`;
const intItems=c=>`<div class="ilist">${c.items.map(i=>`<div class="iitem"><span class="ih"><u style="background:${c.c}">${esc(ini(i[0]))}</u><b>${esc(i[0])}</b></span><p>${esc(i[1])}</p><span class="cnt2">${LIVE.has(i[0])?'Available now':'Coming soon'}</span><small style="color:var(--mut);font-size:12px">${cntTxt(i[2])}</small></div>`).join('')}</div>`;
const PAGE={
  features:k=>{const f=FEAT.find(x=>x.k===k);if(!f)return null;return {title:f.n,html:phero(`<a href="#features">Features</a>›<span>${esc(f.n)}</span>`,'Feature',f.t,f.s+'.',vis(f.v),`<a class="btn p" href="https://pos.phonelabsburnley.co.uk/start-trial">Start free trial</a><a class="btn g" href="${f.demo?'#demo':'#features'}">${f.demo?'Try the booking demo':'All features'}</a>`)+`<section class="pgsec"><div class="wrap"><h2>What you get</h2>${pts(f.p)}</div></section><section class="pgsec alt"><div class="wrap"><h2>More features</h2>${rel(FEAT.filter(x=>x.k!==k),'#/features/')}</div></section>`}},
  apps:k=>{const a=APPS.find(x=>x.k===k);if(!a)return null;return {title:a.n,html:phero(`<span>Mobile</span>›<span>${esc(a.n)}</span>`,'App',a.t,a.s+'.',vis(a.v),`<a class="btn p" href="https://pos.phonelabsburnley.co.uk/start-trial">Start free trial</a><a class="btn g" href="${a.demo===2?'#video':'#demo'}">${a.demo===2?'Watch Repair Agent work':'Try the POS demo'}</a>`)+`<section class="pgsec"><div class="wrap"><h2>What it does</h2>${pts(a.p)}<p class="pnote">Apps are in testing and not in the app stores yet.</p></div></section><section class="pgsec alt"><div class="wrap"><h2>Our other apps</h2>${rel(APPS.filter(x=>x.k!==k),'#/apps/')}</div></section>`}},
  integrations:k=>{
    if(!k)return {title:'Integrations',html:phero('<span>Integrations</span>','Integrations',`${INTN} integrations for repair shops`,'Payments, accounting, parts suppliers, device checks, messaging and more. Picked from what the top 20 repair shop POS systems offer, plus a few only we have. Available now: SumUp, Worldpay and Stripe payments and Central IMEI history. The rest are on our roadmap and marked Coming soon.',`<div class="pgvis">${INT.slice(0,4).map(c=>`<div class="vrow"><i style="background:${c.c}">${svg(c.ic,'#fff',16)}</i><span><b>${esc(c.n)}</b><br><small style="color:var(--mut)">${c.items.slice(0,3).map(i=>esc(i[0])).join(', ')}</small></span><em>${c.items.length}</em></div>`).join('')}</div>`,'<a class="btn p" href="https://pos.phonelabsburnley.co.uk/start-trial">Start free trial</a>')+INT.map((c,i)=>`<section class="pgsec ${i%2?'alt':''}" id="ig-${c.k}"><div class="wrap"><h2><a href="#/integrations/${c.k}" style="color:inherit;text-decoration:none">${esc(c.n)}</a></h2>${intItems(c)}</div></section>`).join('')};
    const c=INT.find(x=>x.k===k);if(!c)return null;
    return {title:c.n,html:phero(`<a href="#/integrations">Integrations</a>›<span>${esc(c.n)}</span>`,'Integrations',c.n,c.s+'. Ones marked Coming soon are on our roadmap and not available yet.',`<div class="pgvis">${c.items.slice(0,4).map(i=>`<div class="vrow"><i style="background:${c.c}">${esc(ini(i[0]))}</i><span><b>${esc(i[0])}</b><br><small style="color:var(--mut)">${esc(i[1])}</small></span><em>${LIVE.has(i[0])?'Connect':'Coming soon'}</em></div>`).join('')}</div>`,'<a class="btn p" href="https://pos.phonelabsburnley.co.uk/start-trial">Start free trial</a><a class="btn g" href="#/integrations">All integrations</a>')+`<section class="pgsec"><div class="wrap"><h2>${c.items.length} integrations</h2>${intItems(c)}</div></section><section class="pgsec alt"><div class="wrap"><h2>Other integrations</h2>${rel(INT.filter(x=>x.k!==k).map(x=>({k:x.k,n:x.n,s:x.s})),'#/integrations/')}</div></section>`}
  }
};
let curPage='';
const showMain=id=>{pg.hidden=true;pg.innerHTML='';mainEl.hidden=false;curPage='';document.title=baseTitle;if(id){const t=document.getElementById(id);if(t)requestAnimationFrame(()=>t.scrollIntoView({behavior:'auto'}))}};
const baseTitle=document.title;
const route=()=>{
  const h=location.hash;
  const m=h.match(/^#\/(features|apps|integrations)(?:\/([\w-]+))?\/?$/);
  if(m){const r=PAGE[m[1]](m[2]||'');if(r){closeDD();closeMob();if(!tsx.hidden)closeStore();curPage=h;mainEl.hidden=true;pg.hidden=false;pg.innerHTML=r.html+`<section class="pgsec"><div class="wrap"><div class="cband"><div><h2>Ready when your shop is.</h2><p>Try Repair Access free, then pick the plan that fits.</p></div><div class="cta"><a class="btn w" href="https://pos.phonelabsburnley.co.uk/start-trial">Start free trial</a><a class="btn g" href="#demo">Try the POS</a></div></div></div></section>`;document.title=r.title+' · Repair Access';scrollTo(0,0);onScroll();return}}
  if(curPage||mainEl.hidden){const id=h.slice(1);showMain(id&&!id.startsWith('/')?id:'');if(!id)scrollTo(0,0);onScroll()}
};
addEventListener('hashchange',route);
document.addEventListener('click',e=>{const a=e.target.closest('a[href^="#"]');if(!a||a.hasAttribute('data-store'))return;const h=a.getAttribute('href');if(h.startsWith('#/'))return;if(mainEl.hidden){e.preventDefault();const id=h.slice(1);if(location.hash===h){showMain(id)}else{history.pushState(null,'',h);showMain(id==='top'?'':id);if(id==='top'||!id)scrollTo(0,0)}onScroll()}});

/* ---------- POS demo: search first, device type, model, repair, name and phone, job done ---------- */
const DEV={iPhone:{ic:'M16 2c0 2-1.5 3.5-3.4 3.4C12.4 3.5 14 2 16 2zM19 17c-1 2-2 4-3.6 4-1.5 0-2-.9-3.6-.9s-2.1.9-3.5.9C6.6 21 4 16.7 4 12.9 4 9.5 6.2 7.7 8.3 7.7c1.4 0 2.4.9 3.5.9 1 0 2.3-1 3.9-.9 1.2 0 2.7.6 3.6 1.9-3 1.8-2.6 6 0 7.4z',m:['iPhone 17 Pro Max','iPhone 17 Pro','iPhone 17','iPhone 16 Pro','iPhone 16','iPhone 15','iPhone 14','iPhone 13']},
 Samsung:{ic:'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM11 18h2',m:['Galaxy S25 Ultra','Galaxy S25','Galaxy S24','Galaxy A56','Galaxy Z Flip7']},
 Google:{ic:'M21 12a9 9 0 1 1-3-6.7M21 12h-9',m:['Pixel 10 Pro','Pixel 10','Pixel 9','Pixel 9a']},
 Huawei:{ic:'M12 21c-4-3-7-7-7-11a7 7 0 0 1 14 0c0 4-3 8-7 11zM12 6v6',m:['Pura 70 Pro','P60 Pro','Nova 12']},
 MacBook:{ic:'M4 5h16v10H4zM2 19h20',m:['MacBook Air M3','MacBook Air M2','MacBook Pro 14"','MacBook Pro 16"'],lap:1},
 Laptops:{ic:'M3 5h18v11H3zM1 19h22',m:['Dell XPS 13','HP Spectre x360','Lenovo ThinkPad X1','Surface Laptop'],lap:1},
 Tablets:{ic:'M5 2h14a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM11 18h2',m:['Galaxy Tab S10','Lenovo Tab P12','Surface Pro']},
 iPad:{ic:'M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM11 18h2',m:['iPad Pro 13"','iPad Air 11"','iPad 10th gen','iPad mini']}};
const ALLM=Object.entries(DEV).flatMap(([c,d])=>d.m.map(m=>({c,m})));
const FAULTS=[['Cracked screen',89],['Battery',49],['Charging port',45],['Back glass',69],['Rear camera',59],['Water damage check',25]];
const LFAULTS=[['Screen',149],['Battery',99],['Keyboard',119],['Charging port',79],['Data recovery',89],['Liquid damage check',35]];
const mult=m=>/17 Pro Max|Ultra|16"|13"/.test(m)?1.8:/17|Pixel 10|Pro 14/.test(m)?1.62:/16|S25|Pura|Pixel 9|M3|XPS|Spectre|X1|Tab S10/.test(m)?1.35:/15|S24|Air|P60|Flip|Surface/.test(m)?1.15:1;
const faultsFor=c=>DEV[c]?.lap?LFAULTS:FAULTS;
const priceFor=(m,p)=>Math.round(p*mult(m));
const LIST0=[['#1044','iPhone 17 · Battery','Booked in','#EEF2F1','#23403D'],['#1043','Galaxy S25 · Cracked screen','Repairing','#DDF4EC','#0A4F4A'],['#1042','iPad Air 11" · Charging port','Ready','#FDE5DD','#8A2B12']];
const PSTEPS=['Device','Model','Repair','Customer'];
const fresh=()=>({v:'home',cat:'',model:'',faults:[],name:'Sam Taylor',phone:'07700 900123',q:'',booked:[]});
let S=fresh();
const pbody=$('#pbody'),ptop=$('#ptop'),pfoot=$('#pfoot'),prog=$('#prog');
const ico={Home:'M3 11l9-8 9 8v10H3z',Repairs:IC.repairs,Sell:'M3 6h18v12H3zM3 10h18',Stock:IC.stock,Customers:'M16 19v-1a4 4 0 0 0-8 0v1M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6'};
const stepIdx={home:0,repairs:1,cat:2,model:3,fault:4,cust:5,done:6};
const pIdx={cat:0,model:1,fault:2,cust:3};
const total=()=>S.faults.reduce((a,f)=>a+priceFor(S.model,(faultsFor(S.cat).find(x=>x[0]===f)||[0,0])[1]),0);
const go=v=>{S.v=v;render();pbody.scrollTop=0};
let toastT;
const ptoast=t=>{clearTimeout(toastT);$('.ptoast')?.remove();const d=document.createElement('div');d.className='ptoast';d.textContent=t;$('#scr').appendChild(d);toastT=setTimeout(()=>d.remove(),2200)};
const nextNo=()=>'#'+(1045+S.booked.length);
const sbar=ph=>`<div class="psearch">${svg(IC.search,'#5E7470',20)}<input id="psq" type="search" placeholder="${ph}" aria-label="Search models" autocomplete="off" value="${esc(S.q)}"></div><div class="sres" id="psr">${sres()}</div>`;
const sres=()=>{const q=S.q.trim().toLowerCase();if(!q)return '';const L=ALLM.filter(o=>(o.c+' '+o.m).toLowerCase().includes(q)).slice(0,5);return L.length?L.map(o=>`<button class="opt" data-pick="${esc(o.c)}|${esc(o.m)}">${svg(DEV[o.c].ic,'#0B6B63')}<span>${esc(o.m)}<br><small>${esc(o.c)}</small></span><span class="pr">${svg('M9 6l6 6-6 6','#0B6B63',18)}</span></button>`).join(''):'<p>No model matches. Try iPhone 17, Galaxy or MacBook.</p>'};
function side(){const on=S.v==='home'?'Home':['sell','stock','cust0'].includes(S.v)?({sell:'Sell',stock:'Stock',cust0:'Customers'})[S.v]:'Repairs';$('#side').innerHTML=`<span class="logo"><span class="mark"></span>Repair Access</span>`+Object.keys(ico).map(k=>`<button class="sb ${k===on?'on':''}" data-nav="${k}">${svg(ico[k])}<span>${k}</span></button>`).join('')}
function head(title,back){ptop.innerHTML=(back?`<button class="back" data-go="${back}" aria-label="Back">${svg('M15 6l-6 6 6 6')}</button>`:'')+`<h4>${esc(title)}</h4><span class="sp"></span>${S.v==='home'?'<span style="font-size:13px;color:var(--mut)">Thursday 18 December</span>':''}`}
function foot(label,next,ok){pfoot.hidden=!label;if(!label)return;pfoot.innerHTML=`<div class="tot">Quote<b>£${total()}</b></div><button class="btn p" data-go="${next}" ${ok?'':'disabled'}>${label}</button>`}
function progress(){const i=pIdx[S.v];if(i===undefined){prog.innerHTML='';prog.style.display='none';return}prog.style.display='flex';prog.innerHTML=PSTEPS.map((s,k)=>`<span class="${k<=i?'f':''}" title="${s}"></span>`).join('')}
function steps(){const i=stepIdx[S.v]??-1;const L=['Tap Repair','Tap Book a repair','Pick the device','Pick the model','Choose the repair','Add name and phone','Tap Book repair'];$('#dsteps').innerHTML=L.map((t,n)=>{const ok=n<i||S.v==='done';return `<li class="${n===i&&S.v!=='done'?'on':ok?'ok':''}"><i>${ok?'✓':n+1}</i>${t}</li>`}).join('')}
function render(){
  side();progress();steps();pfoot.hidden=true;let h='';
  if(S.v==='home'){
    head('Good morning, Your Shop');
    const T=[['Repair','Book in and track repairs','#FDE5DD','#D9441F',ico.Repairs,'repairs',1],['Sell','Phones and accessories','#DDF4EC','#0B6B63',ico.Sell,'sell'],['Stock','Parts and devices','#FFF1D6','#B7791F',ico.Stock,'stock'],['Customers','Look up a customer','#E6F0FF','#1D4ED8',ico.Customers,'cust0']];
    h=sbar('Search a model, e.g. iPhone 17')+`<div class="tiles">${T.map(t=>`<button class="tile ${t[6]?'hint':''}" data-go="${t[5]}">${t[6]?'<span class="tapme">Tap here</span>':''}<span class="ic" style="background:${t[2]}">${svg(t[4],t[3],24)}</span><b>${t[0]}</b><small>${t[1]}</small></button>`).join('')}</div>
    <div style="margin-top:16px;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px">${[['Booked in',12+S.booked.length],['Ready',5],['Takings','£1,240']].map(x=>`<div style="background:#fff;border-radius:14px;padding:12px;font-size:13px;color:var(--mut);box-shadow:0 1px 0 var(--line)">${x[0]}<b style="display:block;font:700 22px 'Space Grotesk';color:var(--teal)">${x[1]}</b></div>`).join('')}</div>`;
  }else if(S.v==='repairs'){
    head('Repairs','home');
    const rows=[...S.booked.map(b=>[b.no,`${b.model} · ${b.faults[0]}${b.faults.length>1?' +'+(b.faults.length-1):''}`,'Booked in','#FFF4EF','#8A2B12',1]).reverse(),...LIST0];
    h=sbar('Search a model to book')+`<button class="tile hint" data-go="cat" style="width:100%;min-height:0;flex-direction:row;align-items:center;margin-bottom:16px"><span class="tapme">Tap here</span><span class="ic" style="background:var(--or)">${svg('M12 5v14M5 12h14','#fff',24)}</span><span><b>Book a repair</b><br><small>New job for a walk-in or phone booking</small></span></button>
    <p style="font-weight:600;color:var(--teal);margin-bottom:10px">Today's bookings</p><div class="list">${rows.map(r=>`<div class="ticket ${r[5]?'new':''}"><b>${esc(r[0])}</b>${esc(r[1])}<span class="pill" style="background:${r[3]};color:${r[4]}">${r[2]}</span></div>`).join('')}</div>`;
  }else if(S.v==='cat'){
    head('What are we fixing?','repairs');
    h=sbar('Search all models')+`<p style="color:var(--mut);margin-bottom:12px">Or pick the device type</p><div class="grid4">${Object.keys(DEV).map(c=>`<button class="brand" data-cat="${esc(c)}">${svg(DEV[c].ic,'#0A4F4A',28)}${esc(c)}</button>`).join('')}</div>`;
  }else if(S.v==='model'){
    head(S.cat,'cat');
    h=`<p style="color:var(--mut);margin-bottom:14px">Pick the model</p><div class="list">${DEV[S.cat].m.map(m=>`<button class="opt" data-model="${esc(m)}">${svg(DEV[S.cat].ic,'#0B6B63')}${esc(m)}<span class="pr">${svg('M9 6l6 6-6 6','#0B6B63',18)}</span></button>`).join('')}</div>`;
  }else if(S.v==='fault'){
    head(`What's wrong with the ${S.model}?`,'model');
    h=`<p style="color:var(--mut);margin-bottom:14px">Pick one or more. Prices come from your price list.</p><div class="list">${faultsFor(S.cat).map(([f,p])=>`<button class="opt ${S.faults.includes(f)?'sel':''}" data-fault="${esc(f)}" aria-pressed="${S.faults.includes(f)}"><span class="ck">${S.faults.includes(f)?svg('M5 12l5 5 9-10','#fff',14):''}</span>${esc(f)}<span class="pr">£${priceFor(S.model,p)}</span></button>`).join('')}</div>`;
    foot('Next: customer','cust',S.faults.length);
  }else if(S.v==='cust'){
    head('Customer','fault');
    h=`<p style="color:var(--mut);margin-bottom:14px">Just a name and phone number.</p><div class="fld"><label for="cname">Name</label><input id="cname" value="${esc(S.name)}" autocomplete="off"></div><div class="fld"><label for="cphone">Phone</label><input id="cphone" value="${esc(S.phone)}" inputmode="tel" autocomplete="off"></div><div class="sum"><div><span>Device</span><b>${esc(S.model)}</b></div><div><span>Repair</span><b>${esc(S.faults.join(', '))}</b></div></div>`;
    foot('Book repair','done',S.name.trim()&&S.phone.trim());
  }else if(S.v==='done'){
    const b=S.booked[S.booked.length-1];head('Job done');
    h=`<div class="done"><svg viewBox="0 0 100 100" aria-hidden="true"><circle class="ring" cx="50" cy="50" r="45" fill="none" stroke="#0B6B63" stroke-width="6"/><path class="tick" d="M30 52l13 13 27-30" fill="none" stroke="#D9441F" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <h4>Job done. Repair ${esc(b.no)} is booked</h4><p style="color:var(--mut)">${esc(b.name)} · ${esc(b.model)} · ${esc(b.faults.join(', '))} · £${b.total}</p><p style="color:var(--teal);font-weight:600;margin-top:8px">Added to today's bookings</p>
    <div class="drow"><button class="btn g" data-act="label">Print job label</button><button class="btn p" data-go="repairs">See it in bookings</button></div></div>`;
  }else{
    const t={sell:'Sell',stock:'Stock',cust0:'Customers'}[S.v];head(t,'home');
    h=`<div style="text-align:center;padding:40px 10px;color:var(--mut)"><p style="font:600 18px 'Space Grotesk';color:var(--teal);margin-bottom:8px">${t} is part of the full POS</p><p>This demo shows repair booking. Go back and tap Repair to try it.</p><button class="btn p" data-go="home" style="margin-top:18px">Back to home</button></div>`;
  }
  pbody.innerHTML=`<div class="view">${h}</div>`;
}
$('#scr').addEventListener('click',e=>{
  const b=e.target.closest('button');if(!b)return;
  if(b.dataset.nav){S.q='';go(b.dataset.nav==='Home'?'home':b.dataset.nav==='Repairs'?'repairs':({Sell:'sell',Stock:'stock',Customers:'cust0'})[b.dataset.nav]);return}
  if(b.dataset.pick){const [c,m]=b.dataset.pick.split('|');S.cat=c;S.model=m;S.faults=[];S.q='';go('fault');return}
  if(b.dataset.cat){S.cat=b.dataset.cat;S.faults=[];S.q='';go('model');return}
  if(b.dataset.model){S.model=b.dataset.model;S.faults=[];go('fault');return}
  if(b.dataset.fault){const f=b.dataset.fault;S.faults=S.faults.includes(f)?S.faults.filter(x=>x!==f):[...S.faults,f];const y=pbody.scrollTop;render();pbody.scrollTop=y;return}
  if(b.dataset.act==='label'){ptoast('Label sent to the shop printer (demo)');return}
  if(b.dataset.go){const g=b.dataset.go;if(g==='done'){S.booked.push({no:nextNo(),name:S.name.trim(),model:S.model,faults:[...S.faults],total:total()})}if(g==='cat'){S.cat='';S.model='';S.faults=[];S.q=''}go(g)}
});
pbody.addEventListener('input',e=>{const t=e.target;if(t.id==='psq'){S.q=t.value;$('#psr').innerHTML=sres();return}if(t.id==='cname')S.name=t.value;if(t.id==='cphone')S.phone=t.value;const nb=pfoot.querySelector('.btn');if(nb&&S.v==='cust')nb.disabled=!(S.name.trim()&&S.phone.trim())});
pbody.addEventListener('keydown',e=>{if(e.target.id==='psq'&&e.key==='Enter'){e.preventDefault();$('#psr .opt')?.click()}});
$('#dreset').addEventListener('click',()=>{S=fresh();render()});
const hot=window.claude?.hot;
hot?.snapshot?.(()=>S);
const boot=d=>{if(d&&d.v&&Array.isArray(d.booked)&&(d.v in stepIdx||['sell','stock','cust0'].includes(d.v)))S=Object.assign(fresh(),d);render()};
hot?.ready?hot.ready(boot):boot(hot?.data);

/* ---------- IMEI ---------- */
const PARTS=['OLED screen','Battery','Charging port flex','Screen adhesive','Rear camera lens'];
const HIST=[['Sold new','First sale recorded','Mar 2024','#0B6B63'],['Screen replaced','Genuine OLED screen fitted','Nov 2024','#D9441F'],['Bought in by a shop','Graded B','Jun 2025','#1D4ED8'],['Battery replaced','New battery, 100% health','Jun 2025','#D9441F'],['Sold refurbished','90 day shop warranty','Jul 2025','#0B6B63'],['Charging port repaired','Charging port flex and camera lens','Feb 2026','#D9441F']];
$('#parts').innerHTML=PARTS.map((p,i)=>`<span class="part" style="transition-delay:${.35+i*.07}s">${svg('M4 4h16v16H4zM9 9h6v6H9z','#0B6B63',14)}${p}</span>`).join('');
$('#tl').innerHTML=HIST.map((h,i)=>`<li style="--c:${h[3]};transition-delay:${.5+i*.1}s"><div><b>${h[0]}</b><br><span>${h[1]}</span></div><em>${h[2]}</em></li>`).join('');
const icard=$('#icard'),iin=$('#imeiIn'),SAMPLE='356938035643809';
let typing=0;
const showRes=()=>{icard.classList.remove('busy');icard.classList.remove('show');void icard.offsetWidth;icard.classList.add('show');$$('#icard [data-n]').forEach(countUp)};
const check=()=>{icard.classList.remove('show');icard.classList.add('busy');setTimeout(showRes,reduce()?0:900)};
const typeIt=()=>{if(reduce()){iin.value=SAMPLE;showRes();return}const id=++typing;iin.value='';let k=0;const step=()=>{if(id!==typing)return;iin.value=SAMPLE.slice(0,++k);if(k<SAMPLE.length)setTimeout(step,70+Math.random()*60);else setTimeout(check,300)};setTimeout(step,400)};
new IntersectionObserver((es,o)=>{if(es[0].isIntersecting){typeIt();o.disconnect()}},{threshold:.4}).observe(icard);
iin.addEventListener('input',()=>{typing++;iin.value=iin.value.replace(/\D/g,'').slice(0,15)});
iin.addEventListener('focus',()=>typing++);
$('#iform').addEventListener('submit',e=>{e.preventDefault();typing++;if(!iin.value)iin.value=SAMPLE;check()});

/* ---------- Retail / trade ---------- */
const MD={Retail:['For shops that fix and sell to the public','Book in repairs at the counter, sell accessories and phones, and keep customers posted.',['Repair tickets with device, fault and quote','Fast checkout for repairs, accessories and phones','Texts when a repair is ready to collect','Your own shop website from a theme']],Trade:['For trade and wholesale sellers','Sell devices and parts to other businesses with stock you can trust.',['Device catalogue with your own trade prices','Bulk stock in and out','Trade customers kept apart from walk-ins','Trade website where prices show after sign-up']],Both:['Retail and trade under one login','Serve walk-in customers and trade buyers from the same POS.',['One stock count for both sides','Retail and trade menus side by side','Reports split by retail and trade','Switch features on for either side']]};
let mode='Retail';
const drawMode=()=>{$('#seg').innerHTML=Object.keys(MD).map(k=>`<button class="${k===mode?'on':''}" aria-pressed="${k===mode}" data-m="${k}">${k}</button>`).join('');const m=MD[mode];$('#mcard').innerHTML=`<h3>${m[0]}</h3><p style="color:var(--mut)">${m[1]}</p><ul>${m[2].map((p,i)=>`<li style="animation-delay:${i*.07}s">${p}</li>`).join('')}</ul>`};
$('#seg').addEventListener('click',e=>{const b=e.target.closest('[data-m]');if(b){mode=b.dataset.m;drawMode()}});
drawMode();

/* ---------- Wallpaper ---------- */
const WP={Tide:['#0B6B63','#0A4F4A','#2BB39A','#F5B83D','#D9441F'],Sunrise:['#F08A4B','#C2410C','#FDBA74','#FDE68A','#7C2D12'],Midnight:['#1E1B4B','#0F172A','#4F46E5','#22D3EE','#A78BFA']};
const wpSvg=c=>`<svg viewBox="0 0 300 640" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><defs><linearGradient id="g${c[0].slice(1)}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${c[0]}"/><stop offset="1" stop-color="${c[1]}"/></linearGradient><filter id="b${c[0].slice(1)}"><feGaussianBlur stdDeviation="30"/></filter></defs><rect width="300" height="640" fill="url(#g${c[0].slice(1)})"/><g filter="url(#b${c[0].slice(1)})"><circle cx="40" cy="120" r="110" fill="${c[2]}" opacity=".8"/><circle cx="270" cy="300" r="120" fill="${c[4]}" opacity=".7"/><circle cx="120" cy="560" r="130" fill="${c[3]}" opacity=".55"/></g><path d="M0 470 C80 430 160 520 300 450 L300 640 L0 640Z" fill="${c[1]}" opacity=".45"/><path d="M0 520 C100 480 190 580 300 520 L300 640 L0 640Z" fill="${c[1]}" opacity=".6"/><g fill="none" stroke="#fff" stroke-opacity=".12" stroke-width="1.2">${[0,1,2,3,4].map(i=>`<circle cx="230" cy="110" r="${30+i*26}"/>`).join('')}</g></svg>`;
let wp='Tide';
const drawWp=()=>{$('#picks').innerHTML=Object.keys(WP).map(k=>{const c=WP[k];return `<button class="pick ${k===wp?'sel':''}" data-wp="${k}" aria-pressed="${k===wp}"><span style="background:linear-gradient(160deg,${c[2]},${c[0]} 45%,${c[1]} 75%,${c[4]})"></span>${k}</button>`}).join('');$('#wp').innerHTML=wpSvg(WP[wp])};
$('#picks').addEventListener('click',e=>{const b=e.target.closest('[data-wp]');if(b){wp=b.dataset.wp;drawWp()}});
drawWp();
const NOTES=[['✓','#0B6B63','Repair 1042 ready','iPad Air charging port. Customer texted.'],['£','#D9441F','Trade order','20 iPhone 12 screens from a trade buyer.'],['!','#B7791F','Low stock','iPhone 17 batteries, 2 left.'],['+','#1D4ED8','New online booking','Galaxy S25 battery, tomorrow 10:30.'],['★','#6D4AE8','New Google review','5 stars: "Fixed in an hour."'],['#','#0A4F4A','IMEI checked','iPhone 14 Pro, repaired 2×.'],['→','#D9441F','Part on the way','PrimeCell Trade rider, 12 minutes.']];
const feed=$('#feed');let ni=0;const ago=['now','2m','9m','25m'];
const drawFeed=()=>{const items=[0,1,2,3].map(k=>NOTES[(ni-k+NOTES.length*9)%NOTES.length]);feed.innerHTML=items.map((n,k)=>`<div class="note" style="${k?'animation:none':''}"><i style="background:${n[1]}">${n[0]}</i><div><b>${n[2]}</b>${n[3]}</div><em>${ago[k]}</em></div>`).join('')};
ni=3;drawFeed();
let feedT=null;
const runFeed=()=>{clearInterval(feedT);if(reduce())return;feedT=setInterval(()=>{ni++;drawFeed()},3200)};
new IntersectionObserver(es=>{es[0].isIntersecting?runFeed():clearInterval(feedT)}).observe(feed);

/* ---------- Repair Agent video (simulated screen recording) ---------- */
const rec=$('#rec'),lscr=$('#lscr'),vbody=$('#vbody'),vtop=$('#vtop'),cmsgs=$('#cmsgs'),cin=$('#cin'),vcur=$('#vcur'),vcap=$('#vcap'),vend=$('#vend'),vplay=$('#vplay');
const SCN=['Books a repair for John in seconds','Searches trade sellers for the part','Orders it with immediate delivery','Tracks the rider to your shop'];
const scen=i=>{$('#scenes').innerHTML=SCN.map((s,k)=>`<li class="${k===i?'on':k<i?'ok':''}"><i>${k<i?'✓':k+1}</i>${s}</li>`).join('')};scen(-1);
let K=1;const fit=()=>{K=lscr.clientWidth/960||1;rec.style.setProperty('--k',K)};
new ResizeObserver(fit).observe(lscr);fit();
const V={run:0,paused:false,on:false,sec:0,auto:false};
class Stop{}
const wait=ms=>new Promise((res,rej)=>{const id=V.run;let left=ms,last=performance.now();const tick=()=>{if(id!==V.run)return rej(new Stop());const now=performance.now();if(!V.paused)left-=now-last;last=now;left<=0?res():setTimeout(tick,40)};setTimeout(tick,40)});
setInterval(()=>{if(V.on&&!V.paused){V.sec+=.25;const s=Math.floor(V.sec);$('#vtime').textContent=String(Math.floor(s/60)).padStart(2,'0')+':'+String(s%60).padStart(2,'0')}},250);
const at=el=>{const r=el.getBoundingClientRect(),R=rec.getBoundingClientRect();return [(r.left-R.left+r.width/2)/K,(r.top-R.top+r.height/2)/K]};
const cur=(who)=>{vcur.querySelector('.lb').textContent=who};
const move=async(el,ms=650)=>{const [x,y]=at(el);vcur.style.transitionDuration=ms+'ms';vcur.style.transform=`translate(${x}px,${y}px)`;await wait(ms+60)};
const click=async el=>{await move(el);const [x,y]=at(el);const r=document.createElement('span');r.className='ripple';r.style.left=x+'px';r.style.top=y+'px';rec.appendChild(r);setTimeout(()=>r.remove(),700);el.classList.add('vhi');await wait(260);el.classList.remove('vhi')};
const typeIn=async(el,t,ms=34)=>{el.textContent='';for(let i=1;i<=t.length;i++){el.textContent=t.slice(0,i);await wait(ms)}};
const cap=t=>{vcap.textContent=t};
const vsideOn=k=>$$('.vside span[data-v]').forEach(s=>s.classList.toggle('on',s.dataset.v===k));
const top=(t,sub='')=>{vtop.innerHTML=`<h4>${t}</h4><span class="sp" style="flex:1"></span><span style="font-size:13px;color:var(--mut)">${sub}</span>`};
const body=h=>{vbody.innerHTML=`<div class="view">${h}</div>`};
const msg=(who,h)=>{const d=document.createElement('div');d.className='bub '+who;d.innerHTML=h;cmsgs.appendChild(d);while(cmsgs.children.length>9)cmsgs.firstChild.remove();return d};
const think=async(ms=900)=>{const d=msg('ai','<span class="dots3"><i></i><i></i><i></i></span>');await wait(ms);d.remove()};
const say=async(text)=>{await typeIn(cin,text,reduce()?0:30);await wait(250);await click($('.cin span'));cin.textContent='';msg('me',esc(text));await wait(300)};
const PROV=[['Northgate Parts','4.8','£38.50','Tomorrow'],['Volt Trade Supply','4.6','£34.20','In 2 days'],['PrimeCell Trade','4.9','£36.90','Today']];
const mapH=(rx,ry)=>`<div class="map" style="height:250px"><svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><rect width="100" height="100" fill="#E8EFE9"/><path d="M0 22H100M0 58H100M0 86H100M16 0V100M48 0V100M80 0V100" stroke="#fff" stroke-width="3.2"/><path d="M0 40H100M32 0V100M64 0V100" stroke="#F6F1E4" stroke-width="1.6"/><rect x="50" y="62" width="12" height="9" fill="#D4E6DA"/><rect x="18" y="62" width="12" height="20" fill="#D4E6DA"/><path d="M16 22H48V58H80V72" fill="none" stroke="#D9441F" stroke-width="1.4" stroke-dasharray="3 2"/></svg><span class="pin" style="left:16%;top:22%;color:#0A4F4A"><span>PrimeCell Trade</span>${svg('M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z','#0A4F4A',22)}</span><span class="pin" style="left:80%;top:72%;color:#D9441F"><span>Your shop</span>${svg('M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z','#D9441F',22)}</span><span class="rider" id="rider" style="left:${rx}%;top:${ry}%">${svg('M5 17a2 2 0 1 0 0-.1M19 17a2 2 0 1 0 0-.1M7 17h8l3-6h-4l-2-3H8M14 11l-3 6','#fff',18)}</span></div>`;
const tsteps=i=>`<ul class="tsteps">${['Order TR-2291 placed with PrimeCell Trade','Rider on the way to pick up the part','Part picked up, on the way to your shop','Delivered to your shop'].map((t,k)=>`<li class="${k<i?'ok':k===i?'on':''}">${t}</li>`).join('')}</ul>`;
const resetScreen=()=>{cmsgs.innerHTML='';cin.textContent='';vend.hidden=true;cap('');vsideOn('home');top('Good morning, Your Shop','Thursday 18 December');
  body(`<div class="psearch"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5E7470" stroke-width="2" aria-hidden="true"><path d="${IC.search}"/></svg><div class="vf" data-ph="Search a model, e.g. iPhone 17" style="padding-left:44px"></div></div><div class="tiles">${[['Repair','Book in and track repairs','#FDE5DD','#D9441F',ico.Repairs],['Sell','Phones and accessories','#DDF4EC','#0B6B63',ico.Sell],['Stock','Parts and devices','#FFF1D6','#B7791F',ico.Stock],['Customers','Look up a customer','#E6F0FF','#1D4ED8',ico.Customers]].map(t=>`<div class="tile"><span class="ic" style="background:${t[2]}">${svg(t[4],t[3],22)}</span><b>${t[0]}</b><small>${t[1]}</small></div>`).join('')}</div>`);
  msg('ai','Hi, I\'m <b>Repair Agent</b>. Ask me to book repairs, find parts or check stock.');
  vcur.style.transitionDuration='0ms';vcur.style.transform='translate(560px,300px)';$('#vtime').textContent='00:00';V.sec=0;scen(-1)};
async function film(){
  resetScreen();await wait(900);
  /* scene 1 */
  scen(0);cap('The shop owner asks Repair Agent to book a repair');cur('You');
  await click(cin);
  await say('Book an iPhone 17 battery replacement for John Smith, john.smith@example.com, 07700 900456');
  await think(700);msg('ai','On it. Booking now.');const tb=V.sec;cur('Repair Agent');cap('Repair Agent does the clicking');
  vsideOn('repairs');await click($('.vside span[data-v="repairs"]'));top('Repairs');
  body(`<div class="tile" id="vbook" style="flex-direction:row;align-items:center;min-height:0;margin-bottom:12px"><span class="ic" style="background:var(--or)">${svg('M12 5v14M5 12h14','#fff',22)}</span><span><b>Book a repair</b><br><small>New job</small></span></div><div class="list">${LIST0.slice(1).map(r=>`<div class="ticket"><b>${r[0]}</b>${r[1]}<span class="pill" style="background:${r[3]};color:${r[4]}">${r[2]}</span></div>`).join('')}</div>`);
  await wait(250);await click($('#vbook'),);
  top('What are we fixing?');body(`<div class="grid4">${Object.keys(DEV).map(c=>`<div class="brand" data-c="${c}">${svg(DEV[c].ic,'#0A4F4A',24)}${c}</div>`).join('')}</div>`);
  await wait(250);await click($('[data-c="iPhone"]'));
  top('iPhone');body(`<div class="list">${DEV.iPhone.m.slice(0,6).map(m=>`<div class="opt" data-m="${m}">${m}<span class="pr">›</span></div>`).join('')}</div>`);
  await wait(250);await click($('[data-m="iPhone 17"]'));
  top('What\'s wrong with the iPhone 17?');body(`<div class="list">${FAULTS.slice(0,5).map(([f,p])=>`<div class="opt" data-f="${f}"><span class="ck"></span>${f}<span class="pr">£${priceFor('iPhone 17',p)}</span></div>`).join('')}</div>`);
  await wait(250);const fb=$('[data-f="Battery"]');await click(fb);fb.classList.add('sel');fb.querySelector('.ck').innerHTML=svg('M5 12l5 5 9-10','#fff',14);await wait(300);
  top('Customer');body(`<div class="fld"><label>Name</label><div class="vf" id="vf1"></div></div><div class="fld"><label>Phone</label><div class="vf" id="vf2"></div></div><div class="fld"><label>Email</label><div class="vf" id="vf3"></div></div><button class="btn p" id="vbk" style="margin-top:6px">Book repair · £79</button>`);
  await click($('#vf1'));await typeIn($('#vf1'),'John Smith',22);await typeIn($('#vf2'),'07700 900456',22);await typeIn($('#vf3'),'john.smith@example.com',16);
  await click($('#vbk'));
  top('Job done');body(`<div class="done"><svg viewBox="0 0 100 100" aria-hidden="true"><circle class="ring" cx="50" cy="50" r="45" fill="none" stroke="#0B6B63" stroke-width="6"/><path class="tick" d="M30 52l13 13 27-30" fill="none" stroke="#D9441F" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/></svg><h4>Repair #1044 is booked</h4><p style="color:var(--mut)">John Smith · iPhone 17 · Battery · £79</p></div>`);
  await wait(500);msg('ai','Job done. Repair <b>#1044</b> is booked for John Smith: iPhone 17 battery, £79. I\'ve texted John his booking.');
  cap(`Booked in ${Math.max(1,Math.round(V.sec-tb))} seconds`);await wait(2400);
  /* scene 2 */
  scen(1);cur('You');cap('Now the owner needs the part');
  await click(cin);await say('Search iPhone 17 battery for me from trade repairs');
  cur('Repair Agent');await think(500);msg('ai','Searching trade sellers…');
  vsideOn('trade');await click($('.vside span[data-v="trade"]'));top('Trade parts','Live stock from trade sellers');
  body(`<div class="psearch"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5E7470" stroke-width="2" aria-hidden="true"><path d="${IC.search}"/></svg><div class="vf" id="vq" style="padding-left:44px"></div></div><div class="scan2"><i></i></div><p style="color:var(--mut);font-size:13px">Checking trade sellers near you</p>`);
  await click($('#vq'));await typeIn($('#vq'),'iPhone 17 battery',30);await wait(1300);
  body(`<div class="psearch"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5E7470" stroke-width="2" aria-hidden="true"><path d="${IC.search}"/></svg><div class="vf" style="padding-left:44px">iPhone 17 battery</div></div><p style="font-weight:600;color:var(--teal);margin-bottom:10px">3 trade sellers have it in stock</p><div class="prov3">${PROV.map((p,i)=>`<div class="pcard" id="pc${i}" style="animation:slidein .35s ${i*.12}s both"><b>${p[0]}</b><span class="st">★ ${p[1]}</span><span class="pp">${p[2]}</span><small style="color:var(--mut)">Delivery: ${p[3]}</small></div>`).join('')}</div>`);
  await wait(700);
  const pm=msg('ai',`I found 3 trade sellers with the iPhone 17 battery in stock:<div class="prov">${PROV.map((p,i)=>`<div data-p="${i}"><span>${p[0]}</span><em>★ ${p[1]}</em><b>${p[2]}</b></div>`).join('')}</div>Which one would you like?`);
  cap('Repair Agent shows 3 trade sellers with ratings');await wait(1600);
  cur('You');cap('The owner picks the top rated seller');const pk=pm.querySelector('[data-p="2"]');await click(pk);pk.classList.add('pk');$('#pc2').classList.add('pk');msg('me','PrimeCell Trade');await wait(600);
  /* scene 3 */
  scen(2);cur('Repair Agent');await think(600);
  const q1=msg('ai','Should I place the order with <b>PrimeCell Trade</b> for you for the iPhone 17 parts?<div class="chips"><span>Yes</span><span>No</span></div>');cap('Repair Agent asks before it orders');await wait(1200);
  cur('You');let c=q1.querySelector('.chips span');await click(c);c.classList.add('pk');msg('me','Yes');await wait(400);
  cur('Repair Agent');await think(500);
  const q2=msg('ai','How would you like it?<div class="chips"><span>Collect</span><span>Standard delivery</span><span>Immediate delivery</span></div>');cap('Collect, standard delivery or immediate delivery');await wait(1300);
  cur('You');c=q2.querySelectorAll('.chips span')[2];await click(c);c.classList.add('pk');msg('me','Immediate delivery');await wait(400);
  cur('Repair Agent');await think(500);
  const q3=msg('ai','Don\'t worry, I\'m here for you. Immediate delivery will cost you <b>£7 extra</b> and takes 10 to 20 minutes from PrimeCell Trade to your shop. Should I go ahead?<div class="chips"><span>Yes, go ahead</span><span>No</span></div>');cap('Immediate delivery: £7 extra, 10 to 20 minutes');await wait(1800);
  cur('You');c=q3.querySelector('.chips span');await click(c);c.classList.add('pk');msg('me','Yes, go ahead');await wait(300);
  cur('Repair Agent');top('Trade order','PrimeCell Trade');
  body(`<div class="sum"><div><span>Part</span><b>iPhone 17 battery</b></div><div><span>Seller</span><b>PrimeCell Trade ★ 4.9</b></div><div><span>Price</span><b>£36.90</b></div><div><span>Immediate delivery</span><b>£7.00</b></div><div><span>Total</span><b style="color:var(--or);font-size:17px">£43.90</b></div></div><button class="btn p" id="vpo" style="width:100%">Place order</button>`);
  await wait(300);await click($('#vpo'));await think(500);
  msg('ai','Done. Order <b>TR-2291</b> is placed with PrimeCell Trade. Here\'s the tracking.');cap('Order placed');await wait(900);
  /* scene 4 */
  scen(3);top('Tracking TR-2291','Immediate delivery · 10 to 20 minutes');
  body(`<div class="track" style="grid-template-columns:minmax(0,1fr)">${mapH(6,92)}${tsteps(1)}</div>`);
  cap('Rider on the way to pick up the part');vcur.style.transitionDuration='400ms';vcur.style.transform='translate(900px,560px)';
  await wait(500);const rd=$('#rider');rd.style.left='16%';rd.style.top='22%';await wait(4300);
  $('.tsteps').outerHTML=tsteps(2);cap('Part picked up, on the way to your shop');msg('ai','The rider has picked up your part and is on the way to your shop.');
  await wait(400);rd.style.left='48%';rd.style.top='40%';await wait(4200);
  scen(4);vend.hidden=false;V.on=false;vplay.textContent='Play';cap('');
}
const startFilm=async()=>{V.run++;V.paused=false;V.on=true;vplay.textContent='Pause';try{await film()}catch(e){if(!(e instanceof Stop))console.error(e)}};
vplay.addEventListener('click',()=>{if(!V.on){V.auto=false;startFilm();return}V.paused=!V.paused;V.auto=false;vplay.textContent=V.paused?'Play':'Pause'});
$('#vrestart').addEventListener('click',()=>startFilm());
$('#vagain').addEventListener('click',()=>startFilm());
resetScreen();
if(reduce()){vplay.textContent='Play'}
let vSeen=false;
new IntersectionObserver(es=>{const inV=es[0].isIntersecting;if(inV&&!vSeen&&!reduce()){vSeen=true;V.auto=true;startFilm();return}if(V.on&&V.auto){V.paused=!inV}},{threshold:.35}).observe(lscr);

RM.addEventListener?.('change',()=>{if(reduce()){clearInterval(feedT);stopCursor()}else runFeed()});
route();
}

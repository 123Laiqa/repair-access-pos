<style>
#device{--ink:#132442;--paper:#f3f6fc;--card:white;--soft:#51657e;--light:#e4edff;--tone:#134fce;max-width:410px;width:100%;margin:auto;color:var(--ink);background:var(--paper);border-radius:28px;overflow:hidden;font:15px/1.38 system-ui;box-shadow:0 16px 54px #18284624;container-type:inline-size}
#device *{box-sizing:border-box;overflow-wrap:anywhere}
#device [hidden],#device #handset header,#device #handset nav,#device #handset footer{display:none!important}
#device #handset{border:0;border-radius:0;box-shadow:none}
#device #handset section{height:100%;overflow:visible}
#device .body{height:clamp(475px,74dvh,670px);overflow:auto;scrollbar-width:thin}
#device button{font:inherit;color:inherit;cursor:pointer;min-height:44px;border:0;padding:0;background:transparent;text-align:left}
#device svg{width:23px;height:23px;flex-shrink:0;display:block}
#device .identity{display:flex;gap:10px;align-items:center;padding:18px 19px 10px;font-size:19px;font-weight:750;letter-spacing:-.6px}
#device .identity img{max-width:95px;max-height:38px;object-fit:contain}
#device .mark,#device .glyph{display:grid;place-items:center;width:39px;height:39px;flex-shrink:0;border-radius:12px;color:white;background:var(--tone)}
#device .identity small{margin-left:auto;color:var(--soft);letter-spacing:1.4px;font:700 11px system-ui}
#device .content{padding:10px 18px 18px}
#device .feature{overflow:hidden;border-radius:22px;position:relative;background:var(--tone);color:white;padding:22px;min-height:200px;display:flex;align-items:start;justify-content:center;flex-direction:column}
#device .feature strong{letter-spacing:-1.3px;line-height:1.07;font-size:clamp(25px,8cqw,34px);display:block;max-width:67%;margin:10px 0 16px;z-index:1}
#device .tag{font:750 11px/1.3 system-ui;text-transform:uppercase;letter-spacing:1.6px}
#device .feature button{background:white;color:#152135;font-size:14px;font-weight:700;padding:0 14px;border-radius:24px;display:flex;gap:7px;align-items:center;position:relative}
#device .feature button svg{width:17px}
#device .feature .art{position:absolute;right:-6%;width:51%;height:100%;top:14%;pointer-events:none}
#device .label{font-size:19px;font-weight:740;letter-spacing:-.45px;margin:22px 0 12px}
#device .actions{display:grid;gap:10px}
#device .actions button{border-radius:16px;background:var(--card);display:flex;gap:13px;align-items:center;padding:14px;box-shadow:0 2px 5px #15244108;min-width:0}
#device .actions button>svg{margin-left:auto;width:18px}
#device .glyph{color:var(--tone);background:var(--light)}
#device .actions b{font-size:16px;display:block;letter-spacing:-.35px}
#device .actions small{font-size:13px;display:block;color:var(--soft);margin-top:3px}
#device .dock{display:flex;padding:7px 6px;background:var(--card);border-top:1px solid #8596a336}
#device .dock button{flex:1;display:flex;gap:5px;align-items:center;justify-content:center;flex-direction:column;text-align:center;border-radius:14px;font:650 12px system-ui;color:var(--soft);padding:7px 0;min-width:0}
#device .dock button[aria-current]{background:var(--light);color:var(--tone)}
#device .fine{font:12px system-ui;text-align:center;color:var(--soft);background:var(--card);padding:2px 8px 12px}
#device.signature .dock button[aria-current]{background:var(--tone);color:white}
#device.signature .actions{grid-template-columns:1fr 1fr}
#device.signature .actions button{flex-direction:column;align-items:start;gap:8px}
#device.signature .actions button:nth-child(odd):last-child{grid-column:1/-1;flex-direction:row;align-items:center}
#device.signature .actions button>svg{display:none}
#device.care{--paper:#fff6ed;--tone:#973b2f;--ink:#442522;--soft:#754f43;--light:#ffe0cc}
#device.care .feature{background:radial-gradient(circle at 50% 0%,#ffe4c8 0 29%,#ffcdad 29% 39%,#ffbc9e 39% 48%,transparent 48%);align-items:center;color:var(--ink);padding:12px 0 0}
#device.care .feature strong{font:normal 32px/1.06 Georgia,serif;text-align:center;max-width:100%}
#device.care .feature .orb{width:80px;height:80px;display:grid;place-items:center;background:#fff9f1;border-radius:100%;margin:4px 0 12px;transform:rotate(10deg)}
#device.care .orb svg{height:46px;width:46px;color:var(--tone)}
#device.care .feature button{background:var(--tone);color:white}
#device.care .actions{gap:1px;background:#e6d4c9;border-radius:21px;overflow:hidden}
#device.care .actions button{border-radius:0;padding:11px 14px}
#device.supply{--paper:#101c28;--card:#1b2d3d;--ink:#f5fcff;--soft:#bed0dd;--light:#164744;--tone:#72f6d1}
#device.supply .mark{color:#102135}
#device.supply .feature{color:#112735;border-radius:5px;background:linear-gradient(115deg,#8effd2,#40dace);min-height:180px}
#device.supply .feature button{border-radius:5px;color:white;background:#142838}
#device.supply .actions button{border-radius:5px;border-left:3px solid var(--tone)}
#device.supply .tag,#device.supply .label{font-family:monospace;text-transform:uppercase}
#device .stockrow{display:flex;gap:6px;margin-top:12px}
#device .stockrow button{flex:1;background:var(--card);padding:12px 8px;font-size:12px;color:var(--soft);border-radius:6px}
#device .stockrow b{display:block;color:var(--ink);font-size:clamp(13px,4.4cqw,18px)}
#device.workshop{--paper:#f7f5ee;--tone:#2b3036;--light:#ffdb62;--ink:#24282e;--soft:#505661}
#device.workshop .feature{padding:16px;border-radius:10px;background:repeating-linear-gradient(-48deg,#ffda5d,#ffda5d 12px,#ffd346 12px,#ffd346 24px);color:var(--ink);min-height:0}
#device.workshop .feature strong{max-width:100%;font-size:34px;font-weight:850}
#device.workshop .feature button{border-radius:7px;background:#272d30;color:white}
#device.workshop .actions{gap:0;border-left:2px dotted #a6a59e;margin-left:17px}
#device.workshop .actions button{background:none;box-shadow:none;margin-left:-33px;border-radius:0;padding:11px 11px}
#device.workshop .glyph{border-radius:50%;font:bold 15px monospace;border:3px solid var(--paper)}
#device.ledger{--paper:#ecf3ed;--tone:#104d3e;--light:#d5eddd;--ink:#133a30;--soft:#436558}
#device.ledger .feature{background:#144d40;box-shadow:0 8px 0 -2px #95c2a5,0 16px 0 -5px #c2dcbd;margin-bottom:34px}
#device.ledger .feature strong{font:normal 40px Georgia,serif;max-width:100%}
#device.ledger .feature .art{width:42%;right:0;opacity:.6;top:0}
#device.ledger .label{font:normal 24px Georgia,serif}
#device.ledger .actions{gap:0}
#device.ledger .actions button{border-radius:0;border-bottom:1px solid #d2e2d9}
#device.ledger .actions button:first-child{border-radius:16px 16px 0 0}
#device.ledger .actions button:last-child{border-radius:0 0 16px 16px}
#device .receipt,#device .intake{background:white;padding:16px;border-radius:14px;margin-top:16px}
#device .receipt div:not(.tag){display:flex;justify-content:space-between;margin-top:10px}
#device .intake label{display:block;padding:6px 0;cursor:pointer}
#device .intake input{accent-color:#172539;width:18px;height:18px;vertical-align:middle}
#device .intake label:has(:checked){text-decoration:line-through}
#device .check{background:var(--card);border-radius:18px;padding:16px}
#device .check button{padding:10px 15px;background:var(--tone);color:white;border-radius:12px;margin:4px}
#device .pad{display:grid;grid-template-columns:repeat(3,1fr)}
#device .pad button{text-align:center;min-height:65px}
#device .pad button:disabled{background:#155d43}
#device .swatch{height:180px;border:1px solid #888;border-radius:12px}
@container(max-width:340px){#device .content{padding:8px 11px}#device .actions button{padding:10px;gap:6px}#device .feature{padding:15px}#device .dock button{font-size:11px}}
</style>
<div id="device">
<div class="identity"></div>
<div class="body" tabindex="0" role="region" aria-label="App screen">
<div class="content"></div>
<div id="journey" hidden>@include('ra.mobile-builder.phone',['data'=>null])</div>
</div>
<nav class="dock" aria-label="Bottom navigation"></nav>
<div class="fine">Interactive preview · Sample data only</div>
</div>
<script nonce="{{ $nonce ?? '' }}">
(()=>{
const device=document.querySelector('#device'),content=device.querySelector('.content'),journey=device.querySelector('#journey'),dock=device.querySelector('.dock');
const paths={
 home:'M3 10 12 3l9 7v11h-6v-7H9v7H3Z',
 repair:'M14 6a5 5 0 0 0-6 6l-6 6 4 4 6-6a5 5 0 0 0 6-6l-3 3-4-4z',
 buy:'M4 7h16l1 14H3z M8 9V6a4 4 0 0 1 8 0v3',
 sell:'M3 8h17l-5-5M21 16H4l5 5',
 accessories:'M5 3h5v7H3V3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
 test:'M7 3h10q2 0 2 2v14q0 2-2 2H7q-2 0-2-2V5q0-2 2-2 M8 12l3 3 5-6 M11 18h2',
 parts:'M5 5h14v14H5zM9 9h6v6H9zM9 2v3m6-3v3M9 19v3m6-3v3M2 9h3m-3 6h3m14-6h3m-3 6h3',
 bulk:'M3 7l9-5 9 5-9 5zM3 12l9 5 9-5M3 17l9 5 9-5',
 history:'M5 2h14v20l-4-2-3 2-3-2-4 2zM9 7h6m-6 5h6m-6 4h3',
 arrow:'M4 12h16m-7-7 7 7-7 7',mark:'M5 6h14M5 12h10M5 18h5'
};
const labels={home:'Home',repair:'Repair',buy:'Buy',sell:'Sell',accessories:'Accessories',test:'Test My Phone',parts:'Parts',bulk:'Bulk repairs',history:'Orders'};
const hints={repair:'Choose a repair',buy:'Explore devices',sell:'Get an offer',accessories:'Cases & chargers',test:'Check touch and display',parts:'Prices and stock',bulk:'Book devices together',history:'View orders and invoices'};
function add(parent,tag,text='',cls=''){const el=document.createElement(tag);el.className=cls;el.textContent=text;parent.append(el);return el}
function icon(parent,key){
 const el=document.createElementNS('http://www.w3.org/2000/svg','svg');
 el.setAttribute('viewBox','0 0 24 24');el.setAttribute('aria-hidden','true');
 el.innerHTML='<path d="'+paths[key]+'" stroke="currentColor" fill="none" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"/>';parent.append(el)
}
function btn(parent,label,fn){const el=add(parent,'button',label);el.type='button';el.onclick=fn;return el}
const art={
 signature:'<defs><linearGradient id="glass" x2=".8" y2="1"><stop stop-color="#f3fffd"/><stop offset=".6" stop-color="#9bdafc"/><stop offset="1" stop-color="#6978da"/></linearGradient><linearGradient id="wall" x2=".7" y2="1"><stop stop-color="#6deafa"/><stop offset=".56" stop-color="#3731bf"/><stop offset="1" stop-color="#ef93ee"/></linearGradient></defs><g transform="rotate(-13 90 100)"><rect x="15" y="20" width="95" height="182" rx="17" fill="url(#glass)" stroke="white" stroke-width="2"/><rect x="22" y="27" width="48" height="48" rx="14" fill="#add3e9"/><g fill="#152649" stroke="#657797" stroke-width="3"><circle cx="36" cy="41" r="10"/><circle cx="36" cy="63" r="10"/><circle cx="57" cy="52" r="10"/></g></g><g transform="rotate(12 130 100)"><rect x="74" y="8" width="103" height="201" rx="19" fill="url(#wall)" stroke="#152043" stroke-width="5"/><path d="M76 74Q163 161 175 42Q149 168 76 176" fill="#b6eeff" opacity=".55"/><rect x="110" y="15" width="34" height="8" rx="5" fill="#141b36"/></g>',
 supply:'<g transform="rotate(24 100 100)" stroke="#146e69" stroke-width="3"><path d="M0 50h52M0 77h52M0 110h52M0 137h52M150 50h52m-52 27h52m-52 33h52m-52 27h52M60 0v45m25-45v45m25-45v45m25-45v45M60 150v60m25-60v60m25-60v60m25-60v60"/><rect x="39" y="39" width="120" height="120" rx="12" fill="#1b3d47"/><rect x="50" y="50" width="98" height="98" rx="5" fill="#203143" stroke="#6af6d9"/><path d="M68 66h63v63H68z" fill="#52cebd"/><path d="M71 69h57L71 126z" fill="#b4ffe1"/><circle cx="58" cy="58" r="3" fill="#fff"/></g>',
 ledger:Array.from({length:15},(_,i)=>'<path d="M0 '+(180+i*6)+' Q70 '+(150-i*10)+' 100 102 T220 '+(10+i*8)+'" fill="none" stroke="#c6eea2" stroke-width="1.25"/>').join('')
};
function diagnostics(){
 const panel=add(content,'div','','check');
 add(panel,'h2','Test My Phone');
 add(panel,'p','Two manual checks. No camera, microphone, files or sensors are accessed. Results stay on this screen.');
 const stage=add(panel,'div');stage.setAttribute('aria-live','polite');
 btn(stage,'Start touch check',()=>{
   stage.replaceChildren();add(stage,'p','Tap each square. Keyboard activation checks the controls only.');
   const pad=add(stage,'div','','pad');let count=0;
   for(let n=1;n<=9;n++){
     const square=btn(pad,String(n),()=>{square.disabled=true;square.textContent='✓';if(++count===9)display('9 targets activated')})
   }
   btn(stage,'Skip touch check',()=>display('Touch check skipped'))
 });
 function display(result){
   stage.replaceChildren();add(stage,'p','Look for uneven colour or stuck pixels in the panel. Switch colours at your own pace.');
   const swatch=add(stage,'div','','swatch');swatch.style.background='white';
   ['White','Black','Red','Green','Blue'].forEach(c=>btn(stage,c,()=>swatch.style.background=c));
   ['Looks clear','I see a problem','Skip display check'].forEach(c=>btn(stage,c,()=>{
     stage.replaceChildren();add(stage,'h3','Your observations');add(stage,'p',result+' · '+c);add(stage,'p','This checks the visible area only. A technician can confirm hardware faults.')
   }))
 }
}
window.drawConcept=cfg=>{
 const {theme,brand,services,bottom}=cfg, mode=theme.split('@')[0];
 const identity=device.querySelector('.identity');identity.replaceChildren();
 device.className=mode;
 device.style.fontFamily=mode==='signature'?brand.font:'system-ui';
 device.style.removeProperty('--tone');
 if(mode==='signature')device.style.setProperty('--tone',brand.colour);
 if(brand.logo){const image=add(identity,'img');image.src=brand.logo;image.alt=''}
 else icon(add(identity,'span','','mark'),'mark');
 add(identity,'span',brand.name);add(identity,'small',mode==='signature'||mode==='care'?'STORE':'TRADE');
 const tasks=services.filter(k=>k!=='test');
 window.drawApp({...cfg,services:tasks});
 function show(key,focus=true){
   device.querySelector('.body').scrollTop=0;
   const flow=tasks.includes(key);journey.hidden=!flow;content.hidden=flow;content.replaceChildren();
   dock.querySelectorAll('button').forEach(el=>{if(el.dataset.key===key)el.setAttribute('aria-current','page');else el.removeAttribute('aria-current')});
   if(flow)journey.querySelectorAll('nav button')[tasks.indexOf(key)].click();
   else if(key==='test')diagnostics();
   else home();
   if(focus)device.querySelector('.body').focus({preventScroll:true})
 }
 function home(){
   if(!services.length){add(content,'p','Choose a home tile to begin.');return}
   const main=({signature:'repair',care:'test',supply:'parts',workshop:'bulk',ledger:'history'})[mode];
   const action=services.includes(main)?main:services[0];
   const feature=add(content,'div','','feature');
   if(art[mode])feature.innerHTML='<svg aria-hidden="true" class="art" viewBox="0 0 200 210">'+art[mode]+'</svg>';
   if(mode==='care')icon(add(feature,'div','','orb'),action);
   const [tag,headline,cta,title]={
     signature:['Device support','Back in working order.','Book a repair','Explore our services'],
     care:['Device care','How’s your phone?','Start a check','More ways to help'],
     supply:['Wholesale  /  Ex VAT','Find the right part.','Browse parts','Quick access'],
     workshop:['Repair intake   /   01','One batch. Many devices.','Start a batch','Workshop tools'],
     ledger:['Last order   /   001','£155.52','View invoices','Account activity']
   }[mode];
   add(feature,'span',action===main?tag:'Services','tag');
   add(feature,'strong',action===main?headline:labels[action]);
   icon(btn(feature,action===main?cta:hints[action],()=>show(action)),'arrow');
   if(mode==='supply'&&action==='parts'){
     const stock=add(content,'div','','stockrow');
     [['Screens','Display'],['Batteries','Power'],['Tools','Bench']].forEach(([name,label])=>{const item=btn(stock,'',()=>{
       show('parts');
       const filter=journey.querySelector('select');
       filter.value=name==='Tools'?'Tools and adhesives':name;
       filter.dispatchEvent(new Event('change'))
     });add(item,'b',name);add(item,'span',label)})
   }
   if(mode==='workshop'&&action==='bulk'){
     const intake=add(content,'div','','intake');
     add(intake,'div','Intake checklist','tag');
     ['Identify the devices','Select a repair for each','Review the batch'].forEach((text,i)=>{
       const label=add(intake,'label'),check=add(label,'input');
       check.type='checkbox';label.append(' '+text)
     })
   }
   if(mode==='ledger'&&action==='history'){
     const receipt=add(content,'div','','receipt');
     add(receipt,'div','Invoice breakdown','tag');
     [['2 × Screen assembly','£129.60'],['VAT at 20%','£25.92']].forEach(([label,price])=>{
       const line=add(receipt,'div',label);add(line,'b',price)
     })
   }
   add(content,'div',title,'label');
   const actions=add(content,'div','','actions');
   services.forEach((k,i)=>{
     const tile=btn(actions,'',()=>show(k));
     const glyph=add(tile,'span','','glyph');
     if(mode==='workshop')glyph.textContent='0'+(i+1);else icon(glyph,k);
     const info=add(tile,'span');add(info,'b',labels[k]);add(info,'small',hints[k]);icon(tile,'arrow')
   })
 }
 dock.replaceChildren();
 ['home',...bottom].forEach(key=>{
   const el=btn(dock,'',()=>show(key));el.dataset.key=key;icon(el,key);add(el,'span',({test:'Test',accessories:'Extras',bulk:'Batches'})[key]||labels[key])
 });
 show('home',false)
};
@if(isset($data['bottom'])) window.drawConcept({{ Illuminate\Support\Js::from($data) }}); @endif
})();
</script>

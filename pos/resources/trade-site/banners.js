// Sliding banners for the top of both trade front pages. Wording follows the stock, the delivery choices and who is looking. No prices.
window.BN=(()=>{const R=T,S=R.S,EVERY=5500;let at=0,timer=0,paused=false;
const still=()=>!!(window.matchMedia&&matchMedia('(prefers-reduced-motion:reduce)').matches);
function list(){const all=R.shown(),n=R.tot(all),e=R.esc,shop=R.st.shop,tabs=R.linesIn('tablets').filter(l=>l.g==='New'),ways=R.st.ship,on=k=>ways[k]&&ways[k].on,out=[];
 const more=[...(on('std')||on('exp')?['by Royal Mail']:[]),...(on('now')?['by urgent courier']:[])].join(' or '),pics=R.shots(8),im=(i,k)=>{const x=pics.slice(i,i+k);return x.length?x:pics.slice(0,k)};
 if(n)out.push({c:'a',k:'For phone shops and resellers',h:'Trade stock,',e:'ready to go.',p:`${n} ${n===1?'device':'devices'} in stock now, sorted by model, colour and grade.`,b:'Shop all stock',l:'all',im:im(0,3)});
 out.push({c:'b',im:im(3,2),...(R.buyer()?{k:'Your trade account',h:'Your prices',e:'are on.',p:'Follow your orders and see your account in one place.',b:'Open my dashboard',l:R.home()}
  :R.st.who==='waiting'?{k:'Your trade account',h:'We are checking',e:'your shop.',p:'Your prices show here as soon as we approve you.',b:'See my application',l:R.home()}
  :{k:'New here?',h:'Open a',e:'trade account.',p:'One short form. Your prices show once we approve your shop.',b:'Open a trade account',l:'apply'})});
 if(on('collect')||more)out.push({c:'c',k:e(shop.address||shop.name),h:on('collect')?'Collect it,':'Have it',e:on('collect')&&more?'or have it sent.':on('collect')?'from our store.':'sent to you.',p:more?`We send it ${more}. You choose at checkout.`:'Pick your order up when it is ready.',b:'See your choices',l:'shipping',im:im(5,2)});
 if(tabs.length){const m=tabs[0].m,own=tabs.filter(l=>l.m===m),st=[...new Set(own.map(l=>l.st))].filter(Boolean).map(e).join(' and ');out.push({c:'e',k:e(m.name),h:'New tablets,',e:'never used.',p:`${R.tot(own)} in stock${st?', '+st:''}.`,b:'Shop tablets',l:'tablets',im:[R.pic(m,own[0].col)]})}
 return out}
const one=(b,i,n,h1,copy)=>{const H=h1&&!i&&!copy?'h1':'h2';return `<div class="bn-s bn-${b.c}" ${copy?'aria-hidden="true" inert':`role="group" aria-roledescription="slide" aria-label="${i+1} of ${n}" ${i===at?'':'inert'}`}><div class="bn-x"><span class="bn-k">${b.k}</span><${H} class="bn-h">${b.h}<br><em>${b.e}</em></${H}><p>${b.p}</p><a class="bn-cta" href="#${b.l}">${b.b}</a></div><div class="bn-p bn-n${b.im.length}">${b.im.map(i=>`<img src="${i}" alt="">`).join('')}</div></div>`};
function html(h1){const L=list(),n=L.length;at=Math.min(at,n-1);return `<section class="bn" aria-roledescription="carousel" aria-label="What’s on at ${R.esc(R.st.shop.name)}"><div class="bn-w"><div class="bn-t" id="bn-t">${L.map((b,i)=>one(b,i,n,h1)).join('')}${n>1?one(L[0],0,n,0,1):''}</div>${n>1?`<button class="bn-go l" data-bn="-1" aria-label="Previous banner">‹</button><button class="bn-go r" data-bn="1" aria-label="Next banner">›</button>`:''}</div>${n>1?`<div class="bn-d">${L.map((b,i)=>`<button data-bni="${i}" aria-label="Show banner ${i+1} of ${n}" ${i===at?'aria-current="true"':''}><i></i></button>`).join('')}<button class="bn-z" data-bnz aria-label="${paused?'Play':'Pause'} the banners">${paused?'▶':'❚❚'}</button></div>`:''}</section>`}
const track=()=>document.getElementById('bn-t'),real=t=>Math.max(1,t.children.length-1);
function mark(){const t=track();if(!t)return;[...t.children].forEach((e,i)=>{if(i<real(t))e.toggleAttribute('inert',i!==at)});document.querySelectorAll('[data-bni]').forEach((b,i)=>i===at?b.setAttribute('aria-current','true'):b.removeAttribute('aria-current'))}
function to(i,quick){const t=track();if(!t||t.children.length<2)return;const n=real(t),w=t.clientWidth;
 if(i<0){t.scrollTo({left:n*w,behavior:'instant'});i=n-1}
 at=i%n;t.scrollTo({left:i*w,behavior:quick||still()?'instant':'smooth'});mark()}
// after a slide or a swipe settles: from the copy of the first banner, jump back to the real one
function settle(){const t=track();if(!t||!t.clientWidth)return;const n=real(t),i=Math.round(t.scrollLeft/t.clientWidth);if(i>=n)t.scrollTo({left:0,behavior:'instant'});at=i%n;mark()}
const busy=()=>{const b=document.querySelector('.bn');if(!b||paused||still()||document.hidden||S.pop)return true;try{return b.matches(':hover')||!!b.querySelector(':focus-visible')}catch(e){return false}};
function run(){clearInterval(timer);timer=setInterval(()=>{if(!busy())to(at+1)},EVERY)}
function start(){const t=track();if(!t)return clearInterval(timer);if(t.dataset.on)return;t.dataset.on=1;let w;t.addEventListener('scroll',()=>{clearTimeout(w);w=setTimeout(settle,140)},{passive:true});t.addEventListener('pointerdown',run,{passive:true});to(at,1);run()}
document.addEventListener('click',e=>{const a=e.target.closest('[data-bn]'),d=e.target.closest('[data-bni]'),z=e.target.closest('[data-bnz]');if(a)to(at+ +a.dataset.bn);else if(d)to(+d.dataset.bni);else if(z){paused=!paused;z.textContent=paused?'▶':'❚❚';z.setAttribute('aria-label',(paused?'Play':'Pause')+' the banners')}else return;run()});
addEventListener('resize',()=>to(at,1));
return{html,start,to,get at(){return at},list}})();

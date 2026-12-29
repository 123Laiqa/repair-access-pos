<style nonce="{{ $nonce }}">.ra-tw{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 20px;margin:0 6px;border-radius:12px;background:#ffc83d;color:#0d2229!important;font-weight:800;font-size:15px;text-decoration:none;white-space:nowrap;flex:none}.ra-tw:hover{background:#ffd566}.ra-tw i{font-style:normal}@media(max-width:700px){.ra-tw{padding:0 12px;min-height:44px;font-size:14px;margin:0 2px}.ra-tw i{display:none}}
#ra-own{display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:center;padding:10px 16px;background:#ffc83d;color:#0d2229;font:600 15px/1.4 Arial,sans-serif}#ra-own a,#ra-own button,#ra-pop button{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 16px;border-radius:10px;border:1px solid #0d2229;background:transparent;color:#0d2229;font:700 15px Arial,sans-serif;text-decoration:none;cursor:pointer}#ra-own .go,#ra-pop .go{background:#0d2229;color:#fff}
#ra-pop{width:min(460px,calc(100vw - 32px));border:0;border-radius:18px;padding:26px;color:#0d2229;font:16px/1.5 Arial,sans-serif}#ra-pop::backdrop{background:rgba(6,20,24,.6)}#ra-pop h2{margin:0 0 10px;font-size:23px;line-height:1.25}#ra-pop p{margin:0 0 18px}#ra-pop div{display:grid;gap:10px}#ra-pop button:disabled{opacity:.6;cursor:default}</style>
<script nonce="{{ $nonce }}">(()=>{
const own={!! json_encode($own, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
const el=(t,c,x)=>{const e=document.createElement(t);if(c)e.className=c;if(x)e.textContent=x;return e};
const put=()=>{if(document.querySelector('.ra-tw'))return;const first=document.querySelector('header .storehead')||document.querySelector('header .statushead')||document.querySelector('header [aria-label="Account"]'),at=document.querySelector('header .lx-tools')||(first&&first.parentElement)||document.querySelector('header');if(!at)return;const a=el('a','ra-tw');a.href='/trade';a.setAttribute('aria-label','Trade website');a.append('Trade');a.append(el('i','','\u00a0website'));at.tagName==='HEADER'?at.append(a):at.prepend(a)};
put();new MutationObserver(put).observe(document.body,{childList:true,subtree:true});
if(!own)return;
const bar=el('div');bar.id='ra-own';bar.append(el('span','',`Signed in as ${own.name}. Only you see this bar.`));
const t=el('a','','Trade website');t.href='/trade';const s=el('a','','Website settings');s.href='/trade#setup';bar.append(t,s);
const g=el('button','go','Go live with this design');g.type='button';if(own.live)bar.append(el('span','',`This design is live on ${own.domain}`));else if(own.domain)bar.append(g);
document.body.prepend(bar);
const d=el('dialog');d.id='ra-pop';document.body.append(d);
g.onclick=()=>{const no=el('button','','Not yet'),yes=el('button','go',`Yes, go live on ${own.domain}`),h=el('h2','',`Put this website live on ${own.domain}?`),p=el('p','',`Everyone who opens ${own.domain} will see this design instead of what is there now. Your trade website is separate and does not change.`),w=el('div');
 no.type=yes.type='button';no.onclick=()=>d.close();
 yes.onclick=async()=>{yes.disabled=no.disabled=true;yes.textContent='Please wait\u2026';let ok=false,say='That did not work. Please try again.';try{const r=await fetch('/trade/live',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':own.csrf},body:JSON.stringify({what:'retail',domain:own.domain,yes:true})}),j=await r.json().catch(()=>({}));ok=r.ok;say=ok?j.say:j.errors?Object.values(j.errors)[0][0]:r.status<500&&j.message||say}catch(e){say='No answer. Check your internet, then look at your website before you try again.'}
  h.textContent=ok?'Your website is live':'Not live';p.textContent=say;p.setAttribute('role','status');yes.remove();no.disabled=false;no.textContent='Close';if(ok)g.replaceWith(el('span','',`This design is live on ${own.domain}`))};
 w.append(yes,no);d.replaceChildren(h,p,w);d.showModal()};
})()</script>

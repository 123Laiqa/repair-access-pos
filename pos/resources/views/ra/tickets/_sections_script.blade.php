@php $tsLayout = \App\Services\Tickets\RaTicketSections::layout((int) auth()->id()); @endphp
<style>
#ts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;align-items:start}#ts>.card{margin:0;min-width:0}#ts>[data-wide]{grid-column:1/-1}.ts-bar{display:flex;align-items:center;gap:6px;margin:0 0 12px}.ts-bar h2{flex:1;margin:0;min-width:0}
.ts-bar button{border:0;background:none;color:#56697e;min-width:40px;min-height:40px;border-radius:9px;font-size:17px;line-height:1;cursor:pointer}.ts-bar button:hover{background:#eaf4ff}.ts-grip{cursor:grab!important;touch-action:none}#ts>.ts-shut>:not(.ts-bar){display:none!important}#ts>.ts-shut .ts-bar{margin:0}.ts-drag{outline:2px dashed var(--brand);outline-offset:3px;opacity:.75}
.ts-sum{margin:0}.ts-sum div{display:flex;justify-content:space-between;gap:14px;padding:5px 0}.ts-sum dt{color:#476078}.ts-sum dd{margin:0;font-weight:750;font-variant-numeric:tabular-nums}.ts-sum .big{font-size:19px;border-top:1px solid var(--stroke);border-bottom:1px solid var(--stroke);margin:5px 0}
.ts-item{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between;padding:10px 0;border-top:1px solid var(--stroke)}.ts-item b,.ts-item .tiny{display:block;overflow-wrap:anywhere}.ts-item>div{flex:1 1 140px;min-width:0}.ts-add{display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin-top:14px}.ts-add .field{margin:0;flex:1 1 150px;min-width:0}.ts-add .ts-q{flex:0 0 92px}
.ts-check th[scope=row]{text-align:left;font-weight:600;text-transform:none;letter-spacing:0;font-size:14px;color:var(--ink);background:none}.ts-check select{min-width:112px}.ts-check select.bad{border-color:#b43737;color:#8c221d;font-weight:700}
.ts-link{display:flex;justify-content:space-between;gap:14px;align-items:center;min-height:46px;border-top:1px solid var(--stroke);color:#122c49}.ts-link:first-of-type{border-top:0}.ts-link:hover b{color:var(--brand)}
@media(max-width:900px){#ts{grid-template-columns:minmax(0,1fr)}}@media(max-width:480px){.ts-check th,.ts-check td{padding-left:5px!important;padding-right:5px!important}.ts-check select{min-width:0;width:100%;padding-left:6px;font-size:13px}.ts-check{table-layout:fixed;min-width:0!important;width:100%}}
</style>
<p class="sr-only" id="ts-say" role="status" aria-live="polite"></p>
<script>(()=>{const box=document.getElementById('ts');if(!box)return;const saved=@json($tsLayout),url=@json(route('ra.ticket-sections.layout')),say=document.getElementById('ts-say');
 const ids={'technician-assignment':'technician'},key=c=>ids[c.id]||c.id,wide=['comments','checks','history'];
 box.querySelectorAll('.ra-repair-two').forEach(g=>{[...g.children].forEach(c=>g.before(c));g.remove();});
 box.querySelectorAll(':scope>style').forEach(s=>document.head.append(s));
 const cards=()=>[...box.querySelectorAll(':scope>.card')],name=c=>c.querySelector('h2').textContent.trim();
 const send=()=>fetch(url,{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({order:cards().map(key),closed:cards().filter(c=>c.classList.contains('ts-shut')).map(key)})}).then(r=>{if(!r.ok)throw 0}).catch(()=>{say.textContent='Your layout could not be saved.'});
 const shut=(c,on)=>{c.classList.toggle('ts-shut',on);const b=c.querySelector('.ts-fold');b.setAttribute('aria-expanded',!on);b.textContent=on?'▸':'▾';};
 cards().forEach(c=>{if(wide.includes(key(c)))c.dataset.wide='';const h=c.querySelector('h2'),bar=document.createElement('div'),grip=document.createElement('button'),fold=document.createElement('button');bar.className='ts-bar';h.before(bar);
  grip.type=fold.type='button';grip.className='ts-grip';grip.textContent='⠿';grip.title='Drag to move';grip.setAttribute('aria-label','Move '+name(c)+'. Use the up and down arrow keys');fold.className='ts-fold';fold.setAttribute('aria-label','Show or hide '+name(c));bar.append(h,grip,fold);
  shut(c,saved.closed.includes(key(c))&&location.hash!=='#'+c.id);fold.onclick=()=>{shut(c,!c.classList.contains('ts-shut'));send();};
  grip.onkeydown=e=>{const up=e.key==='ArrowUp',o=up?c.previousElementSibling:c.nextElementSibling;if(!up&&e.key!=='ArrowDown')return;e.preventDefault();if(!o)return;up?o.before(c):o.after(c);grip.focus();say.textContent=name(c)+' moved to place '+(cards().indexOf(c)+1);clearTimeout(box.t);box.t=setTimeout(send,600);};
  grip.onpointerdown=e=>{e.preventDefault();c.classList.add('ts-drag');let moved=false;
   // Listen on the page: moving the card would end a capture on its own button.
   const move=v=>{const o=document.elementsFromPoint(v.clientX,v.clientY).map(x=>x.closest('#ts>.card')).find(x=>x&&x!==c);if(!o)return;const list=cards(),r=o.getBoundingClientRect(),down=list.indexOf(o)>list.indexOf(c);
    if(down?v.clientY>r.top+Math.min(r.height/2,60):v.clientY<r.bottom-Math.min(r.height/2,60)){down?o.after(c):o.before(c);moved=true;}};
   const end=()=>{removeEventListener('pointermove',move);removeEventListener('pointerup',end);removeEventListener('pointercancel',end);c.classList.remove('ts-drag');if(moved)send();};
   addEventListener('pointermove',move);addEventListener('pointerup',end);addEventListener('pointercancel',end);};});
 const all=cards(),by=k=>all.find(c=>key(c)===k);[...saved.order.map(by).filter(Boolean),...all.filter(c=>!saved.order.includes(key(c)))].forEach(c=>box.append(c));
 if(location.hash){const t=box.querySelector(location.hash.replace(/[^#\w-]/g,''));t&&t.scrollIntoView();}
 box.addEventListener('change',e=>{if(e.target.closest('.ts-check'))e.target.classList.toggle('bad',e.target.value==='fault');});
 box.querySelectorAll('[data-all]').forEach(b=>b.onclick=()=>box.querySelectorAll('select[form="ts-'+b.dataset.all+'"]').forEach(s=>{if(!s.value)s.value='ok';}));
})();</script>

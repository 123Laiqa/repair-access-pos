{{-- One add-on suggestion for what is in the basket. "Not now" hides it until the next sale. --}}
<div id="tc-sg" hidden role="status" style="border:1px solid #b9c9da;background:#eef5ff;border-radius:12px;padding:12px 14px;margin:12px 0"><b></b><span style="display:block;margin:2px 0 10px"></span><button type="button" class="btn small" data-y>Add</button> <button type="button" class="btn light small" data-n>Not now</button></div>
<script>
addEventListener('load',()=>{
 const box=document.getElementById('tc-sg'),branch=document.querySelector('select[name="branch_id"],input[name="branch_id"]'),url=@json(route('ra.till-care.suggest')),no=new Set();let now=null,seen='',timer,turn=0;
 if(!branch||!window.raScanAdd)return;
 const total=document.getElementById('ra-cart-total'),ids=()=>[...new Set([...document.querySelectorAll('.ra-product')].map(s=>s.value).filter(Boolean))];
 async function look(){
  const list=ids(),key=branch.value+':'+list.join();if(key===seen)return;seen=key;const mine=++turn;box.hidden=true;if(!branch.value||!list.length)return;
  try{const q=new URLSearchParams({branch:branch.value});list.slice(0,100).forEach(i=>q.append('ids[]',i));const r=await fetch(url+'?'+q,{headers:{Accept:'application/json'},credentials:'same-origin'});if(!r.ok||mine!==turn)return;const s=(await r.json()).suggestion;if(!s||no.has(s.id))return;now=s;box.querySelector('b').textContent=s.message||'Would they like this too?';box.querySelector('span').textContent=s.name+', £'+(s.price_pence/100).toFixed(2);box.hidden=false}catch(e){}
 }
 new MutationObserver(()=>{clearTimeout(timer);timer=setTimeout(look,250)}).observe(total,{childList:true,characterData:true,subtree:true});
 box.querySelector('[data-y]').onclick=()=>{box.hidden=true;window.raScanAdd(now.sku)};box.querySelector('[data-n]').onclick=()=>{no.add(now.id);box.hidden=true};look();
});
</script>

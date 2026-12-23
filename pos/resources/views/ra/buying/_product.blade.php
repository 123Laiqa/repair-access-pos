{{-- Add a product without leaving the order. --}}
<button class="btn soft" type="button" id="np-open">+ New product</button>
<dialog id="np" aria-labelledby="np-t" style="border:0;border-radius:16px;padding:22px;width:min(460px,calc(100vw - 32px));box-shadow:0 20px 60px #0f2f5040"><h2 id="np-t" style="margin-top:0">New product</h2><div id="np-f">
<div class="field"><label for="np-n">Name</label><input id="np-n" data-k="name" maxlength="180"></div><div class="field"><label for="np-s">SKU</label><input id="np-s" data-k="sku" maxlength="100" placeholder="Leave empty and we make one"></div>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px"><div class="field"><label for="np-c">Cost before VAT (£)</label><input id="np-c" data-k="cost" inputmode="decimal"></div><div class="field"><label for="np-p">Selling price (£)</label><input id="np-p" data-k="price" inputmode="decimal"></div></div>
<div class="field"><label for="np-v">VAT</label><select id="np-v" data-k="vat"><option value="2000">20%</option><option value="500">5%</option><option value="0">No VAT</option></select></div><label style="display:flex;gap:9px;align-items:center;font-size:14px"><input type="checkbox" id="np-i" style="width:18px;height:18px"> Track each one by IMEI</label></div>
<p id="np-e" role="alert" style="color:#8c221d;font-weight:650"></p><button type="button" class="btn" id="np-save">Add to the order</button> <button type="button" class="btn light" id="np-x">Cancel</button></dialog>
<script>
(()=>{const d=document.getElementById('np'),e=document.getElementById('np-e'),list=document.getElementById('w80-po-lines'),save=document.getElementById('np-save');
 document.getElementById('np-open').onclick=()=>{e.textContent='';d.showModal();};document.getElementById('np-x').onclick=()=>d.close();
 save.onclick=async()=>{const b={serialized:document.getElementById('np-i').checked};d.querySelectorAll('[data-k]').forEach(i=>b[i.dataset.k]=i.value.trim());save.disabled=true;e.textContent='';
  try{const r=await fetch(@json(route('ra.buying.product')),{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':list.closest('form').querySelector('[name=_token]').value},body:JSON.stringify(b)}),j=await r.json();
   if(!r.ok){e.textContent=Object.values(j.errors||{}).flat()[0]||'That was not saved. Try again.';return;}
   list.querySelectorAll('select').forEach(s=>s.add(new Option(j.label,j.id)));
   let row=[...list.children].find(x=>!x.querySelector('select').value);if(!row){document.getElementById('w80-add-po-line').click();row=list.lastElementChild;}
   if(row.querySelector('select').value){e.textContent='Product saved, but this order is full.';return;}
   row.querySelector('select').value=j.id;row.querySelector('[name*=unit_cost]').value=j.cost;d.querySelectorAll('input[data-k]').forEach(i=>i.value='');d.close();row.querySelector('[name*=quantity]').focus();
  }catch(x){e.textContent='That was not saved. Try again.';}finally{save.disabled=false;}};})();
</script>

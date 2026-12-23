{{-- What a stock change will do, before it is saved. The server checks the live figures again. --}}
@php
    $ivNow = [];
    foreach (DB::table('ra_stocks as s')->where('s.ra_shop_id', (int) auth()->user()->ra_shop_id)->whereIn('s.ra_branch_id', $branches->pluck('id'))->select('s.ra_branch_id', 's.ra_product_id', 's.quantity')
        ->selectSub(fn ($q) => $q->from('ra_stripe_stock_reservations as r')->whereColumn('r.ra_shop_id', 's.ra_shop_id')->whereColumn('r.ra_branch_id', 's.ra_branch_id')->whereColumn('r.ra_product_id', 's.ra_product_id')->where('r.status', 'reserved')->selectRaw('COALESCE(SUM(r.quantity), 0)'), 'online')
        ->when(Schema::hasTable('ra_stock_request_holds'), fn ($q) => $q->selectSub(\App\Support\RaStockRequestHolds::subquery('s'), 'asked'))->get() as $s)
        $ivNow[$s->ra_branch_id][$s->ra_product_id] = [(int) $s->quantity, (int) $s->online + (int) ($s->asked ?? 0)];
@endphp
<script>
(()=>{
 const box=document.getElementById('adjust-stock'),f=box.querySelector('form'),now={{ \Illuminate\Support\Js::from((object) $ivNow) }},b=f.elements.branch_id,p=f.elements.product_id,c=f.elements.change,go=f.querySelector('button.btn'),out=document.createElement('p');
 out.setAttribute('role','status');out.id='iv-preview';out.style.fontWeight=650;go.before(out);const shut=go.disabled,reason=f.elements.reason;
 function show(){
  const n=Number(c.value),[have,held]=now[b.value]?.[p.value]||[0,0],after=have+n,tracked=p.selectedOptions[0]?.dataset.unitTracked==='1';
  const bad=!b.value||!p.value||!Number.isInteger(n)||!n?' ':after<0?'There are only '+have+' at '+name(b)+'.':n<0&&after<held?held+' of these are held for orders, so you can remove '+Math.max(0,have-held)+' at most.':tracked&&Math.abs(n)!==1?'Add or remove tracked devices one at a time.':'';
  out.textContent=bad.trim()||(bad?'':name(p).replace(/ — IMEI$/,'')+' at '+name(b)+': '+have+' now, '+(n>0?'+':'−')+Math.abs(n)+' makes '+after+' ('+Math.max(0,after-held)+' available). Reason: '+reason.selectedOptions[0].textContent+'.');
  go.disabled=shut||!!bad;
 }
 const name=s=>s.selectedOptions[0].textContent.trim();
 [b,p,reason].forEach(e=>e.addEventListener('change',show));c.addEventListener('input',show);show();
 const open=()=>{if(location.hash==='#adjust-stock'){box.hidden=false;box.focus({preventScroll:true});box.scrollIntoView({block:'start'});}};addEventListener('hashchange',open);open();
 document.querySelectorAll('a[href$="#adjust-stock"]').forEach(a=>a.addEventListener('click',()=>{box.hidden=false;setTimeout(()=>b.focus(),0);}));
 const no=document.createElement('button');no.type='button';no.className='btn light';no.textContent='Cancel';no.style.marginLeft='8px';go.after(no);no.addEventListener('click',()=>{f.reset();p.dispatchEvent(new Event('change'));show();box.hidden=true;history.replaceState(null,'',location.pathname+location.search);document.getElementById('inv-q').focus();});
})();
</script>

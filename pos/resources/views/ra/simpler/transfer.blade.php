@php
    // Free to move now: what each branch has, less what is held for online orders and stock requests.
    $trFree = [];
    foreach (DB::table('ra_stocks as s')->where('s.ra_shop_id', (int) auth()->user()->ra_shop_id)->whereIn('s.ra_branch_id', $branches->pluck('id'))->where('s.quantity', '>', 0)
        ->select('s.ra_branch_id', 's.ra_product_id', 's.quantity')
        ->selectSub(fn ($q) => $q->from('ra_stripe_stock_reservations as r')->whereColumn('r.ra_shop_id', 's.ra_shop_id')->whereColumn('r.ra_branch_id', 's.ra_branch_id')->whereColumn('r.ra_product_id', 's.ra_product_id')->where('r.status', 'reserved')->selectRaw('COALESCE(SUM(r.quantity), 0)'), 'online')
        ->when(Schema::hasTable('ra_stock_request_holds'), fn ($q) => $q->selectSub(\App\Support\RaStockRequestHolds::subquery('s'), 'asked'))->get() as $s)
        $trFree[$s->ra_branch_id][$s->ra_product_id] = max(0, (int) $s->quantity - (int) $s->online - (int) ($s->asked ?? 0));
@endphp
<script>
(()=>{
 const $=id=>document.getElementById(id),free={{ \Illuminate\Support\Js::from((object) $trFree) }},tracked=new Set({{ \Illuminate\Support\Js::from($products->where('serialized', 1)->pluck('id')->map(fn ($i) => (string) $i)->values()) }});
 const from=$('tr-from'),to=$('tr-to'),item=$('tr-item'),n=$('tr-n'),name=s=>s.selectedOptions[0]?.textContent.trim()||'';
 function show(){
  const have=free[from.value]?.[item.value]||0,same=from.value===to.value,q=Number(n.value);
  $('tr-serials').hidden=!tracked.has(item.value);$('tr-s').disabled=!tracked.has(item.value);
  $('tr-free').textContent=item.value?have+' free to move at '+name(from):'';n.max=Math.max(1,have);
  const stop=!from.value||!to.value||same||!have||!(q>=1)||q>have;
  $('tr-preview').textContent=same?'Choose two different branches.':!have?'There are none to move at '+name(from)+'.':q>have?'Only '+have+' free to move.':q>=1?'Move '+q+' × '+name(item).replace(/ — IMEI$/,'')+' from '+name(from)+' to '+name(to)+'. Nothing moves until you dispatch it.':'';
  $('tr-go').disabled=stop;
 }
 [from,to,item].forEach(e=>e.addEventListener('change',show));n.addEventListener('input',show);show();
})();
</script>

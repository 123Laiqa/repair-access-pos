@if(!$res['ok'])
<div class="notice" style="background:#fef2f2;border-color:#fecaca;color:#991b1b">
@switch($res['error'])
@case('portal_disabled') Business Services is turned off for this shop. Contact Soft Access. @break
@case('shop_not_mapped') This shop is not linked to a Soft Access account yet. @break
@default Soft Access can't be reached right now. Your till, repairs and stock are not affected. Try again in a few minutes.
@endswitch
</div>
@elseif($res['stale'])
<div class="notice" style="background:#fffbeb;border-color:#fde68a;color:#92400e">Soft Access can't be reached right now, so this is the last copy we have (from {{ \Illuminate\Support\Carbon::parse($res['synced_at'])->timezone('Europe/London')->format('d M H:i') }}).</div>
@endif

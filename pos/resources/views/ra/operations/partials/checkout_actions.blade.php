<div class="ck-acts" role="group" aria-label="Sale actions">
@if(\App\Services\RaTillDiscounts::available() && empty($exchangeContext))<button type="button" data-act="discount">Discount</button>@endif
<button type="button" data-act="customer">Customer</button><button type="button" data-act="keep">Keep for later</button><button type="button" data-act="clear">Empty basket</button>
@if($ckF['retail-returns']['enabled'])<a href="{{ route('ra.returns.index') }}">Returns</a>@endif
@if($ckF['retail-repairs']['enabled'] && !$ckL['work_tabs'])<a href="{{ route('ra.fast_repair') }}">Book in a repair</a>@endif
<a href="{{ route('ra.invoices.index') }}">Past sales</a></div>

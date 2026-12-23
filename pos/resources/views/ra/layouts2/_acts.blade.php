<div class="ck-acts" role="group" aria-label="Sale actions">@foreach($ckL['acts'] as $a)
@switch($a)
@case('discount')@if(\App\Services\RaTillDiscounts::available() && empty($exchangeContext))<button type="button" data-act="discount">Discount</button>@endif @break
@case('customer')<button type="button" data-act="customer">Customer</button>@break
@case('keep')<button type="button" data-act="keep">Keep</button>@break
@case('clear')<button type="button" data-act="clear">Clear</button>@break
@case('returns')@if($ckF['retail-returns']['enabled'])<a href="{{ route('ra.returns.index') }}">Refund</a>@endif @break
@case('book')@if($ckF['retail-repairs']['enabled'])<a href="{{ route('ra.fast_repair') }}">Book repair</a>@endif @break
@case('past')<a href="{{ route('ra.invoices.index') }}">Past sales</a>@break
@case('gift')@if($tenderOptions['gift_card'] ?? false)<a href="{{ route('ra.gift-cards.index') }}">Gift cards</a>@endif @break
@endswitch
@endforeach</div>

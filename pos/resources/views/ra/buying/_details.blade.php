{{-- On one purchase order: delivery, charges and payment. --}}
@php
    $x = \Illuminate\Support\Facades\DB::table('ra_purchase_order_extras')->where('ra_purchase_order_id', $o->id)->first();
    [$tot, $paid, $owed] = \App\Services\RaBuying::values(collect([$o]))[$o->id];
    $in = fn ($p) => $p ? number_format($p / 100, 2, '.', '') : ''; $gbp = fn ($p) => '£'.number_format($p / 100, 2);
@endphp
<div class="card" style="margin-top:18px"><h2>Delivery and payment</h2><p><strong>{{ $gbp($tot) }}</strong> including VAT and charges. {{ $gbp($paid) }} paid.@if($owed) <strong>{{ $gbp($owed) }} to pay</strong>@if($x?->pay_by) by {{ \Carbon\Carbon::parse($x->pay_by)->format('j M Y') }}@endif.@endif</p>
<form method="POST" action="{{ route('ra.buying.details', $o->id) }}">@csrf<div class="form-grid"><div class="field"><label for="x-c">Courier</label><input id="x-c" name="courier" maxlength="80" value="{{ old('courier', $x->courier ?? '') }}"></div><div class="field"><label for="x-t">Tracking number</label><input id="x-t" name="tracking" maxlength="120" value="{{ old('tracking', $x->tracking ?? '') }}"></div>
<div class="field"><label for="x-s">Delivery charge (£)</label><input id="x-s" name="shipping" inputmode="decimal" value="{{ old('shipping', $in($x->shipping_pence ?? 0)) }}"></div><div class="field"><label for="x-d">Discount (£)</label><input id="x-d" name="discount" inputmode="decimal" value="{{ old('discount', $in($x->discount_pence ?? 0)) }}"></div>
<div class="field"><label for="x-p">Paid so far (£)</label><input id="x-p" name="paid" inputmode="decimal" value="{{ old('paid', $in($x->paid_pence ?? 0)) }}"></div><div class="field"><label for="x-b">Pay by</label><input id="x-b" type="date" name="pay_by" value="{{ old('pay_by', substr((string) ($x->pay_by ?? ''), 0, 10)) }}"></div></div>
<button class="btn soft">Save details</button><p class="tiny">Charge and discount include VAT. These are your own notes: they are not on the supplier's copy, and nothing is paid from here.</p></form></div>

@extends('ra.layout')
@section('title', 'Bulk sale')
@section('topbar', 'Bulk sale')
@section('content')
<div class="pagehead"><div><h1>Bulk sale</h1><p class="sub">Scan phones, type your price, take the money. Prices include VAT{{ isset($taxes['reverse']) ? '; reverse charge prices are before VAT' : '' }}.</p></div></div>
@include('ra.phones._nav')
<style>
.bs-model{font-weight:800}.bs-in{width:110px;text-align:right}.bs-cost{color:var(--muted);font-size:12px;white-space:nowrap}.bs-scan{display:flex;gap:10px}.bs-scan input{font-size:17px;min-height:48px}.bs-foot{position:sticky;bottom:0;background:#fff;border-top:1px solid var(--stroke);margin:14px -22px -22px;padding:14px 22px;display:flex;justify-content:space-between;align-items:center;gap:14px;border-radius:0 0 16px 16px}.bs-foot b{font-size:20px}
.bs-pay{display:grid;grid-template-columns:repeat(auto-fit,minmax(92px,1fr));gap:8px;border:0;padding:0;margin:0 0 12px}.bs-pay label{margin:0;border:1px solid #cfdfed;border-radius:10px;padding:12px 6px;text-align:center;cursor:pointer;font-size:14px}.bs-pay input{position:absolute;opacity:0;width:1px}.bs-pay label:has(:checked){background:var(--brand);color:#fff;border-color:var(--brand)}.bs-pay label:has(:focus-visible){outline:3px solid #85b9fb}
dialog.bs{border:0;border-radius:16px;padding:22px;width:min(560px,94vw);color:var(--ink)}dialog.bs::backdrop{background:rgba(18,44,73,.45)}.bs-line{display:flex;justify-content:space-between;padding:5px 0}.bs-line b{font-size:18px}.bs-bad{background:#fdecec;color:#8d2323;border-radius:10px;padding:10px 12px;margin:10px 0;white-space:pre-line}[hidden]{display:none!important}
</style>
<div class="card"><div class="ph-grid">
@if($branches->count() > 1)<div class="field"><label for="s-b">Branch</label><select id="s-b">@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branch === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
<div class="field"><label for="s-c">Customer</label><input id="s-c" list="s-cl" autocomplete="off" placeholder="Search by name, or leave empty" value="{{ ($one = $people->firstWhere('id', (int) request()->query('customer'))) ? $one->name.($one->phone ? ' · '.$one->phone : '').' · #'.$one->id : '' }}"><datalist id="s-cl">@foreach($people as $p)<option value="{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }} · #{{ $p->id }}">@endforeach</datalist></div>
<div class="field"><label for="s-t">Sale type</label><select id="s-t">@foreach($types as $t)<option @selected($t === 'Wholesale')>{{ $t }}</option>@endforeach</select></div>
<div class="field"><label for="s-n">Note on the receipt</label><input id="s-n" maxlength="1000"></div>
</div><p class="tiny" style="margin:10px 0 0">New customer? <a href="{{ route('ra.accounts.new') }}" target="_blank">Add them</a>, then reload this page.</p></div>
<div class="card"><div class="bs-scan"><input id="s-q" autocomplete="off" spellcheck="false" aria-label="Scan an IMEI" placeholder="Scan an IMEI, or type ; and a name for accessories"><button class="btn" type="button" id="s-add">Add</button></div>
<details style="margin-top:10px"><summary>Paste many IMEIs</summary><textarea id="s-many" rows="5" spellcheck="false" aria-label="IMEIs" style="margin:8px 0"></textarea><button class="btn soft" type="button" id="s-manyb">Add them all</button></details>
<div id="s-pick" hidden style="margin-top:10px"></div><div id="s-bad" class="bs-bad" role="alert" hidden></div>
<h2 style="margin-top:18px">Models</h2><div class="table-wrap"><table class="ph-list" style="min-width:520px"><thead><tr><th>#</th><th>Model</th><th class="ph-num">Quantity</th><th class="ph-num">Price each</th><th class="ph-num">Total</th></tr></thead><tbody id="s-models"></tbody></table></div>
<h2 style="margin-top:18px">Items</h2><div class="table-wrap" style="max-height:52vh;overflow:auto"><table class="ph-list"><thead><tr><th>IMEI</th><th>Item</th><th>Extra info</th><th class="ph-num">Cost</th>@if($taxes)<th>VAT</th>@endif<th class="ph-num">Quantity</th><th class="ph-num">Price</th><th></th></tr></thead><tbody id="s-items"></tbody></table></div>
<div class="bs-foot"><span><b id="s-total">£0.00</b> <span class="muted" id="s-count">0 items</span></span><button class="btn" type="button" id="s-go" disabled>Take payment</button></div></div>
<dialog class="bs" id="s-d" aria-labelledby="s-dh"><h2 id="s-dh">Payment</h2>
<div class="bs-line"><span>Items</span><span id="d-goods"></span></div>
<div class="ph-row"><div class="field" style="flex:1"><label for="d-disc">Discount</label><input id="d-disc" inputmode="decimal"></div><div class="field" style="width:100px"><label for="d-kind">In</label><select id="d-kind"><option value="pounds">£</option><option value="percent">%</option></select></div></div>
<div class="ph-row" style="margin-top:10px"><div class="field" style="flex:1"><label for="d-chn">Extra charge for</label><input id="d-chn" maxlength="100" placeholder="Delivery"></div><div class="field" style="width:130px"><label for="d-ch">Amount</label><input id="d-ch" inputmode="decimal" placeholder="£"></div></div>
<div class="field" id="d-vatw" hidden style="margin-top:10px"><label for="d-vat">Customer's VAT number (reverse charge)</label><input id="d-vat" maxlength="20"></div>
<div class="bs-line" style="margin:12px 0"><span>To pay</span><b id="d-due"></b></div>
<fieldset class="bs-pay"><legend class="sr-only" style="position:absolute;left:-9999px">How it is paid</legend>@foreach(['cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank', 'account' => 'On account', 'split' => 'Split'] as $k => $n)<label><input type="radio" name="pay" value="{{ $k }}" @checked($k === 'cash')>{{ $n }}</label>@endforeach</fieldset>
<div class="ph-grid" style="grid-template-columns:repeat(auto-fit,minmax(110px,1fr))">@foreach(['cash' => 'Cash received', 'card' => 'Card', 'bank' => 'Bank'] as $k => $n)<div class="field" data-pay="{{ $k }}"><label for="d-{{ $k }}">{{ $n }}</label><input id="d-{{ $k }}" inputmode="decimal" placeholder="£"></div>@endforeach</div>
<div class="bs-line"><span id="d-leftn">Change</span><span id="d-left"></span></div>
<div id="d-bad" class="bs-bad" role="alert" hidden></div>
<div class="ph-row" style="justify-content:flex-end;margin-top:14px"><button class="btn soft" type="button" id="d-back">Back</button><button class="btn" type="button" id="d-save">Finish sale</button></div></dialog>
<script type="application/json" id="s-set">{!! json_encode(['find' => route('ra.phones.sale.find'), 'save' => route('ra.phones.sale.save'), 'page' => route('ra.phones.sale'), 'csrf' => csrf_token(), 'token' => $token, 'branch' => $branch, 'taxes' => (object) $taxes, 'vat' => (object) $vatNumbers->all(), 'max' => $max], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script src="{{ asset('js/ra-phone-sale.js') }}?v={{ @filemtime(public_path('js/ra-phone-sale.js')) }}" defer></script>
@endsection

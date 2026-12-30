@extends('ra.layout')
@section('title', 'Trade-in')
@section('topbar', 'Trade-in')
@section('content')
<div class="pagehead"><div><h1>Trade-in</h1><p class="sub">Take devices in, sell some back in the same visit, and settle the difference.</p></div>@if($more)<div class="actions"><a class="btn soft" href="{{ route('ra.phones.tradeins') }}">Finished trade-ins</a></div>@endif</div>
@include('ra.phones._nav')
<style>
.ti-step{display:flex;gap:10px;align-items:center;margin:0 0 14px}.ti-step i{font-style:normal;font-weight:700;width:28px;height:28px;border-radius:50%;background:var(--brand);color:#fff;display:grid;place-items:center;flex:none}.ti-step h2{margin:0}
.ti-top{display:flex;gap:16px;align-items:center;flex-wrap:wrap;margin-bottom:14px}.ti-tabs{display:inline-flex;border:1px solid #cfdfed;border-radius:10px;overflow:hidden}.ti-tabs button{border:0;background:#fff;color:var(--ink);padding:11px 18px;font-weight:700;cursor:pointer}.ti-tabs button[aria-selected=true]{background:var(--brand);color:#fff}
.ti-bar{position:sticky;bottom:0;z-index:5;background:#fff;border:1px solid var(--stroke);border-radius:14px;padding:14px 20px;display:flex;gap:28px;align-items:center;flex-wrap:wrap;box-shadow:0 -4px 18px rgba(18,44,73,.08)}.ti-bar span{color:var(--muted)}.ti-bar b{display:block;font-size:20px;color:var(--ink)}.ti-bar .btn{margin-left:auto;min-width:150px}
.ti-acc{border-top:1px solid var(--stroke);padding-top:16px;margin-top:18px!important}.ti-id{margin:14px 0 0}.ti-id .sid{max-width:none}.ti-id .sid-card{margin:12px 0}.ti-id .sid-told-in{display:grid}
.ti-bad{background:#fdecec;color:#8d2323;border-radius:10px;padding:10px 12px;margin:12px 0 0;white-space:pre-line}.pt-help{bottom:104px!important}[hidden]{display:none!important}
@media(max-width:900px){.ti-bar{gap:14px;padding:12px}.ti-bar b{font-size:16px}.ti-bar .btn{width:100%;margin:0}}
</style>
<form method="post" action="{{ route('ra.phones.tradein.save') }}" id="t-f">@csrf<input type="hidden" name="request_key" value="{{ $key }}">
<div class="card"><div class="ti-step"><i>1</i><h2>Seller</h2></div>
<div class="pw"><div class="field" style="--w:6"><label for="t-c">Name</label><input id="t-c" name="customer" list="t-cl" required maxlength="160" autocomplete="off" placeholder="New name, or pick one" value="{{ old('customer') }}"><datalist id="t-cl">@foreach($people as $p)<option value="{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }} · #{{ $p->id }}">@endforeach</datalist></div>
<div class="field" style="--w:4" data-new><label for="t-p">Mobile</label><input id="t-p" name="phone" maxlength="60" inputmode="tel" value="{{ old('phone') }}"></div>
<div class="field" style="--w:6" data-new><label for="t-e">Email</label><input id="t-e" name="email" type="email" maxlength="190" value="{{ old('email') }}"></div>
<div class="field" style="--w:8" data-new><label for="t-ad">Address</label><input id="t-ad" name="address" maxlength="500" value="{{ old('address') }}"></div></div>
<div class="pw"><div class="field" style="--w:4"><label for="t-d">Date</label><input id="t-d" type="date" name="received_on" required max="{{ now('Europe/London')->format('Y-m-d') }}" value="{{ old('received_on', now('Europe/London')->format('Y-m-d')) }}"></div>
<div class="field" style="--w:8"><label for="t-r">Note</label><input id="t-r" name="reference" maxlength="100" value="{{ old('reference') }}"></div>
<div style="--w:12;padding-bottom:12px"><a href="{{ route('ra.accounts') }}" target="_blank" rel="noopener">Customer accounts</a> &nbsp; <a href="{{ route('ra.phones.drafts') }}">Draft sales</a></div></div>
@if($branches->count() > 1 || $vat)<div class="pw">@if($branches->count() > 1)<div class="field" style="--w:6"><label for="t-b">Branch</label><select id="t-b" name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int) old('branch_id') === (int) $b->id)>{{ $b->name }}</option>@endforeach</select></div>@endif
@if($vat)<div class="field" style="--w:9"><label for="t-t">VAT when you sell them</label><select id="t-t" name="tax"><option value="margin" @selected(old('tax') !== 'standard')>Margin, bought from a private person</option><option value="standard" @selected(old('tax') === 'standard')>Standard VAT</option></select></div>@endif</div>@endif
@if($branches->count() <= 1)<input type="hidden" id="t-b" name="branch_id" value="{{ $branches->first()?->id }}">@endif</div>

<div class="card"><div class="ti-step"><i>2</i><h2>Items</h2></div>
<div class="ti-top"><div class="ti-tabs" role="tablist"><button type="button" role="tab" id="t-buy" aria-selected="true" aria-controls="t-buyp">You buy</button><button type="button" role="tab" id="t-sell" aria-selected="false" aria-controls="t-sellp">You sell</button></div></div>
<div id="t-buyp" role="tabpanel" aria-labelledby="t-buy">
<div class="pw"><div class="field" style="--w:4"><label for="n-imei">IMEI or serial</label><input id="n-imei" maxlength="120" autocomplete="off" spellcheck="false"></div>
<div class="field" style="--w:3"><label for="n-type">Type</label><select id="n-type">@foreach(['Phone', 'Tablet', 'Laptop', 'Watch', 'Console', 'Other'] as $t)<option>{{ $t }}</option>@endforeach</select></div>
@foreach(['make' => 'Make', 'model' => 'Model', 'grade' => 'Grade', 'capacity' => 'Capacity', 'colour' => 'Colour'] as $k => $n)<div class="field" style="--w:{{ $k === 'model' ? 5 : 3 }}"><label for="n-{{ $k }}">{{ $n }}</label><input id="n-{{ $k }}" list="n-{{ $k }}l" maxlength="120" autocomplete="off"><datalist id="n-{{ $k }}l">@foreach($known[$k] as $v)<option value="{{ $v }}">@endforeach</datalist></div>@endforeach</div>
<div class="pw"><div class="field" style="--w:24"><label for="n-extra">Extra info</label><input id="n-extra" maxlength="200" autocomplete="off"></div></div>
<div class="pw"><div class="field" style="--w:5"><label for="n-purchase">You give, £</label><input id="n-purchase" inputmode="decimal"></div><div class="field" style="--w:5"><label for="n-sale">You will sell it for, £</label><input id="n-sale" inputmode="decimal"></div>
<div class="field" style="--w:5"><label for="n-place">Goes to</label>@php $R = \App\Services\Phones\PhoneRules::shop((int) auth()->user()->ra_shop_id); $R = $R['trade_place'] ?: $R['place']; @endphp<select id="n-place"><option value="in_stock">Stock</option><option value="qc" @selected($R === 'qc')>QC</option><option value="unprocessed" @selected($R === 'unprocessed')>Unprocessed</option>@if($more)<option value="technician">A technician</option>@endif</select></div>@if($more)<div class="field" style="--w:5" id="n-techw" hidden><label for="n-tech">Technician</label><select id="n-tech"><option value="">Choose</option>@foreach($staff as $i => $n)<option value="{{ $i }}">{{ $n }}</option>@endforeach</select></div>@endif<div class="field" style="--w:6"><label for="n-cond">Condition note</label><input id="n-cond" maxlength="90"></div>
<button class="btn" type="button" id="n-add" style="--w:3">Add</button></div>
@if($more)<div class="pw ti-acc"><div class="field" style="--w:9"><label for="i-n">Accessory</label><input id="i-n" list="i-nl" maxlength="180" autocomplete="off" placeholder="Pick one, or type a new name"><datalist id="i-nl">@foreach($things as $t)<option value="{{ $t->name }} · #{{ $t->id }}">@endforeach</datalist></div><div class="field" style="--w:3"><label for="i-q">Quantity</label><input id="i-q" type="number" min="1" max="10000" value="1"></div><div class="field" style="--w:4"><label for="i-p">You give each, £</label><input id="i-p" inputmode="decimal"></div><div class="field" style="--w:5" id="i-sw" hidden><label for="i-s">You will sell it for, £</label><input id="i-s" inputmode="decimal"></div><button class="btn soft" type="button" id="i-add" style="--w:3">Add</button></div>@endif
<div id="t-bad" class="ti-bad" role="alert" hidden></div>
<div class="table-wrap" style="margin-top:16px"><table class="ph-list"><thead><tr><th>#</th><th>Type</th><th>IMEI</th><th>Item</th><th>Grade</th><th>Condition</th><th>Goes to</th><th class="ph-num">Quantity</th><th class="ph-num">You give</th><th class="ph-num">Total</th><th></th></tr></thead><tbody id="t-rows"></tbody></table></div></div>
<div id="t-sellp" role="tabpanel" aria-labelledby="t-sell" hidden>
<div class="pw"><div class="field" style="--w:12"><label for="t-q">IMEI, or ; and a name for accessories</label><input id="t-q" autocomplete="off" spellcheck="false"></div><button class="btn" type="button" id="t-qb" style="--w:3">Add</button></div>
<div id="t-pick" class="ph-row" hidden style="margin-top:10px"></div><div id="t-sbad" class="ti-bad" role="alert" hidden></div>
<div class="table-wrap" style="margin-top:16px"><table class="ph-list"><thead><tr><th>#</th><th>IMEI</th><th>Item</th><th class="ph-num">Quantity</th><th class="ph-num">Price each</th><th class="ph-num">Total</th><th></th></tr></thead><tbody id="t-out"></tbody></table></div>
<p class="tiny">These go to the sale page next, where you take the payment.</p></div></div>

<div class="card"><div class="ti-step"><i>3</i><h2>Declaration and payment</h2></div>
<label class="ph-check" style="display:flex;gap:10px;align-items:center;cursor:pointer"><input type="checkbox" style="margin:0" name="declared" value="1" required @checked(old('declared'))><span>I checked the seller's ID. They told me the devices are theirs to sell.</span></label>
@if($seller || in_array(auth()->user()->ra_role, ['owner', 'manager'], true) && \App\Services\RaSellerIds::on((int) auth()->user()->ra_shop_id))<label class="ph-check" style="display:flex;gap:10px;align-items:center;cursor:pointer;margin-top:10px"><input type="checkbox" style="margin:0" name="id_next" value="1" id="t-id" @checked(old('id_next'))><span>{{ $seller ? 'Keep pictures of their ID and their signature. Take them now, here or with your phone.' : 'Keep pictures of their ID. You take them next, here or with your phone.' }}</span></label>@endif
@if($seller)<div class="ti-id" id="t-idbox" @if(!old('id_next')) hidden @endif>@include('ra.seller-id._style')<div class="sid">@include('ra.seller-id._box', $seller + ['kinds' => ['id' => 'Front of the ID', 'back' => 'Back of the ID', 'person' => 'Photo of the seller']])<p class="sid-sub">Every picture is optional. They are kept for {{ \App\Services\RaSellerIds::period($seller['months']) }}, then deleted.</p></div></div>@endif
<div class="pw" style="margin-top:14px"><div class="field" style="--w:8" data-then><label for="t-n">Money for the seller</label><select id="t-n" name="then"><option value="sale">Take it off a sale to them now</option><option value="pay" @selected(old('then') === 'pay')>Pay them now</option><option value="account" @selected(old('then') === 'account')>Keep it on their account</option></select></div>
<div class="field" style="--w:5" data-pay><label for="t-m">Paid by</label><select id="t-m" name="method">@foreach(\App\Services\Phones\Accounts::METHODS as $k => $n)<option value="{{ $k }}" @selected(old('method', 'cash') === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field" style="--w:7" data-pay><label for="t-bk">Bank account</label><select id="t-bk" name="bank_account_id"><option value="">Not chosen</option>@foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div></div>
<p class="tiny" data-pay>This writes the payment down. It doesn't move any money.</p></div>

<div class="ti-bar"><span>You buy <b id="b-in">£0.00</b></span><span>You sell <b id="b-out">£0.00</b></span><span id="b-word">To settle <b id="b-net">£0.00</b></span><button class="btn" id="t-go">Confirm</button></div>
</form>
<script id="t-set" type="application/json">@json($set)</script>
<script src="{{ asset('js/ra-phone-trade-in.js') }}?v={{ filemtime(public_path('js/ra-phone-trade-in.js')) }}"></script>
@endsection

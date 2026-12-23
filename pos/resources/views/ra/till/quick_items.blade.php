@extends('ra.layout')
@section('title','Quick items')
@section('topbar','Sell')
@section('content')
<style>.qi{display:grid;grid-template-columns:minmax(150px,1.6fr) 110px 110px 130px 90px auto;gap:10px;align-items:center;padding:10px 4px;border-top:1px solid var(--stroke)}.qi-h{font-size:12px;font-weight:700;color:#56697e;border:0}.qi form.f{display:contents}.qi-a{display:flex;gap:6px}@media(max-width:820px){.qi-h{display:none}.qi{grid-template-columns:1fr 1fr}.qi [name=name],.qi-a{grid-column:1/-1}}</style>
<div class="pagehead"><div><div class="eyebrow">Sales</div><h1>Quick items</h1><p class="sub">Buttons for things you sell that are not in stock, such as data transfer or a cleaning fee. Leave the price empty to type it at the till.</p></div><a class="btn soft" href="{{ route('ra.checkout') }}">Back to the till</a></div>
<div class="card"><h2>Add a quick item</h2><form method="POST" action="{{ route('ra.till.quick.save') }}" class="form-grid">@csrf
<div class="field"><label for="q-n">Name</label><input id="q-n" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="Such as: Data transfer"></div>
<div class="field"><label for="q-p">Price (£)</label><input id="q-p" name="price" inputmode="decimal" value="{{ old('price') }}" placeholder="Empty = ask"></div>
<div class="field"><label for="q-c">What it costs you (£)</label><input id="q-c" name="cost" inputmode="decimal" value="{{ old('cost') }}" placeholder="0.00"></div>
<div class="field"><label for="q-v">VAT</label><select id="q-v" name="vat"><option value="2000">20% included</option><option value="0" @selected(old('vat') === '0')>No VAT</option></select></div>
<div class="field"><label>&nbsp;</label><button class="btn">Add item</button></div></form></div>
<div class="card"><h2>Your quick items</h2>
@if($rows->isNotEmpty())<div class="qi qi-h" aria-hidden="true"><span>Name</span><span>Price (£)</span><span>Cost (£)</span><span>VAT</span><span>On the till</span><span></span></div>@endif
@forelse($rows as $q)<div class="qi"><form method="POST" class="f" action="{{ route('ra.till.quick.save', $q->id) }}">@csrf
<input name="name" maxlength="80" required value="{{ $q->name }}" aria-label="Name"><input name="price" inputmode="decimal" value="{{ $q->price_pence === null ? '' : number_format($q->price_pence / 100, 2, '.', '') }}" placeholder="Ask" aria-label="Price of {{ $q->name }}">
<input name="cost" inputmode="decimal" value="{{ number_format($q->cost_pence / 100, 2, '.', '') }}" aria-label="Cost of {{ $q->name }}"><select name="vat" aria-label="VAT on {{ $q->name }}"><option value="2000">20% included</option><option value="0" @selected(!$q->vat_bps)>No VAT</option></select>
<label class="check-row"><input type="checkbox" name="active" value="1" @checked($q->active)> Show</label><div class="qi-a"><button class="btn soft small">Save</button><button class="btn light small" form="qr-{{ $q->id }}" aria-label="Remove {{ $q->name }}">Remove</button></div></form></div>
@empty<p class="empty">No quick items yet.</p>@endforelse
@foreach($rows as $q)<form id="qr-{{ $q->id }}" method="POST" action="{{ route('ra.till.quick.remove', $q->id) }}" onsubmit="return confirm('Remove this quick item? Past receipts keep it.')">@csrf @method('DELETE')</form>@endforeach</div>
@endsection

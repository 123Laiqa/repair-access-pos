@extends('ra.layout')
@section('title','Add stock')
@section('topbar','Add stock')
@section('content')
<style>
.sw-steps{display:flex;gap:6px;list-style:none;padding:0;margin:12px 0 18px;flex-wrap:wrap}
.sw-steps li{padding:6px 12px;border-radius:999px;background:#eef0f4;color:#4b5563;font-size:13px}
.sw-steps li.on{background:#1f6feb;color:#fff}
.sw-steps li.done{background:#dcf5ea;color:#047857}
.sw-card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:18px;max-width:640px}
.sw-card label{display:block;font-weight:600;margin:12px 0 4px}
.sw-card input,.sw-card select,.sw-card textarea{width:100%;max-width:420px}
.sw-list{list-style:none;padding:0;margin:10px 0}
.sw-list li{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid #f0f1f4}
.sw-sum{display:grid;grid-template-columns:140px 1fr;gap:6px 12px;margin:8px 0 14px}
.sw-sum dt{color:#6b7280}.sw-sum dd{margin:0;font-weight:600}
</style>
@php($names = [1 => 'Find product', 2 => 'How many', 3 => 'Check', 4 => 'Saved'])
@php($shown = ($step === 1 && session('message')) ? 4 : $step)
<div class="pagehead"><div><div class="eyebrow">STOCK IN</div><h1>Add stock</h1><p class="sub">Four short steps. Nothing changes until you press Add to stock.</p></div>
<a class="btn light" href="{{ route('ra.inventory') }}">← Inventory</a></div>
<ol class="sw-steps" aria-label="Steps">@foreach($names as $n => $label)<li class="{{ $n === $shown ? 'on' : ($n < $shown ? 'done' : '') }}" @if($n === $shown) aria-current="step" @endif>{{ $n }}. {{ $label }}</li>@endforeach</ol>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if($step === 1)
<div class="sw-card">
  <form method="get" action="{{ route('ra.stock-wizard') }}">
    <label for="sw-q">Which product are you adding?</label>
    <input id="sw-q" data-camera-scan="submit" name="q" value="{{ $q }}" placeholder="Name, SKU or scan a barcode" autofocus>
    <p><button class="btn">Find</button></p>
  </form>
  @if($q !== '')
    @if($results->isEmpty())<p>No product matches “{{ $q }}”. <a href="{{ route('ra.products') }}">Add it as a new product first</a>, then come back here.</p>
    @else<ul class="sw-list">@foreach($results as $p)<li><span>{{ $p->name }} <small class="sub">{{ $p->sku }}{{ $p->serialized ? ' · has IMEI/serial' : '' }}</small></span>
      <a class="btn small" href="{{ route('ra.stock-wizard', ['product' => $p->id]) }}">Choose</a></li>@endforeach</ul>@endif
  @endif
</div>
@elseif($step === 2)
<div class="sw-card">
  <p><strong>{{ $product->name }}</strong> <small class="sub">{{ $product->sku }}</small> · <a href="{{ route('ra.stock-wizard') }}">Choose another</a></p>
  <form method="post" action="{{ route('ra.stock-wizard.check') }}">@csrf
    <input type="hidden" name="product_id" value="{{ $product->id }}">
    <label for="sw-branch">Which branch?</label>
    <select id="sw-branch" name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}" @selected(($in['branch_id'] ?? null) == $b->id)>{{ $b->name }}</option>@endforeach</select>
    @if($product->serialized)
      <label for="sw-serials">Scan or type each IMEI/serial, one per line</label>
      <textarea id="sw-serials" data-camera-scan name="serials" rows="6" required>{{ $in['serials'] ?? '' }}</textarea>
    @else
      <label for="sw-qty">How many?</label>
      <input id="sw-qty" name="quantity" type="number" min="1" max="10000" value="{{ $in['quantity'] ?? 1 }}" required>
    @endif
    <label for="sw-reason">Why are you adding it?</label>
    <select id="sw-reason" name="reason">@foreach($reasons as $k => $label)<option value="{{ $k }}" @selected(($in['reason'] ?? 'purchase') === $k)>{{ $label }}</option>@endforeach</select>
    <details style="margin-top:12px"><summary>Where it is kept (optional)</summary>
      <label for="sw-box">Box</label><input id="sw-box" name="box_number" maxlength="40" value="{{ $in['box_number'] ?? '' }}">
      <label for="sw-row">Row / shelf</label><input id="sw-row" name="row_number" maxlength="40" value="{{ $in['row_number'] ?? '' }}">
    </details>
    <p style="margin-top:16px"><button class="btn">Next: check</button></p>
  </form>
</div>
@elseif($step === 3)
<div class="sw-card">
  <dl class="sw-sum">
    <dt>Product</dt><dd>{{ $v['product']->name }}</dd>
    <dt>Branch</dt><dd>{{ $v['branch']->name }}</dd>
    <dt>Adding</dt><dd>{{ $v['quantity'] }}</dd>
    <dt>Stock after</dt><dd>{{ $now + $v['quantity'] }} <small class="sub">(now {{ $now }})</small></dd>
    <dt>Reason</dt><dd>{{ $reasons[$v['reason']] }}</dd>
    @if($v['serials'])<dt>IMEI/serials</dt><dd>{{ implode(', ', $v['serials']) }}</dd>@endif
    @if($v['box_number'] !== '' || $v['row_number'] !== '')<dt>Kept in</dt><dd>{{ trim('Box '.$v['box_number'].' '.($v['row_number'] !== '' ? 'Row '.$v['row_number'] : '')) }}</dd>@endif
  </dl>
  <form method="post" action="{{ route('ra.stock-wizard.save') }}">@csrf
    @foreach(['product_id' => $v['product']->id, 'branch_id' => $v['branch']->id, 'quantity' => $v['serials'] ? '' : $v['quantity'], 'serials' => implode("\n", $v['serials']),
      'reason' => $v['reason'], 'box_number' => $v['box_number'], 'row_number' => $v['row_number']] as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
    <p><button class="btn">Add to stock</button> <a class="btn light" href="{{ route('ra.stock-wizard', ['product' => $v['product']->id]) }}">Back</a></p>
  </form>
</div>
@endif
@endsection

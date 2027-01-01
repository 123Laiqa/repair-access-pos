@extends('ra.layout')
@section('title','Stock In')
@section('topbar','Stock In')
@section('content')
@include('ra.scan-stock._style')
@php $parts = $wizard ? route('ra.stock-wizard') : route('ra.inventory'); @endphp
<div class="ss" data-scan-stock data-look="{{ route('ra.scan-stock.in.look', [], false) }}" data-models="{{ route('ra.scan-stock.models', [], false) }}">
<div class="pagehead"><div><h1>Stock In</h1></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

@if(!$form)
<div class="card">@include('ra.scan-stock._box', ['to' => route('ra.scan-stock.in'), 'label' => $look || session('message') ? 'Scan the next phone' : 'Scan the phone\'s IMEI', 'auto' => !$imei && !$bad && !session('message') && !$errors->any()])
<p style="margin:12px 0 0"><a class="ss-more" href="{{ $parts }}">Add parts and accessories instead →</a></p></div>
@endif

@if($look && !$form)
@php $u = $look['unit']; @endphp
<div class="card ss-state {{ $look['k'] === 'sold' ? '' : 'no' }}" role="status">
@if($look['k'] === 'sold')
  <h2>Sold before</h2><p>{{ $look['say'] }}</p><p class="sub ss-num">IMEI {{ $imei }}{{ $look['receipt'] ? ' · Receipt '.$look['receipt'] : '' }}</p>
  <p><strong>Why is it back?</strong></p>
  <div class="ss-acts">
  @if($returns)<a class="btn" href="{{ route('ra.returns.index', array_filter(['receipt' => $look['receipt']])) }}">Customer return</a>@endif
  @if($buys)<a class="btn soft" href="{{ route('ra.catalog.index', array_filter(['tab' => 'intakes', 'branch' => $here, 'product' => $u->ra_product_id, 'imei' => $imei, 'imei2' => $second])) }}">Bought back</a>@endif
  @if(!$returns && !$buys)<p>Returns and buying from customers are switched off in Plugins.</p>@endif
  </div>
@else
  <h2>Already in stock</h2><p>{{ $look['say'] }} Nothing was added.</p><p class="sub ss-num">IMEI {{ $u->serial }}{{ $u->second ? ' and '.$u->second : '' }}</p>
  @if($sells)<div class="ss-acts"><a class="btn soft" href="{{ route('ra.scan-stock.out', ['imei' => $imei]) }}">Open it in Stock Out</a></div>@endif
@endif
</div>
@endif

@if($form)
@php $f = $form; $p = $f['product']; @endphp
@if($f['gone'])<div class="notice">You had this phone before. {{ $f['gone'] }} Check the details to put it back in stock.</div>@endif
<form method="post" action="{{ route('ra.scan-stock.save') }}" id="ss-add" class="card">@csrf
  <h2 id="ss-count">{{ count($f['rows']) === 1 ? '1 phone' : count($f['rows']).' phones' }}</h2>
  <ul class="ss-rows" id="ss-rows" data-rows="{{ json_encode($f['rows']) }}">@foreach($f['rows'] as $i => $x)<li><strong class="ss-num">{{ $x['imei'] }}</strong><input type="hidden" name="items[{{ $i }}][imei]" value="{{ $x['imei'] }}"><input type="hidden" name="items[{{ $i }}][second]" value="{{ $x['second'] }}"></li>@endforeach</ul>
  <label for="ss-next">More of the same phone? Keep scanning</label>
  <div class="ss-line"><input id="ss-next" inputmode="numeric" autocomplete="off" maxlength="60" placeholder="Next IMEI" data-camera-scan="imei" aria-describedby="ss-next-say"><button type="button" class="btn soft" id="ss-next-add">Add to list</button></div>
  <p class="sub" id="ss-next-say" role="status" aria-live="polite"></p>

  <input type="hidden" name="product_id" id="ss-product" value="{{ $p['id'] ?? '' }}">
  <div class="ss-chosen" id="ss-chosen" @if(!$p) hidden @endif><strong id="ss-chosen-name">{{ $p['name'] ?? '' }}</strong><p class="sub" id="ss-chosen-more" style="margin:3px 0 0">{{ $p ? implode(' · ', array_filter([$p['storage'], $p['colour'], $p['condition']])) : '' }}</p><button type="button" class="ss-link" id="ss-change">Change the details</button></div>

  <div id="ss-details" @if($p) hidden @endif>
    @if($f['guess']['model'] !== '')<p style="margin:16px 0 0"><strong>This looks like {{ $f['guess']['make'] }} {{ $f['guess']['model'] }}.</strong> Check it, and fill in the rest.</p>
    @elseif(!$f['guess']['had'])<p style="margin:16px 0 0"><strong>We don't know this one yet.</strong> Search for the model, or type the details.</p>@endif
    @if($f['guess']['had'])<div class="ss-pick" id="ss-had" aria-label="Phones like this you had before"><span class="sub">You had these before. Tap one if it is the same.</span>@foreach($f['guess']['had'] as $h)<button type="button" data-pick="{{ json_encode($h) }}"><span>{{ $h['name'] }}</span><span>£{{ number_format($h['price'] / 100, 2) }}</span></button>@endforeach</div>@endif
    <label for="ss-find">Search for the model</label><input id="ss-find" autocomplete="off" maxlength="80" placeholder="For example iPhone 13" aria-controls="ss-found"><div class="ss-pick" id="ss-found" aria-live="polite"></div>
    <div class="ss-two">
      <div><label for="ss-make">Make</label><input id="ss-make" name="make" maxlength="60" autocomplete="off" value="{{ $f['make'] }}"></div>
      <div><label for="ss-model">Model</label><input id="ss-model" name="model" maxlength="100" autocomplete="off" value="{{ $f['model'] }}"></div>
      <div><label for="ss-storage">Storage</label><select id="ss-storage" name="storage"><option value="">Choose</option>@foreach(\App\Http\Controllers\RaScanStockController::STORAGE as $s)<option @selected($f['storage'] === $s)>{{ $s }}</option>@endforeach<option value="none" @selected($f['storage'] === 'none')>No storage size</option></select></div>
      <div><label for="ss-colour">Colour (optional)</label><input id="ss-colour" name="colour" maxlength="60" autocomplete="off" value="{{ $f['colour'] }}"></div>
      <div><label for="ss-condition">Condition</label><select id="ss-condition" name="condition"><option value="">Choose</option>@foreach(array_unique(array_filter([...$f['conditions'], $f['condition']])) as $c)<option @selected($f['condition'] === $c)>{{ $c }}</option>@endforeach</select></div>
    </div>
    <p class="sub">A new phone stays off your website until you put it on.</p>
  </div>

  <label for="ss-price">Price you sell it for (£)</label><input id="ss-price" name="price" inputmode="decimal" autocomplete="off" maxlength="40" required value="{{ $f['price'] !== '' ? $f['price'] : ($p ? number_format($p['price'] / 100, 2, '.', '') : '') }}">
  <p class="sub" id="ss-price-say" @if(!$p) hidden @endif>A new price here changes the price of every phone of this kind{{ ($p['website'] ?? false) ? ', also on your website' : '' }}.</p>

  <fieldset><legend>Where did it come from?</legend>
  @foreach(\App\Services\RaScanStock::FROM as $k => $label)@if($k !== 'customer' || $buys)<label class="ss-radio"><input type="radio" name="from" value="{{ $k }}" required @checked($f['from'] === $k)> {{ $label }}</label>@endif @endforeach
  </fieldset>
  <p class="sub" id="ss-buy-say" hidden>Next you fill in who sold it to you. It goes into stock there.</p>
  <div id="ss-paid-row" class="ss-two">
    <div id="ss-supplier-row" @if($f['suppliers']->isEmpty()) data-none hidden @endif><label for="ss-supplier">Supplier (optional)</label><select id="ss-supplier" name="supplier_id"><option value="">Not chosen</option>@foreach($f['suppliers'] as $s)<option value="{{ $s->id }}" @selected($f['supplier'] === (int) $s->id)>{{ $s->name }}</option>@endforeach</select></div>
    <div><label for="ss-paid">What you paid for each (£, optional)</label><input id="ss-paid" name="paid" inputmode="decimal" autocomplete="off" maxlength="40" value="{{ $f['paid'] }}"></div>
  </div>
  <label for="ss-branch">Branch</label><select id="ss-branch" name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($f['branch'] === (int) $b->id)>{{ $b->name }}</option>@endforeach</select>

  @if($f['counted'])
  <fieldset class="ss-ask" id="ss-counted"><legend>Is this one you already count without an IMEI?</legend>
    @foreach($f['counted'] as $c)<label class="ss-radio"><input type="radio" name="counted" value="{{ $c['id'] }}"> Yes, one of the {{ $c['n'] }} × {{ $c['name'] }}. That count goes down.</label>@endforeach
    <label class="ss-radio"><input type="radio" name="counted" value="no"> No, it is an extra phone</label></fieldset>
  @endif
  <div class="ss-acts"><button class="btn" id="ss-save">Add to stock</button><a class="btn light" href="{{ route('ra.scan-stock.in') }}">Cancel</a></div>
</form>
<p><a class="ss-more" href="{{ $parts }}">Add parts and accessories instead →</a></p>
@endif
</div>
<script src="{{ asset('js/ra-scan-stock.js') }}?v={{ @filemtime(public_path('js/ra-scan-stock.js')) }}" defer></script>
@endsection

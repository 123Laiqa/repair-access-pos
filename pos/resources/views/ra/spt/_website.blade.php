@php $live = $row->live_design ?? null; $waiting = $row && $row->request_ticket; @endphp
<div class="spt-head"><div><h1>Website designs</h1><p>Five designs for sptmanchester.co.uk, each running on SPT's real catalogue on its own test website. Choose what the website sells, and which design customers see.</p></div>
<a class="spt-back" href="{{ route('ra.spt') }}">← Back to dashboard</a></div>

@if($use)
@php $d = $designs[$use]; @endphp
<div class="spt-box" style="padding:20px;margin-bottom:16px;border:2px solid #f97316">
@if($step === 1)
  <h2 style="margin:0 0 8px">Use {{ $d['name'] }} on sptmanchester.co.uk?</h2>
  <div class="spt-note err"><b>This replaces the website your customers see at sptmanchester.co.uk.</b> Everyone who visits the website will see the {{ $d['name'] }} design straight away. SPT's admin, apps, products, prices and orders are not changed. The current website is backed up first, and Undo puts it back.</div>
  <p class="tiny">Check it first on <a href="https://{{ $d['host'] }}/" target="_blank" rel="noopener">{{ $d['host'] }}</a>.</p>
  <a class="spt-btn" href="{{ route('ra.spt.website', ['use' => $use, 'step' => 2]) }}">Continue</a> <a class="spt-btn ghost" href="{{ route('ra.spt.website') }}">Cancel</a>
@else
  <h2 style="margin:0 0 8px">Second confirmation: switch sptmanchester.co.uk to {{ $d['name'] }}</h2>
  @if(!$owner)<div class="spt-note err">Only the shop owner can switch the live website.</div>
  @elseif(!$switchOn)<div class="spt-note">Switching the live website is turned off for now: the designs send customers to the current website to sign in and pay, so they need their own sign-in and checkout first.</div>
  @else
  <form method="POST" action="{{ route('ra.spt.website.step', 'switch') }}">@csrf
    <input type="hidden" name="design" value="{{ $use }}">
    <label style="display:flex;gap:8px;align-items:flex-start;margin:0 0 10px"><input type="checkbox" name="confirm" value="1" style="width:auto;margin-top:3px"> I understand this changes the live website at sptmanchester.co.uk now.</label>
    <label style="display:block;margin:0 0 12px;font-weight:600">Type <code>sptmanchester.co.uk</code> to confirm<input name="type_site" autocomplete="off" style="display:block;margin-top:6px;max-width:320px"></label>
    <button class="spt-btn">Switch the website now</button> <a class="spt-btn ghost" href="{{ route('ra.spt.website') }}">Cancel</a>
  </form>
  @endif
@endif
</div>
@endif

<div class="spt-stats">
<div class="spt-stat"><small>On sptmanchester.co.uk now</small><strong style="font-size:18px">{{ $live && isset($designs[$live]) ? $designs[$live]['name'] : 'Current SPT website' }}</strong></div>
<div class="spt-stat"><small>Waiting</small><strong style="font-size:18px">{{ $waiting ? ($row->request_action === 'undo' ? 'Undo' : 'Switch to '.($designs[$row->request_design]['name'] ?? '')) : '—' }}</strong></div>
<div class="spt-stat"><small>Last switch</small><strong style="font-size:16px">{{ $row && $row->live_at ? \Illuminate\Support\Carbon::parse($row->live_at)->timezone('Europe/London')->format('j M Y, H:i') : '—' }}</strong></div>
</div>

<div class="spt-box" style="padding:20px;margin-bottom:16px">
<h3 style="margin:0 0 6px">What the website sells</h3>
<p class="tiny" style="margin:0 0 12px">Turn a section off to hide it from the menus, home page and search on every design. Changes show within about 2 minutes.</p>
<form method="POST" action="{{ route('ra.spt.website.step', 'sections') }}" style="display:flex;gap:18px;flex-wrap:wrap;align-items:center">@csrf
@foreach($sectionNames as $k => $label)
  <label style="display:flex;gap:8px;align-items:center;font-weight:600"><input type="checkbox" name="on[]" value="{{ $k }}" style="width:auto" @checked($sections[$k] ?? ($k === 'parts'))> {{ $label }}</label>
@endforeach
<button class="spt-btn">Save</button>
</form>
@if(!$sections)<p class="tiny" style="margin:10px 0 0">Not saved yet: the websites show Parts, show Accessories when SPT has any, and hide Phones.</p>@endif
</div>

<div class="spt-box" style="padding:20px;margin-bottom:16px" data-spt-price-access>
<h3 style="margin:0 0 6px">Who can see prices on the website</h3>
<p class="tiny" style="margin:0 0 12px">Applies to every design. Placing an order always needs a signed-in account. Changes show within about 2 minutes.</p>
@php($pa = \App\Services\RaTradeBuyers::websitePriceAccess((int) auth()->user()->ra_shop_id))
<form method="POST" action="{{ route('ra.price-lists.website-prices') }}" style="display:flex;gap:18px;flex-wrap:wrap;align-items:center">@csrf
<input type="hidden" name="back" value="spt-website">
@foreach(\App\Services\RaTradeBuyers::PRICE_ACCESS as $k => $label)
  <label style="display:flex;gap:8px;align-items:center;font-weight:600"><input type="radio" name="website_price_access" value="{{ $k }}" style="width:auto" @checked($pa === $k)> {{ $label }}</label>
@endforeach
<button class="spt-btn">Save</button>
</form>
</div>

<div class="spt-cards">
@foreach($designs as $slug => $d)
<div class="spt-card">
  <h3>{{ $d['name'] }} @if($live === $slug)<span class="spt-badge ok">Live</span>@endif</h3>
  <p>Test website: <a href="https://{{ $d['host'] }}/" target="_blank" rel="noopener">{{ $d['host'] }}</a></p>
  <a class="spt-btn soft" href="{{ route('ra.spt.website', ['use' => $slug]) }}">Use this design</a>
</div>
@endforeach
</div>

@if($owner && $switchOn && $live && $live !== 'original' && !$waiting)
<details class="spt-box" style="padding:16px 20px;margin-top:16px"><summary style="cursor:pointer;font-weight:700">Undo the last switch</summary>
<form method="POST" action="{{ route('ra.spt.website.step', 'undo') }}" style="margin-top:10px">@csrf
  <label style="display:flex;gap:8px;margin:0 0 10px"><input type="checkbox" name="confirm" value="1" style="width:auto"> Put the previous website back on sptmanchester.co.uk now.</label>
  <label style="display:block;margin:0 0 12px;font-weight:600">Type <code>sptmanchester.co.uk</code> to confirm<input name="type_site" autocomplete="off" style="display:block;margin-top:6px;max-width:320px"></label>
  <button class="spt-btn bad">Undo</button>
</form></details>
@endif

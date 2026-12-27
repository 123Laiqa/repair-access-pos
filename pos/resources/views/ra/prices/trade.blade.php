@extends('ra.layout')
@section('title', 'Trade prices')
@section('topbar', 'Trade prices')
@section('content')
@include('ra.prices._style')
@php
    $T = \App\Services\Prices\RaTradePrices::class; $D = $data; $at = route('ra.price-lists.trade');
    $keep = array_filter(['type' => $D['type'], 'brand' => $D['brand'], 'model' => $D['model'], 'q' => $D['q'], 'prices' => $D['app'] ? 'app' : '']);
    $to = fn (array $x) => $at.'?'.http_build_query(array_filter($x + ['tab' => $tab] + $keep));
    $money = fn ($p) => $p === null ? '' : '£'.($p % 100 ? number_format($p / 100, 2) : number_format($p / 100));
    $none = $shops->whereNull('level'); $wait = $none->count(); $sel = array_filter($D['q'] !== '' ? [] : [$D['type'], $D['brand'], $D['model']]);
    $line = $wait.($wait === 1 ? ' shop has' : ' shops have').' no level yet';
    $what = ['parts' => 'Part', 'phones' => 'Phone', 'accessories' => 'Accessory'][$tab];
@endphp
<style>
.pt .pp-tabs a{padding:0 22px}.pt-b{display:flex;gap:12px;align-items:center;justify-content:space-between;background:#f1f7fe;border-bottom:1px solid #dfe9f5;padding:12px 24px;font-weight:650;flex-wrap:wrap;min-height:62px}.pt-w{border:0;border-radius:99px;background:#fdebc0;color:#7a4b00;font-weight:650;min-height:44px;padding:0 20px;font-size:15px}
.pt td.w,.pt thead th.w2{background:#eaf4fe;color:#1162c0}.pt thead th small{display:block;font-weight:500;color:var(--m);font-size:13.5px;margin-top:2px}.pt thead th.w2 small{color:#1162c0}.pt th.c,.pt td.c{text-align:center}.pt .pb input::placeholder{color:#8a99ab;font-weight:550;opacity:1}.pt th.dim{color:#8a99ab;font-weight:500}.pt td.nm{white-space:normal;min-width:150px;font-weight:550}.pt .pb.ok{border-color:#12805a}.pt .pb input[readonly]{cursor:default}
.pt .pt-add{border:0;background:none;color:#1162c0;font-weight:650;font-size:15px;display:inline-flex;gap:12px;align-items:center;min-height:46px;padding:0}.pt-l{display:grid;grid-template-columns:1fr 190px;gap:12px;align-items:center;border-bottom:1px solid #edf2f8;padding:10px 0;font-weight:600}.pp .pt-l select{margin:0!important}
@media(max-width:800px){.pt-b{display:none}.pt .pt-w{display:flex;justify-content:space-between;align-items:center;width:100%;border-radius:15px;min-height:50px;margin-bottom:12px;order:3;text-align:left}.pt.pp .pt-d{display:none}.pt-c{background:#fff;border-radius:20px;box-shadow:0 8px 24px #1e447612;margin-bottom:14px;overflow:hidden}.pt-c h2{font-size:16px;margin:0;padding:10px 16px;background:#f5f8fc;font-weight:500;color:var(--m);display:flex;align-items:center;gap:6px;letter-spacing:0;min-height:52px}.pt-c h2 b{color:var(--d)}.pt-c>div{display:grid;grid-template-columns:1fr 1fr;gap:12px;padding:12px 16px 16px}.pt-c label{font-size:14px;font-weight:600;color:var(--m);min-width:0;overflow-wrap:anywhere}.pt-c label.w{color:#1162c0}.pt-c .pb{width:100%;height:46px;margin-top:5px}.pt .pp-seg{width:100%}.pt-l{grid-template-columns:1fr}}
@media(min-width:801px){.pt .pt-m{display:none}}
</style>
<div class="pp pt" id="pt">
<div class="pp-top"><h1>Trade prices</h1>
<nav class="pp-tabs" aria-label="Trade prices">@foreach($T::TABS as $k => $t)<a href="{{ $at }}?tab={{ $k }}{{ $D['app'] ? '&prices=app' : '' }}" @if($k === $tab) aria-current="page" @endif>{{ $t[1] }}</a>@endforeach</nav>
<div class="pp-end">
@if($drive)<a class="pp-drive {{ $drive }} pp-d" href="{{ route('ra.google-drive') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M7 19a5 5 0 0 1-.6-9.96 6.5 6.5 0 0 1 12.2 1.5A4.3 4.3 0 0 1 17.7 19Z"/></svg>{{ $drive === 'on' ? 'In your Google Drive' : 'Connect Google Drive' }}</a>@endif
<form class="pp-find {{ $D['q'] !== '' ? 'has' : '' }}" method="GET" action="{{ $at }}" role="search"><input type="hidden" name="tab" value="{{ $tab }}">@if($D['app'])<input type="hidden" name="prices" value="app">@endif<svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6"/><path d="m13 13 5 5"/></svg><input type="search" name="q" value="{{ $D['q'] }}" maxlength="80" placeholder="Search" aria-label="Search your trade prices"></form>
</div></div>
<form class="pp-bar" method="GET" action="{{ $at }}" id="ptPick"><input type="hidden" name="tab" value="{{ $tab }}">@if($D['app'])<input type="hidden" name="prices" value="app">@endif
@foreach([['type', 'types', 'All devices', 'Device type'], ['brand', 'brands', 'All brands', 'Brand'], ['model', 'models', 'All models', 'Model']] as [$n, $many, $every, $label])
<select name="{{ $n }}" aria-label="{{ $label }}"><option value="">{{ $every }}</option>@foreach($D[$many] as $k => $v)<option value="{{ $k }}" @selected($D['q'] === '' && $D[$n] === (string) $k)>{{ $v }}</option>@endforeach</select>
@endforeach
@if($D['both'])<div class="pp-end"><nav class="pp-seg" aria-label="Which prices"><a href="{{ $to(['prices' => 'web']) }}" @unless($D['app']) aria-current="true" @endunless>Web prices</a><a href="{{ $to(['prices' => 'app']) }}" @if($D['app']) aria-current="true" @endif>App prices</a></nav></div>@endif
</form>
@if($look)<p class="pp-hint" style="margin-top:0">You can look at these prices here. They are changed in your own app.</p>@endif
@if($wait && !$look)<button type="button" class="pt-w pt-m" data-act="shops"><span>{{ $line }}</span><span aria-hidden="true">›</span></button>@endif
@php
    $box = function ($r, $c) use ($money, $look) {
        [$own, $now] = $r['cells'][$c['k']]; $name = e(trim($c['n'].' price, '.$r['model'].', '.$r['part'], ', '));
        return '<span class="pb"><input class="p" inputmode="decimal" autocomplete="off" maxlength="14" data-c="'.$c['k'].'" value="'.$money($own).'" placeholder="'.($now ? $money($now) : 'No price').'" aria-label="'.$name.'"'.($look ? ' readonly' : '').'></span>';
    };
    $pen = fn ($r) => $look ? '' : '<button type="button" class="pp-pen" data-act="name" aria-label="Change the name '.e($r['part']).'"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 13.5 3 10.7 10.8 3l2.2 2.2L5.3 13Z"/></svg></button>';
    $last = null;
@endphp
<div class="pp-card pt-d">
<div class="pt-b"><span>Each shop sees only the prices of its own level.</span>@if($wait)@if($look)<span class="pt-w" style="display:inline-flex;align-items:center">{{ $line }}</span>@else<button type="button" class="pt-w" data-act="shops">{{ $line }} ›</button>@endif @endif</div>
@if($D['rows'])<div class="pp-roll"><table class="pp-t"><thead><tr><th scope="col">Model</th><th scope="col">{{ $what }}</th>@foreach($D['columns'] as $c)<th scope="col" class="c {{ $c['web'] ? 'w2' : '' }}">{{ $c['n'] }}<small>{{ $c['by'] }}</small></th>@endforeach</tr></thead><tbody>
@foreach($D['rows'] as $r)
@php $same = $last === $r['model']; $last = $r['model']; @endphp
<tr data-p="{{ $r['id'] }}" data-n="{{ $r['part'] }}"><th scope="row" class="{{ $same || $r['model'] === '' ? 'dim' : '' }}">@if($same || $r['model'] === ''){{ $r['model'] ?: 'Any model' }}@else<a href="{{ $to(['model' => mb_strtolower($r['model']), 'type' => '', 'brand' => '', 'q' => '', 'page' => '']) }}">{{ $r['model'] }} ›</a>@endif</th><td class="nm">{{ $r['part'] }} {!! $pen($r) !!}</td>@foreach($D['columns'] as $c)<td class="c {{ $c['web'] ? 'w' : '' }}">{!! $box($r, $c) !!}</td>@endforeach</tr>
@endforeach
</tbody></table></div>@else<p class="pp-none" style="padding:30px 24px;margin:0">{{ $D['q'] !== '' ? 'Nothing found for “'.$D['q'].'”.' : 'Nothing here yet.' }}</p>@endif
@unless($look)<div class="pp-foot">@if($tab === 'phones')<a href="{{ route('ra.inventory') }}">Add phones on your Stock page</a>@else<button type="button" class="pt-add" data-act="part"><span class="pp-plus" aria-hidden="true">+</span>{{ $tab === 'parts' ? 'Add a part' : 'Add an accessory' }}</button>@endif<button type="button" class="pt-add" data-act="level"><span class="pp-plus" aria-hidden="true">+</span>Add a price level</button><span class="r">Prices save as you type and show to those shops straight away.</span></div>@endunless
</div>
<div class="pt-m">
@forelse($D['rows'] as $r)<section class="pt-c" data-p="{{ $r['id'] }}" data-n="{{ $r['part'] }}"><h2><span>{{ $r['model'] ?: 'Any model' }} <b>{{ $r['part'] }}</b></span>{!! $pen($r) !!}</h2><div>@foreach($D['columns'] as $c)<label class="{{ $c['web'] ? 'w' : '' }}">{{ $c['n'] }}{!! $box($r, $c) !!}</label>@endforeach</div></section>@empty<p class="pp-none">{{ $D['q'] !== '' ? 'Nothing found for “'.$D['q'].'”.' : 'Nothing here yet.' }}</p>@endforelse
@unless($look)@if($tab !== 'phones')<button type="button" class="pt-add" data-act="part"><span class="pp-plus" aria-hidden="true">+</span>{{ $tab === 'parts' ? 'Add a part' : 'Add an accessory' }}</button><br>@endif<button type="button" class="pt-add" data-act="level"><span class="pp-plus" aria-hidden="true">+</span>Add a price level</button>@endunless
</div>
@if($D['pages'] > 1)<nav class="pp-pages" aria-label="Pages">@if($D['page'] > 1)<a href="{{ $to(['page' => $D['page'] - 1]) }}">‹ Back</a>@endif<span>Page {{ $D['page'] }} of {{ $D['pages'] }}</span>@if($D['page'] < $D['pages'])<a href="{{ $to(['page' => $D['page'] + 1]) }}">Next ›</a>@endif</nav>@endif
<div class="pp-say" id="ptSay" role="alert"></div>
<dialog id="ptDlg" aria-label="Trade prices"></dialog>
@unless($look)
<template id="ptPart"><h2>{{ $tab === 'accessories' ? 'Add an accessory' : 'Add a part' }}</h2><form data-to="add"><input type="hidden" name="tab" value="{{ $tab }}"><label>Model<select name="model">@if($tab === 'accessories')<option value="0">Any model</option>@endif @foreach($models as $m)<option value="{{ $m->id }}" @selected(mb_strtolower($m->model) === $D['model'])>{{ $m->model }}</option>@endforeach</select></label><label>Name<input class="in" name="part" maxlength="60" required placeholder="{{ $tab === 'accessories' ? 'Clear case' : 'Soft OLED' }}"></label><label>Your normal price<input class="in" name="price" inputmode="decimal" maxlength="14" required placeholder="£"></label><p class="pp-none">It stays off your website until you put it there.</p><button class="pp-go">Add</button></form></template>
<template id="ptLevel"><h2>Add a price level</h2><form data-to="level"><input type="hidden" name="app" value="{{ $D['app'] ? 1 : 0 }}"><label>Name<input class="in" name="name" maxlength="80" required></label><p class="pp-none">It starts from your {{ $D['app'] ? 'app' : 'trade' }} prices. Then type its own.</p><button class="pp-go">Add</button></form></template>
<template id="ptShops"><h2>Pick a level for each shop</h2>@if($lists->isEmpty())<p class="pp-none">Add a price level first.</p>@else<p class="pp-none">Until you pick one, a shop pays your trade price, or your normal price if there is none.</p>@foreach($none as $s)<div class="pt-l"><span>{{ $s->name }}</span><select data-shop="{{ $s->id }}" aria-label="Level for {{ $s->name }}"><option value="">Pick a level</option>@foreach($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>@endforeach @endif</template>
@endunless
</div>
<script type="application/json" id="ptData">{!! json_encode(['csrf' => csrf_token(), 'base' => $at], JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
<script src="{{ asset('js/ra-trade-prices.js') }}?v={{ @filemtime(public_path('js/ra-trade-prices.js')) }}" defer></script>
@endsection

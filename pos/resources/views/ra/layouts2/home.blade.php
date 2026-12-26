{{-- Second edition of the POS layouts: the first page, built from the blocks the shop's layout names, in its order. --}}
@php
    $P = \App\Services\RaLayoutPages::class; $lk = \App\Support\RaLayoutLook::class; $me = auth()->user();
    $raItems = array_values(array_filter(\App\Services\RaMenuPrefs::apply($me, \App\Services\RaStarterMenus::topItems($me)), fn ($i) => $i['key'] !== 'overview'));
    $raFirst = ['checkout', 'repairs', 'page-book', 'stock', 'page-customers', 'page-invoices', 'page-returns', 'page-purchase', 'page-reports'];
    $rows = $P::home($me, $raTwo['home']); $money = fn ($p) => '£'.number_format($p / 100, 2);
    $titles = ['jobs' => 'Open repairs', 'attention' => 'Needs you today', 'sales' => 'Latest sales', 'unpaid' => 'Still to be paid', 'low' => 'Low stock', 'diary' => 'Repairs due this week', 'chart' => 'Takings, last 7 days', 'team' => 'Who has what'];
@endphp
<style>
.l2-late{color:#b3261e!important}.l2h h1{margin:0 0 16px;font-size:24px}.l2h-row{display:grid;gap:16px;margin:0 0 16px;align-items:start}@media(min-width:901px){.l2h-row{grid-template-columns:repeat(var(--n),minmax(0,1fr))}}
.l2h-box{background:#fff;border:1px solid var(--l-line);border-radius:var(--l-r);min-width:0;overflow:hidden}.l2h-box>h2{font-size:16px;margin:0;padding:13px 16px;border-bottom:1px solid var(--l-line)}.l2h-box p{margin:0;padding:16px;color:var(--muted)}
.l2h-line{display:flex;justify-content:space-between;gap:12px;padding:11px 16px;border-top:1px solid var(--l-line);color:var(--ink)!important}.l2h-box>h2+.l2h-line{border-top:0}a.l2h-line:hover{background:var(--l-soft)}.l2h-line>span:first-child{min-width:0;overflow-wrap:anywhere}.l2h-line b{color:var(--dark)}.l2h-line small{display:block;color:var(--muted);font-size:13px}.l2h-line>:last-child{text-align:right;white-space:nowrap}
.l2h-btns{display:grid;gap:12px;grid-template-columns:repeat(var(--k),minmax(0,1fr))}.l2h-btns a{display:flex;flex-direction:column;justify-content:center;align-items:center;gap:10px;min-height:128px;padding:14px;background:#fff;border:1px solid var(--l-line);border-radius:var(--l-r);color:var(--dark);font-weight:700;font-size:16px;text-align:center}.l2h-btns a:hover{border-color:var(--l-link);background:var(--l-soft)}.l2h-btns svg{width:34px;height:34px;color:var(--l-link)}
.l2h-btns.big a{min-height:170px;font-size:19px}.l2h-btns a.main{background:var(--l-accent);border-color:var(--l-accent);color:var(--l-accent-ink)}.l2h-btns a.main svg{color:inherit}.l2h-set h2{font-size:15px;margin:4px 0 10px}.l2h-set+.l2h-set{margin-top:18px}
.l2h-figs{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(148px,1fr))}.l2h-figs a{background:#fff;border:1px solid var(--l-line);border-radius:var(--l-r);padding:15px 16px;color:var(--muted);font-weight:600}.l2h-figs a:hover{border-color:var(--l-link)}.l2h-figs b{display:block;font-size:28px;line-height:1.15;color:var(--dark);font-variant-numeric:tabular-nums}
.l2h-find{display:flex;gap:10px;background:#fff;border:1px solid var(--l-line);border-radius:var(--l-r);padding:16px}.l2h-find input{font-size:18px;min-height:52px}.l2h-find .btn{min-width:110px}
.l2h-week{display:flex;gap:10px;align-items:flex-end;height:190px;padding:16px}.l2h-week div{flex:1;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:6px;height:100%;font-size:12.5px;color:var(--muted);min-width:0}.l2h-week i{width:100%;max-width:46px;background:var(--l-link);border-radius:4px 4px 0 0;min-height:2px}
.l2h-days{display:grid;grid-template-columns:repeat(7,minmax(120px,1fr));overflow-x:auto}.l2h-days section{border-left:1px solid var(--l-line);padding:10px;min-height:170px}.l2h-days section:first-child{border:0;background:var(--l-soft)}.l2h-days h3{margin:0 0 8px;font-size:14px}.l2h-days a{display:block;background:#fff;border:1px solid var(--l-line);border-radius:var(--l-r);padding:8px;margin:0 0 7px;color:var(--ink);font-size:13px;overflow-wrap:anywhere}.l2h-days a b{display:block;color:var(--dark)}
@media(min-width:901px){.l2h-row:not([style='--n:1']) .l2h-days{grid-template-columns:minmax(0,1fr)}.l2h-row:not([style='--n:1']) .l2h-days section{border-left:0;border-top:1px solid var(--l-line);min-height:0}.l2h-row:not([style='--n:1']) .l2h-days a{display:flex;flex-wrap:wrap;gap:2px 10px}}
@media(max-width:900px){.l2h-btns{grid-template-columns:repeat(3,minmax(0,1fr))}}@media(max-width:560px){.l2h-btns{grid-template-columns:repeat(2,minmax(0,1fr))}.l2h-btns a,.l2h-btns.big a{min-height:104px;font-size:15px}.l2h-days{grid-template-columns:minmax(0,1fr)}.l2h-days section{border:0;border-top:1px solid var(--l-line);min-height:0}.l2h-figs{grid-template-columns:repeat(2,minmax(0,1fr))}.l2h-find{flex-direction:column}}
</style>
<div class="l2h"><h1 class="{{ $raTwo['bar'] === 'home' || $raTwo['home'][0] === ['fixing'] ? 'sr-only' : '' }}">{{ $shop->name }}</h1>
@php $raTabs = in_array($me->ra_role, ['owner','manager'], true) && \App\Services\Reports\RaShopDashboard::enabled((int) $me->ra_shop_id); $raFirstBox = $raTwo['home'][0] === ['fixing']; @endphp
@if($raTabs && !$raFirstBox)@include('ra.dashboard._tabs')@endif
@foreach($rows as $row)
<div class="l2h-row" style="--n:{{ count($row) }}">
@foreach($row as $b)
@if($b['name'] === 'buttons')
@php $list = $raTwo['bar'] === 'home' || $b['n'] > 12 ? $raItems : array_slice(array_values(array_filter($raItems, fn ($i) => in_array($i['key'], $raFirst, true))), 0, $b['n'] ?: 6); $n = count($list); $k = count($row) > 1 ? 2 : ($n <= 6 ? ($n === 6 ? 3 : max(1, $n)) : ($n <= 8 ? 4 : ($n <= 12 ? 5 : 6))); @endphp
<nav class="l2h-btns {{ $n <= 5 && count($row) === 1 ? 'big' : '' }}" style="--k:{{ $k }}" aria-label="Open a page">@foreach($list as $i => $x)<a href="{{ $x['href'] }}" class="{{ $i === 0 && $n <= 6 ? 'main' : '' }}">{!! $lk::icon($x['key']) !!}{{ $x['label'] }}</a>@endforeach</nav>
@elseif($b['name'] === 'fixing') @include('ra.layouts2._fixing', ['names' => $b['data']])
@elseif($b['name'] === 'lanes') @include('ra.layouts2._lanes', ['lanes' => $b['data']])
@elseif($b['name'] === 'groups')
<div>@foreach(['Every day' => fn ($i) => in_array($i['key'], $raFirst, true), 'Running the shop' => fn ($i) => !in_array($i['key'], $raFirst, true)] as $title => $in)@php $list = array_filter($raItems, $in); @endphp
@if($list)<section class="l2h-set"><h2>{{ $title }}</h2><nav class="l2h-btns" style="--k:7" aria-label="{{ $title }}">@foreach($list as $x)<a href="{{ $x['href'] }}">{!! $lk::icon($x['key']) !!}{{ $x['label'] }}</a>@endforeach</nav></section>@endif @endforeach</div>
@elseif($b['name'] === 'find')
<form class="l2h-find" action="{{ route('ra.lookup') }}" role="search" id="l2h-find"><label class="sr-only" for="l2h-q">Search customers, repairs, receipts and products</label><input id="l2h-q" type="search" maxlength="120" placeholder="Name, job number, IMEI, SKU or product"><button class="btn">Search</button></form>
@elseif($b['name'] === 'counts')
<nav class="l2h-figs" aria-label="Today in numbers">@foreach($b['data'] as [$name, $value, $href, $late])<a href="{{ $href }}"><b @class(['l2-late' => $late])>{{ $value }}</b>{{ $name }}</a>@endforeach</nav>
@else
<section class="l2h-box"><h2>{{ $titles[$b['name']] }}</h2>
@if(in_array($b['name'], ['jobs', 'attention'], true))
@forelse($b['data'] as $r)@php [$due, $late] = $P::due($r); @endphp<a class="l2h-line" href="{{ $P::link($r) }}"><span><b>{{ $r->device_brand }} {{ $r->device_model }}</b> · {{ \Illuminate\Support\Str::limit($r->fault, 40) }}<small>{{ $r->customer_name }} · #{{ $r->id }}</small></span><span>{{ $P::stageName($r->status) }}<small @class(['l2-late' => $late])>{{ $due }}</small></span></a>
@empty<p>{{ $b['name'] === 'jobs' ? 'No open repairs.' : 'Nothing is late or waiting for you.' }}</p>@endforelse
@elseif(in_array($b['name'], ['sales', 'unpaid'], true))
@forelse($b['data'] as $s)<a class="l2h-line" href="{{ route('ra.sales.show', $s->id) }}"><span><b>{{ $s->customer_name ?: 'Counter sale' }}</b><small>#RA-{{ str_pad($s->id, 6, '0', STR_PAD_LEFT) }} · {{ \Carbon\Carbon::parse($s->created_at)->format('j M, H:i') }}</small></span><b>{{ $money($b['name'] === 'unpaid' ? $s->total_pence - $s->paid_pence : $s->total_pence) }}</b></a>
@empty<p>{{ $b['name'] === 'sales' ? 'No sales yet.' : 'Every sale is paid.' }}</p>@endforelse
@elseif($b['name'] === 'low')
@forelse($b['data'] as $s)<a class="l2h-line" href="{{ route('ra.inventory') }}"><span><b>{{ $s->name }}</b><small>{{ $s->branch_name }}</small></span><b @class(['l2-late' => $s->quantity < 1])>{{ $s->quantity }} left</b></a>@empty<p>Nothing is running low.</p>@endforelse
@elseif($b['name'] === 'team')
@forelse($b['data'] as $t)<div class="l2h-line"><span><b>{{ $t['name'] }}</b></span><span>{{ $t['open'] }} open · {{ $t['ready'] }} ready @if($t['late'])· <b class="l2-late">{{ $t['late'] }} late</b>@endif</span></div>@empty<p>No open repairs.</p>@endforelse
@elseif($b['name'] === 'chart')
@php $top = max(1, max(array_column($b['data'], 1))); @endphp<div class="l2h-week" role="img" aria-label="{{ implode(', ', array_map(fn ($d) => $d[0].' '.$money($d[1]), $b['data'])) }}">@foreach($b['data'] as [$d, $v])<div>{{ $v ? '£'.number_format($v / 100) : '' }}<i style="height:{{ round($v / $top * 72) }}%"></i>{{ $d }}</div>@endforeach</div>
@elseif($b['name'] === 'diary')
<div class="l2h-days">@foreach($b['data'] as [$d, $jobs])<section><h3>{{ $d }}</h3>@forelse($jobs as $r)@php [$due, $late] = $P::due($r); @endphp<a href="{{ $P::link($r) }}"><b>{{ $r->device_brand }} {{ $r->device_model }}</b>{{ $r->customer_name }} @if($late)<span class="l2-late">{{ $due }}</span>@endif</a>@empty<span class="tiny">Nothing due</span>@endforelse</section>@endforeach</div>
@endif
</section>
@endif
@endforeach
</div>
@endforeach
@if($raTabs && $raFirstBox)@include('ra.dashboard._tabs')@endif
</div>
<script>document.getElementById('l2h-find')?.addEventListener('submit',e=>{const q=document.getElementById('ra-lookup-q');if(!q)return;e.preventDefault();q.value=document.getElementById('l2h-q').value;q.form.requestSubmit();scrollTo({top:0});});</script>

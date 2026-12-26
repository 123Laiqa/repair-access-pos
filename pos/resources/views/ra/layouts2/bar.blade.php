{{-- Second edition of the POS layouts: the menu bar. Every page is still in the full menu (More or Menu). --}}
@php
    $lk = \App\Support\RaLayoutLook::class; $me = auth()->user();
    $lbAll = \App\Services\RaMenuPrefs::apply($me, \App\Services\RaStarterMenus::topItems($me));
    $lbShow = $raPlaces['bar'] === 'drawer' || $raPlaces['bar'] === 'home' ? [] : array_slice($lbAll, 0, $raPlaces['show']);
    $lbNow = '/'.ltrim(request()->path(), '/'); $lbOn = null;
    foreach ($lbShow as $i => $x) if ($lbNow === $x['path'] || ($x['path'] !== '/pos' && str_starts_with($lbNow, $x['path'].'/') && ($lbOn === null || strlen($x['path']) > strlen($lbShow[$lbOn]['path'])))) $lbOn = $i;
    $lbName = fn ($x) => ['stock' => 'Stock', 'page-invoices' => 'Sales', 'page-purchase' => 'Orders', 'page-board' => 'Board', 'page-book' => 'Book repair', 'overview' => 'Home'][$x['key']] ?? $x['label'];
    // Repair counter and Work list: the first page is where a repair is booked, and the last button is every page.
    $lbNew = in_array($raPlaces['key'], config('ra_layouts2.gated'), true); $lbBooks = $lbNew && $raPlaces['key'] === 'front-desk' && (\App\Support\RaShopFeatures::states((int) $me->ra_shop_id)['retail-repairs']['enabled'] ?? false);
    if ($lbBooks && request()->routeIs('ra.fast_repair')) $lbOn = array_search('overview', array_column($lbShow, 'key'), true);
    $lbIcon = fn ($x) => $lbNew ? ($lbBooks && $x['key'] === 'overview' ? 'repairs' : ($lbBooks && $x['key'] === 'repairs' ? 'page-invoices' : $x['key'])) : $x['key'];
@endphp
@if($lbShow)
<nav class="l2-bar" aria-label="Main menu">
@if(in_array($raPlaces['bar'], ['side', 'right'], true))<div class="l2-slot" id="l2-branch"></div>@endif
@if($lbNew && $raPlaces['bar'] === 'side')<a class="l2-brand" href="{{ route('ra.pos') }}"><b aria-hidden="true">{{ mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim((string) $raShopName = \Illuminate\Support\Facades\DB::table('ra_shops')->where('id', $me->ra_shop_id)->value('name'))), 0, 2)))) }}</b><span>{{ $raShopName }}</span></a>@endif
<div class="l2-links">@foreach($lbShow as $i => $x)<a href="{{ $x['href'] }}" @if($i === $lbOn) aria-current="page" @endif title="{{ $lbBooks && $x['key'] === 'overview' ? 'Book a repair' : $x['label'] }}">{!! $lk::icon($lbIcon($x)) !!}<span>@if($lbBooks && $x['key'] === 'overview')<span class="w">Book a repair</span><span class="s">Book</span>@else{{ $lbName($x) }}@endif</span></a>@endforeach
<button type="button" data-l2-menu>@if($lbNew){!! $lk::icon('pages') !!}<span><span class="w">All pages</span><span class="s">More</span></span>@else{!! $lk::icon('more') !!}<span>More</span>@endif</button></div>
@if($lbNew)<button type="button" class="ev-call" data-ev-call hidden>{!! $lk::icon('call') !!}<span>Call Eva</span></button>@endif
</nav>
@endif

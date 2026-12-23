{{-- Second edition of the POS layouts: the menu bar. Every page is still in the full menu (More or Menu). --}}
@php
    $lk = \App\Support\RaLayoutLook::class; $me = auth()->user();
    $lbAll = \App\Services\RaMenuPrefs::apply($me, \App\Services\RaStarterMenus::topItems($me));
    $lbShow = $raPlaces['bar'] === 'drawer' || $raPlaces['bar'] === 'home' ? [] : array_slice($lbAll, 0, $raPlaces['show']);
    $lbNow = '/'.ltrim(request()->path(), '/'); $lbOn = null;
    foreach ($lbShow as $i => $x) if ($lbNow === $x['path'] || ($x['path'] !== '/pos' && str_starts_with($lbNow, $x['path'].'/') && ($lbOn === null || strlen($x['path']) > strlen($lbShow[$lbOn]['path'])))) $lbOn = $i;
    $lbName = fn ($x) => ['stock' => 'Stock', 'page-invoices' => 'Sales', 'page-purchase' => 'Orders', 'page-board' => 'Board', 'page-book' => 'Book repair', 'overview' => 'Home'][$x['key']] ?? $x['label'];
@endphp
@if($lbShow)
<nav class="l2-bar" aria-label="Main menu">
@if(in_array($raPlaces['bar'], ['side', 'right'], true))<div class="l2-slot" id="l2-branch"></div>@endif
<div class="l2-links">@foreach($lbShow as $i => $x)<a href="{{ $x['href'] }}" @if($i === $lbOn) aria-current="page" @endif title="{{ $x['label'] }}">{!! $lk::icon($x['key']) !!}<span>{{ $lbName($x) }}</span></a>@endforeach
<button type="button" data-l2-menu>{!! $lk::icon('more') !!}<span>More</span></button></div>
</nav>
@endif

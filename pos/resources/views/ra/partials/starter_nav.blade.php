{{-- Starter menu for new shops (17 Dec brief, item 3). Short and flat; every other page opens from Settings. --}}
<div class="nav-label">Workspace</div>
@foreach(\App\Services\RaStarterMenus::topItems(auth()->user()) as $i)
@php
    $on = $i['active'] === 'ra.starter.section' ? request()->routeIs('ra.starter.section') && request()->route('section') === $i['key'] : request()->routeIs($i['active']);
    // A page inside a section (e.g. Marketing Studio under Marketing) keeps that section highlighted, not Overview.
    $inside = !$on && $i['active'] === 'ra.starter.section' && isset(\App\Services\RaStarterMenus::SECTIONS[$i['key']])
        && \App\Services\RaStarterMenus::under('/'.ltrim(request()->path(), '/'), \App\Services\RaStarterMenus::SECTIONS[$i['key']]['paths']);
    $on = $on || $inside;
@endphp
<a href="{{ $i['href'] }}" class="nav-link {{ $on ? 'active' : '' }}" @if($on) aria-current="page" data-ra-section-active="1" @endif><span class="nav-icon" aria-hidden="true">{{ $i['icon'] }}</span> {{ $i['label'] }}</a>
@endforeach

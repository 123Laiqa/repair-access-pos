{{-- Starter menu for new shops (17 Dec brief, item 3). Short and flat; every other page opens from Settings. --}}
<div class="nav-label">Workspace</div>
@foreach(\App\Services\RaStarterMenus::topItems(auth()->user()) as $i)
@php $on = $i['active'] === 'ra.starter.section' ? request()->routeIs('ra.starter.section') && request()->route('section') === $i['key'] : request()->routeIs($i['active']); @endphp
<a href="{{ $i['href'] }}" class="nav-link {{ $on ? 'active' : '' }}" @if($on) aria-current="page" @endif><span class="nav-icon" aria-hidden="true">{{ $i['icon'] }}</span> {{ $i['label'] }}</a>
@endforeach

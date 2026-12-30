@php($badge = \App\Services\PhoneScreens::badge($u))
<nav class="p-nav" aria-label="Phone menu">
@foreach(\App\Services\PhoneScreens::nav($u) as [$name, $url, $icon, $on])
<a href="{{ $url }}" @class(['on' => $on, 'give' => $icon === 'plus']) @if($on) aria-current="page" @endif><span>@include('phone._icon', ['i' => $icon, 'w' => $icon === 'plus' ? 24 : 23, 'sw' => $icon === 'plus' ? 2.6 : ($on ? 2.3 : 1.9)])@if($name === 'Tasks' && $badge)<em>{{ $badge > 99 ? '99+' : $badge }}</em>@endif</span>{{ $name }}</a>
@endforeach
</nav>

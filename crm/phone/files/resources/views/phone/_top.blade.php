@php([$barTitle, $barBack] = \App\Services\PhoneScreens::bar())
@if(request()->routeIs('dashboard'))
<header class="p-bar"><span class="p-logo">S</span><span class="p-who"><b>Soft Access CRM</b><i>{{ \App\Services\PhoneScreens::first($u) }}</i></span>
<a href="{{ route('work.index') }}" aria-label="Your tasks">@include('phone._icon', ['i' => 'bell', 'w' => 22])</a></header>
@else
<header class="p-bar">@if($back = trim($__env->yieldContent('back')) ?: $barBack)<a class="p-back" href="{{ $back }}" aria-label="Back">@include('phone._icon', ['i' => 'back', 'w' => 22, 'sw' => 2.3])</a>@endif<b class="p-title">@hasSection('bar')@yield('bar')@else{{ $barTitle ?? trim($__env->yieldContent('title', 'Office')) }}@endif</b></header>
@endif

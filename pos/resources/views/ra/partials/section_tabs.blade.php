{{-- Owner, 19 Dec call: inside a starter section (e.g. Stock > Products) there was no way back or across to Inventory
     without clicking Stock again. Every page of a section now shows a back link and that section's pages as tabs. --}}
@php
    $raPath = '/'.ltrim(request()->path(), '/');
    $raSec = null;
    foreach (\App\Services\RaStarterMenus::SECTIONS as $k => $s) if ($s['paths'] && \App\Services\RaStarterMenus::under($raPath, $s['paths'])) { $raSec = $k; break; }
    $raTabs = $raSec ? \App\Services\RaStarterMenus::section(auth()->user(), $raSec) : [];
@endphp
@if($raSec && count($raTabs) > 1)
<style>
.ra-sec{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin:-6px 0 16px;padding:0 0 10px;border-bottom:1px solid var(--stroke)}
.ra-sec a{padding:6px 12px;border-radius:999px;border:1px solid var(--stroke);background:#fff;color:#33516f;font-size:12.5px;font-weight:700;text-decoration:none}
.ra-sec a.on{background:var(--brand);border-color:var(--brand);color:#fff}
.ra-sec a.back{border:0;background:none;padding:6px 4px;color:var(--brand)}
</style>
<nav class="ra-sec" aria-label="{{ \App\Services\RaStarterMenus::SECTIONS[$raSec]['title'] }} pages">
<a class="back" href="{{ route('ra.starter.section', ['section' => $raSec]) }}">← {{ \App\Services\RaStarterMenus::SECTIONS[$raSec]['title'] }}</a>
@foreach($raTabs as $t)
@php $raOn = $raPath === $t['path'] || (str_starts_with($raPath, $t['path'].'/') && !collect($raTabs)->contains(fn ($o) => $o['path'] !== $t['path'] && strlen($o['path']) > strlen($t['path']) && \App\Services\RaStarterMenus::under($raPath, [$o['path']]))); @endphp
<a href="{{ $t['href'] }}" class="{{ $raOn ? 'on' : '' }}" @if($raOn) aria-current="page" @endif>{{ $t['text'] }}</a>
@endforeach
</nav>
@endif

{{-- Owner, 19 Dec call: every sub-page gets a back link to the page above it (Bulk edit -> Products, a catalogue page ->
     Catalogue management -> Stock, a settings page -> Settings). Pages of Stock, Trade Orders, Marketing and Catalogue
     management also show that section's pages as tabs. --}}
@php
    $raUser = auth()->user();
    $raPath = '/'.ltrim(request()->path(), '/');
    $raSec = null;
    foreach (\App\Services\RaStarterMenus::SECTIONS as $k => $s) if ($s['paths'] && \App\Services\RaStarterMenus::under($raPath, \App\Services\RaStarterMenus::paths($k))) { $raSec = $k; break; }
    $raTabs = $raSec ? \App\Services\RaStarterMenus::section($raUser, $raSec) : [];
    // Simpler screens: Trade has over twenty pages, so its tabs are the everyday three and the page you are on. The rest are on the Trade page.
    if ($raSec === 'trade' && \App\Support\RaSimpler::on()) $raTabs = array_values(array_filter($raTabs, fn ($t) => in_array($t['path'], ['/pos/wholesale/marketplace', '/pos/trade/providers', '/pos/trade/jobs'], true) || \App\Services\RaStarterMenus::under($raPath, [$t['path']])));
    $raBack = null;
    // Simpler screens: a page inside a menu item (Book repair is inside Repairs) goes back to that item, not to Plugins.
    $raTop = \App\Support\RaSimpler::on() && !$raSec ? collect(\App\Services\RaStarterMenus::topItems($raUser, false))->first(fn ($i) => $i['path'] !== '/pos' && $i['path'] !== $raPath && \App\Services\RaStarterMenus::under($raPath, [$i['path']])) : null;
    if ($raTop) {
        $raBack = ['text' => $raTop['label'], 'href' => $raTop['href']];
    } elseif (\App\Support\RaSimpler::on() && \App\Services\RaStarterMenus::under($raPath, ['/pos/customers', '/pos/returns', '/pos/sales', '/pos/invoices', '/pos/payments', '/pos/help']) && !in_array($raPath, ['/pos'], true)) {
        $raBack = ['text' => 'Overview', 'href' => route('ra.pos')];
    } elseif ($raSec) {
        $raBack = \App\Services\RaStarterMenus::backFor($raUser, $raPath, $raSec, $raTabs);
    } elseif (!request()->routeIs('ra.starter.section') && !collect(\App\Services\RaStarterMenus::topItems($raUser, false))->contains(fn ($i) => $i['path'] === $raPath)) {
        $raSettings = \App\Services\RaStarterMenus::section($raUser, 'settings');
        if (collect($raSettings)->contains(fn ($l) => $l['path'] !== '/pos' && \App\Services\RaStarterMenus::under($raPath, [$l['path']])))
            $raBack = \App\Services\RaStarterMenus::backFor($raUser, $raPath, 'settings', $raSettings);
    }
@endphp
@if($raBack || ($raSec && count($raTabs) > 1))
<style>
.ra-sec{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin:-6px 0 16px;padding:0 0 10px;border-bottom:1px solid var(--stroke)}
.ra-sec a{padding:6px 12px;border-radius:999px;border:1px solid var(--stroke);background:#fff;color:#33516f;font-size:12.5px;font-weight:700;text-decoration:none}
.ra-sec a.on{background:var(--brand);border-color:var(--brand);color:#fff}
.ra-sec a.back{border:0;background:none;padding:6px 4px;color:var(--brand)}
</style>
<nav class="ra-sec" aria-label="{{ $raSec ? \App\Services\RaStarterMenus::SECTIONS[$raSec]['title'].' pages' : 'Back' }}">
@if($raBack)<a class="back" data-ra-back href="{{ $raBack['href'] }}">← {{ $raBack['text'] }}</a>@endif
@if($raSec && count($raTabs) > 1)
@foreach($raTabs as $t)
@php $raOn = $raPath === $t['path'] || (str_starts_with($raPath, $t['path'].'/') && !collect($raTabs)->contains(fn ($o) => $o['path'] !== $t['path'] && strlen($o['path']) > strlen($t['path']) && \App\Services\RaStarterMenus::under($raPath, [$o['path']]))); @endphp
<a href="{{ $t['href'] }}" class="{{ $raOn ? 'on' : '' }}" @if($raOn) aria-current="page" @endif>{{ $t['text'] }}</a>
@endforeach
@endif
</nav>
@endif

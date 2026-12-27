@php
    $gifts = \App\Services\AgentPro\FirstYearGifts::show((int) auth()->user()->ra_shop_id);
@endphp
@if($gifts)<section class="card" id="gifts" style="margin-top:16px"><h2>Your free weeks</h2>@foreach($gifts as $g)<p style="margin:8px 0">{{ \App\Services\AgentPro\FirstYearGifts::NAMES[$g['kind']] }}: {{ $g['from']->format('j F') }} to {{ $g['to']->format('j F Y') }}{{ $g['from']->isPast() ? ' (now)' : '' }}</p>@endforeach<p class="muted">Free in your first year. Your plan and price stay the same.</p></section>@endif

@if(count($past))
<div class="card" id="past-clears"><h2>Cleared before</h2>
@foreach($past as $c)
@php
    $what = explode(',', $c->what);
    $words = implode(', ', array_filter(['Orders', in_array('stock', $what) ? 'stock and prices' : null, in_array('chats', $what) ? 'chats' : null]));
    $can = !$c->undone_at && $c->file && $c->undo_until >= now()->toDateTimeString();
@endphp
<div style="display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;padding:14px 0;border-top:1px solid var(--line,#e5e7eb)">
<div style="flex:1 1 220px"><b>{{ $c->shop }}</b>: {{ $words }}<br><span class="muted">{{ number_format(array_sum(json_decode($c->counts, true) ?: [])) }} records, {{ \Carbon\CarbonImmutable::parse($c->created_at)->setTimezone('Europe/London')->format('j M Y, H:i') }}, by {{ $c->who }}</span></div>
<div>@if($c->undone_at)<span class="muted">Put back</span>@elseif($can)<form method="POST" action="{{ route('ra.admin.clear-test-data.undo', $c->id) }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">@csrf<button class="btn light" type="submit">Put it back</button><span class="muted">until {{ \Carbon\CarbonImmutable::parse($c->undo_until)->format('j M Y') }}</span></form>@else<span class="muted">Too late to put back</span>@endif</div>
</div>
@endforeach
</div>
@endif

@extends('ra.layout')
@section('title', 'Activity log')
@section('topbar', 'Super Admin')
@section('content')
@php
    $H = \App\Services\RaStaffHours::class;
    $T = \App\Services\Platform\RaAuditTrail::class;
@endphp
<style>.al-f{display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin-bottom:14px}.al-f .field{margin:0;flex:1 1 150px;min-width:0}.al-d{font-size:13px;overflow-wrap:anywhere}</style>
<div class="pagehead"><div><h1>Activity log</h1><p class="sub">What was changed in every shop and in Super Admin, and who did it. Contact details, passwords and codes are left out.</p></div></div>
<div class="card">
<form method="GET" class="al-f">
<div class="field"><label for="al-s">Shop</label><select id="al-s" name="shop"><option value="">All</option><option value="platform" @selected(($f['shop'] ?? '') === 'platform')>No shop (platform)</option>@foreach($shops as $s)<option value="{{ $s->id }}" @selected(($f['shop'] ?? '') === (string) $s->id)>{{ $s->name }}</option>@endforeach</select></div>
<div class="field"><label for="al-p">Name</label><input id="al-p" name="person" type="search" maxlength="60" value="{{ $f['person'] ?? '' }}"></div>
<div class="field"><label for="al-q">What happened</label><input id="al-q" name="q" type="search" maxlength="60" value="{{ $f['q'] ?? '' }}" placeholder="e.g. stock"></div>
<div class="field"><label for="al-a">From</label><input id="al-a" name="from" type="date" value="{{ $from }}"></div>
<div class="field"><label for="al-b">To</label><input id="al-b" name="to" type="date" value="{{ $to }}"></div>
<button class="btn soft">Show</button></form>
<div class="table-wrap"><table><thead><tr><th>When</th><th>Shop</th><th>Name</th><th>Area</th><th>What happened</th><th>Details</th></tr></thead><tbody>
@forelse($rows as $r)
@php
    [$area, $what] = $H::words($r->action);
@endphp
<tr><td style="white-space:nowrap">{{ $H::local($r->created_at)->format('D j M, H:i') }}</td><td>{{ $r->shop ?? 'Platform' }}</td><td>{{ $r->person ?? 'System' }}</td><td>{{ $area }}</td><td>{{ $what }}</td><td class="al-d">@foreach($T::details($r->details) as $k => $v)<div>{{ $k }}: {{ $v }}</div>@endforeach</td></tr>
@empty<tr><td colspan="6" class="empty">Nothing recorded for this search.</td></tr>
@endforelse
</tbody></table></div>
<div class="actions" style="margin-top:12px">@if($rows->previousPageUrl())<a class="btn soft small" href="{{ $rows->previousPageUrl() }}">Newer</a>@endif @if($rows->nextPageUrl())<a class="btn soft small" href="{{ $rows->nextPageUrl() }}">Older</a>@endif</div>
</div>
@endsection

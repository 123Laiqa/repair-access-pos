@extends('ra.layout')
@section('title','Leads')
@section('topbar','Sell')
@section('content')
@include('ra.estimates._style')
@php
    $N = \App\Services\RaEstimates::class; $gbp = fn ($p) => '£'.number_format($p / 100, 2);
    $openN = array_sum(array_map(fn ($k) => (int) ($counts[$k]->n ?? 0), ['new', 'contacted', 'quoted'])); $openV = array_sum(array_map(fn ($k) => (int) ($counts[$k]->v ?? 0), ['new', 'contacted', 'quoted']));
    $here = fn ($k) => route('ra.leads', array_filter(['status' => $k] + $f)); $now = now();
@endphp
@include('ra.estimates._tabs')
<div class="pagehead"><div><h1>Leads</h1><p class="sub">People who asked and have not booked yet.</p></div><a class="btn" href="{{ route('ra.leads.new') }}">New lead</a></div>
<nav class="es-c" aria-label="Status"><a href="{{ $here('open') }}" @if($s === 'open') aria-current="page" @endif><span>Open</span><b>{{ $openN }}</b><small>{{ $gbp($openV) }}</small></a><a href="{{ $here('due') }}" @if($s === 'due') aria-current="page" @endif><span>Call today</span><b>{{ $due }}</b><small>Due or late</small></a>
@foreach($N::LEADS as $k => $n)<a href="{{ $here($k) }}" @if($s === $k) aria-current="page" @endif><span>{{ $n }}</span><b>{{ (int) ($counts[$k]->n ?? 0) }}</b><small>{{ $gbp((int) ($counts[$k]->v ?? 0)) }}</small></a>@endforeach</nav>
<div class="card"><form class="es-f" method="GET"><input type="hidden" name="status" value="{{ $s }}"><div class="field"><label for="q">Search</label><input id="q" type="search" name="q" maxlength="100" value="{{ $f['q'] ?? '' }}" placeholder="Name, phone, model or problem"></div><div class="field"><label for="so">Came from</label><select id="so" name="source"><option value="">Anywhere</option>@foreach($N::sources() as $k => $n)<option value="{{ $k }}" @selected(($f['source'] ?? '') === $k)>{{ $n }}</option>@endforeach</select></div>
@if(count($branches) > 1)<div class="field"><label for="c">Branch</label><select id="c" name="branch"><option value="">All branches</option>@foreach($branches as $id => $n)<option value="{{ $id }}" @selected((int) ($f['branch'] ?? 0) === $id)>{{ $n }}</option>@endforeach</select></div>@endif<button class="btn soft">Show</button></form></div>
<div class="card">@forelse($rows as $l)@php($late = $l->follow_up_at && $l->follow_up_at < $now && !in_array($l->status, ['won', 'lost'], true))
<a class="es-r" href="{{ route('ra.leads.show', $l->id) }}"><div><b>{{ $l->name }}</b><span class="tiny">{{ $l->phone ?: $l->email }}</span></div><div>{{ trim($l->device_brand.' '.$l->device_model) ?: 'No device' }}<span class="tiny">{{ \Illuminate\Support\Str::limit($l->problem, 80) }}</span></div><div class="es-n"><b>{{ $l->value_pence ? $gbp($l->value_pence) : '' }}</b><span class="tiny" @style(['color:#8c221d;font-weight:700' => $late])>{{ $l->follow_up_at ? ($late ? 'Late, ' : '').\Carbon\Carbon::parse($l->follow_up_at, 'UTC')->timezone('Europe/London')->format('j M, H:i') : 'No call back set' }}@if(isset($staff[$l->assigned_to])), {{ $staff[$l->assigned_to] }}@endif</span></div><div><span class="es-s {{ ['won' => 'ok', 'lost' => 'no', 'quoted' => 'wait'][$l->status] ?? '' }}">{{ $N::LEADS[$l->status] }}</span></div></a>
@empty<p class="empty">{{ $s === 'open' && !($f['q'] ?? null) ? 'No open leads.' : 'No leads match.' }}</p>@endforelse
{{ $rows->links() }}</div>
@if($sources->isNotEmpty())<div class="card"><h2>Where they came from</h2><div class="table-wrap"><table style="min-width:0"><thead><tr><th>Source</th><th class="es-n">Leads</th><th class="es-n">Won</th><th class="es-n">Value</th></tr></thead><tbody>@foreach($sources as $x)<tr><td>{{ $N::sources()[$x->source] ?? 'Other' }}</td><td class="es-n">{{ $x->n }}</td><td class="es-n">{{ (int) $x->won }}</td><td class="es-n">{{ $gbp((int) $x->v) }}</td></tr>@endforeach</tbody></table></div></div>@endif
@endsection

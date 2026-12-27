@extends('ra.layout')
@section('title', 'Commercial settings')
@section('topbar', 'Commercial settings')
@section('content')
@php($C = \App\Services\RaCommercialSettings::class)
<div class="pagehead"><div><div class="eyebrow">Super Admin</div><h1>Commercial settings</h1>
<p class="sub">Every figure, commission, fee, split, minimum, perk and notice period. Amounts in pounds, rates as percentages. Leave a box empty for "not decided yet": features that need it stay unavailable until it is filled in. Every change is logged.</p></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('ra.admin.commercial.save') }}">@csrf
@foreach($groups as $group => $items)
<div class="card"><h2>{{ $group }}</h2>
<div class="table-wrap"><table><tbody>
@foreach($items as $key => $d)
<tr><td style="width:55%"><label for="cs-{{ $key }}"><b>{{ $d['label'] }}</b></label>@if($d['help'])<div class="tiny">{{ $d['help'] }}</div>@endif</td>
<td>@if($d['type'] === 'bool')<input type="hidden" name="{{ $key }}" value="0"><input id="cs-{{ $key }}" type="checkbox" name="{{ $key }}" value="1" @checked($C::get($key))>
@elseif($d['type'] === 'date')<input id="cs-{{ $key }}" type="date" name="{{ $key }}" value="{{ old($key, $C::input($key)) }}">
@else<span style="white-space:nowrap">{{ $d['type'] === 'pence' ? '£' : '' }}<input id="cs-{{ $key }}" name="{{ $key }}" value="{{ old($key, $C::input($key)) }}" {{ $d['type'] === 'text' ? 'maxlength=500 style=width:100%' : 'inputmode=decimal style=width:110px' }} placeholder="{{ $d['type'] === 'text' ? '' : 'Not decided' }}">{{ $d['type'] === 'bps' ? '%' : ($d['type'] === 'int' ? '' : '') }}</span>@endif</td>
<td class="tiny">Now: {{ $C::show($key) }}</td></tr>
@endforeach
</tbody></table></div>
@if($group === 'Website')
<p class="tiny"><b>What customers see:</b> @foreach($website as $o){{ $o['label'] }}: £{{ number_format($o['total_pence'] / 100, 2) }}@if($o['instalments'] > 1) (payments of £{{ implode(', £', array_map(fn ($p) => number_format($p / 100, 2), $o['payments'])) }})@endif{{ $o['perks'] ? ' + ' . implode(', ', $o['perks']) : ', no extras' }}.@if(!$loop->last) · @endif @endforeach</p>
@endif
</div>
@endforeach
<div class="card"><button class="btn" type="submit">Save all</button></div>
</form>
<div class="card"><h2>Change log</h2><div class="table-wrap"><table><thead><tr><th>When</th><th>Setting</th><th>From</th><th>To</th><th>By</th></tr></thead><tbody>
@forelse($audit as $a)<tr><td>{{ \Illuminate\Support\Carbon::parse($a->created_at)->format('j M H:i') }}</td><td>{{ $C::DEFINITIONS[$a->key][1] ?? $a->key }}</td><td>{{ $a->old_value ?? '—' }}</td><td>{{ $a->new_value ?? '—' }}</td><td>{{ $a->name ?? '—' }}</td></tr>
@empty<tr><td colspan="5">No changes yet.</td></tr>@endforelse
</tbody></table></div></div>
@endsection

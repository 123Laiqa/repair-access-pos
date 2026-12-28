@extends('ra.layout')
@section('title', 'Move log')
@section('topbar', 'Move log')
@section('content')
<div class="pagehead"><div><h1>Move log</h1><p class="sub">Every time a phone changed place, and who moved it.</p></div><div class="actions"><a class="btn soft" href="{{ request()->fullUrlWithQuery(['format' => 'xlsx', 'page' => null]) }}">Export</a><button class="btn soft" type="button" onclick="print()">Print</button><a class="btn soft" href="{{ route('ra.phones.moves') }}">Reset</a><a class="btn" href="{{ route('ra.phones.move') }}">Move phones</a></div></div>
@include('ra.phones._nav')
<div class="card"><form method="get" class="ph-row ph-hide" style="margin-bottom:12px"><div class="field"><label for="l-q">Search</label><input id="l-q" name="q" value="{{ $d['q'] ?? '' }}" maxlength="80" placeholder="IMEI, item, note or person"></div><div class="field"><label for="l-t">Moved to</label><select id="l-t" name="to"><option value="">Anywhere</option>@foreach(\App\Services\Phones\PhoneMoves::PLACES as $k => $n)<option value="{{ $k }}" @selected(($d['to'] ?? '') === $k)>{{ $n }}</option>@endforeach</select></div>
<div class="field"><label for="l-f">From</label><input id="l-f" type="date" name="from" value="{{ $d['from'] ?? '' }}"></div><div class="field"><label for="l-u">To</label><input id="l-u" type="date" name="until" value="{{ $d['until'] ?? '' }}"></div><div class="field"><label for="l-n">Rows</label><select id="l-n" name="rows">@foreach([50, 100, 200, 500, 1000] as $n)<option @selected((int) ($d['rows'] ?? 50) === $n)>{{ $n }}</option>@endforeach</select></div><button class="btn soft">Search</button></form>
@if($sum->isNotEmpty())<p>@foreach($sum as $s)<span class="pill">{{ $s->was }} to {{ $s->now }}: {{ $s->n }}</span> @endforeach</p>@endif
<div class="table-wrap"><table class="ph-list"><thead><tr><th>Date</th><th>IMEI</th><th>Item</th><th>From</th><th>To</th><th>Note</th><th>By</th></tr></thead><tbody>
@forelse($page as $m)<tr><td style="white-space:nowrap">{{ $at($m->created_at) }}</td><td><a href="{{ route('ra.phones.find', ['q' => $m->serial]) }}">{{ $m->serial }}</a></td><td>{{ $m->name }}</td><td>{{ $m->was }}</td><td>{{ $m->now }}</td><td>{{ $m->note }}</td><td>{{ $m->person }}</td></tr>
@empty<tr><td colspan="7">No moves yet.</td></tr>@endforelse</tbody></table></div><div class="ph-hide">{{ $page->links() }}</div></div>
@endsection

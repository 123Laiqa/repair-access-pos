@extends('ra.layout')
@section('title', 'Stock checks')
@section('topbar', 'Stock checks')
@section('content')
@php $bad = array_filter($checks, fn ($c) => $c['rows']); @endphp
<div class="pagehead"><div><h1>Stock checks</h1><p class="sub">{{ $bad ? count($bad).(count($bad) === 1 ? ' check needs' : ' checks need').' a look.' : 'Everything adds up.' }}</p></div></div>
@include('ra.phones._nav')
@foreach($checks as $k => $c)<div class="card"><h2>{{ $c['title'] }} <span class="muted" style="font-weight:600">{{ $c['rows'] ? count($c['rows']) : 'None' }}</span></h2>
@if($c['rows'])<p class="tiny">{{ $c['help'] }}</p><div class="table-wrap" style="max-height:44vh;overflow:auto"><table class="ph-list" style="min-width:480px"><tbody>@foreach($c['rows'] as $r)<tr>@foreach($r as $v)<td>{{ $v }}</td>@endforeach</tr>@endforeach</tbody></table></div>
@if($c['fix'])<form method="post" action="{{ route('ra.phones.checks.fix') }}" style="margin-top:12px" onsubmit="return confirm('Set these counts to the number of IMEIs?')">@csrf<input type="hidden" name="seen" value="{{ $seen }}"><button class="btn">Set the counts to the IMEIs</button><p class="tiny">Only the numbers above change. No IMEI, sale or price is touched, and it is written in the stock history.</p></form>@endif @endif</div>@endforeach
@endsection

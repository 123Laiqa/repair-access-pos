@extends('ra.layout')
@section('title', 'Email designs')
@section('topbar', 'Email designs')
@section('content')
<div class="pagehead"><div><span class="eyebrow">Super Admin</span><h1>Email designs</h1>
<p class="sub">Which customer email designs shops pick. {{ $shops }} {{ $shops === 1 ? 'shop has' : 'shops have' }} changed at least one email; the rest use Classic.</p></div></div>
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
<div class="card"><div class="table-wrap"><table><thead><tr><th>Design</th><th>Emails set to it</th><th>Status</th><th></th></tr></thead><tbody>
@foreach($designs as $k => $n)@php $off = in_array($k, $blocked, true); @endphp
<tr><td>{{ $n }}</td><td>{{ (int) ($counts[$k] ?? 0) }}</td><td>{{ $off ? 'Switched off' : 'Available' }}</td>
<td>@if($k !== 'classic')<form method="POST" action="{{ route('ra.admin.email-designs.block') }}">@csrf<input type="hidden" name="design" value="{{ $k }}"><input type="hidden" name="off" value="{{ $off ? 0 : 1 }}"><button class="btn light small" type="submit">{{ $off ? 'Switch on' : 'Switch off' }}</button></form>@else<span class="tiny">Fallback</span>@endif</td></tr>
@endforeach
</tbody></table></div></div>
@endsection

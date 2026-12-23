@extends('ra.layout')
@section('title','Staff roles')
@section('content')
@include('ra.customer-tools._style')
@php $R = \App\Services\Staff\RaStaffRoles::class; $n = array_count_values($mine); @endphp
<div class="pagehead"><div><h1>Staff roles</h1><p class="sub">Make your own roles, such as Saturday staff. Each one starts from a standard role and leaves out what those people should not open.</p></div><a class="btn" href="{{ route('ra.staff-roles.new') }}">Add a role</a></div>
<div class="card"><h2>Your roles</h2>
@forelse($roles as $r)<div class="ct-row"><div><b>{{ $r->name }}</b><span class="tiny">{{ $R::BASES[$r->base_role] }} without {{ implode(', ', array_map(fn ($a) => mb_strtolower($R::AREAS[$a][0]), array_intersect(json_decode($r->closed, true), array_keys($R::AREAS)))) }}</span></div><span class="tiny">{{ ($n[$r->id] ?? 0) === 1 ? '1 person' : ($n[$r->id] ?? 0).' people' }}</span><span></span><div class="actions"><a class="btn light small" href="{{ route('ra.staff-roles.edit', $r->id) }}">Change</a></div></div>
@empty<p class="empty">No roles of your own yet. Everyone uses the standard Manager, Cashier or Technician role.</p>@endforelse</div>
<div class="card"><h2>Who has which role</h2>
@forelse($staff as $s)<form class="ct-row" method="POST" action="{{ route('ra.staff-roles.assign', $s->id) }}">@csrf<div><b>{{ $s->name }}</b>@if($s->ra_status !== 'active')<span class="tiny">Cannot sign in at the moment</span>@endif</div><select name="role" aria-label="Role for {{ $s->name }}"><option value="">{{ $R::BASES[$s->ra_role] }} (standard)</option>@foreach($roles as $r)<option value="{{ $r->id }}" @selected(($mine[$s->id] ?? null) === $r->id)>{{ $r->name }}</option>@endforeach</select><span></span><div class="actions"><button class="btn soft small" aria-label="Save role for {{ $s->name }}">Save</button></div></form>
@empty<p class="empty">Add your staff in <a href="{{ route('ra.staff') }}">Staff &amp; Access</a> first.</p>@endforelse
<p class="tiny">Standard roles and branches are changed in <a href="{{ route('ra.staff') }}">Staff &amp; Access</a>.</p></div>
@endsection

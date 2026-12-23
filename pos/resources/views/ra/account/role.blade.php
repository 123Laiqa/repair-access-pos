@extends('ra.layout')
@section('title', $role ? $role->name : 'Add a role')
@section('content')
@php $R = \App\Services\Staff\RaStaffRoles::class; $base = old('base_role', $role->base_role ?? 'cashier'); $shut = $role ? json_decode($role->closed, true) : []; $open = old('_token') ? (array) old('open', []) : array_diff(array_keys($R::AREAS), $shut); @endphp
<style>.ro{max-width:760px}.ro fieldset{border:0;margin:14px 0 0;padding:0}.ro legend{font-weight:750;padding:0 0 4px}.ro .pick{display:flex;gap:10px;align-items:flex-start;padding:10px 0;border-top:1px solid var(--stroke);font-weight:600}.ro .pick[hidden]{display:none}.ro .pick small{display:block;font-weight:400;color:#56697e}.ro .pick input{margin-top:3px;flex:none;width:18px;height:18px;min-height:0}</style>
<div class="pagehead"><div><h1>{{ $role ? 'Change '.$role->name : 'Add a role' }}</h1></div></div>
<div class="card ro"><form method="POST" action="{{ route('ra.staff-roles.save', $role->id ?? null) }}">@csrf
<div class="form-grid"><div class="field"><label for="ro-n">Name *</label><input id="ro-n" name="name" maxlength="60" required value="{{ old('name', $role->name ?? '') }}" placeholder="Such as: Saturday staff"></div>
<div class="field"><label for="ro-b">Starts from *</label><select id="ro-b" name="base_role">@foreach($R::BASES as $k => $n)<option value="{{ $k }}" @selected($base === $k)>{{ $n }}</option>@endforeach</select></div></div>
<fieldset><legend>What this role can use</legend>@foreach($R::AREAS as $k => $a)<label class="pick" data-for="{{ implode(' ', $a[2]) }}"><input type="checkbox" name="open[]" value="{{ $k }}" @checked(in_array($k, $open, true))> <span>{{ $a[0] }}<small>{{ $a[1] }}</small></span></label>@endforeach</fieldset>
<p class="tiny">A role can never do more than the one it starts from. The Overview page stays open, so managers still see today's totals there.</p>
<div class="actions"><button class="btn">Save role</button><a class="btn light" href="{{ route('ra.staff-roles') }}">Cancel</a></div></form></div>
@if($role)<div class="card ro"><h2>Delete this role</h2><p>Move everyone off it first.</p><form method="POST" action="{{ route('ra.staff-roles.delete', $role->id) }}">@csrf<button class="btn danger">Delete role</button></form></div>@endif
<script>(()=>{const b=document.getElementById('ro-b'),go=()=>document.querySelectorAll('.ro [data-for]').forEach(l=>{l.hidden=!l.dataset.for.split(' ').includes(b.value);l.querySelector('input').disabled=l.hidden;});b.addEventListener('change',go);go();})();</script>
@endsection

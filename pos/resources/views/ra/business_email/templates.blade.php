@extends('ra.layout')
@section('title','Email templates')
@section('topbar','Email Management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Email Management</div><h1>Templates</h1>
<p class="sub">Ready-made emails for repairs, buyback, sales and suppliers. Preview one, make your own copy to edit, then choose where it is used.</p></div></div>
@include('ra.business_email._hub', ['hub' => 'templates'])
<form method="get" class="card" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">
<div style="flex:1;min-width:200px"><label for="q">Search</label><input id="q" name="q" maxlength="100" value="{{ $q }}" placeholder="For example collection or supplier"></div>
<div><label for="category">Category</label><select id="category" name="category"><option value="">All</option>
@foreach(\App\Services\BusinessEmail\EmailTemplateCatalogue::CATEGORIES as $k => $label)<option value="{{ $k }}" @selected($category===$k)>{{ $label }}</option>@endforeach</select></div>
<button class="btn" type="submit">Show</button></form>
<div class="card"><div class="table-wrap"><table><thead><tr><th>Template</th><th>Category</th><th>Type</th><th></th></tr></thead><tbody>
@forelse($list as $t)<tr>
<td><div class="table-title">{{ $t['name'] }}</div><div class="table-sub">{{ $t['subject'] ?: '(no subject)' }}</div>
@php($used = array_keys($defaults, $t['ref'], true))@if($used)<div class="table-sub">Default for: {{ implode(', ', $used) }}</div>@endif</td>
<td>{{ \App\Services\BusinessEmail\EmailTemplateCatalogue::CATEGORIES[$t['category']] ?? $t['category'] }}</td>
<td>{{ $t['source']==='shop' ? 'Your copy' : 'Standard' }}</td>
<td class="actions"><a class="btn soft small" href="{{ route('ra.email.templates.preview',['ref'=>$t['ref']]) }}">Preview</a>
@if($t['source']==='shop')<a class="btn light small" href="{{ route('ra.email.templates.edit', substr($t['ref'],5)) }}">Edit</a>@endif
<form method="post" action="{{ route('ra.email.templates.copy') }}" style="display:inline">@csrf<input type="hidden" name="ref" value="{{ $t['ref'] }}"><button class="btn light small" type="submit">Make a copy</button></form></td></tr>
@empty<tr><td colspan="4"><div class="empty"><b>No templates match</b></div></td></tr>@endforelse
</tbody></table></div></div>
@endsection

@extends('ra.layout')
@section('title','Website domains')
@section('topbar','Website domains')
@section('content')
<style>.form-grid>.btn,.form-grid>button{grid-column:1/-1;justify-self:start;width:auto}.ra-check{display:flex!important;align-items:center;gap:10px;font-weight:600;margin:4px 0}.ra-check input{width:18px!important;height:18px!important;margin:0;flex:none}</style>
<div class="pagehead"><div><div class="eyebrow">Customer website</div><h1>Website domains</h1><p class="sub">Your customer website shows your shop name, branches, products, repair prices and trade-in offers on every domain listed here. Collection depends on stock at the selected branch. Manage repair availability and prices in <a href="{{ route('ra.website.branch_repairs') }}">Branch repair settings</a>. <a href="{{ route('ra.website.fulfilment') }}">Manage collection, trade-ins and UK delivery</a>.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Add a domain</h2>
<form method="POST" action="{{ route('ra.website.domains.store') }}">@csrf
<div class="field"><label for="domain">Domain</label><input id="domain" name="domain" required maxlength="253" placeholder="myshop.co.uk" value="{{ old('domain') }}"></div>
<div class="field"><label for="display_name">Name shown on the website (optional)</label><input id="display_name" name="display_name" maxlength="120" placeholder="Defaults to your shop name" value="{{ old('display_name') }}"></div>
<div class="field"><label for="branch">Main branch</label><select id="branch" name="default_branch_id"><option value="">First active branch</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<button class="btn">Save domain</button></form>
<p class="tiny">After saving, point the domain's DNS to this server and ask your Repair Access administrator to add it in hosting. The website starts working on the domain once both are done.</p></div>
<div class="card"><h2>Your domains</h2><div class="table-wrap"><table><thead><tr><th>Domain</th><th>Website name · main branch</th><th></th></tr></thead><tbody>
@forelse($domains as $d)
<tr><td><a href="https://{{ $d->domain }}" target="_blank" rel="noopener">{{ $d->domain }}</a></td>
<td><form method="POST" action="{{ route('ra.website.domains.update',$d->id) }}" style="display:flex;gap:8px;flex-wrap:wrap">@csrf<input name="display_name" maxlength="120" placeholder="Shop name" value="{{ $d->display_name }}"><select name="default_branch_id"><option value="">First active branch</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int)$d->default_branch_id===(int)$b->id)>{{ $b->name }}</option>@endforeach</select><button class="btn">Save</button></form></td>
<td><form method="POST" action="{{ route('ra.website.domains.destroy',$d->id) }}">@csrf<button class="btn">Remove</button></form></td></tr>
@empty<tr><td colspan="3">No domains yet.</td></tr>@endforelse
</tbody></table></div></div>
@endsection

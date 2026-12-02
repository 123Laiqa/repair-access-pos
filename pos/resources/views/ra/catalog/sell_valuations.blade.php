@extends('ra.layout')
@section('title','Sell To Us Management')
@section('topbar','Sell To Us')
@section('content')
<div class="pagehead"><div><div class="eyebrow">CATALOGUE MANAGEMENT</div><h1>Sell To Us</h1><p class="sub">Set the trade-in offers for each device, condition and specification.</p></div>
<div class="actions">@if($canPurge)<a class="btn" href="{{ route('ra.sell.conditions.index') }}">Manage conditions</a>@endif<a class="btn light" href="{{ route('ra.catalog2.library') }}">Device library</a></div></div>
@include('ra.catalog-files.link',['fileKind'=>'trade','fileLabel'=>'trade-in'])
@if($canEdit)<section class="card"><h2>Add device valuation</h2>@include('ra.catalog.sell_price_form')</section>@endif
<section class="card"><div class="pagehead"><h2>Valuation catalogue</h2>
<div class="actions">@foreach(['active'=>'Catalogue','junk'=>'Junk','all'=>'All'] as $key=>$caption)<a class="btn light small" href="{{ route('ra.sell.index',['view'=>$key]) }}">{{ $caption }}</a>@endforeach</div></div>
<form method="GET" class="actions"><input type="hidden" name="view" value="{{ $mode }}"><label>Find a valuation <input type="search" name="q" maxlength="80" value="{{ request('q') }}" placeholder="Brand, model or condition"></label><button class="btn light">Search</button></form>
<div class="table-wrap"><table><thead><tr><th>Device</th><th>Condition</th><th>Specification</th><th>Offer</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($rows as $v)
<tr><td>{{ $v->device_brand }} {{ $v->device_model }}</td><td>{{ $v->condition_name }}</td>
<td>{{ collect([$v->storage_gb!==null?$v->storage_gb.' GB storage':null,$v->memory_gb!==null?$v->memory_gb.' GB RAM':null,$v->colour])->filter()->implode(' · ') ?: '—' }}</td>
<td>£{{ number_format($v->offer_pence/100,2) }}</td>
<td>@if($v->condition_review==='superseded')Previous offer
@elseif(!empty($v->condition_review))Needs review
@elseif($v->junked_at)Junk
@elseif(!$v->effective_condition)Condition unavailable for this model
@else{{ $v->active?'Active':'Inactive' }}<div class="tiny">{{ $v->active && $v->publish_website?'Enabled for website':'POS only' }}</div>@endif</td>
<td>@if(!empty($v->condition_review))
@if($canPurge && $v->condition_review!=='superseded')<a href="{{ route('ra.sell.conditions.index') }}">Review prices</a>@endif
@elseif($canEdit && $v->junked_at)
<form method="post" action="{{ route('ra.sell.restore',$v->id) }}">@csrf<button class="btn small light">Restore</button></form>
@if($canPurge)<form method="post" action="{{ route('ra.sell.permanent',$v->id) }}" onsubmit="return confirm('Permanently delete this unused valuation?')">@csrf @method('DELETE')<button class="btn danger small">Permanently delete</button></form>@endif
@elseif($canEdit)<a class="btn light small" href="{{ route('ra.sell.edit',$v->id) }}">Edit valuation</a>
<form method="post" action="{{ route('ra.sell.junk',$v->id) }}" onsubmit="return confirm('Move this valuation to Junk?')">@csrf<button class="btn light small">Move to Junk</button></form>@endif</td></tr>
@empty<tr><td colspan="6">No matching valuations yet.</td></tr>@endforelse
</tbody></table></div>{{ $rows->links() }}</section>
@endsection

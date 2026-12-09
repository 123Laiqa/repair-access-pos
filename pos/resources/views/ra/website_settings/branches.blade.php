@extends('ra.layout')
@section('title','Website branches')
@section('topbar','Website settings')
@section('content')
<div class="ws">
<div class="pagehead"><div><div class="eyebrow">Website management</div><h1>Branches</h1><p class="sub">Exactly one active branch is the main branch. Its address, phone and hours appear across your website.</p></div>
<a class="btn" href="{{ route('ra.website.settings.branches.new') }}">Create branch</a></div>
@include('ra.website_settings._style')
<div class="card"><table><thead><tr><th>Branch</th><th>Address</th><th>Hours</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($branches as $b)
<tr><td><strong>{{ $b->name }}</strong> @if($b->id===$main)<span class="pill">Main</span>@endif</td>
<td>{{ collect([$b->address,$b->city,$b->postcode])->filter()->join(', ') ?: '—' }}</td>
<td>@if($b->hours_structured)<span class="pill">Weekly hours set</span>@else<span class="pill off">Needs review</span>@endif</td>
<td>{{ $b->is_active ? 'Active' : 'Inactive' }}</td>
<td class="row"><a href="{{ route('ra.website.settings.branches.edit',$b->id) }}">Edit</a>
@if($b->id!==$main && $b->is_active)<form method="post" action="{{ route('ra.website.settings.branches.main',$b->id) }}">@csrf<button class="btn light small" type="submit">Make main</button></form>@endif</td></tr>
@empty<tr><td colspan="5">No branches yet.</td></tr>@endforelse
</tbody></table>
<p class="muted">Activate, deactivate or archive branches from <a href="{{ route('ra.branches') }}">Branches</a>. The main branch cannot be deactivated until another is chosen.</p></div>
</div>
@endsection

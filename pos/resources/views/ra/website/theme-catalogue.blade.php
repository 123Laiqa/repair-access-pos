@extends('ra.layout')
@section('title', 'Theme catalogue')
@section('topbar', 'Super Admin')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin</div><h1>Theme catalogue</h1>
<p class="sub">Designs come from the theme folders; each new version appears here automatically. Choose which themes shops can see, their filters and the version shown. A design used by a shop is Sold to everyone else.</p></div></div>
@if($errors->any())<p class="notice error" role="alert">⚠ {{ $errors->first() }}</p>
@endif
<div class="card"><table id="tc-list"><thead><tr><th>Theme</th><th>Status</th><th>Settings</th></tr></thead><tbody>
@foreach($themes as $t)
<tr><td><b>{{ $t['name'] }}</b><br><span class="tiny">{{ $t['slug'] }} · showing {{ $t['version'] }} · versions {{ implode(', ', $t['versions']) }}</span></td>
<td>@if($t['claim'])<span class="pill rejected">Sold</span> {{ $t['claim']->shop_name }}@else<span class="pill approved">Available</span>
@endif @if(!$t['listed'])<span class="pill">Hidden</span>
@endif</td>
<td><form method="POST" action="{{ route('ra.admin.theme-catalogue.save', $t['slug']) }}">@csrf
<label><input type="checkbox" name="listed" value="1" @checked($t['listed'])> Listed</label>
@foreach($filters as $k => $label)<label><input type="checkbox" name="filters[]" value="{{ $k }}" @checked(in_array($k, $t['filter_keys'], true))> {{ $label }}</label>
@endforeach
<label>Version <select name="pinned_version"><option value="">Newest ready</option>@foreach($t['versions'] as $v)<option value="{{ $v }}" @selected($t['pinned'] === $v)>{{ $v }}</option>@endforeach</select></label>
<button class="btn small">Save</button></form></td></tr>
@endforeach
</tbody></table></div>
@endsection

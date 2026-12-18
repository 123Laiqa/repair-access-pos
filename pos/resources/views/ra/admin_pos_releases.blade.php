@extends('ra.layout')
@section('title','POS versions')
@section('topbar','POS versions')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>POS versions</h1>
<p class="sub">Publish a version once the server runs it. Shop owners then see it on their Update POS page. Withdrawing stops new updates to it.</p></div></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
<p class="muted">Server revision: <code>{{ $deployed ?? 'unknown (not written by a release yet)' }}</code></p>

<div class="card"><h2>Versions</h2>
@if(!count($releases))<p class="muted">No versions yet.</p>@else
<table class="table"><thead><tr><th>Version</th><th>Revision</th><th>Summary</th><th>Status</th><th>Shops</th><th></th></tr></thead><tbody>
@foreach($releases as $v)
@php($c = $counts->get($v->id, collect())->pluck('n','status'))
<tr><td><strong>{{ $v->version }}</strong></td><td><code>{{ substr($v->revision,0,10) }}</code>@if(\App\Services\RaPosUpdates::isDeployed($v))<div class="muted">On the server</div>@endif</td>
<td>{{ $v->summary }}<div class="muted">Downtime {{ $v->downtime_minutes }} min</div></td>
<td>{{ ucfirst($v->status) }}@if($v->published_at)<div class="muted">{{ $v->published_at }}</div>@endif</td>
<td>@foreach($c as $s => $n){{ ucfirst(str_replace('_',' ',$s)) }}: {{ $n }}<br>@endforeach</td>
<td>@if($v->status==='draft')<form method="POST" action="{{ route('ra.admin.pos-releases.publish',$v->id) }}" onsubmit="return confirm('Publish {{ $v->version }} to every shop owner?')">@csrf<button class="btn small">Publish</button></form>
@elseif($v->status==='published')<form method="POST" action="{{ route('ra.admin.pos-releases.withdraw',$v->id) }}" onsubmit="return confirm('Withdraw {{ $v->version }}?')">@csrf<button class="btn light small">Withdraw</button></form>@endif</td></tr>
@endforeach
</tbody></table>@endif</div>

<div class="card"><h2>Add a version</h2>
<form method="POST" action="{{ route('ra.admin.pos-releases.store') }}">@csrf
<div class="form-grid">
<div class="field"><label for="pv-version">Version</label><input id="pv-version" name="version" required maxlength="20" placeholder="1.9" value="{{ old('version') }}"></div>
<div class="field"><label for="pv-rev">Server revision</label><input id="pv-rev" name="revision" required maxlength="40" value="{{ old('revision', $deployed) }}"></div>
<div class="field"><label for="pv-down">Downtime (minutes)</label><input id="pv-down" name="downtime_minutes" type="number" min="0" max="240" required value="{{ old('downtime_minutes', 0) }}"></div>
</div>
<div class="field"><label for="pv-sum">Summary</label><input id="pv-sum" name="summary" required maxlength="255" value="{{ old('summary') }}"></div>
<div class="field"><label for="pv-changes">What changes (owners see this)</label><textarea id="pv-changes" name="changes" required maxlength="5000" rows="5">{{ old('changes') }}</textarea></div>
<button class="btn" type="submit">Save draft</button>
</form></div>
@endsection
